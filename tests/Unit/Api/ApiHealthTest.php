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

use Comfino\Api\ApiHealth;
use Comfino\Api\Exception\AccessDenied;
use Comfino\Api\Exception\AuthorizationError;
use Comfino\Api\Exception\ServiceUnavailable;
use Comfino\Common\Backend\Queue\QueueDrainResult;
use Comfino\Common\Exception\ConnectionTimeout;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * The health record is the circuit breaker of the payment option: only failures a later attempt can fix open it,
 * it closes on success or after the open window, and the last drain result is kept for the diagnostics tab.
 */
class ApiHealthTest extends TestCase
{
    const NOW = 1800000000;

    protected function setUp()
    {
        parent::setUp();
        TestState::reset();
    }

    public function testThreeTransientFailuresOpenTheCircuit()
    {
        ApiHealth::recordFailure(new ConnectionTimeout('timeout'), self::NOW);
        ApiHealth::recordFailure(new ServiceUnavailable('down'), self::NOW + 1);

        $this->assertFalse(ApiHealth::isCircuitOpen(self::NOW + 2));

        ApiHealth::recordFailure(new ConnectionTimeout('timeout'), self::NOW + 2);

        $this->assertTrue(ApiHealth::isCircuitOpen(self::NOW + 3));
    }

    public function testCircuitClosesAfterTheOpenWindow()
    {
        for ($i = 0; $i < 3; ++$i) {
            ApiHealth::recordFailure(new ServiceUnavailable('down'), self::NOW);
        }

        $this->assertTrue(ApiHealth::isCircuitOpen(self::NOW + ApiHealth::CIRCUIT_OPEN_SECONDS - 1));
        $this->assertFalse(ApiHealth::isCircuitOpen(self::NOW + ApiHealth::CIRCUIT_OPEN_SECONDS));
    }

    public function testSuccessClosesTheCircuit()
    {
        for ($i = 0; $i < 3; ++$i) {
            ApiHealth::recordFailure(new ServiceUnavailable('down'), self::NOW);
        }

        ApiHealth::recordSuccess(self::NOW + 10);

        $this->assertFalse(ApiHealth::isCircuitOpen(self::NOW + 11));
        $this->assertSame(0, ApiHealth::getHealth()['consecutive_failures']);
        $this->assertSame(self::NOW + 10, ApiHealth::getHealth()['last_success']);
    }

    public function testConfigurationErrorsNeverOpenTheCircuit()
    {
        for ($i = 0; $i < 5; ++$i) {
            ApiHealth::recordFailure(new AuthorizationError('401'), self::NOW);
            ApiHealth::recordFailure(new AccessDenied('403'), self::NOW);
            ApiHealth::recordFailure(new \RuntimeException('cart error'), self::NOW);
        }

        $this->assertFalse(ApiHealth::isCircuitOpen(self::NOW + 1));
        $this->assertSame(0, ApiHealth::getHealth()['consecutive_failures']);
    }

    public function testRecordIsSharedThroughTheGlobalConfiguration()
    {
        for ($i = 0; $i < 3; ++$i) {
            ApiHealth::recordFailure(new ConnectionTimeout('timeout'), self::NOW);
        }

        ApiHealth::reset();

        $this->assertTrue(ApiHealth::isCircuitOpen(self::NOW + 1));
        $this->assertTrue(\Configuration::hasKey(ApiHealth::HEALTH_OPTION, null, 0, 0));
    }

    public function testSuccessWritesAreThrottledWhileHealthy()
    {
        ApiHealth::recordSuccess(self::NOW);
        ApiHealth::recordSuccess(self::NOW + 30);

        $this->assertSame(self::NOW, ApiHealth::getHealth()['last_success']);

        ApiHealth::recordSuccess(self::NOW + 61);

        $this->assertSame(self::NOW + 61, ApiHealth::getHealth()['last_success']);
    }

    public function testDrainResultKeepsPausedShopsWithReason()
    {
        ApiHealth::recordDrain(
            new QueueDrainResult(1, 0, 2, 3, false, false, ['s2', null], 4, ['s2' => 'credentials_rejected', '' => 'consecutive_failures']),
            self::NOW
        );

        $lastDrain = ApiHealth::getLastDrain();

        $this->assertSame(self::NOW, $lastDrain['at']);
        $this->assertSame(1, $lastDrain['processed']);
        $this->assertSame(4, $lastDrain['not_due']);
        $this->assertSame(
            [['tenant' => 's2', 'reason' => 'credentials_rejected'], ['tenant' => '', 'reason' => 'consecutive_failures']],
            $lastDrain['paused_tenants']
        );
        $this->assertSame(self::NOW, ApiHealth::getHealth()['last_success']);
    }

    public function testSkippedDrainIsNotRecorded()
    {
        ApiHealth::recordDrain(QueueDrainResult::skipped(3), self::NOW);

        $this->assertNull(ApiHealth::getLastDrain());
    }
}
