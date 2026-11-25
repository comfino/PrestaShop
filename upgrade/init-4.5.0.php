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
 * @author    PrestaShop SA and Contributors <contact@prestashop.com>
 * @copyright Since 2007 PrestaShop SA and Contributors
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License (OSL 3.0)
 */

use Comfino\Configuration\PaymentTextRebrand;
use Comfino\Main;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * @return bool
 */
function upgrade_module_4_5_0(Comfino $module)
{
    if (!$module->checkEnvironment()) {
        return false;
    }

    /* Payment text rebrand, compared trimmed and extended to the long defaults of earlier versions: only a known old
       default is rewritten, per shop scope. A merchant's own text is never touched. */
    foreach (array_merge([0], Shop::getShops(false, null, true) ?: []) as $shopId) {
        $groupId = $shopId ? (int) Shop::getGroupFromShop((int) $shopId) : null;
        $shopId = $shopId ? (int) $shopId : null;

        if (Configuration::hasKey('COMFINO_PAYMENT_TEXT', null, $groupId, $shopId) &&
            PaymentTextRebrand::isOldDefault(Configuration::get('COMFINO_PAYMENT_TEXT', null, $groupId, $shopId))
        ) {
            Configuration::updateValue('COMFINO_PAYMENT_TEXT', PaymentTextRebrand::NEW_TEXT, false, $groupId, $shopId);
        }
    }

    Main::updateUpgradeLog('Upgrade script for 4.5.0 executed.');

    return true;
}
