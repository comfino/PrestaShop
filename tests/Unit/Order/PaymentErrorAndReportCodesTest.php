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

use Comfino\Api\ApiService;
use Comfino\Api\Exception\AccessDenied;
use Comfino\Api\Exception\RequestValidationError;
use Comfino\Api\Exception\ServiceUnavailable;
use Comfino\Common\Exception\ConnectionTimeout;
use Comfino\Order\LoanSelection;
use Comfino\View\PaymentErrorCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * Fixed error-code catalogue of the payment error page, non-string $_SERVER keys, and report codes of at most 20
 * characters.
 */
class PaymentErrorAndReportCodesTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    public function testOrderCreationFailuresMapToCatalogueCodes()
    {
        $this->assertSame(PaymentErrorCatalogue::TECHNICAL, PaymentErrorCatalogue::getCodeForException(new \RuntimeException('x')));
        $this->assertSame(PaymentErrorCatalogue::TECHNICAL, PaymentErrorCatalogue::getCodeForException(new ConnectionTimeout('x')));
        $this->assertSame(PaymentErrorCatalogue::CONFIGURATION, PaymentErrorCatalogue::getCodeForException(new AccessDenied('x')));
        $this->assertSame(PaymentErrorCatalogue::CONFIGURATION, PaymentErrorCatalogue::getCodeForException(new RequestValidationError('x')));
        $this->assertSame(PaymentErrorCatalogue::OUTAGE, PaymentErrorCatalogue::getCodeForException(new ServiceUnavailable('x')));
    }

    public function testUnknownCodesAreRejected()
    {
        $this->assertTrue(PaymentErrorCatalogue::isKnownCode(PaymentErrorCatalogue::OUTAGE));
        $this->assertFalse(PaymentErrorCatalogue::isKnownCode('<script>alert(1)</script>'));
        $this->assertFalse(PaymentErrorCatalogue::isKnownCode('Invalid API key'));
        $this->assertNull(PaymentErrorCatalogue::getMessage('Invalid API key'));
    }

    public function testErrorPageNeverShowsTheRequestParameter()
    {
        $errorController = file_get_contents(self::ROOT . '/controllers/front/error.php');

        $this->assertNotContains("['error' => Tools::getValue('error')]", $errorController);
        $this->assertContains('PaymentErrorCatalogue::getMessage((string) Tools::getValue(\'error\'))', $errorController);
        $this->assertNotContains("['error' => \$e->getMessage()]", file_get_contents(self::ROOT . '/controllers/front/payment.php'));
    }

    public function testNonStringServerKeysAreDropped()
    {
        $this->assertSame(
            ['REQUEST_METHOD' => 'PUT', 'HTTP_HOST' => 'shop.test'],
            ApiService::filterServerParams(['REQUEST_METHOD' => 'PUT', 0 => 'garbage', 'HTTP_HOST' => 'shop.test', 7 => 'x'])
        );
    }

    public function testReportCodesFitTheTwentyCharacterColumn()
    {
        foreach ((new \ReflectionClass(LoanSelection::class))->getConstants() as $name => $value) {
            if (strpos($name, 'CODE_') === 0) {
                $this->assertLessThanOrEqual(20, strlen($value), $name);
            }
        }

        $this->assertNotSame(LoanSelection::CODE_DEFAULTED, LoanSelection::CODE_RECOVERED);
    }

    public function testReportTimeHasNoColons()
    {
        $source = file_get_contents(self::ROOT . '/src/Order/LoanSelection.php');

        $this->assertNotContains("gmdate('Y-m-d H:i:s'", $source);
        $this->assertContains("gmdate('Y-m-d\\\\TH.i.s', \$summary['since']) . 'Z'", $source);
    }
}
