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
use Comfino\CategoryTree\BuildStrategy;
use Comfino\Common\Backend\Cache\ItemTypeEnum;
use Comfino\Common\Backend\ConfigurationManager;
use Comfino\Common\Frontend\FrontendHelper;
use Comfino\Common\Shop\Order\StatusManager;
use Comfino\Common\Shop\Product\CategoryTree;
use Comfino\DebugLogger;
use Comfino\Extended\Api\Serializer\Json as JsonSerializer;
use Comfino\FinancialProduct\ProductTypesListTypeEnum;
use Comfino\Order\LoanSelection;
use Comfino\Order\OrderManager;
use Comfino\Order\ShopStatusManager;
use Comfino\Extended\Auth\PaywallAuthTokenGenerator;
use Comfino\PluginShared\CacheManager;
use Comfino\Telemetry\ShopEnvironmentReporter;
use Comfino\Tools;
use Comfino\View\FrontendManager;

if (!defined('_PS_VERSION_')) {
    exit;
}

final class ConfigManager
{
    public const CONFIG_OPTIONS = [
        'payment_settings' => [
            'COMFINO_API_KEY' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_PAYMENT_TEXT_ENABLED' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_PAYMENT_TEXT' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_CHECKOUT_PRODUCT_TYPES' => ConfigurationManager::OPT_VALUE_TYPE_STRING_ARRAY,
            'COMFINO_MINIMAL_CART_AMOUNT' => ConfigurationManager::OPT_VALUE_TYPE_FLOAT,
            'COMFINO_USE_ORDER_REFERENCE' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_PAYWALL_DIRECT_REDIRECT' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_PAYWALL_TRACKING_CONSENT' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_TRACKING_CONSENT_CONTROL' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_PAYWALL_CUSTOM_CSS_URL' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
        ],
        'sale_settings' => [
            'COMFINO_PRODUCT_CATEGORY_FILTERS' => ConfigurationManager::OPT_VALUE_TYPE_JSON,
            'COMFINO_PRODUCT_ID_FILTER' => ConfigurationManager::OPT_VALUE_TYPE_STRING_ARRAY,
            'COMFINO_ALLOWED_PRODUCTS_CONFIG' => ConfigurationManager::OPT_VALUE_TYPE_JSON,
        ],
        'widget_settings' => [
            'COMFINO_WIDGET_ENABLED' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_WIDGET_KEY' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_WIDGET_PRICE_SELECTOR' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_WIDGET_PRICE_ATTRIBUTE' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_WIDGET_TARGET_SELECTOR' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_WIDGET_PRICE_OBSERVER_SELECTOR' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_WIDGET_PRICE_OBSERVER_LEVEL' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_WIDGET_TYPE' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_WIDGET_OFFER_TYPES' => ConfigurationManager::OPT_VALUE_TYPE_STRING_ARRAY,
            'COMFINO_WIDGET_EMBED_METHOD' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_WIDGET_SHOW_PROVIDER_LOGOS' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_WIDGET_DISABLE_BANNER' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_WIDGET_CALCULATOR_TRIGGER_SELECTOR' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
        ],
        'developer_settings' => [
            'COMFINO_IS_SANDBOX' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_SANDBOX_API_KEY' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_DEBUG' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_SERVICE_MODE' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_DEV_ENV_VARS' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
        ],
        'hidden_settings' => [
            'COMFINO_CSP_ENABLED' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_CSP_REPORT_ONLY' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_CAT_FILTER_AVAIL_PROD_TYPES' => ConfigurationManager::OPT_VALUE_TYPE_STRING_ARRAY,
            'COMFINO_ALLOWED_PRODUCTS_CONFIG_FORBIDDEN_PROD_TYPES' => ConfigurationManager::OPT_VALUE_TYPE_STRING_ARRAY,
            'COMFINO_ALLOWED_PRODUCTS_CONFIG_ENABLED' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_IGNORED_STATUSES' => ConfigurationManager::OPT_VALUE_TYPE_STRING_ARRAY,
            'COMFINO_FORBIDDEN_STATUSES' => ConfigurationManager::OPT_VALUE_TYPE_STRING_ARRAY,
            'COMFINO_STATUS_MAP' => ConfigurationManager::OPT_VALUE_TYPE_JSON,
            'COMFINO_API_CONNECT_TIMEOUT' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_API_TIMEOUT' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_API_CONNECT_NUM_ATTEMPTS' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_PROD_CAT_CACHE_TTL' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_ERROR_LOGGING_ACCESS_TOKEN' => ConfigurationManager::OPT_VALUE_TYPE_STRING,
            'COMFINO_ERROR_LOGGING_ACCESS_TOKEN_EXPIRES_AT' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_REMOTE_FLAGS' => ConfigurationManager::OPT_VALUE_TYPE_STRING_ARRAY,
            'COMFINO_CHECKOUT_PRODUCT_TYPES_ORDER' => ConfigurationManager::OPT_VALUE_TYPE_STRING_ARRAY,
            'COMFINO_RETRY_QUEUE_ENABLED' => ConfigurationManager::OPT_VALUE_TYPE_BOOL,
            'COMFINO_RETRY_QUEUE_MAX_ATTEMPTS' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_RETRY_QUEUE_BATCH_SIZE' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_RETRY_QUEUE_COOLDOWN' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_RETRY_QUEUE_BASE_DELAY' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_RETRY_QUEUE_MAX_DELAY' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_API_QUEUE_CONNECT_TIMEOUT' => ConfigurationManager::OPT_VALUE_TYPE_INT,
            'COMFINO_API_QUEUE_TIMEOUT' => ConfigurationManager::OPT_VALUE_TYPE_INT,
        ],
    ];

    public const ACCESSIBLE_CONFIG_OPTIONS = [
        // Payment settings
        'COMFINO_PAYMENT_TEXT',
        'COMFINO_PAYMENT_TEXT_ENABLED',
        'COMFINO_CHECKOUT_PRODUCT_TYPES',
        'COMFINO_CHECKOUT_PRODUCT_TYPES_ORDER',
        'COMFINO_MINIMAL_CART_AMOUNT',
        'COMFINO_USE_ORDER_REFERENCE',
        'COMFINO_PAYWALL_DIRECT_REDIRECT',
        'COMFINO_PAYWALL_CUSTOM_CSS_URL',
        // Sale settings
        'COMFINO_PRODUCT_CATEGORY_FILTERS',
        'COMFINO_PRODUCT_ID_FILTER',
        'COMFINO_ALLOWED_PRODUCTS_CONFIG',
        'COMFINO_ALLOWED_PRODUCTS_CONFIG_ENABLED',
        // Widget settings
        'COMFINO_WIDGET_ENABLED',
        'COMFINO_WIDGET_KEY',
        'COMFINO_WIDGET_PRICE_SELECTOR',
        'COMFINO_WIDGET_PRICE_ATTRIBUTE',
        'COMFINO_WIDGET_TARGET_SELECTOR',
        'COMFINO_WIDGET_PRICE_OBSERVER_SELECTOR',
        'COMFINO_WIDGET_PRICE_OBSERVER_LEVEL',
        'COMFINO_WIDGET_TYPE',
        'COMFINO_WIDGET_OFFER_TYPES',
        'COMFINO_WIDGET_EMBED_METHOD',
        'COMFINO_WIDGET_SHOW_PROVIDER_LOGOS',
        'COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL',
        'COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL',
        'COMFINO_WIDGET_DISABLE_BANNER',
        'COMFINO_WIDGET_CALCULATOR_TRIGGER_SELECTOR',
        // Developer settings
        'COMFINO_IS_SANDBOX',
        'COMFINO_DEBUG',
        'COMFINO_SERVICE_MODE',
        'COMFINO_DEV_ENV_VARS',
        // Hidden settings
        'COMFINO_CSP_ENABLED',
        'COMFINO_CSP_REPORT_ONLY',
        'COMFINO_CAT_FILTER_AVAIL_PROD_TYPES',
        'COMFINO_ALLOWED_PRODUCTS_CONFIG_FORBIDDEN_PROD_TYPES',
        'COMFINO_IGNORED_STATUSES',
        'COMFINO_FORBIDDEN_STATUSES',
        'COMFINO_STATUS_MAP',
        'COMFINO_API_CONNECT_TIMEOUT',
        'COMFINO_API_TIMEOUT',
        'COMFINO_API_CONNECT_NUM_ATTEMPTS',
        'COMFINO_PROD_CAT_CACHE_TTL',
        'COMFINO_REMOTE_FLAGS',
    ];

