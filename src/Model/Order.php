<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

namespace OxidSolutionCatalysts\AmazonPay\Model;

use OxidEsales\Eshop\Application\Model\Address;
use OxidEsales\Eshop\Application\Model\Basket;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Exception\DatabaseErrorException;
use OxidEsales\Eshop\Core\Exception\InputException;
use OxidEsales\Eshop\Core\Registry;
use OxidSolutionCatalysts\AmazonPay\Core\AmazonService;
use OxidSolutionCatalysts\AmazonPay\Core\Config;
use OxidSolutionCatalysts\AmazonPay\Core\Constants;
use OxidSolutionCatalysts\AmazonPay\Core\Helper\PhpHelper;
use OxidSolutionCatalysts\AmazonPay\Core\Logger;
use OxidSolutionCatalysts\AmazonPay\Core\Provider\OxidServiceProvider;
use OxidSolutionCatalysts\AmazonPay\Core\Repository\LogRepository;
use Psr\Log\LogLevel;

use function date;

/**
 * @mixin \OxidEsales\Eshop\Application\Model\Order
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 */
class Order extends Order_parent
{
    private const AMAZON_REMARK_ERROR = 'AmazonPay: ERROR';
    private const AMAZON_REMARK_DECLINED = 'AmazonPay: Auth or Capture Declined';

    /** @var AmazonService */
    private $amazonService = null;

    /**
     * Security and Cleanup before finalize order
     *
     * @param Basket $oBasket Basket object
     * @return int
     *
     */
    protected function prepareFinalizeOrder(Basket $oBasket): int
    {
        $paymentId = $oBasket->getPaymentId() ?: '';
        // if payment is 'oxidamazon' but we do not have an Amazon Pay Session
        // stop finalize order
        if (
            Constants::isAmazonPayment($paymentId) &&
            !OxidServiceProvider::getAmazonService()->isAmazonSessionActive()
        ) {
            return self::ORDER_STATE_PAYMENTERROR; // means no authentication
        }
        return 0;
    }

    /**
     * Order checking, processing and saving method.
     *
     * @param Basket $oBasket Basket object
     * @param object $oUser Current User object
     * @param bool $blRecalculatingOrder Order recalculation
     *
     * @return int|null
     */

    /**
     * That's an error in the base method.
     * TODO: check in Oxid 7 if this is fixed
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
     */
    public function finalizeOrder(Basket $oBasket, $oUser, $blRecalculatingOrder = false)
    {
        $ret = $this->prepareFinalizeOrder($oBasket);

        if ($ret !== self::ORDER_STATE_PAYMENTERROR) {
            $ret = parent::finalizeOrder($oBasket, $oUser, $blRecalculatingOrder);
        }

        // Authorize and Capture via Amazon Pay will be done after finalizeOrder in OXID
        // therefore we reset status to "not finished yet"
        $paymentId = $oBasket->getPaymentId() ?: '';
        $isAmazonPayment = Constants::isAmazonPayment($paymentId);
        if (
            $ret < 2 &&
            !$blRecalculatingOrder &&
            $isAmazonPayment
        ) {
            $this->updateAmazonPayOrderStatus('AMZ_PAYMENT_PENDING');
        }
        return $ret;
    }

    /**
     * If Amazon Pay is active, it will return an address from Amazon
     *
     * Needs to return Address|Null, is not possible in PHP
     * TODO: check if in Oxid 7 the return type ?Address can be provided
     * @return Address|null
     *
     */
    public function getDelAddressInfo()
    {
        $amazonService = $this->getAmazonService();
        $amazonDelAddress = $amazonService->getDeliveryAddress();
        if (
            !$amazonService->isAmazonSessionActive() ||
            !$amazonDelAddress
        ) {
            return parent::getDelAddressInfo();
        }

        // prevent updating delivery address from amazon for normal amazonpay payments after returning from amazonpay
        $session = Registry::getSession();
        if (
            $session->getVariable('paymentid') === Constants::PAYMENT_ID
        ) {
            return parent::getDelAddressInfo();
        }

        $address = oxNew(Address::class);
        $address->assign($amazonDelAddress);

        return $address;
    }

