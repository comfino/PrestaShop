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

namespace Comfino\Queue;

use Comfino\Common\Backend\Queue\QueueDatabaseAdapterInterface;
use Comfino\Common\Backend\Queue\QueueSchema;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * PrestaShop database layer for the shared SqlRetryQueueStorage, which writes the SQL and wraps every failure here in a
 * QueueStorageException.
 *
 * The insert is built here rather than with Db::insert(): Db::insert() does not escape values, so every value goes
 * through quote() instead.
 */
final class PrestaShopQueueDatabaseAdapter implements QueueDatabaseAdapterInterface
{
    private const VALID_IDENTIFIER = '/^[A-Za-z0-9_]+$/';

    public function fetchAll($sql): array
    {
        $db = \Db::getInstance();
        // No query cache: the queue reads rows that change between two calls of the same drain.
        $rows = $db->executeS($sql, true, false);

        if (!is_array($rows)) {
            throw new \RuntimeException('Queue query failed: ' . $db->getMsgError());
        }

        return $rows;
    }

    public function execute($sql): int
    {
        $db = \Db::getInstance();

        if (!$db->execute($sql, false)) {
            throw new \RuntimeException('Queue statement failed: ' . $db->getMsgError());
        }

        return (int) $db->Affected_Rows();
    }

    public function insertIgnore($table, $row): ?int
    {
        if (preg_match(self::VALID_IDENTIFIER, $table) !== 1 || empty($row)) {
            throw new \InvalidArgumentException('Invalid queue insert.');
        }

        foreach (array_keys($row) as $column) {
            if (preg_match(self::VALID_IDENTIFIER, (string) $column) !== 1) {
                throw new \InvalidArgumentException('Invalid queue column name.');
            }
        }

        $this->execute(sprintf(
            'INSERT IGNORE INTO `%s` (`%s`) VALUES (%s)',
            $table,
            implode('`, `', array_keys($row)),
            implode(', ', array_map([$this, 'quote'], array_values($row)))
        ));

        $db = \Db::getInstance();

        // Nothing inserted: a row with the same dedup key is already queued.
        return $db->Affected_Rows() > 0 ? (int) $db->Insert_ID() : null;
    }

    public function quote($value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        // $html_ok = true: escape only. pSQL()'s default strips tags and converts new lines, which would alter the data.
        return "'" . \Db::getInstance()->escape((string) $value, true) . "'";
    }

    public function tableName(): string
    {
        return _DB_PREFIX_ . QueueSchema::TABLE;
    }
}
