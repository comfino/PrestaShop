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

use Comfino\Api\PaywallItemDetailsGuard;
use Comfino\PluginShared\CacheManager;
use Comfino\Queue\QueueBootstrap;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * Queue drain triggers and storefront guards: the retention sweep runs with every drain, the webhook keeps its
 * response, and the paywall item details are cached and rate limited per cart.
 */
class QueueDrainTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';

    protected function setUp()
    {
        parent::setUp();
        TestState::reset();
        CacheManager::init('');
    }

    protected function tearDown()
    {
        TestState::reset();
        CacheManager::init('');
        parent::tearDown();
    }

    public function testDrainSweepsRowsPastTheRetentionWindow()
    {
        $before = time() - QueueBootstrap::RETENTION_SECONDS;

        QueueBootstrap::drain();

        $deletes = array_values(array_filter(\Db::$executed, static function ($sql) {
            return strpos($sql, 'DELETE FROM `ps_comfino_request_queue` WHERE created_at <') === 0;
        }));

        $this->assertCount(1, $deletes);
        $this->assertGreaterThanOrEqual($before, (int) substr($deletes[0], strrpos($deletes[0], '<') + 1));
    }

    public function testKnownTenantKeysFollowTheShopList()
    {
        \Shop::$shops = [1 => 'Shop A', 3 => 'Shop B'];

        $this->assertSame([], QueueBootstrap::getKnownTenantKeys(), 'No tenant keys without Multistore.');

        \Shop::$featureActive = true;

        $this->assertSame(['s1', 's3'], QueueBootstrap::getKnownTenantKeys());
    }

    public function testWebhookResponseIsSentBeforeTheDrainAndNeverReplaced()
    {
        $controller = file_get_contents(self::ROOT . '/controllers/front/transactionstatus.php');

        $this->assertLessThan(
            strpos($controller, 'QueueBootstrap::respondThenDrain($responseBody)'),
            strpos($controller, "\$responseBody = ApiService::processRequest('transactionStatus');")
        );
        $this->assertContains('exit($responseBody);', $controller);

        $bootstrap = file_get_contents(self::ROOT . '/src/Queue/QueueBootstrap.php');
        $respondThenDrain = substr(
            $bootstrap,
            strpos($bootstrap, 'public static function respondThenDrain('),
            strpos($bootstrap, 'private static function sendResponseAndCloseConnection(') - strpos($bootstrap, 'public static function respondThenDrain(')
        );

        // The drain runs only after the response has been sent and the connection closed.
        $this->assertLessThan(
            strpos($respondThenDrain, 'self::drainQuietly();'),
            strpos($respondThenDrain, 'if (!self::sendResponseAndCloseConnection($responseBody)) {')
        );
        $this->assertLessThan(strpos($respondThenDrain, 'self::drainQuietly();'), strpos($respondThenDrain, 'ob_start();'));
    }

    public function testWebhookDrainDoesNotDependOnTheServerApi()
    {
        $bootstrap = file_get_contents(self::ROOT . '/src/Queue/QueueBootstrap.php');
        $respondThenDrain = substr(
            $bootstrap,
            strpos($bootstrap, 'public static function respondThenDrain('),
            strpos($bootstrap, 'private static function sendResponseAndCloseConnection(') - strpos($bootstrap, 'public static function respondThenDrain(')
        );

        // No server API is a precondition of the drain: PHP-FPM and LiteSpeed are fast paths, not requirements.
        $this->assertNotContains('fastcgi_finish_request', $respondThenDrain);

        // Every other server API gets a response the client can complete on its own.
        $this->assertContains("header('Content-Length: ' . strlen(\$output));", $bootstrap);
        $this->assertContains("header('Connection: close');", $bootstrap);
        $this->assertContains("ini_set('zlib.output_compression', '0');", $bootstrap);
        $this->assertContains('ignore_user_abort(true);', $respondThenDrain);
    }

    public function testCronHookIsRegistered()
    {
        $this->assertContains("'actionCronJob'", file_get_contents(self::ROOT . '/src/Main.php'));
        $this->assertContains('public function hookActionCronJob()', file_get_contents(self::ROOT . '/comfino.php'));
        $this->assertContains("registerHook('actionCronJob')", file_get_contents(self::ROOT . '/upgrade/init-4.5.0.php'));
    }

    public function testPaywallItemDetailsAreRateLimitedPerCart()
    {
        $now = 1800000040;

        for ($i = 0; $i < PaywallItemDetailsGuard::MAX_REQUESTS_PER_MINUTE; ++$i) {
            $this->assertFalse(PaywallItemDetailsGuard::isRateLimited(7, $now));
        }

        $this->assertTrue(PaywallItemDetailsGuard::isRateLimited(7, $now));
        $this->assertFalse(PaywallItemDetailsGuard::isRateLimited(8, $now), 'Another cart has its own counter.');
        $this->assertFalse(PaywallItemDetailsGuard::isRateLimited(7, $now + 60), 'The next minute starts again.');
    }

    public function testPaywallItemDetailsAreCachedPerCartContentAndOffer()
    {
        $key = PaywallItemDetailsGuard::getCacheKey(7, 10000, 'PAY_LATER', false, ['items' => [1]]);

        $this->assertNotSame($key, PaywallItemDetailsGuard::getCacheKey(7, 10000, 'LEASING', false, ['items' => [1]]));
        $this->assertNotSame($key, PaywallItemDetailsGuard::getCacheKey(7, 12000, 'PAY_LATER', false, ['items' => [1]]));
        $this->assertNotSame($key, PaywallItemDetailsGuard::getCacheKey(8, 10000, 'PAY_LATER', false, ['items' => [1]]));

        $this->assertNull(PaywallItemDetailsGuard::getCached($key));

        PaywallItemDetailsGuard::store($key, ['listItemData' => 'a', 'productDetails' => 'b']);

        $this->assertSame(['listItemData' => 'a', 'productDetails' => 'b'], PaywallItemDetailsGuard::getCached($key));
    }

    public function testPauseNoticeEscapesShopNamesAndRunsNoTemplateValueAsScript()
    {
        $template = file_get_contents(self::ROOT . '/views/templates/admin/queue-pause-notice.tpl');

        $this->assertContains("{\$paused_shop.shop|escape:'htmlall':'UTF-8'}", $template);
        $this->assertSame(1, preg_match_all('#<script>(.*?)</script>#s', $template, $scripts));
        $this->assertNotRegExp('/\{\$|\{l s=|`/', $scripts[1][0], 'Script code must be static.');
        $this->assertNotContains('dismiss', strtolower($scripts[1][0]), 'The pause notice is not dismissable.');

        $status = file_get_contents(self::ROOT . '/views/templates/admin/_configure/queue-status.tpl');

        $this->assertNotRegExp('/\{\$(?![^}]*\|(escape|intval))[^}]*\}/', $status, 'Every value in the diagnostics section is escaped.');
    }
}
