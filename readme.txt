=== Pinzell Sync for Odoo ===
Contributors: rgcglobalnet
Tags: odoo, woocommerce, order sync, erp, sync
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Send WooCommerce orders and customers to Odoo as quotations and contacts, with a connection tester, dry-run preview and redacted diagnostics.

== Description ==

Typing every WooCommerce order into Odoo by hand is slow and error-prone. **Pinzell Sync for Odoo** sends the order to Odoo as a quotation, with the customer as a contact, in one click from the order screen.

It talks directly to **your own Odoo server** with your own API key. There is no middleman service, no account to create and nothing hosted by us.

= What the free plugin does =

* **Send an order to Odoo** from the order screen: the customer becomes (or is matched to) an Odoo contact and the order becomes a quotation with its lines, quantities and prices.
* **Customer matching** by VAT number first, then by e-mail, so the same customer is not created twice.
* **Products matched by SKU** (WooCommerce SKU = Odoo Internal Reference). Optional fallback product and shipping product.
* **Never twice:** every order carries an idempotency key (stored in the Odoo order "Source" field). Sending the same order again finds the existing quotation instead of creating a duplicate.
* **Preview (dry run):** see exactly what would be created, which contact is reused and which SKUs are missing, without writing anything in Odoo or WooCommerce.
* **Connection tester:** checks the Odoo version, the API key and read access to contacts, sales orders and products.
* **Diagnostic bundle:** a JSON export of versions, settings and the activity log with passwords, API keys and tokens removed and e-mail addresses masked. Safe to share with your Odoo partner.
* **HPOS and block checkout compatible.** Works with the classic and the High-Performance Order Storage order screens.

= Which Odoo works? =

* **Odoo.sh** and **self-hosted Odoo** (Community or Enterprise): any plan.
* **Odoo Online** (hosted by odoo.com): only the **Custom** plan gives access to the external API. Standard and One App Free plans cannot be connected by any external integration.
* Odoo 14 to 19 through JSON-RPC, and Odoo 19+ through the new JSON-2 API.

= Pro add-on =

[Pinzell Sync for Odoo Pro](https://rgcglobalnet.com/pinzell-sync-for-odoo/) (99 EUR + VAT per year, or 249 EUR + VAT per year for 5 sites) adds:

* Automatic order sync when an order reaches the statuses you choose, with an Action Scheduler queue.
* Retries with exponential backoff, a dead-letter list and one-click retry.
* Tax mapping (WooCommerce rate to Odoo sales tax) and optional automatic confirmation.
* Odoo to WooCommerce stock and price sync by SKU, with a simulation mode that shows every change before it is applied.

Version 1 deliberately does not create invoices, payments or credit notes: your accounting stays in Odoo.

== Installation ==

1. Install and activate WooCommerce and this plugin.
2. In Odoo, open your user Preferences > Account Security and create an API key.
3. In WordPress, go to WooCommerce > Odoo Sync. Enter the Odoo URL, database, login and API key, save and click **Test connection**.
4. Open an order and use **Preview (dry run)**, then **Send to Odoo**.

You can also define the API key in wp-config.php: `define( 'PZSO_ODOO_API_KEY', '...' );`

== Frequently Asked Questions ==

= Does it work with Odoo Online? =

Only on the Custom plan. Odoo Online Standard and One App Free do not allow external API access. Odoo.sh and self-hosted Odoo work on any plan.

= Which Odoo user should I use? =

A user with the Sales and Contacts rights. Create a dedicated API key for this site so it can be revoked at any time.

= Will it create duplicates if I click twice? =

No. Each order has a unique key stored in the Odoo order Source field and on the WooCommerce order. A second push finds the existing quotation.

= What happens when a SKU does not exist in Odoo? =

The preview lists it. Without a fallback product, the order is not sent until the SKU exists in Odoo.

= Does it create invoices? =

No. It creates quotations (sales orders in draft). Invoicing stays in Odoo.

= Does the free version send orders automatically? =

No. In the free version you send each order yourself from the WooCommerce order screen. Automatic sending based on order status is part of the Pro add-on.

= Is my customer data sent to Pinzell? =

No. The plugin connects directly to the Odoo server you configure. Customer and order data go only to that server.

= Is it compatible with WooCommerce High-Performance Order Storage and block checkout? =

Yes. It supports HPOS and block checkout.

= What happens to my Odoo data if I uninstall the plugin? =

Uninstalling removes the plugin settings and log from WordPress. Contacts and quotations already created in Odoo remain there, and the Odoo references stored on WooCommerce orders are kept.

== External services ==

This plugin connects to the **Odoo server whose URL you enter in the settings** (your own Odoo: Odoo.sh, self-hosted or Odoo Online). Nothing is sent until you configure the connection, and requests only go to that URL.

* When: when you click Test connection, Preview or Send to Odoo on an order.
* What is sent: your API key and login (to authenticate), the order number and date, the customer billing name, company, e-mail, phone, address and VAT number, order lines (product name, SKU, quantity, price), shipping and fees.
* What is read: Odoo version, matching contacts, sales orders and products.

If your Odoo is hosted by Odoo S.A. (Odoo Online or Odoo.sh), their terms apply: [Terms](https://www.odoo.com/legal/terms) and [Privacy Policy](https://www.odoo.com/privacy). No data is sent to Pinzell or to any other third party.

Odoo is a trademark of Odoo S.A. This plugin is not affiliated with or endorsed by Odoo S.A.

== Screenshots ==

1. Connection settings: your own Odoo URL, database, login and API key, plus automatic sync by order status.
2. Order screen: the Odoo box with a dry-run preview (nothing written) and the Send to Odoo button.
3. Connection tester, redacted diagnostic bundle and activity log.

== Changelog ==

= 1.0.1 =
* Added a dismissible, optional review request for administrators after 7 days of use.
* Improved search tags and expanded the FAQ.

= 1.0.0 =
* First release: order and customer push, preview (dry run), connection tester, diagnostic bundle, JSON-RPC and JSON-2.

== Upgrade Notice ==

= 1.0.1 =
Adds an optional review request for administrators and improves the documentation.

= 1.0.0 =
First release.
