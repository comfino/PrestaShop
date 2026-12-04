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

use PHPUnit\Framework\TestCase;

/**
 * Structural guards: the product-page widget config is part of a possibly full-page-cached page, so it must carry no
 * per-visitor value, and the values must come from the uncached widgetsession controller.
 */
class WidgetCacheSafetyTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    public function testWidgetSessionControllerIsRegisteredAndNeverCached()
    {
        $controller = file_get_contents(self::ROOT . '/controllers/front/widgetsession.php');

        $this->assertContains("'widgetsession'", file_get_contents(self::ROOT . '/comfino.php'));
        $this->assertContains('no-store', $controller);
        $this->assertContains('Pragma: no-cache', $controller);
        $this->assertContains('getWidgetSessionValues', $controller);
        $this->assertContains('getWidgetCartSessionValues', $controller);
        $this->assertContains('getWidgetFlagSessionValues', $controller);
    }

    public function testCartTotalIsServedOnlyBySessionEndpoint()
    {
        $frontendManager = file_get_contents(self::ROOT . '/src/View/FrontendManager.php');
        $configManager = file_get_contents(self::ROOT . '/src/Configuration/ConfigManager.php');

        $this->assertContains("'cartTotal' => LoanSelection::getCartTotal(\$cart)", $configManager);
        $this->assertNotContains('cartTotal', $frontendManager);
        $this->assertNotContains("'CART_TOTAL'", $configManager);
        $this->assertNotContains('cartItems', $frontendManager);
        $this->assertNotContains('flagAttributes', $frontendManager);
    }

    public function testWidgetConfigCarriesNoPerVisitorValue()
    {
        $frontendManager = file_get_contents(self::ROOT . '/src/View/FrontendManager.php');
        $configManager = file_get_contents(self::ROOT . '/src/Configuration/ConfigManager.php');

        $this->assertNotContains("'LOGGING_TOKEN'", $configManager);
        $this->assertNotContains("'TRACK_ID'", $configManager);
        $this->assertNotContains("\$variables['LOGGING_TOKEN']", $frontendManager);
        $this->assertNotContains("\$variables['TRACK_ID']", $frontendManager);
    }

    public function testWidgetScriptIsLoadedFromCdnAndGetsTheSessionUrl()
    {
        $comfino = file_get_contents(self::ROOT . '/comfino.php');
        $frontendManager = file_get_contents(self::ROOT . '/src/View/FrontendManager.php');

        $this->assertContains("'comfino-widget'", $comfino);
        $this->assertContains('getProductWidgetScriptUrl()', $comfino);
        $this->assertContains("'sessionUrl' => ApiService::getControllerUrl('widgetsession'),", $frontendManager);
        // Passed through buildConfig(), so the shared key allowlist must keep it.
        $this->assertContains('sessionUrl', \Comfino\Common\Frontend\ProductWidgetScriptHelper::WIDGET_CONFIG_KEYS);
        $this->assertSame(
            ['sessionUrl' => 'https://shop.example/module/comfino/widgetsession'],
            \Comfino\Common\Frontend\ProductWidgetScriptHelper::buildConfig(['sessionUrl' => 'https://shop.example/module/comfino/widgetsession'])
        );
        $this->assertFileNotExists(self::ROOT . '/views/js/front/widget-loader.js');
        $this->assertFileNotExists(self::ROOT . '/views/js/front/widget-loader.min.js');
    }
}
