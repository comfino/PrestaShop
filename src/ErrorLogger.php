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

use Comfino\Api\ApiClient;
use Comfino\Api\Exception\AuthorizationError;
use Comfino\Configuration\ConfigManager;
use Comfino\Extended\Api\Dto\Plugin\ErrorSeverity;
use Comfino\Extended\Api\Dto\Plugin\OperationContext;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ErrorLogger
{
    /** @var Common\Backend\ErrorLogger */
    private static $errorLogger;

    public static function init(): void
    {
        static $initialized = false;

        /* Without an API key the module's PHP errors stay in the PHP log: the handlers would report them to ComfinoPay
           before the merchant has configured the service. Checked again on the next call. */
        if (!$initialized && ConfigManager::hasApiKey()) {
            self::getLoggerInstance()->init();

            $initialized = true;
        }
    }

    public static function getLoggerInstance(): Common\Backend\ErrorLogger
    {
        if (self::$errorLogger === null) {
            // Error records are mirrored to Advanced Parameters > Logs.
            PrestaShopLogHandler::register();

            self::$errorLogger = Common\Backend\ErrorLogger::getInstance(
                ApiClient::getInstance(),
                Main::getLogPath() . '/errors.log',
                \Tools::getShopDomain(),
                'PrestaShop',
                'modules/' . COMFINO_MODULE_NAME,
                ConfigManager::getEnvironmentInfo(),
                self::getReportQueue()
            );
        }

        return self::$errorLogger;
    }

    public static function sendError(
        \Throwable $exception,
        string $context,
        string $errorCode,
        string $errorMessage,
        ?string $apiRequestUrl = null,
        ?string $apiRequest = null,
        ?string $apiResponse = null,
        ?string $stackTrace = null
    ): void {
        if ($exception instanceof AuthorizationError) {
            // Don't collect authorization errors caused by empty or wrong API key (response with status code 401).
            return;
        }

        $severity = Common\Backend\ErrorLogger::resolveSeverity($exception);

        if ($severity === null || !ConfigManager::hasApiKey()) {
            /* Validation outcome (rejected request or invalid response, already visible at API side) - keep a local
               record only, never report it. Payloads travel as context, so the log processor redacts them. */
            $logContext = array_filter(
                [
                    'error_code' => $errorCode,
                    'api_url' => $apiRequestUrl,
                    'api_request' => $apiRequest,
                    'api_response' => $apiResponse,
                ],
                static function ($value): bool {
                    return $value !== null;
                }
            );

            self::getLoggerInstance()->logError(
                '[' . Common\Backend\ErrorLogger::classifyException($exception)->value . "][$context]",
                $errorMessage,
                $logContext
            );

            return;
        }

        self::getLoggerInstance()->sendError(
            Common\Backend\ErrorLogger::classifyException($exception),
            ErrorSeverity::from($severity),
            OperationContext::from($context),
            $errorCode,
            $errorMessage,
            $apiRequestUrl,
            $apiRequest,
            $apiResponse,
            $stackTrace
        );
    }

    /**
     * Reports a message without an exception (e.g. a recoverable misconfiguration observed by the plugin itself).
     * The message must be stable, free of IDs and personal data, and contain no stack trace.
     */
    public static function sendWarning(string $category, string $context, string $errorCode, string $errorMessage): void
    {
        if (!ConfigManager::hasApiKey()) {
            // Not configured: a local record only.
            self::getLoggerInstance()->logError("[$category][$context]", $errorMessage, ['error_code' => $errorCode]);

            return;
        }

        self::getLoggerInstance()->sendError(
            Extended\Api\Dto\Plugin\ErrorCategory::from($category),
            ErrorSeverity::from(ErrorSeverity::Warning),
            OperationContext::from($context),
            $errorCode,
            $errorMessage
        );
    }

    public static function clearLogs(): void
    {
        self::getLoggerInstance()->clearLogs();
    }

    /**
     * With the request queue on, reports are stored in the queue and sent by its drains (at the end of the request that
     * stored them, by the cron job, after a status update), so a report survives a ComfinoPay outage. Without it, or
     * when the queue cannot be built, each report is sent once, right away.
     */
    private static function getReportQueue(): ?Common\Backend\Queue\OutboundRequestQueue
    {
        try {
            return ConfigManager::isRetryQueueEnabled() ? Queue\QueueBootstrap::getErrorReportQueue() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
