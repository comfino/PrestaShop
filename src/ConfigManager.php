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

namespace Comfino;

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'comfino/src/Product/CategoryFilter.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/Product/CategoryTree/BuildStrategy.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/Product/CategoryTree.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ApiCache.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/AuditLogger.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/Tools.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/PaywallAuthTokenGenerator.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ShopEnvironmentReporter.php';
require_once _PS_MODULE_DIR_ . 'comfino/models/OrdersList.php';

use Comfino\Order\Cart;
use Comfino\Product\CategoryFilter;
use Comfino\Product\CategoryTree;
use Comfino\Product\CategoryTree\BuildStrategy;

class ConfigManager
{
    const COMFINO_SETTINGS_OPTIONS = [
        'payment_settings' => [
            'COMFINO_API_KEY',
            'COMFINO_PAYMENT_TEXT_ENABLED',
            'COMFINO_PAYMENT_TEXT',
            'COMFINO_MINIMAL_CART_AMOUNT',
            'COMFINO_PAYWALL_TRACKING_CONSENT',
            'COMFINO_TRACKING_CONSENT_CONTROL',
        ],
        'sale_settings' => [
            'COMFINO_PRODUCT_CATEGORY_FILTERS',
        ],
        'widget_settings' => [
            'COMFINO_WIDGET_ENABLED',
            'COMFINO_WIDGET_KEY',
            'COMFINO_WIDGET_PRICE_SELECTOR',
            'COMFINO_WIDGET_TARGET_SELECTOR',
            'COMFINO_WIDGET_PRICE_OBSERVER_SELECTOR',
            'COMFINO_WIDGET_PRICE_OBSERVER_LEVEL',
            'COMFINO_WIDGET_TYPE',
            'COMFINO_WIDGET_OFFER_TYPES',
            'COMFINO_WIDGET_EMBED_METHOD',
            'COMFINO_WIDGET_SHOW_PROVIDER_LOGOS',
            'COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL',
            'COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL',
        ],
        'developer_settings' => [
            'COMFINO_IS_SANDBOX',
            'COMFINO_SANDBOX_API_KEY',
            'COMFINO_DEV_ENV_VARS',
        ],
    ];

    /**
     * Obsolete options removed together with the UMD widget/paywall integration and with the withdrawn in-plugin
     * shop account registration form. They are deleted on upgrade and on uninstall.
     */
    const OBSOLETE_CONFIG_OPTIONS = [
        'COMFINO_WIDGET_CODE',
        'COMFINO_WIDGET_PROD_SCRIPT_VERSION',
        'COMFINO_WIDGET_DEV_SCRIPT_VERSION',
        'COMFINO_REGISTERED_AT',
        'COMFINO_SANDBOX_REGISTERED_AT',
    ];

    /** Short-lived error logging token is renewed when it expires in less than one hour. */
    const ERROR_LOGGING_TOKEN_REFRESH_MARGIN = 3600;

    /** Expiry (Unix timestamp) of the stored flag attributes. Internal - never remotely writable. */
    const REMOTE_FLAG_ATTRIBUTES_EXPIRES_AT = 'COMFINO_REMOTE_FLAG_ATTRIBUTES_EXPIRES_AT';

    /** Longest time the flag attributes are kept, also the cap of a TTL sent by the backend. */
    const REMOTE_FLAG_ATTRIBUTES_MAX_TTL = 86400;

    /** TTL used while the backend cannot notify the shop about changes (cache invalidation URL not registered). */
    const REMOTE_FLAG_ATTRIBUTES_UNREGISTERED_TTL = 3600;

    /** After a failed fetch no flag attributes are served, and the fetch is not retried, for this long. */
    const REMOTE_FLAG_ATTRIBUTES_FAILURE_TTL = 300;

    /** Valid flag name, also the valid top-level key of the flag attributes map. */
    const REMOTE_FLAG_NAME_PATTERN = '/^[A-Z0-9_]{1,64}$/';

    const ACCESSIBLE_CONFIG_OPTIONS = [
        'COMFINO_PAYMENT_TEXT_ENABLED',
        'COMFINO_PAYMENT_TEXT',
        'COMFINO_CHECKOUT_PRODUCT_TYPES',
        'COMFINO_MINIMAL_CART_AMOUNT',
        'COMFINO_IS_SANDBOX',
        'COMFINO_DEV_ENV_VARS',
        'COMFINO_PRODUCT_CATEGORY_FILTERS',
        'COMFINO_CAT_FILTER_AVAIL_PROD_TYPES',
        'COMFINO_WIDGET_ENABLED',
        'COMFINO_WIDGET_KEY',
        'COMFINO_WIDGET_PRICE_SELECTOR',
        'COMFINO_WIDGET_TARGET_SELECTOR',
        'COMFINO_WIDGET_PRICE_OBSERVER_SELECTOR',
        'COMFINO_WIDGET_PRICE_OBSERVER_LEVEL',
        'COMFINO_WIDGET_TYPE',
        'COMFINO_WIDGET_OFFER_TYPES',
        'COMFINO_WIDGET_EMBED_METHOD',
        'COMFINO_WIDGET_SHOW_PROVIDER_LOGOS',
        'COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL',
        'COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL',
        'COMFINO_JS_PROD_PATH',
        'COMFINO_CSS_PROD_PATH',
        'COMFINO_JS_DEV_PATH',
        'COMFINO_CSS_DEV_PATH',
        'COMFINO_REMOTE_FLAGS',
    ];

