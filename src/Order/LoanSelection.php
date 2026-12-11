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

use Comfino\Api\Dto\Payment\LoanTypeEnum;
use Comfino\DebugLogger;
use Comfino\ErrorLogger;
use Comfino\Extended\Api\Dto\Plugin\ErrorCategory;
use Comfino\Extended\Api\Dto\Plugin\OperationContext;
use Comfino\PluginShared\CacheManager;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The financing product (type and term) a shopper picked in the paywall, kept in a cart-scoped cookie as a fallback
 * for checkouts that do not post the hidden loan inputs, and validated the same way wherever it comes from.
 *
 * A selection is also checked against the offers for the current cart amount: a type that is not offered is replaced
 * like a missing selection, and a term that is not offered by the closest offered term. An order is never refused
 * because of the selection (custom templates and one-page checkouts can lose it on the way); every replacement is
 * recorded on the order, and the shopper still sees and confirms the real offer on the ComfinoPay application pages.
 */
final class LoanSelection
{
    public const COOKIE_KEY = 'comfino_loan_selection';
    public const MAX_TERM = 120;
    /* Report codes are stored with at most 20 characters: longer ones are cut and can no longer be told apart. */
    public const CODE_RECOVERED = 'LOAN_SEL_RECOVERED';
    public const CODE_DEFAULTED = 'LOAN_SEL_DEFAULTED';
    public const CODE_SDK_UNAVAILABLE = 'LOAN_SEL_SDK_UNAVAIL';

    /* Why a selection was replaced, for the order message. */
    public const REASON_TERM_NOT_OFFERED = 'term_not_offered';
    public const REASON_TYPE_NOT_OFFERED = 'type_not_offered';
    public const REASON_RECOVERED = 'recovered';
    public const REASON_DEFAULTED = 'defaulted';
    public const REASON_SDK_UNAVAILABLE = 'sdk_unavailable';

    /** Offers for one amount are reused this long, so a retried order does not ask the API again. */
    public const OFFERS_CACHE_TTL = 300;

    private const REPORT_INTERVAL = 86400;
    private const STATE_TTL = 2592000;
    private const EXCLUDED_DEFAULT_TYPES = ['INSTANT_PAYMENTS', 'BLIK'];

    /**
     * Validates a selection against the loan type enum, the term bound and, when product type filters are active, the
     * allowed product types (null means "no filter", not "no validation").
     *
     * @param string[]|null $allowedProductTypes
     *
     * @return array{0: string, 1: int}|null [type, term] or null when the selection is not acceptable
     */
    public static function validate(string $loanType, int $loanTerm, ?array $allowedProductTypes): ?array
    {
        $loanType = trim($loanType);

        if ($loanType === '' || $loanTerm < 1 || $loanTerm > self::MAX_TERM || preg_match('/^[A-Z_]{1,40}$/', $loanType) !== 1) {
            return null;
        }

        try {
            new LoanTypeEnum($loanType);
        } catch (\Throwable $e) {
            return null;
        }

        if ($allowedProductTypes !== null && !in_array($loanType, array_map('strval', $allowedProductTypes), true)) {
            return null;
        }

        return [$loanType, $loanTerm];
    }

    /**
     * Picks the default financial product when the shopper's selection is unavailable (direct-redirect mode with no paywall, or an order posted without a usable selection): the
     * first offer, skipping INSTANT_PAYMENTS and BLIK. INSTANT_PAYMENTS starts a completely different payment path that
     * cannot be changed later, and BLIK is excluded as a default as well. When only excluded types are offered, nothing
     * is chosen.
     *
     * @param object[] $financialProducts Offers in the order returned by the financial products endpoint.
     *
     * @return object|null
     */
    public static function selectDefaultProduct(array $financialProducts)
    {
        foreach ($financialProducts as $financialProduct) {
            if (!in_array((string) $financialProduct->type, self::EXCLUDED_DEFAULT_TYPES, true)) {
                return $financialProduct;
            }
        }

        return null;
    }

    /**
     * Cart total in minor units, computed the same way wherever a selection is stored or read back.
     */
    public static function getCartTotal(\Cart $cart): int
    {
        return (int) round(round($cart->getOrderTotal(), 2) * 100);
    }

