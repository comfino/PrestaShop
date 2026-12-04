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

use Comfino\Configuration\ConfigManager;
use Comfino\Configuration\PaymentTextRebrand;
use Comfino\Main;
use Comfino\Order\AmountCheck;
use Comfino\Order\OrderRecord;
use Comfino\Order\ShopStatusManager;
use Comfino\PluginShared\CacheManager;
use Comfino\Queue\QueueBootstrap;
use Comfino\Update\InstallManifest;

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

    /* Rename the custom order statuses in place: "(Comfino)" -> "(ComfinoPay)". Repeated from 4.4.0 for shops whose
       4.4.0 upgrade script never ran (files copied over the module); a status that already has the new name is
       rewritten with the same values. */
    $statusStats = ShopStatusManager::updateCustomOrderStatuses($module);

    if ($statusStats['statuses_update_failed'] > 0) {
        Main::updateUpgradeLog(sprintf('Order statuses not renamed: %d.', $statusStats['statuses_update_failed']));
    }

    // Outbound request queue: table and install-wide settings (stored in the global row, like every queue option).
    if (!QueueBootstrap::createTable()) {
        Main::updateUpgradeLog('Request queue table not created: order cancellations are sent without retries.');
    }

    /* Per-order record of the offer and total sent (status notification snapshot, amount check). Orders placed before
       this upgrade have no record, so the amount check starts now and skips them. */
    if (!OrderRecord::createTable()) {
        Main::updateUpgradeLog('Order record table not created: the amount check cannot compare with the amount sent.');
    }

    if (!Configuration::hasKey(AmountCheck::OPTION_SINCE, null, 0, 0)) {
        Configuration::updateGlobalValue(AmountCheck::OPTION_SINCE, (string) time());
    }

    foreach (ConfigManager::RETRY_QUEUE_CONFIG_OPTIONS as $optionName) {
        if (!Configuration::hasKey($optionName, null, 0, 0)) {
            Configuration::updateValue($optionName, ConfigManager::getDefaultValue($optionName), false, 0, 0);
        }
    }

    /* Checkout payment label: an existing shop keeps showing its payment text (new installations start with the
       financial product names, falling back to the text while none is selected). */
    if (!Configuration::hasKey('COMFINO_PAYMENT_TEXT_ENABLED')) {
        Configuration::updateValue('COMFINO_PAYMENT_TEXT_ENABLED', true);
    }

    foreach ([
        'COMFINO_CHECKOUT_PRODUCT_TYPES' => '',
        'COMFINO_WIDGET_DISABLE_BANNER' => false,
        'COMFINO_WIDGET_CALCULATOR_TRIGGER_SELECTOR' => '',
        'COMFINO_TRACKING_CONSENT_CONTROL' => false
    ] as $optionName => $defaultValue) {
        if (!Configuration::hasKey($optionName)) {
            Configuration::updateValue($optionName, $defaultValue);
        }
    }

    try {
        // Cached product type lists are read again with their public names (checkout payment label).
        CacheManager::getCachePool()->clear();
    } catch (Throwable $e) {
        // The cache expires on its own.
    }

    // Hourly drain through the "Cron tasks manager" module, when the shop uses it.
    if (!$module->registerHook('actionCronJob')) {
        Main::updateUpgradeLog('Hook actionCronJob not registered.');
    }

    $moduleDir = _PS_MODULE_DIR_ . $module->name;

    /* PrestaShop's upgrade copies the new package over the old module and never deletes a file the new package no
       longer ships. Remove those files: the PHP files under src/ and controllers/ that the package manifest does not
       list (none without a manifest of this version), and controllers/front/script.php, removed in 4.4.0. */
    $obsoleteFiles = InstallManifest::getObsoleteFiles($moduleDir, $module->version);

    if (!in_array('controllers/front/script.php', $obsoleteFiles, true)) {
        $obsoleteFiles[] = 'controllers/front/script.php';
    }

    $realModuleDir = realpath($moduleDir);

    foreach ($obsoleteFiles as $relativePath) {
        $filePath = realpath($moduleDir . '/' . $relativePath);

        // Only regular files inside the module tree.
        if ($filePath === false || $realModuleDir === false || strpos($filePath, $realModuleDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($filePath)) {
            continue;
        }

        if (@unlink($filePath)) {
            Main::updateUpgradeLog("Obsolete file removed: $relativePath");
        } else {
            Main::updateUpgradeLog("Obsolete file could not be removed: $relativePath");
        }
    }

    /* Drop stale opcache entries for the module tree, so an upgrade cannot leave old src/ files running under the new
       comfino.php. */
    if (function_exists('opcache_invalidate')) {
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($moduleDir, FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    @opcache_invalidate($file->getPathname(), true);
                }
            }
        } catch (Throwable $e) {
            // Best effort only.
        }
    }

    Main::updateUpgradeLog('Upgrade script for 4.5.0 executed.');

    return true;
}
