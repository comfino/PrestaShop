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
 * What the module keeps per ComfinoPay order: the financing offer and the total sent when the order was created.
 *
 * PrestaShop has no order meta, so the module owns a small table. It feeds the order snapshot answered to status
 * notifications and the amount check before an order is marked paid.
 */
final class OrderRecord
{
    public const TABLE = 'comfino_order';

    public static function getTableName(): string
    {
        return _DB_PREFIX_ . self::TABLE;
    }

    public static function createTableSql(string $engine = 'InnoDB'): string
    {
        $engine = strcasecmp($engine, 'MyISAM') === 0 ? 'MyISAM' : 'InnoDB';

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
     * Creates the table unless it exists (install, upgrade, module reset).
     */
    public static function createTable(): bool
    {
        try {
            $engine = defined('_MYSQL_ENGINE_') ? (string) _MYSQL_ENGINE_ : 'InnoDB';

            return (bool) \Db::getInstance()->execute(self::createTableSql($engine), false);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function dropTable(): bool
    {
        try {
            return (bool) \Db::getInstance()->execute('DROP TABLE IF EXISTS `' . self::getTableName() . '`', false);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Stores the offer and the total (minor units) sent with the create-order request. A second save of the same order
     * replaces the first one and keeps the mismatch report mark.
     *
     * @param int|null $loanAmount Total sent to ComfinoPay in minor units, null when not known
     */
    public static function save(int $orderId, string $loanType, int $loanTerm, ?int $loanAmount): bool
    {
        if ($orderId <= 0) {
            return false;
        }

        try {
            return (bool) \Db::getInstance()->execute(
                'INSERT INTO `' . self::getTableName() . '` (`id_order`, `loan_type`, `loan_term`, `loan_amount`, `date_add`) VALUES (' .
                $orderId . ', \'' . pSQL(substr($loanType, 0, 64)) . '\', ' . max(0, min(65535, $loanTerm)) . ', ' .
                ($loanAmount !== null && $loanAmount >= 0 ? $loanAmount : 'NULL') . ', \'' . pSQL(date('Y-m-d H:i:s')) . '\') ' .
                'ON DUPLICATE KEY UPDATE `loan_type` = VALUES (`loan_type`), `loan_term` = VALUES (`loan_term`), ' .
                '`loan_amount` = VALUES (`loan_amount`)',
                false
            );
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * @return array{loan_type: string, loan_term: int, loan_amount: int|null, amount_mismatch_reported_at: string|null}|null
     */
    public static function get(int $orderId): ?array
    {
        if ($orderId <= 0) {
            return null;
        }

        try {
            $rows = \Db::getInstance()->executeS(
                'SELECT `loan_type`, `loan_term`, `loan_amount`, `amount_mismatch_reported_at` FROM `' .
                self::getTableName() . '` WHERE `id_order` = ' . $orderId
            );
        } catch (\Throwable $e) {
            return null;
        }

        if (!is_array($rows) || !isset($rows[0])) {
            return null;
        }

        return [
            'loan_type' => (string) $rows[0]['loan_type'],
            'loan_term' => (int) $rows[0]['loan_term'],
            'loan_amount' => $rows[0]['loan_amount'] !== null ? (int) $rows[0]['loan_amount'] : null,
            'amount_mismatch_reported_at' => $rows[0]['amount_mismatch_reported_at'] !== null
                ? (string) $rows[0]['amount_mismatch_reported_at']
                : null,
        ];
    }

    /**
     * Marks the amount mismatch of the order as reported, so a repeated notification adds no second message or report.
     */
    public static function markMismatchReported(int $orderId): bool
    {
        try {
            return (bool) \Db::getInstance()->execute(
                'UPDATE `' . self::getTableName() . '` SET `amount_mismatch_reported_at` = \'' . pSQL(date('Y-m-d H:i:s')) .
                '\' WHERE `id_order` = ' . $orderId,
                false
            );
        } catch (\Throwable $e) {
            return false;
        }
    }
}
