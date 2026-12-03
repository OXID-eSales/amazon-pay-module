<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

namespace OxidSolutionCatalysts\AmazonPay\Core;

use Exception;
use OxidEsales\Eshop\Application\Model\Order;
use OxidEsales\Eshop\Core\Registry;
use OxidSolutionCatalysts\AmazonPay\Core\Helper\PhpHelper;
use OxidSolutionCatalysts\AmazonPay\Core\Provider\OxidServiceProvider;
use OxidSolutionCatalysts\AmazonPay\Core\Repository\LogRepository;
use OxidSolutionCatalysts\AmazonPay\Model\Order as AmazonOrder;
use Psr\Log\LoggerInterface;

/**
 * Express checkout: the shop finalizes the order, sends the customer to Amazon Pay once more, and completes
 * the Checkout Session (completeCheckoutSession) only when the customer comes back
 * (cl=amazondispatch&action=result). Amazon Pay authorises the payment before that, but does not capture it
 * and cancels the Checkout Session after 24 hours if it is not completed.
 *
 * If the customer does not come back (closed tab, app switch), the order stays "AmazonPay Authorisation
 * pending". This service completes such Checkout Sessions itself, once the customer had the configured time
 * to come back (module setting amazonPayPendingCheckoutMinutes). It is run by a cron job, see
 * Command\CompletePendingCheckoutsCommand (vendor/bin/oe-console osc:amazonpay:complete-pending-checkouts).
 */
class PendingCheckoutService
{
    public const RESULT_COMPLETED = 'completed';
    public const RESULT_STILL_PENDING = 'authorisation still pending';
    public const RESULT_ALREADY_COMPLETED = 'already completed';
    public const RESULT_CANCELED = 'canceled';
    public const RESULT_FAILED = 'failed';
    public const RESULT_RETRY = 'retry later';
    public const RESULT_SKIPPED = 'skipped';

    /**
     * Candidates checked by an IPN for a charge without a known order, to keep the IPN fast
     */
    private const IPN_CANDIDATE_LIMIT = 20;

    /** @var LogRepository */
    private $repository;

    public function __construct()
    {
        $this->repository = oxNew(LogRepository::class);
    }

    /**
     * Completes the Checkout Sessions of all Express orders of the active shop the customer did not come
     * back for in time
     *
     * @param LoggerInterface $logger
     * @return array<string, string> order number => RESULT_*
     * @throws Exception
     */
    public function completePendingCheckouts(LoggerInterface $logger): array
    {
        $config = oxNew(Config::class);
        $now = time();
        $orderIds = $this->repository->findPendingCheckoutOrderIds(
            date('Y-m-d H:i:s', $now - Constants::PENDING_CHECKOUT_MAX_MINUTES * 60),
            date('Y-m-d H:i:s', $now - $config->getPendingCheckoutMinutes() * 60),
            (int)Registry::getConfig()->getShopId()
        );

        $results = [];
        foreach ($orderIds as $orderId) {
            /** @var AmazonOrder $order */
            $order = oxNew(Order::class);
            if (!$order->load($orderId)) {
                continue;
            }
            /** @var string $orderNr */
            $orderNr = $order->getFieldData('oxordernr');
            $results[(string)$orderNr] = $this->completePendingCheckout($order, $logger);
        }

        return $results;
    }

