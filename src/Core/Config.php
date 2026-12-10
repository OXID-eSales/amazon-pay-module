<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

namespace OxidSolutionCatalysts\AmazonPay\Core;

use Exception;
use OxidEsales\Eshop\Application\Model\Country;
use OxidEsales\Eshop\Application\Model\DeliverySetList;
use OxidEsales\Eshop\Application\Model\Payment;
use OxidEsales\Eshop\Application\Model\User;
use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Exception\DatabaseErrorException;
use OxidEsales\Eshop\Core\Exception\StandardException;
use OxidEsales\Eshop\Core\Registry;
use OxidEsales\Eshop\Application\Model\CountryList;
use OxidSolutionCatalysts\AmazonPay\Core\Provider\OxidServiceProvider;
use stdClass;

/**
 * Class Config
 */
class Config
{
    /**
     * all languages supported by Amazonpay
     *
     * @var array
     */
    protected $amazonLanguages = [
        'en' => 'en_GB',
        'de' => 'de_DE',
        'fr' => 'fr_FR',
        'it' => 'it_IT',
        'es' => 'es_ES'
    ];

    /**
     * Amazonpay default language
     *
     * @var string
     */
    protected $amazonDefaultLanguage = 'de';

    /**
     * all currencies supported by Amazonpay
     * @link https://amazonpaycheckoutintegrationguide.s3.amazonaws.com/amazon-pay-checkout/multi-currency-integration.html
     *
     * @var array
     */
    protected $amazonCurrencies = [
        'AUD',
        'GBP',
        'DKK',
        'EUR',
        'HKD',
        'JPY',
        'NZD',
        'NOK',
        'ZAR',
        'SEK',
        'CHF',
        'USD'
    ];

    /**
     * Amazonpay Ledger currency
     * @link https://developer.amazon.com/de/docs/amazon-pay-checkout/multi-currency-integration.html
     *
     * @var string
     */
    protected $amazonLedgerCurrency = 'EUR';

    /**
     * returns Country.
     *
     * @var array|null
     */
    protected $countryList = null;

    /**
     * is AmazonPayExpress as Paymentmethod active
     *
     * @var bool|null
     */
    protected $bIsAmazonExpressActive = null;

    /**
     * Checks if module configuration is valid
     *
     * @return void
     * @throws StandardException
     */
    public function checkHealth()
    {
        if (
            !$this->getPrivateKey() ||
            !$this->getPublicKeyId() ||
            !$this->getMerchantId() ||
            !$this->getStoreId() ||
            !$this->getPresentmentCurrency()
        ) {
            throw new StandardException('OSC_AMAZONPAY_ERR_CONF_INVALID');
        }
    }

    /**
     * @return bool
     */
    public function isSandbox(): bool
    {
        return (bool)Registry::getConfig()->getConfigParam('blAmazonPaySandboxMode');
    }

    public function getAmazonPayLogging(): bool
    {
        return (bool)Registry::getConfig()->getConfigParam('blAmazonPayLogging');
    }

    /**
     * @return bool
     */
    public function isOneStepCapture(): bool
    {
        return Registry::getConfig()->getConfigParam('amazonPayCapType') !== '2';
    }

    /**
     * @return bool
     */
    public function isTwoStepCapture(): bool
    {
        return Registry::getConfig()->getConfigParam('amazonPayCapType') === '2';
    }

    /**
     * @return string
     */
    public function getPrivateKey(): string
    {
        /** @var string $sAmazonPayPrivateKey */
        $sAmazonPayPrivateKey = Registry::getConfig()->getConfigParam('sAmazonPayPrivKey');
        return $sAmazonPayPrivateKey;
    }

    /**
     * @return string
     */
    public function getFakePrivateKey(): string
    {
        return str_repeat('*', 10);
    }

