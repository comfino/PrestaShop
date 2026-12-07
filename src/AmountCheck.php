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

namespace Comfino;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Decides whether the amounts allow an order to be marked paid.
 *
 * The total sent when the order was created and the amount and currency reported with the status update are compared
 * with the order total. The financed amount itself is never compared: a promotion lowers it on purpose.
 */
class AmountCheck
{
    /** Report code of a mismatch. */
    const REPORT_CODE = 'AMOUNT_MISMATCH';

    /** Install-wide option: Unix time the check started (set by install and upgrade). */
    const OPTION_SINCE = 'COMFINO_AMOUNT_CHECK_SINCE';

    /** Allowed difference in grosze. */
    const TOLERANCE = 1;

    /**
     * @param int|null $sent_amount total sent at order creation (grosze), null when not recorded
     * @param int $order_total order total now (grosze)
     * @param int|null $notified_amount order amount reported with the status update, null when absent
     * @param string|null $notified_currency currency reported with the status update, null when absent
     * @param string $order_currency ISO code of the order currency
     * @param bool $placed_after_check_start the order was placed after the check started, so its amount must be recorded
     *
     * @return array ['ok' => bool, 'checked' => bool]
     */
    public static function evaluate(
        $sent_amount,
        $order_total,
        $notified_amount,
        $notified_currency,
        $order_currency,
        $placed_after_check_start
    ) {
        $checked = false;

        if ($sent_amount !== null) {
            $checked = true;

            if (abs((int) $sent_amount - (int) $order_total) > self::TOLERANCE) {
                return ['ok' => false, 'checked' => true];
            }
        } elseif ($placed_after_check_start) {
            // Placed after the check started but nothing was recorded (the write failed): treated as a mismatch.
            return ['ok' => false, 'checked' => true];
        }

        if ($notified_amount !== null) {
            $checked = true;

            if (abs((int) $notified_amount - (int) $order_total) > self::TOLERANCE) {
                return ['ok' => false, 'checked' => true];
            }
        }

        if ($notified_currency !== null && $notified_currency !== '') {
            $checked = true;

            if (strcasecmp((string) $notified_currency, (string) $order_currency) !== 0) {
                return ['ok' => false, 'checked' => true];
            }
        }

        return ['ok' => true, 'checked' => $checked];
    }

    /**
     * Report message: amounts only, no customer data.
     *
     * @param string $external_id
     * @param int|null $sent
     * @param int $total
     * @param int|null $notified_amount
     * @param string $currency
     *
     * @return string
     */
    public static function getReportMessage($external_id, $sent, $total, $notified_amount, $currency)
    {
        return sprintf(
            'externalId=%s; sent=%s; total=%d; orderAmount=%s; currency=%s',
            $external_id,
            $sent !== null ? (string) (int) $sent : 'none',
            (int) $total,
            $notified_amount !== null ? (string) (int) $notified_amount : 'none',
            $currency
        );
    }

    /**
     * Formats an amount in grosze for the order message ("1299.00 PLN").
     *
     * @param int $grosze
     * @param string $currency
     *
     * @return string
     */
    public static function formatAmount($grosze, $currency)
    {
        $grosze = (int) $grosze;

        return sprintf('%s%d.%02d %s', $grosze < 0 ? '-' : '', (int) floor(abs($grosze) / 100), abs($grosze) % 100, $currency);
    }

    /**
     * Reads an integer amount (grosze) from the notification payload, null when absent or not an integer.
     *
     * @param array $notification
     * @param string $field
     *
     * @return int|null
     */
    public static function getNotifiedInt(array $notification, $field)
    {
        if (!isset($notification[$field])) {
            return null;
        }

        $value = $notification[$field];

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            return (int) $value;
        }

        return null;
    }
}
