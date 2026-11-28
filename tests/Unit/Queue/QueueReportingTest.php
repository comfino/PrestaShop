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

use Comfino\Api\ApiClient;
use Comfino\Api\ApiHealth;
use Comfino\Api\Exception\AccessDenied;
use Comfino\Api\Exception\AuthorizationError;
use Comfino\Api\Exception\Conflict;
use Comfino\Api\Exception\NotFound;
use Comfino\Api\Exception\RequestValidationError;
use Comfino\Api\Exception\ServiceUnavailable;
use Comfino\Common\Backend\Clock\ClockInterface;
use Comfino\Common\Backend\Factory\OutboundRequestQueueFactory;
use Comfino\Common\Backend\Queue\DeadLetterReporterInterface;
use Comfino\Common\Backend\Queue\OutboundRequestQueue;
use Comfino\Common\Backend\Queue\QueuedRequest;
use Comfino\Common\Backend\Queue\RetryQueueStorageInterface;
use Comfino\Common\Backend\Queue\SubmitResult;
use Comfino\Common\Backend\Queue\TenantAwareRetryableOperationHandlerInterface;
use Comfino\Common\Backend\Queue\TenantPauseReporterInterface;
use Comfino\Queue\CancelOrderHandler;
use Comfino\Queue\DeadLetterReporter;
use Comfino\Queue\QueueLogger;
use Comfino\Queue\TenantPauseReporter;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * What happens to an order cancellation for each kind of API answer, and how the queue's reporters and logger record
 * it: already done at ComfinoPay (404/409), refused as invalid (other 4xx), credentials refused (401/403) or a
 * temporary failure.
 */
class QueueReportingTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    /** @var ReportingQueueStorage */
    private $storage;
    /** @var ScriptedCancelHandler */
    private $handler;
    /** @var RecordingDeadLetters */
    private $deadLetters;
    /** @var RecordingPauses */
    private $pauses;
    /** @var MovableClock */
    private $clock;
    /** @var OutboundRequestQueue */
    private $queue;

    protected function setUp()
    {
        parent::setUp();

        TestState::reset();

        $this->storage = new ReportingQueueStorage();
        $this->handler = new ScriptedCancelHandler();
        $this->deadLetters = new RecordingDeadLetters();
        $this->pauses = new RecordingPauses();
        $this->clock = new MovableClock(1800000000);

        // As QueueBootstrap::getOutboundQueue() builds it: default classifier, one failure pauses a shop.
        $this->queue = (new OutboundRequestQueueFactory())->create(
            $this->storage,
            [CancelOrderHandler::OPERATION_TYPE => $this->handler],
            null,
            $this->deadLetters,
            $this->clock,
            null,
            10,
            null,
            60,
            3600,
            1,
            $this->pauses
        );
    }

    protected function tearDown()
    {
        TestState::reset();

        parent::tearDown();
    }

    /**
     * @dataProvider alreadyDoneProvider
     */
    public function testInlineNotFoundOrConflictCompletesTheCancellation(\Throwable $error)
    {
        $this->handler->errors = [$error];

        $this->assertSame(SubmitResult::SENT_IMMEDIATELY, $this->submit());
        $this->assertSame([], $this->storage->rows);
        $this->assertSame([], $this->deadLetters->reports);
    }

    public function alreadyDoneProvider()
    {
        return [
            '404' => [new NotFound('Order not found.')],
            '409' => [new Conflict('Order already cancelled.')],
        ];
    }

    public function testInlineInvalidRequestIsDroppedAndReportedOnce()
    {
        $this->handler->errors = [new RequestValidationError('Invalid order ID.')];

        $this->assertSame(SubmitResult::DROPPED_PERMANENT, $this->submit());
        $this->assertSame([], $this->storage->rows);
        $this->assertCount(1, $this->deadLetters->reports);
        $this->assertSame(['orderId' => 'ABC', 'idOrder' => 7], $this->deadLetters->reports[0]['payload']);
        $this->assertInstanceOf(RequestValidationError::class, $this->deadLetters->reports[0]['error']);
    }

    /**
     * @dataProvider queuedProvider
     */
    public function testInlineCredentialOrTemporaryFailureIsQueued(\Throwable $error)
    {
        $this->handler->errors = [$error];

        $this->assertSame(SubmitResult::QUEUED, $this->submit());
        $this->assertCount(1, $this->storage->rows);
        $this->assertSame(1, $this->storage->rows[1]->attempts);
        $this->assertSame('s2', $this->storage->rows[1]->tenantKey);
        $this->assertSame([], $this->deadLetters->reports);
        $this->assertSame([], $this->pauses->reports, 'A pause is decided by a drain, not by the inline attempt.');
    }

    public function queuedProvider()
    {
        return [
            '401' => [new AuthorizationError('Invalid API key.')],
            '403' => [new AccessDenied('Access denied.')],
            '503' => [new ServiceUnavailable('Down.', 503)],
        ];
    }

    /**
     * @dataProvider credentialsProvider
     */
    public function testDrainPausesTheShopOnRefusedCredentialsWithoutUsingAnAttempt(\Throwable $error)
    {
        $this->handler->errors = [new ServiceUnavailable('Down.', 503), $error];
        $this->submit();
        $this->clock->now += 7200;

        $result = $this->queue->process(10);

        $this->assertSame(['s2'], $result->pausedTenants);
        $this->assertSame(TenantPauseReporterInterface::REASON_CREDENTIALS_REJECTED, $result->getPauseReason('s2'));
        $this->assertSame(1, $this->storage->rows[1]->attempts, 'A refused key is a setup problem, not a failed attempt.');
        $this->assertCount(1, $this->pauses->reports);
        $this->assertSame('s2', $this->pauses->reports[0]['tenantKey']);
        $this->assertSame(TenantPauseReporterInterface::REASON_CREDENTIALS_REJECTED, $this->pauses->reports[0]['reason']);
        $this->assertSame([], $this->deadLetters->reports);
    }

    public function credentialsProvider()
    {
        return [
            '401' => [new AuthorizationError('Invalid API key.')],
            '403' => [new AccessDenied('Access denied.')],
        ];
    }

    public function testDrainCompletesACancellationAlreadyDoneAtComfinoPay()
    {
        $this->handler->errors = [new ServiceUnavailable('Down.', 503), new NotFound('Order not found.')];
        $this->submit();
        $this->clock->now += 7200;

        $result = $this->queue->process(10);

        $this->assertSame(1, $result->processed);
        $this->assertSame([], $this->storage->rows);
        $this->assertSame([], $this->deadLetters->reports);
    }

    public function testDrainDropsAndReportsAnInvalidCancellation()
    {
        $this->handler->errors = [new ServiceUnavailable('Down.', 503), new RequestValidationError('Invalid order ID.')];
        $this->submit();
        $this->clock->now += 7200;

        $result = $this->queue->process(10);

        $this->assertSame(1, $result->deadLettered);
        $this->assertSame([], $this->storage->rows);
        $this->assertCount(1, $this->deadLetters->reports);
    }

    /**
     * A request given up after its last attempt says nothing about whether ComfinoPay answers now, so its report must
     * not count toward the circuit that hides the payment option.
     */
    public function testDeadLetterReportDoesNotCountTowardTheCircuit()
    {
        $error = new ServiceUnavailable('Down.', 503);

        $this->callIgnoringMissingPrestaShop(function () use ($error) {
            ApiClient::reportApiError('Order cancellation given up (ComfinoPay API)', $error);
        });

        $this->assertSame(0, ApiHealth::getHealth()['consecutive_failures']);

        // The same failure on a live call does count.
        $this->callIgnoringMissingPrestaShop(function () use ($error) {
            ApiClient::processApiError('Order cancellation (ComfinoPay API)', $error);
        });

        $this->assertSame(1, ApiHealth::getHealth()['consecutive_failures']);

        $reporter = file_get_contents(self::ROOT . '/src/Queue/DeadLetterReporter.php');

        $this->assertContains('ApiClient::reportApiError(', $reporter);
        $this->assertNotContains('processApiError', $reporter);
    }

    public function testReportersNeverThrowAndLeaveTheHealthRecordAlone()
    {
        $request = QueuedRequest::create('cancel_order', ['orderId' => 'ABC', 'idOrder' => 7], time(), 's2');

        (new DeadLetterReporter())->report($request, new ServiceUnavailable('Down.', 503));
        (new TenantPauseReporter())->reportPaused(
            's2',
            $request,
            new AuthorizationError('Invalid API key.'),
            TenantPauseReporterInterface::REASON_CREDENTIALS_REJECTED
        );

        $this->assertSame(0, ApiHealth::getHealth()['consecutive_failures']);
        $this->assertNull(ApiHealth::getLastDrain(), 'Pause reasons come from the drain result, not from the reporter.');
    }

    public function testQueueLogRedactsAndCapsTheErrorText()
    {
        $context = QueueLogger::sanitizeContext([
            'operationType' => 'cancel_order',
            'payload' => ['orderId' => 'ABC', 'idOrder' => 7],
            'tenantKey' => 's2',
            'error' => 'RequestValidationError: Customer jan.kowalski@example.com, phone +48 600 700 800, at 2026-11-21 08:14:03. ' .
                str_repeat('x', 1000),
        ]);

        $this->assertNotContains('jan.kowalski@example.com', $context['error']);
        $this->assertNotContains('600 700 800', $context['error']);
        $this->assertContains('2026-11-21 08:14:03', $context['error']);
        $this->assertLessThanOrEqual(512, strlen($context['error']));
        $this->assertSame(['orderId' => 'ABC', 'idOrder' => 7], $context['payload']);
        $this->assertSame('s2', $context['tenantKey']);
        $this->assertSame(['error' => null], QueueLogger::sanitizeContext(['error' => null]));
    }

    public function testFailedProcessQueueDrainIsLoggedWithoutTheMessage()
    {
        $endpoint = file_get_contents(self::ROOT . '/src/Queue/ProcessQueueEndpoint.php');
        $catch = substr($endpoint, strpos($endpoint, '$result = $drain($tenantKey);'), 600);

        $this->assertContains('DebugLogger::logEvent(', $catch);
        $this->assertContains("'exception' => get_class(\$e)", $catch);
        $this->assertNotContains('getMessage()', $catch);
        $this->assertContains('return [500, []];', $catch);
    }

    public function testManualDrainIsRefusedWhileTheQueueIsOff()
    {
        $settingsForm = file_get_contents(self::ROOT . '/src/View/SettingsForm.php');
        $branch = substr($settingsForm, strpos($settingsForm, "\\Tools::isSubmit('submit_queue_drain')"), 800);

        $switchCheck = strpos($branch, 'if (!ConfigManager::isRetryQueueEnabled()) {');
        $drain = strpos($branch, 'QueueBootstrap::drain()');

        $this->assertNotFalse($switchCheck);
        $this->assertNotFalse($drain);
        $this->assertLessThan($drain, $switchCheck);
    }

    private function submit()
    {
        return $this->queue->submit(CancelOrderHandler::OPERATION_TYPE, ['orderId' => 'ABC', 'idOrder' => 7], 's2');
    }

    /**
     * The reporting path ends in the PrestaShop module translator, which the unit test environment does not have; the
     * health record is written before that point.
     */
    private function callIgnoringMissingPrestaShop(callable $call)
    {
        try {
            $call();
        } catch (\Error $e) {
            $this->assertContains('not found', $e->getMessage());
        }
    }
}

