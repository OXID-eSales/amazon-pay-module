<?php

/**
 * Copyright © OXID eSales AG. All rights reserved.
 * See LICENSE file for license details.
 */

namespace OxidSolutionCatalysts\AmazonPay\Core\Repository;

use OxidEsales\Eshop\Core\DatabaseProvider;
use OxidEsales\Eshop\Core\Exception\DatabaseConnectionException;
use OxidEsales\Eshop\Core\Exception\DatabaseErrorException;
use OxidEsales\Eshop\Core\Registry;
use OxidSolutionCatalysts\AmazonPay\Core\Constants;
use OxidSolutionCatalysts\AmazonPay\Core\Logger\LogMessage;

class LogRepository
{
    const TABLE_NAME = 'amazonpaylog';

    /**
     * @param LogMessage $logMessage
     * @throws DatabaseErrorException
     * @throws DatabaseConnectionException
     * @psalm-suppress InternalMethod
     *
     * @return void
     */
    public function saveLogMessage(LogMessage $logMessage)
    {
        $uid = Registry::getUtilsObject()->generateUID();

        $sql = 'INSERT IGNORE INTO ' . self::TABLE_NAME . ' (
                `OSC_AMAZON_PAYLOGID`,
                `OSC_AMAZON_OXSHOPID`,
                `OSC_AMAZON_OXUSERID`,
                `OSC_AMAZON_OXORDERID`,
                `OSC_AMAZON_RESPONSE_MSG`,
                `OSC_AMAZON_STATUS_CODE`,
                `OSC_AMAZON_REQUEST_TYPE`,
                `OSC_AMAZON_IDENTIFIER`,
                `OSC_AMAZON_CHARGE_ID`,
                `OSC_AMAZON_CHARGE_PERMISSION_ID`,
                `OSC_AMAZON_OBJECT_ID`,
                `OSC_AMAZON_OBJECT_TYPE`
                ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)';

        DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->execute($sql, [
            $uid,
            $logMessage->getShopId(),
            $logMessage->getUserId(),
            $logMessage->getOrderId(),
            $logMessage->getResponseMessage(),
            $logMessage->getStatusCode(),
            $logMessage->getRequestType(),
            $logMessage->getIdentifier(),
            $logMessage->getChargeId(),
            $logMessage->getChargePermissionId(),
            $logMessage->getObjectId(),
            $logMessage->getObjectType()
        ]);
    }

    /**
     * @param string $userId
     * @return array
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function findLogMessageForUserId(string $userId): array
    {
        return DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getAll(
            'SELECT * FROM ' . self::TABLE_NAME . ' WHERE OSC_AMAZON_OXUSERID = ? ORDER BY OXTIMESTAMP',
            [$userId]
        );
    }

    /**
     * @param string $identifier
     * @return array
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function findLogMessageForIdentifier(string $identifier): array
    {
        return DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getAll(
            'SELECT * FROM ' . self::TABLE_NAME . ' WHERE OSC_AMAZON_IDENTIFIER = ? ORDER BY OXTIMESTAMP',
            [$identifier]
        );
    }

    /**
     * @param string $amazonObjectId
     * @return array
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function findLogMessageForAmazonObjectId(string $amazonObjectId): array
    {
        return DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getAll(
            'SELECT * FROM ' . self::TABLE_NAME . ' WHERE OSC_AMAZON_OBJECT_ID = ? ORDER BY OXTIMESTAMP',
            [$amazonObjectId]
        );
    }

    /**
     * @param string $chargePermissionId
     * @param string $orderBy
     * @return array
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function findLogMessageForChargePermissionId(
        string $chargePermissionId,
        string $orderBy = 'OXTIMESTAMP'
    ): array {
        $allowedColumns = [
            'OXTIMESTAMP',
            'OSC_AMAZON_PAYLOGID',
            'OSC_AMAZON_STATUS_CODE',
            'OSC_AMAZON_REQUEST_TYPE',
        ];
        if (!in_array($orderBy, $allowedColumns, true)) {
            $orderBy = 'OXTIMESTAMP';
        }

        return DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getAll(
            'SELECT * FROM ' . self::TABLE_NAME . ' WHERE OSC_AMAZON_CHARGE_PERMISSION_ID = ? ORDER BY ' . $orderBy,
            [$chargePermissionId]
        );
    }

    /**
     * @param string $orderId
     * @return array
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function findLogMessageForOrderId(string $orderId): array
    {
        return DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getAll(
            'SELECT * FROM ' . self::TABLE_NAME . ' WHERE OSC_AMAZON_OXORDERID = ? ORDER BY OXTIMESTAMP DESC',
            [$orderId]
        );
    }

    /**
     * @param string $chargeId
     * @return array
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function findLogMessageForChargeId(string $chargeId): array
    {
        return DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getAll(
            'SELECT * FROM ' . self::TABLE_NAME . ' WHERE OSC_AMAZON_CHARGE_ID = ? ORDER BY OXTIMESTAMP',
            [$chargeId]
        );
    }

    /**
     * @param string $chargeId
     * @return string
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function findOrderIdByChargeId(string $chargeId): string
    {
        $orderId = '';

        $logMessages = $this->findLogMessageForChargeId($chargeId);

        foreach ($logMessages as $logMessage) {
            if (isset($logMessage['OSC_AMAZON_OXORDERID']) && $logMessage['OSC_AMAZON_OXORDERID'] !== 'no basket') {
                $orderId = $logMessage['OSC_AMAZON_OXORDERID'];
                break;
            }
        }

        return $orderId;
    }

    /**
     * Links an order to its Checkout Session. Written when the customer is sent to Amazon Pay to finish an
     * Express checkout, before Amazon Pay knows the order: if the customer does not come back, this is the
     * only way to find the order of the Checkout Session (PendingCheckoutService, IPNs).
     *
     * @param string $orderId
     * @param string $checkoutSessionId
     * @param string $userId
     * @param string $shopId
     * @return void
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function saveCheckoutSessionForOrder(
        string $orderId,
        string $checkoutSessionId,
        string $userId,
        string $shopId
    ) {
        $logMessage = new LogMessage();
        $logMessage->setUserId($userId);
        $logMessage->setOrderId($orderId);
        $logMessage->setShopId($shopId);
        $logMessage->setRequestType('amazonpay');
        $logMessage->setResponseMessage('Redirect to Amazon Pay');
        $logMessage->setStatusCode('200');
        $storedId = self::packCheckoutSessionId($checkoutSessionId);
        if ($storedId === '') {
            return;
        }
        $logMessage->setIdentifier($storedId);
        $logMessage->setChargeId('null');
        $logMessage->setChargePermissionId('null');
        $logMessage->setObjectId($storedId);
        $logMessage->setObjectType(Constants::LOG_OBJECT_TYPE_CHECKOUT_SESSION);

        $this->saveLogMessage($logMessage);
    }

    /**
     * @param string $orderId
     * @return string the Checkout Session the customer was sent to Amazon Pay with, '' if none
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function findCheckoutSessionIdByOrderId(string $orderId): string
    {
        /** @var string|false $checkoutSessionId */
        $checkoutSessionId = DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getOne(
            'SELECT OSC_AMAZON_OBJECT_ID FROM ' . self::TABLE_NAME
            . ' WHERE OSC_AMAZON_OXORDERID = ? AND OSC_AMAZON_OBJECT_TYPE = ?'
            . ' ORDER BY OXTIMESTAMP DESC LIMIT 1',
            [$orderId, Constants::LOG_OBJECT_TYPE_CHECKOUT_SESSION]
        );

        return self::unpackCheckoutSessionId((string)$checkoutSessionId);
    }

    /**
     * The id columns of the log table hold 32 characters, a Checkout Session id is a UUID with 36. It is
     * stored without the dashes, which leaves exactly 32 hex digits.
     *
     * @param string $checkoutSessionId
     * @return string '' if the id does not fit
     */
    public static function packCheckoutSessionId(string $checkoutSessionId): string
    {
        $packed = str_replace('-', '', $checkoutSessionId);
        if (preg_match('/^[0-9a-f]{32}$/i', $packed)) {
            return $packed;
        }

        return strlen($checkoutSessionId) <= 32 ? $checkoutSessionId : '';
    }

    /**
     * @param string $storedId
     * @return string
     */
    public static function unpackCheckoutSessionId(string $storedId): string
    {
        if (!preg_match('/^[0-9a-f]{32}$/i', $storedId)) {
            return $storedId;
        }

        return substr($storedId, 0, 8) . '-' . substr($storedId, 8, 4) . '-' . substr($storedId, 12, 4) . '-'
            . substr($storedId, 16, 4) . '-' . substr($storedId, 20);
    }

    /**
     * Express orders whose Amazon Pay checkout is not completed yet (see Order::isAmazonPayCheckoutPending()),
     * finalized in the shop between $from and $until (oxorderdate), newest first
     *
     * @param string $from Y-m-d H:i:s
     * @param string $until Y-m-d H:i:s
     * @param int $shopId
     * @return string[] order ids
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function findPendingCheckoutOrderIds(string $from, string $until, int $shopId): array
    {
        $rows = DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->getAll(
            'SELECT OXID FROM oxorder'
            . ' WHERE OXSHOPID = ? AND OXPAYMENTTYPE = ? AND OXTRANSSTATUS = ? AND OSC_AMAZON_REMARK = ?'
            . " AND (OXTRANSID = '' OR OXTRANSID IS NULL)"
            . ' AND OXORDERDATE >= ? AND OXORDERDATE <= ?'
            . ' ORDER BY OXORDERDATE DESC',
            [
                $shopId,
                Constants::PAYMENT_ID_EXPRESS,
                'NOT_FINISHED',
                Constants::ORDER_REMARK_PENDING,
                $from,
                $until
            ]
        );

        return array_map(static function (array $row): string {
            return (string)$row['OXID'];
        }, $rows);
    }

    /**
     * @param string $orderId
     * @param string $remark
     * @param string $transStatus
     * @param string $chargeId
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     *
     * @return void
     */
    public function markOrderPaid(
        string $orderId,
        string $remark,
        string $transStatus = 'OK',
        string $chargeId = ''
    ) {
        $sql = 'UPDATE oxorder SET OXPAID = ?, OXTRANSSTATUS = ?, OSC_AMAZON_REMARK = ?, OXTRANSID= ? WHERE OXID=?';
        DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->execute(
            $sql,
            [
                date('Y-m-d H:i:s'),
                $transStatus,
                $remark,
                $chargeId,
                $orderId
            ]
        );
    }

    /**
     * @param string $orderId
     * @param string $transStatus
     * @param string $chargeId
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     *
     * @return void
     */
    public function updateOrderStatus(string $orderId, string $transStatus = 'OK', string $chargeId = '')
    {
        $sql = 'UPDATE oxorder SET OXTRANSSTATUS = ?, OXTRANSID= ? WHERE OXID=?';
        DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->execute(
            $sql,
            [
                $transStatus,
                $chargeId,
                $orderId
            ]
        );
    }

    /**
     * @param string $orderId
     * @return void
     * @throws DatabaseConnectionException
     * @throws DatabaseErrorException
     */
    public function deleteLogMessageByOrderId(string $orderId)
    {
        $sql = 'DELETE FROM ' . self::TABLE_NAME . ' WHERE OSC_AMAZON_OXORDERID = ?';
        DatabaseProvider::getDb(DatabaseProvider::FETCH_MODE_ASSOC)->execute(
            $sql,
            [$orderId]
        );
    }
}
