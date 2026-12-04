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

namespace Comfino\Tests\Unit;

use Comfino\Common\Backend\Log\LoggerFactory;
use Comfino\Configuration\ConfigManager;
use Comfino\Order\ShopStatusManager;
use Comfino\PluginShared\CacheManager;
use Comfino\PrestaShopLogHandler;
use Comfino\Tests\TestState;
use Comfino\Update\UpdateManager;
use Comfino\View\FrontendManager;
use PHPUnit\Framework\TestCase;

/**
 * Marketplace compliance: no calls to ComfinoPay before an API key is entered, an uninstall that always completes and
 * a readable log of module errors, an update notice for the right staff and without off-Marketplace links.
 */
class MarketplaceComplianceTest extends TestCase
{
    const ROOT = __DIR__ . '/../..';

    /* MC1: calls need a configured service. */

    public function testServiceIsConfiguredOnlyWithAnApiKey()
    {
        $this->assertFalse(ConfigManager::hasApiKey());

        \Configuration::updateValue('COMFINO_API_KEY', '   ');
        TestState::resetConfigManagers();
        $this->assertFalse(ConfigManager::hasApiKey());

        \Configuration::updateValue('COMFINO_API_KEY', 'TEST_API_KEY_0123456789');
        TestState::resetConfigManagers();
        $this->assertTrue(ConfigManager::hasApiKey());
    }

    public function testReleaseCheckDoesNotRunWithoutAnApiKey()
    {
        $info = UpdateManager::checkForUpdates();

        $this->assertFalse($info['update_available']);
        $this->assertSame(COMFINO_VERSION, $info['current_version']);
        $this->assertArrayNotHasKey('error', $info);
        // No lock was claimed either: nothing was cached.
        $this->assertFalse(CacheManager::getCachePool()->getItem('comfino_github_version_check_lock')->isHit());
    }

    public function testErrorReporterAndStorefrontAssetsAreGatedOnTheKey()
    {
        $errorLogger = $this->source('src/ErrorLogger.php');

        $this->assertContains('!$initialized && ConfigManager::hasApiKey()', $errorLogger);
        $this->assertContains('$severity === null || !ConfigManager::hasApiKey()', $errorLogger);
        $this->assertRegExp('/function sendWarning[^{]+\{\s+if \(!ConfigManager::hasApiKey\(\)\)/', $errorLogger);

        $hookHeader = $this->source('comfino.php');
        $guard = strpos($hookHeader, '!Comfino\Configuration\ConfigManager::hasApiKey()');

        $this->assertNotFalse($guard);
        $this->assertLessThan(strpos($hookHeader, "Comfino\Main::addStyleLink(\n                'comfino-item-gate'"), $guard);
        $this->assertLessThan(strpos($hookHeader, "'comfino-widget'"), $guard);
        $this->assertContains('&& $refresh && ConfigManager::hasApiKey()', $this->source('src/Api/ClockOffset.php'));
    }

    /* MC3: update notice. */

    public function testReleaseLinkMustBeSecureAndComeFromTheApi()
    {
        $this->assertSame('https://example.test/r/4.5.1', FrontendManager::getSecureUrl('https://example.test/r/4.5.1'));
        $this->assertNull(FrontendManager::getSecureUrl('http://example.test/r'));
        $this->assertNull(FrontendManager::getSecureUrl('javascript:alert(1)'));
        $this->assertNull(FrontendManager::getSecureUrl('https://example.test/"onclick="x'));
        $this->assertNull(FrontendManager::getSecureUrl(null));
    }

    public function testNoticeAndDiagnosticsPointToTheModuleManagerNotToGitHub()
    {
        foreach (['views/templates/admin/update-notice.tpl', 'views/templates/admin/_configure/update-row.tpl', 'src/View/FormManager.php', 'src/View/FrontendManager.php'] as $file) {
            $this->assertNotContains('github.com', strtolower($this->source($file)), $file);
            $this->assertNotContains('on GitHub', $this->source($file), $file);
        }

        $this->assertContains('Module Manager', $this->source('views/templates/admin/update-notice.tpl'));
        $this->assertContains("getPermissionStatic((int) \$module->id, 'configure')", $this->source('src/View/FrontendManager.php'));
        $this->assertNotContains('<a href', $this->source('src/View/FormManager.php'));
    }

    /* MC4: uninstall. */

    public function testRemovalNoticeIsSentBeforeAnythingIsDeletedAndOnlyWithAKey()
    {
        $main = $this->source('src/Main.php');
        $uninstall = substr($main, strpos($main, 'public static function uninstall('));
        $uninstall = substr($uninstall, 0, strpos($uninstall, 'public static function logUninstallResult'));

        $this->assertLessThan(strpos($uninstall, 'removeCustomOrderStatuses'), strpos($uninstall, 'notifyPluginRemoval'));
        $this->assertLessThan(strpos($uninstall, 'deleteConfigurationValues()'), strpos($uninstall, 'notifyPluginRemoval'));
        $this->assertLessThan(strpos($uninstall, 'notifyPluginRemoval'), strpos($uninstall, 'ConfigManager::hasApiKey()'));
        $this->assertContains('logUninstallResult($failedOperations)', $uninstall);
    }

    public function testModuleIsRemovedEvenWhenItsOwnCleanupFails()
    {
        $module = $this->source('comfino.php');

        $this->assertNotContains('Main::uninstall($this) && parent::uninstall()', $module);
        $this->assertContains('if (!parent::uninstall())', $module);
        $this->assertContains('$this->uninstallWithoutModuleFiles();', $module);
        $this->assertContains("array('comfino_request_queue', 'comfino_order')", $module);
        $this->assertContains('LIKE', $module);
    }