    /** Options whose value is a URL loaded by the customer's browser. Validated on every write path. */
    const ASSET_URL_CONFIG_OPTIONS = [
        'COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL',
        'COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL',
    ];

    const CONFIG_OPTIONS_TYPES = [
        'COMFINO_MINIMAL_CART_AMOUNT' => 'float',
        'COMFINO_IS_SANDBOX' => 'bool',
        'COMFINO_DEV_ENV_VARS' => 'bool',
        'COMFINO_PAYMENT_TEXT_ENABLED' => 'bool',
        'COMFINO_PAYWALL_TRACKING_CONSENT' => 'bool',
        'COMFINO_TRACKING_CONSENT_CONTROL' => 'bool',
        'COMFINO_WIDGET_ENABLED' => 'bool',
        'COMFINO_WIDGET_PRICE_OBSERVER_LEVEL' => 'int',
    ];

    /**
     * @var \PaymentModule
     */
    private $module;

    /**
     * @param \PaymentModule $module
     */
    public function __construct($module)
    {
        $this->module = $module;
    }

    /**
     * @param string $opt_name
     *
     * @return string
     */
    public function getConfigurationValue($opt_name)
    {
        return \Configuration::get($opt_name);
    }

    /**
     * @param string $opt_name
     * @param mixed $opt_value
     *
     * @return void
     */
    public function setConfigurationValue($opt_name, $opt_value)
    {
        $old_value = \Configuration::hasKey($opt_name) ? \Configuration::get($opt_name) : null;

        \Configuration::updateValue($opt_name, $opt_value);

        if ((string) $old_value !== (string) $opt_value) {
            AuditLogger::logConfigurationChanges(
                AuditLogger::ACTOR_ADMIN,
                [$opt_name => ['old' => $old_value, 'new' => $opt_value]]
            );
        }
    }

    /**
     * @param string $options_group
     *
     * @return string[]
     */
    public function getConfigurationValues($options_group, array $options_to_return = [])
    {
        $config_values = [];

        if (!array_key_exists($options_group, self::COMFINO_SETTINGS_OPTIONS)) {
            return [];
        }

        if (count($options_to_return)) {
            foreach ($options_to_return as $opt_name) {
                if (in_array($opt_name, self::COMFINO_SETTINGS_OPTIONS[$options_group], true)) {
                    $config_values[$opt_name] = \Configuration::get($opt_name);
                }
            }
        } else {
            foreach (self::COMFINO_SETTINGS_OPTIONS[$options_group] as $opt_name) {
                $config_values[$opt_name] = \Configuration::get($opt_name);
            }
        }

        return $config_values;
    }

    /**
     * Gates the COMFINO_DEV_* environment variable overrides (API host, SDK CDN base URL, unminified
     * scripts): both the COMFINO_DEV_ENV environment flag and the admin-controlled COMFINO_DEV_ENV_VARS
     * option must be active, so a stray env var left set on a shared/production host cannot silently
     * redirect traffic.
     *
     * @return bool
     */
    public function useDevEnvVars()
    {
        return getenv('COMFINO_DEV_ENV') === 'TRUE' && (bool) $this->getConfigurationValue('COMFINO_DEV_ENV_VARS');
    }

    /**
     * @return bool
     */
    public static function useUnminifiedScripts()
    {
        return getenv('COMFINO_DEV_USE_UNMINIFIED_SCRIPTS') === 'TRUE';
    }

