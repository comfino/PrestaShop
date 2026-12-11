<?php
/**
 * Copyright since 2007 PrestaShop SA and Contributors
 * PrestaShop is an International Registered Trademark & Property of PrestaShop SA
 *
 * NOTICE OF LICENSE
 *
 * This source file is subject to the Open Software License (OSL 3.0)
 * that is bundled with this package in the file LICENSE.md.
 * It is also available through the world-wide-web at this URL:
 * https://opensource.org/licenses/OSL-3.0
 * If you did not receive a copy of the license and are unable to
 * obtain it through the world-wide-web, please send an email
 * to license@prestashop.com so we can send you a copy immediately.
 *
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade PrestaShop to newer
 * versions in the future. If you wish to customize PrestaShop for your
 * needs please refer to https://devdocs.prestashop.com/ for more information.
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace Comfino\Order;

use Comfino\Api\Exception\NotFound;
use Comfino\Api\Exception\RequestValidationError;
use Comfino\Api\Exception\ServiceUnavailable;
use Comfino\Common\Shop\Order\OrderSnapshot;
use Comfino\Common\Shop\Order\OrderSnapshotProviderInterface;
use Comfino\Common\Shop\Order\StatusApplicationContext;
use Comfino\Common\Shop\Order\StatusManager;
use Comfino\Common\Shop\OrderStatusAdapterInterface;
use Comfino\Configuration\ConfigManager;
use Comfino\DebugLogger;
use Comfino\ErrorLogger;
use Comfino\Extended\Api\Dto\Plugin\ErrorCategory;
use Comfino\Extended\Api\Dto\Plugin\OperationContext;
use Comfino\Main;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Adapter for handling order status updates from ComfinoPay API webhooks.
 *
 * This class implements the OrderStatusAdapterInterface from the shared library
 * and provides PrestaShop-specific logic for updating order statuses based on
 * payment status changes received from ComfinoPay API.
 *
 * Supports two order identification modes:
 * - Legacy: Numeric order ID (e.g., "12345")
 * - Modern: Order reference string (e.g., "XKTARQXWV")
 *
 * Status update flow:
 * 1. Loads order by ID or reference.
 * 2. Validates order is paid via ComfinoPay.
 * 3. Maps ComfinoPay status to custom PrestaShop status.
 * 4. Applies custom status if not already in history.
 * 5. Maps to standard PrestaShop status and applies if configured.
 */
class StatusAdapter implements OrderStatusAdapterInterface, OrderSnapshotProviderInterface
{
    /** @var callable|null function (string $code, string $message): void */
    private $mismatchReporter;

    /** @var callable|null function (string $text): string */
    private $translate;

    /**
     * @param callable|null $mismatchReporter Sends an amount mismatch report (code, message); ComfinoPay error reporting by default
     * @param callable|null $translate Translates a module string; the module's translations by default
     */
    public function __construct(?callable $mismatchReporter = null, ?callable $translate = null)
    {
        $this->mismatchReporter = $mismatchReporter;
        $this->translate = $translate;
    }

