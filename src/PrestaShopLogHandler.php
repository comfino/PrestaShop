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

namespace Comfino;

use Comfino\PluginShared\CacheManager;
use ComfinoExternal\Monolog\Handler\AbstractProcessingHandler;
use ComfinoExternal\Monolog\Logger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Mirrors error-level records of the module's error log into Advanced Parameters > Logs, where a merchant looks for
 * module problems. The records reach the handler already redacted (the log processor runs first). The same message is
 * written at most once an hour, so the shop's log table does not grow with a repeating error.
 */
final class PrestaShopLogHandler extends AbstractProcessingHandler
{
    public const OBJECT_TYPE = 'Comfino';
    public const REPEAT_INTERVAL = 3600;
    private const MAX_MESSAGE_LENGTH = 500;

    /** @var bool */
    private static $registered = false;

    public function __construct()
    {
        parent::__construct(Logger::ERROR, true);
    }

    /**
     * Registers the handler on the error log channel of the shared library (once per request).
     */
    public static function register(): void
    {
        if (self::$registered) {
            return;
        }

        self::$registered = true;

        Common\Backend\Log\LoggerFactory::addHandlerFactory(static function (string $channel) {
            return $channel === Common\Backend\Log\LoggerFactory::CHANNEL_ERROR ? new self() : null;
        });
    }

    /**
     * Forgets the registration (the library keeps its factory list until it is reset as well).
     */
    public static function forgetRegistration(): void
    {
        self::$registered = false;
    }

    /**
     * @param array $record
     */
    protected function write(array $record)
    {
        $message = (string) ($record['message'] ?? '');

        if (isset($record['context']['error_code']) && is_string($record['context']['error_code'])) {
            $message = '[' . $record['context']['error_code'] . '] ' . $message;
        }

        $message = 'ComfinoPay: ' . self::truncate($message);

        if (!self::isDue($message)) {
            return;
        }

        try {
            \PrestaShopLogger::addLog(
                $message,
                (int) ($record['level'] ?? Logger::ERROR) >= Logger::CRITICAL ? 4 : 3,
                null,
                self::OBJECT_TYPE,
                null,
                true
            );
        } catch (\Throwable $e) {
            // The module's own error log still has the record.
        }
    }

    /**
     * True the first time a message is seen within the interval; false for its repeats.
     */
    private static function isDue(string $message): bool
    {
        try {
            $cache = CacheManager::getCachePool();
            $item = $cache->getItem('ps_log_mirror.' . md5($message));

            if ($item->isHit()) {
                return false;
            }

            $item->set(1);
            $item->expiresAfter(self::REPEAT_INTERVAL);
            $cache->save($item);

            return true;
        } catch (\Throwable $e) {
            // Without the cache the repeat guard is not available: skip rather than flood the table.
            return false;
        }
    }

    private static function truncate(string $message): string
    {
        return function_exists('mb_substr')
            ? mb_substr($message, 0, self::MAX_MESSAGE_LENGTH)
            : substr($message, 0, self::MAX_MESSAGE_LENGTH);
    }
}
