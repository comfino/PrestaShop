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

require_once _PS_MODULE_DIR_ . 'comfino/src/ErrorLogger.php';

/**
 * The financing offer of an order when the checkout did not submit a usable selection.
 *
 * An order is never refused because of the selection: one-page checkouts can drop the hidden inputs and the payment
 * window may not load at all. The default offer is used instead, the replacement is recorded on the order, and the
 * customer still sees and confirms the real offer on the ComfinoPay application pages.
 */
class LoanSelection
{
    const MAX_TERM = 120;

    /* Report codes: at most 20 characters, longer ones are cut and can no longer be told apart. */
    const CODE_DEFAULTED = 'LOAN_SEL_DEFAULTED';
    const CODE_SDK_UNAVAILABLE = 'LOAN_SEL_SDK_UNAVAIL';
    const CODE_SDK_URL_REFUSED = 'SDK_URL_REFUSED';

    /* Why the default offer was used, for the order message. */
    const REASON_NOT_POSTED = 'not_posted';
    const REASON_INVALID = 'invalid';
    const REASON_SDK_UNAVAILABLE = 'sdk_unavailable';

    /* Failure reasons reported by the payment window loader. "config" means a script URL was refused by the loader's
       allowlist - a configuration error, not a delivery outage. */
    const SDK_FAILURE_REASONS = ['load', 'stall', 'init', 'config'];

    /* INSTANT_PAYMENTS starts a different payment path that cannot be changed later; BLIK is not a default either. */
    const EXCLUDED_DEFAULT_TYPES = ['INSTANT_PAYMENTS', 'BLIK'];

    const REPORT_INTERVAL = 86400;
    const REPORT_TIMESTAMP_PREFIX = 'COMFINO_RPT_';

    /**
     * Picks the default financial product: the first offer whose type is not excluded and, when a list of allowed
     * types is given, is on it.
     *
     * @param array $financial_products offers in the order returned by the API
     * @param string[]|null $allowed_product_types
     *
     * @return array|null ['type' => string, 'term' => int], null when there is no usable offer
     */
    public static function selectDefaultProduct(array $financial_products, $allowed_product_types)
    {
        foreach ($financial_products as $financial_product) {
            if (!is_array($financial_product) || !isset($financial_product['type'])) {
                continue;
            }

            $type = (string) $financial_product['type'];
            $term = isset($financial_product['loanTerm']) ? (int) $financial_product['loanTerm'] : 0;

            if (in_array($type, self::EXCLUDED_DEFAULT_TYPES, true) || $term < 1 || $term > self::MAX_TERM) {
                continue;
            }

            if (is_array($allowed_product_types) && !in_array($type, $allowed_product_types, true)) {
                continue;
            }

            return ['type' => $type, 'term' => $term];
        }

        return null;
    }

    /**
     * @param mixed $reason value posted by the checkout
     *
     * @return string|null one of SDK_FAILURE_REASONS, null for anything else
     */
    public static function normalizeSdkFailureReason($reason)
    {
        $reason = is_string($reason) ? \Tools::strtolower(trim($reason)) : '';

        return in_array($reason, self::SDK_FAILURE_REASONS, true) ? $reason : null;
    }

    /**
     * Report code for a replacement: a refused script URL is a configuration error, the other SDK failures share one
     * code, and a missing or invalid selection another.
     *
     * @param string $reason one of the REASON_* constants
     * @param string|null $sdk_failure_reason
     *
     * @return string
     */
    public static function getReportCode($reason, $sdk_failure_reason)
    {
        if ($reason !== self::REASON_SDK_UNAVAILABLE) {
            return self::CODE_DEFAULTED;
        }

        return $sdk_failure_reason === 'config' ? self::CODE_SDK_URL_REFUSED : self::CODE_SDK_UNAVAILABLE;
    }

    /**
     * Logs the replacement locally and reports it to ComfinoPay at most once per code per 24 hours.
     *
     * @param string $code one of the CODE_* constants
     * @param string $message no customer data
     *
     * @return void
     */
    public static function report($code, $message)
    {
        ErrorLogger::logError('Loan selection', "[$code] $message");

        try {
            $option_name = self::REPORT_TIMESTAMP_PREFIX . $code;
            $reported_at = (int) \Configuration::getGlobalValue($option_name);

            if ($reported_at > 0 && time() - $reported_at < self::REPORT_INTERVAL) {
                return;
            }

            \Configuration::updateGlobalValue($option_name, time());

            ErrorLogger::sendReport($code, $message);
        } catch (\Exception $e) {
            // Reporting is best-effort - the local log above keeps the details.
        }
    }

    /**
     * Names of the install-wide report timestamps, removed on uninstall.
     *
     * @return string[]
     */
    public static function getReportTimestampOptions()
    {
        return [
            self::REPORT_TIMESTAMP_PREFIX . self::CODE_DEFAULTED,
            self::REPORT_TIMESTAMP_PREFIX . self::CODE_SDK_UNAVAILABLE,
            self::REPORT_TIMESTAMP_PREFIX . self::CODE_SDK_URL_REFUSED,
        ];
    }
}