    /**
     * @return string
     */
    public function getPublicKeyId(): string
    {
        /** @var string $sAmazonPayPubKeyId */
        $sAmazonPayPubKeyId = Registry::getConfig()->getConfigParam('sAmazonPayPubKeyId');
        return $sAmazonPayPubKeyId;
    }

    /**
     * @return string
     */
    public function getMerchantId(): string
    {
        /** @var string $sAmazonPayMerchantId */
        $sAmazonPayMerchantId = Registry::getConfig()->getConfigParam('sAmazonPayMerchantId');
        return $sAmazonPayMerchantId;
    }

    /**
     * @return string
     */
    public function getStoreId(): string
    {
        /** @var string $sAmazonPayStoreId */
        $sAmazonPayStoreId = Registry::getConfig()->getConfigParam('sAmazonPayStoreId');
        return $sAmazonPayStoreId;
    }

    /**
     * @return string
     */
    public function getCheckoutLanguage(): string
    {
        $lang = Registry::getLang();
        $langAbbr = $lang->getLanguageAbbr();
        return $this->amazonLanguages[$langAbbr] ?? $this->amazonLanguages[$this->amazonDefaultLanguage];
    }

    /**
     * @return string
     */
    public function getPresentmentCurrency(): string
    {
        $currencyAbbr = '';

        $shopCurrency = Registry::getConfig()->getActShopCurrencyObject();

        if (in_array($shopCurrency->name, $this->amazonCurrencies)) {
            $currencyAbbr = $shopCurrency->name;
        }
        return $currencyAbbr;
    }

    /**
     * @return string
     */
    public function getLedgerCurrency(): string
    {
        return $this->amazonLedgerCurrency;
    }

    /**
     * @return array
     */
    public function getPossiblePresentmentCurrenciesAbbr(): array
    {
        $result = [];
        $shopCurrencies = Registry::getConfig()->getCurrencyArray();
        foreach ($shopCurrencies as $shopCurrency) {
            $currencyAbbr = $shopCurrency->name;
            if (in_array($currencyAbbr, $this->amazonCurrencies)) {
                $result[] = $currencyAbbr;
            }
        }
        return $result;
    }

    /**
     * @return array
     */
    public function getPossibleAddresses(): array
    {
        return array_fill_keys($this->getCountryList(), new stdClass());
    }

    /**
     * @return string
     */
    public function getPaymentRegion(): string
    {
        return 'eu'; //todo also add in tpl
    }

    /**
     * @return string
     */
    public function getIPNUrl(): string
    {
        $config = Registry::getConfig();
        return html_entity_decode(sprintf(
            '%sindex.php?cl=amazondispatch&action=ipn&shp=%s',
            $config->getCurrentShopUrl(false),
            $config->getShopId()
        ));
    }

    /**
     * @return bool
     */
    public function useExclusion(): bool
    {
        return (bool)Registry::getConfig()->getConfigParam('blAmazonPayUseExclusion');
    }

    /**
     * Whether the customer is told that the shipping method was changed to one that can be paid with
     * Amazon Pay (message AMAZON_PAY_LASTSHIPSETNOTVALID). The change itself happens either way.
     *
     * @return bool
     */
    public function showShipSetChangeNotice(): bool
    {
        $value = Registry::getConfig()->getConfigParam('blAmazonPayShowShipSetChangeNotice');

        // not saved yet (module not reactivated after the update): keep showing the notice
        return $value === null ? true : (bool)$value;
    }

    /**
     * @return bool
     */
    public function socialLoginDeactivated(): bool
    {
        return (bool)Registry::getConfig()->getConfigParam('blAmazonSocialLoginDeactivated');
    }

    /**
     * Mode of the "sign in via the Amazon email address" feature, see the
     * Constants::LOGIN_BY_EMAIL_* modes. Unknown values are treated as "off"
     * so that a broken setting can never enable a sign-in.
     *
     * @return string
     */
    public function getLoginByEMailMode(): string
    {
        $mode = (string)Registry::getConfig()->getConfigParam('amazonPayLoginByEMail');

        return in_array(
            $mode,
            [Constants::LOGIN_BY_EMAIL_GUEST_ONLY, Constants::LOGIN_BY_EMAIL_ALL],
            true
        ) ? $mode : Constants::LOGIN_BY_EMAIL_OFF;
    }

