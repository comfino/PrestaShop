# Changelog

## [4.5.3](https://github.com/comfino/PrestaShop/tree/4.5.3) (2026-12-11)

### Fixed
- An uncaught error "strncmp(): Argument #2 must be of type string, int given" on requests carrying a numeric server variable name (bundled HTTP request library).

## [4.5.2](https://github.com/comfino/PrestaShop/tree/4.5.2) (2026-12-11)

### Fixed
- The private order note about a changed financing offer is no longer added when the offer sent to ComfinoPay is the same as the shopper's choice (for example when the choice reached the order from the earlier selection instead of the checkout form).
- When the offers do differ, the note names the shopper's previous choice, including a choice that is no longer available for the order amount, and the offer that was used instead. The note wording was clarified.
- A checkout submitted without the selected financing offer is reported to ComfinoPay only once the order was accepted, so a checkout that failed and was submitted again is no longer counted twice.
- The order note and the report about differing amounts show the amount reported by ComfinoPay in the currency of the status update, so a currency mismatch is visible.
- Polish order note: the repayment period of an offer is shown in brackets ("INSTALLMENTS_ZERO_PERCENT (12 mies.)"), without a doubled full stop.

## [4.5.1](https://github.com/comfino/PrestaShop/tree/4.5.1) (2026-12-10)

### Added
- Waiting cancellations and error reports are now also sent on an ordinary shop visit once ComfinoPay answers again (checked at most once a minute), so they no longer depend on the cron task.
- The shop environment report says whether the Cron tasks manager module is installed and enabled.

### Fixed
- Reports about the payment window failing to load now say why it failed: a file not delivered by the ComfinoPay CDN, a timeout, a payment window that loaded but could not start, or a refused script address. Only files not delivered count as an outage of the ComfinoPay CDN, so a start-up failure no longer starts other shoppers' checkouts in the emergency mode.

## [4.5.0](https://github.com/comfino/PrestaShop/tree/4.5.0) (2026-12-08)

### Added
- Order cancellations are retried automatically when ComfinoPay is temporarily unreachable.
- Error reports are kept and sent again when ComfinoPay is temporarily unreachable.
- The Plugin diagnostics tab shows the connection state, waiting cancellations and whether all module files come from the same version; a back office notice appears when cancellations are on hold.
- ComfinoPay stays available as a simple payment method when the payment window cannot be loaded.
- The checkout payment label can show the names of the selected financing offers, separated by commas.
- Added a standalone-calculator mode for the price widget.
- Added shopper journey statistics settings, including an optional consent checkbox for shops without their own cookie banner.
- Module errors also appear in Advanced Parameters > Logs, without personal data.
- Added an "External services" section to the documentation.

### Changed
- API key fields are masked: a saved key is never shown, and leaving a field empty keeps it.
- The ComfinoPay payment option is hidden for a few minutes while ComfinoPay does not answer.
- Financing offer, widget type and creditor lists are cached more carefully: a failed request is not repeated for a few minutes, the last good list is used while ComfinoPay does not answer, and shops no longer refresh the lists all at the same time.
- The checkout page no longer waits for the payment window, and the window is more stable in one-page checkouts.
- The financing offer of an order is checked against the order amount, and every change is noted on the order.
- Before an order is marked as paid, its amount is verified; a mismatch leaves the order unchanged and adds a private note.
- Item prices sent with an order match the prices actually charged for each cart line.
- The module no longer contacts ComfinoPay before an API key is entered.
- The update notice is shown only to staff who can manage the module.
- Module upgrades remove files that the new version no longer ships.

### Security
- Orders can be placed only from the shop's own checkout.
- Custom CSS addresses must use HTTPS and the shop's own domain.
- The payment error page shows only predefined messages, and the module version is not revealed to requests that fail authorization.

### Fixed
- Prices in the price widget on PrestaShop 9.
- Status updates from ComfinoPay are no longer lost on some server setups.
- Uninstalling the module works even when its files are incomplete.
- The ComfinoPay logo is no longer shown twice at checkout after the payment window becomes available again.
- Order status names are updated to ComfinoPay also on shops that skipped an earlier upgrade step.

## [4.4.1](https://github.com/comfino/PrestaShop/tree/4.4.1) (2026-11-13)

### Changed
- Direct redirect mode state is now sent with the order, so ComfinoPay can report it reliably.
- Error-logging token refresh no longer repeats on every request after a failed or short-lived token claim, and no invalid token is sent to the checkout when it is unavailable.
- Product types, widget types and creditors are cached for 1 hour when the API gives no cache lifetime.
- Stronger masking of credentials and personal data (authorization headers, tokens, NIP, city) in logs and diagnostics.
- Outbound request queue handles storage and reporting failures without losing or repeating requests.

## [4.4.0](https://github.com/comfino/PrestaShop/tree/4.4.0) (2026-10-28)

### Added
- The ComfinoPay payment method at checkout can now show the current shop promotion and its amount.
- A promotional code entered by the customer in the ComfinoPay payment method is now passed along with the order (a blank or unusable code is ignored).
- Diagnostic reports sent to ComfinoPay now have sensitive data masked.

### Changed
- Comfino is now ComfinoPay: the module name, messages and order status names use the new brand. The default payment method title at checkout becomes ComfinoPay (a title you set yourself is kept). Your settings, orders and integration are unchanged.
- Order status updates are handled more reliably: when ComfinoPay has already cancelled or rejected an order, the shop no longer sends a redundant cancellation request back. This also removes the timeout errors that such requests caused.
- Improved error logging and reporting, with a clearer distinction between serious and minor problems.
- Improved documentation and installation guides.

