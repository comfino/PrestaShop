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

use Comfino\Tests\TestState;
use Comfino\Update\UpdateNoticeLog;
use PHPUnit\Framework\TestCase;

/**
 * Local record of the back office update notice and the summary sent with the release check.
 */
class UpdateNoticeLogTest extends TestCase
{
    const ROOT = __DIR__ . '/../../..';
    const DAY = 86400;
    const NOW = 1800000000;

    public function testNothingToSendBeforeAnyEvent()
    {
        $this->assertNull(UpdateNoticeLog::getReport('4.5.0', self::NOW));
    }

    public function testShownIsCountedOncePerDay()
    {
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '4.5.1', self::NOW);
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '4.5.1', self::NOW + 60);
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '4.5.1', self::NOW + self::DAY);

        $notice = UpdateNoticeLog::getReport('4.5.0', self::NOW + self::DAY)['notices'][0];

        $this->assertSame('4.5.1', $notice['version']);
        $this->assertSame(self::NOW, $notice['firstShownAt']);
        $this->assertSame(self::NOW + self::DAY, $notice['lastShownAt']);
        $this->assertSame(2, $notice['shownDays']);
    }

    public function testReleaseNotesAndDismissalAreRecorded()
    {
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '4.5.1', self::NOW);
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_RELEASE_NOTES, '4.5.1', self::NOW + 10);
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_DISMISSED, '4.5.1', self::NOW + 20);

        $notice = UpdateNoticeLog::getReport('4.5.0', self::NOW + 30)['notices'][0];

        $this->assertSame(self::NOW + 10, $notice['releaseNotesOpenedAt']);
        $this->assertSame(self::NOW + 20, $notice['dismissedAt']);
    }

    public function testUnknownEventsAndMalformedVersionsAreRefused()
    {
        $this->assertFalse(UpdateNoticeLog::record('clicked', '4.5.1', self::NOW));
        $this->assertFalse(UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '4.5.1<script>', self::NOW));
        $this->assertFalse(UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '', self::NOW));
        $this->assertNull(UpdateNoticeLog::getReport('4.5.0', self::NOW));
    }

    /**
     * The first check only remembers the installed version; a later different version is an update.
     */
    public function testVersionChangeIsRecordedAsAnUpdate()
    {
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '4.5.1', self::NOW);

        $first = UpdateNoticeLog::getReport('4.5.0', self::NOW);

        $this->assertSame('4.5.0', $first['installedVersion']);
        $this->assertSame([], $first['updates']);

        $second = UpdateNoticeLog::getReport('4.5.1', self::NOW + self::DAY);

        $this->assertSame('4.5.1', $second['installedVersion']);
        $this->assertSame([['from' => '4.5.0', 'to' => '4.5.1', 'at' => self::NOW + self::DAY]], $second['updates']);
        $this->assertSame('4.5.1', $second['notices'][0]['version'], 'The notice stays, so the update can be attributed to it.');
    }

    /**
     * A resend after a failed check repeats the same values: the summary is a snapshot, not new events.
     */
    public function testSummaryIsTheSameOnResend()
    {
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '4.5.1', self::NOW);

        $this->assertSame(
            UpdateNoticeLog::getReport('4.5.0', self::NOW + 60),
            UpdateNoticeLog::getReport('4.5.0', self::NOW + 120)
        );
    }

    public function testOldEntriesAreDroppedAndListsStaySmall()
    {
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '4.4.9', self::NOW - UpdateNoticeLog::RETENTION_SECONDS - self::DAY);

        foreach (['4.5.1', '4.5.2', '4.5.3', '4.5.4'] as $i => $version) {
            UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, $version, self::NOW + $i * self::DAY);
        }

        $versions = array_column(UpdateNoticeLog::getReport('4.5.0', self::NOW + 4 * self::DAY)['notices'], 'version');

        $this->assertSame(['4.5.4', '4.5.3', '4.5.2'], $versions);
    }

    public function testMalformedStoredRecordStartsEmpty()
    {
        \Configuration::updateGlobalValue(UpdateNoticeLog::OPTION, '{"v":99,"notices":"x"}');

        $this->assertSame(UpdateNoticeLog::emptyState(), UpdateNoticeLog::load());
    }

    public function testSummaryHoldsNoEmployeeData()
    {
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_SHOWN, '4.5.1', self::NOW);
        UpdateNoticeLog::record(UpdateNoticeLog::EVENT_DISMISSED, '4.5.1', self::NOW);

        $report = UpdateNoticeLog::getReport('4.5.0', self::NOW);

        $this->assertSame(['v', 'installedVersion', 'notices', 'updates'], array_keys($report));
        $this->assertSame(
            ['version', 'firstShownAt', 'lastShownAt', 'shownDays', 'releaseNotesOpenedAt', 'dismissedAt'],
            array_keys($report['notices'][0])
        );
    }

    public function testWiring()
    {
        $this->assertContains('UpdateNoticeLog::getReport(COMFINO_VERSION)', file_get_contents(self::ROOT . '/src/Update/UpdateManager.php'));

        $main = file_get_contents(self::ROOT . '/src/Main.php');

        $this->assertContains('UpdateNoticeLog::record(UpdateNoticeLog::EVENT_DISMISSED, $version);', $main);
        $this->assertContains("\\Tools::isSubmit('comfino_update_notice_event')", $main);
        $this->assertContains('UpdateNoticeLog::OPTION,', $main);

        $template = file_get_contents(self::ROOT . '/views/templates/admin/update-notice.tpl');

        $this->assertContains("recordNoticeEvent('shown')", $template);
        $this->assertContains("recordNoticeEvent('release_notes')", $template);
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
