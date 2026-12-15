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
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'comfino/src/AmountCheck.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ErrorLogger.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/OrderRecord.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/StatusApplicationContext.php';

/**
 * Class OrdersList
 *
 * @property int $id_comfino
 * @property int $id_customer
 * @property string $order_status
 * @property string $legalize_link
 * @property string $self_link
 * @property string $cancel_link
 */
class OrdersList extends ObjectModel
{
    const CREATED = 'CREATED';
    const WAITING_FOR_FILLING = 'WAITING_FOR_FILLING';
    const WAITING_FOR_CONFIRMATION = 'WAITING_FOR_CONFIRMATION';
    const WAITING_FOR_PAYMENT = 'WAITING_FOR_PAYMENT';
    const ACCEPTED = 'ACCEPTED';
    const PAID = 'PAID';
    const REJECTED = 'REJECTED';
    const RESIGN = 'RESIGN';
    const CANCELLED_BY_SHOP = 'CANCELLED_BY_SHOP';
    const CANCELLED = 'CANCELLED';

    const COMFINO_CREATED = 'COMFINO_CREATED';
    const COMFINO_WAITING_FOR_FILLING = 'COMFINO_WAITING_FOR_FILLING';
    const COMFINO_WAITING_FOR_CONFIRMATION = 'COMFINO_WAITING_FOR_CONFIRMATION';
    const COMFINO_WAITING_FOR_PAYMENT = 'COMFINO_WAITING_FOR_PAYMENT';
    const COMFINO_ACCEPTED = 'COMFINO_ACCEPTED';
    const COMFINO_PAID = 'COMFINO_PAID';
    const COMFINO_REJECTED = 'COMFINO_REJECTED';
    const COMFINO_RESIGN = 'COMFINO_RESIGN';
    const COMFINO_CANCELLED_BY_SHOP = 'COMFINO_CANCELLED_BY_SHOP';
    const COMFINO_CANCELLED = 'COMFINO_CANCELLED';

    const STATUSES = [
        self::CREATED => self::COMFINO_CREATED,
        self::WAITING_FOR_FILLING => self::COMFINO_WAITING_FOR_FILLING,
        self::WAITING_FOR_CONFIRMATION => self::COMFINO_WAITING_FOR_CONFIRMATION,
        self::WAITING_FOR_PAYMENT => self::COMFINO_WAITING_FOR_PAYMENT,
        self::ACCEPTED => self::COMFINO_ACCEPTED,
        self::REJECTED => self::COMFINO_REJECTED,
        self::PAID => self::COMFINO_PAID,
        self::RESIGN => self::COMFINO_RESIGN,
        self::CANCELLED_BY_SHOP => self::COMFINO_CANCELLED_BY_SHOP,
        self::CANCELLED => self::COMFINO_CANCELLED,
    ];

    /**
     * After setting notification status we want some statuses to change to internal PrestaShop statuses right away.
     */
    const CHANGE_STATUS_MAP = [
        self::ACCEPTED => 'PS_OS_WS_PAYMENT',
        self::CANCELLED => 'PS_OS_CANCELED',
        self::CANCELLED_BY_SHOP => 'PS_OS_CANCELED',
        self::REJECTED => 'PS_OS_CANCELED',
        self::RESIGN => 'PS_OS_CANCELED',
    ];

