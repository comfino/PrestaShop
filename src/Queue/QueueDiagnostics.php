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

use Comfino\Api\ApiHealth;
use Comfino\Api\ClockOffset;
use Comfino\Common\Backend\Queue\ReportErrorHandler;
use Comfino\Common\Backend\Queue\TenantPauseReporterInterface;
use Comfino\Configuration\ConfigManager;
use Comfino\Main;
use Comfino\Update\InstallManifest;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Data of the request queue and API health section of the Plugin Diagnostics tab, and of the back office notice about
 * paused shops. Only counts, dates, shop names and fixed reason codes: no request content.
 */
final class QueueDiagnostics
{
    /**
     * @return array<string, mixed>
     */
    public static function collect(): array
    {
        $health = ApiHealth::getHealth();
        $lastDrain = ApiHealth::getLastDrain();
        $manifest = InstallManifest::check(Main::getModuleDir(), COMFINO_VERSION);

        return [
            'queue_enabled' => ConfigManager::isRetryQueueEnabled(),
            'pending_total' => QueueBootstrap::getPendingCount(null, CancelOrderHandler::OPERATION_TYPE),
            'pending_reports' => QueueBootstrap::getPendingCount(null, ReportErrorHandler::OPERATION_TYPE),
            'pending_by_shop' => self::getPendingByShop(),
            'last_success' => self::formatTime($health['last_success']),
            'last_failure' => self::formatTime($health['last_failure']),
            'consecutive_failures' => $health['consecutive_failures'],
            'circuit_open' => ApiHealth::isCircuitOpen(),
            'last_drain' => $lastDrain !== null ? [
                'at' => self::formatTime((int) ($lastDrain['at'] ?? 0)),
                'processed' => (int) ($lastDrain['processed'] ?? 0),
                'requeued' => (int) ($lastDrain['requeued'] ?? 0),
                'dead_lettered' => (int) ($lastDrain['dead_lettered'] ?? 0),
                'not_due' => (int) ($lastDrain['not_due'] ?? 0),
                'remaining' => (int) ($lastDrain['remaining'] ?? 0),
            ] : null,
            'paused_shops' => self::getPausedShops(),
            'files_manifest_available' => $manifest['available'],
            'files_manifest_stale' => $manifest['stale'],
            'files_consistent' => $manifest['consistent'],
            'files_manifest_version' => $manifest['version'],
            'files_mismatched' => array_merge($manifest['mismatched'], $manifest['missing']),
            'clock_offset' => self::getClockOffset(),
        ];
    }

    /**
     * Shops whose queued requests the last drain paused and that still have queued requests.
     *
     * @return array<int, array{shop: string, reason: string}> Reason: "credentials" or "failures"
     */
    public static function getPausedShops(): array
    {
        $lastDrain = ApiHealth::getLastDrain();

        if ($lastDrain === null || empty($lastDrain['paused_tenants']) || !is_array($lastDrain['paused_tenants'])) {
            return [];
        }

        $pausedShops = [];

        foreach ($lastDrain['paused_tenants'] as $pausedTenant) {
            $tenantKey = is_array($pausedTenant) ? (string) ($pausedTenant['tenant'] ?? '') : '';

            /* '' is the unscoped partition (RetryQueueStorageInterface::UNSCOPED_TENANT): only the rows stored without a
               shop, not every shop's rows. */
            if (QueueBootstrap::getPendingCount($tenantKey, CancelOrderHandler::OPERATION_TYPE) === 0) {
                continue;
            }

            $pausedShops[] = [
                'shop' => self::getShopName($tenantKey),
                'reason' => ($pausedTenant['reason'] ?? '') === TenantPauseReporterInterface::REASON_CREDENTIALS_REJECTED
                    ? 'credentials'
                    : 'failures',
            ];
        }

        return $pausedShops;
    }

    /**
     * Offset of the shop clock against ComfinoPay's, measured at most once per hour.
     *
     * @return array{offset: int, within_tolerance: bool, measured_at: string}|null
     */
    private static function getClockOffset(): ?array
    {
        try {
            $measurement = ClockOffset::get(true);
        } catch (\Throwable $e) {
            return null;
        }

        if ($measurement === null) {
            return null;
        }

        return [
            'offset' => $measurement['offset'],
            'within_tolerance' => ClockOffset::isWithinTolerance($measurement['offset']),
            'measured_at' => self::formatTime($measurement['at']),
        ];
    }

    /**
     * @return array<int, array{shop: string, pending: int|null}> Empty without Multistore
     */
    private static function getPendingByShop(): array
    {
        if (!\Shop::isFeatureActive()) {
            return [];
        }

        $pendingByShop = [];

        foreach (\Shop::getShops(false) as $shop) {
            $pendingByShop[] = [
                'shop' => (string) $shop['name'],
                'pending' => QueueBootstrap::getPendingCount(
                    ConfigManager::getShopScope((int) $shop['id_shop']),
                    CancelOrderHandler::OPERATION_TYPE
                ),
            ];
        }

        return $pendingByShop;
    }

    private static function getShopName(string $tenantKey): string
    {
        if ($tenantKey === '') {
            return (string) \Configuration::get('PS_SHOP_NAME');
        }

        try {
            [, $idShop] = ConfigManager::resolveScope($tenantKey);
        } catch (\InvalidArgumentException $e) {
            return $tenantKey;
        }

        $shop = $idShop !== null ? \Shop::getShop($idShop) : false;

        return is_array($shop) && isset($shop['name']) ? (string) $shop['name'] : $tenantKey;
    }

    private static function formatTime(int $timestamp): string
    {
        return $timestamp > 0 ? date('Y-m-d H:i:s', $timestamp) : '';
    }
}
