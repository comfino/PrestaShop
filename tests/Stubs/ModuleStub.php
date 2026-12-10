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

/**
 * Minimal `Module` / `Comfino` doubles for tests that reach Main::translate() (API error reporting). Declared only when
 * the real classes are not loaded.
 */

if (!class_exists('Module', false)) {
    class Module
    {
        /** @var string[] Names of the modules reported as installed. */
        public static $installedModules = [];
        /** @var string[] Names of the modules reported as enabled. */
        public static $enabledModules = [];

        public static function getInstanceByName($name)
        {
            return new Comfino();
        }

        public static function isInstalled($name)
        {
            return in_array($name, self::$installedModules, true);
        }

        public static function isEnabled($name)
        {
            return in_array($name, self::$enabledModules, true);
        }
    }
}

if (!class_exists('Comfino', false)) {
    class Comfino extends Module
    {
        public function l($string)
        {
            return $string;
        }
    }
}
