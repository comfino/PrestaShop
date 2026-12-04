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

use Comfino\Order\PaymentRequestGuard;
use PHPUnit\Framework\TestCase;

/**
 * Only a form POST from the shop's own pages may create an order in the payment controller.
 */
class PaymentRequestGuardTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    /**
     * @dataProvider requestProvider
     */
    public function testRequest($method, $secFetchSite, $allowed)
    {
        $this->assertSame($allowed, PaymentRequestGuard::isAllowed($method, $secFetchSite));
    }

    public function requestProvider()
    {
        return [
            'same-origin POST' => ['POST', 'same-origin', true],
            'same-site POST' => ['POST', 'same-site', true],
            'POST typed by the shopper' => ['POST', 'none', true],
            'POST from a browser without the header' => ['POST', null, true],
            'lower-case method' => ['post', 'same-origin', true],
            'cross-site POST' => ['POST', 'cross-site', false],
            'cross-site POST, odd case' => ['POST', ' Cross-Site ', false],
            'GET link' => ['GET', 'cross-site', false],
            'same-origin GET' => ['GET', 'same-origin', false],
            'GET without the header' => ['GET', null, false],
            'HEAD' => ['HEAD', null, false],
            'no method' => ['', null, false],
        ];
    }

    /**
     * The check runs before the controller reads the request or the cart, and a refused request is sent back to the
     * checkout instead of creating an order.
     */
    public function testPaymentControllerChecksTheRequestFirst()
    {
        $controller = file_get_contents(self::ROOT . '/controllers/front/payment.php');
        $guardCall = strpos($controller, 'PaymentRequestGuard::isAllowed($requestMethod, $secFetchSite)');

        $this->assertNotFalse($guardCall);
        $this->assertLessThan(strpos($controller, 'ApiClient::pinCheckoutTrackId('), $guardCall);
        $this->assertLessThan(strpos($controller, '$cart = $this->context->cart;'), $guardCall);
        $this->assertLessThan(strpos($controller, '->validateOrder('), $guardCall);
        $this->assertContains("\$_SERVER['HTTP_SEC_FETCH_SITE']", $controller);
    }

    /**
     * PrestaShop 1.7+ renders the payment option's own form as POST; PrestaShop 1.6 submits the module's form.
     */
    public function testCheckoutFormsPost()
    {
        $this->assertContains(
            '<form id="comfino-payment-form" method="post"',
            file_get_contents(self::ROOT . '/views/templates/front/payment.tpl')
        );
        $this->assertContains('->setInputs([', file_get_contents(self::ROOT . '/src/Main.php'));
    }
}
