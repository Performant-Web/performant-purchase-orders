=== Performant Purchase Orders ===
Tags: purchase order, pay on account, invoice payment, b2b, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers you approve order on account: a purchase order number at checkout, your terms, and the number on the order, emails and invoices.

== Description ==

Performant Purchase Orders is in development and not yet released.

== Changelog ==

= 0.1.0 =
* In development.
* Copy diagnostics: a Performant Purchase Orders section in Tools → Site Health → Info, copied with the site info. It lists the plugin's settings and two counts. It never includes PO numbers, names, emails or the terms text.
* Activation records the data version and the method's settings, switched off: the method stays off and no one is approved until you choose.
* Needs WooCommerce 11.2 or newer; otherwise a notice on the Plugins screen and nothing else runs.
* Suggested privacy-policy text under Settings → Privacy.
* On multisite, a site's administrator can approve only members of that site; a shop manager needs the promote users capability to approve anyone there.
* Pay on account payment method under WooCommerce → Settings → Payments. Offered only to customers you approve and checked again when the order is placed. Orders are put on hold with a note and the purchase order number; stock is reduced as for any on-hold order. It never takes or refunds money.
* Classic checkout and Pay for order: the method shows your terms and a "Purchase order number" field, required or optional. A missing or invalid number, or a customer no longer approved, is refused before any order is created. Themes can override the field in `performant-purchase-orders/checkout/po-field.php`.
* Block checkout: the method shows your terms and the "Purchase order number" field, required or optional. A missing or invalid number, or a customer not approved, is refused before the order is placed, including a checkout request sent by hand.
* The purchase order number on the order-received page, My Account → View order and every order email, and your terms on the order-received page and the customer's on-hold email. Nothing is shown when an order has no number. Themes can override it in `performant-purchase-orders/order/po-number.php`.
* Uninstall removes the settings, every approval and the data version, on every site of a network. Purchase order numbers stay on orders unless you tick "Also remove purchase order numbers from orders" in the method's settings before deleting the plugin; each site of a network decides for its own orders.
* Privacy tools: the purchase order number is in WooCommerce's order export and is removed when WooCommerce anonymises the order; a customer's approval on this site is exported and erased with their personal data.
* Order screen: a "Purchase order" box where shop staff edit the PO number, with an order note of the change. It is also there on orders you create in the admin.
