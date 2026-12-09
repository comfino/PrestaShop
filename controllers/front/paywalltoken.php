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
require_once _PS_MODULE_DIR_ . 'comfino/src/PaywallAuthTokenGenerator.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/PaywallTokenEndpoint.php';

use Comfino\Api;

/**
 * POST comfino/paywalltoken: a fresh paywall auth token for the customer's own cart. The backend accepts a token for 15
 * minutes, so a checkout left open longer asks for a new one before it builds the payment window again (the SDK reads
 * this URL from authTokenUrl in the checkout config). Never cached; every refusal is a bare 403.
 */
class ComfinoPaywalltokenModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        parent::postProcess();

        header('Content-Type: application/json');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private', true);
        header('Pragma: no-cache', true);
        header('Expires: Wed, 11 Jan 1984 05:00:00 GMT', true);

        $module = $this->module;
        $cart = $this->context->cart;

        list($status, $body) = Comfino\PaywallTokenEndpoint::respond(
            isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '',
            $module instanceof Comfino && $module->active,
            Validate::isLoadedObject($cart),
            (string) Tools::getToken(false),
            (string) Tools::getValue('token', ''),
            static function () use ($module, $cart) {
                return $module->isPaymentAvailable($cart);
            },
            static function () {
                $widget_key = (string) Configuration::get('COMFINO_WIDGET_KEY');
                $api_key = (string) Api::getApiKey();

                return $widget_key !== '' && $api_key !== ''
                    ? Comfino\PaywallAuthTokenGenerator::generateAuthToken($widget_key, $api_key)
                    : '';
            }
        );

        http_response_code($status);

        exit(json_encode((object) $body));
    }
}