    /**
     * Updates PrestaShop order status based on ComfinoPay payment status.
     *
     * This method is called by StatusNotification REST endpoint when receiving
     * status update webhooks from ComfinoPay API. It:
     * - Determines order lookup method (by ID or reference).
     * - Validates order belongs to ComfinoPay payment module.
     * - Converts ComfinoPay status to PrestaShop custom status.
     * - Applies both custom and mapped standard statuses if not already in history.
     *
     * The method avoids creating duplicate status history entries by checking
     * if the status was already applied to the order.
     *
     * @param string|int $orderId Order identifier - either numeric ID or reference string
     * @param string $status ComfinoPay payment status (e.g., "ACCEPTED", "REJECTED", "CANCELLED")
     *
     * @return void
     *
     * @throws NotFound If order not found by provided ID or reference
     * @throws RequestValidationError If order exists but is not a ComfinoPay order
     * @throws ServiceUnavailable If database error occurs during order loading
     */
    public function setStatus($orderId, $status): void
    {
        DebugLogger::logEvent(
            '[ORDER_STATUS_UPDATE]',
            'StatusAdapter::setStatus: Order status update from ComfinoPay API.',
            ['orderId' => $orderId, 'status' => $status]
        );

        $isNumericId = is_numeric($orderId) && ctype_digit((string) $orderId);
        $order = $this->loadOrder($orderId);

        $inputStatus = \Tools::strtoupper($status);

        DebugLogger::logEvent(
            '[ORDER_STATUS_UPDATE]',
            sprintf(
                "StatusAdapter::setStatus (order %s: %s, status: \"%s\", internal ID: %d)",
                $isNumericId ? 'ID' : 'reference',
                $orderId,
                $inputStatus,
                $order->id
            )
        );

        if (in_array($inputStatus, StatusManager::STATUSES, true)) {
            $customStatusNew = "COMFINO_$inputStatus";
        } else {
            return;
        }

        if ($inputStatus === StatusManager::STATUS_ACCEPTED && !$this->amountsMatch($order)) {
            // The order stays in its current state; the notification is still answered with success.
            return;
        }

        $currentInternalStatusId = (int) $order->getCurrentState();
        $newCustomStatusId = (int) \Configuration::get($customStatusNew);

        DebugLogger::logEvent(
            '[ORDER_STATUS_UPDATE]',
            "current internal status ID: $currentInternalStatusId, new custom status ID: $newCustomStatusId"
        );

        /* No cancellation guard is needed here: the shared StatusManager applies every notification inside
           StatusApplicationContext, which ShopStatusManager checks before sending a cancellation back. */
        if ($newCustomStatusId !== $currentInternalStatusId) {
            $statusIdsHistory = array_unique(array_column($order->getHistory(0), 'id_order_state'), SORT_NUMERIC);

            if (!in_array($newCustomStatusId, $statusIdsHistory, true)) {
                $order->setCurrentState($newCustomStatusId);
            }

            $statusMap = ConfigManager::getStatusMap();

            if (!array_key_exists($inputStatus, $statusMap)) {
                return;
            }

            $newInternalStatusId = (int) \Configuration::get($statusMap[$inputStatus]);

            DebugLogger::logEvent('[ORDER_STATUS_UPDATE]', "new internal status ID: $newInternalStatusId");

            if (!in_array($newInternalStatusId, $statusIdsHistory, true)) {
                $order->setCurrentState($newInternalStatusId);
            }
        }
    }

    /**
     * Cart, totals and the stored financing offer of the order, answered to a status notification.
     *
     * @param string|int $externalId Order identifier - either numeric ID or reference string
     *
     * @throws \PrestaShopDatabaseException
     * @throws \PrestaShopException
     */
    public function getOrderSnapshot($externalId): ?OrderSnapshot
    {
        $order = $this->loadOrder($externalId);

        $cart = OrderManager::getShopCartFromOrder($order, 0);
        $record = OrderRecord::get((int) $order->id);
        $currency = new \Currency((int) $order->id_currency);
        $state = new \OrderState((int) $order->getCurrentState(), (int) \Configuration::get('PS_LANG_DEFAULT'));

        return new OrderSnapshot(
            $cart,
            self::toMinorUnits($order->total_paid),
            (string) $currency->iso_code,
            $record !== null && $record['loan_type'] !== '' ? $record['loan_type'] : null,
            $record !== null && $record['loan_term'] > 0 ? $record['loan_term'] : null,
            is_string($state->name) && $state->name !== '' ? $state->name : null
        );
    }

    /**
     * Loads a ComfinoPay order by numeric ID (legacy) or by reference.
     *
     * @param string|int $orderId
     *
     * @throws NotFound If the order is not found
     * @throws RequestValidationError If the order was not paid with ComfinoPay
     * @throws ServiceUnavailable If a database error occurs
     */
    private function loadOrder($orderId): \Order
    {
        $isNumericId = is_numeric($orderId) && ctype_digit((string) $orderId);

        if ($isNumericId) {
            // Legacy path: Load by numeric ID.
            try {
                $order = new \Order((int) $orderId);
            } catch (\PrestaShopDatabaseException|\PrestaShopException $e) {
                throw new ServiceUnavailable("Order $orderId loading error.", $e->getCode(), $e);
            }
        } else {
            // New path: Load by reference using PrestaShopCollection.
            try {
                $orderCollection = new \PrestaShopCollection('Order');
                $orderCollection->where('reference', '=', $orderId)->where('module', '=', COMFINO_MODULE_NAME);
            } catch (\PrestaShopException $e) {
                throw new ServiceUnavailable("Order \"$orderId\" loading error.", $e->getCode(), $e);
            }

            $order = $orderCollection->getFirst();
        }

        if (!\Validate::isLoadedObject($order)) {
            throw new NotFound(sprintf('Order not found by %s: %s', $isNumericId ? 'id' : 'reference', $orderId));
        }

        if ($order->module !== COMFINO_MODULE_NAME) {
            // Process orders paid by ComfinoPay only.
            throw new RequestValidationError("Order $orderId is not a valid ComfinoPay order.");
        }

        return $order;
    }

