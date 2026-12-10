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

use Comfino\Api\ApiClient;
use Comfino\Api\ApiHealth;
use Comfino\Common\Backend\Factory\OutboundRequestQueueFactory;
use Comfino\Common\Backend\Queue\OutboundRequestQueue;
use Comfino\Common\Backend\Queue\OutboundRequestQueueProcessor;
use Comfino\Common\Backend\Queue\QueueDrainResult;
use Comfino\Common\Backend\Queue\QueueSchema;
use Comfino\Common\Backend\Queue\ReportErrorHandler;
use Comfino\Common\Backend\Queue\SqlRetryQueueStorage;
use Comfino\Configuration\ConfigManager;
use Comfino\DebugLogger;
use Comfino\PluginShared\CacheManager;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Builds the outbound request queue on first use and manages its table.
 *
 * Nothing here runs from Main::init(): building the queue reads the configuration and the storage touches the
 * database, which pages that never send a request must not pay for.
 */
final class QueueBootstrap
{
    /** Rows older than this are deleted on every drain, whatever their state (paused, backing off). */
    public const RETENTION_SECONDS = 30 * 86400;

    /** @var SqlRetryQueueStorage|null */
    private static $storage;
    /** Items sent by the drain at the end of a request that stored an error report. */
    public const SHUTDOWN_DRAIN_BATCH_SIZE = 5;
    /** Seconds between two looks at the queue by ordinary shop requests (see scheduleTrafficDrain()). */
    public const TRAFFIC_LOOK_INTERVAL = 60;
    private const TRAFFIC_LOOK_CACHE_KEY = 'outbound_queue_traffic_look';

    /** @var OutboundRequestQueue|null */
    private static $outboundQueue;
    /** @var OutboundRequestQueue|null */
    private static $errorReportQueue;
    /** @var bool */
    private static $drainScheduled = false;
    /** @var OutboundRequestQueueProcessor|null */
    private static $queueProcessor;

    public static function getOutboundQueue(): OutboundRequestQueue
    {
        if (self::$outboundQueue === null) {
            $options = ConfigManager::getRetryQueueOptions();

            self::$outboundQueue = (new OutboundRequestQueueFactory())->create(
                self::getStorage(),
                [
                    CancelOrderHandler::OPERATION_TYPE => new CancelOrderHandler(),
                    ReportErrorHandler::OPERATION_TYPE => self::createReportErrorHandler(),
                ],
                new QueueLogger(),
                new DeadLetterReporter(),
                null,
                null,
                $options['max_attempts'],
                null,
                $options['base_delay'],
                $options['max_delay'],
                1,
                new TenantPauseReporter()
            );
        }

        return self::$outboundQueue;
    }

    /**
     * Queue the error reporter stores its reports in. Only stores: the reports are sent by the drains of the main queue,
     * which has the same handler. Its storage never throws, so a broken queue table cannot break error reporting.
     */
    public static function getErrorReportQueue(): OutboundRequestQueue
    {
        if (self::$errorReportQueue === null) {
            $options = ConfigManager::getRetryQueueOptions();

            self::$errorReportQueue = (new OutboundRequestQueueFactory())->create(
                new ErrorReportQueueStorage(self::getStorage()),
                [ReportErrorHandler::OPERATION_TYPE => self::createReportErrorHandler()],
                new QueueLogger(),
                null,
                null,
                null,
                $options['max_attempts'],
                null,
                $options['base_delay'],
                $options['max_delay']
            );
        }

        return self::$errorReportQueue;
    }

    /**
     * Sends the queued requests at the end of the current request, once. Called when the request stored an error
     * report, so reports reach ComfinoPay right away while it answers and wait in the queue while it does not.
     */
    public static function scheduleDrainAtShutdown(): void
    {
        if (self::$drainScheduled) {
            return;
        }

        self::$drainScheduled = true;

        register_shutdown_function([self::class, 'drainAtShutdown']);
    }

