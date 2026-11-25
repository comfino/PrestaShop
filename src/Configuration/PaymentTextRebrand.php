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

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The payment method text defaults shipped before the ComfinoPay rebrand. The upgrade rewrites a stored text to
 * ComfinoPay only when it is one of them (compared trimmed); a merchant's own wording is never touched.
 */
final class PaymentTextRebrand
{
    const NEW_TEXT = 'ComfinoPay';

    const OLD_DEFAULT_TEXTS = [
        'Comfino',
        '(Raty | Kup Teraz, Zapłać Później | Finansowanie dla Firm)',
        'Comfino (Raty | Kup Teraz, Zapłać Później | Finansowanie dla Firm)',
    ];

    /**
     * @param mixed $storedText
     */
    public static function isOldDefault($storedText): bool
    {
        return is_string($storedText) && in_array(trim($storedText), self::OLD_DEFAULT_TEXTS, true);
    }
}