    /**
     * Disabling validation for Amazon addresses when Amazon Pay is active
     *
     * @param $oUser
     *
     * @return int
     */
    public function validateDeliveryAddress($oUser)
    {
        if (!$this->getAmazonService()->isAmazonSessionActive()) {
            return parent::validateDeliveryAddress($oUser);
        }

        return 0; // disable validation
    }

    /**
     * @param string $amazonPayStatus
     * @param array $data
     * @return void
     */
    public function updateAmazonPayOrderStatus(string $amazonPayStatus, array $data = [])
    {
        if (!empty($data) && $data['chargeId']) {
            $this->_setFieldData('oxtransid', $data['chargeId']);
        }

        $amazonConfig = oxNew(Config::class);
        $folderNew = $amazonConfig->getOrderFolderNew();
        $folderProblems = $amazonConfig->getOrderFolderProblems();

        switch ($amazonPayStatus) {
            case "AMZ_PAYMENT_PENDING":
                $this->_setFieldData('oxtransstatus', 'NOT_FINISHED');
                $this->_setFieldData('oxfolder', $folderProblems);
                $this->_setFieldData('osc_amazon_remark', Constants::ORDER_REMARK_PENDING);
                $this->save();
                break;

            case "AMZ_AUTH_STILL_PENDING":
                if (!empty($data)) {
                    $this->_setFieldData(
                        'osc_amazon_remark',
                        'AmazonPay Authorisation still pending: '
                        . $data['chargeAmount']
                    );
                }
                $this->save();
                break;

            case "AMZ_AUTH_AND_CAPT_FAILED":
                $remark = self::AMAZON_REMARK_ERROR;
                if (!empty($data['result']['response'])) {
                    $response = is_string($data['result']['response']) ?
                        PhpHelper::jsonToArray($data['result']['response']) :
                        $data['result']['response'];
                    $remark .= ' (' . $response['reasonCode'] . ')';
                }
                $this->_setFieldData('oxtransstatus', 'NOT_FINISHED');
                $this->_setFieldData('oxfolder', $folderProblems);
                $this->_setFieldData('osc_amazon_remark', $remark);
                $this->save();
                break;

            case "AMZ_AUTH_AND_CAPT_OK":
                // we move the order only if the oxtransstatus not OK before
                if ($this->getFieldData('oxpaid') == '0000-00-00 00:00:00') {
                    $this->_setFieldData('oxfolder', $folderNew);
                }
                $this->_setFieldData('oxpaid', date('Y-m-d H:i:s'));
                $this->_setFieldData('oxtransstatus', 'OK');
                if (!empty($data)) {
                    $this->_setFieldData('osc_amazon_remark', 'AmazonPay Captured: ' . $data['chargeAmount']);
                }
                $this->save();
                break;

            case "AMZ_2STEP_AUTH_OK":
                if (!empty($data['chargeAmount'])) {
                    $this->_setFieldData(
                        'osc_amazon_remark',
                        'AmazonPay Authorized (not Captured): ' . $data['chargeAmount']
                    );
                }
                $this->_setFieldData('oxfolder', $folderNew);
                $this->_setFieldData('oxtransstatus', 'OK');
                $this->save();
                break;

            case "AMZ_AUTH_OR_CAPT_DECLINED":
                $remark = self::AMAZON_REMARK_DECLINED;
                if (!empty($data['result']['response'])) {
                    $response = is_string($data['result']['response']) ?
                        PhpHelper::jsonToArray($data['result']['response']) :
                        $data['result']['response'];

                    $remark .= ' (' . $response['reasonCode'] . ')';
                }
                $this->_setFieldData('oxtransstatus', 'NOT_FINISHED');
                $this->_setFieldData('oxfolder', $folderProblems);
                $this->_setFieldData('osc_amazon_remark', $remark);
                $this->save();
                break;
        }
    }

    /**
     * Whether the order was finalized in the shop, but its Amazon Pay checkout was not completed yet: the
     * customer was sent to Amazon Pay (Express) and the completion of the Checkout Session is still open.
     * IPNs must not change such an order before the checkout is completed (by the customer's return or by
     * PendingCheckoutService), otherwise the completion would be skipped as "already paid".
     *
     * @return bool
     */
    public function isAmazonPayCheckoutPending(): bool
    {
        /** @var string|null $transStatus */
        $transStatus = $this->getFieldData('oxtransstatus');
        /** @var string|null $remark */
        $remark = $this->getFieldData('osc_amazon_remark');
        /** @var string|null $transId */
        $transId = $this->getFieldData('oxtransid');

        return (string)$transStatus === 'NOT_FINISHED'
            && (string)$remark === Constants::ORDER_REMARK_PENDING
            && (string)$transId === '';
    }

