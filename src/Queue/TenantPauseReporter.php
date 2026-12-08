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

use Comfino\Common\Backend\Queue\TenantPauseReporterInterface;
use Comfino\DebugLogger;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Records that the queue paused a shop's requests, because the API rejected the shop's credentials (401/403) or the shop
 * kept failing. The paused requests stay queued and are retried when the pause ends.
 */
final class TenantPauseReporter implements TenantPauseReporterInterface
{
    public function reportPaused($tenantKey, $request, $error, $reason): void
    {
        // Called while the queue holds a batch.
        try {
            DebugLogger::logEvent(
                '[QUEUE_TENANT_PAUSED]',
                'Queued requests of a shop paused.',
                [
                    'tenantKey' => $tenantKey,
                    'reason' => $reason,
                    'operationType' => $request->operationType,
                    'idOrder' => $request->payload['idOrder'] ?? null,
                    'exception' => get_class($error),
                ]
            );
        } catch (\Throwable $e) {
            // Reporting is best effort.
        }
    }
}