class MovableClock implements ClockInterface
{
    /** @var int */
    public $now;

    public function __construct(int $now)
    {
        $this->now = $now;
    }

    public function now(): int
    {
        return $this->now;
    }
}

class ScriptedCancelHandler implements TenantAwareRetryableOperationHandlerInterface
{
    /** @var \Throwable[] Failures thrown by the next calls, in order; a call with none left succeeds */
    public $errors = [];

    public function execute($payload): void
    {
        $this->executeForTenant($payload, null);
    }

    public function executeForTenant($payload, $tenantKey): void
    {
        if (($error = array_shift($this->errors)) !== null) {
            throw $error;
        }
    }
}

class RecordingDeadLetters implements DeadLetterReporterInterface
{
    /** @var array<int, array{payload: array, error: \Throwable}> */
    public $reports = [];

    public function report($request, $error): void
    {
        $this->reports[] = ['payload' => $request->payload, 'error' => $error];
    }
}

class RecordingPauses implements TenantPauseReporterInterface
{
    /** @var array<int, array{tenantKey: string|null, reason: string}> */
    public $reports = [];

    public function reportPaused($tenantKey, $request, $error, $reason): void
    {
        $this->reports[] = ['tenantKey' => $tenantKey, 'reason' => $reason];
    }
}

/**
 * Keeps rows by id and honours the tenant filter, the due-at gate and RetryQueueStorageInterface::UNSCOPED_TENANT.
 */
class ReportingQueueStorage implements RetryQueueStorageInterface
{
    /** @var array<int, QueuedRequest> */
    public $rows = [];
    /** @var int */
    private $nextId = 1;

    public function enqueue($request): void
    {
        $this->rows[$this->nextId] = $request->withId($this->nextId);
        ++$this->nextId;
    }

    public function peekBatch($limit, $tenantKey = null, $dueAt = null): array
    {
        $batch = [];

        foreach ($this->rows as $row) {
            if ($this->matches($row, $tenantKey)) {
                $batch[] = $row;
            }
        }

        return array_slice($batch, 0, $limit);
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
        return count($this->peekBatch(PHP_INT_MAX, $tenantKey));
    }

    public function pendingTenantKeys($dueAt = null): array
    {
        $keys = [];

        foreach ($this->rows as $row) {
            if (!in_array($row->tenantKey, $keys, true)) {
                $keys[] = $row->tenantKey;
            }
        }

        return $keys;
    }

    private function matches(QueuedRequest $row, $tenantKey): bool
    {
        if ($tenantKey === null) {
            return true;
        }

        if ($tenantKey === RetryQueueStorageInterface::UNSCOPED_TENANT) {
            return $row->tenantKey === null || $row->tenantKey === '';
        }

        return $row->tenantKey === $tenantKey;
    }
}
