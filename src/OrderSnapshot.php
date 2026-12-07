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

namespace Comfino;

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'comfino/src/OrderManager.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/OrderRecord.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/PaywallCartSerializer.php';

/**
 * The order's cart, totals and the financing offer sent with it, answered to a verified status notification.
 *
 * The cart has exactly the shape sent with the order creation request, built from the order as it is now. No customer
 * data: product data and amounts only.
 */
class OrderSnapshot
{
    /**
     * @param string $external_id order ID received with the notification
     * @param string $status status received with the notification
     *
     * @return array response body
     *
     * @throws \Exception when the order cannot be found or the snapshot cannot be built
     */
    public static function build($external_id, $status)
    {
        if (!\Validate::isUnsignedId($external_id) || (int) $external_id === 0) {
            throw new \Exception('Invalid order id.');
        }

        $order = new \Order((int) $external_id);

        if (!\Validate::isLoadedObject($order) || $order->module !== 'comfino') {
            throw new \Exception(sprintf('ComfinoPay order not found by id: %s', $external_id));
        }

        $cart = PaywallCartSerializer::toArray(OrderManager::getShopCartFromOrder($order));
        $record = OrderRecord::get((int) $order->id);
        $currency = new \Currency((int) $order->id_currency);
        $order_state = new \OrderState((int) $order->getCurrentState(), (int) \Configuration::get('PS_LANG_DEFAULT'));

        return [
            'externalId' => (string) $external_id,
            'status' => (string) $status,
            'orderStatus' => is_string($order_state->name) && $order_state->name !== '' ? $order_state->name : null,
            'order' => [
                'totalAmount' => (int) round(round($order->total_paid, 2) * 100),
                'currency' => (string) $currency->iso_code,
                'loanType' => $record !== null && $record['loan_type'] !== '' ? $record['loan_type'] : null,
                'loanTerm' => $record !== null && $record['loan_term'] > 0 ? $record['loan_term'] : null,
            ],
            'cart' => $cart,
        ];
    }
}
