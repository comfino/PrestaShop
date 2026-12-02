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

namespace Comfino\Tests\Unit\Configuration;

use Comfino\Configuration\ConfigManager;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * The merchant switch that lets the ComfinoPay SDK show shoppers its statistics consent control: a local, shop-scoped
 * option, effective only together with the shopper journey statistics, sent to the SDK in both frontend configs.
 */
class ConsentControlConfigTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    /**
     * The merchant decides whether shoppers are asked, so ComfinoPay can never switch it remotely.
     */
    public function testOptionIsLocalShopScopedAndOffByDefault()
    {
        $this->assertNotContains('COMFINO_TRACKING_CONSENT_CONTROL', ConfigManager::ACCESSIBLE_CONFIG_OPTIONS);
        $this->assertNotContains('COMFINO_TRACKING_CONSENT_CONTROL', ConfigManager::GLOBAL_CONFIG_OPTIONS);
        $this->assertFalse(ConfigManager::getDefaultValue('COMFINO_TRACKING_CONSENT_CONTROL'));
    }

    /**
     * @dataProvider switchesProvider
     */
    public function testControlNeedsShopperJourneyStatistics($trackingConsent, $consentControl, $expected)
    {
        \Configuration::updateValue('COMFINO_PAYWALL_TRACKING_CONSENT', $trackingConsent);
        \Configuration::updateValue('COMFINO_TRACKING_CONSENT_CONTROL', $consentControl);
        TestState::resetConfigManagers();

        $this->assertSame($expected, ConfigManager::isConsentControlEnabled());
    }

    public function switchesProvider()
    {
        return [
            'both on' => ['1', '1', true],
            'statistics off' => ['0', '1', false],
            'control off' => ['1', '0', false],
            'both off' => ['0', '0', false],
        ];
    }

    public function testBothFrontendConfigsCarryTheSetting()
    {
        $this->assertContains(
            "'consentControl' => ConfigManager::isConsentControlEnabled(),",
            file_get_contents(self::ROOT . '/src/Main.php')
        );
        $this->assertContains(
            "'consentControl' => ConfigManager::isConsentControlEnabled(),",
            file_get_contents(self::ROOT . '/src/View/FrontendManager.php')
        );
    }

    /**
     * The widget config is filtered by the shared key allowlist, which must keep the setting.
     */
    public function testWidgetConfigAllowlistKeepsTheSetting()
    {
        $this->assertSame(
            ['consentControl' => true],
            \Comfino\Common\Frontend\ProductWidgetScriptHelper::buildConfig(['consentControl' => true])
        );
    }

    public function testSettingsFormAndUpgradeHaveTheOption()
    {
        $this->assertContains("'name' => 'COMFINO_TRACKING_CONSENT_CONTROL',", file_get_contents(self::ROOT . '/src/View/SettingsForm.php'));
        $this->assertContains("'COMFINO_TRACKING_CONSENT_CONTROL' => false", file_get_contents(self::ROOT . '/upgrade/init-4.5.0.php'));
    }

    protected function setUp()
    {
        parent::setUp();
        TestState::reset();
    }

    protected function tearDown()
    {
        TestState::reset();
        parent::tearDown();
    }
}
