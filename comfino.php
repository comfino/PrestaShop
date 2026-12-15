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
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once _PS_MODULE_DIR_ . 'comfino/src/Api.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ApiCache.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/AuditLogger.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ErrorLogger.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/AmountCheck.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ConfigManager.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/LoanSelection.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/OrderRecord.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/OrderManager.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/PaywallAuthTokenGenerator.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/PaywallCartSerializer.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ShopEnvironmentReporter.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/StatusApplicationContext.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/Tools.php';
require_once _PS_MODULE_DIR_ . 'comfino/models/OrdersList.php';

if (!defined('COMFINO_PS_17')) {
    define('COMFINO_PS_17', version_compare(_PS_VERSION_, '1.7', '>='), false);
}

if (!defined('COMFINO_VERSION')) {
    define('COMFINO_VERSION', '3.6.3');
}

if (!defined('COMFINO_BUILD_TS')) {
    define('COMFINO_BUILD_TS', 1797326234);
}

class Comfino extends PaymentModule
{
    const ERROR_LOG_NUM_LINES = 100;

    // Configuration options holding API keys
    const API_KEY_OPTIONS = ['COMFINO_API_KEY', 'COMFINO_SANDBOX_API_KEY'];

    const COMFINO_SUPPORT_EMAIL = 'pomoc@comfino.pl';
    const COMFINO_SUPPORT_PHONE = '887-106-027';

    public function __construct()
    {
        $this->name = 'comfino';
        $this->tab = 'payments_gateways';
        $this->version = '3.6.3';
        $this->author = 'ComfinoPay';
        $this->module_key = '3d3e14c65281e816da083e34491d5a7f';

        $this->bootstrap = true;
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.6', 'max' => _PS_VERSION_];

        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        $this->controllers = [
            'payment', 'notify', 'error', 'configuration', 'availableoffertypes', 'cacheinvalidate', 'paywalltoken',
        ];

        parent::__construct();

        $this->displayName = $this->l('ComfinoPay payments');
        $this->confirmUninstall = $this->l('Are you sure to uninstall ComfinoPay payments?');

        $this->description = $this->l(
            'ComfinoPay is an innovative payment method for customers of e-commerce stores! ' .
            'These are installment payments, deferred (buy now, pay later) and corporate ' .
            'payments available on one platform with the help of quick integration. Grow your business with ComfinoPay!'
        );
    }

    /**
     * @return bool
     */
    public function install()
    {
        Comfino\ErrorLogger::init();

        if (!parent::install()) {
            return false;
        }

        include 'sql/install.php';

        $config_manager = new Comfino\ConfigManager($this);
        $config_manager->initConfigurationValues();
        $config_manager->addCustomOrderStatuses();

        // Every order placed from now on has its sent amount recorded, so a missing record counts as a mismatch.
        Configuration::updateGlobalValue(Comfino\AmountCheck::OPTION_SINCE, time());

        if (!COMFINO_PS_17) {
            $this->registerHook('payment');
            $this->registerHook('displayPaymentEU');
        }

        $this->registerHook('paymentOptions');
        $this->registerHook('paymentReturn');
        $this->registerHook('displayBackofficeComfinoForm');
        $this->registerHook('actionOrderStatusPostUpdate');
        $this->registerHook('actionValidateCustomerAddressForm');
        $this->registerHook('header');
        $this->registerHook('actionAdminControllerSetMedia');

        return true;
    }

    /**
     * @return bool
     */
    public function uninstall()
    {
        include 'sql/uninstall.php';

        if (parent::uninstall()) {
            Comfino\Api::init($this);

            $this->deleteConfigurationValues();

            if (!COMFINO_PS_17) {
                $this->unregisterHook('payment');
                $this->unregisterHook('displayPaymentEU');
            }

            $this->unregisterHook('paymentOptions');
            $this->unregisterHook('paymentReturn');
            $this->unregisterHook('displayBackofficeComfinoForm');
            $this->unregisterHook('actionOrderStatusPostUpdate');
            $this->unregisterHook('actionValidateCustomerAddressForm');
            $this->unregisterHook('header');
            $this->unregisterHook('actionAdminControllerSetMedia');

            Comfino\Api::notifyPluginRemoval();

            return true;
        }

        return false;
    }

