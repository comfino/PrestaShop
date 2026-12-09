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
require_once _PS_MODULE_DIR_ . 'comfino/src/Api/Cart.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ConfigManager.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ErrorLogger.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/LoanSelection.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/OrderRecord.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/PaymentErrorCode.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/Order/Customer/Address.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/Order/Customer.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/Order/LoanParameters.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/Order/Order.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/Order/PromoCode.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/OrderManager.php';
require_once _PS_MODULE_DIR_ . 'comfino/models/OrdersList.php';

use Comfino\Api;
use Comfino\ErrorLogger;
use Comfino\LoanSelection;
use Comfino\Order\CustomerInterface;
use Comfino\Order\LoanParameters;
use Comfino\OrderManager;

class ComfinoPaymentModuleFrontController extends ModuleFrontController
{
    /* Upper bound for the submitted loan term. No ComfinoPay financing product spans more than this many months,
       so anything above it is a manipulated form field rather than a customer choice. */
    const MAX_LOAN_TERM = 120;

    /**
     * @throws Exception
     */
    public function postProcess()
    {
        Api::init($this->module);
        ErrorLogger::init();

        /* Create the order with the track ID of the paywall events: sent with the payment form by the frontend SDK,
           else the one of this checkout session's paywall render, if any (see Api::pinCheckoutTrackId()). */
        Api::pinCheckoutTrackId(Tools::getValue(Api::TRACK_ID_REQUEST_FIELD, ''));

        parent::postProcess();

        if (!($this->module instanceof Comfino)) {
            Tools::redirect('index.php?controller=order&step=1');

            return;
        }

        $cart = $this->context->cart;

        if ($cart->id_customer === 0 || $cart->id_address_delivery === 0 || $cart->id_address_invoice === 0
            || !$this->module->active
        ) {
            Tools::redirect('index.php?controller=order&step=1');

            return;
        }

        /* Loan parameters are written into hidden form inputs by the frontend SDK when the customer selects an offer,
           and submitted together with the order. A missing or invalid selection no longer sends the customer back:
           the default offer is used instead (see below). */
        $loan_type = trim((string) Tools::getValue('comfino_loan_type', ''));
        $loan_term = (int) Tools::getValue('comfino_loan_term', 0);

        /* Set by the local emergency script when the payment window could not be loaded: the customer saw no offer,
           so a posted selection is not used. */
        $sdk_unavailable = Tools::getValue('comfino_sdk_unavailable') === '1';
        $sdk_failure_reason = $sdk_unavailable
            ? LoanSelection::normalizeSdkFailureReason(Tools::getValue('comfino_sdk_failure_reason'))
            : null;

        // Optional customer-entered promotional code, written as a hidden POST input by the checkout page script.
        $promo_code = Comfino\Order\PromoCode::normalize(Tools::getValue(Comfino\Order\PromoCode::REQUEST_FIELD));

        $tools = new Comfino\Tools($this->context);

        $billing_address = $cart->getAddressCollection()[$cart->id_address_invoice];
        $delivery_address = $cart->getAddressCollection()[$cart->id_address_delivery];

        if ($billing_address === null) {
            $billing_address = $delivery_address;
        }

        $phone_number = trim(isset($billing_address->phone) ? $billing_address->phone : '');

        if (empty($phone_number)) {
            $phone_number = trim(isset($billing_address->phone_mobile) ? $billing_address->phone_mobile : '');
        }

        if (!empty(trim($delivery_address->phone))) {
            $phone_number = trim($delivery_address->phone);
        }

        if (!empty(trim($delivery_address->phone_mobile))) {
            $phone_number = trim($delivery_address->phone_mobile);
        }

        if (empty($phone_number)) {
            $this->errors[] = $this->module->l(
                'No phone number in addresses found. Please fill value before choosing ComfinoPay payment option.'
            );

            if (COMFINO_PS_17) {
                $this->redirectWithNotifications('index.php?controller=order&step=1');
            } else {
                $this->redirectWithNotificationsPs16('index.php?controller=order&step=1');
            }

            return;
        }

        /* Check that this payment option is still available in case the customer changed his address just before
           the end of the checkout process. */
        $comfino_is_available = false;

        foreach (Module::getPaymentModules() as $module) {
            if ($module['name'] === 'comfino') {
                $comfino_is_available = true;

                break;
            }
        }

        if (!$comfino_is_available) {
            exit($this->module->l('This payment method is not available.'));
        }

        $customer = new Customer($cart->id_customer);

        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect('index.php?controller=order&step=1');

            return;
        }