    /**
     * @return bool
     */
    public function isLoginByEMailGuestOnly(): bool
    {
        return $this->getLoginByEMailMode() === Constants::LOGIN_BY_EMAIL_GUEST_ONLY;
    }

    /**
     * @return bool
     */
    public function isLoginByEMailForAllAccounts(): bool
    {
        return $this->getLoginByEMailMode() === Constants::LOGIN_BY_EMAIL_ALL;
    }

    /**
     * Express checkout: minutes the module waits for the customer to come back from Amazon Pay before
     * PendingCheckoutService completes the Checkout Session itself. Between 1 and
     * Constants::PENDING_CHECKOUT_MAX_MINUTES, default Constants::PENDING_CHECKOUT_MINUTES_DEFAULT.
     *
     * @return int
     */
    public function getPendingCheckoutMinutes(): int
    {
        return self::sanitizePendingCheckoutMinutes(
            Registry::getConfig()->getConfigParam('amazonPayPendingCheckoutMinutes')
        );
    }

    /**
     * @param mixed $value
     * @return int
     */
    public static function sanitizePendingCheckoutMinutes($value): int
    {
        if (!is_numeric($value) || (int)$value < 1) {
            return Constants::PENDING_CHECKOUT_MINUTES_DEFAULT;
        }

        return min((int)$value, Constants::PENDING_CHECKOUT_MAX_MINUTES);
    }

    /**
     * Script attributes for the consent management platform (module setting amazonPayCmpScriptAttributes).
     * Empty: checkout.js is included directly, as before.
     *
     * @return CmpScriptAttributes
     */
    public function getCmpScriptAttributes(): CmpScriptAttributes
    {
        $value = Registry::getConfig()->getConfigParam('amazonPayCmpScriptAttributes');

        return new CmpScriptAttributes(is_string($value) ? $value : '');
    }

    /**
     * Order folder for successfully authorised or captured Amazon Pay orders.
     * Default Constants::ORDER_FOLDER_NEW_DEFAULT.
     *
     * @return string
     */
    public function getOrderFolderNew(): string
    {
        return self::sanitizeOrderFolder(
            Registry::getConfig()->getConfigParam('amazonPayOrderFolderNew'),
            Constants::ORDER_FOLDER_NEW_DEFAULT,
            $this->getShopOrderFolders()
        );
    }

    /**
     * Order folder for pending, failed or declined Amazon Pay payments.
     * Default Constants::ORDER_FOLDER_PROBLEMS_DEFAULT.
     *
     * @return string
     */
    public function getOrderFolderProblems(): string
    {
        return self::sanitizeOrderFolder(
            Registry::getConfig()->getConfigParam('amazonPayOrderFolderProblems'),
            Constants::ORDER_FOLDER_PROBLEMS_DEFAULT,
            $this->getShopOrderFolders()
        );
    }

    /**
     * Names of the order folders of the shop (keys of the config option aOrderfolder),
     * the folders the order folder settings can choose from
     *
     * @return string[]
     */
    public function getShopOrderFolders(): array
    {
        $folders = Registry::getConfig()->getConfigParam('aOrderfolder');

        return is_array($folders) ? array_map('strval', array_keys($folders)) : [];
    }

    /**
     * An order folder setting must name a folder of the shop; otherwise the order would
     * vanish from the folder selection of the order list. An empty or unknown value falls back
     * to the default. Without folder list (aOrderfolder not set) any non-empty value is kept.
     *
     * @param mixed $value
     * @param string $default
     * @param string[] $shopFolders
     * @return string
     */
    public static function sanitizeOrderFolder($value, string $default, array $shopFolders): string
    {
        $value = is_string($value) ? trim($value) : '';
        if ($value === '') {
            return $default;
        }
        if ($shopFolders !== [] && !in_array($value, $shopFolders, true)) {
            return $default;
        }

        return $value;
    }

