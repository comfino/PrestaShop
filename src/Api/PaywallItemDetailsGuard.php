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

use Comfino\PluginShared\CacheManager;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Cache and rate limit of the paywallitemdetails front controller. The paywall asks for the details of an offer each
 * time the shopper opens it, so the same cart and offer are answered from the cache for a few minutes, and one cart may
 * send at most MAX_REQUESTS_PER_MINUTE requests to ComfinoPay per minute.
 */
final class PaywallItemDetailsGuard
{
    public const CACHE_TTL = 300;
    public const MAX_REQUESTS_PER_MINUTE = 30;
    public const CACHE_TAG = 'paywall_item_details';

    /**
     * Cache key of one answer: the cart, its contents and value, and the offer asked for.
     *
     * @param array<string, mixed> $cartData
     */
    public static function getCacheKey(int $idCart, int $loanAmount, string $loanType, bool $withCategories, array $cartData): string
    {
        return sprintf(
            'paywall_item_details.%d.%s',
            $idCart,
            md5(json_encode([$loanAmount, $loanType, $withCategories, $cartData]))
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function getCached(string $cacheKey): ?array
    {
        try {
            $cached = CacheManager::get($cacheKey);
        } catch (\Throwable $e) {
            return null;
        }

        return is_array($cached) ? $cached : null;
    }

    /**
     * @param array<string, mixed> $details
     */
    public static function store(string $cacheKey, array $details): void
    {
        try {
            CacheManager::set($cacheKey, $details, self::CACHE_TTL, [self::CACHE_TAG]);
        } catch (\Throwable $e) {
            // An uncached answer is still an answer.
        }
    }

    /**
     * Counts one request of the cart toward the current minute and tells whether it is over the limit.
     */
    public static function isRateLimited(int $idCart, ?int $now = null): bool
    {
        $counterKey = sprintf('paywall_item_details_rate.%d.%d', $idCart, intdiv($now ?? time(), 60));

        try {
            $count = (int) CacheManager::get($counterKey, 0) + 1;

            CacheManager::set($counterKey, $count, 120, [self::CACHE_TAG]);
        } catch (\Throwable $e) {
            // Without a cache there is no counter: let the request through.
            return false;
        }

        return $count > self::MAX_REQUESTS_PER_MINUTE;
    }
}
