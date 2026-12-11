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

namespace Comfino\Tests\Unit\Order;

use Comfino\Order\LoanSelection;
use Comfino\PluginShared\CacheManager;
use Comfino\Tests\TestState;
use PHPUnit\Framework\TestCase;

/**
 * Loan selection validation, the cart- and amount-scoped cookie fallback, the check against the offers for the cart
 * amount, the order message of a replacement and the 24 h warning dedupe.
 */
class LoanSelectionTest extends TestCase
{
    /**
     * @dataProvider selectionProvider
     */
    public function testValidate($type, $term, $allowed, $expected)
    {
        $this->assertSame($expected, LoanSelection::validate($type, $term, $allowed));
    }

    public function selectionProvider()
    {
        return [
            'valid, no filter' => ['PAY_LATER', 12, null, ['PAY_LATER', 12]],
            'valid, allowed' => ['PAY_LATER', 12, ['PAY_LATER', 'BLIK'], ['PAY_LATER', 12]],
            'not in allowlist' => ['LEASING', 12, ['PAY_LATER'], null],
            'empty filter result' => ['PAY_LATER', 12, [], null],
            'unknown type' => ['MADE_UP', 12, null, null],
            'lowercase type' => ['pay_later', 12, null, null],
            'markup' => ['<script>', 12, null, null],
            'empty' => ['', 0, null, null],
            'zero term' => ['PAY_LATER', 0, null, null],
            'negative term' => ['PAY_LATER', -3, null, null],
            'term above bound' => ['PAY_LATER', 121, null, null],
        ];
    }

    public function testCookieRoundTripIsCartScoped()
    {
        $cookie = new \Cookie();

        LoanSelection::store($cookie, 7, 'INSTALLMENTS_ZERO_PERCENT', 10, 200000);

        $this->assertSame(['INSTALLMENTS_ZERO_PERCENT', 10], LoanSelection::load($cookie, 7, 200000));
        $this->assertNull(LoanSelection::load($cookie, 8, 200000), 'Another cart must not see the selection.');
        $this->assertNull(LoanSelection::load($cookie, 0, 200000));
        $this->assertNull(LoanSelection::load(new \Cookie(), 7, 200000));
    }

    /**
     * A choice made at 2,000 PLN is not reused after the cart grew to 2,300 PLN: it was an offer for another amount.
     */
    public function testCookieOfAnotherCartTotalIsIgnored()
    {
        $cookie = new \Cookie();

        LoanSelection::store($cookie, 7, 'INSTALLMENTS_ZERO_PERCENT', 36, 200000);

        $this->assertNull(LoanSelection::load($cookie, 7, 230000));

        // A cookie written before the total was stored is not trusted either.
        $cookie->{LoanSelection::COOKIE_KEY} = json_encode(['cart' => 7, 'type' => 'PAY_LATER', 'term' => 1]);

        $this->assertNull(LoanSelection::load($cookie, 7, 200000));
    }

    public function testCartTotalIsInMinorUnits()
    {
        $cart = new \Cart();
        $cart->orderTotal = 2299.995;

        $this->assertSame(230000, LoanSelection::getCartTotal($cart));
    }

    public function testOffersAreReducedToTypeAndTerms()
    {
        $offers = LoanSelection::normalizeOffers([
            $this->product('INSTALLMENTS_ZERO_PERCENT', 10, [10, 3, 6, 10]),
            $this->product('PAY_LATER', 1, []),
            'not an offer',
        ]);

        $this->assertSame(
            [
                ['type' => 'INSTALLMENTS_ZERO_PERCENT', 'loanTerm' => 10, 'terms' => [3, 6, 10]],
                ['type' => 'PAY_LATER', 'loanTerm' => 1, 'terms' => [1]],
            ],
            $offers
        );
    }