    /**
     * Configuration options that stay installation-wide even under PrestaShop Multistore. These are never written to a
     * single shop's scope: diagnostic/developer toggles, API transport tuning, caching/feature/CSP flags, and order-status
     * mappings (PrestaShop order statuses are global entities). Everything else is shop-scoped and relies on PrestaShop's
     * native shop -> group -> global fallback, so untouched shops keep inheriting the global value.
     */
    public const GLOBAL_CONFIG_OPTIONS = [
        'COMFINO_DEBUG',
        'COMFINO_SERVICE_MODE',
        'COMFINO_DEV_ENV_VARS',
        'COMFINO_API_CONNECT_TIMEOUT',
        'COMFINO_API_TIMEOUT',
        'COMFINO_API_CONNECT_NUM_ATTEMPTS',
        'COMFINO_PROD_CAT_CACHE_TTL',
        'COMFINO_CSP_ENABLED',
        'COMFINO_CSP_REPORT_ONLY',
        'COMFINO_IGNORED_STATUSES',
        'COMFINO_FORBIDDEN_STATUSES',
        'COMFINO_STATUS_MAP',
        // Outbound request queue: one queue table serves every shop. Never remotely writable.
        'COMFINO_RETRY_QUEUE_ENABLED',
        'COMFINO_RETRY_QUEUE_MAX_ATTEMPTS',
        'COMFINO_RETRY_QUEUE_BATCH_SIZE',
        'COMFINO_RETRY_QUEUE_COOLDOWN',
        'COMFINO_RETRY_QUEUE_BASE_DELAY',
        'COMFINO_RETRY_QUEUE_MAX_DELAY',
        'COMFINO_API_QUEUE_CONNECT_TIMEOUT',
        'COMFINO_API_QUEUE_TIMEOUT',
    ];

    /** Settings of the outbound request queue, all in GLOBAL_CONFIG_OPTIONS and none in ACCESSIBLE_CONFIG_OPTIONS. */
    public const RETRY_QUEUE_CONFIG_OPTIONS = [
        'COMFINO_RETRY_QUEUE_ENABLED',
        'COMFINO_RETRY_QUEUE_MAX_ATTEMPTS',
        'COMFINO_RETRY_QUEUE_BATCH_SIZE',
        'COMFINO_RETRY_QUEUE_COOLDOWN',
        'COMFINO_RETRY_QUEUE_BASE_DELAY',
        'COMFINO_RETRY_QUEUE_MAX_DELAY',
        'COMFINO_API_QUEUE_CONNECT_TIMEOUT',
        'COMFINO_API_QUEUE_TIMEOUT',
    ];

    /** Priority of financial product types in the checkout payment label (remotely writable). */
    private const DEFAULT_CHECKOUT_PRODUCT_TYPES_ORDER = [
        'INSTALLMENTS_ZERO_PERCENT',
        'PAY_LATER',
        'CONVENIENT_INSTALLMENTS',
        'COMPANY_INSTALLMENTS',
        'COMPANY_BNPL',
        'PAY_IN_PARTS',
        'INSTANT_PAYMENTS',
        'LEASING',
        'BLIK',
    ];

    /** Scope string prefixes, shared by the configuration instances and the queue's tenant keys. */
    private const SCOPE_SHOP_PREFIX = 's';
    private const SCOPE_GROUP_PREFIX = 'g';

    private const CONFIG_MANAGER_OPTIONS = ConfigurationManager::OPT_SERIALIZE_ARRAYS;

    private const REMOTE_FLAGS_CACHE_KEY = 'remote_flag_attributes';
    // Daily refresh as a fallback when cache invalidation does not reach the shop.
    private const REMOTE_FLAGS_MAX_TTL = 86400;

    /* Cart lines sent to the product page widget; a larger cart only needs its total for the threshold. */
    private const WIDGET_CART_ITEMS_LIMIT = 50;
    private const REMOTE_FLAGS_FAILURE_TTL = 300;
    private const REMOTE_FLAG_NAME_PATTERN = '/^[A-Z0-9_]{1,64}$/';

    private const ERROR_LOGGING_TOKEN_COOLDOWN_CACHE_KEY = 'error_logging_token_claim_cooldown';
    // Pause after a failed claim.
    private const ERROR_LOGGING_TOKEN_FAILURE_TTL = 300;
    // Pause after a successful claim of a token that expires within the refresh window.
    private const ERROR_LOGGING_TOKEN_SHORT_LIVED_TTL = 900;
    // A token expiring within this many seconds is refreshed.
    private const ERROR_LOGGING_TOKEN_REFRESH_WINDOW = 3600;

    /** @var ConfigurationManager[] One manager per shop-context scope, keyed by the scope string. */
    private static $configurationManagers = [];
    /** @var int[] */
    private static $availConfigOptions;

    public static function getInstance(): ConfigurationManager
    {
        [$scope, $idShopGroup, $idShop] = self::getCurrentShopContext();

        if (!isset(self::$configurationManagers[$scope])) {
            self::$configurationManagers[$scope] = ConfigurationManager::getInstance(
                self::getAvailableConfigOptions(),
                self::ACCESSIBLE_CONFIG_OPTIONS,
                self::CONFIG_MANAGER_OPTIONS,
                new StorageAdapter($idShopGroup, $idShop),
                new JsonSerializer(),
                $scope
            );
        }

        return self::$configurationManagers[$scope];
    }

    public static function load(?int $idShopGroup = null, ?int $idShop = null): array
    {
        $configuration = [];

        foreach (self::getAvailableConfigOptions() as $optName => $optTypeFlags) {
            if (self::isGlobalOption($optName)) {
                // Installation-wide options always read from the global row, independent of shop context.
                $configuration[$optName] = \Configuration::get($optName, null, 0, 0, null);
            } else {
                // Shop-scoped options use PrestaShop's native shop -> group -> global fallback.
                $configuration[$optName] = \Configuration::get($optName, null, $idShopGroup, $idShop, null);
            }
        }

        return $configuration;
    }