    /**
     * Lets an ordinary shop request send the waiting queue at its end, so cancellations and reports that waited out a
     * ComfinoPay outage go out without the cron task: at most one look at the queue per interval, a drain only when
     * requests are waiting, and the drain keeps its cooldown after a failed attempt. Never throws.
     */
    public static function scheduleTrafficDrain(): void
    {
        if (self::$drainScheduled || !ConfigManager::isRetryQueueEnabled() || !ConfigManager::hasApiKey()) {
            return;
        }

        (new TrafficDrainGate(
            static function (): bool {
                if (CacheManager::get(self::TRAFFIC_LOOK_CACHE_KEY) !== null) {
                    return false;
                }

                CacheManager::set(self::TRAFFIC_LOOK_CACHE_KEY, time(), self::TRAFFIC_LOOK_INTERVAL);

                return true;
            },
            static function (): ?int {
                return self::getPendingCount();
            },
            [self::class, 'scheduleDrainAtShutdown']
        ))->run();
    }

    /**
     * Shutdown function of scheduleDrainAtShutdown(). PHP-FPM and LiteSpeed end the response first, so the shopper does
     * not wait; elsewhere the drain adds one short request per waiting item, and the cooldown after a failed drain
     * keeps later requests from trying again while ComfinoPay does not answer. Never throws and prints nothing.
     */
    public static function drainAtShutdown(): void
    {
        try {
            if (PHP_SAPI !== 'cli') {
                if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }

                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                } elseif (function_exists('litespeed_finish_request')) {
                    @litespeed_finish_request();
                }
            }

            ignore_user_abort(true);

            ob_start();

