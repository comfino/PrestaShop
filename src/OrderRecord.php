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
 * The financing offer and the total (grosze) sent with the create-order request, one row per order. Answered in the
 * status notification and checked before an order is marked paid. Same table and schema as the 4.x line, so an upgrade
 * to 4.x keeps the rows. No method throws: a database problem returns false or null.
 */
class OrderRecord
{
    const TABLE = 'comfino_order';

    /**
     * @return string
     */
    public static function getTableName()
    {
        return _DB_PREFIX_ . self::TABLE;
    }

    /**
     * @return string
     */
    public static function getCreateTableSql()
    {
        $engine = defined('_MYSQL_ENGINE_') && strcasecmp((string) _MYSQL_ENGINE_, 'MyISAM') === 0 ? 'MyISAM' : 'InnoDB';

        return 'CREATE TABLE IF NOT EXISTS `' . self::getTableName() . '` ('
            . '`id_order` INT UNSIGNED NOT NULL, '
            . '`loan_type` VARCHAR(64) NOT NULL DEFAULT \'\', '
            . '`loan_term` SMALLINT UNSIGNED NOT NULL DEFAULT 0, '
            . '`loan_amount` INT UNSIGNED NULL DEFAULT NULL, '
            . '`amount_mismatch_reported_at` DATETIME NULL DEFAULT NULL, '
            . '`date_add` DATETIME NOT NULL, '
            . 'PRIMARY KEY (`id_order`)'
            . ') ENGINE=' . $engine . ' DEFAULT CHARSET=utf8';
    }

    /**
     * Creates the table unless it exists (install, upgrade).
     *
     * @return bool
     */
    public static function createTable()
    {
        try {
            return (bool) \Db::getInstance()->execute(self::getCreateTableSql(), false);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * @return bool
     */
    public static function dropTable()
    {
        try {
            return (bool) \Db::getInstance()->execute('DROP TABLE IF EXISTS `' . self::getTableName() . '`', false);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Stores the offer and the total sent with the order. A second save of the same order replaces the first one and
     * keeps the mismatch report mark.
     *
     * @param int $order_id
     * @param string $loan_type
     * @param int $loan_term
     * @param int|null $loan_amount total sent to ComfinoPay in grosze, null when not known
     *
     * @return bool
     */
    public static function save($order_id, $loan_type, $loan_term, $loan_amount)
    {
        $order_id = (int) $order_id;

        if ($order_id <= 0) {
            return false;
        }

        $loan_amount = $loan_amount !== null && (int) $loan_amount >= 0 ? (string) (int) $loan_amount : 'NULL';

        try {
            return (bool) \Db::getInstance()->execute(
                'INSERT INTO `' . self::getTableName() . '` (`id_order`, `loan_type`, `loan_term`, `loan_amount`, `date_add`) ' .
                'VALUES (' . $order_id . ', \'' . pSQL(substr((string) $loan_type, 0, 64)) . '\', ' .
                max(0, min(65535, (int) $loan_term)) . ', ' . $loan_amount . ', \'' . pSQL(date('Y-m-d H:i:s')) . '\') ' .
                'ON DUPLICATE KEY UPDATE `loan_type` = VALUES(`loan_type`), `loan_term` = VALUES(`loan_term`), ' .
                '`loan_amount` = VALUES(`loan_amount`)',
                false
            );
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * @param int $order_id
     *
     * @return array|null ['loan_type' => string, 'loan_term' => int, 'loan_amount' => int|null,
     *                    'amount_mismatch_reported_at' => string|null], null when there is no row
     */
    public static function get($order_id)
    {
        $order_id = (int) $order_id;

        if ($order_id <= 0) {
            return null;
        }

        try {
            $row = \Db::getInstance()->getRow(
                'SELECT `loan_type`, `loan_term`, `loan_amount`, `amount_mismatch_reported_at` FROM `' .
                self::getTableName() . '` WHERE `id_order` = ' . $order_id,
                false
            );
        } catch (\Exception $e) {
            return null;
        }

        if (!is_array($row) || !count($row)) {
            return null;
        }

        return [
            'loan_type' => (string) $row['loan_type'],
            'loan_term' => (int) $row['loan_term'],
            'loan_amount' => $row['loan_amount'] !== null ? (int) $row['loan_amount'] : null,
            'amount_mismatch_reported_at' => $row['amount_mismatch_reported_at'] !== null
                ? (string) $row['amount_mismatch_reported_at']
                : null,
        ];
    }

    /**
     * Marks the amount mismatch of the order as reported, so a repeated notification adds no second message or report.
     *
     * @param int $order_id
     *
     * @return bool
     */
    public static function markMismatchReported($order_id)
    {
        try {
            return (bool) \Db::getInstance()->execute(
                'UPDATE `' . self::getTableName() . '` SET `amount_mismatch_reported_at` = \'' .
                pSQL(date('Y-m-d H:i:s')) . '\' WHERE `id_order` = ' . (int) $order_id,
                false
            );
        } catch (\Exception $e) {
            return false;
        }
    }
}
