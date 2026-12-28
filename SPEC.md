# SPEC: Performant Purchase Orders

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-purchase-orders` (free on WordPress.org, checked 2026-12-25: the plugin page redirects, so nothing is there; recheck before submission). The repository is `performant-purchase-orders` |
| Status | approved 2026-12-25 |
| Category | store-operations |
| Last updated | 2026-12-28 |
| Minimum versions | WordPress 6.8, PHP 8.0, WooCommerce: the current release and the one before it (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-purchase-orders.md` (figures of 2026-12-25), rechecked in §4 and §16 |
| Prefix | `perfpo_` (options, hooks, meta); gateway id `perfpo_account`; PHP namespace `Performant\PurchaseOrders`; Store API extension namespace `performant-purchase-orders` |

## 1. One-liner

Let customers you approve order on account: a purchase order number at checkout, your terms, and the number on the order, emails and invoices.

(138 characters.)

## 2. The problem and who has it

A store that sells to businesses often cannot take a card at checkout: the buyer's company orders against a purchase order (PO) and pays an invoice later, say within 30 days. WooCommerce has no payment method for that. Stores either take the order by email, or install a payment method that every shopper can pick, which lets anyone order goods without paying.

This plugin adds one payment method, **Pay on account**. It is shown only to customers the store owner has approved. It asks for a PO number, shows the owner's terms, and puts the order on hold until the owner has been paid. The plugin never takes money.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Store owner | Let trusted business customers order without paying at checkout, and nobody else | Only approved customers see the method; a guest or an unapproved customer cannot place an order with it, even by sending the request by hand |
| Approved customer (a buyer) | Order with their company's PO number and have it on the order | The PO number field is at checkout (classic and block); the number is on the confirmation, the emails and their order page |
| Shop manager | Find an order by PO number, fix a typo, send the number to the invoice | The number is on the order screen and the Orders list, is editable, and the order search finds it |

## 3. Evidence: the pains we fix