    public function testUninstallOutcomeIsLoggedToTheShopLog()
    {
        \Comfino\Main::logUninstallResult([]);
        \Comfino\Main::logUninstallResult(['order_table_dropped']);

        $this->assertCount(2, \PrestaShopLogger::$entries);
        $this->assertSame(1, \PrestaShopLogger::$entries[0]['severity']);
        $this->assertSame(3, \PrestaShopLogger::$entries[1]['severity']);
        $this->assertContains('order_table_dropped', \PrestaShopLogger::$entries[1]['message']);
        $this->assertSame('Comfino', \PrestaShopLogger::$entries[1]['objectType']);
    }

    public function testStatusRemovalWithoutStatusIdsBuildsNoEmptyInList()
    {
        // The status options are already gone.
        $stats = ShopStatusManager::removeCustomOrderStatuses();

        $this->assertSame(0, $stats['statuses_remove_failed']);
        $this->assertSame(0, $stats['statuses_update_failed']);

        foreach (\Db::$executed as $sql) {
            $this->assertNotContains('IN ()', $sql);
        }
    }

    /* MC5: module errors in Advanced Parameters > Logs. */

    public function testErrorChannelGetsTheShopLogHandler()
    {
        PrestaShopLogHandler::register();

        $logger = LoggerFactory::createErrorLogger(sys_get_temp_dir() . '/comfino-tests/mc5/errors.log');
        $found = array_filter($logger->getHandlers(), static function ($handler) {
            return $handler instanceof PrestaShopLogHandler;
        });

        $this->assertCount(1, $found);

        $debugLogger = LoggerFactory::createDebugLogger(sys_get_temp_dir() . '/comfino-tests/mc5/debug.log');

        $this->assertCount(0, array_filter($debugLogger->getHandlers(), static function ($handler) {
            return $handler instanceof PrestaShopLogHandler;
        }));
    }

    public function testRepeatedErrorIsWrittenOncePerHour()
    {
        PrestaShopLogHandler::register();

        $logger = LoggerFactory::createErrorLogger(sys_get_temp_dir() . '/comfino-tests/mc5/errors.log');

        $logger->error('Request failed', ['error_code' => 'API_TIMEOUT']);
        $logger->error('Request failed', ['error_code' => 'API_TIMEOUT']);
        $logger->error('Another failure');
        $logger->warning('Not an error');

        $this->assertCount(2, \PrestaShopLogger::$entries);
        $this->assertSame('ComfinoPay: [API_TIMEOUT] Request failed', \PrestaShopLogger::$entries[0]['message']);
        $this->assertSame(3, \PrestaShopLogger::$entries[0]['severity']);
        $this->assertSame('Comfino', \PrestaShopLogger::$entries[0]['objectType']);
    }

    /* MC6: validator findings. */

    public function testNoObfuscatedMarkupAndEveryPhpFileHasTheGuard()
    {
        foreach (['comfino.php', 'src', 'controllers'] as $path) {
            $files = is_dir(self::ROOT . '/' . $path)
                ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/' . $path, \FilesystemIterator::SKIP_DOTS))
                : [new \SplFileInfo(self::ROOT . '/' . $path)];

            foreach ($files as $file) {
                if ($file->getExtension() !== 'php' || $file->getFilename() === 'index.php') {
                    continue;
                }

                $source = file_get_contents($file->getPathname());

                $this->assertNotContains('base64_decode', $source, $file->getPathname());
                $this->assertContains('_PS_VERSION_', $source, $file->getPathname());
            }
        }
    }

    public function testEmergencyScriptKeepsItsLicenseHeaderMinified()
    {
        $this->assertStringStartsWith('/*!', $this->source('views/js/front/comfino-emergency.js'));
        $this->assertStringStartsWith('/*!', $this->source('views/js/front/comfino-emergency.min.js'));
        $this->assertContains('@license', substr($this->source('views/js/front/comfino-emergency.min.js'), 0, 600));
    }

    public function testNoDocumentationOfAnUpdaterThatDoesNotExist()
    {
        $this->assertFileNotExists(self::ROOT . '/docs/AUTOMATIC_UPDATES.md');
        $this->assertNotContains('one-click', strtolower($this->source('CLAUDE.md')));
    }

    /* MC2: external services disclosure. */

    public function testExternalServicesAreDisclosedInBothDocsAndTheReadme()
    {
        foreach (['docs/comfino.en.md' => '## EXTERNAL SERVICES', 'docs/comfino.pl.md' => '## USŁUGI ZEWNĘTRZNE'] as $file => $heading) {
            $doc = $this->source($file);

            $this->assertContains($heading, $doc, $file);
            $this->assertContains('api-ecommerce.comfino.pl', $doc, $file);
            $this->assertContains('sdk.comfino.pl', $doc, $file);
            $this->assertContains('https://comfino.pl/regulamin/', $doc, $file);
            $this->assertContains('https://comfino.pl/polityka-prywatnosci-dla-kontrahentow/', $doc, $file);
        }

        $this->assertContains('## External services', $this->source('README.md'));
    }

    protected function setUp()
    {
        parent::setUp();

        TestState::reset();
        CacheManager::init('');
        \PrestaShopLogger::$entries = [];
    }

    protected function tearDown()
    {
        LoggerFactory::resetHandlerFactories();
        PrestaShopLogHandler::forgetRegistration();

        parent::tearDown();
    }

    private function source(string $path): string
    {
        return file_get_contents(self::ROOT . '/' . $path);
    }
}
