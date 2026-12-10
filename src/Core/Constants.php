<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

namespace OxidSolutionCatalysts\AmazonPay\Core;

/**
 * Amazon Pay module constants
 */
class Constants
{
    /**
     * @var string Payment ID
     */
    const PAYMENT_ID = 'oxidamazon';

    /**
     * @var string Payment ID
     */
    const PAYMENT_ID_EXPRESS = 'oxidamazonexpress';

    /**
     * @var string Module ID
     */
    const MODULE_ID = 'osc_amazonpay';

    /**
     * @var string Amazon checkout session id param name
     */
    const SESSION_CHECKOUT_ID = 'amzn-checkout-sess';

    /**
     * @var string temp amazon delivery address id used to display delivery address in checkout
     */
    const SESSION_TEMP_DELIVERY_ADDRESS_ID = 'amazondeladrid';

    /**
     * @var string Amazon checkout session param name deliveryaddr
     */
    const SESSION_DELIVERY_ADDR = 'amazondeladr';


    /**
     * @var string Amazon checkout id request param name
     */
    const CHECKOUT_REQUEST_PARAMETER_ID = 'amazonCheckoutSessionId';

    /**
     * @var string Amazon checkout buyer token param name
     */
    const CHECKOUT_REQUEST_BUYER_TOKEN = 'buyerToken';

    /**
     * @var string Amazon Plattform ID
     */
    const PLATTFORM_ID = 'A1O8CIV1A24A6X';

    /**
     * @var string Session Active
     */
    const CHECKOUT_OPEN = 'Open';

    /**
     * @var string States of a Checkout Session, besides CHECKOUT_OPEN
     */
    const CHECKOUT_COMPLETED = 'Completed';
    const CHECKOUT_CANCELED = 'Canceled';

    /**
     * @var string Remark of an order whose Amazon Pay payment is not completed yet (oxorder.osc_amazon_remark).
     * Kept here, not in Model\Order: referencing a class of the module's extension chain directly would load
     * it before the shop resolved the chain.
     */
    const ORDER_REMARK_PENDING = 'AmazonPay Authorisation pending';

    /**
     * @var string Object type of the log entry that links an order to its Checkout Session, written when the
     * customer is sent to Amazon Pay to finish an Express checkout
     */
    const LOG_OBJECT_TYPE_CHECKOUT_SESSION = 'CHECKOUT_SESSION';

    /**
     * Express checkout: minutes the module waits for the customer to come back from Amazon Pay before it
     * completes the Checkout Session itself (module setting amazonPayPendingCheckoutMinutes)
     */
    const PENDING_CHECKOUT_MINUTES_DEFAULT = 15;

    /**
     * Amazon Pay cancels a Checkout Session that is not completed within 24 hours. The module stops a bit
     * earlier, so a run does not race with the cancellation.
     */
    const PENDING_CHECKOUT_MAX_MINUTES = 23 * 60;

    /**
     * Order folder (oxorder.oxfolder) for successfully authorised or captured Amazon Pay orders
     * (module setting amazonPayOrderFolderNew), used when the setting is empty or names a folder
     * the shop does not have (config option aOrderfolder)
     */
    const ORDER_FOLDER_NEW_DEFAULT = 'ORDERFOLDER_NEW';

    /**
     * Order folder (oxorder.oxfolder) for pending, failed or declined Amazon Pay payments
     * (module setting amazonPayOrderFolderProblems), fallback as for ORDER_FOLDER_NEW_DEFAULT
     */
    const ORDER_FOLDER_PROBLEMS_DEFAULT = 'ORDERFOLDER_PROBLEMS';

    /**
     * Modes of the "sign in via the Amazon email address" feature
     * (module setting amazonPayLoginByEMail). The feature signs a customer into
     * an existing shop account when the Amazon account uses the same email
     * address, so it is opt-in and disabled by default.
     *
     * @var string Feature disabled: an existing shop account always ends the
     *             Amazon flow with AMAZON_PAY_USEREXISTS (default)
     */
    const LOGIN_BY_EMAIL_OFF = '0';

    /**
     * @var string Only accounts without a password (guest accounts) are signed
     *             in. No existing password protection can be bypassed this way.
     */
    const LOGIN_BY_EMAIL_GUEST_ONLY = '1';

    /**
     * @var string Every customer account is signed in, including
     *             password-protected ones
     */
    const LOGIN_BY_EMAIL_ALL = '2';

    /**
     * Recipients of the refund / cancellation confirmation mails
     * (module settings amazonPayRefundMailRecipient and
     * amazonPayCancelMailRecipient)
     *
     * @var string No mail at all (default)
     */
    const MAIL_RECIPIENT_NONE = '0';

    /**
     * @var string Mail to the customer (oxorder.oxbillemail)
     */
    const MAIL_RECIPIENT_CUSTOMER = '1';

    /**
     * @var string Mail to the shop owner (oxshops.oxowneremail)
     */
    const MAIL_RECIPIENT_OWNER = '2';

    /**
     * @var string Mail to customer and shop owner
     */
    const MAIL_RECIPIENT_BOTH = '3';

    /**
     * Backend action a refund was triggered by. Decides which confirmation mail
     * is sent: the cancellation flow sends its own mail covering both the
     * cancellation and the refunded amount, so it suppresses the refund mail and
     * the customer receives one mail instead of two.
     *
     * @var string Refund button in the order overview
     */
    const REFUND_CONTEXT_REFUND = 'refund';

    /**
     * @var string Removing/cancelling a single order article
     */
    const REFUND_CONTEXT_ARTICLE = 'article';

    /**
     * @var string Cancelling the order in the order list
     */
    const REFUND_CONTEXT_CANCEL = 'cancel';

    /**
     * @var array Error responses on CHARGE
     */
    const CHARGE_ERROR_CODES = [
        'TransactionAmountExceeded',
        'InvalidChargePermissionStatus',
        'SoftDeclined',
        'HardDeclined',
        'TransactionCountExceeded',
        'PaymentMethodNotAllowed',
        'AmazonRejected',
        'MFANotCompleted',
        'TransactionTimedOut',
        'ProcessingFailure',
    ];

    public static function isAmazonPayment(string $paymentId): bool
    {
        return !empty(self::PAYMENT_DESCRIPTIONS[$paymentId]);
    }

    public static function isAmazonExpressPayment(string $paymentId): bool
    {
        return ($paymentId === self::PAYMENT_ID_EXPRESS && self::isAmazonPayment($paymentId));
    }

    public static function getPaymentIds(): array
    {
        return array_keys(self::PAYMENT_DESCRIPTIONS);
    }

    /**
     * @var array default Payment-Descriptions
     */
    const PAYMENT_DESCRIPTIONS = [
        self::PAYMENT_ID => [
            'en' => [
                'title' => 'AmazonPay',
                'desc' => '<div>AmazonPay</div>'
            ],
            'de' => [
                'title' => 'AmazonPay',
                'desc' => '<div>AmazonPay</div>'
            ]
        ],
        self::PAYMENT_ID_EXPRESS => [
            'en' => [
                'title' => 'AmazonPay Express',
                'desc' => '<div>AmazonPay Express</div>'
            ],
            'de' => [
                'title' => 'AmazonPay Express',
                'desc' => '<div>AmazonPay Express</div>'
            ]
        ],
    ];
}