            try {
                self::drainQuietly(self::SHUTDOWN_DRAIN_BATCH_SIZE);
            } finally {
                ob_end_clean();
            }
        } catch (\Throwable $e) {
            // The cron job, the status webhook and processqueue send the queue later.
        }
    }

    public static function getStorage(): SqlRetryQueueStorage
    {
        if (self::$storage === null) {
            self::$storage = new SqlRetryQueueStorage(new PrestaShopQueueDatabaseAdapter());
        }

        return self::$storage;
    }

    /**
     * The drain entry point for all shops. The cooldown is stored in the module cache, which Main::init() scopes per
     * shop.
     */
    public static function getQueueProcessor(): OutboundRequestQueueProcessor
    {
        if (self::$queueProcessor === null) {
            self::$queueProcessor = self::createProcessor(null);
        }

        return self::$queueProcessor;
    }

    /**
     * Sends the queued requests that are due, for one shop (tenant key) or for all, and records the result for the
     * diagnostics tab. Rows past the retention window are deleted first.
     */
    public static function drain(?string $tenantKey = null, ?int $batchSize = null): QueueDrainResult
    {
        self::purgeExpired();

        $processor = $tenantKey === null && $batchSize === null
            ? self::getQueueProcessor()
            : self::createProcessor($tenantKey, $batchSize);
        $result = $processor->process();

        ApiHealth::recordDrain($result);

        DebugLogger::logEvent(
            '[QUEUE]',
            'Request queue drained.',
            [
                'tenantKey' => $tenantKey,
                'skipped' => $result->skipped,
                'processed' => $result->processed,
                'requeued' => $result->requeued,
                'deadLettered' => $result->deadLettered,
                'notDue' => $result->notDue,
                'remaining' => $result->remaining,
            ]
        );

        return $result;
    }

    /**
     * Drain run at the end of another request (cron hook, webhook). Never throws: the request that runs it must end the
     * same way with or without the queue.
     */
    public static function drainQuietly(?int $batchSize = null): void
    {
        if (!ConfigManager::isRetryQueueEnabled()) {
            return;
        }

        try {
            if (self::getStorage()->count() > 0) {
                self::drain(null, $batchSize);
            }
        } catch (\Throwable $e) {
            DebugLogger::logEvent(
                '[QUEUE]',
                'Request queue drain failed.',
                ['exception' => get_class($e), 'error_message' => $e->getMessage()]
            );
        }
    }

    /**
     * Sends the response of the current request to the client, closes the connection, then drains the queue. The drain
     * must neither delay nor change that response, so it runs only once the client has the whole response.
     *
     * @return bool Whether the response was sent; the caller must not send it again
     */
    public static function respondThenDrain(string $responseBody): bool
    {
        if (!ConfigManager::isRetryQueueEnabled() || !(self::getPendingCount() > 0)) {
            return false;
        }

        // The drain continues after the client has closed its end of the connection.
        ignore_user_abort(true);

        if (!self::sendResponseAndCloseConnection($responseBody)) {
            /* The connection could not be closed early (output already started), so a drain here would hold the
               client until it ends. The response has been sent; the cron job and processqueue drain the queue. */
            return true;
        }

        // Nothing the drain prints (a notice with display_errors on) may follow the response.
        ob_start();

        try {
            self::drainQuietly();
        } finally {
            ob_end_clean();
        }

        return true;
    }

    /**
     * Number of queued requests, for one shop (tenant key, '' = rows without a shop) or all, of one operation type or
     * all. Null when the table cannot be read.
     */
    public static function getPendingCount(?string $tenantKey = null, ?string $operationType = null): ?int
    {
        try {
            if ($operationType === null) {
                return self::getStorage()->count($tenantKey);
            }

            $conditions = ["operation_type = '" . pSQL($operationType) . "'"];

            if ($tenantKey !== null) {
                $conditions[] = $tenantKey === ''
                    ? "(tenant_key IS NULL OR tenant_key = '')"
                    : "tenant_key = '" . pSQL($tenantKey) . "'";
            }

            $rows = \Db::getInstance()->executeS(
                'SELECT COUNT(*) AS cnt FROM `' . self::getTableName() . '` WHERE ' . implode(' AND ', $conditions),
                true,
                false
            );

            return is_array($rows) ? (int) ($rows[0]['cnt'] ?? 0) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Tenant keys of the shops of this installation; empty without Multistore, where rows carry no tenant key.
     *
     * @return string[]
     */
    public static function getKnownTenantKeys(): array
    {
        if (!\Shop::isFeatureActive()) {
            return [];
        }

        $tenantKeys = [];

        foreach (\Shop::getShops(false, null, true) as $idShop) {
            if (($tenantKey = ConfigManager::getShopScope((int) $idShop)) !== null) {
                $tenantKeys[] = $tenantKey;
            }
        }

        return $tenantKeys;
    }

    /**
     * Sends an order cancellation through the queue: one short attempt now, and on a failure a later attempt can fix,
     * a queued retry.
     *
     * @param string $orderId Order ID as ComfinoPay knows it (the reference when COMFINO_USE_ORDER_REFERENCE is on)
     * @param int $idOrder PrestaShop order ID, for the terminal status check before each attempt
     * @param int $idShop Shop that owns the order, whose API key the cancellation is sent with
     *
     * @return string|null A SubmitResult value, or null when the queue is off or unusable: the caller then sends the
     *                     cancellation directly
     */
    public static function submitCancellation(string $orderId, int $idOrder, int $idShop): ?string
    {
        if (!ConfigManager::isRetryQueueEnabled()) {
            return null;
        }

        try {
            return self::getOutboundQueue()->submit(
                CancelOrderHandler::OPERATION_TYPE,
                ['orderId' => $orderId, 'idOrder' => $idOrder],
                ConfigManager::getShopScope($idShop)
            );
        } catch (\Throwable $e) {
            // Usually a missing queue table (interrupted upgrade, files replaced by hand).
            DebugLogger::logEvent(
                '[QUEUE]',
                'Request queue unavailable, order cancellation sent directly.',
                ['idOrder' => $idOrder, 'exception' => get_class($e), 'error_message' => $e->getMessage()]
            );

            return null;
        }
    }

    /**
     * Creates the queue table unless it exists (install, upgrade, module reset).
     */
    public static function createTable(): bool
    {
        try {
            return (bool) \Db::getInstance()->execute(
                QueueSchema::createTableSql(self::getTableName(), self::getTableEngine(), 'utf8'),
                false
            );
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function dropTable(): bool
    {
        try {
            return (bool) \Db::getInstance()->execute(QueueSchema::dropTableSql(self::getTableName()), false);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function getTableName(): string
    {
        return _DB_PREFIX_ . QueueSchema::TABLE;
    }

    /**
     * Drops the built queue and processor, so the next use reads the current configuration.
     */
    public static function reset(): void
    {
        self::$storage = null;
        self::$outboundQueue = null;
        self::$errorReportQueue = null;
        self::$queueProcessor = null;
    }

    /**
     * Sends the response and ends it for the client while the script keeps running, on any server API:
     * - PHP-FPM and LiteSpeed end the response with their own function;
     * - elsewhere (Apache mod_php, CGI, ...) the response goes out unbuffered and uncompressed, with an exact
     *   Content-Length and "Connection: close", so the client has it complete as soon as the last byte arrives.
     *
     * @return bool False when the response was sent but the connection may stay open until the script ends
     */
    private static function sendResponseAndCloseConnection(string $responseBody): bool
    {
        // A drain that waits for the API must not keep the session locked for the customer's other requests.
        if (function_exists('session_status') && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        if (function_exists('fastcgi_finish_request')) {
            echo $responseBody;

            return fastcgi_finish_request();
        }

        if (function_exists('litespeed_finish_request')) {
            echo $responseBody;

            return litespeed_finish_request();
        }

        /* Anything buffered so far belongs in front of the response, as it would on a plain exit. Buffers that cannot
           be removed (and may transform the output) leave the length unknown. */
        $buffered = '';

        while (ob_get_level() > 0) {
            $status = ob_get_status();

            if (isset($status['flags']) && !($status['flags'] & PHP_OUTPUT_HANDLER_REMOVABLE)) {
                break;
            }

            $buffered = (string) ob_get_clean() . $buffered;
        }

        $output = $buffered . $responseBody;

        if (headers_sent() || ob_get_level() > 0) {
            echo $output;

            flush();

            return false;
        }

        // Compression would change the length declared below.
        if (ini_get('zlib.output_compression')) {
            ini_set('zlib.output_compression', '0');
        }

        if (function_exists('apache_setenv')) {
            apache_setenv('no-gzip', '1');
        }

        header('Content-Length: ' . strlen($output));
        header('Connection: close');

        echo $output;

        flush();

        return true;
    }

    /**
     * Reports are stored without a shop (the shared error logger passes no scope), so the client of the current shop
     * sends them, with the short timeouts of queued requests.
     */
    private static function createReportErrorHandler(): ReportErrorHandler
    {
        return new ReportErrorHandler(static function () {
            return ApiClient::getMinimalTimeoutInstance();
        });
    }

    private static function createProcessor(?string $tenantKey, ?int $batchSize = null): OutboundRequestQueueProcessor
    {
        $options = ConfigManager::getRetryQueueOptions();

        try {
            $cachePool = CacheManager::getCachePool();
        } catch (\Throwable $e) {
            // No cooldown is better than no drain.
            $cachePool = null;
        }

        return new OutboundRequestQueueProcessor(
            self::getOutboundQueue(),
            null,
            null,
            $batchSize !== null ? min($batchSize, $options['batch_size']) : $options['batch_size'],
            $options['cooldown'],
            $cachePool,
            $tenantKey
        );
    }

    private static function purgeExpired(): void
    {
        try {
            $purged = self::getStorage()->purgeOlderThan(time() - self::RETENTION_SECONDS);

            if ($purged > 0) {
                DebugLogger::logEvent('[QUEUE]', 'Expired queued requests deleted.', ['count' => $purged]);
            }
        } catch (\Throwable $e) {
            // The sweep runs again with the next drain.
        }
    }

    /**
     * The shop's table engine. QueueSchema accepts InnoDB and MyISAM only; anything else gets InnoDB.
     */
    private static function getTableEngine(): string
    {
        $engine = defined('_MYSQL_ENGINE_') ? (string) _MYSQL_ENGINE_ : '';

        return strcasecmp($engine, 'MyISAM') === 0 ? 'MyISAM' : 'InnoDB';
    }
}
