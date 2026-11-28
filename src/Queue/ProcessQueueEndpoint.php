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

use Comfino\Api\Exception\AccessDenied;
use Comfino\Api\Exception\AuthorizationError;
use Comfino\Common\Backend\Auth\HmacRequestVerifier;
use Comfino\Common\Backend\Clock\ClockInterface;
use Comfino\Common\Backend\Queue\QueueDrainResult;
use Comfino\DebugLogger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Decides the response of the processqueue front controller, which sends the queued requests that are due.
 *
 * The request is a POST whose JSON body holds an integer "timestamp" (accepted within 300 s of the shop's clock) and an
 * optional "tenantKey" (one shop's queue), signed with the shop's API key in the CR-HMAC-Signature header. The signature
 * check is the shared HmacRequestVerifier's: this class holds no hashing code. No response carries an error detail or
 * the module version.
 */
final class ProcessQueueEndpoint
{
    /**
     * @param string[] $apiKeys Keys of the current shop scope; the verifier drops empty and short ones
     * @param string[] $knownTenantKeys Tenant keys of the shops of this installation (empty without Multistore)
     * @param callable $drain Takes the tenant key (or null) and returns a QueueDrainResult
     *
     * @return array{0: int, 1: array<string, int>}
     */
    public static function respond(
        string $requestMethod,
        string $rawBody,
        ?string $signatureHeader,
        array $apiKeys,
        array $knownTenantKeys,
        bool $queueEnabled,
        callable $drain,
        ?ClockInterface $clock = null
    ): array {
        if ($requestMethod !== 'POST') {
            return [405, []];
        }

        try {
            $verified = (new HmacRequestVerifier($apiKeys, $clock))->verify($rawBody, $signatureHeader);
        } catch (AuthorizationError $e) {
            return [401, []];
        } catch (AccessDenied $e) {
            return [403, []];
        } catch (\Throwable $e) {
            return [403, []];
        }

        $tenantKey = $verified['tenantKey'] ?? null;

        // Attacker-supplied until checked: only a tenant key of one of this installation's shops is accepted.
        if ($tenantKey !== null && !in_array($tenantKey, $knownTenantKeys, true)) {
            return [403, []];
        }

        if (!$queueEnabled) {
            return [204, []];
        }

        try {
            $result = $drain($tenantKey);
        } catch (\Throwable $e) {
            // The caller gets a bare 500; the reason stays on the server, without the message text.
            DebugLogger::logEvent(
                '[QUEUE]',
                'Request queue drain by processqueue failed.',
                ['tenantKey' => $tenantKey, 'exception' => get_class($e), 'code' => $e->getCode()]
            );

            return [500, []];
        }

        if (!$result instanceof QueueDrainResult || $result->skipped) {
            // Inside the cooldown after a failed drain: nothing was sent.
            return [204, []];
        }

        return [
            200,
            [
                'processed' => $result->processed,
                'requeued' => $result->requeued,
                'deadLettered' => $result->deadLettered,
                'notDue' => $result->notDue,
                'pausedTenants' => count($result->pausedTenants),
                'remaining' => $result->remaining,
            ],
        ];
    }
}
