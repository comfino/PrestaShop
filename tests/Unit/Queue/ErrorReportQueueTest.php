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

use Comfino\Api\Exception\ServiceUnavailable;
use Comfino\Api\Serializer\Json;
use Comfino\Common\Backend\Factory\OutboundRequestQueueFactory;
use Comfino\Common\Backend\Queue\QueuedRequest;
use Comfino\Common\Backend\Queue\ReportErrorHandler;
use Comfino\Common\Backend\Queue\RetryQueueStorageInterface;
use Comfino\Extended\Api\Client;
use Comfino\Extended\Api\Dto\Plugin\ErrorCategory;
use Comfino\Extended\Api\Dto\Plugin\ErrorSeverity;
use Comfino\Extended\Api\Dto\Plugin\OperationContext;
use Comfino\Extended\Api\Dto\Plugin\ShopPluginError;
use Comfino\Queue\CancelOrderHandler;
use Comfino\Queue\ErrorReportQueueStorage;
use Comfino\Queue\QueueBootstrap;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * Error reports go through the request queue: stored without ever failing the reporting request, sent by the drain
 * with the report handler, never reported again when given up, and counted apart from order cancellations.
 */
class ErrorReportQueueTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    /** @var InMemoryReportStorage */
    private $storage;
    /** @var int */
    private $drainsScheduled;

    public function testStoredReportSchedulesADrain()
    {
        $decorator = $this->createDecorator(0);

        $decorator->enqueue($this->createReportRequest());

        $this->assertCount(1, $this->storage->rows);
        $this->assertSame(1, $this->drainsScheduled);
    }

    public function testReportOverTheLimitIsNotStored()
    {
        $decorator = $this->createDecorator(ErrorReportQueueStorage::MAX_PENDING_REPORTS);

        $decorator->enqueue($this->createReportRequest());

        $this->assertSame([], $this->storage->rows);
        $this->assertSame(0, $this->drainsScheduled);
    }

    public function testUnreadableQueueTableStoresNothing()
    {
        $decorator = $this->createDecorator(null);

        $decorator->enqueue($this->createReportRequest());

        $this->assertSame([], $this->storage->rows);
        $this->assertSame(0, $this->drainsScheduled);
    }

    public function testStorageFailureNeverReachesTheReportingRequest()
    {
        $this->storage->failOnEnqueue = true;

        $decorator = $this->createDecorator(0);
        $decorator->enqueue($this->createReportRequest());

        $countFails = new ErrorReportQueueStorage(
            $this->storage,
            static function () {
                throw new \RuntimeException('Table missing.');
            },
            function () {
                ++$this->drainsScheduled;
            }
        );
        $countFails->enqueue($this->createReportRequest());

        $this->assertSame([], $this->storage->rows);
        $this->assertSame(0, $this->drainsScheduled);
    }

    public function testQueuedReportIsSentByTheReportHandler()
    {
        $client = $this->getMockBuilder(Client::class)
            ->disableOriginalConstructor()
            ->setMethods(['sendLoggedError'])
            ->getMock();

        $sent = [];
        $client->expects($this->once())
            ->method('sendLoggedError')
            ->willReturnCallback(function (ShopPluginError $error) use (&$sent) {
                $sent[] = $error;
            });

        $queue = (new OutboundRequestQueueFactory())->create(
            $this->createDecorator(0),
            [ReportErrorHandler::OPERATION_TYPE => new ReportErrorHandler($client)]
        );

        $queue->enqueue(
            ReportErrorHandler::OPERATION_TYPE,
            ReportErrorHandler::toQueuePayload($this->createShopPluginError(), new Json())
        );

        $result = $queue->process(10);

        $this->assertSame(1, $result->processed);
        $this->assertSame([], $this->storage->rows);
        $this->assertSame('SDK_UNAVAILABLE', $sent[0]->errorCode);
        $this->assertSame(1796333312, $sent[0]->occurredAt);
    }

    public function testMainQueueSendsBothCancellationsAndReports()
    {
        \Configuration::updateGlobalValue('COMFINO_RETRY_QUEUE_ENABLED', '1');

        $queue = QueueBootstrap::getOutboundQueue();

        // enqueue() refuses an operation without a registered handler.
        $queue->enqueue(ReportErrorHandler::OPERATION_TYPE, ['errorCode' => 'X']);
        $queue->enqueue(CancelOrderHandler::OPERATION_TYPE, ['orderId' => '7', 'idOrder' => 7]);

        $this->assertInstanceOf(
            'Comfino\Common\Backend\Queue\OutboundRequestQueue',
            QueueBootstrap::getErrorReportQueue()
        );
    }

    public function testGivenUpReportIsNotReportedAgain()
    {
        $reporter = file_get_contents(self::ROOT . '/src/Queue/DeadLetterReporter.php');

        $operationCheck = strpos($reporter, '$request->operationType !== CancelOrderHandler::OPERATION_TYPE');
        $reporting = strpos($reporter, 'ApiClient::reportApiError(');

        $this->assertNotFalse($operationCheck);
        $this->assertNotFalse($reporting);
        $this->assertLessThan($reporting, $operationCheck);
    }

    public function testErrorLoggerUsesTheReportQueueOnlyWhileTheQueueIsOn()
    {
        $method = new \ReflectionMethod('Comfino\ErrorLogger', 'getReportQueue');
        $method->setAccessible(true);

        \Configuration::updateGlobalValue('COMFINO_RETRY_QUEUE_ENABLED', '0');
        $this->assertNull($method->invoke(null));

        // The configuration manager keeps what it has read.
        TestState::reset();
        QueueBootstrap::reset();

        \Configuration::updateGlobalValue('COMFINO_RETRY_QUEUE_ENABLED', '1');
        $this->assertSame(QueueBootstrap::getErrorReportQueue(), $method->invoke(null));
    }

    public function testPendingCountFiltersByOperationAndShop()
    {
        $queries = [];

        \Db::$rowsResolver = static function ($sql) use (&$queries) {
            $queries[] = $sql;

            return [['cnt' => '3']];
        };

        $this->assertSame(3, QueueBootstrap::getPendingCount('', ReportErrorHandler::OPERATION_TYPE));
        $this->assertSame(3, QueueBootstrap::getPendingCount('s2', CancelOrderHandler::OPERATION_TYPE));

        $this->assertContains("operation_type = 'report_error'", $queries[0]);
        $this->assertContains("(tenant_key IS NULL OR tenant_key = '')", $queries[0]);
        $this->assertContains("operation_type = 'cancel_order'", $queries[1]);
        $this->assertContains("tenant_key = 's2'", $queries[1]);

        \Db::$rowsResolver = static function () {
            return false;
        };

        $this->assertNull(QueueBootstrap::getPendingCount(null, ReportErrorHandler::OPERATION_TYPE));
    }

    public function testDiagnosticsCountCancellationsAndReportsApart()
    {
        $diagnostics = file_get_contents(self::ROOT . '/src/Queue/QueueDiagnostics.php');
        $template = file_get_contents(self::ROOT . '/views/templates/admin/_configure/queue-status.tpl');

        $this->assertContains(
            "'pending_total' => QueueBootstrap::getPendingCount(null, CancelOrderHandler::OPERATION_TYPE)",
            $diagnostics
        );
        $this->assertContains(
            "'pending_reports' => QueueBootstrap::getPendingCount(null, ReportErrorHandler::OPERATION_TYPE)",
            $diagnostics
        );
        $this->assertContains(
            'QueueBootstrap::getPendingCount($tenantKey, CancelOrderHandler::OPERATION_TYPE)',
            $diagnostics,
            'A paused partition holding only error reports must not show the cancellation notice.'
        );
        $this->assertContains('$queue_diagnostics.pending_reports', $template);
    }

    protected function setUp()
    {
        parent::setUp();

        TestState::reset();
        QueueBootstrap::reset();

        $this->storage = new InMemoryReportStorage();
        $this->drainsScheduled = 0;
    }

    protected function tearDown()
    {
        QueueBootstrap::reset();
        TestState::reset();

        parent::tearDown();
    }

    /**
     * @param int|null $pendingReports Reports already waiting (null = the table cannot be read)
     */
    private function createDecorator($pendingReports): ErrorReportQueueStorage
    {
        return new ErrorReportQueueStorage(
            $this->storage,
            static function () use ($pendingReports) {
                return $pendingReports;
            },
            function () {
                ++$this->drainsScheduled;
            }
        );
    }

    private function createReportRequest(): QueuedRequest
    {
        return QueuedRequest::create(
            ReportErrorHandler::OPERATION_TYPE,
            ReportErrorHandler::toQueuePayload($this->createShopPluginError(), new Json()),
            1800000000
        );
    }

    private function createShopPluginError(): ShopPluginError
    {
        return new ShopPluginError(
            'shop.example',
            'PrestaShop',
            '4.5.0',
            '1.7.8.2',
            '7.4.33',
            ErrorCategory::from(ErrorCategory::Other),
            ErrorSeverity::from(ErrorSeverity::Warning),
            OperationContext::from(OperationContext::PaywallRendering),
            'SDK_UNAVAILABLE',
            'Web Frontend SDK unavailable for shoppers.',
            [],
            null,
            null,
            null,
            null,
            null,
            1796333312
        );
    }
}

class InMemoryReportStorage implements RetryQueueStorageInterface
{
    /** @var array<int, QueuedRequest> */
    public $rows = [];
    /** @var bool */
    public $failOnEnqueue = false;
    /** @var int */
    private $nextId = 1;

    public function enqueue($request): void
    {
        if ($this->failOnEnqueue) {
            throw new ServiceUnavailable('Database gone.', 503);
        }

        $this->rows[$this->nextId] = $request->withId($this->nextId);
        ++$this->nextId;
    }

    public function peekBatch($limit, $tenantKey = null, $dueAt = null): array
    {
        return array_slice(array_values($this->rows), 0, $limit);
    }

    public function update($request): void
    {
        $this->rows[$request->id] = $request;
    }

    public function remove($request): void
    {
        unset($this->rows[$request->id]);
    }

    public function count($tenantKey = null): int
    {
        return count($this->rows);
    }

    public function pendingTenantKeys($dueAt = null): array
    {
        return $this->rows !== [] ? [null] : [];
    }
}
