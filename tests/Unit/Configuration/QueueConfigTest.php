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

namespace Comfino\Tests\Unit\Configuration;

use Comfino\Configuration\ConfigManager;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * Queue settings stay install-wide and out of remote reach, are clamped on read, and the shop scope string the queue
 * stores as its tenant key reads back to the right configuration row.
 */
class QueueConfigTest extends TestCase
{
    /**
     * The queue options are install-wide and never remotely writable.
     */
    public function testQueueOptionsAreGlobalAndNotRemotelyWritable()
    {
        $this->assertCount(8, ConfigManager::RETRY_QUEUE_CONFIG_OPTIONS);

        foreach (ConfigManager::RETRY_QUEUE_CONFIG_OPTIONS as $optionName) {
            $this->assertContains($optionName, ConfigManager::GLOBAL_CONFIG_OPTIONS, $optionName);
            $this->assertNotContains($optionName, ConfigManager::ACCESSIBLE_CONFIG_OPTIONS, $optionName);
            $this->assertArrayHasKey($optionName, ConfigManager::CONFIG_OPTIONS['hidden_settings'], $optionName);
            $this->assertNotNull(ConfigManager::getDefaultValue($optionName), $optionName);
        }
    }

    public function testDefaults()
    {
        $this->assertTrue(ConfigManager::isRetryQueueEnabled());
        $this->assertSame(
            ['max_attempts' => 10, 'batch_size' => 20, 'cooldown' => 300, 'base_delay' => 60, 'max_delay' => 3600],
            ConfigManager::getRetryQueueOptions()
        );
        $this->assertSame([1, 2, 1], ConfigManager::getQueueTransportOptions());
    }

    public function testStoredValuesAreCastAndClamped()
    {
        \Configuration::updateValue('COMFINO_RETRY_QUEUE_MAX_ATTEMPTS', '0');
        \Configuration::updateValue('COMFINO_RETRY_QUEUE_BATCH_SIZE', '100000');
        \Configuration::updateValue('COMFINO_RETRY_QUEUE_COOLDOWN', '-5');
        \Configuration::updateValue('COMFINO_RETRY_QUEUE_BASE_DELAY', '120');
        \Configuration::updateValue('COMFINO_RETRY_QUEUE_MAX_DELAY', '30');
        \Configuration::updateValue('COMFINO_API_QUEUE_CONNECT_TIMEOUT', '4');
        \Configuration::updateValue('COMFINO_API_QUEUE_TIMEOUT', '1');

        $this->assertSame(
            ['max_attempts' => 1, 'batch_size' => 100, 'cooldown' => 0, 'base_delay' => 120, 'max_delay' => 120],
            ConfigManager::getRetryQueueOptions()
        );
        // Never more than one attempt, and the transfer timeout always above the connect timeout.
        $this->assertSame([4, 5, 1], ConfigManager::getQueueTransportOptions());
    }

    public function testQueueCanBeSwitchedOff()
    {
        \Configuration::updateValue('COMFINO_RETRY_QUEUE_ENABLED', '0');

        $this->assertFalse(ConfigManager::isRetryQueueEnabled());
    }

    public function testShopScopeWithoutMultistore()
    {
        $this->assertNull(ConfigManager::getShopScope(3));
    }

    public function testShopScopeRoundTrip()
    {
        \Shop::setShopContext(1);
        \Shop::$shopGroups = [3 => 2];

        $this->assertSame('s3', ConfigManager::getShopScope(3));
        $this->assertSame([2, 3], ConfigManager::resolveScope('s3'));
        $this->assertSame([4, null], ConfigManager::resolveScope('g4'));
        $this->assertSame([null, null], ConfigManager::resolveScope(''));
    }

    public function testShopScopeMatchesTheConfigurationScope()
    {
        \Shop::setShopContext(5, 2);

        $this->assertSame(ConfigManager::getCurrentScope(), ConfigManager::getShopScope(5));
    }

    /**
     * @dataProvider invalidScopeProvider
     */
    public function testInvalidScopeRejected($scope)
    {
        $this->expectException(\InvalidArgumentException::class);

        ConfigManager::resolveScope($scope);
    }

    public function invalidScopeProvider()
    {
        return [['s0'], ['s'], ['x3'], ['s3 '], ["s3\n"], ['s-1'], ['g01']];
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
