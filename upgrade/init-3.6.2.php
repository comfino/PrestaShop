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

require_once _PS_MODULE_DIR_ . 'comfino/src/AmountCheck.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/ErrorLogger.php';
require_once _PS_MODULE_DIR_ . 'comfino/src/OrderRecord.php';

/**
 * Creates the table of the offers and totals sent with the orders, starts the amount check and adds the shopper journey
 * statistics settings (off).
 *
 * @param Comfino $module
 *
 * @return bool
 */
function upgrade_module_3_6_2($module)
{
    if (!\Comfino\OrderRecord::createTable()) {
        \Comfino\ErrorLogger::logError('Upgrade 3.6.2', 'The order record table could not be created.');

        return false;
    }

    /* Orders placed before this moment have no recorded amount and are not checked; a later order without a record
       counts as a mismatch. Kept when already set, so a repeated upgrade does not move the start. */
    if ((int) Configuration::getGlobalValue(\Comfino\AmountCheck::OPTION_SINCE) <= 0) {
        Configuration::updateGlobalValue(\Comfino\AmountCheck::OPTION_SINCE, time());
    }

    /* Shopper journey statistics and the customers' consent checkbox: off until the merchant turns them on. Stored as
       0: on PrestaShop 1.6 updateValue() skips a missing key whose new value is false. */
    foreach (['COMFINO_PAYWALL_TRACKING_CONSENT', 'COMFINO_TRACKING_CONSENT_CONTROL'] as $option_name) {
        if (!Configuration::hasKey($option_name)) {
            Configuration::updateValue($option_name, 0);
        }
    }

    return true;
}
