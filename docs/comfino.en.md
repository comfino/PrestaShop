## PLUGIN DOWNLOAD

Download the latest version of the plugin from the website: https://github.com/comfino/PrestaShop/releases

## INSTALLATION

On-line version of the documentation: https://comfino.pl/plugins/PrestaShop/en

PrestaShop 1.6
-------

To install the module, please go to `"Modules -> Modules and services"` tab and then click `"Add new module"` button, then panel with `"Module file"` input should appear.
In this input choose module's file and click `"Send module button"`. If the module was uploaded, then it should be visible on modules list. Then you should just choose the module and click `"Install"` button.

![Configuration](images/en/modules_ps_16.png "Configuration")
![Configuration](images/en/modules_ps_16_panel.png "Configuration")

PrestaShop 1.7, PrestaShop 8
-------

To install the module, please go to `"Modules -> Modules Manager"` tab, and then click `"Upload module"` button.
To the field that appears, put module's file. Module will be installed automatically.

![Configuration](images/en/modules_ps_17.png "Configuration")

## CONFIGURATION

The configuration parameters of the module are grouped by categories corresponding to the tabs of the configuration panel: `"PAYMENT SETTINGS"`, `"SALE SETTINGS"`, `"WIDGET SETTINGS"`, `"DEVELOPER SETTINGS"`.
The last tab `"PLUGIN DIAGNOSTICS"` does not contain any parameters to be set and has an information-diagnostic function. Among other things, it contains a local error log.

Before using ComfinoPay payments, the module must be configured. You can do this by clicking `"Configure"` in the module info panel.

The most important field that must be filled in is the "Production Environment API Key" field from the `"PAYMENT SETTINGS"` tab.
In the `"DEVELOPER SETTINGS"` tab, there is a second key field - `"Test environment API key"`.

Configuration parameter fields:

**PAYMENT SETTINGS**

* **Production environment API key** — a unique access key that allows the module to communicate with the ComfinoPay API (you will receive it from a ComfinoPay representative)
* **Payment presentation** — the way ComfinoPay is presented on the list of payment methods [`Only icon`, `Only text`, `Icon and text`]
* **Payment text** — text displayed on the list of payment methods (default `"(Raty | Kup Teraz, Zapłać Póżniej | Finansowanie dla Firm)"`)
* **Minimal amount in cart** — the value of the cart from which ComfinoPay payment is available (default: 30 PLN)

![Configuration](images/en/configuration1.png "Configuration")

**SALE SETTINGS**

The tab contains settings related to sales management.

Financial product availability rules (product category filters) enable ComfinoPay payments to be assigned to specific product categories. Category filters are divided into sections corresponding to available methods of financing purchases under the contract concluded with Comfino. Moreover, managing the availability of ComfinoPay payments is only possible for the following types of financial products: "Zero percent installments", "Pay later". If the concluded contract does not include one or all of these items, the tab will contain a list of trees limited to this one financing method or it will contain a list of trees for other types of products from the contract, if the contract does not include the "Zero percent installments" and "Pay later" products.

By default, ComfinoPay payments are available unconditionally for all product types. To disable ComfinoPay for selected product types, uncheck the appropriate categories in the category tree for each type of financial offer and click "Save".

![Configuration](images/en/configuration6.png "Configuration")

**WIDGET SETTINGS**

**Basic Settings**

* **Widget is active?** — promotional widget activation/deactivation switch on the product page
* **Widget type** — way of presenting the widget [`Textual widget`, `Graphical widget with banner`, `Graphical widget with installments calculator` , `Graphical widget with extended installments calculator`]
* **Offer type** — type of financing offer promoted [`Zero percent installments`, `Convenient installments`, `Pay later`, `Deferred payments for companies`]

The availability of offer types on the list depends on the individual contract and may differ from that described in the documentation.

**Advanced settings**

* **Widget price element selector** — HTML document element containing the price of the product
* **Widget anchor element selector** — widget container element (widget is embedded in it)
* **Price change detection — container selector** — HTML document element containing a price element directly or indirectly used to track price changes and recalculate offers
* **Price change detection — container hierarchy level** — DOM hierarchy level used to track price changes and recalculate offers
* **Embedding method** — how the widget is oriented relative to the container element [`INSERT_INTO_FIRST`, `INSERT_INTO_LAST`, `INSERT_BEFORE`, `INSERT_AFTER`]
* **Widget initialization code** — JavaScript script to initialize the widget on the product page (making changes not recommended for non-advanced users without JavaScript knowledge)

