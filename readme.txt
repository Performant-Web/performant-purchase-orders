=== Performant Purchase Orders ===
Contributors: performantweb
Tags: purchase order, pay on account, invoice payment, b2b, woocommerce
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let customers you approve order on account: a purchase order number at checkout, your terms, and the number on the order, emails and invoices.

== Description ==

Performant Purchase Orders adds a Pay on account payment method for the business customers you approve. Only approved customers see it. At checkout they enter their company's purchase order number, and they see your payment terms. The order is put on hold until you have been paid. The plugin never takes, charges or refunds money.

The purchase order number is shown on the order screen, in the Orders list (where you can search for it), on the order-received page, on the customer's order page and in every order email. WooCommerce's REST API and a function for invoice plugins can read it too.

== External services ==

This plugin makes no requests to other services and sends nothing off your site.

== Frequently Asked Questions ==

= How do invoice and other plugins read the purchase order number? =

Use the function `perfpo_get_po_number( $order )`. It takes a WC_Order or an order id and returns the purchase order number as a string, or an empty string when the buyer gave none:

`$number = function_exists( 'perfpo_get_po_number' ) ? perfpo_get_po_number( $order ) : '';`

The number is also stored in the order meta key `_perfpo_po_number`: one string, up to 50 characters, empty when the buyer gave none.

The number is also in WooCommerce's REST API as the field `perfpo_po_number` on the `wc/v3` orders endpoints. Anyone who may read the order can read it there, and anyone who may edit the order can set it. An empty string clears the number and adds an order note; leaving the field out changes nothing. A number that is too long or has refused characters is refused with a 400 error: "The purchase order number is too long or has characters that are not allowed." The API has no search by PO number: the number never goes in a URL.

Filters:

* `perfpo_user_is_approved( bool $approved, int $user_id )`: decides whether a customer may use Pay on account. The default is the stored answer.
* `perfpo_order_po_number( string $number, WC_Order $order )`: changes the number that `perfpo_get_po_number()` returns.
* `perfpo_po_number_max_length` (default 50): the longest number allowed, in characters.

Actions:

* `perfpo_order_placed( WC_Order $order, string $number )`: fires after an order is placed with Pay on account.
* `perfpo_po_number_saved( WC_Order $order, string $old, string $new )`: fires after shop staff change the number on an order.

= Can I set the purchase order number through the REST API? =

Yes. Send the field `perfpo_po_number` with the number in a request to a WooCommerce `wc/v3` orders endpoint, such as an update of an order. Leave the field out to keep the number as it is, or send an empty string to clear it. Each change adds an order note. A number that is too long or has refused characters is refused before anything is saved, with a 400 error: "The purchase order number is too long or has characters that are not allowed."

The `perfpo_order_po_number` filter changes the value the API returns, as it does for `perfpo_get_po_number()`. The `perfpo_po_number_saved` action also fires after a change made through the API.

Templates: the checkout field is `checkout/po-field.php` and the number on the order pages and emails is `order/po-number.php`. To change either, copy it to `performant-purchase-orders/checkout/po-field.php` or `performant-purchase-orders/order/po-number.php` in your theme and edit the copy.

== Changelog ==

= 0.1.0 =
* Initial release.
* Pay on account payment method under WooCommerce → Settings → Payments. It is offered only to customers you approve, and the order is checked again when it is placed. Orders are put on hold with a note and the purchase order number; stock is reduced as for any on-hold order. It never takes or refunds money.
* Approve customers one at a time on their profile, in bulk from the Users list, or by role in the method's settings. Nothing is approved on install, and the method stays off until you enable it.
* Multisite: approval is per site. A customer approved on one site is not approved on another. On multisite a shop manager needs the promote-users capability to approve members of that site.
* Requires WooCommerce 11.2 or newer. On an older WooCommerce, a notice on the Plugins screen and nothing else runs.
* Copy diagnostics: a Performant Purchase Orders section in Tools → Site Health → Info, copied with the site info. It lists the plugin's settings and two counts. It never includes PO numbers, names, emails or the terms text.
* Suggested privacy-policy text under Settings → Privacy.
* Classic checkout and Pay for order: the method shows your terms and a "Purchase order number" field, required or optional. A missing or invalid number, or a customer no longer approved, is refused before any order is created. Themes can override the field in `performant-purchase-orders/checkout/po-field.php`.
* Block checkout: the method shows your terms and the "Purchase order number" field, required or optional. A missing or invalid number, or a customer not approved, is refused before the order is placed, including a checkout request sent by hand.
* The purchase order number on the order-received page, My Account → View order and every order email, and your terms on the order-received page and the customer's on-hold email. Nothing is shown when an order has no number. Themes can override it in `performant-purchase-orders/order/po-number.php`.
* Uninstall removes the settings, every approval and the data version, on every site of a network. Purchase order numbers stay on orders unless you tick "Also remove purchase order numbers from orders" in the method's settings before deleting the plugin; each site of a network decides for its own orders.
* Privacy tools: the purchase order number is in WooCommerce's order export and is removed when WooCommerce anonymises the order; a customer's approval on this site is exported and erased with their personal data.
* Order screen: a "Purchase order" box where shop staff edit the PO number, with an order note of the change. It is also there on orders you create in the admin.
* Orders list: a "Purchase order number" column, and a search that finds an order by its number (whole or part).
* WooCommerce's REST API: the `perfpo_po_number` field on the `wc/v3` orders endpoints, read and written under the same rules as the order screen. See the FAQ.
* Developers: the `perfpo_get_po_number()` function, the `perfpo_user_is_approved`, `perfpo_order_po_number` and `perfpo_po_number_max_length` filters, and the `perfpo_order_placed` and `perfpo_po_number_saved` actions. See the FAQ.
