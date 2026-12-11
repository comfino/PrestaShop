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

namespace Comfino\Order;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Decides whether the amounts allow an order to be marked paid.
 *
 * The total sent when the order was created and the amount and currency reported with the status update are compared
 * with the order total. Statuses other than "accepted" are never checked.
 */
final class AmountCheck
{
    /** Report code of a mismatch. */
    public const REPORT_CODE = 'AMOUNT_MISMATCH';

    /** Install-wide option: Unix time the check started (set by install and upgrade). */
    public const OPTION_SINCE = 'COMFINO_AMOUNT_CHECK_SINCE';

    /** Allowed difference in minor units. */
    public const TOLERANCE = 1;

    /**
     * @param int|null $sentAmount Total sent at order creation (minor units), null when not recorded
     * @param int $orderTotal Order total now (minor units)
     * @param int|null $notifiedAmount Order amount reported with the status update, null when absent
     * @param string|null $notifiedCurrency Currency reported with the status update, null when absent
     * @param string $orderCurrency ISO code of the order currency
     * @param bool $placedAfterCheckStart The order was placed after the check started, so its amount must be recorded
     * @param bool $checkStarted The check has a start time at all
     *
     * @return array{ok: bool, checked: bool}
     */
    public static function evaluate(
        ?int $sentAmount,
        int $orderTotal,
        ?int $notifiedAmount,
        ?string $notifiedCurrency,
        string $orderCurrency,
        bool $placedAfterCheckStart,
        bool $checkStarted
    ): array {
        $checked = false;

        if ($sentAmount !== null) {
            $checked = true;

            if (abs($sentAmount - $orderTotal) > self::TOLERANCE) {
                return ['ok' => false, 'checked' => true];
            }
        } elseif ($checkStarted && $placedAfterCheckStart) {
            // Placed after the check started but nothing was recorded (the write failed): a mismatch.
            return ['ok' => false, 'checked' => true];
        }

        if ($notifiedAmount !== null) {
            $checked = true;

            if (abs($notifiedAmount - $orderTotal) > self::TOLERANCE) {
                return ['ok' => false, 'checked' => true];
            }
        }

        if ($notifiedCurrency !== null && $notifiedCurrency !== '') {
            $checked = true;

            if (strcasecmp($notifiedCurrency, $orderCurrency) !== 0) {
                return ['ok' => false, 'checked' => true];
            }
        }

        return ['ok' => true, 'checked' => $checked];
    }

    /**
     * Report message: amounts only, no customer data.
     *
     * @param string $currency ISO code of the order currency
     * @param string|null $notifiedCurrency Currency reported with the status update, null when absent
     */
    public static function getReportMessage(
        string $externalId,
        ?int $sent,
        int $total,
        ?int $notifiedAmount,
        string $currency,
        ?string $notifiedCurrency = null
    ): string {
        return sprintf(
            'externalId=%s; sent=%s; total=%d; orderAmount=%s; currency=%s; notifiedCurrency=%s',
            $externalId,
            $sent !== null ? (string) $sent : 'none',
            $total,
            $notifiedAmount !== null ? (string) $notifiedAmount : 'none',
            $currency,
            $notifiedCurrency !== null && $notifiedCurrency !== '' ? $notifiedCurrency : 'none'
        );
    }

    /**
     * Private order message for the merchant. The amount reported by ComfinoPay is shown in the currency of the
     * notification, so a currency mismatch is visible.
     *
     * @param string $currency ISO code of the order currency
     * @param string|null $notifiedCurrency Currency reported with the status update, null when absent
     */
    public static function getOrderMessage(
        ?int $sent,
        int $total,
        ?int $notifiedAmount,
        string $currency,
        callable $translate,
        ?string $notifiedCurrency = null
    ): string {
        $format = static function (?int $minorUnits, string $currencyCode) use ($translate): string {
            return $minorUnits !== null
                ? sprintf('%d.%02d %s', intdiv($minorUnits, 100), $minorUnits % 100, $currencyCode)
                : $translate('not recorded');
        };

        return sprintf(
            $translate('ComfinoPay: the order was not marked as paid because the amounts differ. Amount sent to ComfinoPay: %s. Order amount now: %s. Amount reported by ComfinoPay: %s. Check the order before shipping it.'),
            $format($sent, $currency),
            $format($total, $currency),
            $format(
                $notifiedAmount,
                $notifiedCurrency !== null && $notifiedCurrency !== '' ? strtoupper($notifiedCurrency) : $currency
            )
        );
    }
}
