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

use Comfino\Common\Backend\Sdk\SdkAvailabilityMonitor;
use Comfino\Common\Backend\Sdk\SdkAvailabilityReporterInterface;
use Comfino\Sdk\SdkAvailability;
use Comfino\Tests\TestState;
use ComfinoExternal\Cache\Adapter\PHPArray\ArrayCachePool;
use PHPUnit\Framework\TestCase;

/**
 * The sdkstatus endpoint: same-origin reports only, one forwarded report per outage window, the flag read by the
 * checkout, and the controller wiring.
 */
class SdkStatusControllerTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    /** @var array<int, array> */
    private $reports = [];

    public function testNothingIsForwardedWithoutAnApiKey()
    {
        \Configuration::updateValue('COMFINO_API_KEY', '');
        TestState::resetConfigManagers();

        $this->assertSame(204, SdkAvailability::handleStatusRequest('POST', $this->body('failed'), null, null, 'same-origin', ['shop.test']));
        $this->assertSame(204, SdkAvailability::handleStatusRequest('POST', $this->body('failed'), null, null, 'same-origin', ['shop.test']));
        $this->assertSame([], $this->reports);
    }

    public function testCrossSiteReportIsRefused()
    {
        $status = SdkAvailability::handleStatusRequest('POST', $this->body('failed'), 'https://evil.test', null, 'cross-site', ['shop.test']);

        $this->assertSame(403, $status);
        $this->assertFalse(SdkAvailability::isUnavailable());
        $this->assertSame([], $this->reports);
    }

    public function testForeignOriginIsRefused()
    {
        $this->assertSame(403, SdkAvailability::handleStatusRequest('POST', $this->body('failed'), 'https://evil.test', null, null, ['shop.test']));
    }

    public function testOnlyPostIsAccepted()
    {
        $this->assertSame(405, SdkAvailability::handleStatusRequest('GET', '', null, null, 'same-origin', ['shop.test']));
    }

    public function testRepeatedFailuresAreForwardedOnce()
    {
        $this->assertSame(204, SdkAvailability::handleStatusRequest('POST', $this->body('failed'), null, null, 'same-origin', ['shop.test']));
        $this->assertSame(204, SdkAvailability::handleStatusRequest('POST', $this->body('failed'), 'https://www.shop.test', null, null, ['shop.test']));

        $this->assertTrue(SdkAvailability::isUnavailable());
        $this->assertSame([['unavailable', 1, 1, 'load']], $this->reports);
    }

    public function testStallIsAnOutage()
    {
        $this->assertSame(204, SdkAvailability::handleStatusRequest('POST', $this->body('failed', 'stall', 3), null, null, 'same-origin', ['shop.test']));

        $this->assertTrue(SdkAvailability::isUnavailable());
        $this->assertSame([['unavailable', 3, 1, 'stall']], $this->reports);
    }

    public function testInitFailureIsReportedWithoutRaisingTheFlag()
    {
        $this->assertSame(204, SdkAvailability::handleStatusRequest('POST', $this->body('failed', 'init', 3), null, null, 'same-origin', ['shop.test']));

        $this->assertFalse(SdkAvailability::isUnavailable());
        $this->assertSame([['unavailable', 3, 1, 'init']], $this->reports);
    }

    public function testRefusedSdkUrlIsReportedAsAConfigurationError()
    {
        $this->assertSame(204, SdkAvailability::handleStatusRequest('POST', $this->body('failed', 'config', 3), null, null, 'same-origin', ['shop.test']));

        $this->assertFalse(SdkAvailability::isUnavailable());
        $this->assertSame([['url_refused', 3, 1]], $this->reports);
    }

    public function testUnknownReasonIsRefused()
    {
        $this->assertSame(400, SdkAvailability::handleStatusRequest('POST', $this->body('failed', 'broken'), null, null, 'same-origin', ['shop.test']));
        $this->assertSame([], $this->reports);
    }

    public function testControllerIsRegisteredAndWired()
    {
        $comfino = file_get_contents(self::ROOT . '/comfino.php');
        $controller = file_get_contents(self::ROOT . '/controllers/front/sdkstatus.php');

        $this->assertContains("'sdkstatus',", $comfino);
        $this->assertContains('class ComfinoSdkstatusModuleFrontController extends ModuleFrontController', $controller);
        $this->assertContains('Cache-Control: no-store', $controller);
        $this->assertContains('SdkAvailability::getAllowedHosts()', $controller);
        $this->assertNotContains('echo', $controller);
    }

    protected function setUp()
    {
        parent::setUp();

        if (!interface_exists(SdkAvailabilityReporterInterface::class)) {
            $this->markTestSkipped('The shared library without the SDK availability monitor is vendored.');
        }

        TestState::reset();
        \Configuration::updateValue('COMFINO_API_KEY', 'TEST_API_KEY_0123456789');

        $this->reports = [];
        $reports = &$this->reports;

        $reporter = new class($reports) implements SdkAvailabilityReporterInterface {
            private $reports;

            public function __construct(array &$reports)
            {
                $this->reports = &$reports;
            }

            public function reportUnavailable($since, $asset, $failures, $emergency, $online, $reason = 'load'): void
            {
                $this->reports[] = ['unavailable', $asset, $failures, $reason];
            }

            public function reportUrlRefused($since, $asset, $failures, $emergency, $online): void
            {
                $this->reports[] = ['url_refused', $asset, $failures];
            }

            public function reportRecovered($since, $durationSeconds, $failures): void
            {
                $this->reports[] = ['recovered', $failures];
            }
        };

        SdkAvailability::setMonitor(new SdkAvailabilityMonitor(new ArrayCachePool(), $reporter));
    }

    protected function tearDown()
    {
        if (class_exists(SdkAvailability::class)) {
            SdkAvailability::setMonitor(null);
        }

        parent::tearDown();
    }

    private function body(string $state, ?string $reason = null, int $asset = 1): string
    {
        $report = ['v' => 1, 'state' => $state, 'asset' => $asset, 'emergency' => true, 'online' => true];

        if ($reason !== null) {
            $report['reason'] = $reason;
        }

        return json_encode($report);
    }
}