    public static function save(array $configuration, ?int $idShopGroup = null, ?int $idShop = null): void
    {
        // Every write (admin form and the signed remote endpoint) ends here: drop values that fail validation.
        $configuration = RemoteValueValidator::sanitizeForStorage($configuration);

        foreach ($configuration as $optName => $optValue) {
            if (self::isGlobalOption($optName)) {
                /* Force the global row (id_shop_group = id_shop = 0). Passing null here would make PrestaShop resolve to
                   the currently selected shop under active Multistore, silently shop-scoping an installation-wide option. */
                \Configuration::updateValue($optName, $optValue, false, 0, 0);
            } else {
                \Configuration::updateValue($optName, $optValue, false, $idShopGroup, $idShop);
            }
        }
    }

    /**
     * Whether a configuration option is installation-wide (always stored in the global scope) rather than shop-scoped.
     */
    public static function isGlobalOption(string $optionName): bool
    {
        return in_array($optionName, self::GLOBAL_CONFIG_OPTIONS, true);
    }

    /**
     * Returns the active shop-context scope key ('' for single-shop installs and the "All Shops" context, 's<id>' for a
     * shop, 'g<id>' for a shop group), for per-scope instances of shared-library services.
     */
    public static function getCurrentScope(): string
    {
        return self::getCurrentShopContext()[0];
    }

    /**
     * Scope string of a given shop, independent of the current context: the queue's tenant key for a request made for
     * that shop. Null when Multistore is off, where every request uses the one configuration.
     */
    public static function getShopScope(int $idShop): ?string
    {
        if ($idShop <= 0 || !\Shop::isFeatureActive()) {
            return null;
        }

        return self::SCOPE_SHOP_PREFIX . $idShop;
    }

    /**
     * Parses a scope string back into the [idShopGroup, idShop] pair \Configuration::get() takes.
     *
     * @return array{0: int|null, 1: int|null}
     *
     * @throws \InvalidArgumentException On a scope string this module does not write
     */
    public static function resolveScope(string $scope): array
    {
        if ($scope === '') {
            return [null, null];
        }

        if (preg_match('/^([' . self::SCOPE_SHOP_PREFIX . self::SCOPE_GROUP_PREFIX . '])([1-9][0-9]*)\z/', $scope, $matches) !== 1) {
            throw new \InvalidArgumentException('Invalid configuration scope.');
        }

        $id = (int) $matches[2];

        if ($matches[1] === self::SCOPE_GROUP_PREFIX) {
            return [$id, null];
        }

        $idShopGroup = (int) \Shop::getGroupFromShop($id);

        return [$idShopGroup ?: null, $id];
    }

    /**
     * @param string[]|null $selectedEnvFields
     *
     * @return string[]
     */
    public static function getEnvironmentInfo(?array $selectedEnvFields = null): array
    {
        $envFields = [
            'plugin_version' => COMFINO_VERSION,
            'plugin_build_ts' => COMFINO_BUILD_TS,
            'shop_version' => _PS_VERSION_,
            'symfony_version' => COMFINO_PS_17 && class_exists('\Symfony\Component\HttpKernel\Kernel')
                ? \Symfony\Component\HttpKernel\Kernel::VERSION
                : 'n/a',
            'php_version' => PHP_VERSION,
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? '',
            'server_name' => $_SERVER['SERVER_NAME'] ?? '',
            'database_version' => \Db::getInstance()->getVersion(),
        ];

        if (empty($selectedEnvFields)) {
            return $envFields;
        }

        $filteredEnvFields = [];

        foreach ($selectedEnvFields as $envField) {
            if (array_key_exists($envField, $envFields)) {
                $filteredEnvFields[$envField] = $envFields[$envField];
            }
        }

        return $filteredEnvFields;
    }

    /**
     * @return string[]
     */
    public static function getAllProductCategories(): ?array
    {
        static $categories = null;

        $language = \Context::getContext()->language->iso_code;

        if ($categories === null || !isset($categories[$language])) {
            if ($categories === null) {
                $categories = [];
            } else {
                $categories[$language] = [];
            }

            $cacheKey = "product_categories.$language";

            if (($categories[$language] = CacheManager::get($cacheKey)) !== null) {
                // Product categories loaded from cache.
                return $categories[$language];
            }

            foreach (\Category::getSimpleCategories(\Context::getContext()->language->id) as $category) {
                $categories[$language][$category['id_category']] = $category['name'];
            }

            $cacheTtl = self::getConfigurationValue('COMFINO_PROD_CAT_CACHE_TTL', 60 * 60);

            CacheManager::set($cacheKey, $categories[$language], $cacheTtl, ['product_categories']);
        }

        return $categories[$language];
    }

    public static function getCategoriesTree(): CategoryTree
    {
        /** @var CategoryTree $categoriesTree */
        static $categoriesTree = null;

        if ($categoriesTree === null) {
            $categoriesTree = new CategoryTree(new BuildStrategy());
        }

        return $categoriesTree;
    }

    public static function getConfigurationValue(string $optionName, $defaultValue = null)
    {
        return self::getInstance()->getConfigurationValue($optionName) ?? $defaultValue;
    }

    public static function getConfigurationValueType(string $optionName): int
    {
        return self::getAvailableConfigOptions()[$optionName] ?? ConfigurationManager::OPT_VALUE_TYPE_STRING;
    }

    public static function isSandboxMode(): bool
    {
        return self::getInstance()->getConfigurationValue('COMFINO_IS_SANDBOX') ?? false;
    }

    public static function isWidgetEnabled(): bool
    {
        return self::getInstance()->getConfigurationValue('COMFINO_WIDGET_ENABLED') ?? false;
    }

    public static function isDebugMode(): bool
    {
        return self::getInstance()->getConfigurationValue('COMFINO_DEBUG') ?? false;
    }

    public static function isServiceMode(): bool
    {
        return self::getInstance()->getConfigurationValue('COMFINO_SERVICE_MODE') ?? false;
    }

    public static function useDevEnvVars(): bool
    {
        return getenv('COMFINO_DEV_ENV') === 'TRUE'
            && self::getInstance()->getConfigurationValue('COMFINO_DEV_ENV_VARS') ?? false;
    }

    public static function useUnminifiedScripts(): bool
    {
        return getenv('COMFINO_DEV_USE_UNMINIFIED_SCRIPTS') === 'TRUE';
    }

    /**
     * Transport options clamped to the plugin bounds, whatever is stored (the remote endpoint can write them).
     *
     * @return int[] [connect timeout, transfer timeout, connect attempts]
     */
    public static function getTransportOptions(): array
    {
        return RemoteValueValidator::clampTransport(
            self::getConfigurationValue('COMFINO_API_CONNECT_TIMEOUT', 3),
            self::getConfigurationValue('COMFINO_API_TIMEOUT', 5),
            self::getConfigurationValue('COMFINO_API_CONNECT_NUM_ATTEMPTS', 3)
        );
    }

