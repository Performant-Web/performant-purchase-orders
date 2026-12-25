<?php
/**
 * Must-use loader for po-lab.php (test-only). Copied into wp-content/mu-plugins by tests/e2e/utils/lab.ts.
 *
 * @package Performant\PurchaseOrders
 */

if ( defined( 'WP_PLUGIN_DIR' ) ) {
	require WP_PLUGIN_DIR . '/performant-purchase-orders/tests/fixtures/po-lab/po-lab.php';
}