        $ps_order = new Order($this->module->currentOrder);

        if (\ValidateCore::isLoadedObject($ps_order)) {
            $shop_cart = OrderManager::getShopCartFromOrder($ps_order);
        } else {
            $shop_cart = OrderManager::getShopCart($cart);
        }

        $config_manager = new Comfino\ConfigManager($this->module);
        $available_product_types = Api::getProductTypes('paywall');

        if (!is_array($available_product_types)) {
            /* The list of financial products could not be fetched, so the submitted type cannot be verified.
               Fail closed rather than forwarding an unvalidated value to the order creation call. */
            $this->errors[] = $this->module->l(
                'Payment method is temporarily unavailable. Please try again in a moment.'
            );

            if (COMFINO_PS_17) {
                $this->redirectWithNotifications('index.php?controller=order&step=1');
            } else {
                $this->redirectWithNotificationsPs16('index.php?controller=order&step=1');
            }

            return;
        }

        $allowed_product_types = $config_manager->getAllowedProductTypes('paywall', $shop_cart);

        /* Only a financial product available for this cart may be submitted, regardless of what was posted.
           A null value from getAllowedProductTypes() means "no category filter narrows the list", not
           "no validation required" - the full available list is used as the allowlist in that case. */
        $product_type_allowlist = is_array($allowed_product_types)
            ? $allowed_product_types
            : array_keys($available_product_types);

        if ($sdk_unavailable) {
            $selection_reason = LoanSelection::REASON_SDK_UNAVAILABLE;
        } elseif ($loan_type === '' || $loan_term === 0) {
            $selection_reason = LoanSelection::REASON_NOT_POSTED;
        } elseif ($loan_term < 0 || $loan_term > self::MAX_LOAN_TERM
            || !in_array($loan_type, array_map('strval', $product_type_allowlist), true)
        ) {
            $selection_reason = LoanSelection::REASON_INVALID;
        } else {
            $selection_reason = null;
        }

        // Reduced to the characters of a product type code: it is written into the order message and the report.
        $requested_type = Tools::substr(preg_replace('/[^A-Z0-9_]/', '', Tools::strtoupper($loan_type)), 0, 40);
        $requested_selection = $requested_type !== '' && $loan_term > 0 ? [$requested_type, $loan_term] : null;
        $order_message = null;

        if ($selection_reason !== null) {
            /* The order is never refused because of the selection - the default offer is used and the customer
               confirms the real offer on the ComfinoPay application pages. Only when there is no offer at all (or the
               API does not answer) the customer goes back to the checkout. */
            $financial_products = Api::getFinancialProducts(
                $shop_cart->getTotalValue(),
                is_array($allowed_product_types) ? $allowed_product_types : null
            );

            $default_product = is_array($financial_products)
                ? LoanSelection::selectDefaultProduct($financial_products, array_map('strval', $product_type_allowlist))
                : null;

            if ($default_product === null) {
                $this->errors[] = $this->module->l(
                    'Payment method is temporarily unavailable. Please try again in a moment.'
                );

                if (COMFINO_PS_17) {
                    $this->redirectWithNotifications('index.php?controller=order&step=1');
                } else {
                    $this->redirectWithNotificationsPs16('index.php?controller=order&step=1');
                }

                return;
            }

            $loan_type = $default_product['type'];
            $loan_term = $default_product['term'];

            $order_message = $this->getSelectionMessage(
                $requested_selection,
                [$loan_type, $loan_term],
                $selection_reason,
                $sdk_failure_reason
            );
        }

        $this->module->validateOrder(
            (int) $cart->id,
            (int) Configuration::get('COMFINO_CREATED'),
            (float) ($shop_cart->getTotalValue() / 100),
            $this->module->displayName,
            $order_message,
            '',
            (int) $this->context->currency->id,
            false,
            $customer->secure_key
        );