    /**
     * @dataProvider offerMatchProvider
     */
    public function testSelectionIsMatchedAgainstTheOffers(array $selection, $expected)
    {
        $offers = LoanSelection::normalizeOffers([
            $this->product('INSTALLMENTS_ZERO_PERCENT', 10, [6, 10, 12]),
            $this->product('CONVENIENT_INSTALLMENTS', 24, [12, 18, 24, 36, 48]),
        ]);

        $this->assertSame($expected, LoanSelection::matchOffer($selection, $offers));
    }

    public function offerMatchProvider()
    {
        return [
            'offered term' => [['CONVENIENT_INSTALLMENTS', 36], ['CONVENIENT_INSTALLMENTS', 36]],
            'default term of the offer' => [['INSTALLMENTS_ZERO_PERCENT', 10], ['INSTALLMENTS_ZERO_PERCENT', 10]],
            'closest term' => [['CONVENIENT_INSTALLMENTS', 40], ['CONVENIENT_INSTALLMENTS', 36]],
            'tie goes to the shorter term' => [['CONVENIENT_INSTALLMENTS', 30], ['CONVENIENT_INSTALLMENTS', 24]],
            'below the shortest' => [['INSTALLMENTS_ZERO_PERCENT', 1], ['INSTALLMENTS_ZERO_PERCENT', 6]],
            'above the longest' => [['CONVENIENT_INSTALLMENTS', 120], ['CONVENIENT_INSTALLMENTS', 48]],
            'type not offered' => [['PAY_LATER', 1], null],
        ];
    }

    public function testOfferWithoutTermsKeepsTheSelection()
    {
        $offers = [['type' => 'LEASING', 'loanTerm' => 0, 'terms' => []]];

        $this->assertSame(['LEASING', 24], LoanSelection::matchOffer(['LEASING', 24], $offers));
    }

    public function testOffersCacheKeyDependsOnAmountTypesAndLimits()
    {
        $key = LoanSelection::getOffersCacheKey(200000, ['PAY_LATER'], null);

        $this->assertSame($key, LoanSelection::getOffersCacheKey(200000, ['PAY_LATER'], null));
        $this->assertNotSame($key, LoanSelection::getOffersCacheKey(230000, ['PAY_LATER'], null));
        $this->assertNotSame($key, LoanSelection::getOffersCacheKey(200000, null, null));
        $this->assertNotSame($key, LoanSelection::getOffersCacheKey(200000, ['PAY_LATER'], [['type' => 'PAY_LATER', 'maxTerm' => 3]]));
    }

    /**
     * @dataProvider substitutionMessageProvider
     */
    public function testSubstitutionMessageNamesBothOffersAndTheReason($requested, $reason, $expectedPart)
    {
        $message = LoanSelection::getSubstitutionMessage($requested, ['CONVENIENT_INSTALLMENTS', 36], $reason, 'strval');

        $this->assertContains('Used: CONVENIENT_INSTALLMENTS, 36 months.', $message);
        $this->assertContains($expectedPart, $message);
        $this->assertSame($message, strip_tags($message), 'The order message is plain text.');
    }

    public function substitutionMessageProvider()
    {
        return [
            'term' => [['CONVENIENT_INSTALLMENTS', 40], LoanSelection::REASON_TERM_NOT_OFFERED, 'Selected: CONVENIENT_INSTALLMENTS, 40 months. Used: CONVENIENT_INSTALLMENTS, 36 months. The selected term is not offered'],
            'type' => [['PAY_LATER', 1], LoanSelection::REASON_TYPE_NOT_OFFERED, 'Selected: PAY_LATER, 1 months. Used: CONVENIENT_INSTALLMENTS, 36 months. The selected financing type is not offered'],
            'recovered' => [['CONVENIENT_INSTALLMENTS', 36], LoanSelection::REASON_RECOVERED, 'earlier choice of the shopper'],
            'defaulted' => [null, LoanSelection::REASON_DEFAULTED, 'Selected: none. Used: CONVENIENT_INSTALLMENTS, 36 months. No usable selection'],
            'payment window not loaded' => [null, LoanSelection::REASON_SDK_UNAVAILABLE, 'Selected: none. Used: CONVENIENT_INSTALLMENTS, 36 months. The ComfinoPay payment window could not be loaded'],
        ];
    }