From the plugin pages and their texts read on 2026-12-25 (§16). The dedicated free plugins have no one- or two-star reviews (11 and 3 ratings), so there are no complaints to count; the pains below come from what the category does and from the risk of the job itself.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | A pay-on-account method that any shopper can pick lets anyone order unpaid goods. The closest plugin's role restriction is an option, not the default | [Invoice Payment Gateway](https://wordpress.org/plugins/wc-invoice-gateway/) ("You can also choose to restrict the gateway to only be enabled for specific WordPress users roles") | Hidden for everyone by default; shown only to approved customers; checked again when the order is placed (F1) |
| P2 | The PO number is collected but is hard to find later: on the order only, not in the Orders list or search | [GazChap's PO gateway](https://wordpress.org/plugins/gazchaps-woocommerce-purchase-order-payment-gateway/) (adds it to the View Order screen and to emails, by option) | The number in the Orders list, the order screen, the search, the emails and the customer's order page (F3, F4) |
| P3 | The plugin makes invoices neither itself nor for your accounting tool; the number does not travel | [Invoice Payment Gateway](https://wordpress.org/plugins/wc-invoice-gateway/) ("does not create customer invoices"), [GazChap's](https://wordpress.org/plugins/gazchaps-woocommerce-purchase-order-payment-gateway/) ("does not generate the actual invoices") | A documented function and filter that any invoice plugin can read (F5) |
| P4 | A risk of the job, not a reported complaint: an order awaiting payment must not be finished by other code (for example a virtual order marked complete) | none: the research's list of what can go wrong on a real site | The order is put on hold, and a test proves a virtual order stays on hold (F2) |

## 4. Competitors and our angle

Public facts, read from each plugin's WordPress.org page and API on 2026-12-25.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Invoice Payment Gateway for WooCommerce](https://wordpress.org/plugins/wc-invoice-gateway/) 2.0.3 | 2,000+ | 2026-05-20 | 100% (11) | Order status chosen in settings; can be limited to user roles; supports block checkout and HPOS | Its text lists no purchase order number field; creates no invoices |
| [GazChap's WooCommerce Purchase Order Payment Gateway](https://wordpress.org/plugins/gazchaps-woocommerce-purchase-order-payment-gateway/) 3.2 | 200+ | 2026-05-21 | 100% (3) | PO number, required or optional; invoice address; number in emails and in the REST API; editable on the order | Its text does not mention restricting who sees it or block checkout; creates no invoices |
| [Invoice Payment Gateway for WooCommerce (second)](https://wordpress.org/plugins/invoice-payment-gateway-for-woocommerce/) | 100+ | 2026-07-16 | 4 ratings | Not read in detail | Not read in detail |

**Our angle in one sentence:** one small pay-on-account method that is hidden from everyone except the customers you approve, with the PO number on the order, in the list, in the emails and available to your invoices, on both checkouts.

**Parity with the closest competitors' free versions** (read 2026-12-25; the second row's plugin was not read in detail). The two read plugins together:

| Their free version | Ours (v0.1 / later / not doing) | Where (§ or F-number) |
| --- | --- | --- |
| A pay-on-account payment method | v0.1 | F2 |
| Limit it to certain user roles (Invoice Payment Gateway) | v0.1: approve single customers, and optionally whole roles | F1, F6 |
| Order status for these orders chosen in settings (Invoice Payment Gateway) | not doing in v0.1: always on hold (core status), so no other code finishes the order by itself; revisit on request | §7 |
| Works with block checkout and HPOS (Invoice Payment Gateway) | v0.1 | F2, §11 |
| Ask for a PO number, required or optional (GazChap's) | v0.1 | F2, F6 |
| Add the PO information to order notification emails, by option (GazChap's) | v0.1: always, the number only | F3 |
| Show it on the View Order screen (GazChap's) | v0.1: on the order screen, Orders list and the customer's order page | F3, F4 |
| Edit the PO information on an existing order, and add it to orders created in the admin (GazChap's) | v0.1 | F4 |
| Ask for an invoice postal address, pre-filled from billing (GazChap's) | later: the billing address already on the order is used | §7 |
| Add the PO fields to the order in the REST API (GazChap's) | later | §7 |
| **v0.2** Add the PO number to the order in the REST API (GazChap's) | v0.2: the number on the orders endpoints, read and write, same rules as F2 and F4 | F7, §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | purchase orders |
| Tags (up to 5) | purchase order, pay on account, invoice payment, b2b, woocommerce |
| Other phrases for the readme | purchase order number at checkout, pay by invoice, net 30, payment terms, approved customers |

How these were chosen: the research's seed searches (`woocommerce purchase order number checkout`, `woocommerce pay by invoice net 30`, `woocommerce b2b payment terms`); volumes were not measured (§15).

## 6. Must never

Each rule has a test in §12.

1. **Show or accept Pay on account for anyone not approved.** The method is hidden by default. A guest, a logged-in customer who is not approved, and an approved customer after approval is removed, cannot see it, cannot place an order with it from the classic or the block checkout, and cannot place one by sending the request by hand.
2. **Take, charge, capture, refund, store or track money.** No card, no balance, no credit limit, no late fee, no due date worked out from the terms, no reminder to pay. The terms are text shown as the owner wrote them.
3. **Change an order's status to anything but on hold,** or complete or finish an order on its own, including a virtual or downloadable one.
4. **Trust the browser.** The chosen payment method, the PO number and whether the field is required are checked again on the server when the order is placed.
5. **Make an outside request,** load anything from another host, or send any data to us.
6. **Approve anyone by itself.** Approval is only ever set by a person with `manage_woocommerce` who may edit that user (`edit_user`; on multisite, `promote_user` for a member of this site, as `src/Approval.php` `may_edit()` checks) (or by the owner's role setting). Nothing is approved on install, on import or on registration.
7. **Put the PO number in a URL, a log, an error message shown to another customer, or a page that is cached for others.**
8. **Slow other pages.** On a page that is not the cart, checkout, order, My Account order view or an admin order screen, the plugin runs no query and loads no file of its own (§10).
9. **Remove or rewrite a PO number the buyer entered,** except the shop staff's own edit (F4) or WooCommerce's personal-data eraser (§13).

Checked against the category (§4): both competitors collect the PO number and one restricts by role; none of these rules limits what they do.

## 7. Scope

All of it free: the free tier does the basic job completely. No trialware in the WordPress.org build.

| Capability | In v0.1 |
| --- | --- |
| Payment method **Pay on account** (id `perfpo_account`): title, terms text, PO number field required or optional | yes |
| Hidden for everyone but approved customers: a per-customer approval on the user's profile, a bulk action on the Users list, and an optional list of roles that are all approved | yes |
| PO number on classic checkout and block checkout, checked on the server | yes |
| Orders placed with it are put on hold with an order note | yes |
| PO number and terms on the thank-you page, the customer's order page, and the order emails (the number in every order email; the terms in the on-hold email) | yes |
| PO number on the order screen (editable by shop staff), in the Orders list, and found by the order search | yes |
| A public function and filter that hand the number to invoice plugins (F5) | yes |
| WooCommerce personal-data exporter and eraser for the number, and for the approval | yes |
| HPOS, block checkout and multisite supported | yes |
| Duplicate PO numbers | allowed; the same number can cover several orders |

F7 (the REST API, labelled v0.2 below) is in the 0.1.0 release: it was built before launch, and the readme's changelog lists it. The v0.1 table is unchanged.

**Added in v0.2** (from the *later* lines above; the v0.1 table is unchanged):

| Capability | In v0.2 |
| --- | --- |
| **v0.2** The PO number on the order in WooCommerce's REST API (`perfpo_po_number` on the orders endpoints): read by anyone who may read the order, written by anyone who may edit it, with the rules of F2 and F4 | yes |

**Not in v0.2:** an invoice postal address (it would store a new address, which is new personal data; it waits for a decision, and the billing address on the order stays the one used), a REST route of our own, and a search or filter by PO number in the REST query (the number would travel in a URL; Must never 7).

**Not doing (v1), and why:**
- Taking or tracking money: charging, balances, credit limits, late fees, reminders. A pay-on-account order leaves the store owed; keeping that in step with the books is the store's accounting tool's job, not a checkout method's.
- Due dates worked out from the terms, and per-customer terms: v1 shows the store's one terms text.
- A choice of order status: always on hold, so no other code finishes the order by itself.
- An invoice postal address and the REST API fields: later, on request.
- Making invoices: invoice plugins do that; this plugin hands them the number.
- Approval requests from customers, a sign-up form, or a "wholesale" role system: the owner approves.

## 8. User flows and acceptance criteria

v1 is done when every box is checked.

1. **F1: Who sees Pay on account.** The method appears in the payment list only for an approved customer.
   - [ ] Given a guest at checkout, when the payment methods load (classic or block), then Pay on account is not listed.
   - [ ] Given a logged-in customer who is not approved and whose role is not in the approved roles, then it is not listed.
   - [ ] Given a customer the owner approves (profile checkbox or bulk action), then it is listed at their next checkout load.
   - [ ] Given a customer whose role is in the settings' approved roles, then it is listed; given the role is removed from the list, then it is not.
   - [ ] Given an approved customer whose approval is then removed while their checkout page is open, when they place the order, then the order is refused with "Pay on account is not available for your account." and no order is created in on-hold status.
   - [ ] Given a guest or an unapproved customer, when a hand-made classic checkout post or Store API checkout request names `perfpo_account`, then the response is the same refusal, and no order exists with that payment method.
   - [ ] Given the "Pay for order" page of an unpaid order, when an unapproved customer opens it, then the method is not listed and a hand-made post is refused.
   - [ ] Given two sites in a multisite network and a customer approved on site A only, then it is listed on site A and not on site B.
   - [ ] Given the method is disabled in WooCommerce → Settings → Payments, then it is listed for no one, whatever the approval.
2. **F2: Place an order on account.** An approved customer chooses it, enters a PO number and places the order.
   - [ ] Given the field is set to required and the number is empty or only spaces, when the customer places the order (classic or block), then the order is not placed and the message "Enter your purchase order number." is shown at the field.
   - [ ] Given the field is set to optional and the number is empty, when the customer places the order, then the order is placed with no number.
   - [ ] Given a number of up to 50 characters (letters, digits, spaces and common punctuation), when the order is placed, then the number is saved trimmed on the order, exactly as typed otherwise.
   - [ ] Given a number longer than 50 characters, or containing a line break or HTML tags, then the order is refused with "The purchase order number is too long or has characters that are not allowed." (never silently cut; `<` and `>` are not allowed).
   - [ ] Given a valid order, when it is placed, then its status is on hold, its note reads "Pay on account. Purchase order number: N. Awaiting payment.", stock is reduced as WooCommerce does for on-hold orders, the cart is emptied, and the customer reaches the thank-you page.
   - [ ] Given an order that is all virtual or downloadable, when it is placed, then it stays on hold; nothing in the plugin or WooCommerce's default behaviour moves it to completed or processing.
   - [ ] Given the order total is 0, when placed, then the order is placed as for any other method and on hold (no payment is asked for either way).
   - [ ] Given the customer switches to another payment method, then the PO number field is not shown or required, and a number typed earlier is not saved on the order.
3. **F3: The number where the customer and staff read it.**
   - [ ] Given a placed order with a number, then the thank-you page, the customer's order page (My Account → Orders → View) and every order email show "Purchase order number: N", escaped.
   - [ ] Given the store's terms text is not empty, then it is shown under the method at checkout, on the thank-you page and in the on-hold customer email, as plain text with line breaks and nothing else.
   - [ ] Given an order with no number, then no PO line appears anywhere.
   - [ ] Given another customer's order, then its number is not shown to anyone but its customer and shop staff (WooCommerce's own order-view check applies).
4. **F4: Staff view and edit.**
   - [ ] Given an order with a number, then the Orders list (HPOS and classic) has a "PO number" column showing it.
   - [ ] Given shop staff (`edit_shop_orders`) search the Orders list for a PO number (whole or part), then the order is found; a search for a number on no order finds nothing.
   - [ ] Given shop staff open an order (including one they created in the admin), when they edit the PO number and save, then it is saved with a nonce and the same rules as F2, and an order note "PO number changed from A to B." is added.
   - [ ] Given a user without `edit_shop_orders`, when they post the edit, then it is refused (403) and nothing changes.
5. **F5: Hand the number to invoices.**
   - [ ] Given `perfpo_get_po_number( $order )`, then it returns the number, or an empty string, and applies the filter `perfpo_order_po_number`.
   - [ ] Given a plugin reads the order's stored value directly, then it finds it under the documented key `_perfpo_po_number`.
   - [ ] Given no invoice plugin is installed, then nothing changes and nothing is logged.
6. **F6: Settings and approval.** The owner sets the method up.
   - [ ] Given a user with `manage_woocommerce`, when they open WooCommerce → Settings → Payments → Pay on account, then they can set: enabled, title (default "Pay on account"), terms text (up to 500 characters, plain text), PO number field (required, optional; default required), and the roles that are always approved (default none).
   - [ ] Given a user without `manage_woocommerce`, then the settings and the approval controls are not shown and a hand-made post is refused (403).
   - [ ] Given a user's profile, when staff tick "Approved to pay on account" and save, then the customer is approved on this site only; when they untick it, then not. Staff need `manage_woocommerce` and `edit_user` for that user (on multisite, `promote_user` for a member of this site also qualifies).
   - [ ] Given the Users list, when staff select users and choose "Approve for pay on account" or "Remove approval", then it applies to the selected users and a count notice is shown; there is a column showing "Approved" for approved users.
   - [ ] Given a fresh install, then no one is approved and the method is disabled until the owner enables it.
7. **F7: The PO number in the REST API.** **v0.2.** Order tools and invoice services that use WooCommerce's REST API (`wc/v3` orders) read and set the number. No route of our own; the field is added to WooCommerce's order responses.
   - [ ] Given a request that may read orders (WooCommerce's own permission check), when it gets an order or the orders list, then each order has `perfpo_po_number`: the number, or an empty string; given a request that may not read orders, then nothing is returned and WooCommerce's own 401 or 403 stands.
   - [ ] Given a request that may edit the order, when it sends `perfpo_po_number` with a valid number on update or create, then the number is saved with the F2 rules, the order note "PO number changed from A to B." is added (for a new number, from nothing), and the action `perfpo_po_number_saved` runs.
   - [ ] Given a number longer than 50 characters, or with a line break or `<` or `>`, then the request fails with status 400 and the F2 message "The purchase order number is too long or has characters that are not allowed.", and nothing on the order changes (the message does not contain the number).
   - [ ] Given a request that sends no `perfpo_po_number`, then the stored number is untouched; given it sends an empty string, then the number is cleared with the note, as staff clearing it in F4.
   - [ ] Given a request that may only read orders, when it sends `perfpo_po_number`, then WooCommerce's own refusal stands and nothing is saved.
   - [ ] Given the orders list request has a search or filter naming a PO number, then it is not treated as a PO search: the plugin adds no query parameter (the number never travels in a URL).
   - [ ] Given an order with no number, then `perfpo_po_number` is an empty string, and no error or log line is made.
   - [ ] Given the filter `perfpo_order_po_number`, then the REST value is the filtered one, as in F5.

## 9. Design

- **Components** (14, one job each; CORE excluded): `Lifecycle` (activation, requirements check, uninstall, privacy-policy text), `Settings` (reads the gateway's settings with their defaults), `Approval` (the only code that reads or writes who is approved: the per-site user option, the role list, the `perfpo_user_is_approved` filter), `Eligibility` (the one rule "may this request use Pay on account": gateway enabled, logged in, approved), `PoNumber` (clean, validate and format a number; the one place the rules of F2 live), `Gateway` (the `WC_Payment_Gateway` subclass: availability, fields, process payment, the server recheck), `ClassicCheckout` (the field markup and validation on classic checkout and Pay for order), `BlockCheckout` (the payment-method registration, the Store API data and its validation), `OrderMeta` (reads and writes the number on the order, the order note, the public function), `OrderScreen` (the meta box, the Orders list column and the search), `Display` (the thank-you page, the customer's order page and the emails), `UserScreens` (the profile checkbox, the Users list column and the bulk actions), `Privacy` (exporter and eraser). `Diagnostics` (the plugin's section in Site Health → Info: settings and counts, nothing personal; CORE C8).
- **v0.2 component** (the 14 above are unchanged; this is the 15th): `RestFields` (`src/Rest/RestFields.php`: adds `perfpo_po_number` to the order schema and response, and reads it on create and update. It calls `PoNumber` for the rules and `OrderMeta` to save, so the rules of F2 and F4 stay in one place each. It is registered only on a REST request).
- **CORE:** C1 (with the HPOS and block-checkout declarations), C2, C3, C6 (an event log is not kept, no personal data in logs), C8, C12, C13. No outside calls (C7 unused), no REST route of our own (C4 unused), no background job (C5 unused).
- **Templates** (STANDARDS N7: a public API): `templates/checkout/po-field.php`, `templates/order/po-number.php`, loaded with `wc_get_template()` so a theme can override them in `<theme>/performant-purchase-orders/`. Templates receive the cleaned number or the terms text and escape on output.
- **Availability, in one place.** `Gateway::is_available()` returns `Eligibility::allowed()`; the block checkout registration's `is_active()` returns the same; `woocommerce_available_payment_gateways` removes the method as a second guard. `Gateway::process_payment()` and the block checkout's payment hook call `Eligibility::allowed()` again and refuse before changing the order (Must never 1 and 4). For Pay for order, WooCommerce's own gateway list applies, with the current user.
- **Order status.** `process_payment()` sets `on-hold` with the note, calls `wc_reduce_stock_levels()`, empties the cart and returns the thank-you redirect, as WooCommerce's own cheque gateway does. It never calls `payment_complete()`.
- **Block checkout.** Registered with `AbstractPaymentMethodType` and the blocks payment-method registry; the PO number travels in `payment_data` of the Store API checkout request, is read on `woocommerce_rest_checkout_process_payment_with_context`, and a failure is thrown as a `RouteException` (`woocommerce/src/StoreApi/Exceptions/RouteException.php`; WooCommerce has no Store API `PaymentException`), which the Store API returns as a 400 payment error shown in the block's payment area (§15 question 1). A `rest_request_before_callbacks` filter refuses a Store API checkout naming `perfpo_account` from anyone not allowed, with the F1 message, before an order is touched.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Gateway settings: `enabled`, `title`, `terms`, `po_field`, `roles` | WooCommerce's gateway option `woocommerce_perfpo_account_settings` (autoload on, under 1 KB; written as `enabled` = `no` on activation and by the schema 2 migration, because WooCommerce builds every gateway on front-end pages and a missing option costs a query) | disabled, "Pay on account", empty, `required`, none | yes |
| A customer's approval | user option `perfpo_approved` (`1`; stored per site: key carries the site's table prefix on multisite) | none | yes |
| An order's PO number | order meta `_perfpo_po_number` (HPOS or classic; one string, up to 50 characters) | none | **no**: orders are the store's accounting records, and the number stays on them |
| Schema version | option `perfpo_db_version` (autoload on; CORE C12) | set on activation | yes |

No custom table. No log. One short-lived transient, `perfpo_bulk_{user id}` (per site on multisite): the counts of the user's last Users-list bulk action, kept 5 minutes, shown once and then deleted, read only when the Users list is opened with the `perfpo_bulk` marker in the address (no counts in the address), so a plain Users list adds no query. It expires by itself and uninstall does not delete it.

- **Hooks and routes.** No REST route of our own. The routes that carry our data, and who may use them:

| Method and address | Who | Does | Refuses with |
| --- | --- | --- | --- |
| classic checkout post (`?wc-ajax=checkout`) with `payment_method=perfpo_account` and `perfpo_po_number` (F1, F2) | the customer placing the order | validates, places the order on hold | not approved: "Pay on account is not available for your account."; bad number: the F2 messages; no order is placed |
| `POST /wc/store/v1/checkout` with `payment_method=perfpo_account` and `payment_data` `perfpo_po_number` (F1, F2) | the customer placing the order | the same as the classic post | the same messages as a payment error |
| the order screen's save (F4) | shop staff (`edit_shop_orders`) | saves the edited number | 403 without the capability or nonce; a bad number: the F2 message, nothing saved |
| profile save and the Users bulk action (F6) | `manage_woocommerce`, and `edit_user` for that user; on multisite, `promote_user` for a member of this site also qualifies (`src/Approval.php` `may_edit()`). The controls are shown only to them. Approval is stored per site, so approving a user on one site does not approve them on another | sets or removes approval | 403 without the capability or nonce |
| gateway settings save (F6) | `manage_woocommerce` | saves the settings | WooCommerce's own settings checks |

- **Hooks for developers** (public API). Function `perfpo_get_po_number( WC_Order|int $order ): string`. Filters: `perfpo_user_is_approved( bool $approved, int $user_id )` (default the stored answer); `perfpo_order_po_number( string $number, WC_Order $order )`; `perfpo_po_number_max_length` (50). Actions: `perfpo_order_placed( WC_Order $order, string $number )` after an order is placed with this method; `perfpo_po_number_saved( WC_Order $order, string $old, string $new )` after staff edit. These are the only public names; they are documented in the readme.
- **Admin UI.** No menu of our own (STANDARDS N2): the method's settings are WooCommerce's own Payments screen; the PO box is on the order screen, the column on the Orders list, the checkbox on the user profile, the column and bulk actions on the Users list. No dashboard widget, no admin-bar item, no notice outside these screens. Empty state of the Users column: blank; nothing loads asynchronously, so there are no loading states.
- **Component → flows map** (the roles are walked by hand in the sandbox for a PR that touches the component).

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Approval.php`, `src/Eligibility.php` | F1, F2, F6 | guest, customer (approved and not), shop manager |
| `src/Gateway.php` | F1, F2, F6 | guest, customer (approved and not), administrator |
| `src/PoNumber.php` | F2, F4 | customer, shop manager |
| `src/Checkout/ClassicCheckout.php`, `templates/checkout/po-field.php` | F1, F2 | guest, customer (approved and not) |
| `src/Checkout/BlockCheckout.php`, `assets/checkout-block.js` | F1, F2 | guest, customer (approved and not) |
| `src/OrderMeta.php` | F2, F4, F5 | customer, shop manager |
| `src/Admin/OrderScreen.php` | F4 | shop manager, administrator, customer (refused) |
| `src/Display.php`, `templates/order/po-number.php` | F3 | customer, another customer, shop manager |
| `src/Admin/UserScreens.php` | F6 | administrator, shop manager, customer (refused) |
| `src/Settings.php` | F1, F2, F6 | administrator, shop manager (refused) |
| `src/Privacy.php` | §13 | administrator |
| `src/Lifecycle.php` | §14 | administrator, network administrator |
| **v0.2** `src/Rest/RestFields.php` | F7 | API client that may edit orders, one that may only read orders, one with no rights, shop manager |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page that is not cart, checkout, order, or My Account order view (active vs inactive) | +0 queries, 0 bytes of our code (PR gate) | QUALITY.md §5 |
| Checkout page, any checkout | +1 query for the approval of the current user, only for a logged-in user; 0 for a guest; the settings come with WooCommerce's own option load | a test counting queries on checkout, with and without the plugin |
| Placing an order with this method | +2 queries beyond WooCommerce's own for the same order (the PO number write and the note) | a test on the checkout request |
| Orders list | +0 queries for the column on HPOS (meta read in WooCommerce's own order load); search adds one meta match | a test on the Orders list with 50 orders |
| Users list | +1 query for the approval column of the page's users (one batch, not one per row) | a test on the Users list with 50 users |
| Background work | none | |
| **v0.2** A REST orders request (F7) | +0 queries for reading (the meta comes with WooCommerce's own order load); +3 queries for a write that changes the number (the meta write and the note, which is a WordPress comment; comment counting is deferred around it, which saves the recount; measured, the note stays); no code of ours on a REST request that is not for orders | a test on the orders endpoints with 50 orders |

Time budgets are recorded in the nightly run and the release check, not a PR gate.

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside: the conflict set, WooCommerce's own payment methods, and a second plugin that also adds a pay-by-invoice method (both are listed side by side; ours never hides theirs). Page builders that restyle checkout, caching plugins (checkout pages are never cached by WooCommerce; the plugin sends no cached output of its own), and Performant PDF Invoices and Performant Customer Portal when installed (§8 F5; they need nothing from us to work).
- Multisite: supported, per site. Approval is stored per site (a user option), and who may approve is the §6 and §9 rule (`manage_woocommerce` plus `edit_user`, or on multisite `promote_user` for a member of this site); activating network-wide leaves each site's gateway settings and approvals separate (F1).
- Block editor, classic editor, shortcodes, widgets: not used. Classic checkout (the shortcode) and block checkout are both supported.
- WooCommerce: declares HPOS (`custom_order_tables`) and block checkout (`cart_checkout_blocks`) compatibility, and never reads orders from the posts table directly.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F1, Must never 1 | PHPUnit `EligibilityTest` | guest, unapproved, approved, role-approved and removed-approval cases give the right answer; multisite: approved on one site only |
| P1, F1, Must never 1 and 4 | PHPUnit `GatewayProcessPaymentTest` | `process_payment()` for a guest or an unapproved user returns the refusal and leaves no order on hold; for an approved user it succeeds |
| P1, F1 | Playwright `eligibility.spec` | as guest and as an unapproved customer the method is not in the list (classic and block); as an approved customer it is |
| P1, F1 | Playwright `forged-request.spec` | a hand-made classic post and a hand-made Store API request naming `perfpo_account`, as guest and as unapproved user, are refused and no order is created |
| F2 | PHPUnit `PoNumberTest` | required/optional, empty, spaces, 50 and 51 characters, line break, tags, trimming, Unicode |
| F2, P4, Must never 3 | PHPUnit `OrderStatusTest` | an all-virtual order ends on hold after placement and after WooCommerce's own status hooks run; the note text matches; stock is reduced |
| F2 | Playwright `classic-checkout.spec`, `block-checkout.spec` | an approved customer places an order with a number, and the order shows on hold with the number |
| F3, P2 | Playwright `display.spec` | the thank-you page, order page and emails show the number once; another customer cannot open it |
| F4, P2 | PHPUnit `OrderScreenTest` and Playwright `orders-list.spec` | the column, the search (whole and part), the edit with its note, and the 403 without the capability |
| F5, P3 | PHPUnit `PublicApiTest` | the function and the two filters behave as documented; a missing number gives an empty string |
| F6 | PHPUnit `SettingsTest`, `UserScreensTest` | defaults, capability checks, profile save, bulk approve and remove with counts |
| C8 | PHPUnit `DiagnosticsTest` | the section has its eleven fields in order; the counts are right; no terms text, PO number or name appears in it; registering it adds no query |
| Must never 2, 5 | PHPUnit `NoMoneyNoNetworkTest` | the plugin's code calls no payment completion, no refund and no HTTP function (a static scan and a run with the HTTP API blocked) |
| Must never 8 | budget test | the page-load budget of §10 |
| §13 | PHPUnit `PrivacyTest` | the exporter returns the number and approval; the eraser removes them |
| §14 | PHPUnit `LifecycleTest` | activation, upgrade, uninstall with and without orders |
| **v0.2** F7, Must never 4 and 7 | PHPUnit `RestFieldsTest` | the field is in the schema, a single order and the list; valid write, empty write (cleared with note), no field sent (untouched), 51 characters, line break, tags give the 400 and the F2 message without the number; read-only and no-rights users cannot write; the filtered value is returned; there is no query parameter of ours |
| **v0.2** F7, Must never 8, §10 | budget test | a REST orders list of 50 orders adds no query; a write that changes the number adds 3; a request to another REST namespace loads none of our REST code |
| **v0.2** F7 | Playwright `rest-orders.spec` | with an API key that may edit orders, a created order returns the number sent, an update changes it with its note visible on the order screen, and a bad number is refused |

Edge cases to test: a cart with a subscription or a product that WooCommerce says needs payment; an order total of 0; a coupon that makes the total 0; a customer who changes the payment method three times before ordering; a number with a leading or trailing space or emoji; the same number on two orders; a customer deleted after ordering; a refund of an on-hold order; a theme that hides the field (the server still requires the number when required); a second gateway chosen after a failed number; an admin-created order for an approved customer; a conflicting plugin that adds its own pay-by-invoice method; multisite with the plugin network-activated; HPOS on and off.

## 13. Privacy, security and outside connections

- **External requests:** none. The plugin makes no outbound request, loads nothing from another host, and its readme's "External services" section says so. Nothing is ever sent to us. No account with us, no card, no email address asked for.
- **Personal data stored:** a customer's approval (a flag on their user) and the PO number on an order. A PO number can name a person or a company's internal reference, so it is treated as order data. The approval and the number are exported by WooCommerce's exporters (the number inside the order's export; the approval with the user's). The eraser removes the approval when the user is erased, and removes the number from an order when WooCommerce's own order eraser anonymises that order (WooCommerce's retention settings decide which orders). An invoice that another plugin has already issued keeps its own copy as an accounting record; that is the invoice plugin's rule, not ours (§15 question 2). The privacy-policy text lists this.
- **Capability, nonce, sanitisation, escaping.** The approval and the PO edit require `manage_woocommerce` / `edit_shop_orders` and a nonce. The PO number is cleaned on input (trimmed, length and characters checked) and escaped on output in every template. The terms text is saved with `sanitize_textarea_field` and shown with `esc_html` and `nl2br( ... )` after escaping; no HTML. The number is never in a URL or a log line (Must never 7).
- **Server checks.** Every place that places an order with this method checks `Eligibility` first (§9, "Availability, in one place").

## 14. Install, upgrade, deactivate, uninstall

- **Install / activation:** checks the minimum versions and that WooCommerce is active; if not, a notice on the Plugins screen and a clean stop. The method is disabled and nobody is approved.
- **Upgrade:** `perfpo_db_version` compared on load; no migration is needed in v0.1. A later version adds a migration through CORE C12; settings and approvals are never reset.
- **Deactivate:** the method disappears from checkout; orders keep their number and stay on hold; nothing else is changed. An on-hold order stays visible and payable by staff as for any order.
- **Uninstall:** removes the gateway settings, every approval and the version option. It does **not** remove the PO number from orders (accounting records) unless "Also remove purchase order numbers from orders" is ticked on the gateway settings screen before uninstall; if ticked, the numbers are removed in batches of 200 orders.

## 15. Open questions

1. **The block checkout's PO field.** Resolved (#15): a payment method registered with `AbstractPaymentMethodType` renders the field from its own script and sends it in `payment_data`; a refusal is thrown as the Store API's `RouteException` (there is no `PaymentException` class), which the checkout block shows in its payment area. The additional checkout fields fallback is not needed.
2. **How an issued invoice treats erasure.** Which copy of the PO number an invoice plugin keeps after WooCommerce erases an order. Resolved by the developer reading Performant PDF Invoices' spec once it exists; until then §13 states only our side.
3. **Search on both order storages.** Confirm the search filter names for HPOS and classic orders in the two supported WooCommerce versions. Resolved by the developer.
4. **Performant PDF Invoices' reading of the number.** The key, the function and the filter are fixed in §8 F5; whether that plugin reads them is that plugin's spec. Resolved by whoever specs it.
5. **v0.2: The REST hooks.** Which filters and schema hook add a field to the orders endpoints and read it on create and update, for both order storages in the two supported WooCommerce versions. Resolved by the developer in the first F7 PR, as for question 3.
   Resolved (#77, read half; schema filter corrected in #83): the schema takes the field through `register_rest_field( 'shop_order', ... )` (the controllers end `get_item_schema()` with `add_additional_fields_schema()`, which also applies `woocommerce_rest_shop_order_schema`, named from the schema title; we do not use that filter), on `rest_api_init`. The value is added by `woocommerce_rest_prepare_shop_order_object` (fired by `prepare_object_for_response()` with the order object, for HPOS and posts storage alike), so the order is not loaded again. Resolved (#78, write half): `woocommerce_rest_pre_insert_shop_order_object` (filter, `$order, $request, $creating`) fires at the end of `prepare_object_for_database()`, and `save_object()` returns a `WP_Error` from it before `save()`, so a bad number changes nothing and a create makes no order. `woocommerce_rest_insert_shop_order_object` (action, `$order, $request, $creating`) fires after the save in `create_item()` and `update_item()`, with the order id, for both storages.
   Resolved (#83, both releases read from source; #93, the `oldest-supported` entry read too): the two supported WooCommerce releases are 11.4.1 (current, the `most-common` setup) and 11.3.2 (the one before it, the oldest supported). The `oldest-supported` entry of `.github/workflows/ci.yml` pins WooCommerce 10.7.1 (`woocommerce.10.7.1.zip`), read from its source in the dev stack (`wp plugin get woocommerce --field=version` returns 10.7.1). The same hooks are in all three, at these lines (file under `includes/rest-api/Controllers/`):
   - `woocommerce_rest_prepare_shop_order_object`: applied in `prepare_object_for_response()`, `Version2/class-wc-rest-orders-v2-controller.php` 561 (11.4.1), 551 (11.3.2) and 548 (10.7.1); the V3 orders controller inherits it.
   - `add_additional_fields_schema()`: `Version2/class-wc-rest-orders-v2-controller.php` 2176 (11.4.1), 2140 (11.3.2) and 2048 (10.7.1), called from `get_item_schema()`, which `Version3/class-wc-rest-orders-controller.php` 388-389 (11.4.1), 380-381 (11.3.2) and 383-384 (10.7.1, the function and its `parent::get_item_schema()` call) extends with `parent::get_item_schema()`. The schema title is `shop_order` (`'title' => $this->post_type`, V2 line 1250 in 11.4.1 and 1139 in 10.7.1).
   - `woocommerce_rest_pre_insert_shop_order_object`: `Version3/class-wc-rest-orders-controller.php` 185 (11.4.1), 177 (11.3.2) and 180 (10.7.1), in `prepare_object_for_database()`.
   - `woocommerce_rest_insert_shop_order_object`: `Version3/class-wc-rest-crud-controller.php` 221 (create) and 268 (update), in all three releases.
   The test suite's `RestFieldsTest` and `RestBudgetTest` pass on both releases (the full PHPUnit suite on single site, multisite and posts storage, with WooCommerce present).
6. **v0.2: A required number on staff edits through the API.** F4 applies the F2 rules; with the field set to required, an API update that clears the number on an order placed with another method would be refused the same way as the screen. Whether staff may clear it in either place is a question for the first users; F7 follows F4 until then.

## 16. Sources

Read on 2026-12-25:
- [Invoice Payment Gateway for WooCommerce](https://wordpress.org/plugins/wc-invoice-gateway/) (page and API: 2,000+ installs, 11 ratings at 100%, version 2.0.3, updated 2026-05-20, requires WordPress 6.9; text on statuses, roles, block checkout, HPOS, no invoices)
- [GazChap's WooCommerce Purchase Order Payment Gateway](https://wordpress.org/plugins/gazchaps-woocommerce-purchase-order-payment-gateway/) (page and API: 200+ installs, 3 ratings at 100%, version 3.2, updated 2026-05-21; text on PO number, address, emails, REST API, editing, no invoices)
- [Invoice Payment Gateway for WooCommerce (second)](https://wordpress.org/plugins/invoice-payment-gateway-for-woocommerce/) (100+ installs, 4 ratings, updated 2026-07-16, per the research's API search; not read further)
- The plugin API: `https://api.wordpress.org/plugins/info/1.0/<slug>.json`
- Factory `research/performant-purchase-orders.md`, `STANDARDS.md`, `CORE.md`, `NAMING.md`