    /**
     * @return void
     */
    public function initConfigurationValues()
    {
        if (\Configuration::hasKey('COMFINO_API_KEY')) {
            // Avoid overwriting of existing configuration if plugin is reinstalled/upgraded.
            return;
        }

        $initial_config_values = [
            'COMFINO_PAYMENT_TEXT_ENABLED' => false,
            'COMFINO_PAYMENT_TEXT' => 'ComfinoPay',
            'COMFINO_CHECKOUT_PRODUCT_TYPES' => 'INSTALLMENTS_ZERO_PERCENT,PAY_LATER',
            'COMFINO_MINIMAL_CART_AMOUNT' => 30,
            'COMFINO_PAYWALL_TRACKING_CONSENT' => 0,
            'COMFINO_TRACKING_CONSENT_CONTROL' => 0,
            'COMFINO_PRODUCT_CATEGORY_FILTERS' => '',
            'COMFINO_CAT_FILTER_AVAIL_PROD_TYPES' => 'INSTALLMENTS_ZERO_PERCENT,PAY_LATER',
            'COMFINO_WIDGET_ENABLED' => false,
            'COMFINO_WIDGET_KEY' => '',
            'COMFINO_WIDGET_PRICE_SELECTOR' => COMFINO_PS_17 ? 'span.current-price-value' : 'span[itemprop=price]',
            'COMFINO_WIDGET_TARGET_SELECTOR' => 'div.product-actions',
            'COMFINO_WIDGET_PRICE_OBSERVER_SELECTOR' => '',
            'COMFINO_WIDGET_PRICE_OBSERVER_LEVEL' => 0,
            'COMFINO_WIDGET_TYPE' => 'with-modal',
            'COMFINO_WIDGET_OFFER_TYPES' => 'CONVENIENT_INSTALLMENTS',
            'COMFINO_WIDGET_EMBED_METHOD' => 'INSERT_INTO_LAST',
            'COMFINO_WIDGET_SHOW_PROVIDER_LOGOS' => false,
            'COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL' => '',
            'COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL' => '',
            'COMFINO_DEV_ENV_VARS' => false,
            'COMFINO_ERROR_LOGGING_ACCESS_TOKEN' => '',
            'COMFINO_ERROR_LOGGING_ACCESS_TOKEN_EXPIRES_AT' => 0,
            ApiCache::CACHE_STORAGE_KEY => '',
            ApiCache::BREAKER_STORAGE_KEY => '',
            'COMFINO_REMOTE_FLAGS' => '',
            'COMFINO_REMOTE_FLAG_ATTRIBUTES' => '',
            self::REMOTE_FLAG_ATTRIBUTES_EXPIRES_AT => 0,
            'COMFINO_JS_PROD_PATH' => '',
            'COMFINO_CSS_PROD_PATH' => 'css',
            'COMFINO_JS_DEV_PATH' => '',
            'COMFINO_CSS_DEV_PATH' => 'css',
        ];

        foreach ($initial_config_values as $opt_name => $opt_value) {
            \Configuration::updateValue($opt_name, $opt_value);
        }
    }

    /**
     * @return array
     */
    public function returnConfigurationOptions()
    {
        $configuration_options = [];

        foreach (self::ACCESSIBLE_CONFIG_OPTIONS as $opt_name) {
            $configuration_options[$opt_name] = \Configuration::get($opt_name);

            if (array_key_exists($opt_name, self::CONFIG_OPTIONS_TYPES)) {
                switch (self::CONFIG_OPTIONS_TYPES[$opt_name]) {
                    case 'bool':
                        $configuration_options[$opt_name] = (bool) $configuration_options[$opt_name];
                        break;

                    case 'int':
                        $configuration_options[$opt_name] = (int) $configuration_options[$opt_name];
                        break;

                    case 'float':
                        $configuration_options[$opt_name] = (float) $configuration_options[$opt_name];
                        break;
                }
            }
        }

        return $configuration_options;
    }

    /**
     * @param array $configuration_options
     * @param bool $only_accessible_options
     * @param string $audit_actor One of the AuditLogger::ACTOR_* labels; identifies who requested the change.
     *
     * @return void
     */
    public function updateConfiguration(
        $configuration_options,
        $only_accessible_options = true,
        $audit_actor = AuditLogger::ACTOR_UPGRADE
    ) {
        $changes = [];

        foreach ($configuration_options as $opt_name => $opt_value) {
            if ($only_accessible_options && !in_array($opt_name, self::ACCESSIBLE_CONFIG_OPTIONS, true)) {
                continue;
            }

            if (in_array($opt_name, self::ASSET_URL_CONFIG_OPTIONS, true)) {
                /* Enforced here rather than in the admin form so that the remote configuration endpoint is
                   covered by the same rule. */
                $opt_value = self::sanitizeAssetUrl($opt_value);
            }

            if ($opt_name === 'COMFINO_REMOTE_FLAGS') {
                /* Written remotely as an array or a comma-separated string - a raw array would be stored as the
                   text "Array". */
                $opt_value = implode(',', self::normalizeRemoteFlags($opt_value));
            }

            $old_value = \Configuration::hasKey($opt_name) ? \Configuration::get($opt_name) : null;

            \Configuration::updateValue($opt_name, $opt_value);

            if ((string) $old_value !== (string) $opt_value) {
                $changes[$opt_name] = ['old' => $old_value, 'new' => $opt_value];
            }
        }

        AuditLogger::logConfigurationChanges($audit_actor, $changes);
    }

    /**
     * Accepts only an HTTPS URL served either by ComfinoPay or by the shop itself. Anything else is reduced to an
     * empty string, which the widget configuration turns into "no custom stylesheet". In PrestaShop's dev mode
     * (`_PS_MODE_DEV_`), HTTP is also accepted so a local development shop without TLS can still be used as an
     * allowed host.
     *
     * CSS is not inert - an attacker-controlled stylesheet on the product and paywall pages allows data
     * exfiltration through attribute selectors and `url()` callbacks, and clickjacking overlays.
     *
     * @param string $url
     *
     * @return string
     */
    public static function sanitizeAssetUrl($url)
    {
        $url = trim((string) $url);

        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }

        $url_parts = parse_url($url);

        if (!isset($url_parts['scheme'], $url_parts['host'])
            || !in_array(\Tools::strtolower($url_parts['scheme']), self::getAllowedAssetUrlSchemes(), true)
        ) {
            return '';
        }

