<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

namespace OxidSolutionCatalysts\AmazonPay\Core;

use Exception;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Exception\DatabaseErrorException;
use OxidEsales\Eshop\Core\Exception\StandardException;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Core\Theme;
use OxidSolutionCatalysts\AmazonPay\Core\Helper\PhpHelper;
use OxidSolutionCatalysts\AmazonPay\Core\Provider\OxidServiceProvider;
use OxidSolutionCatalysts\AmazonPay\Model\User;

/**
 * Amazon Pay getters for templates
 *
 * @mixin \OxidEsales\Eshop\Core\ViewConfig
 */
class ViewConfig extends ViewConfig_parent
{
    /**
     * is this a "Flow"-Theme Compatible Theme?
     * @var boolean
     * @deprecated variable will be removed because it only played a role in the Smarty template engine context.
     */
    protected ?bool $isFlowCompatibleTheme = null;

    /**
     * is this a "Wave"-Theme Compatible Theme?
     * @var boolean
     * @deprecated variable will be removed because it only played a role in the Smarty template engine context.
     */
    protected ?bool $isWaveCompatibleTheme = null;

    /**
     * @var string
     */
    public $signature = '';

    /**
     * @return Config
     */
    public function getAmazonConfig(): Config
    {
        return Registry::get(Config::class);
    }

    /**
     * Attributes of the Amazon Pay loader script for the consent management platform, escaped. Empty if no
     * consent management platform is configured: then checkout.js is included directly.
     *
     * @return string
     */
    public function getAmazonPayCmpScriptAttributes(): string
    {
        return $this->getAmazonConfig()->getCmpScriptAttributes()->toHtml();
    }

    /**
     * URL of the consent queue script (amazonpay-consent.js), with its modification time against stale caches
     *
     * @return string
     */
    public function getAmazonPayConsentScriptUrl(): string
    {
        $file = 'js/amazonpay-consent.js';
        $url = (string)$this->getModuleUrl('osc_amazonpay', $file);
        $path = (string)$this->getModulePath('osc_amazonpay', $file);
        $mtime = is_file($path) ? filemtime($path) : false;

        return $mtime ? $url . '?' . $mtime : $url;
    }

    /**
     * @return bool
     */
    public function isAmazonActive(): bool
    {
        $config = $this->getAmazonConfig();
        $blIsActive = true;
        try {
            $config->checkHealth();
        } catch (StandardException $ex) {
            $blIsActive = false;
        }
        return $blIsActive;
    }

    /**
     * @return bool
     */
    public function displayExpressInPDP(): bool
    {
        return $this->getAmazonConfig()->displayExpressInPDP();
    }

    /**
     * @return bool
     */
    public function useExclusion(): bool
    {
        return $this->getAmazonConfig()->useExclusion();
    }

    /**
     * @return bool
     */
    public function socialLoginDeactivated(): bool
    {
        return $this->getAmazonConfig()->socialLoginDeactivated();
    }

    /**
     * @return bool
     */
    public function displayExpressInMiniCartAndModal(): bool
    {
        return $this->getAmazonConfig()->displayExpressInMiniCartAndModal();
    }

    /**
     * @return string
     */
    public function getAmazonSessionId(): string
    {
        return OxidServiceProvider::getAmazonService()->getCheckoutSessionId();
    }

    /**
     * @return bool
     */
    public function isAmazonSessionActive(): bool
    {
        return OxidServiceProvider::getAmazonService()->isAmazonSessionActive();
    }

    /**
     * Get webhook controller url
     *
     * @return string
     */
    public function getCancelAmazonPaymentUrl(): string
    {
        return $this->getSelfLink() . 'cl=amazoncheckout&fnc=cancelAmazonPayment';
    }

    /**
     * Template getter isAmazonPaymentPossible
     *
     * @param string $paymentId
     * @return boolean
     */
    public function isAmazonPaymentPossible(string $paymentId = ''): bool
    {
        if ($paymentId === '') {
            /** @var string $paymentId */
            $paymentId = Registry::getSession()->getVariable('paymentid') ?? '';
        }
        return (
            Registry::getSession()->getVariable('sShipSet') &&
            Constants::isAmazonPayment($paymentId)
        );
    }