    /**
     * @param int $cartTotal Server cart total in minor units at the time of the selection, never a value from the request
     */
    public static function store(\Cookie $cookie, int $cartId, string $loanType, int $loanTerm, int $cartTotal): void
    {
        $cookie->{self::COOKIE_KEY} = json_encode(['cart' => $cartId, 'total' => $cartTotal, 'type' => $loanType, 'term' => $loanTerm]);
        $cookie->write();
    }

    /**
     * A choice made for another cart total is not returned: it was an offer for a different amount.
     *
     * @param int $cartTotal Current server cart total in minor units
     *
     * @return array{0: string, 1: int}|null Raw [type, term] stored for this cart and total, not yet validated.
     */
    public static function load(\Cookie $cookie, int $cartId, int $cartTotal): ?array
    {
        $stored = isset($cookie->{self::COOKIE_KEY}) ? json_decode((string) $cookie->{self::COOKIE_KEY}, true) : null;

        if (!is_array($stored) || (int) ($stored['cart'] ?? 0) !== $cartId || $cartId === 0) {
            return null;
        }

        if (!isset($stored['total']) || (int) $stored['total'] !== $cartTotal) {
            return null;
        }

        return [(string) ($stored['type'] ?? ''), (int) ($stored['term'] ?? 0)];
    }

    /**
     * Reduces the financial products returned for an amount to what the selection check needs, in the API's order.
     *
     * @param object[] $financialProducts Offers as returned by the financial products endpoint
     *
     * @return array<int, array{type: string, loanTerm: int, terms: int[]}> Terms ascending, without duplicates
     */
    public static function normalizeOffers(array $financialProducts): array
    {
        $offers = [];

        foreach ($financialProducts as $financialProduct) {
            if (!is_object($financialProduct) || !isset($financialProduct->type)) {
                continue;
            }

            $terms = [(int) ($financialProduct->loanTerm ?? 0)];

            foreach (is_array($financialProduct->loanParameters ?? null) ? $financialProduct->loanParameters : [] as $parameters) {
                if (is_object($parameters) && isset($parameters->loanTerm)) {
                    $terms[] = (int) $parameters->loanTerm;
                }
            }

            $terms = array_values(array_unique(array_filter(
                $terms,
                static function (int $term): bool { return $term > 0; }
            )));

            sort($terms);

            $offers[] = [
                'type' => (string) $financialProduct->type,
                'loanTerm' => (int) ($financialProduct->loanTerm ?? 0),
                'terms' => $terms,
            ];
        }

        return $offers;
    }

    /**
     * Cache key of the offers for one amount, product type filter and term limits.
     *
     * @param string[]|null $allowedProductTypes
     * @param mixed $termLimits Term limits sent with the query
     */
    public static function getOffersCacheKey(int $amount, ?array $allowedProductTypes, $termLimits): string
    {
        return 'loan_selection_offers.' . md5(json_encode([$amount, $allowedProductTypes, $termLimits]));
    }

    /**
     * Checks a selection against the offers for the current amount.
     *
     * @param array{0: string, 1: int} $selection Validated [type, term]
     * @param array<int, array{type: string, loanTerm: int, terms: int[]}> $offers From normalizeOffers()
     *
     * @return array{0: string, 1: int}|null The selection, the same type with its closest offered term (the shorter one
     *                                       on a tie), or null when the type is not offered
     */
    public static function matchOffer(array $selection, array $offers): ?array
    {
        [$loanType, $loanTerm] = $selection;
        $offeredTerms = null;

        foreach ($offers as $offer) {
            if ($offer['type'] === $loanType) {
                $offeredTerms = array_merge($offeredTerms ?? [], $offer['terms']);
            }
        }

        if ($offeredTerms === null) {
            return null;
        }

        if ($offeredTerms === [] || in_array($loanTerm, $offeredTerms, true)) {
            return $selection;
        }

        $offeredTerms = array_values(array_unique($offeredTerms));

        sort($offeredTerms);

        $closestTerm = $offeredTerms[0];

        foreach ($offeredTerms as $offeredTerm) {
            // Ascending, so on equal distance the shorter term found first is kept.
            if (abs($offeredTerm - $loanTerm) < abs($closestTerm - $loanTerm)) {
                $closestTerm = $offeredTerm;
            }
        }

        return [$loanType, $closestTerm];
    }

