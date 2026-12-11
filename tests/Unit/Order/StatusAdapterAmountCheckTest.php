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

namespace Comfino\Tests\Unit\Order;

use Comfino\Common\Shop\Order\StatusApplicationContext;
use Comfino\Common\Shop\Order\StatusNotificationData;
use Comfino\Configuration\ConfigManager;
use Comfino\Order\AmountCheck;
use Comfino\Order\OrderRecord;
use Comfino\Order\StatusAdapter;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * The status notification answer (order snapshot) and the amount check before an order is marked paid.
 */
class StatusAdapterAmountCheckTest extends TestCase
{
    const ACCEPTED_STATE = 101;

    /** @var array|null Row answered for the order record. */
    private $record;

    /** @var array[] Reports sent. */
    private $reports = [];

    public function testMatchingAmountMarksTheOrderPaid()
    {
        $this->accept(new StatusNotificationData(12000, null, 12000, 12, 'INSTALLMENTS_ZERO_PERCENT', 'PLN'));

        $this->assertMarkedPaid();
        $this->assertSame([], $this->reports);
        $this->assertSame([], \Message::$added);
    }

    public function testOrderPaysWhenTheReportedOrderAmountEqualsTheTotal()
    {
        $this->accept(new StatusNotificationData(12000, 1000, 11000, 12, 'INSTALLMENTS_ZERO_PERCENT', 'PLN'));

        $this->assertMarkedPaid();
        $this->assertSame([], $this->reports);
    }

    public function testMismatchLeavesTheStateAddsAMessageAndReportsOnce()
    {
        $this->record['loan_amount'] = 10000;

        $this->accept();

        $this->assertStateUnchanged();
        $this->assertCount(1, \Message::$added);
        $this->assertSame(1, \Message::$added[0]['private']);
        $this->assertSame(5, \Message::$added[0]['id_order']);
        $this->assertCount(1, $this->reports);
        $this->assertSame(AmountCheck::REPORT_CODE, $this->reports[0][0]);
        $this->assertSame('externalId=XKTARQXWV; sent=10000; total=12000; orderAmount=none; currency=PLN; notifiedCurrency=none', $this->reports[0][1]);
        $this->assertContains(
            'UPDATE `ps_comfino_order` SET `amount_mismatch_reported_at`',
            implode("\n", \Db::$executed)
        );
    }

    public function testRepeatedMismatchAddsNoSecondMessageOrReport()
    {
        $this->record['loan_amount'] = 10000;
        $this->record['amount_mismatch_reported_at'] = '2026-12-02 10:05:00';

        $this->accept();

        $this->assertStateUnchanged();
        $this->assertSame([], \Message::$added);
        $this->assertSame([], $this->reports);
    }

    public function testReportedOrderAmountMismatchIsDetected()
    {
        $this->accept(new StatusNotificationData(9000, null, 9000, 12, 'INSTALLMENTS_ZERO_PERCENT', 'PLN'));

        $this->assertStateUnchanged();
        $this->assertCount(1, $this->reports);
        $this->assertSame('externalId=XKTARQXWV; sent=12000; total=12000; orderAmount=9000; currency=PLN; notifiedCurrency=PLN', $this->reports[0][1]);
    }

    public function testCurrencyMismatchShowsTheReportedAmountInItsOwnCurrency()
    {
        $this->accept(new StatusNotificationData(12000, null, 12000, 12, 'INSTALLMENTS_ZERO_PERCENT', 'EUR'));

        $this->assertStateUnchanged();
        $this->assertCount(1, \Message::$added);
        $this->assertContains('120.00 EUR', \Message::$added[0]['message']);
        $this->assertCount(1, $this->reports);
        $this->assertSame(
            'externalId=XKTARQXWV; sent=12000; total=12000; orderAmount=12000; currency=PLN; notifiedCurrency=EUR',
            $this->reports[0][1]
        );
    }

    public function testOrderBeforeTheCheckWithoutARecordIsNotBlocked()
    {
        $this->record = null;
        \Order::$orders[5]->date_add = '2026-11-01 10:00:00';

        $this->accept();

        $this->assertMarkedPaid();
        $this->assertSame([], $this->reports);
        $this->assertSame([], \Message::$added);
    }

    public function testOrderAfterTheCheckWithoutARecordIsAMismatch()
    {
        $this->record = null;

        $this->accept();

        $this->assertCount(1, $this->reports);
        $this->assertSame('externalId=XKTARQXWV; sent=none; total=12000; orderAmount=none; currency=PLN; notifiedCurrency=none', $this->reports[0][1]);
    }