    /**
     * Recipients of the refund confirmation mail, see the
     * Constants::MAIL_RECIPIENT_* modes. Unknown values are treated as "no mail".
     *
     * @return string
     */
    public function getRefundMailRecipient(): string
    {
        return $this->sanitizeMailRecipient(
            (string)Registry::getConfig()->getConfigParam('amazonPayRefundMailRecipient')
        );
    }

    /**
     * Recipients of the cancellation confirmation mail, see the
     * Constants::MAIL_RECIPIENT_* modes. Unknown values are treated as "no mail".
     *
     * @return string
     */
    public function getCancelMailRecipient(): string
    {
        return $this->sanitizeMailRecipient(
            (string)Registry::getConfig()->getConfigParam('amazonPayCancelMailRecipient')
        );
    }

    /**
     * @param string $mode
     * @return string one of the Constants::MAIL_RECIPIENT_* modes
     */
    private function sanitizeMailRecipient(string $mode): string
    {
        return in_array(
            $mode,
            [
                Constants::MAIL_RECIPIENT_CUSTOMER,
                Constants::MAIL_RECIPIENT_OWNER,
                Constants::MAIL_RECIPIENT_BOTH,
            ],
            true
        ) ? $mode : Constants::MAIL_RECIPIENT_NONE;
    }

    /**
     * @return bool
     */
    public function automatedRefundActivated(): bool
    {
        return (bool)Registry::getConfig()->getConfigParam('blAmazonAutomatedRefundActivated');
    }

    /**
     * @return bool
     */
    public function automatedCancelActivated(): bool
    {
        return (bool)Registry::getConfig()->getConfigParam('blAmazonAutomatedCancelActivated');
    }

    /**
     * @param bool $bIsAdmin
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
     */
    public function displayExpressInPDP(bool $bIsAdmin = false): bool
    {
        return $this->displayExpressButton('blAmazonPayExpressPDP', $bIsAdmin);
    }

    /**
     * @param bool $bIsAdmin
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
     */
    public function displayExpressInMiniCartAndModal(bool $bIsAdmin = false): bool
    {
        return $this->displayExpressButton('blAmazonPayExpressMinicartAndModal', $bIsAdmin);
    }

    /**
     * @param string $sVarName
     * @param bool $bIsAdmin
     * @return bool
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
     */
    private function displayExpressButton(string $sVarName, bool $bIsAdmin = false): bool
    {
        $bShowButton = (bool)Registry::getConfig()->getConfigParam($sVarName);
        if (is_null($this->bIsAmazonExpressActive)) {
            $this->bIsAmazonExpressActive = false;
            $oPayment = oxNew(Payment::class);
            $oPayment->load(Constants::PAYMENT_ID_EXPRESS);
            $this->bIsAmazonExpressActive = $oPayment->isLoaded() &&
                $oPayment->getFieldData('oxactive');
        }
        return $bShowButton && ($this->bIsAmazonExpressActive || $bIsAdmin);
    }

    /**
     * Review page before confirming checkout
     *
     * @return string
     */
    public function checkoutReviewUrl(): string
    {

        return html_entity_decode(
            Registry::getConfig()->getCurrentShopUrl(false)
            . 'index.php?cl=amazondispatch&action=review&stoken='
            . Registry::getSession()->getSessionChallengeToken()
        );
    }

    /**
     * Confirmation page after checkout is finished
     *
     * @return string
     */
    public function checkoutResultUrl(): string
    {
        return html_entity_decode(
            Registry::getConfig()->getCurrentShopUrl(false)
            . 'index.php?cl=amazondispatch&action=result&stoken='
            . Registry::getSession()->getSessionChallengeToken()
        );
    }

