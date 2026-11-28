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
use Comfino\Common\Backend\Queue\TenantAwareRetryableOperationHandlerInterface;
use Comfino\Configuration\ConfigManager;
use Comfino\DebugLogger;
use Comfino\Order\ShopStatusManager;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Sends a queued order cancellation with the API key of the shop that owns the order.
 *
 * The vendored Comfino\Common\Backend\Queue\CancelOrderHandler is not used: it sends every cancellation with the one
 * client it was built with, so a drain would cancel all shops' orders with one shop's key.
 */
final class CancelOrderHandler implements TenantAwareRetryableOperationHandlerInterface
{
    public const OPERATION_TYPE = 'cancel_order';

    /** @var callable (?bool $sandboxMode, ?string $apiKey) => object with cancelOrder(string $orderId) */
    private $clientProvider;

    public function __construct(?callable $clientProvider = null)
    {
        $this->clientProvider = $clientProvider ?? [ApiClient::class, 'getMinimalTimeoutInstance'];
    }

    public function execute($payload): void
    {
        // A row without a shop: single-shop install, so the current configuration is the right one.
        $this->executeForTenant($payload, null);
    }

    public function executeForTenant($payload, $tenantKey): void
    {
        $orderId = isset($payload['orderId']) ? (string) $payload['orderId'] : '';

        if ($orderId === '') {
            // Never succeeds on a retry: the classifier drops it and the dead-letter reporter records it.
            throw new \InvalidArgumentException('The cancel_order payload requires a non-empty "orderId".');
        }

        /* The order may have reached a terminal ComfinoPay status since the cancellation was queued (ComfinoPay rejected
           the application meanwhile). ComfinoPay already treats it as closed, so returning completes the item as a
           no-op: nothing is sent and nothing is retried. */
        $idOrder = isset($payload['idOrder']) ? (int) $payload['idOrder'] : 0;

        if ($idOrder > 0 && ($reason = ShopStatusManager::getCancelSuppressionReason($idOrder)) !== null) {
            DebugLogger::logEvent(
                '[QUEUE]',
                'Order cancellation not sent: the order is already closed at ComfinoPay.',
                ['idOrder' => $idOrder, 'guard' => $reason]
            );

            return;
        }

        if ($tenantKey === null || $tenantKey === '') {
            ($this->clientProvider)(null, null)->cancelOrder($orderId);

            return;
        }

        /* Explicit reads from the shop's configuration rows, no Shop::setContext(): a drain sends items of several
           shops in one request and must not leave the request in another shop's context. */
        [$idShopGroup, $idShop] = ConfigManager::resolveScope($tenantKey);

        $sandboxMode = (bool) \Configuration::get('COMFINO_IS_SANDBOX', null, $idShopGroup, $idShop);
        $apiKey = (string) \Configuration::get(
            $sandboxMode ? 'COMFINO_SANDBOX_API_KEY' : 'COMFINO_API_KEY',
            null,
            $idShopGroup,
            $idShop
        );

        if ($apiKey === '') {
            /* Retried, not dropped: the key may be in the middle of a configuration change. After the last attempt the
               dead-letter reporter records the item. */
            throw new \RuntimeException(sprintf('No ComfinoPay API key configured for scope "%s".', $tenantKey));
        }

        ($this->clientProvider)($sandboxMode, $apiKey)->cancelOrder($orderId);
    }
}
