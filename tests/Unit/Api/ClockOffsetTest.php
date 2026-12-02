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

use Comfino\Api\ClockOffset;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * Offset of the shop clock against ComfinoPay's: Date header parsing, the stored measurement, the tolerance and the
 * shop environment report field.
 */
class ClockOffsetTest extends TestCase
{
    const NOW = 1800000000;

    public function testNothingStoredBeforeTheFirstMeasurement()
    {
        $this->assertNull(ClockOffset::get(false, self::NOW));
    }

    public function testPositiveOffsetMeansTheShopClockIsAhead()
    {
        ClockOffset::record(self::NOW - 90, self::NOW);

        $this->assertSame(['offset' => 90, 'at' => self::NOW], ClockOffset::get(false, self::NOW + 10));
        $this->assertFalse(ClockOffset::isWithinTolerance(90));
    }

    public function testSmallOffsetsAreWithinTolerance()
    {
        $this->assertTrue(ClockOffset::isWithinTolerance(0));
        $this->assertTrue(ClockOffset::isWithinTolerance(-ClockOffset::TOLERANCE_SECONDS));
        $this->assertTrue(ClockOffset::isWithinTolerance(ClockOffset::TOLERANCE_SECONDS));
        $this->assertFalse(ClockOffset::isWithinTolerance(-ClockOffset::TOLERANCE_SECONDS - 1));
    }

    public function testFreshMeasurementIsNotRepeated()
    {
        ClockOffset::record(self::NOW + 5, self::NOW);

        // Within the hour no request is made even when a refresh is asked for.
        $this->assertSame(['offset' => -5, 'at' => self::NOW], ClockOffset::get(true, self::NOW + ClockOffset::MEASURE_INTERVAL - 1));
    }

    /**
     * @dataProvider dateHeaderProvider
     */
    public function testDateHeaderParsing($header, $expected)
    {
        $this->assertSame($expected, ClockOffset::parseDateHeader($header));
    }

    public function dateHeaderProvider()
    {
        return [
            'IMF-fixdate' => [' Sun, 06 Nov 1994 08:49:37 GMT', 784111777],
            'with line end' => ["Sun, 06 Nov 1994 08:49:37 GMT\r\n", 784111777],
            'empty' => ['', null],
            'garbage' => ['not a date', null],
        ];
    }

    public function testMalformedStoredValueIsIgnored()
    {
        \Configuration::updateGlobalValue(ClockOffset::OPTION, '{"offset":');

        $this->assertNull(ClockOffset::get(false, self::NOW));
    }

    public function testDiagnosticsAndReportCarryTheOffset()
    {
        $diagnostics = file_get_contents(__DIR__ . '/../../../src/Queue/QueueDiagnostics.php');
        $reporter = file_get_contents(__DIR__ . '/../../../src/Telemetry/ShopEnvironmentReporter.php');
        $main = file_get_contents(__DIR__ . '/../../../src/Main.php');

        $this->assertContains("'clock_offset' => self::getClockOffset()", $diagnostics);
        $this->assertContains('ClockOffset::get(true)', $diagnostics);
        // The report never makes a request of its own.
        $this->assertContains("['clock_offset_s' => \$measurement['offset']]", $reporter);
        $this->assertContains('ClockOffset::get();', $reporter);
        $this->assertContains('ClockOffset::OPTION,', $main);
    }

    protected function setUp()
    {
        parent::setUp();
        TestState::reset();
    }
}
