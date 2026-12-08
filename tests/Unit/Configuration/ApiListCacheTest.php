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

use Comfino\Api\ApiClient;
use Comfino\Common\Backend\Factory\ApiClientFactory;
use Comfino\Configuration\SettingsManager;
use Comfino\PluginShared\CacheManager;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Stubs/ModuleStub.php';

/**
 * Product types, widget types and creditors: cached with a jittered fallback lifetime, failed calls remembered for a few
 * minutes (negative cache) and the last good list served while the API fails (stale copy).
 */
class ApiListCacheTest extends TestCase
{
    const LIST = ['PAY_LATER' => 'Pay later', 'INSTALLMENTS_ZERO_PERCENT' => 'Installments 0%'];

    /** @var int */
    public static $apiCalls = 0;
    /** @var array|\Throwable */
    public static $apiResponse = [];
    /** @var string[] */
    public static $apiHeaders = [];

    public function testSuccessIsCachedAndNotRefetched()
    {
        self::$apiResponse = self::LIST;

        $this->assertSame(self::LIST, SettingsManager::getProductTypes('paywall'));
        $this->assertSame(self::LIST, SettingsManager::getProductTypes('paywall'));
        $this->assertSame(1, self::$apiCalls);
    }

    public function testFallbackLifetimeIsJitteredAndHeaderWins()
    {
        self::$apiResponse = self::LIST;
        SettingsManager::getProductTypes('paywall');

        $ttl = $this->cachedTtl('product_types.paywall.pl');
        $this->assertGreaterThanOrEqual(3600 - 5, $ttl);
        $this->assertLessThanOrEqual(3600 + 900, $ttl);

        $this->resetCache();
        self::$apiHeaders = ['Comfino-Cache-TTL' => '7200'];
        SettingsManager::getProductTypes('paywall');

        $this->assertEquals(7200, $this->cachedTtl('product_types.paywall.pl'), '', 5);
    }

    public function testFailureIsRememberedAndNotRetriedOnEveryRequest()
    {
        self::$apiResponse = new \RuntimeException('Bad Gateway [502]');

        $this->assertSame([], SettingsManager::getProductTypes('paywall'));
        $this->assertSame([], SettingsManager::getProductTypes('paywall'));
        $this->assertSame([], SettingsManager::getWidgetTypes());
        $this->assertSame([], SettingsManager::getWidgetTypes());
        $this->assertSame(2, self::$apiCalls, 'One call per list, then the negative cache answers.');
        $this->assertEquals(300, $this->cachedTtl('product_types.paywall.pl.failed'), '', 5);
    }

    public function testFailureMessageIsReturnedToAdminWhileRemembered()
    {
        self::$apiResponse = new \RuntimeException('Bad Gateway [502]');

        SettingsManager::getProductTypes('widget', true);

        $this->assertSame(['error' => 'Bad Gateway [502]'], SettingsManager::getProductTypes('widget', true));
        $this->assertSame(1, self::$apiCalls);
    }

    public function testStaleListIsServedWhileApiFailsAndInvalidationDoesNotDropIt()
    {
        self::$apiResponse = self::LIST;
        SettingsManager::getProductTypes('paywall');

        // Expiry or invalidation of the tagged entry; the untagged stale copy stays.
        CacheManager::getCachePool()->invalidateTags(['admin_product_types']);
        self::$apiResponse = new \RuntimeException('Internal Server Error [500]');

        $this->assertSame(self::LIST, SettingsManager::getProductTypes('paywall'));
        $this->assertSame(self::LIST, SettingsManager::getProductTypes('paywall'));
        $this->assertSame(2, self::$apiCalls);
    }

    public function testRecoveryAfterNegativeCacheExpiry()
    {
        self::$apiResponse = new \RuntimeException('down');
        SettingsManager::getProductTypes('paywall');

        CacheManager::getCachePool()->deleteItem('product_types.paywall.pl.failed');
        self::$apiResponse = self::LIST;

        $this->assertSame(self::LIST, SettingsManager::getProductTypes('paywall'));
    }

