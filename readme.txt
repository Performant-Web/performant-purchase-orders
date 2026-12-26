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
* In development.
* New: the purchase order number in WooCommerce's REST API (`perfpo_po_number`).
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