        /* validateOrder() sets a new currentOrder, so the object read before the call is stale from this point
           on - reload it to be able to update the order state further down. */
        $ps_order = new Order($this->module->currentOrder);
        $order_id = (string) $this->module->currentOrder;

        if ($selection_reason !== null) {
            // No customer data: the reason, the offers and the cart total only.
            LoanSelection::report(
                LoanSelection::getReportCode($selection_reason, $sdk_failure_reason),
                sprintf(
                    'Default offer used: externalId=%s; reason=%s; sdkFailure=%s; requested=%s; used=%s/%d; amount=%d',
                    $order_id,
                    $selection_reason,
                    $sdk_failure_reason !== null ? $sdk_failure_reason : 'none',
                    $requested_selection !== null ? $requested_selection[0] . '/' . $requested_selection[1] : 'none',
                    $loan_type,
                    $loan_term,
                    $shop_cart->getTotalValue()
                )
            );
        }

        if (!empty(trim(isset($billing_address->firstname) ? $billing_address->firstname : ''))) {
            // Use billing address to get customer names.
            list($first_name, $last_name) = $this->prepareCustomerNames($billing_address);
        } else {
            // Use delivery address to get customer names.
            list($first_name, $last_name) = $this->prepareCustomerNames($delivery_address);
        }

        $billing_address_lines = $billing_address->address1;

        if (!empty($billing_address->address2)) {
            $billing_address_lines .= " $billing_address->address2";
        }

        if (empty($billing_address_lines)) {
            $delivery_address_lines = $delivery_address->address1;

            if (!empty($delivery_address->address2)) {
                $delivery_address_lines .= " {$delivery_address->address2}";
            }

            $street = trim($delivery_address_lines);
        } else {
            $street = trim($billing_address_lines);
        }

        $address_parts = explode(' ', $street);
        $building_number = '';

        if (count($address_parts) > 1) {
            foreach ($address_parts as $idx => $addressPart) {
                if (preg_match('/^\d+[a-zA-Z]?$/', trim($addressPart))) {
                    $street = implode(' ', array_slice($address_parts, 0, $idx));
                    $building_number = trim($addressPart);
                }
            }
        }

        $customer_tax_id = trim(str_replace('-', '', isset($billing_address->vat_number)
            ? $billing_address->vat_number : ''));

        $return_url = Tools::getHttpHost(true) . __PS_BASE_URI__ . 'index.php?controller=order-confirmation&id_cart=' .
            "$cart->id&id_module={$this->module->id}&id_order=$order_id&key={$customer->secure_key}";
        $notify_url = $this->context->link->getModuleLink($this->context->controller->module->name, 'notify', [], true);

        $order = $this->createOrder(
            $order_id,
            $shop_cart->getTotalValue(),
            $shop_cart->getDeliveryCost(),
            $loan_term,
            $loan_type,
            $shop_cart->getCartItems(),
            new Comfino\Order\Customer(
                $first_name,
                $last_name,
                $customer->email,
                $phone_number,
                Tools::getRemoteAddr(),
                preg_match('/^[A-Z]{0,3}\d{7,}$/', $customer_tax_id) ? $customer_tax_id : null,
                !$customer->is_guest,
                $customer->isLogged(),
                new Comfino\Order\Customer\Address(
                    $street,
                    $building_number,
                    null,
                    !empty($delivery_address->postcode),
                    $delivery_address->city,
                    $tools->getCountryIsoCode($delivery_address->id_country)
                )
            ),
            $return_url,
            $notify_url,
            $allowed_product_types,
            $shop_cart->getDeliveryNetCost(),
            $shop_cart->getDeliveryTaxRate(),
            $shop_cart->getDeliveryTaxValue(),
            null,
            $promo_code
        );

        /* The offer and the total sent with the order: answered in the status notification and checked before the
           order is marked paid. Written before the request, so the row exists when the first notification comes. */
        if (!Comfino\OrderRecord::save((int) $this->module->currentOrder, $loan_type, $loan_term, $shop_cart->getTotalValue())) {
            ErrorLogger::logError('Order record', "Order #$order_id: the offer and the amount sent could not be stored.");
        }