    /**
     * @return string
     */
    public function signInReturnUrl(): string
    {
        return html_entity_decode(
            Registry::getConfig()->getCurrentShopUrl(false)
            . 'index.php?cl=amazondispatch&action=signin&stoken='
            . Registry::getSession()->getSessionChallengeToken()
        );
    }

    /**
     * @return string
     */
    public function signInCancelUrl(): string
    {
        return html_entity_decode(
            Registry::getConfig()->getCurrentShopUrl(false)
            . 'index.php?cl=user&stoken='
            . Registry::getSession()->getSessionChallengeToken()
        );
    }

    /**
     * Return country list
     *
     * @return array
     */
    public function getCountryList(): array
    {
        $user = oxNew(User::class);
        $user->loadActiveUser();
        $activeUser = $user;

        if ($this->countryList === null) {
            $this->countryList = [];
            $payment = oxNew(Payment::class);
            /** TODO should be variable for any amazonpay ID */
            $payment->load(Constants::PAYMENT_ID_EXPRESS);
            $allowedCountries = $payment->getCountries();
            // fallback if countries are not restricted by Paymentmethod ...
            if (!$allowedCountries) {
                $allowedCountries = [];
                $countries = oxNew(CountryList::class);
                $countries->loadActiveCountries();
                /** @var Country $allowedCountry */
                foreach ($countries as $allowedCountry) {
                    $allowedCountries[] = $allowedCountry->getId();
                }
            }
            foreach ($allowedCountries as $countryOxId) {
                // check deliverysets
                $deliverySetList = oxNew(DeliverySetList::class);
                $deliverySetData = $deliverySetList->getDeliverySetList($activeUser, $countryOxId);
                if (count($deliverySetData)) {
                    $oxidCountry = oxNew(Country::class);
                    $oxidCountry->load($countryOxId);
                    /** @var string $oxisoalpha2 */
                    $oxisoalpha2 = $oxidCountry->getFieldData('oxisoalpha2');
                    $this->countryList[$countryOxId] = $oxisoalpha2;
                }
            }
        }
        return $this->countryList;
    }

    /**
     * create a unique Id
     *
     * @return string
     */
    public function getUuid(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * PlatformId to identify the Module-Integration
     *
     * @return string
     */
    public function getPlatformId(): string
    {
        return Constants::PLATTFORM_ID;
    }

    /**
     * @param string $oxid
     * @return bool
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function isAmazonExcluded(string $oxid): bool
    {
        if (!$this->useExclusion()) {
            return false;
        }

        $session = Registry::getSession();

        $basket = $session->getBasket();

        $productIds = [];

        foreach ($basket->getContents() as $product) {
            $productIds[] = $product->getProductId();
        }

        if ($oxid !== '') {
            $productIds[] = $oxid;
        }

        $productIds = array_unique($productIds);

        if (count(array_filter($productIds)) < 1) {
            return false;
        }

        // generates the string "?,?,?,?," for an array with count() = 4 and strips the trailing comma
        $questionMarks = trim(
            str_pad(
                "",
                count($productIds) * 2,
                '?,'
            ),
            ','
        );
        $sql = "SELECT oa.OSC_AMAZON_EXCLUDE as excludeArticle,
               oc.OSC_AMAZON_EXCLUDE as excludeCategory
          FROM oxarticles oa
          JOIN oxobject2category o2c
            ON (o2c.OXOBJECTID = oa.OXID)
          JOIN oxcategories oc
            ON (oc.OXID = o2c.OXCATNID)
         WHERE oa.OXID in (" . $questionMarks . ")";

        $results = DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getAll($sql, $productIds);

        foreach ($results as $result) {
            if ($result['excludeArticle'] === '1' || $result['excludeCategory'] === '1') {
                OxidServiceProvider::getAmazonService()->unsetPaymentMethod();
                return true;
            }
        }

        return false;
    }
}
