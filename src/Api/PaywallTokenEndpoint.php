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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Decides the response of the paywalltoken front controller: a fresh paywall auth token for the shopper's own checkout.
 */
final class PaywallTokenEndpoint
{
    /**
     * Runs the guards cheapest first and returns the HTTP status and the JSON body. Every failure is a bare 403 with an
     * empty object, never an error detail.
     *
     * @param callable $paymentIsAvailable Returns whether the ComfinoPay payment is offered for the current cart
     * @param callable $generateToken Returns a new paywall auth token, or an empty string when it cannot be built
     *
     * @return array{0: int, 1: array<string, string>}
     */
    public static function respond(
        string $requestMethod,
        bool $moduleActive,
        bool $cartLoaded,
        string $expectedToken,
        string $postedToken,
        callable $paymentIsAvailable,
        callable $generateToken
    ): array {
        $forbidden = [403, []];

        if ($requestMethod !== 'POST' || !$moduleActive || !$cartLoaded || $expectedToken === '' || !hash_equals($expectedToken, $postedToken)) {
            return $forbidden;
        }

        try {
            if (!$paymentIsAvailable()) {
                return $forbidden;
            }

            $authToken = (string) $generateToken();
        } catch (\Throwable $e) {
            return $forbidden;
        }

        return $authToken !== '' ? [200, ['authToken' => $authToken]] : $forbidden;
    }
}
