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

namespace Comfino\Api;

use Comfino\Configuration\ConfigManager;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Difference between the shop server's clock and ComfinoPay's clock.
 *
 * The payment window token carries the shop's time, and ComfinoPay accepts only a small difference. A shop clock running
 * ahead or behind breaks every payment window with an error that looks like an expired token, so the offset is shown on
 * the Plugin diagnostics tab and sent with the shop environment report. It is measured from the Date header of a light
 * request to the ComfinoPay API, at most once per hour, and kept in an install-wide option.
 */
final class ClockOffset
{
    public const OPTION = 'COMFINO_CLOCK_OFFSET';
    public const MEASURE_INTERVAL = 3600;

    /** Offsets up to this many seconds (either way) are within the tolerance of the token check. */
    public const TOLERANCE_SECONDS = 30;

    private const TIMEOUT_SECONDS = 2;

    /**
     * Stored measurement, refreshed when older than an hour and $refresh is set.
     *
     * @return array{offset: int, at: int}|null Offset in seconds (positive: the shop clock is ahead), null when never measured
     */
    public static function get(bool $refresh = false, ?int $now = null): ?array
    {
        $stored = self::read();
        $now = $now ?? time();

        if (($stored === null || $now - $stored['at'] >= self::MEASURE_INTERVAL) && $refresh && ConfigManager::hasApiKey()) {
            $remoteTime = self::fetchRemoteTime();

            if ($remoteTime !== null) {
                $stored = self::record($remoteTime, $now);
            }
        }

        return $stored;
    }

    /**
     * Stores the offset between the shop clock and a remote Date header value.
     *
     * @return array{offset: int, at: int}
     */
    public static function record(int $remoteTime, int $localTime): array
    {
        $measurement = ['offset' => $localTime - $remoteTime, 'at' => $localTime];

        \Configuration::updateGlobalValue(self::OPTION, json_encode($measurement));

        return $measurement;
    }

    /**
     * Parses an HTTP Date header value (RFC 7231 IMF-fixdate and the obsolete formats strtotime() reads).
     */
    public static function parseDateHeader(string $value): ?int
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp !== false && $timestamp > 0 ? $timestamp : null;
    }

    public static function isWithinTolerance(int $offset): bool
    {
        return abs($offset) <= self::TOLERANCE_SECONDS;
    }

    /**
     * @return array{offset: int, at: int}|null
     */
    private static function read(): ?array
    {
        $stored = json_decode((string) \Configuration::getGlobalValue(self::OPTION), true);

        if (!is_array($stored) || !isset($stored['offset'], $stored['at'])) {
            return null;
        }

        return ['offset' => (int) $stored['offset'], 'at' => (int) $stored['at']];
    }

    private static function fetchRemoteTime(): ?int
    {
        if (!function_exists('curl_init')) {
            return null;
        }

        $apiHost = (string) ConfigManager::getApiHost();

        if (!preg_match('#^https?://#i', $apiHost)) {
            return null;
        }

        $dateHeader = '';
        $curl = curl_init($apiHost);

        if ($curl === false) {
            return null;
        }

        curl_setopt_array($curl, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $header) use (&$dateHeader): int {
                if (stripos($header, 'date:') === 0) {
                    $dateHeader = substr($header, 5);
                }

                return strlen($header);
            },
        ]);

        $result = curl_exec($curl);

        curl_close($curl);

        if ($result === false) {
            return null;
        }

        return self::parseDateHeader($dateHeader);
    }
}
