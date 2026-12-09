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

/**
 * Decides the response of the paywalltoken front controller: a fresh paywall auth token for the customer's own checkout.
 * The backend accepts a token for 15 minutes, so a checkout left open longer asks for a new one before the payment
 * window is built again.
 */
class PaywallTokenEndpoint
{
    /**
     * Runs the guards cheapest first and returns the HTTP status and the JSON body. Every failure is a bare 403 with an
     * empty object, never an error detail.
     *
     * @param string $request_method
     * @param bool $module_active
     * @param bool $cart_loaded
     * @param string $expected_token
     * @param string $posted_token
     * @param callable $is_available returns whether the ComfinoPay payment is offered for the current cart
     * @param callable $generate returns a new paywall auth token, or an empty string when it cannot be built
     *
     * @return array [int $status, array $body]
     */
    public static function respond(
        $request_method,
        $module_active,
        $cart_loaded,
        $expected_token,
        $posted_token,
        $is_available,
        $generate
    ) {
        $forbidden = [403, []];

        if ($request_method !== 'POST' || !$module_active || !$cart_loaded || !is_string($expected_token)  ||
            $expected_token === '' || !is_string($posted_token) || !hash_equals($expected_token, $posted_token)
        ) {
            return $forbidden;
        }

        try {
            if (!call_user_func($is_available)) {
                return $forbidden;
            }

            $auth_token = (string) call_user_func($generate);
        } catch (\Exception $e) {
            return $forbidden;
        } catch (\Throwable $e) {
            // PHP 7+ errors; on PHP 5.6 this clause never matches.
            return $forbidden;
        }

        return $auth_token !== '' ? [200, ['authToken' => $auth_token]] : $forbidden;
    }
}