    /**
     * @param AmazonOrder $order
     * @param LoggerInterface $logger
     * @return string RESULT_*
     */
    public function completePendingCheckout(AmazonOrder $order, LoggerInterface $logger): string
    {
        if (!$order->isAmazonPayCheckoutPending()) {
            return self::RESULT_SKIPPED;
        }

        $orderId = (string)$order->getId();
        $checkoutSessionId = $this->repository->findCheckoutSessionIdByOrderId($orderId);
        if ($checkoutSessionId === '') {
            // orders from before this module version: the Checkout Session is unknown
            return self::RESULT_SKIPPED;
        }

        $client = OxidServiceProvider::getAmazonClient();
        $session = $client->getCheckoutSession($checkoutSessionId);
        if (($session['status'] ?? 0) !== 200) {
            $logger->error(
                'Pending checkout of order ' . $order->getFieldData('oxordernr')
                . ': Checkout Session ' . $checkoutSessionId . ' not readable',
                ['orderId' => $orderId, 'response' => $session['response'] ?? '']
            );
            return self::RESULT_RETRY;
        }

        $response = (array)$session['response'];
        $state = (string)($response['statusDetails']['state'] ?? '');

        if ($state === Constants::CHECKOUT_OPEN) {
            return $this->completeCheckoutSession($order, $checkoutSessionId, $logger);
        }

        if ($state === Constants::CHECKOUT_COMPLETED) {
            return $this->adoptCompletedCheckoutSession($order, $response, $logger);
        }

        if ($state === Constants::CHECKOUT_CANCELED) {
            $reasonCode = (string)($response['statusDetails']['reasonCode'] ?? '');
            $order->updateAmazonPayOrderStatus('AMZ_AUTH_AND_CAPT_FAILED', [
                'result' => ['response' => ['reasonCode' => $reasonCode]]
            ]);
            $logger->info(
                'Pending checkout of order ' . $order->getFieldData('oxordernr')
                . ': Checkout Session canceled by Amazon Pay (' . $reasonCode . ')',
                ['orderId' => $orderId, 'identifier' => LogRepository::packCheckoutSessionId($checkoutSessionId)]
            );
            return self::RESULT_CANCELED;
        }

        return self::RESULT_RETRY;
    }

    /**
     * An IPN for a charge whose order is not known yet: the checkout was not completed, so the charge is not
     * in the log. Look for it in the Checkout Sessions of the pending Express orders.
     *
     * @param string $chargePermissionId
     * @param string $chargeId
     * @return string order id, '' if not found
     */
    public function findPendingOrderIdForCharge(string $chargePermissionId, string $chargeId): string
    {
        if ($chargePermissionId === '' && $chargeId === '') {
            return '';
        }

        $now = time();
        $orderIds = array_slice(
            $this->repository->findPendingCheckoutOrderIds(
                date('Y-m-d H:i:s', $now - Constants::PENDING_CHECKOUT_MAX_MINUTES * 60),
                date('Y-m-d H:i:s', $now),
                (int)Registry::getConfig()->getShopId()
            ),
            0,
            self::IPN_CANDIDATE_LIMIT
        );

        $client = OxidServiceProvider::getAmazonClient();
        foreach ($orderIds as $orderId) {
            $checkoutSessionId = $this->repository->findCheckoutSessionIdByOrderId($orderId);
            if ($checkoutSessionId === '') {
                continue;
            }
            $session = $client->getCheckoutSession($checkoutSessionId);
            if (($session['status'] ?? 0) !== 200) {
                continue;
            }
            $response = (array)$session['response'];
            if (
                ($chargePermissionId !== '' && ($response['chargePermissionId'] ?? '') === $chargePermissionId)
                || ($chargeId !== '' && ($response['chargeId'] ?? '') === $chargeId)
            ) {
                return $orderId;
            }
        }

        return '';
    }