    public function testRestoredSelectionIsNotAReplacement()
    {
        $used = ['CONVENIENT_INSTALLMENTS', 36];

        $this->assertFalse(LoanSelection::differsFromRequested(['CONVENIENT_INSTALLMENTS', 36], $used));
        $this->assertTrue(LoanSelection::differsFromRequested(['CONVENIENT_INSTALLMENTS', 40], $used));
        $this->assertTrue(LoanSelection::differsFromRequested(['PAY_LATER', 36], $used));
        $this->assertTrue(LoanSelection::differsFromRequested(null, $used));
    }

    public function testTamperedCookieYieldsNothingUsable()
    {
        $cookie = new \Cookie();
        $cookie->{LoanSelection::COOKIE_KEY} = '{not json';

        $this->assertNull(LoanSelection::load($cookie, 7, 200000));

        $cookie->{LoanSelection::COOKIE_KEY} = json_encode(['cart' => 7, 'total' => 200000, 'type' => '<b>', 'term' => 'x']);
        $stored = LoanSelection::load($cookie, 7, 200000);

        $this->assertNull(LoanSelection::validate($stored[0], $stored[1], null));
    }

    public function testOccurrencesAccumulateBetweenDailyReports()
    {
        $key = 'loan_selection_report.loan_sel_defaulted';

        $first = LoanSelection::recordOccurrence(LoanSelection::CODE_DEFAULTED);

        $this->assertSame(1, $first['count']);
        $this->assertNull(LoanSelection::recordOccurrence(LoanSelection::CODE_DEFAULTED));
        $this->assertNull(LoanSelection::recordOccurrence(LoanSelection::CODE_DEFAULTED));
        $this->assertNull(CacheManager::get('loan_selection_report.loan_sel_recovered'));

        $state = CacheManager::get($key);

        $this->assertSame(2, $state['count']);

        $state['since'] = time() - 86401;
        CacheManager::set($key, $state, 86400);

        $summary = LoanSelection::recordOccurrence(LoanSelection::CODE_DEFAULTED);

        $this->assertSame(3, $summary['count']);
        $this->assertSame($state['since'], $summary['since']);
        $this->assertSame(0, CacheManager::get($key)['count']);
        $this->assertNull(LoanSelection::recordOccurrence(LoanSelection::CODE_DEFAULTED));
    }

    /**
     * @dataProvider defaultProductProvider
     */
    public function testDefaultProductSkipsInstantPaymentsAndBlik(array $types, $expected)
    {
        $products = array_map(static function ($type) {
            return (object) ['type' => $type, 'loanTerm' => 12];
        }, $types);

        $selected = LoanSelection::selectDefaultProduct($products);

        $this->assertSame($expected, $selected === null ? null : $selected->type);
    }

    public function defaultProductProvider()
    {
        return [
            'first is fine' => [['INSTALLMENTS_ZERO_PERCENT', 'INSTANT_PAYMENTS'], 'INSTALLMENTS_ZERO_PERCENT'],
            'instant payments first' => [['INSTANT_PAYMENTS', 'PAY_LATER'], 'PAY_LATER'],
            'blik first' => [['BLIK', 'PAY_LATER'], 'PAY_LATER'],
            'both excluded first' => [['INSTANT_PAYMENTS', 'BLIK', 'COMPANY_BNPL', 'PAY_LATER'], 'COMPANY_BNPL'],
            'both excluded, reversed' => [['BLIK', 'INSTANT_PAYMENTS', 'LEASING'], 'LEASING'],
            'only excluded' => [['INSTANT_PAYMENTS', 'BLIK'], null],
            'empty' => [[], null],
        ];
    }

