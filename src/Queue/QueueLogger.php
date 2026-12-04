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

use Comfino\Api\SensitiveDataRedactor;
use Comfino\Common\Backend\Queue\SqlRetryQueueStorage;
use Comfino\DebugLogger;
use ComfinoExternal\Psr\Log\AbstractLogger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Passes the queue's own log entries to the module's debug log, with the context as separate fields. The error text
 * holds the API's raw message, so it is redacted and capped like the stored last_error.
 */
final class QueueLogger extends AbstractLogger
{
    private const MESSAGE_PREFIX = '[REQUEST_QUEUE] ';

    public function log($level, $message, array $context = [])
    {
        try {
            $message = (string) $message;

            if (strpos($message, self::MESSAGE_PREFIX) === 0) {
                $message = substr($message, strlen(self::MESSAGE_PREFIX));
            }

            DebugLogger::logEvent(
                '[REQUEST_QUEUE]',
                $message,
                array_merge(['level' => (string) $level], self::sanitizeContext($context))
            );
        } catch (\Throwable $e) {
            // Logging must never break a drain.
        }
    }

    /**
     * @param array<string, mixed> $context Context of a queue log entry
     *
     * @return array<string, mixed> The same context with the error text redacted and capped
     */
    public static function sanitizeContext(array $context): array
    {
        if (isset($context['error']) && is_string($context['error'])) {
            $context['error'] = SensitiveDataRedactor::truncate(
                SensitiveDataRedactor::redactText($context['error']),
                SqlRetryQueueStorage::LAST_ERROR_MAX_BYTES
            );
        }

        return $context;
    }
}