### Security
- The module's update notice and settings messages can no longer be abused to run injected content in the back office.
- Hardened the update-notice dismissal against unauthorized use.
- Log files are now kept outside the web-accessible part of the shop.
- Settings received remotely from ComfinoPay are now validated before they are applied.

### Fixed
- Reduced noise in error reporting for temporary and already-resolved order statuses.
- Fixed a rare settings-page error for shops using an older financing-product configuration.
- The module now cleans up files left behind by very old upgrades.
- Fixed compatibility with a numeric language code used by some third-party modules.
- The financing option shown at checkout now always matches what the customer selected, even with custom checkout templates.
- The payment option is now hidden instead of causing an error when ComfinoPay cannot be reached while the checkout is loading.

## [4.3.1](https://github.com/comfino/PrestaShop/tree/4.3.1) (2026-08-28)

Security hotfix release. Upgrading is strongly recommended for every store.

### Security
- Fixed a flaw in the verification of incoming requests from ComfinoPay. On stores where only one of the two environment keys had been filled in, a specially crafted request could be accepted as genuine. Such requests are now always rejected, and requests are refused outright when the store has no key configured at all.
- The test environment key is now accepted for incoming requests only while test mode is actually enabled.
- The address the customer is redirected to after placing an order is now verified to be a genuine ComfinoPay payment address before the customer is sent there. If it is not, the order is marked with an error instead.
- The payment key is no longer repeated back in messages shown on the module settings page.

### Fixed
- The customer's postal code is now sent correctly to ComfinoPay. Previously a placeholder value was transmitted, which could affect the assessment of a financing application.

## [4.3.0](https://github.com/comfino/PrestaShop/tree/4.3.0) (2026-07-23)

### Added
- **Multistore support** — plugin configuration, cache and settings are now properly isolated per shop when running in PrestaShop multistore mode.
- **Installment term limits per product type** — store admins can now configure minimum/maximum installment terms separately for each financial product type, with validation in the admin panel.
- **Paywall customization** — new settings for custom CSS, configurable payment method text and a default logo, plus support for a direct-redirect checkout mode (skipping the paywall selection screen when only one offer applies).
- Improved compatibility with PrestaShop's block-based checkout themes (PS 1.7/8.x "Checkout" module) and one-page checkout modules (SuperCheckout, TheCheckout) — the payment tile no longer renders twice.
- New widget configuration option for selecting the product price CSS attribute, fixing cases where the installment widget showed a stale or incorrect price on pages that render the price asynchronously.
- Payment tracking is now more reliable across the checkout flow (tracking ID kept consistent from cart to order), which also improves diagnostics when investigating payment issues.
- Plugin update process improved: clearer release notes display and more reliable version checking.

### Changed
- Paywall frontend migrated from the legacy in-house iframe implementation to ComfinoPay's V3 SDK, loaded from ComfinoPay's CDN — improves loading speed, reliability and future compatibility.
- Loan type/term selection is now submitted together with the order form, preventing the order from falling back to the default financing offer if the customer's selection wasn't otherwise transmitted.
- Delivery/shipping tax handling in cart calculations improved for more accurate offer amounts.
- Duplicate order-cancellation requests to ComfinoPay are no longer sent for the same order.
- Error logging sent to ComfinoPay now includes more context (severity level, shop/platform environment details), speeding up support and troubleshooting.
- Improved layout/styling of the ComfinoPay payment option in PrestaShop 1.6 (Bootstrap) checkout themes.

### Removed
- The `COMFINO_SHOW_LOGO` configuration option — the payment logo is now always rendered by the SDK and no longer separately toggleable.
- Legacy V0/V1 paywall frontend files and widget-initialization scripts, replaced entirely by the new SDK-based integration.

## [4.2.9](https://github.com/comfino/PrestaShop/tree/4.2.9) (2026-03-18)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.2.8...4.2.9)

**Merged pull requests:**