    public function testCreditorsAndWidgetTypesUseTheSameCache()
    {
        self::$apiResponse = self::LIST;

        $this->assertSame(self::LIST, SettingsManager::getWidgetTypes());
        SettingsManager::getWidgetTypes();
        $this->assertSame(1, self::$apiCalls);

        self::$apiResponse = new \RuntimeException('down');

        $this->assertSame([], SettingsManager::getCreditors());
        $this->assertSame([], SettingsManager::getCreditors());
        $this->assertSame(2, self::$apiCalls);
    }

    public function testNoApiKeyMakesNoCall()
    {
        $this->setApiClient(new StubListClient(''));

        $this->assertSame(['error' => 'API key is required.'], SettingsManager::getProductTypes('paywall', true));
        $this->assertSame(0, self::$apiCalls);
    }

    protected function setUp()
    {
        parent::setUp();

        $this->resetCache();
        $this->setApiClient(new StubListClient());
    }

    protected function tearDown()
    {
        $this->setApiClient((new ApiClientFactory())->createClient('TEST_API_KEY', 'test'));
        CacheManager::init('');
        TestState::reset();

        parent::tearDown();
    }

    private function resetCache()
    {
        TestState::reset();
        CacheManager::init('');
        self::$apiCalls = 0;
        self::$apiResponse = [];
        self::$apiHeaders = [];

        \Configuration::updateValue('COMFINO_API_KEY', 'TEST_API_KEY_0123456789');
    }

    private function cachedTtl(string $key): int
    {
        $item = CacheManager::getCachePool()->getItem($key);
        $item->isHit(); // Items are loaded lazily; the expiry is known after the first read.

        return (int) $item->getExpirationTimestamp() - time();
    }

    private function setApiClient($client)
    {
        $property = new \ReflectionProperty(ApiClient::class, 'apiClient');
        $property->setAccessible(true);
        $property->setValue(null, $client);
    }
}

class StubListClient extends \Comfino\Common\Api\Client
{
    /** @var string */
    private $key;

    public function __construct(string $key = 'TEST_API_KEY_0123456789')
    {
        $this->key = $key;
    }

    public function getApiKey(): string
    {
        return $this->key;
    }

    public function setCustomApiHost($host): void
    {
    }

    public function setApiKey($apiKey): void
    {
    }

    public function setApiLanguage($language): void
    {
    }

    public function enableSandboxMode(): void
    {
    }

    public function disableSandboxMode(): void
    {
    }

    public function getProductTypes($listType): \Comfino\Api\Response\GetProductTypes
    {
        $response = $this->build(\Comfino\Api\Response\GetProductTypes::class);
        $response->productTypesWithNames = ApiListCacheTest::$apiResponse;
        $response->productTypesWithPublicNames = ApiListCacheTest::$apiResponse;

        return $response;
    }

    public function getWidgetTypes($useNewApi = true): \Comfino\Api\Response\GetWidgetTypes
    {
        $response = $this->build(\Comfino\Api\Response\GetWidgetTypes::class);
        $response->widgetTypesWithNames = ApiListCacheTest::$apiResponse;

        return $response;
    }

    public function getCreditors(): \Comfino\Api\Response\GetCreditors
    {
        $response = $this->build(\Comfino\Api\Response\GetCreditors::class);
        $response->creditors = ApiListCacheTest::$apiResponse;

        return $response;
    }

    private function build(string $class)
    {
        ApiListCacheTest::$apiCalls++;

        if (ApiListCacheTest::$apiResponse instanceof \Throwable) {
            throw ApiListCacheTest::$apiResponse;
        }

        $response = (new \ReflectionClass($class))->newInstanceWithoutConstructor();

        $headers = new \ReflectionProperty(\Comfino\Api\Response::class, 'headers');
        $headers->setAccessible(true);
        $headers->setValue($response, ApiListCacheTest::$apiHeaders);

        return $response;
    }
}
