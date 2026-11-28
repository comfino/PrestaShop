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

namespace Comfino\Api;

use Comfino\Api\Exception\AccessDenied;
use Comfino\Api\Exception\TooManyRequests;
use Comfino\Common\Backend\Factory\ApiClientFactory;
use Comfino\Common\Backend\Log\ResponseBodySummarizer;
use Comfino\Common\Exception\ConnectionTimeout;
use Comfino\Common\Frontend\FrontendHelper;
use Comfino\Configuration\ConfigManager;
use Comfino\DebugLogger;
use Comfino\ErrorLogger;
use Comfino\Extended\Api\Dto\Plugin\OperationContext;
use Comfino\Main;
use ComfinoExternal\Psr\Http\Client\NetworkExceptionInterface;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ApiClient
{
    /** Cookie keeping the checkout track ID between the paywall render and the order-create request. */
    private const CHECKOUT_TRACK_ID_COOKIE = 'comfino_checkout_track_id';
    /** Same sliding lifetime as the SDK journey cookie, which the SDK clears when the shopper starts the payment. */
    private const CHECKOUT_TRACK_ID_COOKIE_TTL = 1800;
    /** Track ID format accepted from cookies and requests, shared with the frontend SDK and the Comfino API. */
    private const CHECKOUT_TRACK_ID_PATTERN = '/^[A-Za-z0-9_.:-]{1,128}$/';
    /** Cookie owned by the frontend SDK with the consent-gated shopper journey track ID (read only, never written). */
    private const JOURNEY_TRACK_ID_COOKIE = 'comfino_journey_track_id';
    /** Place-order request field with the paywall track ID, written by the frontend SDK. */
    public const TRACK_ID_REQUEST_FIELD = 'comfino_track_id';

    /** @var \Comfino\Common\Api\Client */
    private static $apiClient;
    /** @var \Comfino\Common\Api\Client Short-timeout, single-attempt client for queued requests. */
    private static $minimalTimeoutClient;

    public static function getInstance(?bool $sandboxMode = null, ?string $apiKey = null): \Comfino\Common\Api\Client
    {
        [$sandboxMode, $apiKey] = self::resolveCredentials($sandboxMode, $apiKey);

        if (self::$apiClient === null) {
            self::$apiClient = self::createClient($apiKey, ConfigManager::getTransportOptions());
        } else {
            self::repointClient(self::$apiClient, $apiKey);
        }

        return self::applySandboxMode(self::$apiClient, $sandboxMode);
    }

    /**
     * Client for requests sent through the outbound request queue: about 1 s to connect, 2 s to transfer and one
     * attempt (never 0, which the client would turn into 3), so a failed attempt is queued quickly instead of holding
     * the request. A separate instance, so the main client keeps its own timeouts.
     *
     * Like getInstance(), it is re-pointed on every call: pass the credentials of the shop the request belongs to.
     */
    public static function getMinimalTimeoutInstance(
        ?bool $sandboxMode = null,
        ?string $apiKey = null
    ): \Comfino\Common\Api\Client {
        [$sandboxMode, $apiKey] = self::resolveCredentials($sandboxMode, $apiKey);

        if (self::$minimalTimeoutClient === null) {
            self::$minimalTimeoutClient = self::createClient($apiKey, ConfigManager::getQueueTransportOptions());
        } else {
            self::repointClient(self::$minimalTimeoutClient, $apiKey);
        }

        return self::applySandboxMode(self::$minimalTimeoutClient, $sandboxMode);
    }

    /**
     * Fills in the credentials not given, from the current shop context.
     *
     * @return array{0: bool, 1: string|null}
     */
    private static function resolveCredentials(?bool $sandboxMode, ?string $apiKey): array
    {
        if ($sandboxMode === null) {
            $sandboxMode = ConfigManager::isSandboxMode();
        }

        if ($apiKey === null) {
            if ($sandboxMode) {
                $apiKey = ConfigManager::getConfigurationValue('COMFINO_SANDBOX_API_KEY');
            } else {
                $apiKey = ConfigManager::getConfigurationValue('COMFINO_API_KEY');
            }
        }

        return [$sandboxMode, $apiKey];
    }

    /**
     * @param int[] $transportOptions [connectTimeout, transferTimeout, connectAttempts]
     */
    private static function createClient(?string $apiKey, array $transportOptions): \Comfino\Common\Api\Client
    {
        [$connectTimeout, $transferTimeout, $connectAttempts] = $transportOptions;

        $client = (new ApiClientFactory())->createClient(
            $apiKey,
            sprintf(
                'PS Comfino [%s], PS [%s], SF [%s], PHP [%s], %s',
                ...array_merge(
                    array_values(ConfigManager::getEnvironmentInfo([
                        'plugin_version',
                        'shop_version',
                        'symfony_version',
                        'php_version',
                    ])),
                    [\Tools::getShopDomain()]
                )
            ),
            ConfigManager::getApiHost(),
            \Context::getContext()->language->iso_code,
            $connectTimeout,
            $transferTimeout,
            $connectAttempts,
            self::getDevEnvCurlOptions()
        );

        $client->addCustomHeader('Comfino-Build-Timestamp', (string) COMFINO_BUILD_TS);
        $client->setClientHostName(\Tools::getShopDomain());

        return $client;
    }

    private static function repointClient(\Comfino\Common\Api\Client $client, ?string $apiKey): void
    {
        $client->setCustomApiHost(ConfigManager::getApiHost());
        $client->setApiKey($apiKey);
        $client->setApiLanguage(\Context::getContext()->language->iso_code);
    }

    private static function applySandboxMode(
        \Comfino\Common\Api\Client $client,
        bool $sandboxMode
    ): \Comfino\Common\Api\Client {
        if ($sandboxMode) {
            $client->enableSandboxMode();
        } else {
            $client->disableSandboxMode();
        }

        return $client;
    }

    /**
     * The shared client restricts cURL to HTTPS. A local development API host set via COMFINO_DEV_API_HOST may be plain
     * HTTP, so HTTP is allowed again for that case only.
     */
    private static function getDevEnvCurlOptions(): array
    {
        if (!ConfigManager::useDevEnvVars() || stripos((string) ConfigManager::getApiHost(), 'http://') !== 0) {
            return [];
        }

        return [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        ];
    }

    /**
     * Pins this instance's trackId to the checkout-scoped cookie value, so a checkout-page paywall render and the
     * later separate order-create request share the same trackId. Checkout-only: never call this from product-page
     * rendering, where a fresh trackId per page load is still correct behavior.
     *
     * When the merchant enabled statistics consent, a valid SDK-owned journey cookie (set only with the shopper's
     * analytics consent) takes precedence, so product-page widget events and checkout share one trackId. The journey
     * cookie is never read with the setting off, and never written here.
     *
     * A valid track ID sent with the place-order request by the frontend SDK (the one of the paywall events, see
     * TRACK_ID_REQUEST_FIELD) wins over both cookies: the SDK clears the journey cookie when the payment starts, and
     * the checkout cookie may be missing or expired by then.
     *
     * @param string $submittedTrackId Track ID from the place-order request, empty when the request has none
     *
     * @return void
     */
    public static function pinCheckoutTrackId(string $submittedTrackId = ''): void
    {
        $client = self::getInstance();

        if (preg_match(self::CHECKOUT_TRACK_ID_PATTERN, $submittedTrackId) === 1) {
            $client->setTrackId($submittedTrackId);
        } elseif (ConfigManager::getConfigurationValue('COMFINO_PAYWALL_TRACKING_CONSENT') &&
            self::isValidTrackIdCookie(self::JOURNEY_TRACK_ID_COOKIE)
        ) {
            $client->setTrackId($_COOKIE[self::JOURNEY_TRACK_ID_COOKIE]);
        } elseif (self::isValidTrackIdCookie(self::CHECKOUT_TRACK_ID_COOKIE)) {
            $client->setTrackId($_COOKIE[self::CHECKOUT_TRACK_ID_COOKIE]);
        }

        self::writeCheckoutTrackIdCookie($client->getTrackId(), time() + self::CHECKOUT_TRACK_ID_COOKIE_TTL);
    }

    /**
     * Releases the checkout-scoped trackId after the order was created with it, so the next checkout of the same
     * browser (a retry after a failed or canceled payment, another order within the cookie lifetime) starts a new
     * journey instead of reusing the trackId of the finished one.
     *
     * The SDK-owned journey cookie is not touched here: the SDK clears it itself when the payment starts.
     */
    public static function releaseCheckoutTrackId(): void
    {
        unset($_COOKIE[self::CHECKOUT_TRACK_ID_COOKIE]);

        self::writeCheckoutTrackIdCookie('', time() - 3600);
    }

    /**
     * Writes the checkout trackId cookie (an expiry in the past deletes it).
     */
    private static function writeCheckoutTrackIdCookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }

        /* Browsers drop a Secure cookie sent over plain HTTP, which would leave the order-create request without
           the checkout trackId. */
        $secure = \Tools::usingSecureMode();

        if (PHP_VERSION_ID >= 70300) {
            setcookie(self::CHECKOUT_TRACK_ID_COOKIE, $value, [
                'expires' => $expires,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        } else {
            /* PHP 7.1/7.2 target: setcookie()'s array-options 4th param (needed for a clean SameSite flag) requires
               PHP 7.3+. SameSite is set via the well-known path-suffix workaround instead. Since PHP 8.1, setcookie()
               rejects ";"/" " in the "path" arg, so this branch must stay 7.3-excluded. */
            setcookie(
                self::CHECKOUT_TRACK_ID_COOKIE,
                $value,
                $expires,
                '/; SameSite=Lax',
                '',
                $secure,
                true
            );
        }
    }

    public static function processApiError(
        string $errorPrefix,
        \Throwable $exception,
        string $context = OperationContext::ApiCommunication
    ): array {
        // A timeout, connection error, 429 or 5xx counts toward the circuit that withdraws the payment option.
        ApiHealth::recordFailure($exception);

        return self::handleApiError($errorPrefix, $exception, $context);
    }

    /**
     * Logs and reports an API error like processApiError(), without counting it toward the circuit: for failures that
     * do not describe the API's current state, such as a queued request given up after its last attempt.
     */
    public static function reportApiError(
        string $errorPrefix,
        \Throwable $exception,
        string $context = OperationContext::ApiCommunication
    ): void {
        self::handleApiError($errorPrefix, $exception, $context);
    }

    /**
     * @return array{title: string, error_details: mixed}
     */
    private static function handleApiError(string $errorPrefix, \Throwable $exception, string $context): array
    {
        $userErrorMessage = Main::translate(
            'There was a technical problem. Please try again in a moment and it should work!'
        );

        $statusCode = 500;
        $isTimeout = false;
        $connectAttemptIdx = 1;
        $connectionTimeout = ConfigManager::getConfigurationValue('COMFINO_API_CONNECT_TIMEOUT', 3);
        $transferTimeout = ConfigManager::getConfigurationValue('COMFINO_API_TIMEOUT', 5);

        if ($exception instanceof HttpErrorExceptionInterface) {
            $statusCode = $exception->getStatusCode();
            $url = $exception->getUrl();
            $requestBody = $exception->getRequestBody();
            $responseBody = $exception->getResponseBody();

            if ($exception instanceof AccessDenied && $statusCode === 404) {
                $userErrorMessage = $exception->getMessage();
            } elseif ($exception instanceof ConnectionTimeout) {
                $isTimeout = true;
                $connectAttemptIdx = $exception->getConnectAttemptIdx();
                $connectionTimeout = $exception->getConnectionTimeout();
                $transferTimeout = $exception->getTransferTimeout();

                DebugLogger::logEvent(
                    '[API_TIMEOUT]',
                    $errorPrefix,
                    [
                        'exception' => $exception->getPrevious() !== null ? get_class($exception->getPrevious()) : '',
                        'code' => $exception->getPrevious() !== null ? $exception->getPrevious()->getCode() : 0,
                        'connect_attempt_idx' => $exception->getConnectAttemptIdx(),
                        'connection_timeout' => $exception->getConnectionTimeout(),
                        'transfer_timeout' => $exception->getTransferTimeout(),
                    ]
                );
            } elseif ($statusCode < 500 && !$exception instanceof TooManyRequests) {
                $userErrorMessage = Main::translate(
                    'We have a configuration problem. The store is already working on a solution!'
                );
            } elseif ($statusCode < 504) {
                $userErrorMessage = Main::translate(
                    'It looks like we have an outage. We\'ll fix it as soon as possible!',
                    'comfino-payment-gateway'
                );
            }
        } elseif ($exception instanceof NetworkExceptionInterface) {
            $exception->getRequest()->getBody()->rewind();

            DebugLogger::logEvent('[API_NETWORK_ERROR]', $errorPrefix . " [{$exception->getMessage()}]");

            $url = $exception->getRequest()->getRequestTarget();
            $requestBody = $exception->getRequest()->getBody()->getContents();
            $responseBody = null;
        } else {
            $url = null;
            $requestBody = null;
            $responseBody = null;
        }

        $responseBody = ResponseBodySummarizer::summarize($responseBody);

        DebugLogger::logEvent(
            '[API_ERROR]',
            $errorPrefix,
            [
                'exception' => get_class($exception),
                'error_message' => $exception->getMessage(),
                'error_code' => $exception->getCode(),
                'error_file' => $exception->getFile(),
                'error_line' => $exception->getLine(),
                'error_trace' => $exception->getTraceAsString(),
            ]
        );

        ErrorLogger::sendError(
            $exception,
            $context,
            (string) $exception->getCode(),
            $exception->getMessage(),
            $url !== '' ? $url : null,
            $requestBody !== '' ? $requestBody : null,
            $responseBody !== '' ? $responseBody : null,
            $exception->getTraceAsString()
        );

        return [
            'title' => $userErrorMessage,
            'error_details' => FrontendHelper::prepareErrorDetails(
                $userErrorMessage,
                $statusCode,
                ConfigManager::useDevEnvVars(),
                $exception,
                $isTimeout,
                $connectAttemptIdx,
                $connectionTimeout,
                $transferTimeout,
                $url,
                $requestBody,
                $responseBody
            ),
        ];
    }

    private static function isValidTrackIdCookie(string $cookieName): bool
    {
        return isset($_COOKIE[$cookieName]) && is_string($_COOKIE[$cookieName]) &&
            preg_match(self::CHECKOUT_TRACK_ID_PATTERN, $_COOKIE[$cookieName]) === 1;
    }
}