    /**
     * @param Cart $cart
     *
     * @return bool
     */
    public function checkCurrency($cart)
    {
        $currency_order = new Currency($cart->id_currency);
        $currencies_module = $this->getCurrency($cart->id_currency);

        if (is_array($currencies_module)) {
            foreach ($currencies_module as $currency_module) {
                if ($currency_order->id == $currency_module['id_currency']) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @return string
     */
    public function getContent()
    {
        Comfino\ErrorLogger::init();
        Comfino\Api::init($this);

        $config_manager = new Comfino\ConfigManager($this);

        $active_tab = 'payment_settings';
        $output = [];
        $output_type = 'success';

        if (Tools::isSubmit('submit_configuration')) {
            $active_tab = Tools::getValue('active_tab');
            $widget_key_error = false;
            $widget_key = '';

            $error_empty_msg = $this->l('Field "%s" can not be empty.');
            $error_numeric_format_msg = $this->l('Field "%s" has wrong numeric format.');

            $configuration_options = [];

            foreach (Comfino\ConfigManager::COMFINO_SETTINGS_OPTIONS[$active_tab] as $option_name) {
                if ($option_name === 'COMFINO_WIDGET_KEY') {
                    continue;
                }

                $configuration_options[$option_name] = Tools::getValue($option_name);
            }

            $submitted_api_keys = [];
            $api_key_verified = false;

            foreach (self::API_KEY_OPTIONS as $option_name) {
                if (!array_key_exists($option_name, $configuration_options)) {
                    continue;
                }

                $configuration_options[$option_name] = trim((string) $configuration_options[$option_name]);

                if ($configuration_options[$option_name] !== '') {
                    $submitted_api_keys[] = $option_name;
                } elseif ($option_name === 'COMFINO_SANDBOX_API_KEY' && Tools::getValue('COMFINO_SANDBOX_API_KEY_REMOVE_on')) {
                    // The sandbox key may be removed explicitly - the production key can only be replaced.
                    $configuration_options[$option_name] = '';
                } else {
                    // Key fields are never pre-filled, so an empty field means "keep the saved key".
                    $configuration_options[$option_name] = (string) $config_manager->getConfigurationValue($option_name);
                }
            }

            if ($active_tab === 'payment_settings') {
                $checkout_product_types = [];

                foreach ($config_manager->getOfferTypes('sale_settings') as $offer_type) {
                    if (Tools::getValue('COMFINO_CHECKOUT_PRODUCT_TYPES_' . $offer_type['key'])) {
                        $checkout_product_types[] = $offer_type['key'];
                    }
                }

                // At most two financial product types can be displayed on the payment method list item.
                $configuration_options['COMFINO_CHECKOUT_PRODUCT_TYPES'] = implode(
                    ',',
                    array_slice($checkout_product_types, 0, 2)
                );

                if (!Tools::getValue('COMFINO_PAYMENT_TEXT_ENABLED')) {
                    /* The text field is disabled client-side when the toggle is off, so it's absent
                      from the submitted form - keep the previously saved value instead of wiping it. */
                    $configuration_options['COMFINO_PAYMENT_TEXT'] = $config_manager->getConfigurationValue(
                        'COMFINO_PAYMENT_TEXT'
                    );
                }
            }

            switch ($active_tab) {
                case 'payment_settings':
                case 'developer_settings':
                    if ($active_tab === 'payment_settings') {
                        $is_sandbox_mode = (bool) $config_manager->getConfigurationValue('COMFINO_IS_SANDBOX');

                        $api_host = $is_sandbox_mode
                            ? Comfino\Api::getApiHost(Comfino\Api::COMFINO_SANDBOX_HOST)
                            : Comfino\Api::getApiHost(Comfino\Api::COMFINO_PRODUCTION_HOST);

                        $api_key = $is_sandbox_mode
                            ? $config_manager->getConfigurationValue('COMFINO_SANDBOX_API_KEY')
                            : $configuration_options['COMFINO_API_KEY'];

                        if (Tools::isEmpty($configuration_options['COMFINO_API_KEY'])) {
                            $output[] = sprintf($error_empty_msg, $this->l('Production environment API key'));
                        }
                        if (Tools::getValue('COMFINO_PAYMENT_TEXT_ENABLED')
                            && Tools::isEmpty(Tools::getValue('COMFINO_PAYMENT_TEXT'))
                        ) {
                            $output[] = sprintf($error_empty_msg, $this->l('Payment text'));
                        }
                        if (Tools::isEmpty(Tools::getValue('COMFINO_MINIMAL_CART_AMOUNT'))) {
                            $output[] = sprintf($error_empty_msg, $this->l('Minimal amount in cart'));
                        } elseif (!is_numeric(Tools::getValue('COMFINO_MINIMAL_CART_AMOUNT'))) {
                            $output[] = sprintf($error_numeric_format_msg, $this->l('Minimal amount in cart'));
                        }
                    } else {
                        $is_sandbox_mode = (bool) Tools::getValue('COMFINO_IS_SANDBOX');

                        if (Tools::getIsset('COMFINO_DEV_ENV_VARS')) {
                            /* Persist and apply immediately, so the API key validation below (same request)
                               already honors it instead of requiring a second save to take effect. */
                            $configuration_options['COMFINO_DEV_ENV_VARS'] = (bool) Tools::getValue(
                                'COMFINO_DEV_ENV_VARS'
                            );
                            $config_manager->setConfigurationValue(
                                'COMFINO_DEV_ENV_VARS',
                                $configuration_options['COMFINO_DEV_ENV_VARS']
                            );
                            Comfino\Api::setUseDevEnvVars(
                                getenv('COMFINO_DEV_ENV') === 'TRUE' && $configuration_options['COMFINO_DEV_ENV_VARS']
                            );
                        }

                        $api_host = $is_sandbox_mode
                            ? Comfino\Api::getApiHost(Comfino\Api::COMFINO_SANDBOX_HOST)
                            : Comfino\Api::getApiHost(Comfino\Api::COMFINO_PRODUCTION_HOST);

                        $api_key = $is_sandbox_mode
                            ? $configuration_options['COMFINO_SANDBOX_API_KEY']
                            : $config_manager->getConfigurationValue('COMFINO_API_KEY');
                    }

                    if (!empty($api_key) && !count($output)) {
                        // Update widget key.
                        Comfino\Api::setSandboxMode($is_sandbox_mode);
                        Comfino\Api::setApiHost($api_host);
                        Comfino\Api::setApiKey($api_key);

                        if (!Comfino\Api::isApiKeyValid()) {
                            $output[] = $this->l('API key is not valid.');
                        } else {
                            $api_key_verified = count($submitted_api_keys) > 0;

                            $widget_key = Comfino\Api::getWidgetKey();

                            if ($widget_key === false) {
                                $output = array_merge($output, Comfino\Api::getLastErrors());
                                $output_type = 'warning';
                                $widget_key_error = true;
                                $widget_key = '';
                            }
                        }
                    }

                    break;

                case 'sale_settings':
                    $categories_tree = $config_manager->getCategoriesTree();
                    $product_categories = array_keys($config_manager->getAllProductCategories());
                    $product_category_filters = [];

                    foreach (Tools::getValue('product_categories') as $product_type => $category_ids) {
                        $node_ids = [];

                        foreach (explode(',', $category_ids) as $category_id) {
                            if (($category_node = $categories_tree->getNodeById((int) $category_id)) !== null
                                && count($path_nodes = $category_node->getPathToRoot()) > 0
                            ) {
                                $node_ids[] = $categories_tree->getPathNodeIds($path_nodes);
                            }
                        }

                        if (count($node_ids) > 0) {
                            $product_category_filters[$product_type] = array_values(array_diff(
                                $product_categories,
                                ...$node_ids
                            ));
                        } else {
                            $product_category_filters[$product_type] = $product_categories;
                        }
                    }

                    $configuration_options['COMFINO_PRODUCT_CATEGORY_FILTERS'] = json_encode($product_category_filters);
                    break;

                case 'widget_settings':
                    if (!is_numeric(Tools::getValue('COMFINO_WIDGET_PRICE_OBSERVER_LEVEL'))) {
                        $output[] = sprintf(
                            $error_numeric_format_msg,
                            $this->l('Price change detection - container hierarchy level')
                        );
                    }

                    if (!count($output)) {
                        $is_sandbox_mode = (bool) $config_manager->getConfigurationValue('COMFINO_IS_SANDBOX');

                        $api_host = $is_sandbox_mode
                            ? Comfino\Api::getApiHost(Comfino\Api::COMFINO_SANDBOX_HOST)
                            : Comfino\Api::getApiHost(Comfino\Api::COMFINO_PRODUCTION_HOST);

                        $api_key = $is_sandbox_mode
                            ? $config_manager->getConfigurationValue('COMFINO_SANDBOX_API_KEY')
                            : $config_manager->getConfigurationValue('COMFINO_API_KEY');

                        if (!empty($api_key)) {
                            // Update widget key.
                            Comfino\Api::setSandboxMode($is_sandbox_mode);
                            Comfino\Api::setApiHost($api_host);
                            Comfino\Api::setApiKey($api_key);

                            if (!Comfino\Api::isApiKeyValid()) {
                                $output[] = $this->l('API key is not valid.');
                            } else {
                                $widget_key = Comfino\Api::getWidgetKey();

                                if ($widget_key === false) {
                                    $output = array_merge($output, Comfino\Api::getLastErrors());
                                    $output_type = 'warning';
                                    $widget_key_error = true;
                                    $widget_key = '';
                                }
                            }
                        }
                    }

                    $configuration_options['COMFINO_WIDGET_KEY'] = $widget_key;
                    break;
            }

            if (!$widget_key_error && count($output)) {
                $output_type = 'warning';
                $output[] = $this->l('Settings not updated.');
            } else {
                $credentials_changed = self::credentialsChanged($config_manager, $configuration_options);

                // Update plugin configuration.
                $config_manager->updateConfiguration(
                    $configuration_options,
                    false,
                    Comfino\AuditLogger::ACTOR_ADMIN
                );

                if ($credentials_changed) {
                    /* Cached API responses belong to the previous key/environment - drop them and close the circuit
                       breaker so the new credentials are tried immediately. */
                    Comfino\ApiCache::clear();
                    // The flag attributes (the shop promotion) belong to the previous account as well.
                    Configuration::updateGlobalValue(Comfino\ConfigManager::REMOTE_FLAG_ATTRIBUTES_EXPIRES_AT, 0);
                }

                /* Fire-and-forget environment report - diagnostics only, never allowed to affect the save. */
                Comfino\ShopEnvironmentReporter::report();

                $output[] = $this->l('Settings updated.');

                if ($api_key_verified) {
                    $output[] = $this->l('API key verified.');
                }
            }
        }

        $this->context->smarty->assign([
            'active_tab' => $active_tab,
            'output' => $output,
            'output_type' => $output_type,
            'logo_url' => Comfino\Api::getLogoUrl(),
            'support_email_address' => self::COMFINO_SUPPORT_EMAIL,
            'support_email_subject' => sprintf(
                $this->l('PrestaShop %s ComfinoPay %s - question'),
                _PS_VERSION_, COMFINO_VERSION
            ),
            'support_email_body' => sprintf(
                'PrestaShop %s ComfinoPay %s, PHP %s',
                _PS_VERSION_, COMFINO_VERSION, PHP_VERSION
            ),
            'contact_msg1' => $this->l('Do you want to ask about something? Write to us at'),
            'contact_msg2' => sprintf(
                $this->l(
                    'or contact us by phone. We are waiting on the number: %s. We will answer all your questions!'
                ),
                self::COMFINO_SUPPORT_PHONE
            ),
            'plugin_version' => $this->version,
        ]);

        return $this->display(__FILE__, 'views/templates/admin/configuration.tpl');
    }

    /**
     * PrestaShop 1.6.* compatibility.
     *
     * @param $params
     *
     * @return string|void
     *
     * @throws \PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    public function hookPayment($params)
    {
        Comfino\Api::pinCheckoutTrackId();

        $product_types_filter = $this->getPaymentProductTypesFilter($params['cart']);

        if ($product_types_filter === false) {
            return;
        }

        $config_manager = new Comfino\ConfigManager($this);

        return $this->preparePaywallIframe(
            (int) ($this->context->cart->getOrderTotal() * 100),
            $product_types_filter,
            $config_manager->getConfigurationValue('COMFINO_WIDGET_KEY')
        );
    }

    /**
     * PrestaShop 1.7.* compatibility.
     *
     * @param array $params
     *
     * @return \PrestaShop\PrestaShop\Core\Payment\PaymentOption[]|void
     *
     * @throws \PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    public function hookPaymentOptions($params)
    {
        Comfino\Api::pinCheckoutTrackId();

        $product_types_filter = $this->getPaymentProductTypesFilter($params['cart']);

        if ($product_types_filter === false) {
            return;
        }

        $config_manager = new Comfino\ConfigManager($this);

        $comfino_payment_option = new \PrestaShop\PrestaShop\Core\Payment\PaymentOption();
        $comfino_payment_option->setModuleName($this->name)
            ->setAction($this->context->link->getModuleLink($this->name, 'payment', [], true))
            ->setCallToActionText($config_manager->getPaymentMethodLabel() ?: $this->displayName)
            ->setLogo(Comfino\Api::getDefaultLogoUrl())
            /* On order placement PrestaShop submits only the form it builds from these inputs - the markup
               passed to setAdditionalInformation() (the paywall container) is display-only and never
               submitted. The SDK keeps these inputs in sync with the offer selected in the paywall, matching
               them by name, so without them the selected loan parameters never reach the payment controller. */
            ->setInputs([
                ['type' => 'hidden', 'name' => 'comfino_loan_type', 'value' => ''],
                ['type' => 'hidden', 'name' => 'comfino_loan_term', 'value' => ''],
                ['type' => 'hidden', 'name' => 'comfino_promo_code', 'value' => ''],
                // Set by the emergency script when the payment window cannot be loaded.
                ['type' => 'hidden', 'name' => 'comfino_sdk_unavailable', 'value' => ''],
                ['type' => 'hidden', 'name' => 'comfino_sdk_failure_reason', 'value' => ''],
            ])
            ->setAdditionalInformation(
                $this->preparePaywallIframe(
                    (int) ($this->context->cart->getOrderTotal() * 100),
                    $product_types_filter,
                    $config_manager->getConfigurationValue('COMFINO_WIDGET_KEY')
                )
            );

        return [$comfino_payment_option];
    }

    /**
     * Tells whether the ComfinoPay payment is offered for the cart: the same checks as the payment hooks, so a paywall
     * token is never issued where the payment window would not be rendered.
     *
     * @param Cart $cart
     *
     * @return bool
     */
    public function isPaymentAvailable($cart)
    {
        return $this->getPaymentProductTypesFilter($cart) !== false;
    }

    /**
     * @param array $params
     *
     * @return string
     *
     * @throws \PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    public function hookPaymentReturn($params)
    {
        if (!$this->active) {
            return '';
        }

        Comfino\ErrorLogger::init();

        $config_manager = new Comfino\ConfigManager($this);

        if (COMFINO_PS_17) {
            $state = $params['order']->getCurrentState();
            $rest_to_paid = $params['order']->getOrdersTotalPaid() - $params['order']->getTotalPaid();

            if (in_array($state, [
                $config_manager->getConfigurationValue('COMFINO_CREATED'),
                $config_manager->getConfigurationValue('PS_OS_OUTOFSTOCK'),
                $config_manager->getConfigurationValue('PS_OS_OUTOFSTOCK_UNPAID'),
            ], true)) {
                $this->smarty->assign(
                    [
                        'total_to_pay' => (new Comfino\Tools($this->context))->formatPrice(
                            $rest_to_paid,
                            $params['order']->id_currency
                        ),
                        'shop_name' => $this->context->shop->name,
                        'status' => 'ok',
                        'id_order' => $params['order']->id,
                    ]
                );

                if (isset($params['order']->reference) && !empty($params['order']->reference)) {
                    $this->smarty->assign('reference', $params['order']->reference);
                }
            } else {
                $this->smarty->assign('status', 'failed');
            }

            return $this->fetch('module:comfino/views/templates/hook/payment_return.tpl');
        }

        return '';
    }

    /**
     * @param array $params
     *
     * @return string
     */
    public function hookDisplayBackofficeComfinoForm($params)
    {
        return $this->displayForm($params);
    }

    /**
     * @param array $params
     *
     * @return void
     */
    public function hookActionOrderStatusPostUpdate($params)
    {
        $order = new Order($params['id_order']);

        if ($order->module !== $this->name) {
            // Process orders paid by ComfinoPay only.
            return;
        }

        /** @var OrderState $new_order_state */
        $new_order_state = $params['newOrderStatus'];

        $new_order_state_id = (int) $new_order_state->id;
        $canceled_order_state_id = (int) (new Comfino\ConfigManager($this))->getConfigurationValue('PS_OS_CANCELED');

        if ($new_order_state_id !== $canceled_order_state_id) {
            return;
        }

        $order_id = (int) $order->id;

        /* A failing guard read must never break the employee's status change; the cancel request is sent anyway
           (a missed cancellation leaves the application open at ComfinoPay). */
        try {
            $guard_result = $this->checkCancellationGuards($order_id, $new_order_state_id, $canceled_order_state_id);
        } catch (Exception $e) {
            $guard_result = null;

            Comfino\ErrorLogger::logError('Order cancellation', "Order #$order_id: guard check failed: {$e->getMessage()}");
        } catch (Throwable $e) {
            $guard_result = null;

            Comfino\ErrorLogger::logError('Order cancellation', "Order #$order_id: guard check failed: {$e->getMessage()}");
        }

        if (is_array($guard_result)) {
            if ($guard_result[0] !== '') {
                Comfino\ErrorLogger::logError('Order cancellation', $guard_result[0]);

                return;
            }

            $state_transition = $guard_result[1];
        } else {
            $state_transition = "? -> $new_order_state_id";
        }

        /* A slow or failing API must never break the employee's status change - Api::cancelOrder() reports its own
           errors, anything unexpected is only logged here. */
        try {
            Comfino\ErrorLogger::init();
            Comfino\Api::init($this);

            $cancel_sent = Comfino\Api::cancelOrder($order_id);
        } catch (Exception $e) {
            $cancel_sent = false;

            Comfino\ErrorLogger::logError('Order cancellation', "Order #$order_id: {$e->getMessage()}");
        } catch (Throwable $e) {
            $cancel_sent = false;

            Comfino\ErrorLogger::logError('Order cancellation', "Order #$order_id: {$e->getMessage()}");
        }

        Comfino\ErrorLogger::logError(
            'Order cancellation',
            "Order #$order_id: cancel request " . ($cancel_sent ? 'sent' : 'failed') . " ($state_transition)."
        );
    }

    /**
     * @param array $params
     *
     * @return string
     */
    public function hookActionValidateCustomerAddressForm($params)
    {
        $vat_number = $params['form']->getField('vat_number');

        if (!empty($vat_number->getValue()) && !$this->isValidTaxId($vat_number->getValue())) {
            $vat_number->addError($this->l('Invalid VAT number.'));

            return '0';
        }

        return '1';
    }

    /**
     * @return string|void
     */
    public function hookHeader()
    {
        if (stripos(get_class($this->context->controller), 'cart') !== false) {
            $controller = 'cart';
        } elseif (empty($controller = $this->context->controller->php_self)) {
            $controller = isset($this->context->controller->name) ? $this->context->controller->name : '';
        }

        if (empty($controller)) {
            return;
        }

        if (!Comfino\Api::hasApiKey()) {
            // Nothing is loaded from ComfinoPay before an API key is entered.
            return;
        }

        if ($controller === 'product') {
            $config_manager = new Comfino\ConfigManager($this);

            // Widget initialization script
            if ($config_manager->getConfigurationValue('COMFINO_WIDGET_ENABLED')) {
                Comfino\ErrorLogger::init();
                Comfino\Api::init($this);

                // Check product category filters.
                $product = $this->context->controller->getProduct();

                if (!Validate::isLoadedObject($product)) {
                    return;
                }

                $allowed_product_types = $config_manager->getAllowedProductTypes(
                    'widget',
                    Comfino\OrderManager::getShopCartFromProduct($product)
                );

                if ($allowed_product_types === []) {
                    // Filters active - all product types disabled.
                    return;
                }

                /* Product page widget: a deferred bridge script served from the SDK CDN reads the JSON config
                   block emitted below and imports the ESM SDK - no widget initialization code is generated. */
                $this->addScriptLink(
                    'comfino-widget',
                    Comfino\Api::getProductWidgetScriptUrl(),
                    'bottom',
                    'defer'
                );

                return $config_manager->renderWidgetConfigElement((int) $product->id);
            }
        } elseif (preg_match('/order|cart|checkout/', $controller)) {
            Comfino\Api::init($this);

            // Local files first: they keep the payment method usable when the ComfinoPay CDN cannot be reached.
            $this->addEmergencyAssets();
            $this->addStyleLink('comfino-item-gate', Comfino\Api::getCheckoutStyleUrl());
        }
    }

    public function hookActionAdminControllerSetMedia($params)
    {
        $this->context->controller->addJS(_MODULE_DIR_ . $this->name . '/views/js/tree.min.js');
        $this->context->controller->addJS(_MODULE_DIR_ . $this->name . '/views/js/payment-settings.js');
    }

    /**
     * Decides whether a cancel request may be sent.
     *
     * @param int $order_id
     * @param int $new_order_state_id
     * @param int $canceled_order_state_id
     *
     * @return array [skip reason ('' when the request may be sent), state transition description]
     */
    private function checkCancellationGuards($order_id, $new_order_state_id, $canceled_order_state_id)
    {
        /* PrestaShop updates orders.current_state before this hook runs, but adds the order_history row after it, so
           the newest history row still holds the state the order is leaving. */
        $previous_order_state_id = OrdersList::getLastHistoryState($order_id);
        $state_transition = "$previous_order_state_id -> $new_order_state_id";

        if ($previous_order_state_id === $canceled_order_state_id) {
            return [
                "Order #$order_id: cancel request not sent, the order was already cancelled ($state_transition).",
                $state_transition,
            ];
        }

        if (Comfino\StatusApplicationContext::isActive()) {
            return [
                "Order #$order_id: cancel request not sent, the state comes from a ComfinoPay notification " .
                "($state_transition).",
                $state_transition,
            ];
        }

        $terminal_order_state_ids = array_map(
            static function ($status_code) { return (int) Configuration::get($status_code); },
            OrdersList::TERMINAL_STATUSES
        );

        if (OrdersList::hasStateInHistory($order_id, $terminal_order_state_ids)) {
            return [
                "Order #$order_id: cancel request not sent, ComfinoPay has already closed the application " .
                "($state_transition).",
                $state_transition,
            ];
        }

        return ['', $state_transition];
    }

    /**
     * @param array $params
     *
     * @return string
     */
    private function displayForm($params)
    {
        $config_tab = isset($params['config_tab']) ? $params['config_tab'] : '';
        $form_name = isset($params['form_name']) ? $params['form_name'] : 'submit_configuration';

        $helper = $this->getHelperForm($form_name);
        $helper->fields_value['active_tab'] = $config_tab;

        $config_manager = new Comfino\ConfigManager($this);

        foreach (Comfino\ConfigManager::COMFINO_SETTINGS_OPTIONS as $options) {
            foreach ($options as $option_name) {
                $helper->fields_value[$option_name] = in_array($option_name, self::API_KEY_OPTIONS, true)
                    ? '' // API keys never reach the page source.
                    : $config_manager->getConfigurationValue($option_name);
            }
        }

        $helper->fields_value['COMFINO_SANDBOX_API_KEY_REMOVE_on'] = false;

        $helper->fields_value['COMFINO_WIDGET_ERRORS_LOG'] = Comfino\ErrorLogger::getErrorLog(self::ERROR_LOG_NUM_LINES);
        $helper->fields_value['COMFINO_CONFIG_AUDIT_LOG'] = Comfino\AuditLogger::getAuditLog(
            self::ERROR_LOG_NUM_LINES
        );

        $selected_checkout_product_types = $config_manager->getCheckoutProductTypes();

        foreach ($config_manager->getOfferTypes('sale_settings') as $offer_type) {
            $helper->fields_value['COMFINO_CHECKOUT_PRODUCT_TYPES_' . $offer_type['key']] = in_array(
                $offer_type['key'],
                $selected_checkout_product_types,
                true
            );
        }

        $messages = [];

        switch ($config_tab) {
            case 'payment_settings':
                if ($config_manager->getConfigurationValue('COMFINO_IS_SANDBOX')) {
                    $messages['warning'] = $this->l('Developer mode is active. You are using test environment.');
                }

                if (!isset($params['offer_types']['payment_settings'])) {
                    $params['offer_types']['payment_settings'] = $config_manager->getOfferTypes('sale_settings');
                }

                break;

            case 'sale_settings':
            case 'widget_settings':
                if (!isset($params['offer_types'][$config_tab])) {
                    $params['offer_types'][$config_tab] = $config_manager->getOfferTypes($config_tab);
                }
                if (!isset($params['widget_types'])) {
                    $params['widget_types'] = $config_manager->getWidgetTypes();
                }

                break;

            case 'plugin_diagnostics':
                $info_messages = [];
                $success_messages = [];
                $warning_messages = [];
                $error_messages = [];

                if (COMFINO_PS_17 && class_exists('\Symfony\Component\HttpKernel\Kernel')) {
                    $info_messages[] = sprintf(
                        'PrestaShop ComfinoPay %s, PrestaShop %s, Symfony %s, PHP %s, web server %s, database %s',
                        COMFINO_VERSION,
                        _PS_VERSION_,
                        \Symfony\Component\HttpKernel\Kernel::VERSION,
                        PHP_VERSION,
                        Comfino\Tools::getServerValue('SERVER_SOFTWARE'),
                        Db::getInstance()->getVersion()
                    );
                } else {
                    $info_messages[] = sprintf(
                        'PrestaShop ComfinoPay %s, PrestaShop %s, PHP %s, web server %s, database %s',
                        COMFINO_VERSION,
                        _PS_VERSION_,
                        PHP_VERSION,
                        Comfino\Tools::getServerValue('SERVER_SOFTWARE'),
                        Db::getInstance()->getVersion()
                    );
                }

                $info_messages[] = sprintf('<b>ComfinoPay API host:</b> %s', Comfino\Api::getApiHost());
                $info_messages[] = sprintf(
                    '<b>Plugin build time:</b> %s UTC',
                    gmdate('Y-m-d H:i:s', COMFINO_BUILD_TS)
                );
                $info_messages[] = sprintf('<b>Shop domain:</b> %s', Tools::getShopDomain());
                $info_messages[] = sprintf(
                    '<b>Widget key:</b> %s',
                    $config_manager->getConfigurationValue('COMFINO_WIDGET_KEY')
                );

                if (getenv('COMFINO_DEV_ENV') === 'TRUE') {
                    $info_messages[] = sprintf(
                        '<b>Plugin dev-debug mode:</b> %s',
                        $config_manager->useDevEnvVars() ? 'Yes' : 'No'
                    );

                    $ps_env_variables = ['PS_LANGUAGE', 'PS_COUNTRY', 'PS_DOMAIN', 'PS_VERSION', 'PS_DEV_MODE'];

                    $info_messages[] = sprintf(
                        '<b>PrestaShop environment variables:</b><ul>%s</ul>',
                        implode('', array_map(
                            static function ($env_variable) {
                                return '<li><b>' . $env_variable . '</b> = "' . getenv($env_variable) . '"</li>';
                            },
                            $ps_env_variables
                        ))
                    );

                    $comfino_dev_env_variables = [
                        'COMFINO_DEV_ENV',
                        'COMFINO_DEV_API_HOST',
                        'COMFINO_DEV_SDK_CDN_BASE_URL',
                        'COMFINO_DEV_USE_UNMINIFIED_SCRIPTS',
                    ];

                    $info_messages[] = sprintf(
                        '<b>Development environment variables:</b><ul>%s</ul>',
                        implode('', array_map(
                            static function ($env_variable) {
                                $value = getenv($env_variable);

                                return '<li><b>' . $env_variable . '</b> = "' . ($value !== false ? $value : '')
                                    . '"</li>';
                            },
                            $comfino_dev_env_variables
                        ))
                    );
                }

                if ($config_manager->getConfigurationValue('COMFINO_IS_SANDBOX')) {
                    $warning_messages[] = $this->l('Developer mode is active. You are using test environment.');

                    if (!empty(Comfino\Api::getApiKey())) {
                        if (Comfino\Api::isShopAccountActive()) {
                            $success_messages[] = $this->l('Test account is active.');
                        } else {
                            if (count(Comfino\Api::getLastErrors())) {
                                $error_messages = array_merge($error_messages, Comfino\Api::getLastErrors());

                                if (Comfino\Api::getLastResponseCode() === 401) {
                                    $error_messages[] = $this->l('Invalid test API key.');
                                }
                            } else {
                                $warning_messages[] = $this->l('Test account is not active.');
                            }
                        }
                    } else {
                        $error_messages[] = $this->l('Test API key not present.');
                    }
                } elseif (!empty(Comfino\Api::getApiKey())) {
                    $success_messages[] = $this->l('Production mode is active.');

                    if (Comfino\Api::isShopAccountActive()) {
                        $success_messages[] = $this->l('Production account is active.');
                    } else {
                        if (count(Comfino\Api::getLastErrors())) {
                            $error_messages = array_merge($error_messages, Comfino\Api::getLastErrors());

                            if (Comfino\Api::getLastResponseCode() === 401) {
                                $error_messages[] = $this->l('Invalid production API key.');
                            }
                        } else {
                            $warning_messages[] = $this->l('Production account is not active.');
                        }
                    }
                } else {
                    $error_messages[] = $this->l('Production API key not present.');
                }

                if (count($info_messages)) {
                    $messages['description'] = implode('<br />', $info_messages);
                }
                if (count($success_messages)) {
                    $messages['success'] = implode('<br />', $success_messages);
                }
                if (count($warning_messages)) {
                    $messages['warning'] = implode('<br />', $warning_messages);
                }
                if (count($error_messages)) {
                    $messages['error'] = implode('<br />', $error_messages);
                }

                break;
        }

        if (count($messages)) {
            $params['messages'] = $messages;
        }

        return $helper->generateForm($this->getFormFields($params));
    }

    /**
     * @param string $submit_action
     *
     * @return HelperForm
     */
    private function getHelperForm($submit_action)
    {
        $helper = new HelperForm();
        $language = (int) (new Comfino\ConfigManager($this))->getConfigurationValue('PS_LANG_DEFAULT');

        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;

        // Language
        $helper->default_form_language = $language;
        $helper->allow_employee_form_lang = $language;

        // Title and toolbar
        $helper->title = $this->displayName;
        $helper->show_toolbar = true; // false -> remove toolbar
        $helper->toolbar_scroll = true; // yes - > Toolbar is always visible at the top of the screen.
        $helper->submit_action = $submit_action;
        $helper->toolbar_btn = [
            'save' => [
                'desc' => $this->l('Save'),
                'href' => AdminController::$currentIndex . '&configure=' . $this->name . '&save' . $this->name .
                          '&token=' . Tools::getAdminTokenLite('AdminModules'),
            ],
            'back' => [
                'href' => AdminController::$currentIndex . '&token=' . Tools::getAdminTokenLite('AdminModules'),
                'desc' => $this->l('Back to list'),
            ],
        ];

        return $helper;
    }

    /**
     * Tells whether the submitted settings change the API credentials or the environment the module talks to.
     *
     * @param Comfino\ConfigManager $config_manager
     * @param array $configuration_options
     *
     * @return bool
     */
    private static function credentialsChanged($config_manager, array $configuration_options)
    {
        $watched_options = array_merge(self::API_KEY_OPTIONS, ['COMFINO_IS_SANDBOX']);

        foreach ($watched_options as $option_name) {
            if (!array_key_exists($option_name, $configuration_options)) {
                continue;
            }

            if ((string) $config_manager->getConfigurationValue($option_name)
                !== (string) $configuration_options[$option_name]
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array $params
     *
     * @return array
     */
    private function getFormFields($params)
    {
        $fields = [];
        $config_tab = isset($params['config_tab']) ? $params['config_tab'] : '';
        $form_name = isset($params['form_name']) ? $params['form_name'] : 'submit_configuration';
        $config_manager = new Comfino\ConfigManager($this);

        switch ($config_tab) {
            case 'payment_settings':
                $fields['payment_settings']['form'] = [];

                if (isset($params['messages'])) {
                    // Messages list in the form header (type => message): description, warning, success, error
                    $fields['payment_settings']['form'] = array_merge(
                        $fields['payment_settings']['form'],
                        $params['messages']
                    );
                }

                $fields['payment_settings']['form'] = array_merge(
                    $fields['payment_settings']['form'],
                    [
                        'input' => [
                            [
                                'type' => 'hidden',
                                'name' => 'active_tab',
                                'required' => false,
                            ],
                            [
                                'type' => 'password',
                                'label' => $this->l('Production environment API key'),
                                'name' => 'COMFINO_API_KEY',
                                'required' => true,
                                'api_key_saved' => $this->getSavedApiKeySuffix('COMFINO_API_KEY') !== '',
                                'placeholder' => $this->l('Please enter the key provided during registration'),
                                'desc' => $this->getSavedApiKeyHint('COMFINO_API_KEY'),
                            ],
                            [
                                'type' => 'switch',
                                'label' => $this->l('Use custom payment label text'),
                                'name' => 'COMFINO_PAYMENT_TEXT_ENABLED',
                                'values' => [
                                    [
                                        'id' => 'payment_text_enabled',
                                        'value' => true,
                                        'label' => $this->l('Enabled'),
                                    ],
                                    [
                                        'id' => 'payment_text_disabled',
                                        'value' => false,
                                        'label' => $this->l('Disabled'),
                                    ],
                                ],
                                'desc' => $this->l(
                                    'When disabled, the text below is ignored and the checkout item label is ' .
                                    'built from the financial product types selected below instead.'
                                ),
                            ],
                            [
                                'type' => 'text',
                                'label' => $this->l('Payment text'),
                                'name' => 'COMFINO_PAYMENT_TEXT',
                                'required' => true,
                            ],
                            [
                                'type' => 'checkbox',
                                'label' => $this->l('Payment label product types'),
                                'name' => 'COMFINO_CHECKOUT_PRODUCT_TYPES',
                                'class' => 'js-comfino-max-select-2',
                                'values' => [
                                    'query' => $params['offer_types']['payment_settings'],
                                    'id' => 'key',
                                    'name' => 'name',
                                ],
                                'desc' => $this->l(
                                    'Used only when the custom payment label above is disabled. Select up to ' .
                                    'two financial product types to show their names in the checkout payment ' .
                                    'method label.'
                                ),
                            ],
                            [
                                'type' => 'text',
                                'label' => $this->l('Minimal amount in cart'),
                                'name' => 'COMFINO_MINIMAL_CART_AMOUNT',
                                'required' => true,
                            ],
                            [
                                'type' => 'switch',
                                'label' => $this->l('Shopper journey statistics'),
                                'name' => 'COMFINO_PAYWALL_TRACKING_CONSENT',
                                'is_bool' => true,
                                'values' => [
                                    [
                                        'id' => 'tracking_consent_on',
                                        'value' => true,
                                        'label' => $this->l('Enabled'),
                                    ],
                                    [
                                        'id' => 'tracking_consent_off',
                                        'value' => false,
                                        'label' => $this->l('Disabled'),
                                    ],
                                ],
                                'desc' => $this->l(
                                    'Links the product page and checkout visits of the same shopper into one journey in the ComfinoPay statistics. Used only when the shopper has accepted statistics cookies.'
                                ),
                            ],
                            [
                                'type' => 'switch',
                                'label' => $this->l('Statistics consent for shoppers'),
                                'name' => 'COMFINO_TRACKING_CONSENT_CONTROL',
                                'is_bool' => true,
                                'values' => [
                                    [
                                        'id' => 'consent_control_on',
                                        'value' => true,
                                        'label' => $this->l('Enabled'),
                                    ],
                                    [
                                        'id' => 'consent_control_off',
                                        'value' => false,
                                        'label' => $this->l('Disabled'),
                                    ],
                                ],
                                'desc' => $this->l(
                                    'Shows a ComfinoPay checkbox next to the widget and the ComfinoPay payment option, with which shoppers allow or refuse the shopper journey statistics themselves. Works only with shopper journey statistics on. Leave it off when your shop has its own cookie consent banner that passes the decision to ComfinoPay: its answer always takes precedence and hides the checkbox.'
                                ),
                            ],
                        ],
                        'submit' => [
                            'title' => $this->l('Save'),
                            'class' => 'btn btn-default pull-right',
                            'name' => $form_name,
                        ],
                    ]
                );
                break;

            case 'sale_settings':
                $config_manager = new Comfino\ConfigManager($this);
                $product_categories = $config_manager->getAllProductCategories();
                $product_category_filters = $config_manager->getProductCategoryFilters();
                $prod_types = $params['offer_types']['sale_settings'];

                $product_category_filter_inputs = [
                    [
                        'type' => 'hidden',
                        'name' => 'active_tab',
                        'required' => false,
                    ],
                ];

                $cat_filter_avail_prod_types = $config_manager->getCatFilterAvailProdTypes($prod_types);

                foreach ($cat_filter_avail_prod_types as $prod_type_code => $prod_type_name) {
                    $product_category_filter_inputs[] = [
                        'type' => 'html',
                        'name' => $prod_type_code . '_label',
                        'required' => false,
                        'html_content' => '<h3>' . $prod_type_name . '</h3>',
                    ];

                    if (isset($product_category_filters[$prod_type_code])) {
                        $selected_categories = array_diff(
                            array_keys($product_categories),
                            $product_category_filters[$prod_type_code]
                        );
                    } else {
                        $selected_categories = array_keys($product_categories);
                    }

                    $product_category_filter_inputs[] = [
                        'type' => 'html',
                        'name' => 'product_category_filter[' . $prod_type_code . ']',
                        'required' => false,
                        'html_content' => $this->renderCategoryTree(
                            'product_categories',
                            $prod_type_code,
                            $selected_categories
                        ),
                    ];
                }

                $fields['sale_settings_category_filter']['form'] = [
                    'legend' => ['title' => $this->l('Rules for the availability of financial products')],
                    'input' => $product_category_filter_inputs,
                    'submit' => [
                        'title' => $this->l('Save'),
                        'class' => 'btn btn-default pull-right',
                        'name' => $form_name,
                    ],
                ];
                break;

            case 'widget_settings':
                $fields['widget_settings_basic']['form'] = ['legend' => ['title' => $this->l('Basic settings')]];

                if (isset($params['messages'])) {
                    // Messages list in the form header (type => message): description, warning, success, error
                    $fields['widget_settings_basic']['form'] = array_merge(
                        $fields['widget_settings_basic']['form'],
                        $params['messages']
                    );
                }

                $fields['widget_settings_basic']['form'] = array_merge(
                    $fields['widget_settings_basic']['form'],
                    [
                        'input' => [
                            [
                                'type' => 'hidden',
                                'name' => 'active_tab',
                                'required' => false,
                            ],
                            [
                                'type' => 'switch',
                                'label' => $this->l('Widget is active?'),
                                'name' => 'COMFINO_WIDGET_ENABLED',
                                'values' => [
                                    [
                                        'id' => 'widget_enabled',
                                        'value' => true,
                                        'label' => $this->l('Enabled'),
                                    ],
                                    [
                                        'id' => 'widget_disabled',
                                        'value' => false,
                                        'label' => $this->l('Disabled'),
                                    ],
                                ],
                            ],
                            [
                                'type' => 'hidden',
                                'label' => $this->l('Widget key'),
                                'name' => 'COMFINO_WIDGET_KEY',
                                'required' => false,
                            ],
                            [
                                'type' => 'select',
                                'label' => $this->l('Widget type'),
                                'name' => 'COMFINO_WIDGET_TYPE',
                                'required' => false,
                                'options' => [
                                    'query' => $params['widget_types'],
                                    'id' => 'key',
                                    'name' => 'name',
                                ],
                            ],
                            [
                                'type' => 'select',
                                'label' => $this->l('Offer type'),
                                'name' => 'COMFINO_WIDGET_OFFER_TYPES',
                                'required' => false,
                                'options' => [
                                    'query' => $params['offer_types']['widget_settings'],
                                    'id' => 'key',
                                    'name' => 'name',
                                ],
                                'desc' => $this->l(
                                    'Other payment methods (Installments 0%, Buy now, pay later, Installments for ' .
                                    'Companies) available after consulting a ComfinoPay advisor (kontakt@comfino.pl).'
                                ),
                            ],
                        ],
                        'submit' => [
                            'title' => $this->l('Save'),
                            'class' => 'btn btn-default pull-right',
                            'name' => $form_name,
                        ],
                    ]
                );

                $fields['widget_settings_advanced']['form'] = [
                    'legend' => ['title' => $this->l('Advanced settings')],
                    'input' => [
                        [
                            'type' => 'text',
                            'label' => $this->l('Widget price element selector'),
                            'name' => 'COMFINO_WIDGET_PRICE_SELECTOR',
                            'required' => false,
                        ],
                        [
                            'type' => 'text',
                            'label' => $this->l('Widget anchor element selector'),
                            'name' => 'COMFINO_WIDGET_TARGET_SELECTOR',
                            'required' => false,
                        ],
                        [
                            'type' => 'text',
                            'label' => $this->l('Price change detection - container selector'),
                            'name' => 'COMFINO_WIDGET_PRICE_OBSERVER_SELECTOR',
                            'required' => false,
                            'desc' => $this->l(
                                'Selector of observed parent element which contains price element.'
                            ),
                        ],
                        [
                            'type' => 'text',
                            'label' => $this->l('Price change detection - container hierarchy level'),
                            'name' => 'COMFINO_WIDGET_PRICE_OBSERVER_LEVEL',
                            'required' => false,
                            'desc' => $this->l(
                                'Hierarchy level of observed parent element relative to the price element.'
                            ),
                        ],
                        [
                            'type' => 'select',
                            'label' => $this->l('Embedding method'),
                            'name' => 'COMFINO_WIDGET_EMBED_METHOD',
                            'required' => false,
                            'options' => [
                                'query' => [
                                    ['key' => 'INSERT_INTO_FIRST', 'name' => 'INSERT_INTO_FIRST'],
                                    ['key' => 'INSERT_INTO_LAST', 'name' => 'INSERT_INTO_LAST'],
                                    ['key' => 'INSERT_BEFORE', 'name' => 'INSERT_BEFORE'],
                                    ['key' => 'INSERT_AFTER', 'name' => 'INSERT_AFTER'],
                                ],
                                'id' => 'key',
                                'name' => 'name',
                            ],
                        ],
                    ],
                    'submit' => [
                        'title' => $this->l('Save'),
                        'class' => 'btn btn-default pull-right',
                        'name' => $form_name,
                    ],
                ];
                break;

            case 'developer_settings':
                $fields['developer_settings']['form'] = [];

                if (isset($params['messages'])) {
                    // Messages list in the form header (type => message): description, warning, success, error
                    $fields['developer_settings']['form'] = array_merge(
                        $fields['developer_settings']['form'],
                        $params['messages']
                    );
                }

                $fields['developer_settings']['form'] = array_merge(
                    $fields['developer_settings']['form'],
                    [
                        'input' => [
                            [
                                'type' => 'hidden',
                                'name' => 'active_tab',
                                'required' => false,
                            ],
                            [
                                'type' => 'switch',
                                'label' => $this->l('Use test environment'),
                                'name' => 'COMFINO_IS_SANDBOX',
                                'values' => [
                                    [
                                        'id' => 'sandbox_enabled',
                                        'value' => true,
                                        'label' => $this->l('Enabled'),
                                    ],
                                    [
                                        'id' => 'sandbox_disabled',
                                        'value' => false,
                                        'label' => $this->l('Disabled'),
                                    ],
                                ],
                                'desc' => $this->l(
                                    'The test environment allows the store owner to get acquainted with the ' .
                                    'functionality of the ComfinoPay module. This is a ComfinoPay simulator, thanks ' .
                                    'to which you can get to know all the advantages of this payment method. ' .
                                    'The use of the test mode is free (there are also no charges for orders).'
                                ),
                            ],
                            [
                                'type' => 'password',
                                'label' => $this->l('Test environment API key'),
                                'name' => 'COMFINO_SANDBOX_API_KEY',
                                'required' => false,
                                'api_key_saved' => $this->getSavedApiKeySuffix('COMFINO_SANDBOX_API_KEY') !== '',
                                'desc' => trim(
                                    $this->getSavedApiKeyHint('COMFINO_SANDBOX_API_KEY') . ' ' . $this->l(
                                        'Ask the supervisor for access to the test environment (key, login, ' .
                                        'password, link). Remember, the test key is different from the production key.'
                                    )
                                ),
                            ],
                        ],
                        'submit' => [
                            'title' => $this->l('Save'),
                            'class' => 'btn btn-default pull-right',
                            'name' => $form_name,
                        ],
                    ]
                );

                if ($this->getSavedApiKeySuffix('COMFINO_SANDBOX_API_KEY') !== '') {
                    $fields['developer_settings']['form']['input'][] = [
                        'type' => 'checkbox',
                        'name' => 'COMFINO_SANDBOX_API_KEY_REMOVE',
                        'values' => [
                            'query' => [['id' => 'on', 'name' => $this->l('Remove saved key')]],
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ];
                }

                if (getenv('COMFINO_DEV_ENV') === 'TRUE') {
                    $fields['developer_settings']['form']['input'][] = [
                        'type' => 'switch',
                        'label' => $this->l('Use development environment variables'),
                        'name' => 'COMFINO_DEV_ENV_VARS',
                        'values' => [
                            [
                                'id' => 'dev_env_vars_enabled',
                                'value' => true,
                                'label' => $this->l('Enabled'),
                            ],
                            [
                                'id' => 'dev_env_vars_disabled',
                                'value' => false,
                                'label' => $this->l('Disabled'),
                            ],
                        ],
                        'desc' => $this->l(
                            'Use of development environment variables with custom hosts which overwrite hosts ' .
                            'stored in the plugin.'
                        ),
                    ];
                }

                break;

            case 'plugin_diagnostics':
                $fields['plugin_diagnostics']['form'] = [];

                if (isset($params['messages'])) {
                    // Messages list in the form header (type => message): description, warning, success, error
                    $fields['plugin_diagnostics']['form'] = array_merge(
                        $fields['plugin_diagnostics']['form'],
                        $params['messages']
                    );
                }

                $fields['plugin_diagnostics']['form'] = array_merge(
                    $fields['plugin_diagnostics']['form'],
                    [
                        'input' => [
                            [
                                'type' => 'textarea',
                                'label' => $this->l('Errors log'),
                                'name' => 'COMFINO_WIDGET_ERRORS_LOG',
                                'required' => false,
                                'readonly' => true,
                                'rows' => 20,
                                'cols' => 60,
                            ],
                            [
                                'type' => 'textarea',
                                'label' => $this->l('Configuration changes log'),
                                'name' => 'COMFINO_CONFIG_AUDIT_LOG',
                                'required' => false,
                                'readonly' => true,
                                'rows' => 15,
                                'cols' => 60,
                                'desc' => $this->l(
                                    'Every change to the module settings, including changes requested by ' .
                                    'ComfinoPay, with the time and the origin of the request.'
                                ),
                            ],
                        ],
                    ]
                );
                break;

            default:
        }

        return $fields;
    }

    /**
     * Last four characters of a saved API key, or an empty string when no key is saved.
     *
     * @param string $option_name
     *
     * @return string
     */
    private function getSavedApiKeySuffix($option_name)
    {
        $api_key = trim((string) (new Comfino\ConfigManager($this))->getConfigurationValue($option_name));

        return $api_key !== '' ? Tools::substr($api_key, -4) : '';
    }

    /**
     * @param string $option_name
     *
     * @return string
     */
    private function getSavedApiKeyHint($option_name)
    {
        $api_key_suffix = $this->getSavedApiKeySuffix($option_name);

        return $api_key_suffix !== '' ? sprintf($this->l('Saved key ending in %s.'), '…' . $api_key_suffix) : '';
    }

    /**
     * @return bool
     */
    private function checkConfiguration()
    {
        return Comfino\Api::hasApiKey();
    }

    /**
     * @return array
     *
     * @throws \PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    private function getTemplateVars()
    {
        $config_manager = new Comfino\ConfigManager($this);

        return [
            'pay_with_comfino_text' => $config_manager->getPaymentMethodLabel() ?: $this->displayName,
            'comfino_default_logo_url' => Comfino\Api::getDefaultLogoUrl(),
            'go_to_payment_url' => $this->context->link->getModuleLink($this->name, 'payment', [], true),
        ];
    }

    /**
     * @return bool
     */
    private function deleteConfigurationValues()
    {
        $result = true;

        foreach (Comfino\ConfigManager::COMFINO_SETTINGS_OPTIONS as $options) {
            foreach ($options as $option_name) {
                $result &= Configuration::deleteByName($option_name);
            }
        }

        foreach (Comfino\ConfigManager::OBSOLETE_CONFIG_OPTIONS as $option_name) {
            $result &= Configuration::deleteByName($option_name);
        }

        $result &= Configuration::deleteByName('COMFINO_ERROR_LOGGING_ACCESS_TOKEN');
        $result &= Configuration::deleteByName('COMFINO_ERROR_LOGGING_ACCESS_TOKEN_EXPIRES_AT');
        $result &= Configuration::deleteByName(Comfino\ConfigManager::REMOTE_FLAG_ATTRIBUTES_EXPIRES_AT);
        $result &= Configuration::deleteByName(Comfino\AmountCheck::OPTION_SINCE);

        foreach (Comfino\LoanSelection::getReportTimestampOptions() as $option_name) {
            $result &= Configuration::deleteByName($option_name);
        }

        return $result;
    }

    /**
     * @param string $tax_id
     *
     * @return bool
     */
    private function isValidTaxId($tax_id)
    {
        if (empty($tax_id) || strlen($tax_id) !== 10 || !preg_match('/^\d+$/', $tax_id)) {
            return false;
        }

        $arr_steps = [6, 5, 7, 2, 3, 4, 5, 6, 7];
        $int_sum = 0;

        for ($i = 0; $i < 9; ++$i) {
            $int_sum += $arr_steps[$i] * $tax_id[$i];
        }

        $int = $int_sum % 11;

        return ($int === 10 ? 0 : $int) === (int) $tax_id[9];
    }

    /**
     * @param bool $leafs_only
     * @param array $sub_categories
     * @param int $position
     *
     * @return array
     */
    private function getNestedCategories($leafs_only = false, $sub_categories = [], $position = 0)
    {
        static $categories = null;

        if ($categories === null) {
            $categories = Category::getNestedCategories();
        }

        if ($leafs_only) {
            $filtered_categories = [];
            $child_categories = [];

            foreach (count($sub_categories) ? $sub_categories : $categories as $category) {
                if (isset($category['children'])) {
                    $child_categories[] = $this->getNestedCategories(
                        true, $category['children'], count($filtered_categories) + $position
                    );
                    $position += count($child_categories[count($child_categories) - 1]);
                } else {
                    $category['position'] += $position;
                    $filtered_categories[] = $category;
                }
            }

            $filtered_categories = array_merge($filtered_categories, ...$child_categories);

            usort(
                $filtered_categories,
                static function ($val1, $val2) { return $val1['position'] - $val2['position']; }
            );

            return $filtered_categories;
        }

        return $categories;
    }

    /**
     * @param array $categories
     * @param int[] $selected_categories
     *
     * @return array
     */
    private function buildCategoriesTree($categories, $selected_categories)
    {
        $cat_tree = [];

        foreach ($categories as $category) {
            $tree_node = ['id' => (int) $category['id_category'], 'text' => $category['name']];

            if (isset($category['children'])) {
                $tree_node['children'] = $this->buildCategoriesTree($category['children'], $selected_categories);
            } elseif (in_array($tree_node['id'], $selected_categories, true)) {
                $tree_node['checked'] = true;
            }

            $cat_tree[] = $tree_node;
        }

        return $cat_tree;
    }

    /**
     * @param string $tree_id
     * @param string $product_type
     * @param int[] $selected_categories
     *
     * @return string
     */
    private function renderCategoryTree($tree_id, $product_type, $selected_categories)
    {
        $this->smarty->assign([
            'tree_id' => $tree_id,
            'tree_nodes' => json_encode($this->buildCategoriesTree($this->getNestedCategories(), $selected_categories)),
            'close_depth' => 3,
            'product_type' => $product_type,
        ]);

        if (method_exists($this, 'fetch')) {
            $cat_tree = $this->fetch('module:comfino/views/templates/admin/_configure/product_category_filter.tpl');
        } else {
            $cat_tree = $this->display(__FILE__, 'views/templates/admin/_configure/product_category_filter.tpl');
        }

        return $cat_tree;
    }

    /**
     * Runs the availability checks of the payment method for a cart.
     *
     * @param Cart $cart
     *
     * @return array|null|false product types filter (null: no category filter), false when the payment is not offered
     */
    private function getPaymentProductTypesFilter($cart)
    {
        if (!$this->active || !Validate::isLoadedObject($cart) || !$this->checkCurrency($cart) || !$this->checkConfiguration()) {
            return false;
        }

        Comfino\ErrorLogger::init();
        Comfino\Api::init($this);

        $config_manager = new Comfino\ConfigManager($this);
        $min_cart_value = (float) $config_manager->getConfigurationValue('COMFINO_MINIMAL_CART_AMOUNT');

        if ($cart->getOrderTotal() < $min_cart_value) {
            return false;
        }

        if (!is_array(Comfino\Api::getProductTypes('paywall'))) {
            /* The list of financial products is unavailable, and nothing usable is cached - withdraw the payment
               method instead of rendering a tile that leads to a dead checkout. */
            return false;
        }

        $product_types_filter = $this->getProductTypesFilter($cart, $config_manager);

        if ($product_types_filter === []) {
            // Filters active - all product types disabled.
            return false;
        }

        return $product_types_filter;
    }

    /**
     * @param Cart $cart
     * @param Comfino\ConfigManager $config_manager
     *
     * @return array|null
     */
    private function getProductTypesFilter($cart, $config_manager)
    {
        if (empty($config_manager->getConfigurationValue('COMFINO_PRODUCT_CATEGORY_FILTERS'))) {
            // Product category filters not set.
            return null;
        }

        $available_product_types = array_map(
            static function (array $offer_type) { return $offer_type['key']; },
            $config_manager->getOfferTypes()
        );

        $filtered_product_types = [];

        // Check product category filters.
        foreach ($available_product_types as $product_type) {
            if ($config_manager->isFinancialProductAvailable($product_type, $cart->getProducts())) {
                $filtered_product_types[] = $product_type;
            }
        }

        return $filtered_product_types;
    }

    /**
     * Adds the local emergency script and stylesheet (checkout pages), before the CDN files.
     *
     * @return void
     */
    private function addEmergencyAssets()
    {
        if (COMFINO_PS_17) {
            $this->context->controller->registerJavascript(
                'comfino-emergency',
                'modules/' . $this->name . '/views/js/front/comfino-emergency.min.js',
                ['server' => 'local', 'position' => 'head', 'priority' => 10]
            );
            $this->context->controller->registerStylesheet(
                'comfino-emergency',
                'modules/' . $this->name . '/views/css/front/comfino-emergency.css',
                ['server' => 'local']
            );
        } else {
            $this->context->controller->addJS(_MODULE_DIR_ . $this->name . '/views/js/front/comfino-emergency.min.js');
            $this->context->controller->addCSS(_MODULE_DIR_ . $this->name . '/views/css/front/comfino-emergency.css');
        }
    }

    /**
     * Local copy of the ComfinoPay logo, shown when the CDN copy cannot be loaded.
     *
     * @return string
     */
    private function getLocalLogoUrl()
    {
        return _MODULE_DIR_ . $this->name . '/views/img/comfino_logo.svg';
    }

    /**
     * @param string $id
     * @param string $script_url
     * @param string $position
     *
     * @return void
     */
    private function addScriptLink($id, $script_url, $position = 'bottom', $load_strategy = null)
    {
        if (COMFINO_PS_17) {
            $this->context->controller->registerJavascript(
                $id,
                $script_url,
                array_merge(
                    ['server' => 'remote', 'position' => $position],
                    $load_strategy !== null ? ['attributes' => $load_strategy] : []
                )
            );
        } else {
            $this->context->controller->addJS($script_url, false);
        }
    }

    /**
     * @param string $id
     * @param string $style_url
     *
     * @return void
     */
    private function addStyleLink($id, $style_url)
    {
        if (COMFINO_PS_17) {
            $this->context->controller->registerStylesheet($id, $style_url, ['server' => 'remote']);
        } else {
            $this->context->controller->addCSS($style_url);
        }
    }

    /**
     * Renders the paywall placeholder consumed by the ComfinoPay frontend SDK: the container the SDK renders the
     * paywall into, the JSON bootstrap configuration, and the CDN checkout script which imports the SDK.
     *
     * @param int $loan_amount cart total in grosze
     * @param array|null $product_types_filter
     * @param string|null $widget_key
     *
     * @return string
     *
     * @throws \PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    private function preparePaywallIframe($loan_amount, $product_types_filter, $widget_key)
    {
        if (empty($widget_key)) {
            if (($widget_key = Comfino\Api::getWidgetKey()) !== false) {
                \Configuration::updateValue('COMFINO_WIDGET_KEY', $widget_key);
            } else {
                $widget_key = '';
            }
        }

        $config_manager = new Comfino\ConfigManager($this);
        $cart_payload = null;

        try {
            $cart_payload = Comfino\PaywallCartSerializer::toArray(
                Comfino\OrderManager::getShopCart($this->context->cart)
            );
        } catch (Exception $e) {
            Comfino\ErrorLogger::sendError(
                'Paywall cart serialization error',
                $e->getCode(),
                $e->getMessage()
            );
        }

        $tools = new Comfino\Tools($this->context);
        $language = $tools->getLanguageIsoCode($this->context->cart->id_lang);
        $currency = $tools->getCurrencyIsoCode($this->context->cart->id_currency);

        $product_type_names = [];

        foreach ($config_manager->getOfferTypes('sale_settings', true) as $product_type) {
            $product_type_names[$product_type['key']] = $product_type['name'];
        }

        if (is_array($product_types_filter)) {
            $product_type_names = array_intersect_key($product_type_names, array_flip($product_types_filter));
        }

        $comfino_settings = [
            'authToken' => Comfino\PaywallAuthTokenGenerator::generateAuthToken(
                $widget_key,
                Comfino\Api::getApiKey()
            ),
            'loggingToken' => Comfino\PaywallAuthTokenGenerator::generateLoggingToken(
                $widget_key,
                $config_manager->getErrorLoggingAccessToken()
            ),
            // Pinned in hookPayment()/hookPaymentOptions(), so the order-create request reuses it.
            'trackId' => Comfino\Api::getTrackId(),
            'trackingConsent' => (bool) $config_manager->getConfigurationValue('COMFINO_PAYWALL_TRACKING_CONSENT'),
            'consentControl' => $config_manager->isConsentControlEnabled(),
            'loanAmount' => (int) $loan_amount,
            'paymentMethodAuth' => Comfino\Api::getPaywallLogoAuthHash(),
            'environment' => Comfino\Api::isSandboxMode() ? 'sandbox' : 'production',
            'sdkScriptUrl' => Comfino\Api::getSdkScriptUrl(),
            'productTypes' => is_array($product_types_filter)
                ? array_map('strval', $product_types_filter)
                : null,
            'productTypeNames' => $product_type_names ?: null,
            // Empty lists are sent as null - an empty PHP array would be encoded as [] where the SDK expects an object.
            'flags' => $config_manager->getRemoteFlags() ?: null,
            'flagAttributes' => $config_manager->getCheckoutFlagAttributes() ?: null,
            'cart' => $cart_payload,
            'paywallSettings' => [
                'language' => $language,
                'currency' => $currency,
            ],
            'shopEnvironment' => Comfino\ShopEnvironmentReporter::getFrontendEnvironment(['type' => 'checkout']),
            'paymentMethodLabel' => $config_manager->getPaymentMethodLabel(),
            /* The SDK renews an expired paywall token here (POST with selectionToken) before it builds the payment
               window again. Ignored by SDK versions without the renewal. */
            'authTokenUrl' => $this->context->link->getModuleLink($this->name, 'paywalltoken', [], true),
            'selectionToken' => Tools::getToken(false),
        ];

        /* Encoded here rather than in the template so that the same escaping flags as the widget config blob
           are applied - the values cannot break out of the surrounding <script> element. */
        $comfino_settings_json = json_encode(
            $comfino_settings,
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
        );

        $comfino_emergency_config_json = json_encode(
            ['checkout' => true, 'logoUrl' => $this->getLocalLogoUrl()],
            JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
        );

        $this->smarty->assign(array_merge(
            $this->getTemplateVars(),
            [
                'loan_amount' => (int) $loan_amount,
                'comfino_settings_json' => $comfino_settings_json !== false ? $comfino_settings_json : '{}',
                'comfino_emergency_config_json' => $comfino_emergency_config_json !== false
                    ? $comfino_emergency_config_json
                    : '{}',
                'checkout_script_url' => Comfino\Api::getCheckoutScriptUrl(),
            ]
        ));

        if (COMFINO_PS_17) {
            return $this->fetch('module:comfino/views/templates/front/payment.tpl');
        }

        return $this->display(__FILE__, 'payment.tpl');
    }
}