    public static function isRetryQueueEnabled(): bool
    {
        /* The shared ConfigurationManager reads a missing boolean as false. Until the option is stored (install,
           upgrade), its default applies. */
        if (!\Configuration::hasKey('COMFINO_RETRY_QUEUE_ENABLED', null, 0, 0)) {
            return (bool) self::getDefaultValue('COMFINO_RETRY_QUEUE_ENABLED');
        }

        return (bool) self::getConfigurationValue('COMFINO_RETRY_QUEUE_ENABLED');
    }

    /**
     * Queue settings, cast and clamped: stored values are strings, and the queue constructor rejects out-of-range ones.
     *
     * @return array{max_attempts: int, batch_size: int, cooldown: int, base_delay: int, max_delay: int}
     */
    public static function getRetryQueueOptions(): array
    {
        $baseDelay = self::getClampedInt('COMFINO_RETRY_QUEUE_BASE_DELAY', 0, 3600);

        return [
            'max_attempts' => self::getClampedInt('COMFINO_RETRY_QUEUE_MAX_ATTEMPTS', 1, 50),
            'batch_size' => self::getClampedInt('COMFINO_RETRY_QUEUE_BATCH_SIZE', 1, 100),
            'cooldown' => self::getClampedInt('COMFINO_RETRY_QUEUE_COOLDOWN', 0, 3600),
            'base_delay' => $baseDelay,
            'max_delay' => max($baseDelay, self::getClampedInt('COMFINO_RETRY_QUEUE_MAX_DELAY', 0, 86400)),
        ];
    }

    /**
     * Transport options of the short-timeout client used for queued requests: always a single attempt, so a request
     * never holds the page for the default timeouts and their retries.
     *
     * @return int[] [connectTimeout, transferTimeout, connectAttempts]
     */
    public static function getQueueTransportOptions(): array
    {
        return RemoteValueValidator::clampTransport(
            self::getConfigurationValue('COMFINO_API_QUEUE_CONNECT_TIMEOUT', self::getDefaultValue('COMFINO_API_QUEUE_CONNECT_TIMEOUT')),
            self::getConfigurationValue('COMFINO_API_QUEUE_TIMEOUT', self::getDefaultValue('COMFINO_API_QUEUE_TIMEOUT')),
            1
        );
    }

    /**
     * Payment method label sent to the frontend SDK: the merchant's text when the custom text is on, else the codes of
     * the selected financial product types (the SDK shows their localized names), else null.
     *
     * @return string|string[]|null
     */
    public static function getPaymentMethodLabel()
    {
        if (self::isPaymentTextEnabled()) {
            return self::getConfigurationValue('COMFINO_PAYMENT_TEXT') ?: null;
        }

        $productTypes = self::getCheckoutProductTypes();

        return $productTypes !== [] ? $productTypes : (self::getConfigurationValue('COMFINO_PAYMENT_TEXT') ?: null);
    }

    /**
     * Text of the ComfinoPay payment option rendered by PrestaShop: the merchant's text, or the public names of the
     * selected financial product types joined with " · ". Falls back to the text when no type is selected or the names
     * cannot be read.
     *
     * @param array<string, string> $publicNames Public product type names by code
     */
    public static function getPaymentMethodLabelText(array $publicNames): string
    {
        $paymentText = (string) self::getConfigurationValue('COMFINO_PAYMENT_TEXT');

        if (self::isPaymentTextEnabled()) {
            return $paymentText;
        }

        $names = [];

        foreach (self::getCheckoutProductTypes() as $productType) {
            if (!empty($publicNames[$productType])) {
                $names[] = (string) $publicNames[$productType];
            }
        }

        return $names !== [] ? implode(' · ', $names) : $paymentText;
    }

    public static function isPaymentTextEnabled(): bool
    {
        return (bool) self::getConfigurationValue('COMFINO_PAYMENT_TEXT_ENABLED');
    }

    /**
     * Whether the ComfinoPay SDK shows shoppers its statistics consent control next to the widget and the payment option.
     * Only together with the shopper journey statistics; the control, its text and the stored decision belong to the SDK.
     */
    public static function isConsentControlEnabled(): bool
    {
        return (bool) self::getConfigurationValue('COMFINO_PAYWALL_TRACKING_CONSENT') &&
            (bool) self::getConfigurationValue('COMFINO_TRACKING_CONSENT_CONTROL');
    }

    /**
     * Selected financial product types of the checkout label, in priority order.
     *
     * @return string[]
     */
    public static function getCheckoutProductTypes(): array
    {
        $productTypes = self::getConfigurationValue('COMFINO_CHECKOUT_PRODUCT_TYPES');

        if (!is_array($productTypes)) {
            $productTypes = $productTypes !== null && $productTypes !== '' ? explode(',', (string) $productTypes) : [];
        }

        return self::sortByCheckoutPriority(
            array_values(array_unique(array_filter(array_map('trim', array_map('strval', $productTypes)))))
        );
    }

    /**
     * Sorts product type codes by the checkout label priority, unknown codes last.
     *
     * @param string[] $productTypes
     *
     * @return string[]
     */
    public static function sortByCheckoutPriority(array $productTypes): array
    {
        $order = self::getConfigurationValue('COMFINO_CHECKOUT_PRODUCT_TYPES_ORDER');

        if (!is_array($order) || $order === []) {
            $order = self::DEFAULT_CHECKOUT_PRODUCT_TYPES_ORDER;
        }

        $priority = array_flip(array_values($order));

        usort($productTypes, static function ($first, $second) use ($priority): int {
            return ($priority[$first] ?? PHP_INT_MAX) <=> ($priority[$second] ?? PHP_INT_MAX);
        });

        return $productTypes;
    }

    public static function getLogoApiHost(): string
    {
        return self::getApiHost(ApiClient::getInstance()->getApiHost());
    }

    public static function getLogoUrl(): string
    {
        return self::getLogoApiHost() . '/v1/get-logo-url?auth='
            . FrontendHelper::getLogoAuthHash('PS', _PS_VERSION_, COMFINO_VERSION, COMFINO_BUILD_TS);
    }

    public static function getPaywallLogoAuthHash(): string
    {
        return FrontendHelper::getPaywallLogoAuthHashRaw(
            'PS',
            _PS_VERSION_,
            COMFINO_VERSION,
            ApiClient::getInstance()->getApiKey(),
            self::getWidgetKey(),
            COMFINO_BUILD_TS
        );
    }

    public static function getApiHost(?string $apiHost = null): ?string
    {
        if (self::useDevEnvVars() && getenv('COMFINO_DEV_API_HOST')) {
            return getenv('COMFINO_DEV_API_HOST');
        }

        return $apiHost;
    }

    /**
     * Whether the service is configured: an API key is set for the active environment. Nothing contacts ComfinoPay
     * before that (error reports, release check, SDK reports, storefront assets).
     */
    public static function hasApiKey(): bool
    {
        return trim((string) self::getApiKey()) !== '';
    }

    public static function getApiKey(): ?string
    {
        return self::isSandboxMode()
            ? self::getInstance()->getConfigurationValue('COMFINO_SANDBOX_API_KEY')
            : self::getInstance()->getConfigurationValue('COMFINO_API_KEY');
    }