    /**
     * Checks a validated selection against the offers. Without offers (API unavailable or nothing offered) the selection
     * is kept as it is: the check never adds a refusal of its own.
     *
     * @param array{0: string, 1: int} $selection
     * @param array<int, array{type: string, loanTerm: int, terms: int[]}>|null $offers From normalizeOffers()
     *
     * @return array{0: array{0: string, 1: int}|null, 1: string|null} [selection to use, or null when its type is not
     *                                                                 offered; replacement reason or null]
     */
    public static function checkAgainstOffers(array $selection, ?array $offers): array
    {
        if (empty($offers)) {
            return [$selection, null];
        }

        $matched = self::matchOffer($selection, $offers);

        if ($matched === null) {
            return [null, self::REASON_TYPE_NOT_OFFERED];
        }

        return [$matched, $matched[1] !== $selection[1] ? self::REASON_TERM_NOT_OFFERED : null];
    }

    /**
     * Decides the financing offer of an order: the posted selection, else the stored choice for the same cart total,
     * else the default offer, each checked against the offers for the cart amount.
     *
     * @param array{0: string, 1: int}|null $posted Validated selection posted with the order
     * @param array{0: string, 1: int}|null $stored Validated choice stored for this cart and total
     * @param array<int, array{type: string, loanTerm: int, terms: int[]}>|null $offers From normalizeOffers(), null
     *                                                                                  when the API could not be asked
     *
     * @return array{selection: array{0: string, 1: int}|null, requested: array{0: string, 1: int}|null, reason: string|null, source: string}
     *         Source is "posted", "stored" or "default"; selection is null only when no default offer exists either
     */
    public static function resolve(?array $posted, ?array $stored, ?array $offers): array
    {
        if ($posted !== null) {
            [$selection, $reason] = self::checkAgainstOffers($posted, $offers);

            if ($selection !== null) {
                return ['selection' => $selection, 'requested' => $posted, 'reason' => $reason, 'source' => 'posted'];
            }
        }

        if ($stored !== null) {
            [$selection, $reason] = self::checkAgainstOffers($stored, $offers);

            if ($selection !== null) {
                return [
                    'selection' => $selection,
                    'requested' => $posted ?? $stored,
                    'reason' => $posted !== null ? self::REASON_TYPE_NOT_OFFERED : ($reason ?? self::REASON_RECOVERED),
                    'source' => 'stored',
                ];
            }
        }

        $defaultProduct = self::selectDefaultProduct(array_map(
            static function (array $offer) {
                return (object) $offer;
            },
            $offers ?? []
        ));

        return [
            'selection' => $defaultProduct !== null ? [(string) $defaultProduct->type, (int) $defaultProduct->loanTerm] : null,
            'requested' => $posted ?? $stored,
            'reason' => $posted !== null || $stored !== null ? self::REASON_TYPE_NOT_OFFERED : self::REASON_DEFAULTED,
            'source' => 'default',
        ];
    }

    /**
     * Tells whether the offer sent to ComfinoPay differs from what the shopper's checkout submitted. A selection that
     * was restored from the stored choice is the same offer, so it needs no order message.
     *
     * @param array{0: string, 1: int}|null $requested What the checkout submitted (null when nothing usable arrived)
     * @param array{0: string, 1: int} $used What was sent to ComfinoPay
     */
    public static function differsFromRequested(?array $requested, array $used): bool
    {
        return $requested === null || (string) $requested[0] !== (string) $used[0] || (int) $requested[1] !== (int) $used[1];
    }

