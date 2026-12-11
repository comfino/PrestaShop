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

use Comfino\Order\AmountCheck;
use PHPUnit\Framework\TestCase;

/**
 * The rules of the amount check before an order is marked paid.
 */
class AmountCheckTest extends TestCase
{
    public function testMatchingAmountsPass()
    {
        $this->assertSame(['ok' => true, 'checked' => true], AmountCheck::evaluate(12345, 12345, 12345, 'PLN', 'PLN', true, true));
    }

    public function testOneMinorUnitToleranceIsAllowed()
    {
        $this->assertTrue(AmountCheck::evaluate(12346, 12345, null, null, 'PLN', true, true)['ok']);
        $this->assertFalse(AmountCheck::evaluate(12347, 12345, null, null, 'PLN', true, true)['ok']);
    }

    public function testSentAmountDifferentFromTheTotalIsAMismatch()
    {
        $this->assertSame(['ok' => false, 'checked' => true], AmountCheck::evaluate(10000, 12000, null, null, 'PLN', true, true));
    }

    public function testReportedOrderAmountDifferentFromTheTotalIsAMismatch()
    {
        $this->assertFalse(AmountCheck::evaluate(12000, 12000, 9000, 'PLN', 'PLN', true, true)['ok']);
    }

    public function testReportedCurrencyOfAnotherOrderCurrencyIsAMismatch()
    {
        $this->assertFalse(AmountCheck::evaluate(12000, 12000, 12000, 'EUR', 'PLN', true, true)['ok']);
        $this->assertTrue(AmountCheck::evaluate(12000, 12000, 12000, 'pln', 'PLN', true, true)['ok']);
    }

    public function testReportedAmountEqualToTheTotalPasses()
    {
        $this->assertTrue(AmountCheck::evaluate(12000, 12000, 12000, 'PLN', 'PLN', true, true)['ok']);
    }

    public function testOrderOlderThanTheCheckWithoutARecordIsNotChecked()
    {
        $this->assertSame(['ok' => true, 'checked' => false], AmountCheck::evaluate(null, 12000, null, null, 'PLN', false, true));
    }

    public function testOrderWithoutARecordWhenNoStartIsKnownIsNotChecked()
    {
        $this->assertSame(['ok' => true, 'checked' => false], AmountCheck::evaluate(null, 12000, null, null, 'PLN', false, false));
    }

    public function testOrderPlacedAfterTheCheckStartedWithoutARecordIsAMismatch()
    {
        $this->assertFalse(AmountCheck::evaluate(null, 12000, null, null, 'PLN', true, true)['ok']);
    }

    public function testOrderWithoutARecordIsStillCheckedAgainstTheReportedAmount()
    {
        $this->assertSame(['ok' => true, 'checked' => true], AmountCheck::evaluate(null, 12000, 12000, null, 'PLN', false, true));
        $this->assertFalse(AmountCheck::evaluate(null, 12000, 5000, null, 'PLN', false, true)['ok']);
    }

    public function testReportMessageHasTheAgreedFormat()
    {
        $this->assertSame(
            'externalId=ABC123; sent=10000; total=12000; orderAmount=none; currency=PLN; notifiedCurrency=none',
            AmountCheck::getReportMessage('ABC123', 10000, 12000, null, 'PLN')
        );
        $this->assertSame(
            'externalId=7; sent=none; total=12000; orderAmount=9000; currency=PLN; notifiedCurrency=EUR',
            AmountCheck::getReportMessage('7', null, 12000, 9000, 'PLN', 'EUR')
        );
    }

    public function testOrderMessageNamesBothAmounts()
    {
        $message = AmountCheck::getOrderMessage(10000, 12005, null, 'PLN', static function ($text) {
            return $text === 'not recorded' ? 'n/a' : $text;
        });

        $this->assertContains('100.00 PLN', $message);
        $this->assertContains('120.05 PLN', $message);
        $this->assertContains('n/a', $message);
    }

    public function testOrderMessageShowsTheReportedAmountInTheNotifiedCurrency()
    {
        $translate = static function ($text) {
            return $text;
        };

        $message = AmountCheck::getOrderMessage(10000, 10000, 10000, 'PLN', $translate, 'eur');

        $this->assertContains('Amount sent to ComfinoPay: 100.00 PLN', $message);
        $this->assertContains('Amount reported by ComfinoPay: 100.00 EUR', $message);
    }
}
