# Changelog

## [3.6.3](https://github.com/comfino/PrestaShop/tree/3.6.3) (2026-12-15)

**Maintenance release of the legacy 3.x line.**

### Fixed
- A repeated payment status from ComfinoPay no longer changes the order a second time or sends the customer the same e-mail again.
- Canceling an order in the back office no longer asks ComfinoPay to cancel an application it has already closed, and always completes, also with debug mode on.
- Updating from version 2.x or 3.x keeps your own payment method name at checkout.

## [3.6.2](https://github.com/comfino/PrestaShop/tree/3.6.2) (2026-12-07)

**Maintenance release of the legacy 3.x line.** The 3.6.x line receives only critical fixes; shops able to run PHP
7.1+ should move to the 4.x line.

### Added
- ComfinoPay now receives the order's products and totals when it updates an order's payment status.
- The module documentation now lists the ComfinoPay services the module connects to and the data it sends, and the cookies and browser storage the widget uses.
- New settings for ComfinoPay shopper statistics: linking a customer's product page and checkout visits, and a checkbox with which customers allow or refuse the statistics themselves. Both are off by default; nothing is stored in the customer's browser while they are off.

### Changed
- Customers can always finish a ComfinoPay order, even when the offer selection could not load; they choose the offer on the ComfinoPay pages, and the order gets a note saying the default offer was used.
- When the ComfinoPay payment window cannot be loaded, the payment method stays visible with its logo and a short note instead of disappearing.

### Fixed
- Product prices sent to ComfinoPay now match the chosen variant and quantity, and order totals include shipping and discounts.
- The ComfinoPay payment window keeps working when the checkout page stays open for a long time.

### Security
- An order is no longer marked as paid when the financed amount does not match the order total; the order gets a note to check it.
- The module contacts ComfinoPay only after an API key is entered.

## [3.6.1](https://github.com/comfino/PrestaShop/tree/3.6.1) (2026-10-28)

**Maintenance release of the legacy 3.x line.** The 3.6.x line receives only critical fixes; shops able to run PHP
7.1+ should move to the 4.x line.

### Added
- The ComfinoPay payment method at checkout can now show the current shop promotion and its amount.
- A promotional code entered by the customer in the ComfinoPay payment method is now passed along with the order (a blank or unusable code is ignored).
- Promotion changes made by ComfinoPay reach the shop right away, without waiting for the module to check for them.

### Changed
- Comfino is now ComfinoPay: the module name, messages and order status names use the new brand.
- Error details in the module log and in error reports stay short and readable even when the ComfinoPay service answers with a whole web page.

### Fixed
- Cancelling an order in the shop now also cancels its ComfinoPay financing application.
- Orders cancelled or rejected by ComfinoPay no longer trigger an unnecessary cancellation request.
- Repeated payment status notifications no longer duplicate order history entries, e-mails or payments.

### Security
- The payment address is now verified before the customer is redirected.
- API keys are now hidden on the module settings page: they are never sent back to the browser, only their last four characters are shown, and the browser does not fill them in with a saved password. Leaving a key field empty keeps the saved key, and a saved test key can be removed.
- Requests from ComfinoPay to the shop are refused while no valid API key is configured.

## [3.6.0](https://github.com/comfino/PrestaShop/tree/3.6.0) (2026-08-21)

**Final release of the legacy 3.x line.** It exists so shops still running PHP 5.6 and PrestaShop 1.6 keep
working after the deprecated V1/V2 ComfinoPay frontend is switched off. No further updates will follow; shops
able to run PHP 7.1+ should move to the 4.x line.

### Added
- Frontend error reporting — the plugin now obtains a short-lived logging token from ComfinoPay and passes it to the SDK, so problems occurring in the customer's browser reach ComfinoPay support instead of being lost.
- Shop environment reporting — after the module configuration is saved, a description of the shop (platform and plugin version, theme, language, currency) is sent to ComfinoPay to speed up diagnostics. It is best-effort and never delays or blocks saving the settings.
- Improved support for development and testing setups, aligned with the newer plugin versions.
- Log of changes to the module settings, shown in the plugin diagnostics tab. Every change is recorded with the time it happened and whether it was made in the shop's administration panel or requested by ComfinoPay, so a merchant can always see what was changed and when. Keys and tokens are never written to it.
- Guide for shops running Nginx and other web servers that do not read Apache configuration files, describing how to block direct access to the module's files.

