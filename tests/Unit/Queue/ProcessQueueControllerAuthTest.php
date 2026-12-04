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

use Comfino\Common\Backend\Auth\HmacRequestVerifier;
use Comfino\Common\Backend\Clock\ClockInterface;
use Comfino\Common\Backend\Queue\QueueDrainResult;
use Comfino\Queue\ProcessQueueEndpoint;
use PHPUnit\Framework\TestCase;

/**
 * The processqueue drain endpoint: HMAC-only authentication through the shared verifier, tenant key checked against
 * the shop list, bare status codes on every rejection.
 */
class ProcessQueueControllerAuthTest extends TestCase
{
    const API_KEY = 'prod-api-key-0123456789';
    const NOW = 1800000000;

    /** @var string|null|false Tenant key the drain was called with; false when it was not called */
    private $drainedTenant = false;

    public function testValidSignatureDrainsAndReturnsCounts()
    {
        $body = HmacRequestVerifier::createRequestBody(null, self::NOW);

        list($status, $response) = $this->respond('POST', $body, HmacRequestVerifier::sign($body, self::API_KEY));

        $this->assertSame(200, $status);
        $this->assertNull($this->drainedTenant);
        $this->assertSame(
            ['processed' => 2, 'requeued' => 1, 'deadLettered' => 0, 'notDue' => 3, 'pausedTenants' => 1, 'remaining' => 4],
            $response
        );
    }

    public function testGetIsRejected()
    {
        $body = HmacRequestVerifier::createRequestBody(null, self::NOW);

        $this->assertSame([405, []], $this->respond('GET', $body, HmacRequestVerifier::sign($body, self::API_KEY)));
        $this->assertFalse($this->drainedTenant);
    }

    public function testMissingSignatureIsUnauthorized()
    {
        $this->assertSame([401, []], $this->respond('POST', HmacRequestVerifier::createRequestBody(null, self::NOW), null));
        $this->assertFalse($this->drainedTenant);
    }

    public function testSecretPrefixSignatureIsRejected()
    {
        $body = HmacRequestVerifier::createRequestBody(null, self::NOW);

        $this->assertSame([403, []], $this->respond('POST', $body, hash('sha3-256', self::API_KEY . $body)));
        $this->assertFalse($this->drainedTenant);
    }

    public function testEmptyOrShortKeyNeverVerifies()
    {
        $body = HmacRequestVerifier::createRequestBody(null, self::NOW);

        $this->assertSame([403, []], $this->respond('POST', $body, HmacRequestVerifier::sign($body, ''), ['']));
        $this->assertSame([403, []], $this->respond('POST', $body, HmacRequestVerifier::sign($body, 'short'), ['short']));
        $this->assertFalse($this->drainedTenant);
    }

    public function testWrongKeyIsRejected()
    {
        $body = HmacRequestVerifier::createRequestBody(null, self::NOW);

        $this->assertSame([403, []], $this->respond('POST', $body, HmacRequestVerifier::sign($body, 'another-key-0123456789')));
    }

    public function testStaleTimestampIsRejected()
    {
        $body = HmacRequestVerifier::createRequestBody(null, self::NOW - 301);

        $this->assertSame([403, []], $this->respond('POST', $body, HmacRequestVerifier::sign($body, self::API_KEY)));
    }

    public function testUnknownTenantKeyIsRejected()
    {
        $body = HmacRequestVerifier::createRequestBody('s99', self::NOW);

        $this->assertSame([403, []], $this->respond('POST', $body, HmacRequestVerifier::sign($body, self::API_KEY)));
        $this->assertFalse($this->drainedTenant);
    }

    public function testKnownTenantKeyDrainsThatShop()
    {
        $body = HmacRequestVerifier::createRequestBody('s2', self::NOW);

        list($status) = $this->respond('POST', $body, HmacRequestVerifier::sign($body, self::API_KEY));

        $this->assertSame(200, $status);
        $this->assertSame('s2', $this->drainedTenant);
    }

    public function testDisabledQueueAnswersNoContent()
    {
        $body = HmacRequestVerifier::createRequestBody(null, self::NOW);

        $this->assertSame(
            [204, []],
            $this->respond('POST', $body, HmacRequestVerifier::sign($body, self::API_KEY), [self::API_KEY], false)
        );
        $this->assertFalse($this->drainedTenant);
    }

    public function testCooldownAnswersNoContent()
    {
        $body = HmacRequestVerifier::createRequestBody(null, self::NOW);

        $status = ProcessQueueEndpoint::respond(
            'POST',
            $body,
            HmacRequestVerifier::sign($body, self::API_KEY),
            [self::API_KEY],
            [],
            true,
            static function () {
                return QueueDrainResult::skipped(5);
            },
            $this->clock()
        );

        $this->assertSame([204, []], $status);
    }

    public function testDrainFailureRevealsNothing()
    {
        $body = HmacRequestVerifier::createRequestBody(null, self::NOW);

        $status = ProcessQueueEndpoint::respond(
            'POST',
            $body,
            HmacRequestVerifier::sign($body, self::API_KEY),
            [self::API_KEY],
            [],
            true,
            static function () {
                throw new \RuntimeException('Table ps_comfino_request_queue is missing');
            },
            $this->clock()
        );

        $this->assertSame([500, []], $status);
    }

    public function testControllerHasNoHashingCodeAndExactClassName()
    {
        $controller = file_get_contents(__DIR__ . '/../../../controllers/front/processqueue.php');

        $this->assertContains('class ComfinoProcessqueueModuleFrontController extends ModuleFrontController', $controller);
        $this->assertNotRegExp('/hash(_hmac|_equals)?\s*\(/', $controller);
        $this->assertNotContains('Comfino-Plugin', $controller);
        $this->assertContains("'processqueue'", file_get_contents(__DIR__ . '/../../../comfino.php'));
    }

    private function respond($method, $body, $signature, array $apiKeys = [self::API_KEY], $queueEnabled = true)
    {
        return ProcessQueueEndpoint::respond(
            $method,
            $body,
            $signature,
            $apiKeys,
            ['s1', 's2'],
            $queueEnabled,
            function ($tenantKey) {
                $this->drainedTenant = $tenantKey;

                return new QueueDrainResult(2, 0, 1, 4, false, false, ['s3'], 3);
            },
            $this->clock()
        );
    }

    private function clock()
    {
        return new class(self::NOW) implements ClockInterface {
            private $now;

            public function __construct($now)
            {
                $this->now = $now;
            }

            public function now(): int
            {
                return $this->now;
            }
        };
    }
}
