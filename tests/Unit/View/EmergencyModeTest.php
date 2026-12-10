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

namespace Comfino\Tests\Unit\View;

use Comfino\Main;
use PHPUnit\Framework\TestCase;

/**
 * Checkout markup and local assets that keep ComfinoPay selectable when shoppers cannot load the ComfinoPay CDN, and the
 * single checkout config element.
 */
class EmergencyModeTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    public static function setUpBeforeClass()
    {
        if (!defined('_MODULE_DIR_')) {
            define('_MODULE_DIR_', '/modules/');
        }
    }

    public function testCheckoutConfigElementIsRenderedExactlyOnce()
    {
        $template = file_get_contents(self::ROOT . '/views/templates/front/payment.tpl');

        $this->assertSame(1, substr_count($template, '<script type="application/json" id="comfino-checkout-config">'));
        $this->assertSame(1, substr_count($template, 'id="comfino-checkout-config"'));
        $this->assertSame(1, substr_count($template, '<script type="application/json" id="comfino-emergency-config">'));
    }

    public function testCheckoutScriptDoesNotBlockThePage()
    {
        $template = file_get_contents(self::ROOT . '/views/templates/front/payment.tpl');

        $this->assertRegExp('/<script async [^>]*src="\{\$checkout_script_url/', $template);
    }

    public function testTemplateCarriesTheFlagInputAndTheNote()
    {
        $template = file_get_contents(self::ROOT . '/views/templates/front/payment.tpl');

        $this->assertContains('name="comfino_sdk_unavailable" type="hidden" value=""', $template);
        $this->assertContains('<p class="comfino-emergency-note">{l s="', $template);
    }

    public function testPrestaShopPaymentFormCarriesTheFlagInput()
    {
        $main = file_get_contents(self::ROOT . '/src/Main.php');

        // PrestaShop 1.7+ submits only the inputs of its own payment option form.
        $this->assertContains("['type' => 'hidden', 'name' => 'comfino_sdk_unavailable', 'value' => '']", $main);
        $this->assertContains("'sdkUnavailable' => SdkAvailability::isUnavailable()", $main);
    }

    public function testEmergencyConfigOfTheCheckout()
    {
        $config = Main::getEmergencyConfig(true, true);

        $this->assertTrue($config['checkout']);
        $this->assertTrue($config['sdkUnavailable']);
        $this->assertSame('https://shop.test/module/comfino/sdkstatus', $config['statusUrl']);
        $this->assertSame('/modules/comfino/views/img/comfino_logo.svg', $config['logoUrl']);
    }

    public function testEmergencyConfigOfTheProductPageHasNoLogo()
    {
        $config = Main::getEmergencyConfig(false, false);

        $this->assertFalse($config['checkout']);
        $this->assertFalse($config['sdkUnavailable']);
        $this->assertArrayNotHasKey('logoUrl', $config);
    }

    public function testEmergencyConfigCannotCloseTheScriptElement()
    {
        $json = Main::encodeCheckoutConfig(['statusUrl' => 'https://shop.test/</script><script>alert(1)</script>']);

        $this->assertNotContains('</script>', $json);
        $this->assertNotContains('<', $json);
    }

    public function testLocalAssetsExistAndArePubliclyReadable()
    {
        $htaccess = file_get_contents(self::ROOT . '/.htaccess');

        foreach ([
            'views/js/front/comfino-emergency.js',
            'views/js/front/comfino-emergency.min.js',
            'views/css/front/comfino-emergency.css',
            'views/img/comfino_logo.svg',
            'views/js/front/index.php',
            'views/css/front/index.php',
            'views/img/index.php',
        ] as $path) {
            $this->assertFileExists(self::ROOT . '/' . $path);
        }

        $this->assertSame(2, substr_count($htaccess, 'comfino-emergency(\.min)?\.js|comfino-emergency\.css|comfino_logo\.svg'));
    }

    public function testLogoHasNoActiveContent()
    {
        $svg = file_get_contents(self::ROOT . '/views/img/comfino_logo.svg');

        $this->assertNotRegExp('/<script|\son[a-z]+\s*=|javascript:|<foreignObject/i', $svg);
    }

    public function testStylesheetAppliesOnlyInEmergencyMode()
    {
        $css = preg_replace('#/\*.*?\*/#s', '', file_get_contents(self::ROOT . '/views/css/front/comfino-emergency.css'));

        preg_match_all('/([^{}]+)\{/', $css, $matches);

        foreach ($matches[1] as $selectorList) {
            foreach (array_map('trim', explode(',', $selectorList)) as $selector) {
                if ($selector === '.comfino-emergency-note') {
                    // Hidden by default.
                    continue;
                }

                $this->assertStringStartsWith('body.comfino-sdk-emergency ', $selector);
            }
        }
    }

    public function testScriptTalksOnlyToTheShop()
    {
        $script = file_get_contents(self::ROOT . '/views/js/front/comfino-emergency.js');

        $this->assertSame(1, substr_count($script, 'window.fetch(settings.statusUrl'));
        $this->assertSame(1, substr_count($script, "request.open('POST', settings.statusUrl"));
        $this->assertNotContains('innerHTML', $script);
        $this->assertNotContains('eval(', $script);
        $this->assertContains("credentials: 'same-origin'", $script);
    }

    public function testFailuresAreReportedWithAReason()
    {
        $script = file_get_contents(self::ROOT . '/views/js/front/comfino-emergency.js');

        $this->assertContains("const REASONS = ['load', 'stall', 'init', 'config'];", $script);
        $this->assertContains('report.reason = reason;', $script);
        // An SDK that loaded but could not start is told apart from a CDN outage by the SDK promise slot.
        $this->assertContains("finish('init')", $script);
        $this->assertNotRegExp('/\\bvar\\b/', file_get_contents(self::ROOT . '/views/js/front/comfino-emergency.min.js'));
    }

    public function testAssetsAreAddedOnCheckoutAndProductPages()
    {
        $comfino = file_get_contents(self::ROOT . '/comfino.php');

        $this->assertContains('Comfino\Main::addEmergencyAssets(true);', $comfino);
        $this->assertContains('Comfino\Main::addEmergencyAssets(false);', $comfino);
        $this->assertContains('Comfino\Main::renderEmergencyConfigElement(false)', $comfino);
    }
}
