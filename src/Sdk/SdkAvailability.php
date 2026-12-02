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

namespace Comfino\Sdk;

use Comfino\Common\Backend\Sdk\SdkAvailabilityMonitor;
use Comfino\Common\Backend\Sdk\SdkAvailabilityMonitorFactory;
use Comfino\Common\Backend\Sdk\SdkStatusRequestHandler;
use Comfino\Configuration\ConfigManager;
use Comfino\DebugLogger;
use Comfino\ErrorLogger;
use Comfino\PluginShared\CacheManager;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Whether the shoppers of this shop can load the ComfinoPay CDN, as reported by their browsers.
 *
 * The local emergency script reports a failed CDN load to the sdkstatus controller, which raises a flag in the shop's
 * cache (per shop under Multistore) and tells ComfinoPay at most once every few minutes. While the flag is up, the
 * checkout starts in emergency mode at once and later sessions send no reports. A working session takes the flag down.
 */
final class SdkAvailability
{
    /** @var SdkAvailabilityMonitor|null */
    private static $monitor;

    /**
     * Never throws: a broken cache or a missing library class reads as "available".
     */
    public static function isUnavailable(): bool
    {
        try {
            return self::getMonitor()->isUnavailable();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Handles one report of the emergency script.
     *
     * @param string[] $allowedHosts Hosts the shop is reached through
     *
     * @return int HTTP status for the response
     */
    public static function handleStatusRequest(
        string $method,
        string $body,
        ?string $origin,
        ?string $referer,
        ?string $secFetchSite,
        array $allowedHosts
    ): int {
        if (!ConfigManager::hasApiKey()) {
            // Not configured: nothing is forwarded to ComfinoPay.
            return 204;
        }

        return (new SdkStatusRequestHandler(self::getMonitor()))->handle(
            $method,
            $body,
            $origin,
            $referer,
            $secFetchSite,
            $allowedHosts
        );
    }

    /**
     * Hosts of the current shop: the configured domains and the aliases of its shop URLs.
     *
     * @return string[]
     */
    public static function getAllowedHosts(): array
    {
        $hosts = [(string) \Tools::getShopDomain(false), (string) \Tools::getShopDomainSsl(false)];

        try {
            if (class_exists('ShopUrl') && method_exists('ShopUrl', 'getShopUrls')) {
                foreach (\ShopUrl::getShopUrls((int) \Context::getContext()->shop->id) as $shopUrl) {
                    $hosts[] = (string) $shopUrl->domain;
                    $hosts[] = (string) $shopUrl->domain_ssl;
                }
            }
        } catch (\Throwable $e) {
            // The configured domains are enough.
        }

        return array_values(array_unique(array_filter($hosts, 'strlen')));
    }

    /**
     * For tests.
     */
    public static function setMonitor(?SdkAvailabilityMonitor $monitor): void
    {
        self::$monitor = $monitor;
    }

    private static function getMonitor(): SdkAvailabilityMonitor
    {
        if (self::$monitor === null) {
            self::$monitor = (new SdkAvailabilityMonitorFactory())->create(
                CacheManager::getCachePool(),
                ErrorLogger::getLoggerInstance(),
                null,
                DebugLogger::getLoggerInstance()->getLogger()
            );
        }

        return self::$monitor;
    }
}