    /**
     * Whether Amazon Pay has already charged or authorized this order, or the authorization is still pending.
     * A failed or declined payment does not count: the customer may pay the order again then.
     *
     * @return bool
     */
    public function hasAmazonPayCharge(): bool
    {
        /** @var string|null $chargeId */
        $chargeId = $this->getFieldData('oxtransid');
        $chargeId = (string)$chargeId;
        /** @var string|null $remark */
        $remark = $this->getFieldData('osc_amazon_remark');
        $remark = (string)$remark;

        return $chargeId !== '' &&
            strpos($remark, self::AMAZON_REMARK_ERROR) !== 0 &&
            strpos($remark, self::AMAZON_REMARK_DECLINED) !== 0;
    }

    /**
     * Just a helper to allow mock injection for testing
     * @return AmazonService
     */
    public function getAmazonService(): AmazonService
    {
        if ($this->amazonService == null) {
            $this->setAmazonService(OxidServiceProvider::getAmazonService());
            return $this->amazonService;
        }
        return $this->amazonService;
    }

    /**
     * @param AmazonService $amazonService
     * @return void
     */
    public function setAmazonService(AmazonService $amazonService)
    {
        $this->amazonService = $amazonService;
    }

    /**
     * @param string $oxid
     * @return bool
     */
    public function isAmazonOrder(string $oxid = ''): bool
    {
        $oxid = $oxid ?: $this->getId();
        if (!$oxid) {
            return false;
        }

        /** @var string $paymentId */
        $paymentId = $this->getFieldData('oxpaymenttype');
        return Constants::isAmazonPayment($paymentId);
    }

    /**
     * @inheritdoc
     * TODO: check in Oxid 7 if the base methods has updated parameter typehints
     */
    public function delete($oxid = null)
    {
        $config = new Config();

        $oxid = $oxid ?: $this->getId();
        if (!$oxid || !$this->load($oxid)) {
            return false;
        }

        if ($this->isAmazonOrder($oxid) && $config->automatedCancelActivated()) {
            if (!$this->canDeleteAmazonOrder($oxid)) {
                return false;
            }
            try {
                OxidServiceProvider::getAmazonService()->processCancel($oxid);
            } catch (InputException $e) {
                return false;
            }
            $repository = oxNew(LogRepository::class);
            $repository->deleteLogMessageByOrderId($oxid);
        }
        return parent::delete();
    }

    /**
     * @param string $oxid
     * @return bool
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    private function canDeleteAmazonOrder(string $oxid = ''): bool
    {
        $oxid = $oxid ?: $this->getId();
        if (!$oxid) {
            return false;
        }

        $repository = oxNew(LogRepository::class);
        $logMessage = $repository->findLogMessageForOrderId($oxid);

        if (
            isset($logMessage[0]['OSC_AMAZON_RESPONSE_MSG']) &&
            in_array(
                $logMessage[0]['OSC_AMAZON_RESPONSE_MSG'],
                [
                    'Captured',
                    'Completed & Captured',
                    'Refunded',
                    // leading to errors when 2 step capture is active
                    'RefundInitiated',
                ]
            )
        ) {
            /** @var string $deleteError */
            $deleteError = Registry::getLang()->translateString('OSC_AMAZONPAY_DELETE_ERROR');
            Registry::getUtilsView()->addErrorToDisplay($deleteError);
            $amazonConfig = oxNew(Config::class);
            if ($amazonConfig->getAmazonPayLogging()) {
                $logger = new Logger();
                $logger->log(
                    LogLevel::ERROR,
                    Registry::getLang()->translateString(
                        'OSC_AMAZONPAY_DELETE_ERROR',
                        1
                    ) . PHP_EOL .
                    'Response: ' . $logMessage[0]['OSC_AMAZON_RESPONSE_MSG'] . PHP_EOL
                );
            }
            return false;
        }
        return true;
    }
}
