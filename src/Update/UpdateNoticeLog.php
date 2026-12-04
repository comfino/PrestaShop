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

namespace Comfino\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Local record of what happened to the back office update notice, sent to ComfinoPay with the daily release check
 * (UpdateManager), so ComfinoPay can tell whether a shop saw the notice of a new release, opened its release notes,
 * closed it, or updated the module (with or without the notice).
 *
 * The summary is a snapshot of the whole record, sent on every check, so a resend after a failed check repeats the
 * same values instead of adding to them. It holds shop-level dates and counters only: no employee data. "Ignored" is
 * not recorded: it is a notice shown and neither closed nor followed by an update.
 *
 * The record is one install-wide option; a notice shown again on the same day is not written again.
 */
final class UpdateNoticeLog
{
    public const OPTION = 'COMFINO_UPDATE_NOTICE_LOG';

    public const EVENT_SHOWN = 'shown';
    public const EVENT_RELEASE_NOTES = 'release_notes';
    public const EVENT_DISMISSED = 'dismissed';

    /** Format version of the record and of the summary. */
    public const FORMAT_VERSION = 1;

    /** Notices and updates kept in the record (newest first). */
    public const MAX_ENTRIES = 3;

    /** Entries without activity for this long are dropped. */
    public const RETENTION_SECONDS = 90 * 86400;

    private const VERSION_PATTERN = '/^\d+\.\d+\.\d+$/';

    /**
     * Records an event of the notice offering $version. Unknown events and malformed versions are ignored.
     *
     * @return bool Whether the event was accepted
     */
    public static function record(string $event, string $version, ?int $now = null): bool
    {
        if (preg_match(self::VERSION_PATTERN, $version) !== 1 ||
            !in_array($event, [self::EVENT_SHOWN, self::EVENT_RELEASE_NOTES, self::EVENT_DISMISSED], true)
        ) {
            return false;
        }

        $now = $now ?? time();
        $state = self::load();
        $updated = self::applyEvent($state, $event, $version, $now);

        if ($updated !== $state) {
            self::store($updated);
        }

        return true;
    }

    /**
     * Summary for the release check: the record after noting a change of the installed version, or null when there is
     * nothing to send.
     *
     * @return array<string, mixed>|null
     */
    public static function getReport(string $installedVersion, ?int $now = null): ?array
    {
        try {
            $now = $now ?? time();
            $state = self::load();
            $updated = self::prune(self::applyInstalledVersion($state, $installedVersion, $now), $now);

            if ($updated !== $state) {
                self::store($updated);
            }

            return self::buildReport($updated);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Applies one notice event to a record.
     *
     * @param array<string, mixed> $state
     *
     * @return array<string, mixed>
     */
    public static function applyEvent(array $state, string $event, string $version, int $now): array
    {
        $notice = $state['notices'][$version] ?? [
            'firstShownAt' => null,
            'lastShownAt' => null,
            'shownDays' => 0,
            'releaseNotesOpenedAt' => null,
            'dismissedAt' => null,
        ];

        switch ($event) {
            case self::EVENT_SHOWN:
                // Counted once per day: the notice is shown on every visit of the dashboard.
                if ($notice['lastShownAt'] !== null && gmdate('Y-m-d', (int) $notice['lastShownAt']) === gmdate('Y-m-d', $now)) {
                    return $state;
                }

                $notice['firstShownAt'] = $notice['firstShownAt'] ?? $now;
                $notice['lastShownAt'] = $now;
                $notice['shownDays'] = (int) $notice['shownDays'] + 1;

                break;

            case self::EVENT_RELEASE_NOTES:
                $notice['releaseNotesOpenedAt'] = $now;

                break;

            case self::EVENT_DISMISSED:
                $notice['dismissedAt'] = $now;

                break;
        }

        $state['notices'][$version] = $notice;

        return $state;
    }

    /**
     * Notes a change of the installed module version as an update. The first call only remembers the version.
     *
     * @param array<string, mixed> $state
     *
     * @return array<string, mixed>
     */
    public static function applyInstalledVersion(array $state, string $installedVersion, int $now): array
    {
        $previousVersion = $state['installedVersion'] ?? null;

        if ($previousVersion === $installedVersion) {
            return $state;
        }

        if (is_string($previousVersion) && $previousVersion !== '') {
            array_unshift($state['updates'], ['from' => $previousVersion, 'to' => $installedVersion, 'at' => $now]);
        }

        $state['installedVersion'] = $installedVersion;

        return $state;
    }

    /**
     * Drops entries without activity within the retention window and keeps the newest MAX_ENTRIES of each list.
     *
     * @param array<string, mixed> $state
     *
     * @return array<string, mixed>
     */
    public static function prune(array $state, int $now): array
    {
        $cutoff = $now - self::RETENTION_SECONDS;
        $notices = [];

        foreach ($state['notices'] as $version => $notice) {
            if (self::lastActivity($notice) >= $cutoff) {
                $notices[(string) $version] = $notice;
            }
        }

        uasort($notices, static function (array $a, array $b): int {
            return self::lastActivity($b) <=> self::lastActivity($a);
        });

        $updates = array_values(array_filter($state['updates'], static function (array $update) use ($cutoff): bool {
            return (int) $update['at'] >= $cutoff;
        }));

        $state['notices'] = array_slice($notices, 0, self::MAX_ENTRIES, true);
        $state['updates'] = array_slice($updates, 0, self::MAX_ENTRIES);

        return $state;
    }

    /**
     * @param array<string, mixed> $state
     *
     * @return array<string, mixed>|null
     */
    public static function buildReport(array $state): ?array
    {
        if ($state['notices'] === [] && $state['updates'] === []) {
            return null;
        }

        $notices = [];

        foreach ($state['notices'] as $version => $notice) {
            $notices[] = ['version' => (string) $version] + $notice;
        }

        return [
            'v' => self::FORMAT_VERSION,
            'installedVersion' => $state['installedVersion'],
            'notices' => $notices,
            'updates' => $state['updates'],
        ];
    }

    /**
     * The stored record; a missing, malformed or other-version record starts empty.
     *
     * @return array<string, mixed>
     */
    public static function load(): array
    {
        $stored = json_decode((string) \Configuration::getGlobalValue(self::OPTION), true);

        if (!is_array($stored) || ($stored['v'] ?? null) !== self::FORMAT_VERSION
            || !is_array($stored['notices'] ?? null) || !is_array($stored['updates'] ?? null)
        ) {
            return self::emptyState();
        }

        return $stored;
    }

    /**
     * @return array<string, mixed>
     */
    public static function emptyState(): array
    {
        return ['v' => self::FORMAT_VERSION, 'installedVersion' => null, 'notices' => [], 'updates' => []];
    }

    /**
     * @param array<string, mixed> $state
     */
    private static function store(array $state): void
    {
        \Configuration::updateGlobalValue(self::OPTION, json_encode($state));
    }

    /**
     * @param array<string, mixed> $notice
     */
    private static function lastActivity(array $notice): int
    {
        return max(
            (int) ($notice['lastShownAt'] ?? 0),
            (int) ($notice['releaseNotesOpenedAt'] ?? 0),
            (int) ($notice['dismissedAt'] ?? 0)
        );
    }
}
