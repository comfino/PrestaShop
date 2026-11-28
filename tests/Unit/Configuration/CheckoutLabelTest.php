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
use Comfino\Configuration\RemoteValueValidator;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * Checkout payment label built from financial product names, and the standalone calculator mode of the widget: option
 * tiers, label rules and validation of remote writes.
 */
class CheckoutLabelTest extends TestCase
{
    const PUBLIC_NAMES = ['PAY_LATER' => 'Kup teraz, zapłać później', 'INSTALLMENTS_ZERO_PERCENT' => 'Raty 0%', 'LEASING' => 'Leasing'];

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

    /**
     * The five display options are remotely writable and shop-scoped.
     */
    public function testDisplayOptionsAreRemotelyWritableAndShopScoped()
    {
        $options = [
            'COMFINO_PAYMENT_TEXT_ENABLED',
            'COMFINO_CHECKOUT_PRODUCT_TYPES',
            'COMFINO_CHECKOUT_PRODUCT_TYPES_ORDER',
            'COMFINO_WIDGET_DISABLE_BANNER',
            'COMFINO_WIDGET_CALCULATOR_TRIGGER_SELECTOR',
        ];

        foreach ($options as $optionName) {
            $this->assertContains($optionName, ConfigManager::ACCESSIBLE_CONFIG_OPTIONS, $optionName);
            $this->assertNotContains($optionName, ConfigManager::GLOBAL_CONFIG_OPTIONS, $optionName);
            $this->assertNotNull(ConfigManager::getDefaultValue($optionName), $optionName);
        }
    }

    public function testCustomTextIsUsedWhenEnabled()
    {
        $this->store(['COMFINO_PAYMENT_TEXT_ENABLED' => '1', 'COMFINO_PAYMENT_TEXT' => 'Raty z ComfinoPay', 'COMFINO_CHECKOUT_PRODUCT_TYPES' => 'PAY_LATER']);

        $this->assertSame('Raty z ComfinoPay', ConfigManager::getPaymentMethodLabelText(self::PUBLIC_NAMES));
        $this->assertSame('Raty z ComfinoPay', ConfigManager::getPaymentMethodLabel());
    }

    public function testProductNamesInPriorityOrderWhenTextIsDisabled()
    {
        $this->store(['COMFINO_PAYMENT_TEXT_ENABLED' => '', 'COMFINO_PAYMENT_TEXT' => 'ComfinoPay', 'COMFINO_CHECKOUT_PRODUCT_TYPES' => 'PAY_LATER,INSTALLMENTS_ZERO_PERCENT']);

        $this->assertSame('Raty 0% | Kup teraz, zapłać później', ConfigManager::getPaymentMethodLabelText(self::PUBLIC_NAMES));
        $this->assertSame(['INSTALLMENTS_ZERO_PERCENT', 'PAY_LATER'], ConfigManager::getPaymentMethodLabel());
    }

    public function testTextIsTheFallbackWithoutSelectedProductsOrNames()
    {
        $this->store(['COMFINO_PAYMENT_TEXT_ENABLED' => '', 'COMFINO_PAYMENT_TEXT' => 'ComfinoPay', 'COMFINO_CHECKOUT_PRODUCT_TYPES' => '']);

        $this->assertSame('ComfinoPay', ConfigManager::getPaymentMethodLabelText(self::PUBLIC_NAMES));
        $this->assertSame('ComfinoPay', ConfigManager::getPaymentMethodLabel());

        $this->store(['COMFINO_CHECKOUT_PRODUCT_TYPES' => 'PAY_LATER']);

        $this->assertSame('ComfinoPay', ConfigManager::getPaymentMethodLabelText([]), 'Names not available.');
    }

    public function testAtMostTwoProductsAreUsed()
    {
        $this->assertSame(
            ['INSTALLMENTS_ZERO_PERCENT', 'PAY_LATER'],
            ConfigManager::sortByCheckoutPriority(['LEASING', 'PAY_LATER', 'INSTALLMENTS_ZERO_PERCENT'])
        );
        $this->assertSame(
            ['INSTALLMENTS_ZERO_PERCENT', 'PAY_LATER', 'LEASING', 'UNKNOWN_TYPE'],
            ConfigManager::sortByCheckoutPriority(['UNKNOWN_TYPE', 'LEASING', 'PAY_LATER', 'INSTALLMENTS_ZERO_PERCENT'], false)
        );
    }

    public function testRemoteWritesKeepOnlyProductTypeCodes()
    {
        $sanitized = RemoteValueValidator::sanitizeForStorage([
            'COMFINO_CHECKOUT_PRODUCT_TYPES' => 'PAY_LATER,<script>,LEASING,BLIK',
            'COMFINO_CHECKOUT_PRODUCT_TYPES_ORDER' => ['LEASING', 'bad code', 'PAY_LATER'],
        ]);

        $this->assertSame('PAY_LATER,LEASING', $sanitized['COMFINO_CHECKOUT_PRODUCT_TYPES']);
        $this->assertSame(['LEASING', 'PAY_LATER'], $sanitized['COMFINO_CHECKOUT_PRODUCT_TYPES_ORDER']);
    }

    public function testStandaloneCalculatorReachesTheWidgetConfig()
    {
        $frontendManager = file_get_contents(__DIR__ . '/../../../src/View/FrontendManager.php');

        $this->assertContains("'components' => !empty(\$settings['COMFINO_WIDGET_DISABLE_BANNER']) ? 'calculator' : null", $frontendManager);
        $this->assertContains("'triggerSelector' => (\$settings['COMFINO_WIDGET_CALCULATOR_TRIGGER_SELECTOR'] ?? '') ?: null", $frontendManager);
    }

    private function store(array $values)
    {
        foreach ($values as $name => $value) {
            \Configuration::updateValue($name, $value);
        }

        TestState::resetConfigManagers();
    }
}