    const CUSTOM_ORDER_STATUSES = [
        self::COMFINO_CREATED => [
            'name' => 'Order created - waiting for payment (ComfinoPay)',
            'name_pl' => 'Zamówienie utworzone - oczekiwanie na płatność (ComfinoPay)',
            'color' => '#87b921',
            'paid' => false,
            'deleted' => false,
        ],
        self::COMFINO_WAITING_FOR_FILLING => [
            'name' => 'Waiting for form\'s filling (ComfinoPay)',
            'name_pl' => 'Oczekiwanie na wypełnienie formularza (ComfinoPay)',
            'color' => '#ffffff',
            'paid' => false,
            'deleted' => true,
        ],
        self::COMFINO_WAITING_FOR_CONFIRMATION => [
            'name' => 'Waiting for form\'s confirmation (ComfinoPay)',
            'name_pl' => 'Oczekiwanie na zatwierdzenie formularza (ComfinoPay)',
            'color' => '#ffffff',
            'paid' => false,
            'deleted' => true,
        ],
        self::COMFINO_WAITING_FOR_PAYMENT => [
            'name' => 'Waiting for payment (ComfinoPay)',
            'name_pl' => 'Oczekiwanie na płatność (ComfinoPay)',
            'color' => '#ffffff',
            'paid' => false,
            'deleted' => true,
        ],
        self::COMFINO_ACCEPTED => [
            'name' => 'Credit granted (ComfinoPay)',
            'name_pl' => 'Kredyt udzielony (ComfinoPay)',
            'color' => '#227b34',
            'paid' => true,
            'deleted' => false,
        ],
        self::COMFINO_PAID => [
            'name' => 'Paid (ComfinoPay)',
            'name_pl' => 'Zapłacono (ComfinoPay)',
            'color' => '#227b34',
            'paid' => true,
            'deleted' => true,
        ],
        self::COMFINO_REJECTED => [
            'name' => 'Credit rejected (ComfinoPay)',
            'name_pl' => 'Wniosek kredytowy odrzucony (ComfinoPay)',
            'color' => '#ba3f1d',
            'paid' => false,
            'deleted' => false,
        ],
        self::COMFINO_RESIGN => [
            'name' => 'Resigned (ComfinoPay)',
            'name_pl' => 'Odstąpiono (ComfinoPay)',
            'color' => '#ba3f1d',
            'paid' => false,
            'deleted' => false,
        ],
        self::COMFINO_CANCELLED_BY_SHOP => [
            'name' => 'Cancelled by shop (ComfinoPay)',
            'name_pl' => 'Anulowano przez sklep (ComfinoPay)',
            'color' => '#ba3f1d',
            'paid' => false,
            'deleted' => false,
        ],
        self::COMFINO_CANCELLED => [
            'name' => 'Cancelled (ComfinoPay)',
            'name_pl' => 'Anulowano (ComfinoPay)',
            'color' => '#ba3f1d',
            'paid' => false,
            'deleted' => false,
        ],
    ];

    const IGNORED_STATUSES = [
        self::WAITING_FOR_FILLING,
        self::WAITING_FOR_CONFIRMATION,
        self::WAITING_FOR_PAYMENT,
        self::PAID,
    ];

    public static $definition = [
        'table' => 'comfino_orders',
        'primary' => 'id',
        'multilang' => false,
        'fields' => [
            'id_comfino' => ['type' => self::TYPE_INT],
            'id_customer' => ['type' => self::TYPE_INT],
            'order_status' => ['type' => self::TYPE_STRING],
            'legalize_link' => ['type' => self::TYPE_STRING],
            'self_link' => ['type' => self::TYPE_STRING],
            'cancel_link' => ['type' => self::TYPE_STRING],
        ],
    ];

    /**
     * OrdersList constructor.
     *
     * @param null $id
     * @param null $id_lang
     * @param null $id_shop
     *
     * @throws PrestaShopDatabaseException
     * @throws PrestaShopException
     */
    public function __construct($id = null, $id_lang = null, $id_shop = null)
    {
        parent::__construct($id, $id_lang, $id_shop);
    }

    /**
     * Custom states after which ComfinoPay considers the financing application closed.
     */
    const TERMINAL_STATUSES = [
        self::COMFINO_CANCELLED,
        self::COMFINO_REJECTED,
        self::COMFINO_CANCELLED_BY_SHOP,
        self::COMFINO_RESIGN,
    ];

    /**
     * Statuses whose mapped states mark the order paid: the amounts are checked before they are applied.
     */
    const PAID_STATUSES = [self::ACCEPTED];

    /**
     * @param string $order_id
     * @param string $status
     * @param array $notification decoded notification payload (amounts and currency are read for the amount check)
     *
     * @return bool
     *
     * @throws Exception
     */
    public static function processState($order_id, $status, array $notification = [])
    {
        /* Every state change made here fires actionOrderStatusPostUpdate - the context tells the module's hook that
           the change comes from ComfinoPay and must not be reported back to it. */
        Comfino\StatusApplicationContext::enter();

        try {
            return self::applyState($order_id, $status, $notification);
        } finally {
            Comfino\StatusApplicationContext::leave();
        }
    }

