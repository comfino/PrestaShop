## REQUIREMENTS

- **PrestaShop**: 1.6.x, 1.7.x, 8.x, 9.x (minimal supported version of PrestaShop is 1.6.1.11)
- **PHP**: 7.1 or higher
- **PHP extensions**: ctype, curl, json, mbstring, zlib

For legacy environments the latest version of the plugin compatible with PHP 5.6 and PrestaShop 1.6.0.14+: [3.5.5](https://github.com/comfino/PrestaShop/releases/tag/3.5.5)  
It can be downloaded from here: [comfino.zip](https://github.com/comfino/PrestaShop/releases/download/3.5.5/comfino.zip)  
We strongly recommend upgrading your store environment to at least version 1.7.8.11 and using plugins version 4.x.

## PLUGIN DOWNLOAD

Download the latest version of the plugin from the website: https://github.com/comfino/PrestaShop/releases

## INSTALLATION

On-line version of the documentation: https://comfino.pl/plugins/PrestaShop/en

PrestaShop 1.6
-------

To install the module, please go to `"Modules -> Modules and services"` tab and then click `"Add new module"` button, then panel with `"Module file"` input should appear.
In this input choose module's file and click `"Send module button"`. If the module was uploaded, then it should be visible on modules list. Then you should just choose the module and click `"Install"` button.

<img src="images/en/modules_ps_16.png" width="1000">
<img src="images/en/modules_ps_16_panel.png" width="1000">

PrestaShop 1.7, PrestaShop 8, PrestaShop 9
-------

To install the module, please go to `"Modules -> Module Manager"` tab, and then click `"Upload a module"` button.
To the field that appears, put module's file. Module will be installed automatically.

<img src="images/en/modules_ps_9.png" width="1000">

## CONFIGURATION

The configuration parameters of the module are grouped by categories corresponding to the tabs of the configuration panel: `"PAYMENT SETTINGS"`, `"SALE SETTINGS"`, `"WIDGET SETTINGS"`, `"DEVELOPER SETTINGS"`.
The last tab `"PLUGIN DIAGNOSTICS"` does not contain any parameters to be set and has an information-diagnostic function. Among other things, it contains a local error log.

Before using ComfinoPay payments, the module must be configured. You can do this by clicking `"Configure"` in the module info panel.

The most important field that must be filled in is the "Production Environment API Key" field from the `"PAYMENT SETTINGS"` tab.
In the `"DEVELOPER SETTINGS"` tab, there is a second key field - `"Test environment API key"`.

Configuration parameter fields:

**PAYMENT SETTINGS**

* **Production environment API key** — a unique access key that allows the module to communicate with the ComfinoPay API (you will receive it from a ComfinoPay representative)
* **Use custom payment text** — when enabled, the payment method list shows the text below; when disabled, it shows the names of the financing offers selected below
* **Payment text** — text displayed on the list of payment methods (default `"ComfinoPay"`); also used when no financing offer is selected below
* **Financial products in the payment label** — up to two financing offers whose names are shown in the payment method label when the custom text is disabled
* **Minimal amount in cart** — the value of the cart from which ComfinoPay payment is available (default: 30 PLN)
* **Use order reference as external ID** — Use customer-visible order reference instead of numeric order ID for ComfinoPay API integration. New orders only.
* **Shopper journey statistics** — links the product page and checkout visits of the same shopper into one journey in the ComfinoPay statistics; used only when the shopper has accepted statistics cookies
* **Statistics consent for shoppers** — shows a ComfinoPay checkbox next to the widget and the ComfinoPay payment option, with which shoppers allow or refuse the shopper journey statistics themselves; the decision is kept in the shopper's browser for 12 months and can be changed at any time. Works only with shopper journey statistics on. Leave it off when your shop has its own cookie consent banner that passes the decision to ComfinoPay: its answer always takes precedence and hides the checkbox

The saved API keys are never displayed. Below each key field you see the last four characters of the saved key. Leave the field empty to keep the saved key, or enter a new key to replace it: a new key is checked with ComfinoPay before it is saved, and an invalid key is not saved. The test environment key can be removed with the "Remove saved key" checkbox.

**Paywall settings**

* **Direct redirect mode** — Do not display the ComfinoPay paywall. Disables the automatic display of the paywall on the payment summary, allowing you to proceed to the application without having to select one of ComfinoPay's financial products.
* **Custom paywall CSS style** — Link to a CSS file with styles that override the paywall's appearance (only absolute addresses from the store's domain are accepted).

<img src="images/en/configuration1.png" width="1000">

**SALE SETTINGS**

The tab contains settings related to sales management.

Financial product availability rules (product category filters) enable ComfinoPay payments to be assigned to specific product categories. Category filters are divided into sections corresponding to available methods of financing purchases under the contract concluded with ComfinoPay. Moreover, managing the availability of ComfinoPay payments is only possible for the following types of financial products: "Zero percent installments", "Pay later", "Leasing". If the concluded contract does not include one or all of these items, the tab will contain a list of trees limited to this one financing method or it will contain a list of trees for other types of products from the contract, if the contract does not include the "Zero percent installments", "Pay later" and "Leasing" products.

By default, ComfinoPay payments are available unconditionally for all product types. To disable ComfinoPay for selected product types, uncheck the appropriate categories in the category tree for each type of financial offer and click "Save".

**Filter by product ID**

The product ID filter lets you exclude ComfinoPay payments for specific products, regardless of their category. In the text field, enter the product IDs separated by commas (e.g. `15, 17`) and click "Save". This is a single shared list that applies to all financial product types.

If the customer's cart contains any of the listed products, all ComfinoPay payments will be hidden, both at checkout (paywall) and in the promotional widget on the product page. Leaving the field empty means the filter is inactive and no product is excluded based on it.

The product ID filter works independently of the product category filters.

<img src="images/en/configuration2.png" width="1000">

**WIDGET SETTINGS**

**Basic Settings**

* **Widget is active?** — promotional widget activation/deactivation switch on the product page
* **Widget type** — way of presenting the widget [`Standard widget`, `Classic widget`]
* **Offer types** — types of financing offers promoted [`Zero percent installments`, `Convenient installments`, `Pay later`, `Installments for companies`, `Deferred payments for companies`, `Leasing`]
* **Show logos of financial services providers** — switch enabling to display the logo of each available financial provider

The availability of offer types on the list depends on the individual contract and may differ from that described in the documentation.

<img src="images/en/configuration3a.png" width="1000">

**Advanced settings**

* **Widget price element selector** — HTML document element containing the price of the product
* **Widget price element attribute** — attribute of the price element holding the numeric price value; when set, the widget reads the price from this attribute instead of parsing the element text, which avoids a race with asynchronous price rendering
* **Widget anchor element selector** — widget container element (widget is embedded in it)
* **Price change detection — container selector** — HTML document element containing a price element directly or indirectly used to track price changes and recalculate offers
* **Price change detection — container hierarchy level** — DOM hierarchy level used to track price changes and recalculate offers
* **Embedding method** — how the widget is oriented relative to the container element [`INSERT_INTO_FIRST`, `INSERT_INTO_LAST`, `INSERT_BEFORE`, `INSERT_AFTER`]
* **Custom banner CSS style** — Link to a CSS file with styles overriding the banner's appearance (only absolute addresses from the store's domain are accepted)
* **Custom calculator CSS style** — Link to a CSS file with styles overriding the calculator's appearance (only absolute addresses from the store's domain are accepted)
* **Standalone calculator** — hides the banner on the product page; the installment calculator opens from the element given in the next field
* **Calculator trigger element** — CSS selector of the element that opens the calculator, for example a button of your theme

