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
 * The remote write path rejects the same CSS URLs the admin form rejects, for all three options. The admin form also
 * requires a host of the shop itself.
 */
class CssUrlValidationTest extends TestCase
{
    const OPTIONS = [
        'COMFINO_PAYWALL_CUSTOM_CSS_URL',
        'COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL',
        'COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL',
    ];

    /**
     * @dataProvider urlProvider
     */
    public function testValidator($url, $valid)
    {
        $this->assertSame($valid, RemoteValueValidator::isValidCssUrl($url));
    }

    public function urlProvider()
    {
        return [
            ['', true],
            ['https://cdn.example.com/a.css', true],
            ['http://cdn.example.com/a.css', false],
            ['javascript:alert(1)', false],
            ['data:text/css,body{}', false],
            ['//cdn.example.com/a.css', false],
            ['https://', false],
            ['https://evil.com/a.css"onload="x', false],
        ];
    }

    public function testRejectedOnWriteForAllOptions()
    {
        foreach (self::OPTIONS as $option) {
            \Configuration::updateValue($option, 'https://good.example.com/a.css');

            ConfigManager::save([$option => 'javascript:alert(1)']);

            $this->assertSame('https://good.example.com/a.css', \Configuration::get($option), $option);

            ConfigManager::save([$option => 'http://bad.example.com/a.css']);

            $this->assertSame('https://good.example.com/a.css', \Configuration::get($option), $option);

            ConfigManager::save([$option => 'https://new.example.com/b.css']);

            $this->assertSame('https://new.example.com/b.css', \Configuration::get($option), $option);
        }
    }

    /**
     * @dataProvider shopCssUrlProvider
     */
    public function testBackOfficeCssUrl($url, $allowHttp, $problem)
    {
        $this->assertSame(
            $problem,
            RemoteValueValidator::getShopCssUrlProblem($url, ['myshop.pl', 'myshop.pl:443', 'media.myshop.pl'], $allowHttp)
        );
    }

    public function shopCssUrlProvider()
    {
        return [
            'empty' => ['', false, null],
            'shop domain' => ['https://myshop.pl/themes/a.css', false, null],
            'host in upper case' => ['https://MYSHOP.PL/a.css', false, null],
            'shop domain with port' => ['https://myshop.pl:8443/a.css', false, null],
            'media server' => ['https://media.myshop.pl/a.css', false, null],
            'shop domain only in the path' => ['https://evil.example/myshop.pl.css', false, RemoteValueValidator::CSS_URL_FOREIGN_HOST],
            'shop domain as a prefix of a foreign host' => ['https://myshop.pl.evil.example/a.css', false, RemoteValueValidator::CSS_URL_FOREIGN_HOST],
            'shop domain in the user part' => ['https://myshop.pl@evil.example/a.css', false, RemoteValueValidator::CSS_URL_FOREIGN_HOST],
            'subdomain that is not a media server' => ['https://cdn.myshop.pl/a.css', false, RemoteValueValidator::CSS_URL_FOREIGN_HOST],
            'http' => ['http://myshop.pl/a.css', false, RemoteValueValidator::CSS_URL_NOT_HTTPS],
            'http in local development' => ['http://myshop.pl/a.css', true, null],
            'javascript' => ['javascript:alert(1)', true, RemoteValueValidator::CSS_URL_NOT_ABSOLUTE],
            'protocol-relative' => ['//myshop.pl/a.css', false, RemoteValueValidator::CSS_URL_NOT_ABSOLUTE],
            'relative' => ['/themes/a.css', false, RemoteValueValidator::CSS_URL_NOT_ABSOLUTE],
            'quote breaks out of the attribute' => ['https://myshop.pl/a.css"onload="x', false, RemoteValueValidator::CSS_URL_INVALID],
            'ftp' => ['ftp://myshop.pl/a.css', true, RemoteValueValidator::CSS_URL_NOT_HTTPS],
        ];
    }

    /**
     * All three CSS fields of the settings form go through the host check; none uses a substring match any more.
     */
    public function testSettingsFormChecksAllThreeFields()
    {
        $settingsForm = file_get_contents(__DIR__ . '/../../../src/View/SettingsForm.php');

        $this->assertContains("self::validateCustomCssUrl(\\Tools::getValue('COMFINO_PAYWALL_CUSTOM_CSS_URL'))", $settingsForm);
        $this->assertContains("'COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL',", $settingsForm);
        $this->assertContains("'COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL',", $settingsForm);
        $this->assertContains('self::validateCustomCssUrl(\\Tools::getValue($customCssUrlOptionName))', $settingsForm);
        $this->assertNotContains('stripos($customCssUrl', $settingsForm);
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
