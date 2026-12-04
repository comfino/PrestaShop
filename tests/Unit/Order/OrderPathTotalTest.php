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
 *
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

namespace Comfino\Tests\Unit\Order;

use Comfino\Order\OrderManager;
use PHPUnit\Framework\TestCase;

/**
 * The order path uses the same "total" as the cart path: what the shopper pays, shipping included.
 */
class OrderPathTotalTest extends TestCase
{
    public function testOrderWithPaidShippingKeepsTheShippingInTheTotal()
    {
        $order = new \Order();
        $order->productsWithTaxes = 100.0;
        $order->productsWithoutTaxes = 81.3;
        $order->total_shipping = 15.0;
        $order->total_shipping_tax_incl = 15.0;
        $order->total_shipping_tax_excl = 12.2;
        $order->total_paid_tax_incl = 115.0;

        $cart = OrderManager::getShopCartFromOrder($order, 0);

        $this->assertSame(11500, $cart->getTotalValue());
        $this->assertSame(1500, $cart->getDeliveryCost());
        // Tax of the products only: the delivery tax is reported separately.
        $this->assertSame(1870, $cart->getTotalTaxValue());
    }

    public function testTotalFallsBackToProductsPlusShippingWithoutAPaidTotal()
    {
        $order = new \Order();
        $order->productsWithTaxes = 100.0;
        $order->productsWithoutTaxes = 100.0;
        $order->total_shipping = 10.0;
        $order->total_shipping_tax_incl = 10.0;
        $order->total_shipping_tax_excl = 10.0;

        $this->assertSame(11000, OrderManager::getShopCartFromOrder($order, 0)->getTotalValue());
    }
}