    /**
     * Template getter getAmazonPaymentId
     *
     * @return string
     */
    public function getAmazonPaymentId(): string
    {
        return Constants::PAYMENT_ID;
    }

    public function getAmazonExpressPaymentId(): string
    {
        return Constants::PAYMENT_ID_EXPRESS;
    }

    public function isAmazonPaymentId(string $paymentId): bool
    {
        return Constants::isAmazonPayment($paymentId);
    }

    /**
     * @param string $oxid
     * @return bool
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function isAmazonExclude(string $oxid = ''): bool
    {
        return $this->getAmazonConfig()->isAmazonExcluded($oxid);
    }

    /**
     * Template variable getter. Check if is a Flow Theme Compatible Theme
     *
     * @return boolean
     *
     * @deprecated method will be removed because it only played a role in the Smarty template engine context.
     */
    public function isFlowCompatibleTheme(): bool
    {
        if (is_null($this->isFlowCompatibleTheme)) {
            $this->isFlowCompatibleTheme = $this->isThemeBasedOn('flow');
        }
        return $this->isFlowCompatibleTheme;
    }

    /**
     * Template variable getter. Check if is a Wave Theme Compatible Theme
     *
     * @return boolean
     *
     * @deprecated method will be removed because it only played a role in the Smarty template engine context.
     */
    public function isWaveCompatibleTheme(): bool
    {
        if (is_null($this->isWaveCompatibleTheme)) {
            $this->isWaveCompatibleTheme = $this->isThemeBasedOn('wave');
        }
        return $this->isWaveCompatibleTheme;
    }

    /**
     * Template variable getter. Check if is a ??? Theme Compatible Theme
     *
     * @param string $themeId
     *
     * @return boolean
     *
     * @deprecated method will be removed because it only played a role in the Smarty template engine context.
     */
    protected function isThemeBasedOn(string $themeId): bool
    {
        $result = false;
        if ($themeId) {
            $theme = oxNew(Theme::class);
            $theme->load($theme->getActiveThemeId());
            // check active theme or parent theme
            if (
                $theme->getActiveThemeId() === $themeId ||
                $theme->getInfo('parentTheme') === $themeId
            ) {
                $result = true;
            }
        }
        return $result;
    }

    public function getPaymentDescriptor(): string
    {
        $amazonSession = OxidServiceProvider::getAmazonService()->getCheckoutSession();
        return $amazonSession['response']['paymentPreferences'][0]['paymentDescriptor'];
    }

    /**
     * Template variable getter. Get payload in JSON Format
     *
     * @param string|null $anid
     * @return string
     * @throws Exception
     */
    public function getPayloadExpress(?string $anid = null): string
    {
        /** @var string $anid */
        $anid = $anid ?: (string)Registry::getRequest()->getRequestParameter('anid');
        $payload = new Payload();
        $payload->setCheckoutReviewReturnUrl($anid);
        $payload->setCheckoutResultReturnUrlExpress();
        $payload->setStoreId();
        $payload->addScopes([
            "name",
            "email",
            "phoneNumber",
            "billingAddress"
        ]);

        $amazonConfig = $this->getAmazonConfig();
        $payload->setAddressRestrictions($amazonConfig->getPossibleAddresses());
        $payload->setPlatformId($amazonConfig->getPlatformId());

        $payloadData = $payload->getData();
        /** @var string $payloadJSON */
        $payloadJSON = json_encode($payloadData, JSON_UNESCAPED_UNICODE);
        $payloadJSON = $payloadJSON ?: '';
        $this->signature = $this->getSignature($payloadJSON);
        return $payloadJSON;
    }

