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

namespace Comfino\Tests\Unit\Queue;

use Comfino\Common\Backend\Queue\QueuedRequest;
use Comfino\Common\Backend\Queue\QueueStorageException;
use Comfino\Common\Backend\Queue\SqlRetryQueueStorage;
use Comfino\Queue\PrestaShopQueueDatabaseAdapter;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * The PrestaShop database layer under the shared queue storage: escaping, the dedup insert, and failures that must
 * reach the storage as exceptions (the caller then falls back to a direct cancellation).
 */
class PrestaShopQueueDatabaseAdapterTest extends TestCase
{
    public function testTableName()
    {
        $this->assertSame('ps_comfino_request_queue', (new PrestaShopQueueDatabaseAdapter())->tableName());
    }

    public function testQuote()
    {
        $adapter = new PrestaShopQueueDatabaseAdapter();

        $this->assertSame('NULL', $adapter->quote(null));
        $this->assertSame('42', $adapter->quote(42));
        $this->assertSame('1', $adapter->quote(true));
        $this->assertSame("'s1'", $adapter->quote('s1'));
        $this->assertSame("'x\\' OR 1=1 -- '", $adapter->quote("x' OR 1=1 -- "));
    }

    public function testInsertIgnoreReturnsId()
    {
        \Db::$insertId = 17;

        $id = (new PrestaShopQueueDatabaseAdapter())->insertIgnore(
            'ps_comfino_request_queue',
            ['operation_type' => 'cancel_order', 'tenant_key' => null, 'attempts' => 1]
        );

        $this->assertSame(17, $id);
        $this->assertSame(
            ["INSERT IGNORE INTO `ps_comfino_request_queue` (`operation_type`, `tenant_key`, `attempts`) VALUES ('cancel_order', NULL, 1)"],
            \Db::$executed
        );
    }

    public function testInsertIgnoreOfDuplicateReturnsNull()
    {
        \Db::$affectedRows = 0;

        $this->assertNull((new PrestaShopQueueDatabaseAdapter())->insertIgnore('ps_comfino_request_queue', ['attempts' => 0]));
    }

    public function testInsertIgnoreRejectsUnsafeColumn()
    {
        $this->expectException(\InvalidArgumentException::class);

        (new PrestaShopQueueDatabaseAdapter())->insertIgnore('ps_comfino_request_queue', ['attempts` = 1; --' => 0]);
    }

    public function testFailedStatementThrows()
    {
        \Db::$executeResult = false;

        $this->expectException(\RuntimeException::class);

        (new PrestaShopQueueDatabaseAdapter())->execute('DELETE FROM `ps_comfino_request_queue` WHERE request_id = 1');
    }

    public function testFailedQueryThrows()
    {
        \Db::$rowsResolver = static function () {
            return false;
        };

        $this->expectException(\RuntimeException::class);

        (new PrestaShopQueueDatabaseAdapter())->fetchAll('SELECT request_id FROM `ps_comfino_request_queue`');
    }

    public function testMissingTableReachesStorageAsQueueStorageException()
    {
        \Db::$executeResult = false;

        $this->expectException(QueueStorageException::class);

        (new SqlRetryQueueStorage(new PrestaShopQueueDatabaseAdapter()))->enqueue(
            QueuedRequest::create('cancel_order', ['orderId' => '42', 'idOrder' => 42], time(), 's1')
        );
    }

    public function testEnqueuePersistsRedactedLastErrorAndBackoff()
    {
        $request = QueuedRequest::create('cancel_order', ['orderId' => '42', 'idOrder' => 42], 1700000000, 's1')
            ->withAttemptFailure('Request failed for jan.kowalski@example.com: ' . str_repeat('x', 1000), 1700000060);

        (new SqlRetryQueueStorage(new PrestaShopQueueDatabaseAdapter()))->enqueue($request);

        $this->assertCount(1, \Db::$executed);
        $sql = \Db::$executed[0];

        $this->assertContains('INSERT IGNORE INTO `ps_comfino_request_queue`', $sql);
        $this->assertNotContains('jan.kowalski@example.com', $sql);
        $this->assertContains("'s1'", $sql);
        // attempts = 1 and available_at as given: the failed inline attempt counts, and its backoff is kept.
        $this->assertRegExp('/, 1, /', $sql);
        $this->assertContains('1700000060', $sql);
        $this->assertLessThan(1100, strlen($sql));
    }

    protected function setUp()
    {
        parent::setUp();

        TestState::reset();
    }

    protected function tearDown()
    {
        TestState::reset();

        parent::tearDown();
    }
}