        $order_response = Api::createOrder($order);
        $request_uri = isset($_SERVER['REQUEST_URI']) ? Tools::safeOutput($_SERVER['REQUEST_URI']) : '';

        $application_url = is_array($order_response) && isset($order_response['applicationUrl'])
            ? (string) $order_response['applicationUrl']
            : '';

        /* Never redirect anywhere but an absolute HTTPS address on the domain of the configured API host - the
           URL comes from the API response, so it is only as trustworthy as that response. */
        $application_url_rejected = $application_url !== ''  && !$this->isAllowedApplicationUrl($application_url, $config_manager);

        if ($application_url_rejected) {
            $application_url = '';
        }

        if ($application_url === '') {
            if (\ValidateCore::isLoadedObject($ps_order)) {
                $ps_order->setCurrentState(Configuration::get('PS_OS_ERROR'));
                $ps_order->save();
            }

            ErrorLogger::sendError(
                'Order creation error',
                0,
                $application_url_rejected
                    ? 'Rejected payment application URL received from the ComfinoPay API.'
                    : 'Wrong ComfinoPay API response.',
                Api::getLastResponseCode(),
                $request_uri,
                Api::getLastRequestBody(),
                is_array($order_response) ? json_encode($order_response) : Api::getLastResponseBody()
            );

            /* Only a code from the controller's fixed catalogue travels in the URL - the API error details have
               already been logged and reported above. */
            Tools::redirect($this->context->link->getModuleLink(
                $this->module->name,
                'error',
                ['error_code' => Comfino\PaymentErrorCode::ORDER_CREATION],
                true
            ));
        }

        // The order is created: the next checkout starts a new journey (own track ID).
        Api::releaseCheckoutTrackId();

