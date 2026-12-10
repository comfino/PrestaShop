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

use Comfino\Order\OrderManager;
use PHPUnit\Framework\TestCase;

/**
 * Items sent to ComfinoPay carry the prices charged for each cart or order line, not the default combination's price.
 */
class CartLinePricingTest extends TestCase
{
    public function testCartRowIsPricedFromItsLineTotals()
    {
        // A combination priced differently from the default one, with a quantity discount: 3 x 80.00 gross.
        $row = ['cart_quantity' => 3, 'total_wt' => 240.0, 'total' => 195.12];

        $this->assertSame([8000, 6504, 1496], OrderManager::getLinePrices($row));
    }

    public function testOrderRowIsPricedFromItsStoredTotals()
    {
        $row = ['product_quantity' => 2, 'total_price_tax_incl' => '123.00', 'total_price_tax_excl' => '100.00'];

        $this->assertSame([6150, 5000, 1150], OrderManager::getLinePrices($row));
    }

    public function testUnitPriceThatDoesNotDivideEvenlyStaysWithinHalfAMinorUnitPerUnit()
    {
        $row = ['cart_quantity' => 3, 'total_wt' => 10.00, 'total' => 8.13];

        $prices = OrderManager::getLinePrices($row);

        $this->assertLessThanOrEqual(1.5, abs($prices[0] * 3 - 1000));
        $this->assertLessThanOrEqual(1.5, abs($prices[1] * 3 - 813));
        $this->assertSame($prices[0] - $prices[1], $prices[2]);
    }

    /**
     * @dataProvider unusableRows
     */
    public function testRowWithoutUsableLineTotalFallsBackToTheCurrentPrice(array $row)
    {
        $this->assertNull(OrderManager::getLinePrices($row));
    }

    public function unusableRows()
    {
        return [
            'no totals' => [['cart_quantity' => 1]],
            'zero quantity' => [['cart_quantity' => 0, 'total_wt' => 10.0, 'total' => 8.0]],
            'non numeric total' => [['cart_quantity' => 1, 'total_wt' => 'n/a', 'total' => '8.0']],
            'empty row' => [[]],
        ];
    }

    public function testVoucherLeavesLinePricesAlone()
    {
        // The voucher lives in the cart total only; the line values are those before the cart rule.
        $row = ['cart_quantity' => 1, 'total_wt' => 100.0, 'total' => 81.3];

        $this->assertSame([10000, 8130, 1870], OrderManager::getLinePrices($row));
    }
}
