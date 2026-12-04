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

use Comfino\Api\ApiService;
use Comfino\Configuration\ConfigManager;
use Comfino\Queue\ProcessQueueEndpoint;
use Comfino\Queue\QueueBootstrap;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * POST comfino/processqueue: sends the queued requests that are due (order cancellations ComfinoPay could not be reached
 * for). Called by a cron job or by ComfinoPay, signed with the shop's API key. See ProcessQueueEndpoint for the request
 * format. The class name must keep this exact spelling: the module recognizes its own controllers by it.
 */
class ComfinoProcessqueueModuleFrontController extends ModuleFrontController
{
    public function postProcess(): void
    {
        parent::postProcess();

        header('Content-Type: application/json');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private', true);

        $requestMethod = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
        $signature = isset($_SERVER['HTTP_CR_HMAC_SIGNATURE']) ? (string) $_SERVER['HTTP_CR_HMAC_SIGNATURE'] : null;

        // Read at most one byte over the verifier's limit: a larger body is rejected without being read whole.
        $rawBody = $requestMethod === 'POST' ? (string) file_get_contents('php://input', false, null, 0, 4097) : '';

        [$status, $body] = ProcessQueueEndpoint::respond(
            $requestMethod,
            $rawBody,
            $signature,
            ApiService::getSignatureKeys(),
            QueueBootstrap::getKnownTenantKeys(),
            ConfigManager::isRetryQueueEnabled(),
            static function (?string $tenantKey) {
                return QueueBootstrap::drain($tenantKey);
            }
        );

        if ($status === 405) {
            header('Allow: POST');
        }

        http_response_code($status);

        exit($status === 204 ? '' : json_encode((object) $body));
    }
}