    public function testSnapshotCarriesTheCartTotalsAndTheStoredOffer()
    {
        $snapshot = $this->adapter()->getOrderSnapshot(5)->toArray();

        $this->assertSame('Test status', $snapshot['orderStatus']);
        $this->assertSame(12000, $snapshot['order']['totalAmount']);
        $this->assertSame('PLN', $snapshot['order']['currency']);
        $this->assertSame('INSTALLMENTS_ZERO_PERCENT', $snapshot['order']['loanType']);
        $this->assertSame(12, $snapshot['order']['loanTerm']);
        $this->assertSame(12000, $snapshot['cart']['totalAmount']);
    }

    public function testSnapshotOfAnOrderWithoutARecordHasNullOffer()
    {
        $this->record = null;

        $snapshot = $this->adapter()->getOrderSnapshot(5)->toArray();

        $this->assertNull($snapshot['order']['loanType']);
        $this->assertNull($snapshot['order']['loanTerm']);
    }

    public function testOrderRecordSqlIsEscapedAndUpsertsOnce()
    {
        \Db::$executed = [];

        OrderRecord::save(5, "BAD'TYPE", 12, 12000);

        $this->assertCount(1, \Db::$executed);
        $this->assertContains('ON DUPLICATE KEY UPDATE', \Db::$executed[0]);
        $this->assertContains("BAD\\'TYPE", \Db::$executed[0]);
        $this->assertContains('CREATE TABLE IF NOT EXISTS `ps_comfino_order`', OrderRecord::createTableSql());
    }

    public function testOrderTableLifecycleIsWiredIntoInstallUpgradeResetAndUninstall()
    {
        $root = __DIR__ . '/../../..';
        $main = file_get_contents($root . '/src/Main.php');

        $this->assertSame(2, substr_count($main, 'OrderRecord::createTable()'), 'install and reset');
        $this->assertContains('OrderRecord::dropTable()', $main);
        $this->assertContains('AmountCheck::OPTION_SINCE', $main);

        $upgrade = file_get_contents($root . '/upgrade/init-4.5.0.php');

        $this->assertSame(1, substr_count($upgrade, 'OrderRecord::createTable()'));
        $this->assertContains('AmountCheck::OPTION_SINCE', $upgrade);
        $this->assertContains('CREATE TABLE IF NOT EXISTS', OrderRecord::createTableSql());
    }

    public function testPaymentControllerRecordsTheTotalSentBeforeTheRequest()
    {
        $controller = file_get_contents(__DIR__ . '/../../../controllers/front/payment.php');

        $this->assertLessThan(
            strpos($controller, '->createOrder($order)'),
            strpos($controller, 'OrderRecord::save((int) $this->module->currentOrder')
        );
    }

    protected function setUp()
    {
        parent::setUp();

        TestState::reset();

        $this->record = ['loan_type' => 'INSTALLMENTS_ZERO_PERCENT', 'loan_term' => 12, 'loan_amount' => 12000, 'amount_mismatch_reported_at' => null];
        $this->reports = [];

        \Message::$added = [];
        \Order::$orders = [];
        \Order::$stateChanges = [];
        \Configuration::updateValue('COMFINO_ACCEPTED', self::ACCEPTED_STATE);
        \Configuration::updateGlobalValue(AmountCheck::OPTION_SINCE, (string) (strtotime('2026-12-01 00:00:00')));

        \Db::$rowsResolver = function () {
            return $this->record === null ? [] : [$this->record];
        };

        $order = new \Order();
        $order->id = 5;
        $order->reference = 'XKTARQXWV';
        $order->total_paid = 120.0;
        $order->total_paid_tax_incl = 120.0;
        $order->productsWithTaxes = 120.0;
        $order->productsWithoutTaxes = 120.0;
        $order->date_add = '2026-12-02 10:00:00';
        \Order::$orders[5] = $order;
    }

    protected function tearDown()
    {
        \Order::$orders = [];
        \Db::$rowsResolver = null;

        parent::tearDown();
    }

    private function adapter(): StatusAdapter
    {
        return new StatusAdapter(
            function ($code, $message) {
                $this->reports[] = [$code, $message];
            },
            static function ($text) {
                return $text;
            }
        );
    }

    private function accept(?StatusNotificationData $data = null): void
    {
        $adapter = $this->adapter();

        StatusApplicationContext::forScope(ConfigManager::getCurrentScope())->apply(
            static function () use ($adapter) {
                $adapter->setStatus(5, 'ACCEPTED');
            },
            $data
        );
    }

    private function assertMarkedPaid()
    {
        $this->assertContains([5, self::ACCEPTED_STATE], \Order::$stateChanges);
    }

    private function assertStateUnchanged()
    {
        $this->assertSame([], \Order::$stateChanges);
    }
}
