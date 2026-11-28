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

namespace Comfino\Tests\Unit\Order;

use Comfino\Order\OrderManager;
use PHPUnit\Framework\TestCase;

/**
 * The paywall item details are asked for the cart total, the same amount as the checkout and the order.
 */
class PaywallItemDetailsAmountTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    public function testShopCartWithoutModifierEqualsTheOrderTotal()
    {
        $cart = new \Cart();
        $cart->orderTotal = 1234.56;

        $this->assertSame(123456, OrderManager::getShopCart($cart, 0)->getTotalValue());
    }

    /**
     * Passing the total as the modifier would double the amount whenever the two roundings drift apart; today it only
     * adds nothing because the modifier must be smaller than the total.
     */
    public function testTotalPassedAsModifierIsNotAnIdentity()
    {
        $cart = new \Cart();
        $cart->orderTotal = 1234.56;

        $this->assertSame(123456, OrderManager::getShopCart($cart, 123456)->getTotalValue());
        $this->assertSame(246911, OrderManager::getShopCart($cart, 123455)->getTotalValue());
    }

    public function testControllerSendsNoPriceModifier()
    {
        $controller = file_get_contents(self::ROOT . '/controllers/front/paywallitemdetails.php');

        $this->assertContains('OrderManager::getShopCart($this->context->cart, 0, $loadProductCategories)', $controller);
        $this->assertNotContains('getShopCart($this->context->cart, $loanAmount', $controller);
    }
}
