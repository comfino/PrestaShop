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

use Comfino\Common\Backend\Queue\ApiTransientErrorClassifier;
use Comfino\Common\Backend\Queue\QueueErrorDisposition;
use Comfino\Queue\CancelOrderHandler;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * A queued cancellation is sent with the API key of the shop that owns the order, never with the key of the request
 * that happens to run the drain, and is not sent at all once ComfinoPay has closed the order.
 */
class CancelOrderHandlerTest extends TestCase
{
    /** @var array<int, array{0: bool|null, 1: string|null, 2: string}> Credentials and order ID of each cancelOrder() call. */
    private $calls = [];

    protected function setUp()
    {
        parent::setUp();

        TestState::reset();

        $this->calls = [];
    }

    protected function tearDown()
    {
        TestState::reset();

        parent::tearDown();
    }

    public function testUnscopedRequestUsesCurrentConfiguration()
    {
        $this->createHandler()->execute(['orderId' => 'ABC123', 'idOrder' => 42]);

        $this->assertSame([[null, null, 'ABC123']], $this->calls);
    }

    public function testShopScopedRequestUsesThatShopsKey()
    {
        \Shop::$shopGroups = [2 => 1, 3 => 1];
        \Configuration::updateValue('COMFINO_API_KEY', 'global-production-key-0000');
        \Configuration::updateValue('COMFINO_API_KEY', 'shop2-production-key-00000', false, 1, 2);
        \Configuration::updateValue('COMFINO_API_KEY', 'shop3-production-key-00000', false, 1, 3);

        // The drain runs in shop 3's context; the item belongs to shop 2.
        \Shop::setShopContext(3);

        $this->createHandler()->executeForTenant(['orderId' => '42', 'idOrder' => 42], 's2');

        $this->assertSame([[false, 'shop2-production-key-00000', '42']], $this->calls);
    }

    public function testSandboxShopUsesSandboxKey()
    {
        \Shop::$shopGroups = [2 => 1];
        \Configuration::updateValue('COMFINO_IS_SANDBOX', '1', false, 1, 2);
        \Configuration::updateValue('COMFINO_API_KEY', 'shop2-production-key-00000', false, 1, 2);
        \Configuration::updateValue('COMFINO_SANDBOX_API_KEY', 'shop2-sandbox-key-0000000', false, 1, 2);

        $this->createHandler()->executeForTenant(['orderId' => '42', 'idOrder' => 42], 's2');

        $this->assertSame([[true, 'shop2-sandbox-key-0000000', '42']], $this->calls);
    }

    public function testShopKeyFallsBackToGlobalValue()
    {
        \Shop::$shopGroups = [2 => 1];
        \Configuration::updateValue('COMFINO_API_KEY', 'global-production-key-0000');

        $this->createHandler()->executeForTenant(['orderId' => '42', 'idOrder' => 42], 's2');

        $this->assertSame([[false, 'global-production-key-0000', '42']], $this->calls);
    }

    public function testMissingKeyIsRetried()
    {
        \Shop::$shopGroups = [2 => 1];

        try {
            $this->createHandler()->executeForTenant(['orderId' => '42', 'idOrder' => 42], 's2');
            $this->fail('Expected an exception.');
        } catch (\RuntimeException $e) {
            $this->assertSame(QueueErrorDisposition::RETRY, (new ApiTransientErrorClassifier())->classify('cancel_order', $e));
        }

        $this->assertSame([], $this->calls);
    }

    public function testEmptyOrderIdIsDropped()
    {
        try {
            $this->createHandler()->executeForTenant(['orderId' => '', 'idOrder' => 42], null);
            $this->fail('Expected an exception.');
        } catch (\InvalidArgumentException $e) {
            $this->assertSame(
                QueueErrorDisposition::DROP_PERMANENT,
                (new ApiTransientErrorClassifier())->classify('cancel_order', $e)
            );
        }

        $this->assertSame([], $this->calls);
    }

    public function testMalformedTenantKeyIsDropped()
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->createHandler()->executeForTenant(['orderId' => '42', 'idOrder' => 42], 's0; DROP');
    }

    /**
     * The order reached a terminal ComfinoPay state after the cancellation was queued, so the item completes without an
     * API call.
     */
    public function testOrderClosedSinceQueuedIsNotSent()
    {
        \Configuration::updateValue('COMFINO_REJECTED', 102);
        \Db::$valueResolver = static function ($sql) {
            return strpos($sql, 'id_order = 42') !== false ? '1' : false;
        };

        $this->createHandler()->executeForTenant(['orderId' => '42', 'idOrder' => 42], null);

        $this->assertSame([], $this->calls);
    }

    private function createHandler(): CancelOrderHandler
    {
        return new CancelOrderHandler(function ($sandboxMode, $apiKey) {
            return new CancelOrderClientSpy(function ($orderId) use ($sandboxMode, $apiKey) {
                $this->calls[] = [$sandboxMode, $apiKey, $orderId];
            });
        });
    }
}

class CancelOrderClientSpy
{
    /** @var callable */
    private $onCancel;

    public function __construct(callable $onCancel)
    {
        $this->onCancel = $onCancel;
    }

    public function cancelOrder($orderId)
    {
        ($this->onCancel)($orderId);
    }
}