Detailed information on the operation of the widget and its configuration options can be found in a separate [ComfinoPay widget documentation](https://comfino.pl/widgets/comfino-prestashop/en).

<img src="images/en/configuration3b.png" width="1000">

**DEVELOPER SETTINGS**

* **Use test environment** — developer mode activation/deactivation switch
* **Test environment API key** — a unique access key enabling the module to communicate with the ComfinoPay test API
* **Debug mode** — debug mode activation/deactivation switch
* **Service mode** — service mode activation/deactivation switch

Debug mode is useful in case of problems with ComfinoPay payment availability. In this mode module logs details of internal process responsible for displaying of ComfinoPay payment option at the payment methods list. It is recommended to use this option together with activating the second option `"Service mode"` to minimize the saved logs.

Debug mode is useful in case of problems with ComfinoPay payment availability. In this mode module logs details of internal process responsible for displaying of ComfinoPay payment option at the payment methods list.

<img src="images/en/configuration4.png" width="1000">

**Note**

Before launching payments on the production store, disable developer mode to block the use of the ComfinoPay payment test environment.

**PLUGIN DIAGNOSTICS**

The tab contains technical information about the plugin and the environment (plugin version, store version, PHP and web server version, etc.).\

<img src="images/en/configuration5a.png" width="1000">

The **Connection and order cancellations** section shows the last successful connection to ComfinoPay, failed connections in a row, the order cancellations waiting to be sent (per shop in a multistore installation), the result of the last sending whether all module files come from the same version and how far the shop server clock is from ComfinoPay's. If ComfinoPay does not answer several times in a row, the ComfinoPay payment option is hidden for a few minutes and comes back on its own. If the module files come from different versions, upload the module package again. If the server clock is marked as wrong, have it corrected (for example by your hosting provider): the ComfinoPay payment window may not load until then. The "Send waiting cancellations now" button sends the waiting cancellations at once.

It also contains a list of recent errors with a preview of the local error log and a list of the plugin's internal operations recorded in debug mode (debug mode log).
There is also an option to clear the error log as well as the list of internal operations in debug mode.

<img src="images/en/configuration5b.png" width="1000">

The **Module reset** section allows you to restore the module to its initial configuration without losing any data or individual business settings.\
The reset operation performs the following actions:
* Adds missing configuration options – supplements the configuration with missing settings while retaining existing values.
* Registers all PrestaShop hooks – ensures the module is properly connected to the store's system mechanisms.
* Restores custom order statuses – restores statuses used by the module if they have been deleted or corrupted.
* Clears the module cache – clears the cache, eliminating issues resulting from outdated data.

**Note**: Resetting the module does not delete existing configuration or data (e.g., settings, mappings, transaction history).

To perform a reset, click the "Reset module" button.

<img src="images/en/configuration5b1.png" height="320">
<img src="images/en/configuration5b2.png" height="320">

This tab also contains a record of operations performed during module installation, update and uninstallation.

**When to view logs:**

Installation log:
* **After initial module installation – verifying correct configuration**
* **When problems occur with order statuses or hooks**

Update log:
* **After updating the module to a newer version**
* **When unexpected errors occur after updating**

Uninstallation log:
* **After uninstallation – verifying that the process completed correctly**

<img src="images/en/configuration5c.png" width="1000">

Information about developer mode activity is displayed in the tabs `"PAYMENT SETTINGS"` and `"PLUGIN DIAGNOSTICS"`.
In this mode, the plugin uses the key from the `"DEVELOPER SETTINGS"` tab to communicate with the ComfinoPay test API. You will also receive a test environment key from a ComfinoPay representative.

## REMARKS

* The ComfinoPay payment module requires you to set the customer's phone number as required in the process of entering the customer's contact details. The phone number is used to send codes and inform the customer about the status of the transaction, at a later stage of ComfinoPay payment processing. In case of absence of a telephone number, the ComfinoPay payment transaction will end with an error displayed on the store's website.
* Order cancellations are sent to ComfinoPay at once. If ComfinoPay cannot be reached, the cancellation waits and is sent again automatically: on a shop visit once ComfinoPay answers again (the module checks at most once a minute, so no cron task is needed), after a status update from ComfinoPay, by the hourly task of the "Cron tasks manager" module (cronjobs) if it is installed, or with the button in the "PLUGIN DIAGNOSTICS" tab. A cancellation that still cannot be sent after 30 days is removed. If cancellations of a shop are on hold because ComfinoPay rejected its API key, a notice is shown on the back office dashboard until they are sent.
* The ComfinoPay payment window, widget and their styles are loaded from the ComfinoPay servers. If a shopper's browser cannot load them (for example during an outage), ComfinoPay stays available as a simple payment method: instead of the payment window the shopper sees a note that the financing offer is chosen on the ComfinoPay website, the order is sent with the default financing offer and the order gets a private note explaining it. Other payment methods are not affected. The shop tells ComfinoPay about such an outage once every few minutes, not for every shopper.
* Once a day the module asks ComfinoPay whether a new module version is available. With that request it also tells ComfinoPay how the update notice on the back office dashboard was used: on how many days it was shown, whether its release notes were opened or the notice was closed, and when the module was updated. Only dates and counts are sent, no data about your staff.
* If your shop uses a page cache (a full-page cache module, Varnish, Cloudflare, LiteSpeed), the module's addresses `/module/comfino/widgetsession`, `/module/comfino/paywalltoken`, `/module/comfino/processqueue` and `/module/comfino/sdkstatus` (and their forms `index.php?fc=module&module=comfino&controller=…`) must not be cached.
* The module notification system requires the availability of the HTTP "PUT" method. The module receives information about changes in the status of ComfinoPay transactions and changes the internal order status in PrestaShop accordingly. In case of problems with notifications, check the web server settings in your hosting panel.
* Customer and order data required by the ComfinoPay module:
    * Customer:
        * first name - 2-63 characters
        * last name - 2-63 characters
        * email address - valid e-mail address
        * valid Polish mobile phone number (expected format: xxxxxxxxx, xxx xxx xxx, +48 xxxxxxxxx).
    * Cart:
        * total amount
        * list of products
            * name
            * quantity
            * price
    * Address:
        * street
        * building number
        * apartment number
        * postal code
        * city
        * country code

## EXTERNAL SERVICES

The module works with the ComfinoPay service and contacts it **only after an API key has been entered** in the module settings. Before that, no request is sent to ComfinoPay, no ComfinoPay script or style is added to the shop pages and PHP errors of the module stay in the shop's own logs.

* **ComfinoPay API** - `api-ecommerce.comfino.pl` (test environment: `api-ecommerce.craty.pl`).
* **ComfinoPay script and style server (CDN)** - `sdk.comfino.pl` (test environment: `sdk.craty.pl`). The shopper's browser loads the payment window, the widget and their styles from it.

What is sent and when:

* Order creation (the shopper chooses ComfinoPay): the order and cart data, the customer's contact data and address listed under REMARKS, and the chosen financing offer. Order cancellations and the order amount check use the same connection.
* Financing offers, the list of available financial products and the widget settings: requested when the settings page, the payment window or the widget need them (cached by the module). The cart amount is sent to calculate the offers.
* Shop environment report (module, PrestaShop, PHP and database versions, the shop address, whether the "Cron tasks manager" module is installed and enabled): when the settings are saved and the module is upgraded.
* Error reports: errors of the module are sent to ComfinoPay with the data needed to fix them. E-mail addresses, telephone numbers and similar personal data are masked before sending.
* Release check: once a day, with a short usage summary of the update notice (dates and counts only).
* Removal notice: once, when the module is uninstalled.
* Shopper journey statistics: sent by the ComfinoPay script only when the "Shopper journey statistics" option is on and the shopper agreed.
* Requests from ComfinoPay to the shop (signed): order status changes, changes of the remote configuration of the module, cache invalidation and sending of waiting order cancellations.

The terms of service are at https://comfino.pl/regulamin/ and the privacy policy at https://comfino.pl/polityka-prywatnosci-dla-kontrahentow/.

## SAMPLE CART VIEW WITH A LIST OF PAYMENT METHODS

<img src="images/en/cart_payment_view_folded.png" width="760">

<img src="images/en/cart_payment_view_unfolded.png" width="760">

## COMFINO PROCESS FLOW

<img src="images/comfino-flow.png" width="1000">