    /**
     * Checks the amounts before the order is marked paid (see AmountCheck). On a mismatch the order is left as it
     * is, a private message names both amounts and one report per order goes to ComfinoPay.
     */
    private function amountsMatch(\Order $order): bool
    {
        $record = OrderRecord::get((int) $order->id);
        $notification = StatusApplicationContext::forScope(ConfigManager::getCurrentScope())->getNotificationData();
        $currency = (string) (new \Currency((int) $order->id_currency))->iso_code;
        $total = self::toMinorUnits($order->total_paid);
        $checkSince = (int) \Configuration::getGlobalValue(AmountCheck::OPTION_SINCE);
        $placedAt = strtotime((string) $order->date_add);

        $notifiedCurrency = $notification !== null ? $notification->currency : null;

        $result = AmountCheck::evaluate(
            $record['loan_amount'] ?? null,
            $total,
            $notification !== null ? $notification->orderAmount : null,
            $notifiedCurrency,
            $currency,
            $checkSince > 0 && $placedAt !== false && $placedAt >= $checkSince,
            $checkSince > 0
        );

        if ($result['ok']) {
            if (!$result['checked']) {
                DebugLogger::logEvent('[ORDER_STATUS_UPDATE]', 'Amount check skipped: order amount not recorded.', ['orderId' => $order->id]);
            }

            return true;
        }

        DebugLogger::logEvent('[ORDER_STATUS_UPDATE]', 'Amount mismatch: the order is not marked paid.', [
            'orderId' => $order->id,
            'sent' => $record['loan_amount'] ?? null,
            'total' => $total,
            'orderAmount' => $notification !== null ? $notification->orderAmount : null,
            'currency' => $currency,
            'notifiedCurrency' => $notifiedCurrency,
        ]);

        if ($record === null) {
            // An order the check applies to but without a row (the write failed): the report below is still due once.
            OrderRecord::save((int) $order->id, '', 0, null);
            $record = ['loan_type' => '', 'loan_term' => 0, 'loan_amount' => null, 'amount_mismatch_reported_at' => null];
        }

        if ($record !== null && $record['amount_mismatch_reported_at'] === null) {
            $this->addOrderMessage($order, AmountCheck::getOrderMessage(
                $record['loan_amount'],
                $total,
                $notification !== null ? $notification->orderAmount : null,
                $currency,
                $this->translate ?? [Main::class, 'translate'],
                $notifiedCurrency
            ));

            $this->reportMismatch($order, $record['loan_amount'], $total, $notification, $currency);
            OrderRecord::markMismatchReported((int) $order->id);
        }

        return false;
    }

    private function addOrderMessage(\Order $order, string $text): void
    {
        try {
            $message = new \Message();
            $message->message = $text;
            $message->id_cart = (int) $order->id_cart;
            $message->id_customer = (int) $order->id_customer;
            $message->id_order = (int) $order->id;
            $message->private = 1;
            $message->add();
        } catch (\Throwable $e) {
            // The report and the debug log still carry the amounts.
        }
    }

    private function reportMismatch(\Order $order, ?int $sent, int $total, $notification, string $currency): void
    {
        $message = AmountCheck::getReportMessage(
            (string) ($order->reference !== '' && $order->reference !== null ? $order->reference : $order->id),
            $sent,
            $total,
            $notification !== null ? $notification->orderAmount : null,
            $currency,
            $notification !== null ? $notification->currency : null
        );

        try {
            if ($this->mismatchReporter !== null) {
                ($this->mismatchReporter)(AmountCheck::REPORT_CODE, $message);

                return;
            }

            ErrorLogger::sendWarning(
                ErrorCategory::ValidationError,
                OperationContext::OrderStatusChange,
                AmountCheck::REPORT_CODE,
                $message
            );
        } catch (\Throwable $e) {
            // Reporting is best-effort.
        }
    }

    /**
     * @param float|string|int $amount
     */
    private static function toMinorUnits($amount): int
    {
        return (int) round(round((float) $amount, 2) * 100);
    }
}