    /**
     * @dataProvider resolutionProvider
     */
    public function testOrderOfferResolution($posted, $stored, $offersAvailable, $expected)
    {
        $offers = $offersAvailable ? LoanSelection::normalizeOffers([
            $this->product('INSTANT_PAYMENTS', 1, []),
            $this->product('CONVENIENT_INSTALLMENTS', 24, [12, 24, 36]),
            $this->product('PAY_LATER', 1, []),
        ]) : null;

        $this->assertSame($expected, LoanSelection::resolve($posted, $stored, $offers));
    }

    public function resolutionProvider()
    {
        $conv36 = ['CONVENIENT_INSTALLMENTS', 36];
        $default = ['CONVENIENT_INSTALLMENTS', 24];

        return [
            'posted and offered' => [$conv36, null, true,
                ['selection' => $conv36, 'requested' => $conv36, 'reason' => null, 'source' => 'posted']],
            'posted term not offered: closest offered term' => [['CONVENIENT_INSTALLMENTS', 40], null, true,
                ['selection' => $conv36, 'requested' => ['CONVENIENT_INSTALLMENTS', 40], 'reason' => LoanSelection::REASON_TERM_NOT_OFFERED, 'source' => 'posted']],
            'posted type not offered: stored choice' => [['LEASING', 24], ['PAY_LATER', 1], true,
                ['selection' => ['PAY_LATER', 1], 'requested' => ['LEASING', 24], 'reason' => LoanSelection::REASON_TYPE_NOT_OFFERED, 'source' => 'stored']],
            'posted type not offered: default, skipping instant payments' => [['LEASING', 24], null, true,
                ['selection' => $default, 'requested' => ['LEASING', 24], 'reason' => LoanSelection::REASON_TYPE_NOT_OFFERED, 'source' => 'default']],
            'nothing posted: stored choice' => [null, $conv36, true,
                ['selection' => $conv36, 'requested' => $conv36, 'reason' => LoanSelection::REASON_RECOVERED, 'source' => 'stored']],
            'nothing posted: stored term no longer offered' => [null, ['CONVENIENT_INSTALLMENTS', 48], true,
                ['selection' => $conv36, 'requested' => ['CONVENIENT_INSTALLMENTS', 48], 'reason' => LoanSelection::REASON_TERM_NOT_OFFERED, 'source' => 'stored']],
            'nothing posted: stored type no longer offered, default with the previous choice shown' => [null, ['LEASING', 24], true,
                ['selection' => $default, 'requested' => ['LEASING', 24], 'reason' => LoanSelection::REASON_TYPE_NOT_OFFERED, 'source' => 'default']],
            'nothing usable: default' => [null, null, true,
                ['selection' => $default, 'requested' => null, 'reason' => LoanSelection::REASON_DEFAULTED, 'source' => 'default']],
            'API unavailable: posted kept as it is' => [['CONVENIENT_INSTALLMENTS', 40], null, false,
                ['selection' => ['CONVENIENT_INSTALLMENTS', 40], 'requested' => ['CONVENIENT_INSTALLMENTS', 40], 'reason' => null, 'source' => 'posted']],
            'API unavailable and nothing posted: stored kept' => [null, ['LEASING', 24], false,
                ['selection' => ['LEASING', 24], 'requested' => ['LEASING', 24], 'reason' => LoanSelection::REASON_RECOVERED, 'source' => 'stored']],
            'API unavailable and nothing at all: no offer to send' => [null, null, false,
                ['selection' => null, 'requested' => null, 'reason' => LoanSelection::REASON_DEFAULTED, 'source' => 'default']],
        ];
    }

