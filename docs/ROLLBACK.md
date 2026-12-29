# Rolling back Performant Purchase Orders

This plugin has one release so far, 0.1.0. There is no earlier zip to go back to. To stop using the plugin, deactivate it. To remove it, delete it (uninstall). Both are described below. Each claim here is checked against the code it names.

## Deactivating

Deactivating stops the plugin's code from running on your site. Nothing is deleted.

- **Stops:** Pay on account disappears from checkout (classic and block), for everyone. The purchase order number field, the terms text, the number on the order-received page, in My Account and in the emails, the Purchase order box on the order screen, the Orders list column and search, the REST API field and the public function `perfpo_get_po_number()` all stop. Invoice plugins that check for the function find it missing and should carry on without the number. The plugin has no deactivation hook and no scheduled events, so there is nothing else to undo.
- **Stays as it is:** every order keeps its purchase order number and its status. An order placed with Pay on account stays on hold, and staff can still finish it as for any on-hold order. The gateway settings, the approvals and the data version stay in the database, so reactivating restores the method as it was.

## What the plugin stores

Everything the plugin writes, and where:

| What | Where | Removed on uninstall? |
| --- | --- | --- |
| Gateway settings: enabled, title, terms, PO field, approved roles, remove-numbers-on-uninstall | option `woocommerce_perfpo_account_settings` | Yes |
| Schema version | option `perfpo_db_version` | Yes |
| A customer's approval, one per site | user meta `{site prefix}perfpo_approved` (value `1`) | Yes, on every site of a network |
| An order's PO number | order meta `_perfpo_po_number`: in `wc_orders_meta` with HPOS, and in `postmeta` for classic storage | Only if "Also remove purchase order numbers from orders" was ticked before deleting the plugin |
| The Users-list bulk result notice | transient `perfpo_bulk_{user id}`, 5 minutes, per site on multisite (`src/Admin/UserScreens.php`) | No. It expires by itself after 5 minutes; uninstall does not delete it |
| Order notes such as "Pay on account. Purchase order number: …" and "PO number changed from … to …" | WooCommerce order notes (comments on the order) | No. The plugin does not delete notes. |

There are no custom tables, no scheduled events, no log files and no outside requests. The one transient is the short-lived bulk result above.

## Deleting (uninstall)

Deleting the plugin runs `uninstall.php`, which removes the settings, every approval and the schema version, on every site of a network.

PO numbers stay on orders, because orders are the store's accounting records. To remove them too, tick **Also remove purchase order numbers from orders when the plugin is deleted** in WooCommerce → Settings → Payments → Pay on account, then delete the plugin. Each site of a network decides for its own orders. The numbers are removed in batches of 200.

Order notes stay on the orders after uninstall, as WooCommerce's history.

## Before you roll back

- Once the approvals are removed by uninstall, customers who were approved can no longer pay on account. Reinstalling starts with no one approved, as on a new install.
- If you need the numbers for your records, export the orders (WooCommerce's order export includes the number) before you delete the plugin.
