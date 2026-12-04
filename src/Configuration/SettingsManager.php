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

namespace Comfino\Configuration;

use Comfino\Api\ApiClient;
use Comfino\Api\ApiHealth;
use Comfino\Api\Dto\Payment\LoanTypeEnum;
use Comfino\Common\Backend\Payment\ProductTypeFilter\FilterByCartValueLowerLimit;
use Comfino\Common\Backend\Payment\ProductTypeFilter\FilterByExcludedCategory;
use Comfino\Common\Backend\Payment\ProductTypeFilter\FilterByExcludedProductId;
use Comfino\Common\Backend\Payment\ProductTypeFilter\FilterByProductType;
use Comfino\Common\Backend\Payment\ProductTypeFilterInterface;
use Comfino\Common\Backend\Payment\ProductTypeFilterManager;
use Comfino\Common\Shop\Cart;
use Comfino\Common\Shop\Product\CategoryFilter;
use Comfino\DebugLogger;
use Comfino\ErrorLogger;
use Comfino\Extended\Api\Dto\Plugin\OperationContext;
use Comfino\FinancialProduct\ProductTypesListTypeEnum;
use Comfino\Main;
use Comfino\PluginShared\CacheManager;
use ComfinoExternal\League\Flysystem\FilesystemException;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class SettingsManager
{
    /**
     * Lifetime, in seconds, of the product types, widget types and creditors when the API names none (a missing, zero or
     * negative cache lifetime). `CacheManager::set()` treats 0 as "never expires", which would keep these lists until
     * the next cache invalidation webhook.
     */
    private const FALLBACK_CACHE_TTL = 3600;

    /**
     * Upper bound, in seconds, of the random extra lifetime added to FALLBACK_CACHE_TTL. Shops upgraded or cleared
     * together (cache invalidation webhook, plugin release) would otherwise refetch all lists in the same minute.
     */
    private const FALLBACK_CACHE_TTL_JITTER = 900;

    /** How long, in seconds, a failed API call is remembered so that the next requests do not repeat it. */
    private const NEGATIVE_CACHE_TTL = 300;

    /** @var ProductTypeFilterManager */
    private static $filterManager;

    /**
     * Public (shopper-facing, localized) names of the financial product types by code, read with the same API call
     * and cache as getProductTypes().
     *
     * @return array<string, string>
     */
    public static function getProductTypePublicNames(string $listType): array
    {
        $cacheKey = "product_types_public.$listType." . \Context::getContext()->language->iso_code;

        try {
            if (($publicNames = CacheManager::get($cacheKey)) === null) {
                // Fills both caches.
                self::getProductTypes($listType);

                $publicNames = CacheManager::get($cacheKey);
            }
        } catch (\Throwable $e) {
            return [];
        }

        return is_array($publicNames) ? $publicNames : [];
    }

    public static function getProductTypesSelectList(string $listType): array
    {
        $productTypes = self::getProductTypes($listType, true);

        if (isset($productTypes['error'])) {
            $productTypesList = [['key' => 'error', 'name' => $productTypes['error']]];
        } else {
            $productTypesList = [];

            foreach ($productTypes as $productTypeCode => $productTypeName) {
                $productTypesList[] = ['key' => $productTypeCode, 'name' => $productTypeName];
            }
        }

        return $productTypesList;
    }

    public static function getWidgetTypesSelectList(): array
    {
        $widgetTypes = self::getWidgetTypes(true);

        if (isset($widgetTypes['error'])) {
            $widgetTypesList = [['key' => 'error', 'name' => $widgetTypes['error']]];
        } else {
            $widgetTypesList = [];

            foreach ($widgetTypes as $widgetTypeCode => $widgetTypeName) {
                $widgetTypesList[] = ['key' => $widgetTypeCode, 'name' => $widgetTypeName];
            }
        }

        return $widgetTypesList;
    }

    /**
     * @return string[]
     */
    public static function getProductTypes(string $listType, bool $returnErrors = false): array
    {
        $language = \Context::getContext()->language->iso_code;
        $listTypeEnum = new ProductTypesListTypeEnum($listType);

        return self::getCachedApiList(
            "product_types.$listType.$language",
            'admin_product_types',
            static function () use ($listTypeEnum, $listType, $language): array {
                $productTypes = ApiClient::getInstance()->getProductTypes($listTypeEnum);

                ApiHealth::recordSuccess();

                $cacheTtl = self::resolveCacheTtl((int) $productTypes->getHeader('Comfino-Cache-TTL', '0'));

                // Public names share the lifetime and tag of the main list; they are read by getProductTypePublicNames().
                CacheManager::set(
                    "product_types_public.$listType.$language",
                    is_array($productTypes->productTypesWithPublicNames) ? $productTypes->productTypesWithPublicNames : [],
                    $cacheTtl,
                    ['admin_product_types']
                );

                return [$productTypes->productTypesWithNames, $cacheTtl];
            },
            $returnErrors,
            'Product types cache error'
        );
    }

    /**
     * Returns the creditors map (financial product type code => array of creditor codes) used by the SDK
     * payment-method-item logo renderer. Cached with the same TTL/tag as the admin product-types list.
     *
     * @return array<string, string[]>
     */
    public static function getCreditors(): array
    {
        return self::getCachedApiList(
            'creditors',
            'admin_product_types',
            static function (): array {
                $response = ApiClient::getInstance()->getCreditors();

                return [
                    $response->creditors,
                    self::resolveCacheTtl((int) $response->getHeader('Comfino-Cache-TTL', '0')),
                ];
            },
            false,
            'Creditors cache error'
        );
    }

    /**
     * @return string[]
     */
    public static function getProductTypesStrings(string $listType): array
    {
        $productTypes = self::getProductTypes($listType);

        if (isset($productTypes['error'])) {
            return [];
        }

        return array_keys($productTypes);
    }

    /**
     * @return LoanTypeEnum[]
     */
    public static function getProductTypesEnums(string $listType): array
    {
        $productTypes = self::getProductTypes($listType);

        if (isset($productTypes['error'])) {
            return [];
        }

        return array_map(
            static function (string $productType): LoanTypeEnum { return new LoanTypeEnum($productType, false); },
            array_keys($productTypes)
        );
    }

    /**
     * @return string[]
     */
    public static function getWidgetTypes(bool $returnErrors = false): array
    {
        return self::getCachedApiList(
            'widget_types.' . \Context::getContext()->language->iso_code,
            'admin_widget_types',
            static function (): array {
                $widgetTypes = ApiClient::getInstance()->getWidgetTypes();

                return [
                    $widgetTypes->widgetTypesWithNames,
                    self::resolveCacheTtl((int) $widgetTypes->getHeader('Comfino-Cache-TTL', '0')),
                ];
            },
            $returnErrors,
            'Widget types cache error'
        );
    }

    public static function isProductTypeAllowed(string $listType, LoanTypeEnum $productType, Cart $cart): bool
    {
        if (($allowedProductTypes = self::getAllowedProductTypes($listType, $cart)) === null) {
            return true;
        }

        return in_array($productType, $allowedProductTypes, true);
    }

    /**
     * @return LoanTypeEnum[]|null
     */
    public static function getAllowedProductTypes(string $listType, Cart $cart, bool $returnOnlyArray = false): ?array
    {
        $filterManager = self::getFilterManager($listType);

        if (!$filterManager->filtersActive()) {
            return null;
        }

        $availableProductTypes = self::getProductTypesEnums($listType);
        $allowedProductTypes = $filterManager->getAllowedProductTypes($availableProductTypes, $cart);

        if (ConfigManager::isDebugMode()) {
            $activeFilters = array_map(
                static function (ProductTypeFilterInterface $filter): string {
                    return get_class($filter) . ': ' . json_encode($filter->getAsArray());
                },
                $filterManager->getFilters()
            );

            DebugLogger::logEvent(
                '[PAYWALL]',
                'getAllowedProductTypes',
                [
                    '$activeFilters' => $activeFilters,
                    '$availableProductTypes' => $availableProductTypes,
                    '$allowedProductTypes' => $allowedProductTypes,
                ]
            );
        }

        if ($returnOnlyArray) {
            return $allowedProductTypes;
        }

        return count($availableProductTypes) !== count($allowedProductTypes) ? $allowedProductTypes : null;
    }

    public static function getProductCategoryFilters(): array
    {
        $catFilters = ConfigManager::getConfigurationValue('COMFINO_PRODUCT_CATEGORY_FILTERS', []);

        if (is_array($catFilters)) {
            return $catFilters;
        }

        // Malformed persisted value (not decodable to an array): accept a comma-separated string, otherwise no filters.
        if (!is_string($catFilters) || trim($catFilters) === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $catFilters)), 'strlen'));
    }

    /**
     * @return int[]
     */
    public static function getProductIdFilter(): array
    {
        $productIdFilter = ConfigManager::getConfigurationValue('COMFINO_PRODUCT_ID_FILTER', []);

        if (!is_array($productIdFilter)) {
            $productIdFilter = explode(',', (string) $productIdFilter);
        }

        return array_values(array_unique(array_filter(
            array_map('intval', $productIdFilter),
            static function (int $id): bool { return $id > 0; }
        )));
    }

    public static function getProductCategoryFiltersAvailProductTypes(): array
    {
        if (!is_array($availProds = ConfigManager::getConfigurationValue('COMFINO_CAT_FILTER_AVAIL_PROD_TYPES', []))) {
            $availProds = array_map('trim', explode(',', $availProds));
        }

        return $availProds;
    }

    public static function productCategoryFiltersActive(array $productCategoryFilters): bool
    {
        if (empty($productCategoryFilters)) {
            return false;
        }

        foreach ($productCategoryFilters as $excludedCategoryIds) {
            if (!empty($excludedCategoryIds)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string[] [['prodTypeCode' => 'prodTypeName'], ...]
     */
    public static function getCatFilterAvailProdTypes(): array
    {
        $productTypes = self::getProductTypes(ProductTypesListTypeEnum::LIST_TYPE_PAYWALL);

        if (isset($productTypes['error'])) {
            return [];
        }

        $categoryFilterAvailProductTypes = [];

        foreach (self::getProductCategoryFiltersAvailProductTypes() as $productType) {
            $categoryFilterAvailProductTypes[$productType] = null;
        }

        if (empty($availProductTypes = array_intersect_key($productTypes, $categoryFilterAvailProductTypes))) {
            $availProductTypes = $productTypes;
        }

        return $availProductTypes;
    }

    public static function getAllowedProductsConfigForbiddenProductTypes(): array
    {
        if (!is_array($forbiddenProds = ConfigManager::getConfigurationValue('COMFINO_ALLOWED_PRODUCTS_CONFIG_FORBIDDEN_PROD_TYPES', []))) {
            $forbiddenProds = array_map('trim', explode(',', $forbiddenProds));
        }

        return $forbiddenProds;
    }

    public static function getAllowedProductsConfigAvailProdTypes(): array
    {
        $productTypes = self::getProductTypes(ProductTypesListTypeEnum::LIST_TYPE_PAYWALL);

        if (isset($productTypes['error'])) {
            return [];
        }

        $allowedProductConfigForbiddenProductTypes = [];

        foreach (self::getAllowedProductsConfigForbiddenProductTypes() as $productType) {
            $allowedProductConfigForbiddenProductTypes[$productType] = null;
        }

        if (empty($availProductTypes = array_diff_key($productTypes, $allowedProductConfigForbiddenProductTypes))) {
            $availProductTypes = $productTypes;
        }

        return $availProductTypes;
    }

    /**
     * Returns the normalized `COMFINO_ALLOWED_PRODUCTS_CONFIG` payload ready for both the paywall iframe bootstrap
     * (frontend) and for API requests. Drops entries whose `type` is missing or not a known loan type, ensures `terms`
     * are positive ints, returns `null` when the result is empty, so the SDK's `?.length` short-circuit matches the
     * "no restrictions" semantics.
     *
     * @return array[]|null
     */
    public static function getAllowedProductsConfigForFrontend(): ?array
    {
        $raw = ConfigManager::getConfigurationValue('COMFINO_ALLOWED_PRODUCTS_CONFIG');

        if (!is_array($raw) || empty($raw)) {
            return null;
        }

        $validTypes = LoanTypeEnum::values();
        $result = [];

        foreach ($raw as $entry) {
            if (!is_array($entry) || empty($entry['type']) || !in_array($entry['type'], $validTypes, true)) {
                continue;
            }

            $normalized = ['type' => (string) $entry['type']];

            if (isset($entry['minTerm']) && is_numeric($entry['minTerm'])) {
                $normalized['minTerm'] = (int) $entry['minTerm'];
            }

            if (isset($entry['maxTerm']) && is_numeric($entry['maxTerm'])) {
                $normalized['maxTerm'] = (int) $entry['maxTerm'];
            }

            if (isset($entry['terms']) && is_array($entry['terms'])) {
                $terms = array_values(array_filter(
                    array_map('intval', $entry['terms']),
                    static function ($term) { return $term > 0; }
                ));

                if (!empty($terms)) {
                    $normalized['terms'] = $terms;
                }
            }

            $result[] = $normalized;
        }

        return !empty($result) ? $result : null;
    }

    private static function getFilterManager(string $listType): ProductTypeFilterManager
    {
        if (self::$filterManager === null) {
            self::$filterManager = ProductTypeFilterManager::getInstance();

            foreach (self::buildFiltersList($listType) as $filter) {
                self::$filterManager->addFilter($filter);
            }
        }

        return self::$filterManager;
    }

    /**
     * @return ProductTypeFilterInterface[]
     */
    private static function buildFiltersList(string $listType): array
    {
        $filters = [];
        $minAmount = (int) (round(ConfigManager::getConfigurationValue('COMFINO_MINIMAL_CART_AMOUNT', 0), 2) * 100);

        if ($minAmount > 0) {
            $availableProductTypes = self::getProductTypesStrings($listType);
            $filters[] = new FilterByCartValueLowerLimit(
                array_combine($availableProductTypes, array_fill(0, count($availableProductTypes), $minAmount))
            );
        }

        if ($listType === ProductTypesListTypeEnum::LIST_TYPE_WIDGET
            && ConfigManager::getConfigurationValue('COMFINO_WIDGET_TYPE') === 'with-modal'
            && !empty($widgetProductType = ConfigManager::getConfigurationValue('COMFINO_WIDGET_OFFER_TYPE'))
        ) {
            $filters[] = new FilterByProductType([new LoanTypeEnum($widgetProductType, false)]);
        }

        if (self::productCategoryFiltersActive($productCategoryFilters = self::getProductCategoryFilters())) {
            $filters[] = new FilterByExcludedCategory(
                new CategoryFilter(ConfigManager::getCategoriesTree()),
                $productCategoryFilters
            );
        }

        if (!empty($excludedProductIds = self::getProductIdFilter())) {
            $filters[] = new FilterByExcludedProductId($excludedProductIds);
        }

        return $filters;
    }

    /**
     * The cache lifetime to use: the cache lifetime sent by the API when positive, else {@see self::FALLBACK_CACHE_TTL}
     * plus a random jitter of up to {@see self::FALLBACK_CACHE_TTL_JITTER} seconds.
     */
    private static function resolveCacheTtl(int $headerTtl): int
    {
        if ($headerTtl > 0) {
            return $headerTtl;
        }

        try {
            return self::FALLBACK_CACHE_TTL + random_int(0, self::FALLBACK_CACHE_TTL_JITTER);
        } catch (\Throwable $e) {
            return self::FALLBACK_CACHE_TTL;
        }
    }

    /**
     * Reads an API-backed list through the cache. A failed API call is not repeated for NEGATIVE_CACHE_TTL seconds, and
     * the last good list (kept without expiry under "<key>.stale", untagged so that cache invalidation does not remove
     * it) is returned while the API fails, so an API outage does not empty the checkout or the widget.
     *
     * @param callable $fetchList Returns [list, cache TTL in seconds]
     */
    private static function getCachedApiList(
        string $cacheKey,
        string $cacheTag,
        callable $fetchList,
        bool $returnErrors,
        string $cacheErrorPrefix
    ): array {
        if (($list = CacheManager::get($cacheKey)) !== null) {
            return is_array($list) ? $list : [];
        }

        if (empty(ApiClient::getInstance()->getApiKey())) {
            return $returnErrors ? ['error' => 'API key is required.'] : [];
        }

        $staleList = CacheManager::get("$cacheKey.stale");

        if (($failureMessage = CacheManager::get("$cacheKey.failed")) !== null) {
            if (is_array($staleList)) {
                return $staleList;
            }

            return $returnErrors ? ['error' => (string) $failureMessage] : [];
        }

        try {
            [$list, $cacheTtl] = $fetchList();

            CacheManager::set($cacheKey, $list, $cacheTtl, [$cacheTag]);
            CacheManager::set("$cacheKey.stale", $list);

            return $list;
        } catch (FilesystemException $e) {
            ErrorLogger::getLoggerInstance()->logError($cacheErrorPrefix, $e->getMessage());

            return $list ?? [];
        } catch (\Throwable $e) {
            CacheManager::set("$cacheKey.failed", $e->getMessage(), self::NEGATIVE_CACHE_TTL);

            ApiClient::processApiError('Settings error on page "' . Main::getRequestUri() . '" (ComfinoPay API)', $e, OperationContext::Configuration);

            if (is_array($staleList)) {
                return $staleList;
            }

            if ($returnErrors) {
                return ['error' => $e->getMessage()];
            }
        }

        return [];
    }
}
