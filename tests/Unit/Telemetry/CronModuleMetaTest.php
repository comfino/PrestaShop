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

namespace Comfino\Tests\Unit\Telemetry;

use Comfino\Telemetry\ShopEnvironmentReporter;
use PHPUnit\Framework\TestCase;

/**
 * The environment report says whether the "Cron tasks manager" module is installed and enabled.
 */
class CronModuleMetaTest extends TestCase
{
    protected function setUp()
    {
        \Module::$installedModules = [];
        \Module::$enabledModules = [];
    }

    protected function tearDown()
    {
        \Module::$installedModules = [];
        \Module::$enabledModules = [];
    }

    public function testModuleAbsent()
    {
        $this->assertSame(
            ['cron_module_installed' => false, 'cron_module_enabled' => false],
            $this->buildMeta()
        );
    }

    public function testModuleInstalledButDisabled()
    {
        \Module::$installedModules = ['cronjobs'];

        $this->assertSame(
            ['cron_module_installed' => true, 'cron_module_enabled' => false],
            $this->buildMeta()
        );
    }

    public function testModuleInstalledAndEnabled()
    {
        \Module::$installedModules = ['cronjobs'];
        \Module::$enabledModules = ['cronjobs'];

        $this->assertSame(
            ['cron_module_installed' => true, 'cron_module_enabled' => true],
            $this->buildMeta()
        );
    }

    private function buildMeta(): array
    {
        $method = new \ReflectionMethod(ShopEnvironmentReporter::class, 'buildCronModuleMeta');
        $method->setAccessible(true);

        return $method->invoke(null);
    }
}
