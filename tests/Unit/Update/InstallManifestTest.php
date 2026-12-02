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

namespace Comfino\Tests\Unit\Update;

use Comfino\Update\InstallManifest;
use PHPUnit\Framework\TestCase;

/**
 * The package manifest tells an installation of one version from files of several versions, and lists the files an
 * upgrade leaves behind.
 */
class InstallManifestTest extends TestCase
{
    /** @var string */
    private $moduleDir;

    public function testIntactTreeIsConsistent()
    {
        $check = InstallManifest::check($this->moduleDir, '4.5.0');

        $this->assertTrue($check['available']);
        $this->assertTrue($check['consistent']);
        $this->assertSame([], $check['mismatched']);
        $this->assertSame([], $check['unexpected']);
    }

    public function testAlteredFileIsReportedAsMismatched()
    {
        file_put_contents($this->moduleDir . '/src/Order/StatusAdapter.php', "<?php // 4.2.9\n");

        $check = InstallManifest::check($this->moduleDir, '4.5.0');

        $this->assertFalse($check['consistent']);
        $this->assertSame(['src/Order/StatusAdapter.php'], $check['mismatched']);
    }

    public function testMissingFileMakesTheTreeInconsistent()
    {
        unlink($this->moduleDir . '/controllers/front/payment.php');

        $check = InstallManifest::check($this->moduleDir, '4.5.0');

        $this->assertFalse($check['consistent']);
        $this->assertSame(['controllers/front/payment.php'], $check['missing']);
    }

    public function testManifestOfAnotherVersionIsStaleNotAMismatch()
    {
        file_put_contents($this->moduleDir . '/src/Order/StatusAdapter.php', "<?php // 4.5.1\n");

        $check = InstallManifest::check($this->moduleDir, '4.5.1');

        $this->assertFalse($check['available']);
        $this->assertTrue($check['stale']);
        $this->assertTrue($check['consistent'], 'A source archive installed over a release package is not a mixed install.');
        $this->assertSame('4.5.0', $check['version']);
    }

    public function testLeftoverFilesAreObsoleteOnlyWithAManifestOfThisVersion()
    {
        file_put_contents($this->moduleDir . '/controllers/front/script.php', "<?php // 4.3.x\n");

        $this->assertSame(
            ['controllers/front/script.php'],
            InstallManifest::getObsoleteFiles($this->moduleDir, '4.5.0')
        );
        $this->assertTrue(InstallManifest::check($this->moduleDir, '4.5.0')['consistent'], 'Leftovers are cleaned, not reported.');

        InstallManifest::reset();

        $this->assertSame([], InstallManifest::getObsoleteFiles($this->moduleDir, '4.6.0'));
    }

    public function testNoManifestReportsNotAvailableAndNoMismatch()
    {
        unlink($this->moduleDir . '/' . InstallManifest::FILE_NAME);

        $check = InstallManifest::check($this->moduleDir, '4.5.0');

        $this->assertFalse($check['available']);
        $this->assertTrue($check['consistent']);
        $this->assertSame([], InstallManifest::getObsoleteFiles($this->moduleDir, '4.5.0'));
    }

    public function testManifestExitsOutsidePrestaShop()
    {
        $manifest = file_get_contents($this->moduleDir . '/' . InstallManifest::FILE_NAME);

        $this->assertContains("if (!defined('_PS_VERSION_')) {\n    exit;\n}", $manifest);
    }

    protected function setUp()
    {
        parent::setUp();
        InstallManifest::reset();

        $this->moduleDir = sys_get_temp_dir() . '/comfino-manifest-test-' . uniqid('', true);

        mkdir($this->moduleDir . '/src/Order', 0777, true);
        mkdir($this->moduleDir . '/controllers/front', 0777, true);

        file_put_contents($this->moduleDir . '/comfino.php', "<?php // main\n");
        file_put_contents($this->moduleDir . '/src/Order/StatusAdapter.php', "<?php // 4.5.0\n");
        file_put_contents($this->moduleDir . '/controllers/front/payment.php', "<?php // payment\n");
        file_put_contents(
            $this->moduleDir . '/' . InstallManifest::FILE_NAME,
            InstallManifest::generate($this->moduleDir, '4.5.0', 1800000000)
        );
    }

    protected function tearDown()
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->moduleDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($this->moduleDir);
        parent::tearDown();
    }
}