Detailed information on the operation of the widget and its configuration options can be found in a separate [ComfinoPay widget documentation](https://comfino.pl/widgets/comfino-prestashop/en).

![Configuration](images/en/configuration2.png "Configuration")

**DEVELOPER SETTINGS**

* **Use test environment** — developer mode activation/deactivation switch
* **Test environment API key** — a unique access key enabling the module to communicate with the ComfinoPay test API

![Configuration](images/en/configuration3.png "Configuration")

**Note**

Before launching payments on the production store, disable developer mode to block the use of the ComfinoPay payment test environment.

**PLUGIN DIAGNOSTICS**

The tab contains technical information about the plugin and the environment (plugin version, store version, PHP and web server version, etc.).\
It also contains a list of recent errors with a preview of the local error log.

![Configuration](images/en/configuration4.png "Configuration")

Information about developer mode activity is displayed in the tabs `"PAYMENT SETTINGS"` and `"PLUGIN DIAGNOSTICS"`.
In this mode, the plugin uses the key from the `"DEVELOPER SETTINGS"` tab to communicate with the ComfinoPay test API. You will also receive a test environment key from a ComfinoPay representative.

![Configuration](images/en/configuration5.png "Configuration")

## REMARKS

* The ComfinoPay payment module requires you to set the customer's phone number as required in the process of entering the customer's contact details. The phone number is used to send codes and inform the customer about the status of the transaction, at a later stage of ComfinoPay payment processing. In case of absence of a telephone number, the ComfinoPay payment transaction will end with an error displayed on the store's website.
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

## SERVICES AND DATA

The module connects to ComfinoPay services only after an API key is entered in its settings. Before that it sends
nothing to ComfinoPay and loads nothing from ComfinoPay on the shop pages.

* Services:
    * ComfinoPay API: `https://api-ecommerce.comfino.pl` (production), `https://api-ecommerce.craty.pl` (test environment).
    * ComfinoPay frontend scripts, styles and images (payment window, product page widget): `https://sdk.comfino.pl`
      (production), `https://sdk.craty.pl` (test environment). They are loaded by the customer's browser.
* Data sent by the module:
    * When the customer pays with ComfinoPay: the order and cart data (products, prices, quantities, delivery cost,
      totals) and the customer data listed in the "REMARKS" section, needed to prepare the financing application.
    * In answers to payment status updates sent by ComfinoPay: the order's products and totals, its currency, the
      financing offer sent with the order and the current order status. No customer data.
    * Error reports: the error message, the module, PrestaShop, PHP and database versions, the server name, and the
      request sent to ComfinoPay with personal data removed.
    * Shop environment report (after the settings are saved): the shop domain, theme, language and currency, the
      module, PrestaShop, PHP and database versions, and the address of a sample product page. No customer data.
    * Removal notice: sent once when the module is uninstalled.
* Cookies and browser storage on the shop's domain:
    * With "Shopper journey statistics" off (the default), the widget and the payment window write no cookies and
      nothing to the browser's local storage, and send no statistics about the customer's clicks. The widget sends
      only what it needs to show the offer (the product price) and short error reports (the page address with its
      path masked, the browser type).
    * With it on, the `comfino_journey_track_id` cookie (30 minutes, renewed while the customer browses) links the
      product page and checkout visits of one customer, and banner and calculator clicks are sent to ComfinoPay. The
      cookie is written only after the customer has accepted statistics: in the shop's consent banner (the banner sets
      `window.comfinoJourneyConsent = true` or `false`, or dispatches the `comfino:journey-consent` event with
      `detail: { granted: true }` or `false`) or, with "Statistics consent for shoppers" on, in the ComfinoPay checkbox.
      The checkbox keeps the customer's decision in the browser's local storage (`comfino_journey_consent`, 12 months).
      A refusal deletes the cookie at once.
    * No other companies receive data from the module or the widget.
* Terms of service: https://comfino.pl/regulamin/
* Privacy policy for business partners: https://comfino.pl/polityka-prywatnosci-dla-kontrahentow/

## SAMPLE CART VIEW WITH A LIST OF PAYMENT METHODS

![Cart](images/en/cart_payment_view_folded.png "Cart")

![Cart](images/en/cart_payment_view_unfolded.png "Cart")

## COMFINO PROCESS FLOW

![Flow](images/comfino-flow.png "Flow")