    /**
     * Private order message recording that the financing offer sent to ComfinoPay is not the one the shopper's checkout
     * submitted, and why.
     *
     * @param array{0: string, 1: int}|null $requested What the checkout submitted (null when nothing usable arrived)
     * @param array{0: string, 1: int} $used What was sent to ComfinoPay
     * @param string $reason One of the REASON_* constants
     * @param callable $translate Translator of the English texts (Main::translate in the module)
     */
    public static function getSubstitutionMessage(?array $requested, array $used, string $reason, callable $translate): string
    {
        $offerText = $translate('%s, %d months');
        $reasons = [
            self::REASON_TERM_NOT_OFFERED => 'The selected term is not offered for the order amount, so the closest offered term was used.',
            self::REASON_TYPE_NOT_OFFERED => 'The selected financing type is not offered for the order amount, so another offer was used.',
            self::REASON_RECOVERED => 'The selection did not arrive with the order, so the earlier choice of the shopper was used.',
            self::REASON_DEFAULTED => 'No usable selection arrived with the order, so the default financing offer was used.',
            self::REASON_SDK_UNAVAILABLE => 'The ComfinoPay payment window could not be loaded for the shopper, so the default financing offer was used. The shopper chooses the offer on the ComfinoPay pages.',
        ];

        return sprintf(
            $translate('ComfinoPay: the offer sent with the order differs from the shopper\'s selection. Selected: %s. Used: %s. %s'),
            $requested !== null ? sprintf($offerText, $requested[0], $requested[1]) : $translate('none'),
            sprintf($offerText, $used[0], $used[1]),
            $translate($reasons[$reason] ?? $reasons[self::REASON_DEFAULTED])
        );
    }

    /**
     * Counts one occurrence of a code and tells whether a report is due: the first occurrence is due at once, then one
     * report per interval. The counter keeps accumulating between reports, so a due report carries the number of
     * occurrences since the previous report and its start time.
     *
     * @param string $code One of the CODE_* constants.
     *
     * @return array{count: int, since: int}|null Summary to report, or null when the interval has not elapsed yet.
     */
    public static function recordOccurrence(string $code): ?array
    {
        $cacheKey = 'loan_selection_report.' . strtolower($code);
        $now = time();
        $state = CacheManager::get($cacheKey);

        if (!is_array($state) || !isset($state['since'], $state['count'])) {
            $state = ['since' => $now, 'count' => 0, 'reported' => false];
        }

        $state['count'] = (int) $state['count'] + 1;
        $due = empty($state['reported']) || $now - (int) $state['since'] >= self::REPORT_INTERVAL;

        if ($due) {
            $summary = ['count' => $state['count'], 'since' => (int) $state['since']];

            $state = ['since' => $now, 'count' => 0, 'reported' => true];
        } else {
            $summary = null;
        }

        CacheManager::set($cacheKey, $state, self::STATE_TTL);

        return $summary;
    }

    /**
     * Logs the missing selection locally and reports it to ComfinoPay at most once per code per 24 hours. The report
     * is a summary: the number of occurrences since the previous report, to show the scale of the problem in the shop.
     * It comes from the backend: only the controller sees a POST that arrives without the selection.
     *
     * @param string $code One of the CODE_* constants.
     * @param string[] $missingFields
     */
    public static function reportNotPosted(string $code, array $missingFields): void
    {
        $checkoutKind = COMFINO_PS_17 ? '1.7+' : '1.6';

        DebugLogger::logEvent('[PAYMENT]', 'Loan selection not posted', [
            'code' => $code,
            'missing_fields' => $missingFields,
            'checkout' => $checkoutKind,
        ]);

        if (($summary = self::recordOccurrence($code)) === null) {
            return;
        }

        try {
            ErrorLogger::sendWarning(
                ErrorCategory::ConfigurationError,
                OperationContext::OrderCreation,
                $code,
                sprintf(
                    'Orders submitted without the selected financing offer: %d since %s (missing in the latest: %s), '
                    . 'checkout %s, %s.',
                    $summary['count'],
                    // No colons: the report redaction reads a hh:mm:ss time as an IPv6 address.
                    gmdate('Y-m-d\\TH.i.s', $summary['since']) . 'Z',
                    implode(', ', $missingFields),
                    $checkoutKind,
                    [
                        self::CODE_RECOVERED => 'selection recovered from the stored choice',
                        self::CODE_SDK_UNAVAILABLE => 'payment window not loaded, safe default financing offer used',
                    ][$code] ?? 'safe default financing offer used'
                )
            );
        } catch (\Throwable $e) {
            // Reporting is best-effort.
        }
    }
}
