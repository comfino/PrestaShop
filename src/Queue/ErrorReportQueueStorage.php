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

namespace Comfino\Queue;

use Comfino\Common\Backend\Queue\ReportErrorHandler;
use Comfino\Common\Backend\Queue\RetryQueueStorageInterface;
use Comfino\DebugLogger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Queue storage of the error reporter: error reports are stored in the request queue and sent by the next drain.
 *
 * Error reporting must never fail the request that reports: a report that cannot be stored (missing table, database
 * error) or exceeds the limit of waiting reports is dropped here, and the error stays in the local error log. Every
 * stored report schedules a drain at the end of the request, so reports still go out right away while ComfinoPay
 * answers.
 */
final class ErrorReportQueueStorage implements RetryQueueStorageInterface
{
    /** Waiting reports kept during a long outage; later reports stay in the local error log only. */
    public const MAX_PENDING_REPORTS = 200;

    /** @var RetryQueueStorageInterface */
    private $storage;
    /** @var callable(): ?int */
    private $countPendingReports;
    /** @var callable(): void */
    private $onStored;

    public function __construct(
        RetryQueueStorageInterface $storage,
        ?callable $countPendingReports = null,
        ?callable $onStored = null
    ) {
        $this->storage = $storage;
        $this->countPendingReports = $countPendingReports ?? static function (): ?int {
            return QueueBootstrap::getPendingCount(null, ReportErrorHandler::OPERATION_TYPE);
        };
        $this->onStored = $onStored ?? [QueueBootstrap::class, 'scheduleDrainAtShutdown'];
    }

    public function enqueue($request): void
    {
        try {
            $pendingReports = ($this->countPendingReports)();

            if ($pendingReports === null) {
                // The queue table cannot be read: storing would fail too.
                return;
            }

            if ($pendingReports >= self::MAX_PENDING_REPORTS) {
                DebugLogger::logEvent(
                    '[QUEUE]',
                    'Error report not queued: too many reports waiting.',
                    ['limit' => self::MAX_PENDING_REPORTS, 'errorCode' => $request->payload['errorCode'] ?? null]
                );

                return;
            }

            $this->storage->enqueue($request);
        } catch (\Throwable $e) {
            try {
                DebugLogger::logEvent('[QUEUE]', 'Error report not queued.', ['exception' => get_class($e)]);
            } catch (\Throwable $loggingError) {
                // Nothing left to record it with.
            }

            return;
        }

        try {
            ($this->onStored)();
        } catch (\Throwable $e) {
            // The cron job, the status webhook and processqueue send it later.
        }
    }

    public function peekBatch($limit, $tenantKey = null, $dueAt = null): array
    {
        return $this->storage->peekBatch($limit, $tenantKey, $dueAt);
    }

    public function update($request): void
    {
        $this->storage->update($request);
    }

    public function remove($request): void
    {
        $this->storage->remove($request);
    }

    public function count($tenantKey = null): int
    {
        return $this->storage->count($tenantKey);
    }

    public function pendingTenantKeys($dueAt = null): array
    {
        return $this->storage->pendingTenantKeys($dueAt);
    }
}