- FN-14233 Fixed a bug in extra commission calculation for loan amount (priceModifier) and in plugin update notification display logic. [\#113](https://github.com/comfino/PrestaShop/pull/113) ([akozubskicr](https://github.com/akozubskicr))
- FN-14255 Vendor fix changes. [\#114](https://github.com/comfino/PrestaShop/pull/114) ([pkaluzinski-comfino](https://github.com/pkaluzinski-comfino))

## [4.2.8](https://github.com/comfino/PrestaShop/tree/4.2.8) (2026-03-04)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.2.7...4.2.8)

**Merged pull requests:**

- FN-14209 Fixed some bugs. [\#112](https://github.com/comfino/PrestaShop/pull/112) ([pkaluzinski-comfino](https://github.com/pkaluzinski-comfino))

## [4.2.7](https://github.com/comfino/PrestaShop/tree/4.2.7) (2026-01-09)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.2.6...4.2.7)

**Merged pull requests:**

- FN-13956 Minor fixes and improvements. [\#111](https://github.com/comfino/PrestaShop/pull/111) ([akozubskicr](https://github.com/akozubskicr))

## [4.2.6](https://github.com/comfino/PrestaShop/tree/4.2.6) (2025-12-30)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.2.5...4.2.6)

**Merged pull requests:**

- FN-13815 Enhanced error handling and security improvements, simplified logger instantiation, added unified error processing, improved documentation, updated external dependencies.  [\#110](https://github.com/comfino/PrestaShop/pull/110) ([akozubskicr](https://github.com/akozubskicr))

## [4.2.5](https://github.com/comfino/PrestaShop/tree/4.2.5) (2025-10-29)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.2.4...4.2.5)

**Merged pull requests:**

- FN-13681 Fixed some minor bugs, improved module security, errors handling, stability and reliability for better UX. [\#109](https://github.com/comfino/PrestaShop/pull/109) ([akozubskicr](https://github.com/akozubskicr))

## [4.2.4](https://github.com/comfino/PrestaShop/tree/4.2.4) (2025-09-30)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.2.3...4.2.4)

**Merged pull requests:**

- FN-13467 Fixed some minor bugs, added improvements in plugin diagnostic functions and support for new financial product type PAY_IN_PARTS. [\#108](https://github.com/comfino/PrestaShop/pull/108) ([akozubskicr](https://github.com/akozubskicr))

## [4.2.3](https://github.com/comfino/PrestaShop/tree/4.2.3) (2025-07-25)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.2.2...4.2.3)

**Merged pull requests:**

- FN-13053 Integration with new widget API, fixed some bugs. [\#102](https://github.com/comfino/PrestaShop/pull/102) ([akozubskicr](https://github.com/akozubskicr))
- FN-13364 New widget init options (customBannerCss, customCalculatorCss) for overwriting standard widget CSS styles with external styles. [\#105](https://github.com/comfino/PrestaShop/pull/105) ([akozubskicr](https://github.com/akozubskicr))
- FN-12618 Development settings extended and improved. [\#106](https://github.com/comfino/PrestaShop/pull/106) ([akozubskicr](https://github.com/akozubskicr))

## [4.2.2](https://github.com/comfino/PrestaShop/tree/4.2.2) (2025-03-14)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.2.1...4.2.2)

**Merged pull requests:**

- FN-12950 Fixed some bugs. [\#101](https://github.com/comfino/PrestaShop/pull/101) ([akozubskicr](https://github.com/akozubskicr))

## [4.2.1](https://github.com/comfino/PrestaShop/tree/4.2.1) (2025-02-06)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.2.0...4.2.1)

**Merged pull requests:**

- FN-12563 Improved errors handling and UX. [\#100](https://github.com/comfino/PrestaShop/pull/100) ([akozubskicr](https://github.com/akozubskicr))

## [4.2.0](https://github.com/comfino/PrestaShop/tree/4.2.0) (2025-01-21)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.1.5...4.2.0)

**Merged pull requests:**

- FN-12696 Improved plugin security and compatibility with best practices of PrestaShop plugins design and development. [\#99](https://github.com/comfino/PrestaShop/pull/99) ([akozubskicr](https://github.com/akozubskicr))

## [4.1.5](https://github.com/comfino/PrestaShop/tree/4.1.5) (2024-12-05)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.1.4...4.1.5)

**Merged pull requests:**

- FN-12646 Changed category separator in category field sent with cart items with multiple categories assigned. [\#98](https://github.com/comfino/PrestaShop/pull/98) ([akozubskicr](https://github.com/akozubskicr))

## [4.1.4](https://github.com/comfino/PrestaShop/tree/4.1.4) (2024-11-30)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.1.3...4.1.4)

**Merged pull requests:**

- FN-12631 Added more debug logs - improved plugin diagnostics. [\#97](https://github.com/comfino/PrestaShop/pull/97) ([akozubskicr](https://github.com/akozubskicr))

## [4.1.3](https://github.com/comfino/PrestaShop/tree/4.1.3) (2024-11-27)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.1.2...4.1.3)

**Merged pull requests:**

- FN-12614 Fixed bug in API client (added extended data for correction items in cart required by leasing), fixed bug in ComfinoPay availability filter (lower cart total value limit not worked properly). [\#96](https://github.com/comfino/PrestaShop/pull/96) ([akozubskicr](https://github.com/akozubskicr))

## [4.1.2](https://github.com/comfino/PrestaShop/tree/4.1.2) (2024-11-25)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.1.1...4.1.2)

**Merged pull requests:**

- FN-12596 Fixed bug in API configuration management (wrong API host used in sandbox mode), product widget initialization script rendering logic refactored. [\#95](https://github.com/comfino/PrestaShop/pull/95) ([akozubskicr](https://github.com/akozubskicr))

## [4.1.1](https://github.com/comfino/PrestaShop/tree/4.1.1) (2024-11-20)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.1.0...4.1.1)

**Merged pull requests:**

- FN-12581 Fixed bugs in calculations for leasing in shop product widget and bugs in loading product category names for cart items, stop collecting of authorization API errors with 401 status code. [\#94](https://github.com/comfino/PrestaShop/pull/94) ([akozubskicr](https://github.com/akozubskicr))

## [4.1.0](https://github.com/comfino/PrestaShop/tree/4.1.0) (2024-11-12)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/4.0.0...4.1.0)

**Merged pull requests:**

- FN-12546 Added support for leasing, fixed some bugs in cart items price calculations. [\#93](https://github.com/comfino/PrestaShop/pull/93) ([akozubskicr](https://github.com/akozubskicr))

## [4.0.0](https://github.com/comfino/PrestaShop/tree/4.0.0) (2024-11-06)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.5.4...4.0.0)

**Merged pull requests:**

- FN-11773 Complete plugin refactoring: redesigned plugin architecture, improved errors handling, stability and reliability, code clean up (lowest supported PHP version is 7.1). [\#92](https://github.com/comfino/PrestaShop/pull/92) ([akozubskicr](https://github.com/akozubskicr))

## [3.5.5](https://github.com/comfino/PrestaShop/tree/3.5.5) (2025-08-14)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.5.4...3.5.5)

**Merged pull requests:**

- FN-12012 Fixed bug with empty host in API calls from widget logic, fixed bugs in product category filters logic and payment transaction processing, integration with new widget banner/calculator based on iframe. End of official support for plugins 3.x version compatible with PHP 5.6 and PrestaShop versions below 1.6.1.11. [\#91](https://github.com/comfino/PrestaShop/pull/91) ([akozubskicr](https://github.com/akozubskicr))

## [3.5.4](https://github.com/comfino/PrestaShop/tree/3.5.4) (2024-05-07)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.5.3...3.5.4)

**Merged pull requests:**

- FN-11832 Documentation updated. [\#90](https://github.com/comfino/PrestaShop/pull/90) ([akozubskicr](https://github.com/akozubskicr))

## [3.5.3](https://github.com/comfino/PrestaShop/tree/3.5.3) (2024-04-15)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.5.2...3.5.3)

**Merged pull requests:**

- FN-11716 Paywall JavaScript linking updated to be compatible with Google ConsentManager (consentmanager.net) and similar CMP tools. [\#89](https://github.com/comfino/PrestaShop/pull/89) ([akozubskicr](https://github.com/akozubskicr))

## [3.5.2](https://github.com/comfino/PrestaShop/tree/3.5.2) (2024-03-28)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.5.1...3.5.2)

**Merged pull requests:**

- FN-11692 Update product category filters - fix bugs. [\#88](https://github.com/comfino/PrestaShop/pull/88) ([akozubskicr](https://github.com/akozubskicr))

## [3.5.1](https://github.com/comfino/PrestaShop/tree/3.5.1) (2024-03-22)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.5.0...3.5.1)

**Merged pull requests:**

- SMC-21 Update product category filters availability rules, update error logger (ignore exceptions thrown outside the ComfinoPay module), change linking JS/CSS rules in hookHeader (less strict controller name checking). [\#87](https://github.com/comfino/PrestaShop/pull/87) ([akozubskicr](https://github.com/akozubskicr))

## [3.5.0](https://github.com/comfino/PrestaShop/tree/3.5.0) (2024-03-13)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.4.6...3.5.0)

**Merged pull requests:**

- FN-11467 New paywall frontend architecture based on iframe. [\#86](https://github.com/comfino/PrestaShop/pull/86) ([akozubskicr](https://github.com/akozubskicr))

## [3.4.6](https://github.com/comfino/PrestaShop/tree/3.4.6) (2024-02-05)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.4.5...3.4.6)

**Merged pull requests:**

- FN-11493 Fix critical bug in the configuration management module - incompatibility with PrestaShop 8. [\#85](https://github.com/comfino/PrestaShop/pull/85) ([akozubskicr](https://github.com/akozubskicr))

## [3.4.5](https://github.com/comfino/PrestaShop/tree/3.4.5) (2024-02-05)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.4.4...3.4.5)

**Merged pull requests:**

- FN-11487 Fix critical bug in the configuration management module. [\#84](https://github.com/comfino/PrestaShop/pull/84) ([akozubskicr](https://github.com/akozubskicr))

## [3.4.4](https://github.com/comfino/PrestaShop/tree/3.4.4) (2024-01-23)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.4.3...3.4.4)

**Merged pull requests:**

- FN-11416 Add new widget init option productId dynamically inserted into ComfinoProductWidget.init() call. Add new endpoint availableoffertypes and new init option availOffersUrl dynamically inserted into ComfinoProductWidget.init() call. Add new widget init options: productId, productPrice, platform, platformVersion, platformDomain. [\#83](https://github.com/comfino/PrestaShop/pull/83) ([akozubskicr](https://github.com/akozubskicr))

## [3.4.3](https://github.com/comfino/PrestaShop/tree/3.4.3) (2023-12-13)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.4.2...3.4.3)

**Merged pull requests:**

- FN-11349 Add dynamically loaded list of widget types from ComfinoPay API in configuration form (widget settings). [\#82](https://github.com/comfino/PrestaShop/pull/82) ([akozubskicr](https://github.com/akozubskicr))

## [3.4.2](https://github.com/comfino/PrestaShop/tree/3.4.2) (2023-11-28)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.4.1...3.4.2)

**Merged pull requests:**

- FN-11289 Fix bug in setup logic (custom order statuses), fix bug in configuration panel. [\#81](https://github.com/comfino/PrestaShop/pull/81) ([akozubskicr](https://github.com/akozubskicr))

## [3.4.1](https://github.com/comfino/PrestaShop/tree/3.4.1) (2023-11-15)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.4.0...3.4.1)

**Merged pull requests:**

- FN-11222 Updated logic of financial products filtering by cart item category. [\#80](https://github.com/comfino/PrestaShop/pull/80) ([akozubskicr](https://github.com/akozubskicr))

## [3.4.0](https://github.com/comfino/PrestaShop/tree/3.4.0) (2023-11-06)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.3.2...3.4.0)

**Merged pull requests:**

- FN-11161 New functionality: filtering of financial products (offers) by cart item category. [\#79](https://github.com/comfino/PrestaShop/pull/79) ([akozubskicr](https://github.com/akozubskicr))

## [3.3.2](https://github.com/comfino/PrestaShop/tree/3.3.2) (2023-10-23)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.3.1...3.3.2)

**Merged pull requests:**

- FN-10976 Remove incompatibility with PrestaShop 1.7.5.0 - 1.7.6.4: getCurrencyIsoCode bug, update documentation, change CR hashes comparison method, ignore all errors outside the plugin code, extend error information - add HTTP request headers in API request body field. [\#78](https://github.com/comfino/PrestaShop/pull/78) ([akozubskicr](https://github.com/akozubskicr))

## [3.3.1](https://github.com/comfino/PrestaShop/tree/3.3.1) (2023-09-06)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.3.0...3.3.1)

**Merged pull requests:**

- FN-10966 Update htaccess file. [\#77](https://github.com/comfino/PrestaShop/pull/77) ([akozubskicr](https://github.com/akozubskicr))

## [3.3.0](https://github.com/comfino/PrestaShop/tree/3.3.0) (2023-09-06)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.2.0...3.3.0)

**Merged pull requests:**

- FN-10948 Add dynamically loaded list of offer types from ComfinoPay API in configuration form (widget settings). [\#76](https://github.com/comfino/PrestaShop/pull/76) ([akozubskicr](https://github.com/akozubskicr))

## [3.2.0](https://github.com/comfino/PrestaShop/tree/3.2.0) (2023-08-31)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.1.0...3.2.0)

**Merged pull requests:**

- FN-10894 Completely rewrite frontend logic. [\#75](https://github.com/comfino/PrestaShop/pull/75) ([akozubskicr](https://github.com/akozubskicr))

## [3.1.0](https://github.com/comfino/PrestaShop/tree/3.1.0) (2023-08-03)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.0.0...3.1.0)

**Merged pull requests:**

- FN-10714 Add support for a new payment method - pay later for companies (COMPANY_BNPL). [\#74](https://github.com/comfino/PrestaShop/pull/74) ([akozubskicr](https://github.com/akozubskicr))

## [3.1.0](https://github.com/comfino/PrestaShop/tree/3.1.0) (2023-08-03)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.0.0...3.1.0)

**Merged pull requests:**

- FN-10714 Add support for a new payment method - pay later for companies (COMPANY_BNPL). [\#74](https://github.com/comfino/PrestaShop/pull/74) ([akozubskicr](https://github.com/akozubskicr))

## [3.0.0](https://github.com/comfino/PrestaShop/tree/3.0.0) (2023-08-03)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.5.2...3.0.0)

**Merged pull requests:**

- FN-10645 Complete plugin refactoring: new admin GUI design, improved errors handling and configuration management, code clean up. [\#73](https://github.com/comfino/PrestaShop/pull/73) ([akozubskicr](https://github.com/akozubskicr))

## [2.5.2](https://github.com/comfino/PrestaShop/tree/2.5.2) (2023-06-27)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.5.1...2.5.2)

**Merged pull requests:**

- FN-10550 Fix bug in cart total value calculation if discount is present. [\#72](https://github.com/comfino/PrestaShop/pull/72) ([akozubskicr](https://github.com/akozubskicr))

## [2.5.1](https://github.com/comfino/PrestaShop/tree/2.5.1) (2023-05-29)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.5.0...2.5.1)

**Merged pull requests:**

- FN-10590 Remove unnecessary elements from paywall for BLIK payment option. [\#71](https://github.com/comfino/PrestaShop/pull/71) ([akozubskicr](https://github.com/akozubskicr))

## [2.5.0](https://github.com/comfino/PrestaShop/tree/2.5.0) (2023-05-17)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.4.3...2.5.0)

**Merged pull requests:**

- FN-9971 Improve and extend configuration management, add remote configuration management for technical support. [\#70](https://github.com/comfino/PrestaShop/pull/70) ([akozubskicr](https://github.com/akozubskicr))

## [2.4.3](https://github.com/comfino/PrestaShop/tree/2.4.3) (2023-05-16)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.4.2...2.4.3)

**Merged pull requests:**

- FN-10568 Remove amount field from loanParameters structure (create order JSON request). Add autoinitialization of widget debug mode from URL hash string. [\#69](https://github.com/comfino/PrestaShop/pull/69) ([akozubskicr](https://github.com/akozubskicr))

## [2.4.2](https://github.com/comfino/PrestaShop/tree/2.4.2) (2023-05-12)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.4.1...2.4.2)

**Merged pull requests:**

- FN-10540 Fix bug with mouse click event assigned to the ComfinoPay radio button on paywall. Add debug mode for plugin frontend JavaScript logic. [\#68](https://github.com/comfino/PrestaShop/pull/68) ([akozubskicr](https://github.com/akozubskicr))

## [2.4.1](https://github.com/comfino/PrestaShop/tree/2.4.1) (2023-04-26)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.4.0...2.4.1)

**Merged pull requests:**

- FN-10500 Fix bug in total amount calculation - float to int conversion caused loose of precision in some cases. [\#67](https://github.com/comfino/PrestaShop/pull/67) ([akozubskicr](https://github.com/akozubskicr))

## [2.4.0](https://github.com/comfino/PrestaShop/tree/2.4.0) (2023-04-25)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.3.2...2.4.0)

**Merged pull requests:**

- FN-10331 Complete rewrite of plugin configuration management and install/uninstall logic. Complete rewrite of custom ComfinoPay payment statuses management. Update notifications endpoint - improve processing input message signature (accepted hash algorithm restrictions based on hosted PHP version). Simplify ComfinoPay states to internal PS states mapping to avoid sending of redundant e-mails. Add some logic for development mode. Remove config directory and add .htaccess file in the docs directory. Add missing index file in the docs directory. [\#66](https://github.com/comfino/PrestaShop/pull/66) ([akozubskicr](https://github.com/akozubskicr))

## [2.3.2](https://github.com/comfino/PrestaShop/tree/2.3.2) (2023-04-17)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.3.1...2.3.2)

**Merged pull requests:**

- FN-10421 Improve errors handling in order creation process. Improve phone number extraction from order details. Fix bug in LoggerError. Improve errors logging. Filter all E_USER_ and NOTICE errors - ignore them in logger. [\#65](https://github.com/comfino/PrestaShop/pull/65) ([akozubskicr](https://github.com/akozubskicr))

## [2.3.1](https://github.com/comfino/PrestaShop/tree/2.3.1) (2023-04-05)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.3.0...2.3.1)

**Merged pull requests:**

- FN-10401 Fixed bug in frontend initialization in case of using untypical PS templates. Prevent losing of application state (loaded offers list) in case of some dynamically loaded PS templates. [\#64](https://github.com/comfino/PrestaShop/pull/64) ([akozubskicr](https://github.com/akozubskicr))

## [2.3.0](https://github.com/comfino/PrestaShop/tree/2.3.0) (2023-04-03)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.2.4...2.3.0)

**Merged pull requests:**

- FN-10362 Remove SHA3 library (PHP implementation), update notifications endpoint (new headers for hashing algorithms management - better compatibility with PHP older than 7.1), modifications for improving local development, update frontend logic for paywall rendering (better detection of ComfinoPay control container in untypical PS frontend templates). [\#63](https://github.com/comfino/PrestaShop/pull/63) ([akozubskicr](https://github.com/akozubskicr))

## [2.2.4](https://github.com/comfino/PrestaShop/tree/2.2.4) (2023-01-09)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.2.3...2.2.4)

**Merged pull requests:**

- FN-10290 Add a new helper class Tools, remove incompatibilities with PrestaShop 1.6, fix bugs with Tools::displayPrice() usage [\#62](https://github.com/comfino/PrestaShop/pull/62) ([akozubskicr](https://github.com/akozubskicr))

## [2.2.3](https://github.com/comfino/PrestaShop/tree/2.2.3) (2023-01-09)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.2.2...2.2.3)

**Merged pull requests:**

- FN-9991 Remove deprecated Tools::displayPrice() calls [\#61](https://github.com/comfino/PrestaShop/pull/61) ([akozubskicr](https://github.com/akozubskicr))

## [2.2.2](https://github.com/comfino/PrestaShop/tree/2.2.2) (2022-11-28)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.2.1...2.2.2)

**Merged pull requests:**

- FN-9865 Update styles to avoid conflicts with some PrestaShop frontend themes [\#60](https://github.com/comfino/PrestaShop/pull/60) ([akozubskicr](https://github.com/akozubskicr))

## [2.2.1](https://github.com/comfino/PrestaShop/tree/2.2.1) (2022-11-23)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.2.0...2.2.1)

**Merged pull requests:**

- FN-9566 Fix bug in frontend initialization code present in some PS frontend themes [\#57](https://github.com/comfino/PrestaShop/pull/57) ([akozubskicr](https://github.com/akozubskicr))
- FN-9832 Bug fixes and code clean up [\#57](https://github.com/comfino/PrestaShop/pull/57) ([akozubskicr](https://github.com/akozubskicr))
- FN-9844 Code clean up, update to the latest PrestaShop coding standards [\#58](https://github.com/comfino/PrestaShop/pull/58) ([akozubskicr](https://github.com/akozubskicr))
- FN-9849 Add external dependency - library with SHA3 PHP implementation, update notification endpoint [\#59](https://github.com/comfino/PrestaShop/pull/59) ([akozubskicr](https://github.com/akozubskicr))

## [2.2.0](https://github.com/comfino/PrestaShop/tree/2.2.0) (2022-09-01)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.11...2.2.0)

**Merged pull requests:**

- FN-9239 Improve errors handling - automatic errors reporting [\#54](https://github.com/comfino/PrestaShop/pull/54) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.11](https://github.com/comfino/PrestaShop/tree/2.1.11) (2022-09-01)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.10...2.1.11)

**Merged pull requests:**

- FN-9483 Fix bug in order processing and payment creation (wrong tax id number) [\#53](https://github.com/comfino/PrestaShop/pull/53) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.10](https://github.com/comfino/PrestaShop/tree/2.1.10) (2022-08-12)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.9...2.1.10)

**Merged pull requests:**

- FN-9354 Improve errors handling [\#52](https://github.com/comfino/PrestaShop/pull/52) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.9](https://github.com/comfino/PrestaShop/tree/2.1.9) (2022-06-23)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.8...2.1.9)

**Merged pull requests:**

- FN-9171 Add CRC32 code for widget configuration to force refreshing widget initialization JS script [\#51](https://github.com/comfino/PrestaShop/pull/51) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.8](https://github.com/comfino/PrestaShop/tree/2.1.8) (2022-06-11)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.7...2.1.8)

**Merged pull requests:**

- FN-9164 Link all images (ComfinoPay logo, icons) to the external host (ComfinoPay widgets static) to avoid problems with hosting configurations at some websites (403 error) [\#50](https://github.com/comfino/PrestaShop/pull/50) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.7](https://github.com/comfino/PrestaShop/tree/2.1.7) (2022-05-27)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.6...2.1.7)

**Merged pull requests:**

- FN-9048 Add a new offer type in ComfinoPay widget: Pay later (PAY_LATER) [\#49](https://github.com/comfino/PrestaShop/pull/49) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.6](https://github.com/comfino/PrestaShop/tree/2.1.6) (2022-05-23)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.5...2.1.6)

**Merged pull requests:**

- FN-9017 Update configuration form: add logo and contact information (e-mail and phone to the ComfinoPay support office) [\#48](https://github.com/comfino/PrestaShop/pull/48) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.5](https://github.com/comfino/PrestaShop/tree/2.1.5) (2022-04-07)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.4...2.1.5)

**Merged pull requests:**

- FN-8843 Fix bugs in configuration form (widget key retrieving and sandbox settings) [\#47](https://github.com/comfino/PrestaShop/pull/47) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.4](https://github.com/comfino/PrestaShop/tree/2.1.4) (2022-04-01)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.3...2.1.4)

**Merged pull requests:**

- FN-8865 Improved module security [\#44](https://github.com/comfino/PrestaShop/pull/44) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.3](https://github.com/comfino/PrestaShop/tree/2.1.3) (2022-03-16)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.2...2.1.3)

**Merged pull requests:**

- FN-8790 Code cleanup, changelog update [\#38](https://github.com/comfino/PrestaShop/pull/38) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.2](https://github.com/comfino/PrestaShop/tree/2.1.2) (2022-03-16)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.1...2.1.2)

**Merged pull requests:**

- FN-8790 Code cleanup [\#37](https://github.com/comfino/PrestaShop/pull/37) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.1](https://github.com/comfino/PrestaShop/tree/2.1.1) (2022-03-15)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.1.0...2.1.1)

**Merged pull requests:**

- FN-8790 Add a new input field in the module configuration form: API key for test environment [\#36](https://github.com/comfino/PrestaShop/pull/36) ([akozubskicr](https://github.com/akozubskicr))
- FN-8773 Improve notifications endpoint security - add request signature verification [\#35](https://github.com/comfino/PrestaShop/pull/35) ([akozubskicr](https://github.com/akozubskicr))

## [2.1.0](https://github.com/comfino/PrestaShop/tree/2.1.0) (2022-03-02)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.0.6...2.1.0)

**Merged pull requests:**

- Bugs fixing and backend logic simplification [\#34](https://github.com/comfino/PrestaShop/pull/34) ([akozubskicr](https://github.com/akozubskicr))

## [2.0.6](https://github.com/comfino/PrestaShop/tree/2.0.6) (2022-02-15)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.0.4...2.0.6)

**Merged pull requests:**

- FN-8658 Unconditional widget key retrieving from API after configuration saving [\#33](https://github.com/comfino/PrestaShop/pull/33) ([akozubskicr](https://github.com/akozubskicr))
- FN-8635 Update frontend templates, update order state names and add Polish translations, update widgets init script [\#32](https://github.com/comfino/PrestaShop/pull/32) ([akozubskicr](https://github.com/akozubskicr))
- FN-8619 Update plugin icon and configuration form, widget key auto-initialization [\#31](https://github.com/comfino/PrestaShop/pull/31) ([akozubskicr](https://github.com/akozubskicr))
- FN-8589 Remove logic for preventing cancellation of accepted orders paid via ComfinoPay [\#30](https://github.com/comfino/PrestaShop/pull/30) ([akozubskicr](https://github.com/akozubskicr))
- FN-8583 Code refactoring - PS coding and security standards implemented [\#29](https://github.com/comfino/PrestaShop/pull/29) ([akozubskicr](https://github.com/akozubskicr))

## [2.0.4](https://github.com/comfino/PrestaShop/tree/2.0.4) (2022-01-25)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.0.3...2.0.4)

**Merged pull requests:**

- FN-8568 Fix bug in payment controller \(wrong include path constant\) [\#28](https://github.com/comfino/PrestaShop/pull/28) ([akozubskicr](https://github.com/akozubskicr))
- FN-8543 Update ComfinoPay logo used in payment form - use vector format [\#27](https://github.com/comfino/PrestaShop/pull/27) ([akozubskicr](https://github.com/akozubskicr))
- FN-8535 Update styles [\#26](https://github.com/comfino/PrestaShop/pull/26) ([akozubskicr](https://github.com/akozubskicr))

## [2.0.3](https://github.com/comfino/PrestaShop/tree/2.0.3) (2022-01-10)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.0.2...2.0.3)

**Merged pull requests:**

- FN-8442 ComfinoPay widget \(product card\) [\#25](https://github.com/comfino/PrestaShop/pull/25) ([akozubskicr](https://github.com/akozubskicr))
- FN-8428 Update styles - correct font sizes and colors for PrestaShop 1.6 [\#24](https://github.com/comfino/PrestaShop/pull/24) ([akozubskicr](https://github.com/akozubskicr))

## [2.0.2](https://github.com/comfino/PrestaShop/tree/2.0.2) (2021-12-14)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.0.1...2.0.2)

**Merged pull requests:**

- Set proper version value [\#23](https://github.com/comfino/PrestaShop/pull/23) ([akozubskicr](https://github.com/akozubskicr))
- FN-8417 Fix some compatibility bugs with PrestaShop 1.7.7.5 [\#22](https://github.com/comfino/PrestaShop/pull/22) ([akozubskicr](https://github.com/akozubskicr))
- FN-8368 Use RRSO values from loanParameters [\#21](https://github.com/comfino/PrestaShop/pull/21) ([akozubskicr](https://github.com/akozubskicr))
- FN-8406 Fix bug in cancel notifications under PS 1.6 [\#20](https://github.com/comfino/PrestaShop/pull/20) ([akozubskicr](https://github.com/akozubskicr))
- FN-8350 Compatibility with PrestaShop 1.7 [\#19](https://github.com/comfino/PrestaShop/pull/19) ([akozubskicr](https://github.com/akozubskicr))

## [2.0.1](https://github.com/comfino/PrestaShop/tree/2.0.1) (2021-12-03)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/2.0.0...2.0.1)

**Merged pull requests:**

- FN-8380 Update AdminOrders controller \(override\) [\#18](https://github.com/comfino/PrestaShop/pull/18) ([akozubskicr](https://github.com/akozubskicr))
- FN-8297 Update admin logic \(add compatibility with PrestaShop 1.6\) [\#17](https://github.com/comfino/PrestaShop/pull/17) ([akozubskicr](https://github.com/akozubskicr))

## [2.0.0](https://github.com/comfino/PrestaShop/tree/2.0.0) (2021-11-15)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/1.2.0...2.0.0)

**Merged pull requests:**

- FN-8164 New frontend layout [\#16](https://github.com/comfino/PrestaShop/pull/16) ([akozubskicr](https://github.com/akozubskicr))

## [1.2.0](https://github.com/comfino/PrestaShop/tree/1.2.0) (2021-10-19)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/1.1.0...1.2.0)

**Merged pull requests:**

- FN-8098 Remove hosts from settings form, disable displaying box if representative example is empty [\#15](https://github.com/comfino/PrestaShop/pull/15) ([akozubskicr](https://github.com/akozubskicr))
- FN-8120 Update documentation [\#14](https://github.com/comfino/PrestaShop/pull/14) ([akozubskicr](https://github.com/akozubskicr))
- FN-8113 Remove COMFINO\_LOAN\_TERM parameter from plugin configuration [\#13](https://github.com/comfino/PrestaShop/pull/13) ([akozubskicr](https://github.com/akozubskicr))

## [1.1.0](https://github.com/comfino/PrestaShop/tree/1.1.0) (2021-09-24)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/1.0.0...1.1.0)

**Merged pull requests:**

- FN-8028 Remove typo from documentation [\#12](https://github.com/comfino/PrestaShop/pull/12) ([akozubskicr](https://github.com/akozubskicr))
- FN-7972 Change ComfinoPay API hosts [\#11](https://github.com/comfino/PrestaShop/pull/11) ([akozubskicr](https://github.com/akozubskicr))
- FN-7939 Add a hook for order status update \(Canceled\) [\#10](https://github.com/comfino/PrestaShop/pull/10) ([akozubskicr](https://github.com/akozubskicr))
- FN-7846 Disable order cancellation after payment initialization [\#9](https://github.com/comfino/PrestaShop/pull/9) ([akozubskicr](https://github.com/akozubskicr))
- \[FN-7818\] Remove parameter [\#8](https://github.com/comfino/PrestaShop/pull/8) ([mchylekcr](https://github.com/mchylekcr))
- \[FN-7754\] Add documentactions [\#7](https://github.com/comfino/PrestaShop/pull/7) ([mchylekcr](https://github.com/mchylekcr))
- \[FN-7754\] Add documentactions [\#6](https://github.com/comfino/PrestaShop/pull/6) ([mchylekcr](https://github.com/mchylekcr))

## [1.0.0](https://github.com/comfino/PrestaShop/tree/1.0.0) (2021-07-05)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/70cdcdc989e42edbeb4cec38ec68f80aaaad9b66...1.0.0)

**Merged pull requests:**

- FN-7731 - fix no error message on missing phone number [\#5](https://github.com/comfino/PrestaShop/pull/5) ([jikaniewicz](https://github.com/jikaniewicz))
- FN-7718 - uporządkowanie statusów [\#4](https://github.com/comfino/PrestaShop/pull/4) ([jikaniewicz](https://github.com/jikaniewicz))
- Remove duplicated option update [\#3](https://github.com/comfino/PrestaShop/pull/3) ([jikaniewicz](https://github.com/jikaniewicz))
- FN-7653 Add mapping of ACCEPTED and WAITING\_FOR\_PAYMENT [\#2](https://github.com/comfino/PrestaShop/pull/2) ([akozubskicr](https://github.com/akozubskicr))
- FN-7647 Use toPay field from ecommerce API response [\#1](https://github.com/comfino/PrestaShop/pull/1) ([akozubskicr](https://github.com/akozubskicr))