    public static function getWidgetKey(): ?string
    {
        return self::getInstance()->getConfigurationValue('COMFINO_WIDGET_KEY');
    }

    public static function getErrorLoggingAccessToken(): string
    {
        return (string) (self::getInstance()->getConfigurationValue('COMFINO_ERROR_LOGGING_ACCESS_TOKEN') ?? '');
    }

    /**
     * Frontend error-logging token, or an empty string when it cannot be issued.
     */
    public static function getLoggingToken(): string
    {
        $widgetKey = (string) self::getConfigurationValue('COMFINO_WIDGET_KEY');
        $accessToken = self::getErrorLoggingAccessToken();

        if ($widgetKey === '' || $accessToken === '') {
            return '';
        }

        return PaywallAuthTokenGenerator::generateLoggingToken($widgetKey, $accessToken);
    }

    public static function getErrorLoggingAccessTokenExpiresAt(): int
    {
        return (int) (self::getInstance()->getConfigurationValue('COMFINO_ERROR_LOGGING_ACCESS_TOKEN_EXPIRES_AT') ?? 0);
    }

    public static function refreshErrorLoggingTokenIfNeeded(): void
    {
        if (empty(self::getApiKey())) {
            return;
        }

        if (self::getErrorLoggingAccessToken() !== '' && self::getErrorLoggingAccessTokenExpiresAt() > time() + self::ERROR_LOGGING_TOKEN_REFRESH_WINDOW) {
            return;
        }

        if (CacheManager::get(self::ERROR_LOGGING_TOKEN_COOLDOWN_CACHE_KEY) !== null) {
            // A claim failed, or issued a token that is already due again - don't claim on every request.
            return;
        }

        try {
            $response = ApiClient::getInstance()->claimErrorLoggingToken();

            // The shared API client swallows request errors and returns null, so null is a failed claim, not "nothing to do".
            $expiresAt = $response !== null ? strtotime($response->expiresAt) : false;

            if ($response === null || $expiresAt === false) {
                DebugLogger::logEvent(
                    '[ERROR_LOGGING_TOKEN]',
                    'Token claim failed',
                    ['error_message' => $response === null ? 'No response.' : 'Unparsable token expiry.']
                );

                CacheManager::set(self::ERROR_LOGGING_TOKEN_COOLDOWN_CACHE_KEY, time(), self::ERROR_LOGGING_TOKEN_FAILURE_TTL);

                return;
            }

            self::updateConfigurationValue('COMFINO_ERROR_LOGGING_ACCESS_TOKEN', $response->accessToken);
            self::updateConfigurationValue('COMFINO_ERROR_LOGGING_ACCESS_TOKEN_EXPIRES_AT', $expiresAt);
            self::updateRemoteFlagsIfChanged($response->getHeader('Comfino-Flags', ''));

            // A token issued with a lifetime within the refresh window is due again at once; wait before claiming another.
            if ($expiresAt <= time() + self::ERROR_LOGGING_TOKEN_REFRESH_WINDOW) {
                CacheManager::set(self::ERROR_LOGGING_TOKEN_COOLDOWN_CACHE_KEY, time(), self::ERROR_LOGGING_TOKEN_SHORT_LIVED_TTL);
            }
        } catch (\Throwable $e) {
            // The error-logging token request is best-effort: back off for a few minutes and keep a local debug record only.
            DebugLogger::logEvent('[ERROR_LOGGING_TOKEN]', 'Token claim error', ['error_message' => $e->getMessage()]);

            CacheManager::set(self::ERROR_LOGGING_TOKEN_COOLDOWN_CACHE_KEY, time(), self::ERROR_LOGGING_TOKEN_FAILURE_TTL);
        }
    }

    /**
     * Names of the flags enabled for the shop by ComfinoPay. Written by a ComfinoPay push or returned with the token response.
     *
     * @return string[]
     */
    public static function getRemoteFlags(): array
    {
        $flags = self::getConfigurationValue('COMFINO_REMOTE_FLAGS');

        if (!is_array($flags)) {
            return [];
        }

        return array_values(array_filter($flags, static function ($flag): bool {
            return is_string($flag) && preg_match(self::REMOTE_FLAG_NAME_PATTERN, $flag) === 1;
        }));
    }

    /**
     * @param string $flagsHeaderValue Comma-separated value of the Comfino-Flags response header.
     *
     * @return bool True when the stored list was changed.
     */
    public static function updateRemoteFlagsIfChanged(string $flagsHeaderValue): bool
    {
        $flags = array_unique(array_filter(array_map('trim', explode(',', $flagsHeaderValue)), static function ($flag): bool {
            return preg_match(self::REMOTE_FLAG_NAME_PATTERN, $flag) === 1;
        }));

        sort($flags);

        $currentFlags = self::getRemoteFlags();

        sort($currentFlags);

        if ($flags === $currentFlags) {
            return false;
        }

        self::updateConfigurationValue('COMFINO_REMOTE_FLAGS', $flags);

        return true;
    }

    /**
     * Flag attributes from the ComfinoPay settings API, cached under the "remote_flags" tag so they can be invalidated
     * when the shop's promotion or flags change.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getRemoteFlagAttributes(): array
    {
        if (empty(self::getApiKey())) {
            return [];
        }

        if (is_array($flagAttributes = CacheManager::get(self::REMOTE_FLAGS_CACHE_KEY))) {
            return $flagAttributes;
        }

        try {
            $userSettings = ApiClient::getInstance()->getUserSettings();
            $flagAttributes = self::sanitizeRemoteFlagAttributes($userSettings->flags);
            $cacheTtl = (int) $userSettings->getHeader('Comfino-Cache-TTL', '0');
            $cacheTtl = $cacheTtl > 0 ? min($cacheTtl, self::REMOTE_FLAGS_MAX_TTL) : self::REMOTE_FLAGS_MAX_TTL;

            if (empty(self::getRemoteFlags()) && !empty($flagNames = array_diff(array_keys($flagAttributes), ['PROMO']))) {
                // Seed the name list right after an upgrade, before the first push or token response.
                self::updateConfigurationValue('COMFINO_REMOTE_FLAGS', array_values($flagNames));
            }
        } catch (\Throwable $e) {
            // Fail closed and back off: no promotion hint rather than a stale one, no API call on every checkout.
            DebugLogger::logEvent('[REMOTE_FLAGS]', 'Flag attributes fetch error', ['error' => $e->getMessage()]);

            $flagAttributes = [];
            $cacheTtl = self::REMOTE_FLAGS_FAILURE_TTL;
        }

        CacheManager::set(self::REMOTE_FLAGS_CACHE_KEY, $flagAttributes, $cacheTtl, [ItemTypeEnum::REMOTE_FLAGS]);

        return $flagAttributes;
    }

    /**
     * Keeps entries under well-formed flag names whose values are encodable as JSON (no invalid UTF-8, NaN/INF or
     * excessive depth), so malformed data never reaches the frontend.
     *
     * @param mixed $flags
     *
     * @return array<string, mixed>
     */
    public static function sanitizeRemoteFlagAttributes($flags): array
    {
        if (!is_array($flags)) {
            return [];
        }

        return array_filter(
            $flags,
            static function ($attributes, $flagName) {
                return is_string($flagName) && preg_match(self::REMOTE_FLAG_NAME_PATTERN, $flagName) === 1 && json_encode($attributes) !== false;
            },
            ARRAY_FILTER_USE_BOTH
        );
    }