        Tools::redirect($application_url);
    }

    /**
     * Checks whether an API supplied payment application URL is safe to redirect the customer to.
     *
     * To be accepted, it must be an absolute HTTPS URL pointing at the same registrable domain as the configured
     * API host, which keeps a spoofed or tampered response from turning the shop checkout into an open redirect.
     *
     * @param string|null $application_url
     * @param \Comfino\ConfigManager $config_manager
     *
     * @return bool
     */
    private function isAllowedApplicationUrl($application_url, $config_manager)
    {
        if (empty($application_url) || !is_string($application_url)) {
            return false;
        }

        $url_parts = parse_url($application_url);

        if (!is_array($url_parts) || empty($url_parts['host']) || empty($url_parts['scheme'])) {
            return false;
        }

        /* Plain HTTP is tolerated only in a development environment, where the ComfinoPay services are usually
           served over an unencrypted connection - the same exception the API client itself makes. */
        if (\Tools::strtolower($url_parts['scheme']) !== 'https' && !$config_manager->useDevEnvVars()) {
            return false;
        }

        /* In a local development environment the API host, paywall host and application URL host are
           typically separate ad-hoc container/tunnel hostnames that share no common registrable domain,
           so the same-domain check below does not apply there. */
        if ($config_manager->useDevEnvVars()) {
            return true;
        }

        $host = \Tools::strtolower($url_parts['host']);
        $allowed_domain = $this->getApplicationUrlDomain(Api::getApiHost());

        if ($allowed_domain === '') {
            return false;
        }

        return $host === $allowed_domain
            || substr($host, -(strlen($allowed_domain) + 1)) === '.' . $allowed_domain;
    }

    /**
     * Reduces an API host to the registrable domain every ComfinoPay service of that environment shares,
     * so that the payment gateway host does not have to be configured separately from the API host.
     *
     * @param string|null $api_host
     *
     * @return string
     */
    private function getApplicationUrlDomain($api_host)
    {
        $host = parse_url((string) $api_host, PHP_URL_HOST);

        if (!is_string($host) || $host === '') {
            // A bare host name without a scheme is not recognized by parse_url() as a host component.
            $host = preg_replace('#^.*://|[:/].*$#', '', (string) $api_host);
        }

        $host = \Tools::strtolower(trim((string) $host));
        $labels = explode('.', $host);

        if (count($labels) < 2) {
            return $host;
        }

        return implode('.', array_slice($labels, -2));
    }

    /**
     * Private order message recording that the default financing offer was sent instead of the customer's selection,
     * and why.
     *
     * @param array|null $requested [type, term] submitted by the checkout, null when nothing usable arrived
     * @param array $used [type, term] sent to ComfinoPay
     * @param string $reason one of the LoanSelection::REASON_* constants
     * @param string|null $sdk_failure_reason failure reported by the payment window loader
     *
     * @return string
     */
    private function getSelectionMessage($requested, array $used, $reason, $sdk_failure_reason)
    {
        $offer_text = $this->module->l('%s, %d months');

        switch ($reason) {
            case LoanSelection::REASON_SDK_UNAVAILABLE:
                $reason_text = $this->module->l(
                    'The ComfinoPay payment window could not be loaded for the customer, so the default financing offer was used. The customer chooses the offer on the ComfinoPay pages.'
                );

                if ($sdk_failure_reason !== null) {
                    $reason_text .= ' ' . sprintf($this->module->l('Failure reported by the checkout: %s.'), $sdk_failure_reason);
                }

                break;

            case LoanSelection::REASON_INVALID:
                $reason_text = $this->module->l(
                    'The selected financing offer is not available for this order, so the default financing offer was used.'
                );

                break;

            default:
                $reason_text = $this->module->l(
                    'No financing offer selection arrived with the order, so the default financing offer was used.'
                );
        }

        return sprintf(
            $this->module->l('ComfinoPay: the financing offer was changed before the order was sent. Selected: %s. Used: %s. %s'),
            $requested !== null && $reason !== LoanSelection::REASON_SDK_UNAVAILABLE
                ? sprintf($offer_text, $requested[0], $requested[1])
                : $this->module->l('none'),
            sprintf($offer_text, $used[0], $used[1]),
            $reason_text
        );
    }

    // FIXME Implement proper logic for PrestaShop 1.6.
    private function redirectWithNotificationsPs16()
    {
        $notifications = json_encode(['error' => $this->errors]);

        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['notifications'] = $notifications;
        } else {
            setcookie('notifications', $notifications);
        }

        call_user_func_array(['Tools', 'redirect'], func_get_args());
    }

    /**
     * @param Address $address
     *
     * @return string[]
     */
    private function prepareCustomerNames(Address $address)
    {
        $first_name = trim(isset($address->firstname) ? $address->firstname : '');
        $last_name = trim(isset($address->lastname) ? $address->lastname : '');

        if (empty($last_name)) {
            $nameParts = explode(' ', $first_name);

            if (count($nameParts) > 1) {
                list($first_name, $last_name) = $nameParts;
            }
        }

        return [$first_name, $last_name];
    }

    /**
     * @param string $orderId
     * @param int $orderTotal
     * @param int $deliveryCost
     * @param int $loanTerm
     * @param string $loanType
     * @param array $cartItems
     * @param CustomerInterface $customer
     * @param string $returnUrl
     * @param string $notificationUrl
     * @param array|null $allowedProductTypes
     * @param int|null $deliveryNetCost
     * @param int|null $deliveryCostTaxRate
     * @param int|null $deliveryCostTaxValue
     * @param string|null $category
     * @param string|null $promoCode
     *
     * @return Comfino\Order\Order
     */
    private function createOrder(
        $orderId,
        $orderTotal,
        $deliveryCost,
        $loanTerm,
        $loanType,
        array $cartItems,
        CustomerInterface $customer,
        $returnUrl,
        $notificationUrl,
        $allowedProductTypes = null,
        $deliveryNetCost = null,
        $deliveryCostTaxRate = null,
        $deliveryCostTaxValue = null,
        $category = null,
        $promoCode = null
    ) {
        return new Comfino\Order\Order(
            $orderId,
            $returnUrl,
            new LoanParameters(
                $orderTotal,
                $loanTerm,
                $loanType,
                $allowedProductTypes
            ),
            new Comfino\Api\Cart(
                $cartItems,
                $orderTotal,
                $deliveryCost,
                $deliveryNetCost,
                $deliveryCostTaxRate,
                $deliveryCostTaxValue,
                $category
            ),
            $customer,
            $notificationUrl,
            null,
            null,
            null,
            $promoCode
        );
    }
}