        return in_array(\Tools::strtolower($url_parts['host']), self::getAllowedAssetHosts(), true) ? $url : '';
    }

    /**
     * @return string[]
     */
    private static function getAllowedAssetUrlSchemes()
    {
        return (defined('_PS_MODE_DEV_') && _PS_MODE_DEV_) ? ['https', 'http'] : ['https'];
    }

    /**
     * Hosts allowed to serve custom widget stylesheets: ComfinoPay's own CDN endpoints and the shop's own
     * domains, so a merchant can keep the file next to the theme.
     *
     * @return string[]
     */
    private static function getAllowedAssetHosts()
    {
        $hosts = [
            \Tools::strtolower((string) parse_url(Api::COMFINO_SDK_PRODUCTION_HOST, PHP_URL_HOST)),
            \Tools::strtolower((string) parse_url(Api::COMFINO_SDK_SANDBOX_HOST, PHP_URL_HOST)),
            \Tools::strtolower((string) \Configuration::get('PS_SHOP_DOMAIN')),
            \Tools::strtolower((string) \Configuration::get('PS_SHOP_DOMAIN_SSL')),
        ];

        return array_values(array_filter(array_unique($hosts)));
    }

    /**
     * @return bool
     */
    public function addCustomOrderStatuses()
    {
        $languages = \Language::getLanguages(false);

        foreach (\OrdersList::CUSTOM_ORDER_STATUSES as $status_code => $status_details) {
            $comfino_status_id = \Configuration::get($status_code);

            if (!empty($comfino_status_id) && \Validate::isInt($comfino_status_id)) {
                $order_status = new \OrderState($comfino_status_id);

                if (\Validate::isLoadedObject($order_status)) {
                    // Update existing status definition.
                    $order_status->color = $status_details['color'];
                    $order_status->paid = $status_details['paid'];
                    $order_status->deleted = $status_details['deleted'];

                    $order_status->update();

                    continue;
                }
            } elseif ($status_details['deleted']) {
                // Ignore deleted statuses in first time plugin installations.
                continue;
            }

            // Add a new status definition.
            $order_status = new \OrderState();
            $order_status->send_email = false;
            $order_status->invoice = false;
            $order_status->color = $status_details['color'];
            $order_status->unremovable = false;
            $order_status->logable = false;
            $order_status->module_name = 'comfino';
            $order_status->paid = $status_details['paid'];

            foreach ($languages as $language) {
                $status_name = $language['iso_code'] === 'pl' ? $status_details['name_pl'] : $status_details['name'];
                $order_status->name[$language['id_lang']] = $status_name;
            }

            if ($order_status->add()) {
                \Configuration::updateValue($status_code, $order_status->id);
            }
        }

        return true;
    }

    /**
     * @return void
     */
    public function updateOrderStatuses()
    {
        $languages = \Language::getLanguages(false);

        foreach (\OrdersList::CUSTOM_ORDER_STATUSES as $status_code => $status_details) {
            $comfino_status_id = \Configuration::get($status_code);

            if (!empty($comfino_status_id) && \Validate::isInt($comfino_status_id)) {
                $order_status = new \OrderState($comfino_status_id);

                if (\Validate::isLoadedObject($order_status)) {
                    // Update existing status definition.
                    foreach ($languages as $language) {
                        $status_name = $language['iso_code'] === 'pl' ? $status_details['name_pl'] : $status_details['name'];
                        $order_status->name[$language['id_lang']] = $status_name;
                    }

                    $order_status->color = $status_details['color'];
                    $order_status->paid = $status_details['paid'];
                    $order_status->deleted = $status_details['deleted'];

                    $order_status->save();
                }
            }
        }
    }

    /**
     * Removes configuration options left behind by the UMD widget/paywall integration.
     *
     * @return void
     */
    public function deleteObsoleteConfigurationValues()
    {
        foreach (self::OBSOLETE_CONFIG_OPTIONS as $option_name) {
            \Configuration::deleteByName($option_name);
        }
    }

    /**
     * Returns a valid error logging access token, claiming or renewing it when needed.
     *
     * The token authorizes browser-side error reports; failures are silent because neither the paywall
     * nor the widget may be blocked by it.
     *
     * @return string empty string when no token could be obtained
     */
    public function getErrorLoggingAccessToken()
    {
        $token = (string) $this->getConfigurationValue('COMFINO_ERROR_LOGGING_ACCESS_TOKEN');
        $expires_at = (int) $this->getConfigurationValue('COMFINO_ERROR_LOGGING_ACCESS_TOKEN_EXPIRES_AT');

        if ($token !== '' && $expires_at > (time() + self::ERROR_LOGGING_TOKEN_REFRESH_MARGIN)) {
            return $token;
        }

        $claimed_token = Api::claimErrorLoggingToken();

        if (!is_array($claimed_token)) {
            // Keep serving the current token (if any) until a renewal succeeds.
            return $token;
        }

        $expiry_timestamp = strtotime($claimed_token['expires_at']);

        \Configuration::updateValue('COMFINO_ERROR_LOGGING_ACCESS_TOKEN', $claimed_token['access_token']);
        \Configuration::updateValue(
            'COMFINO_ERROR_LOGGING_ACCESS_TOKEN_EXPIRES_AT',
            $expiry_timestamp !== false ? $expiry_timestamp : 0
        );

        $this->refreshRemoteFlagsIfChanged(Api::getLastResponseHeader('Comfino-Flags'));

        // A shop that has not registered its cache invalidation URL yet does it on this (roughly daily) path.
        Api::registerCacheInvalidateUrl();

        return $claimed_token['access_token'];
    }

    /**
     * @return string[]
     */
    public function getRemoteFlags()
    {
        return self::normalizeRemoteFlags($this->getConfigurationValue('COMFINO_REMOTE_FLAGS'));
    }

    /**
     * Turns a flag name list (an array or a comma-separated string) into a sorted list of unique valid names.
     *
     * @param mixed $flags
     *
     * @return string[]
     */
    public static function normalizeRemoteFlags($flags)
    {
        if (is_string($flags)) {
            $flags = explode(',', $flags);
        } elseif (!is_array($flags)) {
            return [];
        }

        $flags = array_unique(array_filter(
            array_map(
                static function ($flag) { return is_string($flag) ? trim($flag) : ''; },
                $flags
            ),
            static function ($flag) { return preg_match(self::REMOTE_FLAG_NAME_PATTERN, $flag) === 1; }
        ));

        sort($flags);

        return $flags;
    }

    /**
     * Returns the remote flag attributes (the shop promotion included) as received from the backend.
     *
     * The stored attributes are served until their expiry, then fetched again. A failed fetch serves no attributes
     * for a short while instead of a stale promotion.
     *
     * @return array
     */
    public function getRemoteFlagAttributes()
    {
        if (empty(Api::getApiKey())) {
            return [];
        }

        $stored_attributes = (string) $this->getConfigurationValue('COMFINO_REMOTE_FLAG_ATTRIBUTES');

        if (time() < (int) $this->getConfigurationValue(self::REMOTE_FLAG_ATTRIBUTES_EXPIRES_AT)) {
            return self::sanitizeRemoteFlagAttributes(json_decode($stored_attributes, true));
        }

        $circuit_open = ApiCache::isCircuitOpen();
        $flag_attributes = $circuit_open ? false : Api::getUserSettingsFlags();

        if (!is_array($flag_attributes)) {
            if (!$circuit_open) {
                ApiCache::recordFailure();
            }

            if ($stored_attributes !== '') {
                \Configuration::updateValue('COMFINO_REMOTE_FLAG_ATTRIBUTES', '');
            }

            \Configuration::updateGlobalValue(
                self::REMOTE_FLAG_ATTRIBUTES_EXPIRES_AT,
                time() + self::REMOTE_FLAG_ATTRIBUTES_FAILURE_TTL
            );

            return [];
        }

        ApiCache::recordSuccess();

        $ttl = (int) Api::getLastResponseHeader('Comfino-Cache-TTL', '0');

        if ($ttl <= 0) {
            $ttl = Api::isCacheInvalidateUrlRegistered()
                ? self::REMOTE_FLAG_ATTRIBUTES_MAX_TTL
                : self::REMOTE_FLAG_ATTRIBUTES_UNREGISTERED_TTL;
        }

        $flag_attributes = self::sanitizeRemoteFlagAttributes($flag_attributes);
        $encoded_attributes = count($flag_attributes) ? (string) json_encode($flag_attributes) : '';

        if ($encoded_attributes !== $stored_attributes) {
            \Configuration::updateValue('COMFINO_REMOTE_FLAG_ATTRIBUTES', $encoded_attributes);
        }

        \Configuration::updateGlobalValue(
            self::REMOTE_FLAG_ATTRIBUTES_EXPIRES_AT,
            time() + min($ttl, self::REMOTE_FLAG_ATTRIBUTES_MAX_TTL)
        );

        if (!count($this->getRemoteFlags())) {
            /* The name list follows the Comfino-Flags header of the next error logging token claim, up to a day away -
               seed it from the attributes in the meantime. PROMO is not a flag name. */
            $seeded_flags = self::normalizeRemoteFlags(array_diff(array_keys($flag_attributes), ['PROMO']));

            if (count($seeded_flags)) {
                \Configuration::updateValue('COMFINO_REMOTE_FLAGS', implode(',', $seeded_flags));
            }
        }

        return $flag_attributes;
    }

    /**
     * Flag attributes passed to the frontend SDK in the checkout configuration. The SDK reads and validates them,
     * the shop promotion (PROMO) included, so they are passed on as received.
     *
     * @return array
     */
    public function getCheckoutFlagAttributes()
    {
        return $this->getRemoteFlagAttributes();
    }

    /**
     * Keeps the entries keyed by a valid flag name whose value can be encoded as JSON. The values are opaque - no
     * field of any flag is expected or checked.
     *
     * @param mixed $flag_attributes
     *
     * @return array
     */
    public static function sanitizeRemoteFlagAttributes($flag_attributes)
    {
        if (!is_array($flag_attributes)) {
            return [];
        }

        $sanitized_attributes = [];

        foreach ($flag_attributes as $flag_name => $attributes) {
            if (is_string($flag_name) && preg_match(self::REMOTE_FLAG_NAME_PATTERN, $flag_name) === 1
                && json_encode($attributes) !== false
            ) {
                $sanitized_attributes[$flag_name] = $attributes;
            }
        }

        return $sanitized_attributes;
    }

    /**
     * Updates the stored remote flag names from the "Comfino-Flags" header of the error logging token response.
     * The flag attributes are refreshed separately, on expiry or when the backend invalidates them.
     *
     * @param string $flags_header_value
     *
     * @return void
     */
    private function refreshRemoteFlagsIfChanged($flags_header_value)
    {
        $remote_flags = self::normalizeRemoteFlags((string) $flags_header_value);

        if ($remote_flags === $this->getRemoteFlags()) {
            return;
        }

        \Configuration::updateValue('COMFINO_REMOTE_FLAGS', implode(',', $remote_flags));
    }

    /**
     * Builds the product page widget configuration consumed by the CDN widget bridge script.
     *
     * Only keys the SDK knows are emitted, and null values are dropped so omitted options fall back to the
     * SDK defaults instead of overriding them with empty values.
     *
     * @param int|null $product_id
     *
     * @return array
     *
     * @throws \PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    public function getWidgetConfig($product_id = null)
    {
        $settings = $this->getConfigurationValues('widget_settings');
        $product_data = $this->getProductData($product_id);
        $widget_key = (string) $settings['COMFINO_WIDGET_KEY'];

        $offer_types = array_values(array_filter(
            array_map('trim', explode(',', (string) $settings['COMFINO_WIDGET_OFFER_TYPES'])),
            static function ($offer_type) { return $offer_type !== ''; }
        ));

        $config = [
            'sdkScriptUrl' => Api::getSdkScriptUrl(),
            'environment' => Api::isSandboxMode() ? 'sandbox' : 'production',
            'widgetKey' => $widget_key !== '' ? $widget_key : null,
            'trackingConsent' => (bool) $this->getConfigurationValue('COMFINO_PAYWALL_TRACKING_CONSENT'),
            'consentControl' => $this->isConsentControlEnabled(),
            'trackId' => Api::getTrackId(),
            'loggingToken' => PaywallAuthTokenGenerator::generateLoggingToken(
                $widget_key,
                $this->getErrorLoggingAccessToken()
            ),
            'widgetTargetSelector' => $settings['COMFINO_WIDGET_TARGET_SELECTOR'],
            'priceSelector' => $settings['COMFINO_WIDGET_PRICE_SELECTOR'],
            'priceObserverSelector' => $settings['COMFINO_WIDGET_PRICE_OBSERVER_SELECTOR'] ?: null,
            'priceObserverLevel' => (int) $settings['COMFINO_WIDGET_PRICE_OBSERVER_LEVEL'],
            'embedMethod' => $settings['COMFINO_WIDGET_EMBED_METHOD'],
            'widgetType' => $settings['COMFINO_WIDGET_TYPE'],
            'offerTypes' => count($offer_types) ? $offer_types : null,
            'showProviderLogos' => (bool) $settings['COMFINO_WIDGET_SHOW_PROVIDER_LOGOS'],
            'hasPriceInput' => false,
            /* Re-validated on read as well, so a value stored before the write-side check was introduced
               cannot reach the customer's browser. */
            'bannerCssUrl' => self::sanitizeAssetUrl($settings['COMFINO_WIDGET_CUSTOM_BANNER_CSS_URL']) ?: null,
            'calculatorCssUrl' => self::sanitizeAssetUrl(
                $settings['COMFINO_WIDGET_CUSTOM_CALCULATOR_CSS_URL']
            ) ?: null,
            'price' => $product_data['price'],
            'productId' => $product_data['product_id'],
            'availableProductTypes' => $product_data['available_product_types'],
            'productCartDetails' => $product_data['product_cart_details'],
            'language' => \Context::getContext()->language->iso_code,
            'currency' => \Context::getContext()->currency->iso_code,
            'shopEnvironment' => ShopEnvironmentReporter::getFrontendEnvironment(['type' => 'product']),
        ];

        return array_filter(
            $config,
            static function ($value) { return $value !== null; }
        );
    }

    /**
     * Whether the ComfinoPay SDK shows customers its statistics consent checkbox next to the widget and the payment
     * method. Only together with the shopper journey statistics; the checkbox, its text and the stored decision belong
     * to the SDK.
     *
     * @return bool
     */
    public function isConsentControlEnabled()
    {
        return (bool) $this->getConfigurationValue('COMFINO_PAYWALL_TRACKING_CONSENT') &&
            (bool) $this->getConfigurationValue('COMFINO_TRACKING_CONSENT_CONTROL');
    }

    /**
     * Renders the JSON configuration block read by the widget bridge script loaded from the SDK CDN.
     *
     * The JSON is encoded defensively so no admin-controlled value (selectors, product names) can terminate
     * the script tag or smuggle entity references into the page.
     *
     * @param int|null $product_id
     *
     * @return string
     */
    public function renderWidgetConfigElement($product_id = null)
    {
        try {
            $config = $this->getWidgetConfig($product_id);
        } catch (\Exception $e) {
            return '';
        }

        $json = json_encode(
            $config,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
        );

        if ($json === false) {
            return '';
        }

        return '<script type="application/json" id="comfino-widget-config">' . $json . '</script>';
    }

    /**
     * @return array
     */
    public function getWidgetTypes()
    {
        $widget_types = Api::getWidgetTypes();

        if ($widget_types !== false) {
            $widget_types_list = [];

            foreach ($widget_types as $widget_type_code => $widget_type_name) {
                $widget_types_list[] = ['key' => $widget_type_code, 'name' => $widget_type_name];
            }
        } else {
            $widget_types_list = [
                ['key' => 'standard', 'name' => 'Widget standardowy'],
            ];
        }

        return $widget_types_list;
    }

    /**
     * @param string $list_type
     * @param bool $use_public_names When true, returns customer-facing names for the frontend SDK instead
     *                               of the admin-facing names used in the plugin's own settings UI.
     *
     * @return array
     */
    public function getOfferTypes($list_type = 'sale_settings', $use_public_names = false)
    {
        if ($list_type === 'sale_settings') {
            $list_type = 'paywall';
        } else {
            $list_type = 'widget';
        }

        $product_types = Api::getProductTypes($list_type, $use_public_names);

        if ($product_types !== false) {
            $offer_types = [];

            foreach ($product_types as $product_type_code => $product_type_name) {
                $offer_types[] = ['key' => $product_type_code, 'name' => $product_type_name];
            }
        } else {
            $offer_types = [
                [
                    'key' => Api::INSTALLMENTS_ZERO_PERCENT,
                    'name' => $this->module->l('Zero percent installments'),
                ],
                [
                    'key' => Api::CONVENIENT_INSTALLMENTS,
                    'name' => $this->module->l('Convenient installments'),
                ],
                ['key' => Api::PAY_LATER, 'name' => $this->module->l('Pay later')],
            ];
        }

        return $offer_types;
    }

    /**
     * @return string[]
     */
    public function getCheckoutProductTypes()
    {
        $product_types = explode(',', (string) $this->getConfigurationValue('COMFINO_CHECKOUT_PRODUCT_TYPES'));

        return array_values(array_filter(array_map('trim', $product_types), static function ($product_type) {
            return $product_type !== '';
        }));
    }

    /**
     * Returns the checkout payment method item label: either the merchant's custom text
     * (COMFINO_PAYMENT_TEXT) when COMFINO_PAYMENT_TEXT_ENABLED is on, or the display names of the selected
     * financial product types (COMFINO_CHECKOUT_PRODUCT_TYPES, at most 2) joined into a single label.
     *
     * @return string|null
     */
    public function getPaymentMethodLabel()
    {
        if ($this->getConfigurationValue('COMFINO_PAYMENT_TEXT_ENABLED')) {
            $text = (string) $this->getConfigurationValue('COMFINO_PAYMENT_TEXT');

            return $text !== '' ? $text : null;
        }

        $selected_product_types = $this->getCheckoutProductTypes();

        if (empty($selected_product_types) || !is_array($product_type_names = Api::getProductTypes('paywall', true))) {
            return null;
        }

        $labels = [];

        foreach ($selected_product_types as $product_type_code) {
            if (isset($product_type_names[$product_type_code])) {
                $labels[] = $product_type_names[$product_type_code];
            }
        }

        return $labels ? implode(' | ', $labels) : null;
    }

    /**
     * @return array
     */
    public function getProductCategoryFilters()
    {
        $categories = [];
        $categories_str = $this->getConfigurationValue('COMFINO_PRODUCT_CATEGORY_FILTERS');

        if (!empty($categories_str)) {
            $categories = json_decode($categories_str, true);
        }

        return $categories;
    }

    /**
     * @return string[] [['prodTypeCode' => 'prodTypeName'], ...]
     */
    public function getCatFilterAvailProdTypes(array $prod_types)
    {
        $prod_types_assoc = [];
        $cat_filter_avail_prod_types = [];

        foreach ($prod_types as $prod_type) {
            $prod_types_assoc[$prod_type['key']] = $prod_type['name'];
        }

        foreach (explode(',', $this->getConfigurationValue('COMFINO_CAT_FILTER_AVAIL_PROD_TYPES')) as $prod_type) {
            $cat_filter_avail_prod_types[strtoupper(trim($prod_type))] = null;
        }

        if (empty($avail_prod_types = array_intersect_key($prod_types_assoc, $cat_filter_avail_prod_types))) {
            $avail_prod_types = $prod_types_assoc;
        }

        return $avail_prod_types;
    }

    /**
     * @return string[]
     */
    public function getAllProductCategories()
    {
        static $categories = null;

        $language = \Context::getContext()->language->iso_code;

        if ($categories === null || !isset($categories[$language])) {
            if ($categories === null) {
                $categories = [];
            } else {
                $categories[$language] = [];
            }

            foreach (\Category::getSimpleCategories(\Context::getContext()->language->id) as $category) {
                $categories[$language][$category['id_category']] = $category['name'];
            }
        }

        return $categories[$language];
    }

    /**
     * @return CategoryTree
     */
    public function getCategoriesTree()
    {
        /** @var CategoryTree $categories_tree */
        static $categories_tree = null;

        if ($categories_tree === null) {
            $categories_tree = new CategoryTree(new BuildStrategy());
        }

        return $categories_tree;
    }

    /**
     * @param string $product_type Financial product type (offer type)
     * @param array $products Products in the cart
     *
     * @return bool
     */
    public function isFinancialProductAvailable($product_type, array $products)
    {
        static $product_category_filters = null;
        static $cat_filter_avail_prod_types = null;

        if ($cat_filter_avail_prod_types === null) {
            $cat_filter_avail_prod_types = array_keys($this->getCatFilterAvailProdTypes($this->getOfferTypes()));
        }

        if (!in_array($product_type, $cat_filter_avail_prod_types, true)) {
            return true;
        }

        if ($product_category_filters === null) {
            $product_category_filters = $this->getProductCategoryFilters();
        }

        if (isset($product_category_filters[$product_type]) && count($product_category_filters[$product_type])) {
            $excluded_cat_ids = $product_category_filters[$product_type];
            $available_cat_ids = array_diff(array_keys($this->getAllProductCategories()), $excluded_cat_ids);

            $parent_categories = [];

            foreach ($products as $product) {
                $category_id = (int) $product['id_category_default'];

                if (in_array($category_id, $excluded_cat_ids, true)) {
                    foreach (array_diff($available_cat_ids, [$category_id]) as $cat_id) {
                        if (!isset($parent_categories[$cat_id])) {
                            $parent_categories[$cat_id] = [];

                            if (is_array($cat_parents = (new \Category($cat_id))->getParentsCategories())) {
                                foreach ($cat_parents as $category) {
                                    if ($category['id_category'] !== $cat_id) {
                                        $parent_categories[$cat_id][] = $category['id_category'];
                                    }
                                }
                            }
                        }

                        if (in_array($category_id, $parent_categories[$cat_id], true)) {
                            continue 2;
                        }
                    }

                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Product type codes for a list type, or an empty array when the list cannot be obtained. Callers must not
     * pass the raw `Api::getProductTypes()` result to `array_keys()` - it returns false on failure.
     *
     * @param string $list_type
     *
     * @return string[]
     */
    private static function productTypeCodes($list_type)
    {
        $product_types = Api::getProductTypes($list_type);

        return is_array($product_types) ? array_keys($product_types) : [];
    }

    /**
     * @param string $list_type
     * @param Cart $cart
     * @param bool $return_only_array
     *
     * @return string[]|null
     */
    public function getAllowedProductTypes($list_type, Cart $cart, $return_only_array = false)
    {
        $product_types = Api::getProductTypes($list_type);

        if (!is_array($product_types)) {
            /* The list of financial products is unavailable - report an empty allowlist so callers withdraw the
               payment method or the widget instead of filtering against nothing. */
            return [];
        }

        $available_product_types = array_keys($product_types);
        $category_filter = new CategoryFilter($this->getCategoriesTree());

        $allowed_product_types = [];
        $excluded_category_ids_by_product_type = $this->getProductCategoryFilters();

        foreach ($available_product_types as $product_type) {
            if (array_key_exists($product_type, $excluded_category_ids_by_product_type)) {
                if ($category_filter->isCartValid($cart, $excluded_category_ids_by_product_type[$product_type])) {
                    $allowed_product_types[] = $product_type;
                }
            } else {
                $allowed_product_types[] = $product_type;
            }
        }

        if ($return_only_array) {
            return $allowed_product_types;
        }

        return count($available_product_types) !== count($allowed_product_types) ? $allowed_product_types : null;
    }

    /**
     * @return array
     *
     * @throws \PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    private function getProductData($product_id)
    {
        $price = null;
        $product_cart_details = null;

        if ($product_id !== null) {
            $product = new \Product($product_id);

            if (!\Validate::isLoadedObject($product)) {
                $available_product_types = self::productTypeCodes('widget');
            } else {
                $shop_cart = OrderManager::getShopCartFromProduct($product);

                // The SDK expects the price in the smallest currency unit (grosze), not as a formatted amount.
                $price = (int) round(
                    (new Tools(\Context::getContext()))->getFormattedPrice($product->getPrice()) * 100
                );
                $available_product_types = $this->getAllowedProductTypes('widget', $shop_cart, true);
                $product_cart_details = $shop_cart->getAsArray();
            }
        } else {
            $available_product_types = self::productTypeCodes('widget');
        }

        return [
            'product_id' => $product_id !== null ? (int) $product_id : null,
            'price' => $price,
            'available_product_types' => $available_product_types,
            'product_cart_details' => $product_cart_details,
        ];
    }
}
