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

namespace Comfino\Tests\Unit\Queue;

use Comfino\Queue\TrafficDrainGate;
use PHPUnit\Framework\TestCase;

/**
 * An ordinary shop request sends the waiting queue only when it is the first to look within the interval and requests
 * are waiting, and never lets a failure reach the page.
 */
class TrafficDrainGateTest extends TestCase
{
    public function testWaitingRequestsScheduleADrain()
    {
        $scheduled = 0;

        $gate = new TrafficDrainGate(
            static function () {
                return true;
            },
            static function () {
                return 2;
            },
            static function () use (&$scheduled) {
                ++$scheduled;
            }
        );

        $this->assertTrue($gate->run());
        $this->assertSame(1, $scheduled);
    }

    public function testEmptyQueueSchedulesNothing()
    {
        $scheduled = 0;

        $gate = new TrafficDrainGate(
            static function () {
                return true;
            },
            static function () {
                return 0;
            },
            static function () use (&$scheduled) {
                ++$scheduled;
            }
        );

        $this->assertFalse($gate->run());
        $this->assertSame(0, $scheduled);
    }

    public function testUnreadableQueueTableSchedulesNothing()
    {
        $scheduled = 0;

        $gate = new TrafficDrainGate(
            static function () {
                return true;
            },
            static function () {
                return null;
            },
            static function () use (&$scheduled) {
                ++$scheduled;
            }
        );

        $this->assertFalse($gate->run());
        $this->assertSame(0, $scheduled);
    }

    public function testLookWithinTheIntervalDoesNotTouchTheQueue()
    {
        $counted = 0;

        $gate = new TrafficDrainGate(
            static function () {
                return false;
            },
            static function () use (&$counted) {
                ++$counted;

                return 5;
            },
            function () {
                $this->fail('No drain expected.');
            }
        );

        $this->assertFalse($gate->run());
        $this->assertSame(0, $counted);
    }

    public function testOnlyTheFirstRequestOfTheIntervalLooks()
    {
        $lookedAt = null;
        $scheduled = 0;

        $gate = new TrafficDrainGate(
            static function () use (&$lookedAt) {
                if ($lookedAt !== null) {
                    return false;
                }

                $lookedAt = 1;

                return true;
            },
            static function () {
                return 1;
            },
            static function () use (&$scheduled) {
                ++$scheduled;
            }
        );

        $this->assertTrue($gate->run());
        $this->assertFalse($gate->run());
        $this->assertFalse($gate->run());
        $this->assertSame(1, $scheduled);
    }

    public function testFailureNeverReachesThePage()
    {
        $gate = new TrafficDrainGate(
            static function () {
                throw new \RuntimeException('Cache unavailable.');
            },
            static function () {
                return 1;
            },
            function () {
                $this->fail('No drain expected.');
            }
        );

        $this->assertFalse($gate->run());

        $gate = new TrafficDrainGate(
            static function () {
                return true;
            },
            static function () {
                throw new \RuntimeException('Table missing.');
            },
            function () {
                $this->fail('No drain expected.');
            }
        );

        $this->assertFalse($gate->run());
    }
}
