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

if (!defined('COMFINO_PS_17')) {
    define('COMFINO_PS_17', version_compare(_PS_VERSION_, '1.7', '>='));
}

if (!defined('COMFINO_MODULE_NAME')) {
    define('COMFINO_MODULE_NAME', 'comfino');
}

if (!defined('COMFINO_VERSION')) {
    define('COMFINO_VERSION', '4.5.2');
}

if (!defined('COMFINO_BUILD_TS')) {
    define('COMFINO_BUILD_TS', 1796989213);
}

/* Notice: source code of this script MUST be compatible with PHP 5.6 syntax. */

class Comfino extends PaymentModule
{
    const MIN_PHP_VERSION_ID = 70100;
    const MIN_PHP_VERSION = '7.1.0';

    public function __construct()
    {
        $this->name = 'comfino';
        $this->tab = 'payments_gateways';
        $this->version = '4.5.2';
        $this->author = 'ComfinoPay';
        $this->module_key = '3d3e14c65281e816da083e34491d5a7f';

        $this->bootstrap = true;
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '1.6.1.11', 'max' => _PS_VERSION_];

        $this->currencies = true;
        $this->currencies_mode = 'checkbox';

        $this->controllers = [
            'cacheinvalidate',
            'configuration',
            'error',
            'payment',
            'paywallitemdetails',
            'paywalltoken',
            'processqueue',
            'sdkstatus',
            'selection',
            'transactionstatus',
            'widgetsession',
        ];

        parent::__construct();

        $this->displayName = $this->l('ComfinoPay payments');
        $this->confirmUninstall = $this->l('Are you sure to uninstall ComfinoPay payments?');

        $this->description = $this->l(
            'ComfinoPay is an innovative payment method for customers of e-commerce stores! ' .
            'These are installment payments, deferred (buy now, pay later) and corporate ' .
            'payments available on one platform with the help of quick integration. Grow your business with ComfinoPay!'
        );

        if (!$this->checkEnvironment(true)) {
            $this->description .= (' ' . $this->_errors[count($this->_errors) - 1]);

            return;
        }

        if (is_readable(__DIR__ . '/vendor/autoload.php')) {
            require_once __DIR__ . '/vendor/autoload.php';
        } else {
            $errorMessage = 'File ' . __DIR__ . '/vendor/autoload.php is not readable.';

            $this->description .= " $errorMessage";
            $this->_errors[] = $errorMessage;

            return;
        }

