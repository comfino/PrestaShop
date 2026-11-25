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

use Comfino\Api\PaywallTokenEndpoint;
use Comfino\Configuration\ConfigManager;
use Comfino\Extended\Auth\PaywallAuthTokenGenerator;
use Comfino\Main;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * POST comfino/paywalltoken: a fresh paywall auth token for the shopper's own cart. The backend accepts a token for 15
 * minutes, so a checkout left idle longer asks for a new one before it builds the paywall iframe again (the SDK reads
 * this URL from authTokenUrl in the checkout config). Same guards as the selection controller; never cached.
 */
class ComfinoPaywalltokenModuleFrontController extends ModuleFrontController
{
    public function postProcess(): void
    {
        parent::postProcess();

        header('Content-Type: application/json');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private', true);
        header('Pragma: no-cache', true);
        header('Expires: Wed, 11 Jan 1984 05:00:00 GMT', true);

        $module = $this->module;
        $cart = $this->context->cart;

        [$status, $body] = PaywallTokenEndpoint::respond(
            (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
            $module instanceof Comfino && $module->active,
            Validate::isLoadedObject($cart),
            (string) Tools::getToken(false),
            (string) Tools::getValue('token'),
            static function () use ($module, $cart) {
                return Main::paymentIsAvailable($module, $cart);
            },
            static function () {
                $widgetKey = (string)ConfigManager::getWidgetKey();
                $apiKey = (string)ConfigManager::getApiKey();

                return ($widgetKey !== '' && $apiKey !== '')
                    ? PaywallAuthTokenGenerator::generateAuthToken($widgetKey, $apiKey)
                    : '';
            }
        );

        http_response_code($status);

        exit(json_encode((object) $body));
    }
}