    /**
     * @param AmazonOrder $order
     * @param string $checkoutSessionId
     * @param LoggerInterface $logger
     * @return string RESULT_*
     */
    protected function completeCheckoutSession(
        AmazonOrder $order,
        string $checkoutSessionId,
        LoggerInterface $logger
    ): string {
        $orderId = (string)$order->getId();
        /** @var string $orderNr */
        $orderNr = $order->getFieldData('oxordernr');
        $orderNr = (string)$orderNr;
        /** @var string $currency */
        $currency = $order->getFieldData('oxcurrency');

        $payload = new Payload();
        $payload->setCheckoutChargeAmount(PhpHelper::getMoneyValue((float)$order->getTotalOrderSum()));
        $payload->setCurrencyCode((string)$currency);
        $data = $payload->removeMerchantMetadata($payload->getData());

        $result = OxidServiceProvider::getAmazonClient()->completeCheckoutSession($checkoutSessionId, $data);
        $status = (int)($result['status'] ?? 0);
        $response = is_string($result['response'] ?? null)
            ? PhpHelper::jsonToArray($result['response'])
            : (array)($result['response'] ?? []);

        if ($status !== 200 && $status !== 202) {
            $result['orderId'] = $orderId;
            if ($status >= 400 && $status < 500) {
                // Amazon Pay refuses the completion for good, e.g. the customer did not finish the payment
                $order->updateAmazonPayOrderStatus('AMZ_AUTH_AND_CAPT_FAILED', ['result' => $result]);
                $logger->error('Pending checkout of order ' . $orderNr . ': completion refused', $result);
                return self::RESULT_FAILED;
            }
            $logger->error('Pending checkout of order ' . $orderNr . ': completion failed, retry', $result);
            return self::RESULT_RETRY;
        }

        $chargePermissionId = (string)($response['chargePermissionId'] ?? '');
        if ($chargePermissionId !== '') {
            OxidServiceProvider::getAmazonService()->updateChargePermissionMerchantMetadata(
                $chargePermissionId,
                $orderNr
            );
        }

        $data = [
            'chargeAmount' => $data['chargeAmount']['amount'] ?? '',
            'chargeId' => (string)($response['chargeId'] ?? '')
        ];
        $isOneStep = OxidServiceProvider::getAmazonClient()->getModuleConfig()->isOneStepCapture();
        if ($status === 202) {
            $order->updateAmazonPayOrderStatus('AMZ_AUTH_STILL_PENDING', $data);
        } else {
            $order->updateAmazonPayOrderStatus($isOneStep ? 'AMZ_AUTH_AND_CAPT_OK' : 'AMZ_2STEP_AUTH_OK', $data);
        }

        $state = (string)($response['statusDetails']['state'] ?? '');
        if ($state === Constants::CHECKOUT_COMPLETED && $isOneStep) {
            $state = 'Completed & Captured';
        }
        $result['orderId'] = $orderId;
        $logger->info($state, $result);
        $logger->info(
            'Pending checkout of order ' . $orderNr . ' completed by the shop, the customer did not come back'
            . ' from Amazon Pay',
            ['orderId' => $orderId, 'identifier' => LogRepository::packCheckoutSessionId($checkoutSessionId)]
        );

        return $status === 202 ? self::RESULT_STILL_PENDING : self::RESULT_COMPLETED;
    }

    /**
     * The Checkout Session was completed, but the order did not learn about it (e.g. the request of the
     * customer's return broke off after the completion): take over the state of the charge.
     *
     * @param AmazonOrder $order
     * @param array $sessionResponse
     * @param LoggerInterface $logger
     * @return string RESULT_*
     */
    protected function adoptCompletedCheckoutSession(
        AmazonOrder $order,
        array $sessionResponse,
        LoggerInterface $logger
    ): string {
        $chargeId = (string)($sessionResponse['chargeId'] ?? '');
        if ($chargeId === '') {
            return self::RESULT_RETRY;
        }

        $amazonConfig = oxNew(Config::class);
        $charge = OxidServiceProvider::getAmazonClient()->getCharge(
            $chargeId,
            [
                'x-amz-pay-Idempotency-Key' => $amazonConfig->getUuid(),
                'platformId' => $amazonConfig->getPlatformId()
            ]
        );
        if (($charge['status'] ?? 0) !== 200) {
            return self::RESULT_RETRY;
        }

        $response = (array)$charge['response'];
        $data = [
            'chargeAmount' => $response['chargeAmount']['amount'] ?? '',
            'chargeId' => $chargeId
        ];
        $state = (string)($response['statusDetails']['state'] ?? '');
        switch ($state) {
            case 'Captured':
                $order->updateAmazonPayOrderStatus('AMZ_AUTH_AND_CAPT_OK', $data);
                break;
            case 'Authorized':
                $order->updateAmazonPayOrderStatus('AMZ_2STEP_AUTH_OK', $data);
                break;
            case 'AuthorizationInitiated':
            case 'CaptureInitiated':
                $order->updateAmazonPayOrderStatus('AMZ_AUTH_STILL_PENDING', $data);
                break;
            default:
                $reasonCode = (string)($response['statusDetails']['reasonCode'] ?? '');
                $order->updateAmazonPayOrderStatus('AMZ_AUTH_OR_CAPT_DECLINED', [
                    'result' => ['response' => ['reasonCode' => $reasonCode]]
                ]);
        }

        $charge['orderId'] = (string)$order->getId();
        $logger->info($state, $charge);

        return self::RESULT_ALREADY_COMPLETED;
    }
}
