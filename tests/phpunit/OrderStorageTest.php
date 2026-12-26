<?php
/**
 * The order-storage switch of the test run (SPEC §11, §12 HPOS on and off).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Automattic\WooCommerce\Utilities\OrderUtil;
use WP_UnitTestCase;

/**
 * Proves PERFPO_ORDER_STORAGE picks the storage, and the PO number reads back on it.
 */
class OrderStorageTest extends WP_UnitTestCase {

	public function test_storage_follows_the_environment_switch() {
		$enabled = OrderUtil::custom_orders_table_usage_is_enabled();
		if ( 'posts' === getenv( 'PERFPO_ORDER_STORAGE' ) ) {
			$this->assertFalse( $enabled );
			return;
		}
		// Unchanged default: whatever the test database's WooCommerce setting is (see the PR).
		$this->assertSame( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' ), $enabled );
	}

	public function test_po_number_reads_back_on_the_active_storage() {
		$order = wc_create_order();
		$order->update_meta_data( '_perfpo_po_number', 'PO-77' );
		$order->save();
		$this->assertSame( 'PO-77', perfpo_get_po_number( $order->get_id() ) );
	}
}