    /**
     * Tells whether any of the given order states has ever been set on the order.
     *
     * Reads order_history directly - Order::getHistory() caches its result for the whole request, so it misses
     * states added in the meantime. The query cache is bypassed for the same reason.
     *
     * @param int $order_id
     * @param int[] $order_state_ids
     *
     * @return bool
     */
    public static function hasStateInHistory($order_id, array $order_state_ids)
    {
        $order_state_ids = self::filterIds($order_state_ids);

        if (!Validate::isUnsignedId($order_id) || (int) $order_id === 0 || !count($order_state_ids)) {
            return false;
        }

        $query = new DbQuery();
        $query->select('1')
            ->from('order_history')
            ->where('`id_order` = ' . (int) $order_id)
            ->where('`id_order_state` IN (' . implode(',', $order_state_ids) . ')');

        // getValue() appends LIMIT 1 itself, so the query must not set one.
        return (bool) Db::getInstance()->getValue($query, false);
    }

    /**
     * Returns the newest order state recorded in the order history.
     *
     * Inside actionOrderStatusPostUpdate this is still the state the order had before the change, because
     * PrestaShop adds the history row only after the hook has run.
     *
     * @param int $order_id
     *
     * @return int 0 when the order has no history
     */
    public static function getLastHistoryState($order_id)
    {
        if (!Validate::isUnsignedId($order_id) || (int) $order_id === 0) {
            return 0;
        }

        $query = new DbQuery();
        $query->select('`id_order_state`')
            ->from('order_history')
            ->where('`id_order` = ' . (int) $order_id)
            ->orderBy('`date_add` DESC, `id_order_history` DESC');

        // getValue() appends LIMIT 1 itself, so the query must not set one.
        return (int) Db::getInstance()->getValue($query, false);
    }

    /**
     * Reduces a list of IDs to unique positive integers, safe to be inlined into an IN () clause.
     *
     * @param array $ids
     *
     * @return int[]
     */
    private static function filterIds(array $ids)
    {
        return array_values(array_unique(array_filter(
            array_map('intval', $ids),
            static function ($id) { return $id > 0; }
        )));
    }

    /**
     * @param string $order_id
     * @param string $status
     * @param array $notification
     *
     * @return bool
     *
     * @throws Exception
     */
    private static function applyState($order_id, $status, array $notification)
    {
        if (in_array($status, self::IGNORED_STATUSES, true)) {
            return true;
        }

        if (!Validate::isUnsignedId($order_id) || (int) $order_id === 0) {
            throw new Exception('Invalid order id.');
        }

        $order = new OrderCore((int) $order_id);

        if (!ValidateCore::isLoadedObject($order)) {
            throw new Exception(sprintf('Order not found by id: %s', $order_id));
        }

        $internal_status_new = self::getState($status);

        if ($internal_status_new === 'PS_OS_ERROR') {
            return false;
        }

        $internal_status_current_id = (int) $order->getCurrentState();
        $internal_status_new_id = (int) Configuration::get($internal_status_new);

        if (self::hasStateInHistory($order->id, [$internal_status_new_id])) {
            // Repeated notification - the state has already been applied, so the order is left as it is.
            return true;
        }

        if ($internal_status_new_id !== $internal_status_current_id) {
            if (in_array(Tools::strtoupper($status), self::PAID_STATUSES, true) && !self::amountsMatch($order, (string) $order_id, $notification)) {
                /* Not marked paid: the order stays in its current state. Answered like an applied status - an error
                   would make ComfinoPay resend the same notification over and over. */
                return true;
            }

            $order->setCurrentState($internal_status_new_id);

            self::setSecondState($status, $order);
        }

        return true;
    }

