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

namespace Comfino\Tests\Unit\Api;

use Comfino\Api\ApiService;
use Comfino\Api\PaywallTokenEndpoint;
use Comfino\Extended\Auth\PaywallAuthTokenGenerator;
use PHPUnit\Framework\TestCase;

/**
 * PW1/PW2: the paywalltoken front controller gives the shopper's own checkout a fresh paywall auth token, so the SDK can
 * rebuild the paywall iframe after the 15-minute token lifetime instead of loading a 401.
 */
class PaywallTokenControllerTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';
    const WIDGET_KEY = '0f1e2d3c-4b5a-6978-8796-a5b4c3d2e1f0';
    const API_KEY = 'test-api-key';
    const CSRF = 'csrf-123';

    public function testIssuesAFreshTokenForTheShopsWidgetKey()
    {
        list($status, $body) = $this->respond();

        $this->assertSame(200, $status);
        $this->assertSame(['authToken'], array_keys($body));

        $raw = base64_decode($body['authToken'], true);

        $this->assertSame(76, strlen($raw));

        $timestamp = unpack('J', substr($raw, 0, 8))[1];

        $this->assertLessThanOrEqual(5, abs(time() - $timestamp));
        $this->assertSame(self::WIDGET_KEY, substr($raw, 40));
        $this->assertSame(
            hash_hmac('sha3-256', substr($raw, 0, 8) . self::WIDGET_KEY, self::API_KEY, true),
            substr($raw, 8, 32)
        );
    }

    /**
     * @dataProvider rejectedRequestProvider
     */
    public function testRejectsWithABare403(array $overrides)
    {
        $this->assertSame([403, []], $this->respond($overrides));
    }

    public function rejectedRequestProvider()
    {
        return [
            'GET' => [['method' => 'GET']],
            'missing token' => [['postedToken' => '']],
            'wrong token' => [['postedToken' => 'csrf-124']],
            'no expected token' => [['expectedToken' => '', 'postedToken' => '']],
            'module inactive' => [['moduleActive' => false]],
            'no loaded cart' => [['cartLoaded' => false]],
            'payment not available' => [['paymentIsAvailable' => false]],
            'availability check throws' => [['paymentIsAvailable' => 'throw']],
            'token cannot be built' => [['token' => '']],
            'generator throws' => [['token' => 'throw']],
        ];
    }

    public function testDoesNotRunTheAvailabilityCheckForARejectedRequest()
    {
        $checked = false;

        PaywallTokenEndpoint::respond(
            'POST',
            true,
            true,
            self::CSRF,
            'wrong',
            static function () use (&$checked) {
                $checked = true;

                return true;
            },
            static function () {
                return 'token';
            }
        );

        $this->assertFalse($checked);
    }

    public function testControllerIsRegisteredPostOnlyAndNeverCached()
    {
        $controller = file_get_contents(self::ROOT . '/controllers/front/paywalltoken.php');

        $this->assertContains("'paywalltoken'", file_get_contents(self::ROOT . '/comfino.php'));
        $this->assertContains('class ComfinoPaywalltokenModuleFrontController extends ModuleFrontController', $controller);
        $this->assertContains('Cache-Control: no-store', $controller);
        $this->assertContains('PaywallTokenEndpoint::respond(', $controller);
        $this->assertContains('Main::paymentIsAvailable(', $controller);
        $this->assertContains("Tools::getValue('token')", $controller);
    }

    public function testCheckoutConfigCarriesAuthTokenUrl()
    {
        $main = file_get_contents(self::ROOT . '/src/Main.php');

        $this->assertContains("'authTokenUrl' => ApiService::getControllerUrl('paywalltoken')", $main);
        $this->assertContains("'selectionToken' => \\Tools::getToken(false)", $main);
        $this->assertSame('https://shop.test/module/comfino/paywalltoken', ApiService::getControllerUrl('paywalltoken'));
    }

    /**
     * @return array{0: int, 1: array<string, string>}
     */
    private function respond(array $overrides = [])
    {
        $options = array_merge(
            [
                'method' => 'POST',
                'moduleActive' => true,
                'cartLoaded' => true,
                'expectedToken' => self::CSRF,
                'postedToken' => self::CSRF,
                'paymentIsAvailable' => true,
                'token' => null,
            ],
            $overrides
        );

        return PaywallTokenEndpoint::respond(
            $options['method'],
            $options['moduleActive'],
            $options['cartLoaded'],
            $options['expectedToken'],
            $options['postedToken'],
            static function () use ($options) {
                if ($options['paymentIsAvailable'] === 'throw') {
                    throw new \RuntimeException('API down');
                }

                return $options['paymentIsAvailable'];
            },
            static function () use ($options) {
                if ($options['token'] === 'throw') {
                    throw new \RuntimeException('no keys');
                }

                return $options['token'] ?? PaywallAuthTokenGenerator::generateAuthToken(self::WIDGET_KEY, self::API_KEY);
            }
        );
    }
}