### Changed
- Paywall migrated from the legacy server-rendered iframe to the ComfinoPay V3 API and the new web frontend SDK loaded from ComfinoPay's CDN — faster loading, better reliability and continued compatibility with the payment platform.
- Product page widget migrated to the same SDK: the configuration is now embedded directly in the page and a bridge script is loaded from ComfinoPay's CDN, so no per-request script generated by the shop is involved. All existing widget settings (price and anchor selectors, price change detection, widget type, offer types, embedding method, provider logos, custom banner/calculator CSS) keep working unchanged.
- Loan type and term selected in the paywall are now submitted together with the order form instead of being kept in a cookie, which prevents the order from falling back to a default financing offer. The submitted values are additionally validated against the offers actually available for the cart.
- The ComfinoPay payment method tile in PrestaShop 1.6 checkout now uses the SDK-provided layout, logo and loading state.
- The payment method now disappears from the checkout when the list of available financing options cannot be obtained, instead of showing an option that would fail after the customer selects it.
- Information about available financing options is remembered for a short time instead of being requested on every page view, and requests stop for a few minutes after repeated failures. Product and checkout pages therefore stay fast even when the payment service is slow or unreachable, and the last known list keeps being used in the meantime.
- The log file is no longer kept among the module's files, where a web server could serve it. It now lives with the shop's other logs, is capped in size and rotated, and the payment key and customer data are removed from its contents.
- The method used to verify that settings updates and payment status notifications genuinely come from ComfinoPay now behaves the same way on every supported PHP version, including PHP 5.6, instead of silently falling back to a weaker method on older setups.

### Security
- Redirect addresses returned by the API are validated before use, server variables are sanitized before being logged, and both the widget and the checkout configuration are encoded so that no shop setting can break out of the page markup.
- Payment keys are now entered as hidden fields, are never sent back to the browser once saved (only the last four characters are shown for identification), and are no longer included in messages shown when a key is rejected. Leaving a key field empty keeps the saved key.
- Connections to the payment service now use fixed time limits, always verify the certificate, and are restricted to secure connections. A slow or unresponsive service can no longer hold up a shop page indefinitely.
- The financing option submitted with an order is always checked against the options actually enabled for the cart, and the repayment period is bounded. The order is not created if the list of options cannot be verified.
- Addresses of custom stylesheets that ComfinoPay may set for the widget are now restricted to secure addresses on ComfinoPay's own servers or the shop's own domain.
- The payment error page no longer displays text taken from the address bar, so it cannot be used to show a misleading message on the shop's own domain.
- Direct web access to the module's files is now blocked correctly; the previous rules did not match some of the intended files.

### Removed
- Deprecated V1 paywall integration (`/v1/paywall` iframe URL) and the V2 UMD paywall/widget scripts served from `widget.comfino.pl`.
- The manually editable widget initialization code, along with the widget script version options — the widget is now configured entirely through the regular settings form.
- The `offer` and `script` front controllers, which existed only to serve the removed cookie-based offer capture and the generated widget script.

## [3.5.5](https://github.com/comfino/PrestaShop/tree/3.5.5) (2025-08-13)

[Full Changelog](https://github.com/comfino/PrestaShop/compare/3.5.4...3.5.5)

**Merged pull requests:**

- FN-12012 Fix bug with empty host in API calls from widget logic, fixed bugs in product category filters logic and payment transaction processing, integration with new widget banner/calculator based on iframe. End of official support for plugins 3.x version compatible with PHP 5.6 and PrestaShop versions below 1.6.1.11. [\#91](https://github.com/comfino/PrestaShop/pull/91) ([akozubskicr](https://github.com/akozubskicr))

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