    /**
     * Checks the amounts before the order is marked paid (see Comfino\AmountCheck). On a mismatch the order is left
     * as it is, a private message names the amounts and one report per order goes to ComfinoPay.
     *
     * @param OrderCore $order
     * @param string $external_id
     * @param array $notification
     *
     * @return bool
     */
    private static function amountsMatch(OrderCore $order, $external_id, array $notification)
    {
        $record = Comfino\OrderRecord::get((int) $order->id);
        $sent = $record !== null ? $record['loan_amount'] : null;
        $total = (int) round(round($order->total_paid, 2) * 100);
        $currency = (string) (new Currency((int) $order->id_currency))->iso_code;
        $notified_amount = Comfino\AmountCheck::getNotifiedInt($notification, 'orderAmount');
        $notified_currency = isset($notification['currency']) && is_string($notification['currency'])
            ? Tools::strtoupper(Tools::substr(trim($notification['currency']), 0, 3))
            : null;
        $check_since = (int) Configuration::getGlobalValue(Comfino\AmountCheck::OPTION_SINCE);
        $placed_at = strtotime((string) $order->date_add);

        $result = Comfino\AmountCheck::evaluate(
            $sent,
            $total,
            $notified_amount,
            $notified_currency,
            $currency,
            $check_since > 0 && $placed_at !== false && $placed_at >= $check_since
        );

        if ($result['ok']) {
            if (!$result['checked']) {
                Comfino\ErrorLogger::logError(
                    'Amount check',
                    "Order #{$order->id}: not checked, the amount sent was not recorded (order placed before the check)."
                );
            }

            return true;
        }

        Comfino\ErrorLogger::logError(
            'Amount check',
            "Order #{$order->id}: not marked as paid, the amounts differ (sent: " . ($sent !== null ? $sent : 'none') .
            ", total: $total, reported: " . ($notified_amount !== null ? $notified_amount : 'none') . ').'
        );

        if ($record === null) {
            // An order the check applies to but without a row (the write failed): the row keeps the report mark.
            Comfino\OrderRecord::save((int) $order->id, '', 0, null);
        } elseif ($record['amount_mismatch_reported_at'] !== null) {
            // A repeated notification: already recorded on the order and reported.
            return false;
        }

        self::addPrivateMessage($order, self::getMismatchMessage(
            $sent,
            $total,
            $notified_amount,
            $currency,
            $notified_currency !== null && $notified_currency !== '' ? $notified_currency : $currency
        ));

        Comfino\ErrorLogger::sendReport(
            Comfino\AmountCheck::REPORT_CODE,
            Comfino\AmountCheck::getReportMessage($external_id, $sent, $total, $notified_amount, $currency)
        );

        Comfino\OrderRecord::markMismatchReported((int) $order->id);

        return false;
    }

    /**
     * @param int|null $sent
     * @param int $total
     * @param int|null $notified_amount
     * @param string $currency order currency
     * @param string $notified_currency currency reported by ComfinoPay (the order currency when not reported)
     *
     * @return string
     */
    private static function getMismatchMessage($sent, $total, $notified_amount, $currency, $notified_currency)
    {
        $module = Module::getInstanceByName('comfino');
        $translate = static function ($text) use ($module) {
            return $module instanceof Module ? $module->l($text) : $text;
        };
        $not_recorded = $translate('not recorded');

        return sprintf(
            $translate('ComfinoPay: the order was not marked as paid because the amounts differ. Amount sent to ComfinoPay: %s. Order amount now: %s. Amount reported by ComfinoPay: %s. Check the order before shipping it.'),
            $sent !== null ? Comfino\AmountCheck::formatAmount($sent, $currency) : $not_recorded,
            Comfino\AmountCheck::formatAmount($total, $currency),
            $notified_amount !== null ? Comfino\AmountCheck::formatAmount($notified_amount, $notified_currency) : $not_recorded
        );
    }

    /**
     * @param OrderCore $order
     * @param string $text
     *
     * @return void
     */
    private static function addPrivateMessage(OrderCore $order, $text)
    {
        try {
            $message = new Message();
            $message->message = $text;
            $message->id_cart = (int) $order->id_cart;
            $message->id_customer = (int) $order->id_customer;
            $message->id_order = (int) $order->id;
            $message->private = 1;
            $message->add();
        } catch (Exception $e) {
            // The local log and the report still carry the amounts.
            Comfino\ErrorLogger::logError('Amount check', "Order #{$order->id}: order message not added.");
        }
    }

    /**
     * @param string $state
     *
     * @return string
     */
    private static function getState($state)
    {
        $state = Tools::strtoupper($state);

        if (array_key_exists($state, self::STATUSES)) {
            return self::STATUSES[$state];
        }

        return 'PS_OS_ERROR';
    }

    private static function setSecondState($status, OrderCore $order)
    {
        if (!array_key_exists($status, self::CHANGE_STATUS_MAP)) {
            return;
        }

        if (self::wasSecondStatusSetInHistory($status, $order)) {
            return;
        }

        $order->setCurrentState(Configuration::get(self::CHANGE_STATUS_MAP[$status]));
    }

    private static function wasSecondStatusSetInHistory($status, OrderCore $order)
    {
        return self::hasStateInHistory($order->id, [Configuration::get(self::CHANGE_STATUS_MAP[$status])]);
    }
}
