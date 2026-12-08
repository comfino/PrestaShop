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

namespace Comfino\Order;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Decides whether a request may create an order in the payment front controller. Every checkout reaches it with a form
 * POST, so anything else is refused, and so is a POST that the browser marks as sent from another site. A link or
 * redirect on another site would otherwise turn a logged-in shopper's cart into an order, because the shop's cookie is
 * sent on a cross-site top-level navigation.
 *
 * There is no form token: one-page checkout modules that build their own POST would not send it.
 */
final class PaymentRequestGuard
{
    /**
     * @param string $requestMethod HTTP method of the request
     * @param string|null $secFetchSite Value of the Sec-Fetch-Site header, null when the browser sends none (older
     *                                  browsers), which is allowed
     */
    public static function isAllowed(string $requestMethod, ?string $secFetchSite): bool
    {
        if (strtoupper(trim($requestMethod)) !== 'POST') {
            return false;
        }

        // same-origin, same-site and none (typed or bookmarked by the shopper) are allowed.
        return $secFetchSite === null || strtolower(trim($secFetchSite)) !== 'cross-site';
    }
}