    /**
     * The payment controller takes the stored choice for the current cart total, decides through resolve(), refuses
     * only when no offer exists at all, and passes a replacement to validateOrder() as the private order message.
     */
    public function testPaymentControllerUsesTheResolution()
    {
        $controller = file_get_contents(__DIR__ . '/../../../controllers/front/payment.php');

        $this->assertContains('LoanSelection::load($this->context->cookie, (int) $cart->id, LoanSelection::getCartTotal($cart))', $controller);
        $this->assertContains('$resolution = LoanSelection::resolve(', $controller);
        $this->assertContains("if (\$resolution['selection'] === null) {", $controller);
        $this->assertRegExp('/->validateOrder\(\s*\(int\) \$cart->id,\s*[^;]*?\$this->module->displayName,\s*\$orderMessage,/s', $controller);

        $selectionController = file_get_contents(__DIR__ . '/../../../controllers/front/selection.php');

        $this->assertContains('LoanSelection::getCartTotal($cart)', $selectionController);
    }

    /**
     * When the checkout says the payment window could not be loaded, neither the posted nor the stored selection is
     * used, the default offer goes out with its own reason and report code, and the not-posted report is not sent.
     * Direct redirect mode is not an emergency.
     */
    public function testPaymentControllerUsesTheDefaultOfferWhenThePaymentWindowFailed()
    {
        $controller = file_get_contents(__DIR__ . '/../../../controllers/front/payment.php');

        $this->assertContains("\$sdkUnavailable = Tools::getValue('comfino_sdk_unavailable') === '1';", $controller);
        $this->assertContains('$sdkEmergency = $sdkUnavailable && !$directRedirect;', $controller);
        $this->assertRegExp('/if \(\$sdkEmergency\) \{\s*\$postedSelection = null;\s*\$storedSelection = null;/', $controller);
        $this->assertRegExp('/\$substitutionReason = LoanSelection::REASON_SDK_UNAVAILABLE;\s*\$notPostedReport = \[LoanSelection::CODE_SDK_UNAVAILABLE,/', $controller);
        $this->assertContains("&& !\$directRedirect && !\$sdkEmergency) {", $controller);
    }

    /**
     * The not-posted report is sent once, and only after ComfinoPay accepted the order and its application URL: a
     * checkout that fails validation or the API call and is submitted again must not be counted twice.
     */
    public function testPaymentControllerReportsTheMissingSelectionOnlyAfterTheOrderIsAccepted()
    {
        $controller = file_get_contents(__DIR__ . '/../../../controllers/front/payment.php');

        $this->assertSame(1, substr_count($controller, 'LoanSelection::reportNotPosted('));

        $reportedAt = strpos($controller, 'LoanSelection::reportNotPosted(');

        $this->assertGreaterThan(strpos($controller, 'ApiClient::getInstance()->createOrder($order)'), $reportedAt);
        $this->assertGreaterThan(strpos($controller, 'if (!$this->isAllowedApplicationUrl($applicationUrl)) {'), $reportedAt);
        $this->assertLessThan(strpos($controller, 'Tools::redirect($applicationUrl);'), $reportedAt);
    }

    public function testEmergencyResolutionIsTheDefaultOffer()
    {
        $offers = LoanSelection::normalizeOffers([$this->product('CONVENIENT_INSTALLMENTS', 36, [12, 24, 36])]);
        $resolution = LoanSelection::resolve(null, null, $offers);

        $this->assertSame(['CONVENIENT_INSTALLMENTS', 36], $resolution['selection']);
        $this->assertSame('default', $resolution['source']);
        $this->assertNull($resolution['requested']);
    }

    protected function setUp()
    {
        parent::setUp();

        TestState::reset();
        CacheManager::init('');
        putenv('COMFINO_DEV_ENV=TRUE'); // Keeps the shared ErrorLogger from sending anything.
    }

    protected function tearDown()
    {
        putenv('COMFINO_DEV_ENV');
        CacheManager::init('');
        TestState::reset();

        parent::tearDown();
    }

    private function product($type, $loanTerm, array $parameterTerms)
    {
        return (object) [
            'type' => $type,
            'loanTerm' => $loanTerm,
            'loanParameters' => array_map(static function ($term) {
                return (object) ['loanTerm' => $term];
            }, $parameterTerms),
        ];
    }
}