        try {
            /* Initialize ComfinoPay plugin (cache system, REST endpoints, error-logging token refresh) only when the
               current request actually needs it - avoids unnecessary work on shop pages unrelated to the widget
               banner, paywall, admin dashboard or the module's own REST/configuration controllers. */
            if ($this->needsFullInit()) {
                Comfino\Main::init();
            }
        } catch (Exception $e) {
            if (!preg_match('/^(Class|Interface|Trait) [\'"][^\'"]+[\'"] not found$/', $e->getMessage())) {
                $this->_errors[] = $e->getMessage();
            }
        }
    }

    /**
     * @return bool
     */
    public function install()
    {
        if (!$this->checkEnvironment(true) || !parent::install()) {
            return false;
        }

        return Comfino\Main::install($this);
    }

    /**
     * @return bool
     */
    public function uninstall()
    {
        /* The module's own cleanup never decides whether the module is removed: a failed step is logged and the module
           is removed anyway, instead of staying installed with its settings already gone. */
        if (class_exists('Comfino\\Main')) {
            try {
                Comfino\Main::uninstall($this);
            } catch (Exception $e) {
                Comfino\Main::logUninstallResult(['uninstall: ' . get_class($e)]);
            } catch (Throwable $e) {
                Comfino\Main::logUninstallResult(['uninstall: ' . get_class($e)]);
            }
        } else {
            $this->uninstallWithoutModuleFiles();
        }

        if (!parent::uninstall()) {
            $this->_errors[] = $this->l('The module could not be uninstalled. Details are in Advanced Parameters > Logs.');

            return false;
        }

        return true;
    }

    /**
     * Renders configuration form.
     *
     * @return string
     */
    public function getContent()
    {
        if (!$this->checkEnvironment(true)) {
            return $this->displayError($this->_errors[count($this->_errors) - 1]);
        }

        return Comfino\Main::getContent();
    }

    /**
     * Renders ComfinoPay paywall iframe at payment methods list compatible with PrestaShop 1.6.
     *
     * @return string
     */
    public function hookPayment(array $params)
    {
        return Comfino\Main::renderPaywallIframe($this, $params);
    }

    /**
     * Renders ComfinoPay paywall iframe at payment methods list compatible with PrestaShop 1.7+.
     *
     * @return PrestaShop\PrestaShop\Core\Payment\PaymentOption[]
     */
    public function hookPaymentOptions(array $params)
    {
        return Comfino\Main::renderPaywallIframe($this, $params);
    }

    /**
     * @return string
     *
     * @throws PrestaShop\PrestaShop\Core\Localization\Exception\LocalizationException
     */
    public function hookPaymentReturn(array $params)
    {
        return Comfino\Main::processFinishedPaymentTransaction($this, $params);
    }

    /**
     * Renders settings form in administration panel.
     *
     * @return string
     */
    public function hookDisplayBackofficeComfinoForm(array $params)
    {
        return Comfino\View\FormManager::getSettingsForm($this, $params);
    }

    /**
     * Order status update event handler.
     *
     * @return void
     */
    public function hookActionOrderStatusPostUpdate(array $params)
    {
        Comfino\Order\ShopStatusManager::orderStatusUpdateEventHandler($params);
    }

    /**
     * Cron task of the PrestaShop "Cron tasks manager" module: sends the queued requests that are due (order
     * cancellations ComfinoPay could not be reached for).
     *
     * @return void
     */
    public function hookActionCronJob()
    {
        if (!class_exists('Comfino\Main')) {
            return;
        }

        Comfino\Main::init();
        Comfino\Queue\QueueBootstrap::drainQuietly();
    }

    /**
     * How often the "Cron tasks manager" module runs hookActionCronJob(): every hour (-1 means "every").
     *
     * @return array
     */
    public function getCronFrequency()
    {
        return ['hour' => -1, 'day' => -1, 'month' => -1, 'day_of_week' => -1];
    }

    /**
     * Page header section renderer for cart and product pages.
     *
     * @return string|void
     */
    public function hookHeader()
    {
        if (!COMFINO_PS_17) {
            // Handle notifications from redirectWithNotificationsPs16() for PrestaShop 1.6.
            $this->displayNotificationsPs16();
        }

        // Sends cancellations and reports that waited out a ComfinoPay outage; needs no cron task.
        Comfino\Queue\QueueBootstrap::scheduleTrafficDrain();

        if (empty($controller = $this->detectController())) {
            return;
        }

        if (!Comfino\Configuration\ConfigManager::hasApiKey()) {
            // Not configured: no ComfinoPay assets, so the shopper's browser contacts nothing.
            return;
        }

        if (($controller === 'product') && Comfino\Configuration\ConfigManager::isWidgetEnabled()) {
            // Widget initialization script
            $product = $this->context->controller->getProduct();

            if (!Validate::isLoadedObject($product)) {
                return;
            }

            $allowedProductTypes = Comfino\Configuration\SettingsManager::getAllowedProductTypes(
                Comfino\FinancialProduct\ProductTypesListTypeEnum::LIST_TYPE_WIDGET,
                Comfino\Order\OrderManager::getShopCartFromProduct($product)
            );

            if ($allowedProductTypes === []) {
                // Filters active - all product types disabled.
                Comfino\DebugLogger::logEvent('[WIDGET]', 'Filters active - all product types disabled.');

                return;
            }

            /* Product-page widget via the CDN product widget script: emit the JSON config block in the page header, then
               the script itself. The script fetches the per-visitor values (track ID, logging token, price...) from the
               uncached endpoint named by `sessionUrl` in the config and merges them in. The page may be served from a
               full-page cache. */
            $configElement = Comfino\View\FrontendManager::renderWidgetConfigElement((int) $product->id);

            if ($configElement === '') {
                return;
            }

            Comfino\Main::addScriptLink(
                'comfino-widget',
                Comfino\Configuration\ConfigManager::getProductWidgetScriptUrl(),
                'bottom',
                'defer'
            );

            // Reports a widget script that cannot be loaded from the ComfinoPay CDN (no fallback: the widget is informational).
            Comfino\Main::addEmergencyAssets(false);

            return $configElement . Comfino\Main::renderEmergencyConfigElement(false);
        }

        if (in_array($controller, ['cart', 'order', 'checkout'])) {
            // Hide-by-default gate for the ComfinoPay payment tile until the SDK signals readiness - loaded from CDN.
            Comfino\Main::addStyleLink(
                'comfino-item-gate',
                Comfino\Configuration\ConfigManager::getCheckoutCssUrl()
            );

            /* Local fallback for shoppers who cannot load the ComfinoPay CDN: keeps ComfinoPay selectable without the
               payment window (its settings are rendered with the payment option). */
            Comfino\Main::addEmergencyAssets(true);
        }
    }

    /**
     * Emits a Comfino-compatible Content-Security-Policy header on checkout pages when enabled.
     * Opt-in via COMFINO_CSP_ENABLED; Report-Only by default (COMFINO_CSP_REPORT_ONLY).
     * If another module already set a CSP header, the ComfinoPay domains are merged into it.
     *
     * @return void
     */
    public function hookActionFrontControllerSetMedia(array $params)
    {
        if (!(bool) Configuration::get('COMFINO_CSP_ENABLED')) {
            return;
        }

        if (headers_sent()) {
            return;
        }

        $phpSelf = property_exists($this->context->controller, 'php_self')
            ? (string) $this->context->controller->php_self
            : '';

        if (!in_array($phpSelf, ['order', 'order-opc', 'order-confirmation'], true)) {
            return;
        }

        $isSandbox = Comfino\Configuration\ConfigManager::isSandboxMode();
        /* Same default-host-plus-dev-override resolution as ConfigManager::getLogoApiHost(), so the CSP allowlist
           matches whichever host the actual API calls use (COMFINO_DEV_API_HOST on dev/test environments), instead
           of always falling back to the default sandbox or production host and blocking a custom host via connect-src. */
        $apiDomain = Comfino\Configuration\ConfigManager::getApiHost(
            $isSandbox ? 'https://api-ecommerce.craty.pl' : 'https://api-ecommerce.comfino.pl'
        );
        $cdnDomain = Comfino\View\FrontendManager::getSdkCdnBaseUrl();

        $existing = '';

        foreach (headers_list() as $header) {
            if (stripos($header, 'content-security-policy:') === 0) {
                $existing = trim(substr($header, strpos($header, ':') + 1));

                break;
            }
        }

        $additions = [
            'frame-src' => $apiDomain,
            'script-src' => $cdnDomain,
            'connect-src' => "$apiDomain $cdnDomain",
            'style-src' => $cdnDomain,
            'img-src' => "$apiDomain $cdnDomain",
        ];

        if ($existing !== '') {
            foreach ($additions as $directive => $domains) {
                if (strpos($existing, $directive) !== false) {
                    $existing = preg_replace("/({$directive}[^;]*)/", "\$1 $domains", $existing);
                } else {
                    $existing .= "; $directive 'self' $domains";
                }
            }

            $cspHeader = $existing;
        } else {
            $cspHeader = implode('; ', [
                "default-src 'self'",
                "frame-src 'self' $apiDomain",
                "script-src 'self' 'unsafe-inline' $cdnDomain",
                "connect-src 'self' $apiDomain $cdnDomain",
                "style-src 'self' 'unsafe-inline' $cdnDomain",
                "img-src 'self' data: $apiDomain $cdnDomain",
                "font-src 'self' data:",
                "object-src 'none'",
                "base-uri 'self'",
            ]);
        }

        $reportOnly = (bool) Configuration::get('COMFINO_CSP_REPORT_ONLY');
        $headerName = $reportOnly ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';

        header("$headerName: $cspHeader");
    }

    /**
     * Page header script/style section renderer for the module's own configuration page and the admin dashboard.
     *
     * @return void
     */
    public function hookActionAdminControllerSetMedia(array $params)
    {
        $isConfigPage = Tools::getValue('configure') === $this->name;

        if ($isConfigPage) {
            $this->context->controller->addJS(_MODULE_DIR_ . "$this->name/views/js/admin/tree.min.js");
        }

        if ($isConfigPage || Tools::getValue('controller') === 'AdminDashboard') {
            $this->context->controller->addCSS(_MODULE_DIR_ . "$this->name/views/css/admin/release-description.css");
        }
    }

    /**
     * Renders admin header content including update notices. Restricted to the admin dashboard so the update-check
     * template isn't rendered on every backoffice page.
     *
     * @return string
     */
    public function hookDisplayBackOfficeHeader(array $params)
    {
        Comfino\Queue\QueueBootstrap::scheduleTrafficDrain();

        if (Tools::getValue('controller') !== 'AdminDashboard') {
            return '';
        }

        return Comfino\View\FrontendManager::displayQueuePauseNotice($this) .
            Comfino\View\FrontendManager::displayGithubVersionNotice($this);
    }

    /**
     * @param bool $useTranslations
     *
     * @return bool
     */
    public function checkEnvironment($useTranslations = false)
    {
        if (PHP_VERSION_ID < self::MIN_PHP_VERSION_ID) {
            $errorMessage = 'The ComfinoPay module could not be installed. ' .
                            'The minimum PHP version required for ComfinoPay is %s. You are running %s.';

            if ($useTranslations) {
                $errorMessage = $this->l($errorMessage);
            }

            $errorMessage = sprintf($errorMessage, self::MIN_PHP_VERSION, PHP_VERSION);

            if (!in_array($errorMessage, $this->_errors, true)) {
                $this->_errors[] = $errorMessage;
            }

            return false;
        }

        if (!extension_loaded('curl')) {
            $errorMessage = 'The ComfinoPay module could not be installed. It requires PHP cURL extension which is not ' .
                            'installed. More details: https://www.php.net/manual/en/book.curl.php';

            if ($useTranslations) {
                $errorMessage = $this->l($errorMessage);
            }

            if (!in_array($errorMessage, $this->_errors, true)) {
                $this->_errors[] = $errorMessage;
            }

            return false;
        }

        if (!extension_loaded('mbstring')) {
            $errorMessage = 'The ComfinoPay module could not be installed. It requires PHP mbstring extension which is not ' .
                            'installed. More details: https://www.php.net/manual/en/book.mbstring.php';

            if ($useTranslations) {
                $errorMessage = $this->l($errorMessage);
            }

            if (!in_array($errorMessage, $this->_errors, true)) {
                $this->_errors[] = $errorMessage;
            }

            return false;
        }

        return true;
    }

    /**
     * Determines whether the current request needs full plugin initialization: the module's own REST/front controllers,
     * the product page (widget banner), cart/order/checkout pages (paywall), the admin dashboard (update notifications)
     * or the module's own configuration page.
     *
     * @return bool
     */
    private function needsFullInit()
    {
        if (!isset($this->context, $this->context->controller)) {
            return true;
        }

        $controller = $this->context->controller;

        if ($this->isOwnModuleController($controller)) {
            return true;
        }

        if ($controller instanceof AdminController) {
            return Tools::getValue('configure') === $this->name || Tools::getValue('controller') === 'AdminDashboard';
        }

        /* Broader than detectController() on purpose - covers order-opc, order-confirmation, order-detail, etc.,
           which detectController() deliberately excludes for its own (CSS-gating) purpose but which still belong
           to the checkout/paywall flow and therefore need full initialization. */
        $rawPageName = $this->getRawPageName();

        return $rawPageName === 'product' || $rawPageName === 'cart' || strpos($rawPageName, 'order') !== false ||
            strpos($rawPageName, 'checkout') !== false;
    }

    /**
     * Checks whether the currently dispatched controller is one of this module's own REST/front controllers
     * (configuration sync, transaction status, cache invalidation, payment, script, etc.).
     *
     * @return bool
     */
    private function isOwnModuleController($controller)
    {
        $controllerClass = get_class($controller);

        return strpos($controllerClass, 'Comfino') === 0 && substr($controllerClass, -21) === 'ModuleFrontController';
    }

    /**
     * Cleanup when the module's classes cannot be loaded (vendor/ missing or unreadable, unsupported PHP or missing
     * cURL): its configuration rows and tables are removed with plain SQL, so the module can still be uninstalled.
     * No removal notice is sent: there is no API client without the module's files.
     *
     * @return void
     */
    private function uninstallWithoutModuleFiles()
    {
        $failed = array();
        $db = Db::getInstance();

        try {
            $configIds = '(SELECT `id_configuration` FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` LIKE \'COMFINO\\\\_%\')';

            if (!$db->execute('DELETE FROM `' . _DB_PREFIX_ . 'configuration_lang` WHERE `id_configuration` IN ' . $configIds) ||
                !$db->execute('DELETE FROM `' . _DB_PREFIX_ . 'configuration` WHERE `name` LIKE \'COMFINO\\\\_%\'')
            ) {
                $failed[] = 'configuration_options_delete';
            }

            foreach (array('comfino_request_queue', 'comfino_order') as $table) {
                if (!$db->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . $table . '`')) {
                    $failed[] = $table . '_dropped';
                }
            }
        } catch (Exception $e) {
            $failed[] = 'database: ' . get_class($e);
        } catch (Throwable $e) {
            $failed[] = 'database: ' . get_class($e);
        }

        PrestaShopLogger::addLog(
            'ComfinoPay module files were not loadable during uninstall: settings and tables removed with plain SQL'
            . (count($failed) ? ', steps that failed: ' . implode(', ', $failed) : '')
            . '. No removal notice was sent.',
            count($failed) ? 3 : 2,
            null,
            'Comfino',
            null,
            true
        );
    }

    /**
     * Returns the raw page/controller identifier across all PrestaShop versions (1.6.1.11 - 9.0+), e.g. "product",
     * "order-opc", "orderconfirmation", "cms", etc. Unlike detectController(), this is not filtered down to a known
     * whitelist - callers decide which raw identifiers are relevant to them.
     *
     * @return string
     */
    private function getRawPageName()
    {
        $controller = '';

        // PS 1.7+
        if (method_exists($this->context->controller, 'getPageName')
            && !empty($pageName = $this->context->controller->getPageName())
        ) {
            $controller = Tools::strtolower($pageName);
        }

        // PS 1.7+
        if (empty($controller) && property_exists($this->context->controller, 'page_name')
            && !empty($pageName = $this->context->controller->page_name)
        ) {
            $controller = Tools::strtolower($pageName);
        }

        // PS 1.6+
        if (empty($controller) && property_exists($this->context->controller, 'php_self')
            && !empty($phpSelf = $this->context->controller->php_self)
        ) {
            $controller = Tools::strtolower($phpSelf);
        }

        if (empty($controller)) {
            $controllerName = str_ireplace(['ModuleFront', 'Controller'], '', get_class($this->context->controller));
            $controllerName = Tools::strtolower(trim($controllerName));

            if (!empty($controllerName)) {
                $controller = $controllerName;
            }
        }

        return $controller;
    }

    /**
     * Detects the current controller across all PrestaShop versions (1.6.1.11 - 9.0+).
     *
     * @return string Controller identifier (product, cart, order, checkout) or empty string.
     */
    private function detectController()
    {
        $controller = $this->getRawPageName();

        // Handle checkout variations (checkout, supercheckout, onepagecheckout, etc.)
        if (strpos($controller, 'checkout') !== false) {
            return 'checkout';
        }

        if (stripos($controller, 'order') === 0) {
            // Check if it's a specific order-related page that should not trigger paywall.
            if (in_array(
                $controller,
                [
                    'orderconfirmation', 'orderdetail', 'orderhistory', 'orderfollowup', 'orderreturn', 'orderslip',
                    'order-confirmation', 'order-detail', 'order-opc'
                ],
                true
            )) {
                return '';
            }

            return 'order';
        }

        // Return only known controllers for security and performance.
        if (in_array($controller, ['product', 'cart'], true)) {
            return $controller;
        }

        // Unknown or irrelevant controller.
        return '';
    }

    /**
     * Displays notifications stored in session for PrestaShop 1.6.
     * Retrieves error messages stored by redirectWithNotificationsPs16() and adds them to the controller.
     *
     * @return void
     */
    private function displayNotificationsPs16()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_SESSION['comfino_notifications'])) {
            $notifications = json_decode($_SESSION['comfino_notifications'], true);

            if (is_array($notifications) && isset($notifications['errors']) && is_array($notifications['errors'])) {
                foreach ($notifications['errors'] as $error) {
                    $this->context->controller->errors[] = $error;
                }
            }

            // Clear the notifications after displaying.
            unset($_SESSION['comfino_notifications']);
        }
    }
}