    /**
     * Flag attributes for the checkout bootstrap config, forwarded to the SDK as received.
     *
     * @return array<string, mixed>
     */
    public static function getCheckoutFlagAttributes(): array
    {
        return self::getRemoteFlagAttributes();
    }

    public static function getSdkScriptUrl(): string
    {
        return self::resolveSdkScriptUrl('comfino-sdk.min.js');
    }

    /**
     * CDN URL of the PrestaShop checkout-glue script served from the SDK host at /checkout/v1/.
     * The .min suffix is dropped when COMFINO_DEV_USE_UNMINIFIED_SCRIPTS is on.
     */
    public static function getCheckoutScriptUrl(): string
    {
        $fileName = 'comfino-prestashop.min.js';

        if (self::useDevEnvVars() && self::useUnminifiedScripts()) {
            $fileName = str_replace('.min.js', '.js', $fileName);
        }

        return FrontendManager::getSdkCdnBaseUrl() . "/checkout/v1/$fileName";
    }

    /**
     * CDN URL of the PrestaShop product-page widget script served from the SDK host at /product/v1/. The product-page
     * sibling of getCheckoutScriptUrl(): the classic-IIFE script reads the `#comfino-widget-config` JSON block and
     * calls sdk.bootstrapWidget(). The .min suffix is dropped when COMFINO_DEV_USE_UNMINIFIED_SCRIPTS is on.
     */
    public static function getProductWidgetScriptUrl(): string
    {
        $fileName = 'comfino-prestashop-widget.min.js';

        if (self::useDevEnvVars() && self::useUnminifiedScripts()) {
            $fileName = str_replace('.min.js', '.js', $fileName);
        }

        return FrontendManager::getSdkCdnBaseUrl() . "/product/v1/$fileName";
    }

    /**
     * CDN URL of the PrestaShop payment-tile gate stylesheet served from the SDK host.
     */
    public static function getCheckoutCssUrl(): string
    {
        return FrontendManager::getSdkCdnBaseUrl() . '/checkout/v1/css/comfino-item-gate-prestashop.css';
    }

    /**
     * CDN URL of the single, SDK-hosted ComfinoPay brand logo used as the default payment-tile placeholder across all shop
     * plugins/platforms. Rendered by the plugin as the tile's initial logo; the SDK renderer swaps its src at runtime
     * (e.g., to the auth-gated API ComfinoPay logo). Hosting it centrally on the SDK CDN keeps the asset controllable
     * without plugin updates.
     */
    public static function getDefaultLogoUrl(): string
    {
        return FrontendManager::getSdkCdnBaseUrl() . '/images/comfino/comfino_logo.svg';
    }

    /**
     * @return string[]
     */
    public static function getIgnoredStatuses(): array
    {
        if (!is_array($ignoredStatuses = self::getConfigurationValue('COMFINO_IGNORED_STATUSES'))) {
            $ignoredStatuses = null;
        } else {
            $ignoredStatuses = RemoteValueValidator::filterStatusList($ignoredStatuses);
        }

        return $ignoredStatuses ?? StatusManager::DEFAULT_IGNORED_STATUSES;
    }

    /**
     * @return string[]
     */
    public static function getForbiddenStatuses(): array
    {
        if (!is_array($forbiddenStatuses = self::getConfigurationValue('COMFINO_FORBIDDEN_STATUSES'))) {
            $forbiddenStatuses = null;
        } else {
            $forbiddenStatuses = RemoteValueValidator::filterStatusList($forbiddenStatuses);
        }

        return $forbiddenStatuses ?? StatusManager::DEFAULT_FORBIDDEN_STATUSES;
    }

    /**
     * @return string[]
     */
    public static function getStatusMap(): array
    {
        if (!is_array($statusMap = self::getConfigurationValue('COMFINO_STATUS_MAP'))) {
            $statusMap = null;
        } elseif (empty($statusMap = RemoteValueValidator::filterStatusMap($statusMap))) {
            $statusMap = null;
        }

        return $statusMap ?? ShopStatusManager::DEFAULT_STATUS_MAP;
    }

    public static function updateConfigurationValue(string $optionName, $optionValue): void
    {
        self::getInstance()->setConfigurationValue($optionName, $optionValue);
        self::getInstance()->persist();
    }

    public static function updateConfiguration($configurationOptions, $onlyAccessibleOptions = true): void
    {
        if ($onlyAccessibleOptions) {
            self::getInstance()->updateConfigurationOptions($configurationOptions);
        } else {
            self::getInstance()->setConfigurationValues($configurationOptions);
        }

        self::getInstance()->persist();
    }

    public static function deleteConfigurationValues(?array $configurationOptions = null): bool
    {
        $result = true;

        if ($configurationOptions !== null) {
            foreach ($configurationOptions as $optionName) {
                $result &= \Configuration::deleteByName($optionName);
            }
        } else {
            foreach (self::CONFIG_OPTIONS as $options) {
                foreach (array_keys($options) as $optionName) {
                    $result &= \Configuration::deleteByName($optionName);
                }
            }
        }

        return $result;
    }

    /**
     * @throws \PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    public static function getWidgetVariables(?int $productId = null): array
    {
        $productData = self::getProductData($productId);

        return [
            'PRODUCT_ID' => $productData['product_id'],
            // SDK expects the price as an integer in the smallest currency unit, not a PLN float.
            'PRODUCT_PRICE' => $productData['price'] === 'null'
                ? 'null'
                : (int) round(((float) $productData['price']) * 100),
            'AVAILABLE_PRODUCT_TYPES' => $productData['available_product_types'],
            'PRODUCT_CART_DETAILS' => $productData['product_cart_details'],
            'LANGUAGE' => \Context::getContext()->language->iso_code,
            'CURRENCY' => \Context::getContext()->currency->iso_code,
            // Replaces the removed PLATFORM/PLATFORM_NAME/PLATFORM_VERSION/PLATFORM_DOMAIN/PLUGIN_VERSION params.
            'SHOP_ENVIRONMENT' => ShopEnvironmentReporter::getFrontendEnvironment(),
        ];
    }

    /**
     * Per-visitor values of the product widget. Kept out of getWidgetVariables(): the product page (and the widget
     * config in it) may be served from a full-page cache, so these are fetched per request from an uncached endpoint.
     *
     * @return array{trackId: string|null, loggingToken: string|null}
     */
    public static function getWidgetSessionValues(): array
    {
        try {
            $trackId = ApiClient::getInstance()->getTrackId();
        } catch (\Throwable $e) {
            $trackId = null;
        }

        try {
            $loggingToken = self::getLoggingToken();
        } catch (\Throwable $e) {
            $loggingToken = '';
        }

        return ['trackId' => $trackId ?: null, 'loggingToken' => $loggingToken ?: null];
    }

