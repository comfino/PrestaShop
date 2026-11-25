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

use Comfino\Configuration\PaymentTextRebrand;
use PHPUnit\Framework\TestCase;

/**
 * Only the untouched old defaults are rebranded, whitespace around them is ignored, merchant texts are kept.
 */
class PaymentTextRebrandTest extends TestCase
{
    /**
     * @dataProvider oldDefaults
     */
    public function testOldDefaultsAreRecognizedTrimmed($text)
    {
        $this->assertTrue(PaymentTextRebrand::isOldDefault($text));
        $this->assertTrue(PaymentTextRebrand::isOldDefault("  $text\n"));
    }

    public function oldDefaults()
    {
        return array_map(static function ($text) {
            return [$text];
        }, PaymentTextRebrand::OLD_DEFAULT_TEXTS);
    }

    /**
     * @dataProvider keptValues
     */
    public function testOtherValuesAreKept($text)
    {
        $this->assertFalse(PaymentTextRebrand::isOldDefault($text));
    }

    public function keptValues()
    {
        return [['ComfinoPay'], ['Pay in installments'], ['comfino'], ['Comfino rates'], [''], [null], [false], [['Comfino']]];
    }
}