    /**
     * Template variable getter. Get payload in JSON Format
     *
     * @return string
     * @throws Exception
     */
    public function getPayload(): string
    {
        $amazonConfig = $this->getAmazonConfig();

        /** @var User $user */
        $user = $this->getUser();
        $payload = new Payload();
        $payload->setCheckoutResultReturnUrl();
        $payload->setStoreId();
        $payload->addScopes([
            "name",
            "email",
            "phoneNumber",
            "billingAddress"
        ]);

        $paymentIntent = 'Authorize';
        $canHandlePendingAuth = true;
        if (OxidServiceProvider::getAmazonClient()->getModuleConfig()->isOneStepCapture()) {
            $paymentIntent = 'AuthorizeWithCapture';
            $canHandlePendingAuth = false;
        }
        $payload->setPaymentIntent($paymentIntent);
        $payload->setCanHandlePendingAuthorization($canHandlePendingAuth);

        $delAddress = OxidServiceProvider::getDeliveryAddressService();
        $address = $delAddress->getTempDeliveryAddressAddress();
        if ($address->getId()) {
            $payload->setAddressDetailsFromDeliveryAddress($address);
        } else {
            $payload->setAddressDetails($user);
        }

        $payload->setPlatformId($amazonConfig->getPlatformId());

        $payload->setCurrencyCode($amazonConfig->getPresentmentCurrency());
        $session = Registry::getSession();
        $basket = $session->getBasket();
        $payload->setPaymentDetailsChargeAmount(PhpHelper::getMoneyValue($basket->getPrice()->getBruttoPrice()));

        $activeShop = Registry::getConfig()->getActiveShop();
        /** @var string $oxcompany */
        $oxcompany = $activeShop->getFieldData('oxcompany');
        /** @var string $oxordersubject */
        $oxordersubject = $activeShop->getFieldData('oxordersubject');
        $payload->setMerchantStoreName($oxcompany);
        $payload->setNoteToBuyer($oxordersubject);
        $payloadData = $payload->getData();
        /** @var string $payloadJSON */
        $payloadJSON = json_encode($payloadData, JSON_UNESCAPED_UNICODE);
        $payloadJSON = $payloadJSON ?: '';
        $this->signature = $this->getSignature($payloadJSON);
        return $payloadJSON;
    }

    /**
     * Template variable getter. Get payload in JSON Format for Sign In
     *
     * @return string
     * @throws Exception
     */
    public function getPayloadSignIn(): string
    {
        $payload = new Payload();
        $payload->setSignInReturnUrl();
        $payload->setSignInCancelUrl();
        $payload->setStoreId();
        $payload->addSignInScopes([
            "name",
            "email",
            "postalCode",
            "shippingAddress",
            "billingAddress",
            "phoneNumber"
        ]);

        $amazonConfig = $this->getAmazonConfig();
        $payload->setPlatformId($amazonConfig->getPlatformId());

        $payloadData = $payload->getData();
        /** @var string $payloadJSON */
        $payloadJSON = json_encode($payloadData, JSON_UNESCAPED_UNICODE);
        $payloadJSON = $payloadJSON ?: '';
        $this->signature = $this->getSignature($payloadJSON);
        return $payloadJSON;
    }

    /**
     * Template variable getter. Get Signature for Payload
     *
     * @param string $payload
     * @return string
     * @throws Exception
     */
    public function getSignature(string $payload): string
    {
        try {
            return OxidServiceProvider::getAmazonClient()->generateButtonSignature($payload);
        } catch (Exception $exception) {
            $amazonConfig = oxNew(Config::class);
            if ($amazonConfig->getAmazonPayLogging()) {
                $logger = new Logger();
                $logger->log('ERROR', $exception->getMessage(), [$exception]);
            }
            return '';
        }
    }

    /**
     * Note: added because of missing method error in article templates
     * @return string
     */
    public function getSessionChallengeToken(): string
    {
        return Registry::getSession()->getSessionChallengeToken();
    }

    /**
     * Note added because of missing method error in article templates
     */
    public function getConfig(): \OxidEsales\Eshop\Core\Config
    {
        return Registry::getConfig();
    }

    public function isUserLoggedIn(): bool
    {
        $user = Registry::getSession()->getUser();
        if (!$user) {
            return false;
        }
        return true;
    }
}