    /**
     * Visitor-variant product values of the widget (price for the visitor's group and currency, cart details, the
     * financial product types available for that price), for the uncached session endpoint. Read from the product ID
     * of the request, never from the page context. Empty for a product that is missing or not active.
     *
     * @return array{price?: int, productCartDetails?: array, availableProductTypes?: string[], language: string, currency: string}
     */
    public static function getWidgetProductSessionValues(int $productId): array
    {
        $context = \Context::getContext();
        $values = ['language' => (string) $context->language->iso_code, 'currency' => (string) $context->currency->iso_code];

        if ($productId <= 0) {
            return $values;
        }

        $product = new \Product($productId, false, $context->language->id);

        if (!\Validate::isLoadedObject($product) || !$product->active) {
            return $values;
        }

        $productData = self::getProductData($productId);

        if ($productData['price'] !== 'null') {
            $values['price'] = (int) round(((float) $productData['price']) * 100);
        }

        if (is_array($productData['product_cart_details'])) {
            $values['productCartDetails'] = $productData['product_cart_details'];
        }

        if (is_array($productData['available_product_types'])) {
            $values['availableProductTypes'] = array_values(array_map('strval', $productData['available_product_types']));
        }

        return $values;
    }

    /**
     * Cart of the current visitor for the uncached session endpoint: the total the shopper would pay now (minor units, the
     * same definition as at checkout), the number of items and the items in a basic form (name, unit price in minor units,
     * quantity, category name). Empty when the visitor has no cart, or it is empty. Never part of the widget config
     * embedded in the page, which may be served from a full-page cache.
     *
     * @return array{cartTotal?: int, cartItemsCount?: int, cartItems?: array<int, array{name: string, price: int, quantity: int, category: string}>}
     */
    public static function getWidgetCartSessionValues(): array
    {
        $cart = \Context::getContext()->cart;

        if (!\Validate::isLoadedObject($cart)) {
            return [];
        }

        $itemsCount = (int) $cart->nbProducts();

        if ($itemsCount <= 0) {
            return [];
        }

        $values = ['cartTotal' => LoanSelection::getCartTotal($cart), 'cartItemsCount' => $itemsCount];

        try {
            $products = OrderManager::getShopCart($cart, 0, true)->getAsArray()['products'] ?? [];
        } catch (\Throwable $e) {
            // The total is enough for the threshold; the item list is optional.
            return $values;
        }

        $values['cartItems'] = [];

        foreach (array_slice($products, 0, self::WIDGET_CART_ITEMS_LIMIT) as $product) {
            $values['cartItems'][] = [
                'name' => mb_substr((string) ($product['name'] ?? ''), 0, 255),
                'price' => (int) ($product['price'] ?? 0),
                'quantity' => (int) ($product['quantity'] ?? 0),
                'category' => mb_substr((string) ($product['category'] ?? ''), 0, 255),
            ];
        }

        return $values;
    }

    /**
     * Flag attributes (promotion included) for the uncached session endpoint, so a product page served from a full-page
     * cache never shows a promotion or a flag that has changed or ended. Same data the checkout receives; an entry
     * without attributes is sent as an empty object.
     *
     * @return array{flagAttributes?: array<string, object>}
     */
    public static function getWidgetFlagSessionValues(): array
    {
        $flagAttributes = [];

        foreach (self::getRemoteFlagAttributes() as $flagName => $attributes) {
            if (is_array($attributes)) {
                $flagAttributes[$flagName] = (object) $attributes;
            }
        }

        return $flagAttributes !== [] ? ['flagAttributes' => $flagAttributes] : [];
    }

    public static function getConfigurationValues(string $optionsGroup, array $optionsToReturn = []): array
    {
        if (!array_key_exists($optionsGroup, self::CONFIG_OPTIONS)) {
            return [];
        }

        return count($optionsToReturn)
            ? self::getInstance()->getConfigurationValues($optionsToReturn)
            : self::getInstance()->getConfigurationValues(array_keys(self::CONFIG_OPTIONS[$optionsGroup]));
    }

    public static function getDefaultValue(string $optionName)
    {
        return self::getDefaultConfigurationValues()[$optionName] ?? null;
    }

    public static function getDefaultConfigurationValues(): array
    {
        return [
            'COMFINO_PAYMENT_TEXT' => 'ComfinoPay',
            'COMFINO_MINIMAL_CART_AMOUNT' => 30,
            'COMFINO_USE_ORDER_REFERENCE' => false,
            'COMFINO_IS_SANDBOX' => false,
            'COMFINO_DEBUG' => false,
            'COMFINO_SERVICE_MODE' => false,
            'COMFINO_PRODUCT_CATEGORY_FILTERS' => '',
            'COMFINO_PRODUCT_ID_FILTER' => '',
            'COMFINO_CAT_FILTER_AVAIL_PROD_TYPES' =>
                'INSTALLMENTS_ZERO_PERCENT,PAY_LATER,COMPANY_BNPL,COMPANY_INSTALLMENTS,LEASING,PAY_IN_PARTS',
            'COMFINO_ALLOWED_PRODUCTS_CONFIG' => null,
            'COMFINO_ALLOWED_PRODUCTS_CONFIG_FORBIDDEN_PROD_TYPES' => 'BLIK,PAY_LATER,PAY_IN_PARTS,INSTANT_PAYMENTS',
            'COMFINO_ALLOWED_PRODUCTS_CONFIG_ENABLED' => false,
            'COMFINO_WIDGET_ENABLED' => false,
            'COMFINO_WIDGET_KEY' => '',
            'COMFINO_WIDGET_PRICE_SELECTOR' => COMFINO_PS_17 ? 'span.current-price-value' : 'span[itemprop=price]',
            'COMFINO_WIDGET_PRICE_ATTRIBUTE' => 'content',
            'COMFINO_WIDGET_TARGET_SELECTOR' => 'div.product-actions',
            'COMFINO_WIDGET_PRICE_OBSERVER_SELECTOR' => '',
            'COMFINO_WIDGET_PRICE_OBSERVER_LEVEL' => 0,
            'COMFINO_WIDGET_TYPE' => 'standard',
            'COMFINO_WIDGET_OFFER_TYPES' => 'CONVENIENT_INSTALLMENTS',
            'COMFINO_WIDGET_EMBED_METHOD' => 'INSERT_INTO_LAST',
            'COMFINO_WIDGET_SHOW_PROVIDER_LOGOS' => false,
            'COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL' => '',
            'COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL' => '',
            'COMFINO_IGNORED_STATUSES' => implode(',', StatusManager::DEFAULT_IGNORED_STATUSES),
            'COMFINO_FORBIDDEN_STATUSES' => implode(',', StatusManager::DEFAULT_FORBIDDEN_STATUSES),
            'COMFINO_STATUS_MAP' => json_encode(ShopStatusManager::DEFAULT_STATUS_MAP),
            'COMFINO_API_CONNECT_TIMEOUT' => 3,
            'COMFINO_API_TIMEOUT' => 5,
            'COMFINO_API_CONNECT_NUM_ATTEMPTS' => 3,
            'COMFINO_PROD_CAT_CACHE_TTL' => 60 * 60, // Default cache TTL for product categories set to 1 hour.
            'COMFINO_DEV_ENV_VARS' => false,
            'COMFINO_CSP_ENABLED' => false,
            'COMFINO_CSP_REPORT_ONLY' => true,
            'COMFINO_PAYWALL_DIRECT_REDIRECT' => false,
            'COMFINO_PAYWALL_TRACKING_CONSENT' => false,
            'COMFINO_TRACKING_CONSENT_CONTROL' => false,
            'COMFINO_PAYWALL_CUSTOM_CSS_URL' => '',
            'COMFINO_REMOTE_FLAGS' => '',
            'COMFINO_PAYMENT_TEXT_ENABLED' => false,
            'COMFINO_CHECKOUT_PRODUCT_TYPES' => [],
            'COMFINO_CHECKOUT_PRODUCT_TYPES_ORDER' => self::DEFAULT_CHECKOUT_PRODUCT_TYPES_ORDER,
            'COMFINO_WIDGET_DISABLE_BANNER' => false,
            'COMFINO_WIDGET_CALCULATOR_TRIGGER_SELECTOR' => '',
            'COMFINO_RETRY_QUEUE_ENABLED' => true,
            'COMFINO_RETRY_QUEUE_MAX_ATTEMPTS' => 10,
            'COMFINO_RETRY_QUEUE_BATCH_SIZE' => 20,
            'COMFINO_RETRY_QUEUE_COOLDOWN' => 300,
            'COMFINO_RETRY_QUEUE_BASE_DELAY' => 60,
            'COMFINO_RETRY_QUEUE_MAX_DELAY' => 3600,
            'COMFINO_API_QUEUE_CONNECT_TIMEOUT' => 1,
            'COMFINO_API_QUEUE_TIMEOUT' => 2,
        ];
    }

