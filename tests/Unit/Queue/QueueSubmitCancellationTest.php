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

use Comfino\Common\Backend\Factory\OutboundRequestQueueFactory;
use Comfino\Common\Backend\Queue\OutboundRequestQueue;
use Comfino\Common\Backend\Queue\OutboundRequestQueueProcessor;
use Comfino\Common\Backend\Queue\QueuedRequest;
use Comfino\Common\Backend\Queue\QueueStorageException;
use Comfino\Common\Backend\Queue\RetryQueueStorageInterface;
use Comfino\Common\Backend\Queue\SubmitResult;
use Comfino\Common\Backend\Queue\TenantAwareRetryableOperationHandlerInterface;
use Comfino\Queue\QueueBootstrap;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * How an order cancellation enters the queue: bound to the order's shop, queued after a failed inline attempt, and
 * handed back to the direct path (null) when the queue is off or its storage fails.
 */
class QueueSubmitCancellationTest extends TestCase
{
    /** @var InMemoryQueueStorage */
    private $storage;
    /** @var RecordingCancelHandler */
    private $handler;

    protected function setUp()
    {
        parent::setUp();

        TestState::reset();

        $this->storage = new InMemoryQueueStorage();
        $this->handler = new RecordingCancelHandler();

        $queue = (new OutboundRequestQueueFactory())->create($this->storage, ['cancel_order' => $this->handler]);

        $property = new \ReflectionProperty(QueueBootstrap::class, 'outboundQueue');
        $property->setAccessible(true);
        $property->setValue(null, $queue);
    }

    protected function tearDown()
    {
        TestState::reset();

        parent::tearDown();
    }

    public function testSentInlineWithoutQueueing()
    {
        $this->assertSame(SubmitResult::SENT_IMMEDIATELY, QueueBootstrap::submitCancellation('ABC123', 42, 1));
        $this->assertSame([[['orderId' => 'ABC123', 'idOrder' => 42], null]], $this->handler->calls);
        $this->assertSame([], $this->storage->rows);
    }

    public function testBoundToTheOrdersShopUnderMultistore()
    {
        // Back office of shop 1, order of shop 3.
        \Shop::setShopContext(1);

        QueueBootstrap::submitCancellation('42', 42, 3);

        $this->assertSame('s3', $this->handler->calls[0][1]);
    }

    public function testFailedInlineAttemptIsQueued()
    {
        \Shop::setShopContext(1);
        $this->handler->error = new \RuntimeException('Connection refused');

        $this->assertSame(SubmitResult::QUEUED, QueueBootstrap::submitCancellation('42', 42, 3));
        $this->assertCount(1, $this->storage->rows);

        $row = $this->storage->rows[0];

        $this->assertSame('s3', $row->tenantKey);
        $this->assertSame(['orderId' => '42', 'idOrder' => 42], $row->payload);
        $this->assertSame(1, $row->attempts);
        $this->assertGreaterThan(time(), $row->availableAt);
    }

    public function testStorageFailureFallsBackToDirectCancellation()
    {
        $this->handler->error = new \RuntimeException('Connection refused');
        $this->storage->failing = true;

        $this->assertNull(QueueBootstrap::submitCancellation('42', 42, 1));
    }

    public function testProductionWiringBuilds()
    {
        // Loads the real handler, reporters, logger and storage adapter against the vendored interfaces.
        QueueBootstrap::reset();

        $this->assertInstanceOf(OutboundRequestQueue::class, QueueBootstrap::getOutboundQueue());
        $this->assertInstanceOf(OutboundRequestQueueProcessor::class, QueueBootstrap::getQueueProcessor());
        $this->assertSame(QueueBootstrap::getOutboundQueue(), QueueBootstrap::getOutboundQueue());
    }

    public function testTableLifecycleStatements()
    {
        $this->assertTrue(QueueBootstrap::createTable());
        $this->assertTrue(QueueBootstrap::dropTable());

        $this->assertContains('CREATE TABLE IF NOT EXISTS `ps_comfino_request_queue`', \Db::$executed[0]);
        $this->assertContains('DROP TABLE IF EXISTS `ps_comfino_request_queue`', \Db::$executed[1]);

        \Db::$executeResult = false;

        $this->assertFalse(QueueBootstrap::createTable());
    }

    public function testDisabledQueueFallsBackToDirectCancellation()
    {
        \Configuration::updateValue('COMFINO_RETRY_QUEUE_ENABLED', '0');

        $this->assertNull(QueueBootstrap::submitCancellation('42', 42, 1));
        $this->assertSame([], $this->handler->calls);
    }
}

class RecordingCancelHandler implements TenantAwareRetryableOperationHandlerInterface
{
    /** @var array<int, array{0: array, 1: string|null}> */
    public $calls = [];
    /** @var \Throwable|null */
    public $error;

    public function execute($payload): void
    {
        $this->executeForTenant($payload, null);
    }

    public function executeForTenant($payload, $tenantKey): void
    {
        $this->calls[] = [$payload, $tenantKey];

        if ($this->error !== null) {
            throw $this->error;
        }
    }
}

class InMemoryQueueStorage implements RetryQueueStorageInterface
{
    /** @var QueuedRequest[] */
    public $rows = [];
    /** @var bool */
    public $failing = false;

    public function enqueue($request): void
    {
        if ($this->failing) {
            throw new QueueStorageException('Table ps_comfino_request_queue does not exist.');
        }

        $this->rows[] = $request->withId(count($this->rows) + 1);
    }

    public function peekBatch($limit, $tenantKey = null, $dueAt = null): array
    {
        return [];
    }

    public function update($request): void
    {
    }

    public function remove($request): void
    {
    }

    public function count($tenantKey = null): int
    {
        return count($this->rows);
    }

    public function pendingTenantKeys($dueAt = null): array
    {
        return [];
    }
}