    public static function initConfigurationValues(): bool
    {
        $result = true;

        foreach (self::getDefaultConfigurationValues() as $optName => $optValue) {
            // Avoid overwriting of existing configuration options if plugin is reinstalled/upgraded.
            if (!\Configuration::hasKey($optName)) {
                $result &= \Configuration::updateValue($optName, $optValue);
            }
        }

        return $result;
    }

    /**
     * Repairs missing configuration options by initializing them with default values.
     * Does not overwrite existing options - only creates missing ones.
     *
     * @return array Statistics about the repair operation with keys:
     *               - 'checked': Total number of options checked.
     *               - 'missing': Number of missing options found.
     *               - 'repaired': Number of options successfully repaired.
     *               - 'failed': Number of options that failed to repair.
     *               - 'options_repaired': Array of option names that were repaired.
     *               - 'options_failed': Array of option names that failed to repair.
     */
    public static function repairMissingConfigurationOptions(): array
    {
        $resultStats = [
            'checked' => 0,
            'missing' => 0,
            'repaired' => 0,
            'failed' => 0,
            'options_repaired' => [],
            'options_failed' => [],
        ];

        foreach (self::getDefaultConfigurationValues() as $optName => $optValue) {
            $resultStats['checked']++;

            if (!\Configuration::hasKey($optName) && \Configuration::get($optName) !== $optValue) {
                $resultStats['missing']++;

                try {
                    if (\Configuration::updateValue($optName, $optValue)) {
                        $resultStats['repaired']++;
                        $resultStats['options_repaired'][] = $optName;
                    } else {
                        $resultStats['failed']++;
                        $resultStats['options_failed'][] = $optName;
                    }
                } catch (\Throwable $e) {
                    $resultStats['failed']++;
                    $resultStats['options_failed'][] = $optName;
                }
            }
        }

        return $resultStats;
    }

    /**
     * Resolves the active shop-context scope for configuration storage.
     *
     * Returns a [scope, idShopGroup, idShop] triple: the scope string keys the per-tenant ConfigurationManager instance,
     * while the shop/group IDs are forwarded to PrestaShop's Configuration layer. Single-shop installs (Multistore feature
     * inactive) and the "All Shops" back-office context both resolve to the empty/global scope, so single-shop behavior is
     * unchanged.
     *
     * @return array{0: string, 1: int|null, 2: int|null}
     */
    private static function getCurrentShopContext(): array
    {
        if (!\Shop::isFeatureActive()) {
            return ['', null, null];
        }

        switch (\Shop::getContext()) {
            case \Shop::CONTEXT_SHOP:
                $idShop = (int) \Shop::getContextShopID(true);
                $idShopGroup = (int) \Shop::getContextShopGroupID(true);

                return [self::SCOPE_SHOP_PREFIX . $idShop, $idShopGroup ?: null, $idShop ?: null];

            case \Shop::CONTEXT_GROUP:
                $idShopGroup = (int) \Shop::getContextShopGroupID(true);

                return [self::SCOPE_GROUP_PREFIX . $idShopGroup, $idShopGroup ?: null, null];

            default: // Shop::CONTEXT_ALL
                return ['', null, null];
        }
    }

    /**
     * Compose the CDN URL of an SDK bundle served from /sdk/v1/ on the dedicated sdk.* host.
     * The .min suffix is dropped when COMFINO_DEV_USE_UNMINIFIED_SCRIPTS is on.
     */
    private static function resolveSdkScriptUrl(string $scriptFileName): string
    {
        if (self::useDevEnvVars() && self::useUnminifiedScripts()) {
            $scriptFileName = str_replace('.min.js', '.js', $scriptFileName);
        }

        return FrontendManager::getSdkCdnBaseUrl() . "/sdk/v1/$scriptFileName";
    }

    /**
     * @throws \PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    private static function getProductData(?int $productId): array
    {
        $price = 'null';
        $productCartDetails = 'null';

        if ($productId !== null) {
            $product = new \Product($productId);

            if (!\Validate::isLoadedObject($product)) {
                $availableProductTypes = SettingsManager::getProductTypesStrings(
                    ProductTypesListTypeEnum::LIST_TYPE_WIDGET
                );
            } else {
                $shopCart = OrderManager::getShopCartFromProduct($product, true);

                $price = (new Tools(\Context::getContext()))->getFormattedPrice($product->getPrice());
                $availableProductTypes = SettingsManager::getAllowedProductTypes(
                    ProductTypesListTypeEnum::LIST_TYPE_WIDGET,
                    $shopCart,
                    true
                );
                $productCartDetails = $shopCart->getAsArray();
            }
        } else {
            $availableProductTypes = SettingsManager::getProductTypesStrings(
                ProductTypesListTypeEnum::LIST_TYPE_WIDGET
            );
        }

        return [
            'product_id' => $productId ?? 'null',
            'price' => $price,
            'available_product_types' => $availableProductTypes,
            'product_cart_details' => $productCartDetails,
        ];
    }

    private static function getClampedInt(string $optionName, int $min, int $max): int
    {
        $value = self::getConfigurationValue($optionName);

        if ($value === null || $value === '' || !is_numeric($value)) {
            $value = self::getDefaultValue($optionName);
        }

        return max($min, min($max, (int) $value));
    }

    private static function getAvailableConfigOptions(): array
    {
        if (self::$availConfigOptions === null) {
            self::$availConfigOptions = array_merge(array_merge(...array_values(self::CONFIG_OPTIONS)));
        }

        return self::$availConfigOptions;
    }
}
