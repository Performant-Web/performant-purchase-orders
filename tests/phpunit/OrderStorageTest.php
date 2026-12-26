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
		$expect_hpos = 'posts' !== getenv( 'PERFPO_ORDER_STORAGE' );
		$this->assertSame( $expect_hpos, OrderUtil::custom_orders_table_usage_is_enabled() );
	}

	public function test_the_switch_wins_over_the_stored_option() {
		$expect_hpos = 'posts' !== getenv( 'PERFPO_ORDER_STORAGE' );
		// The opposite of what this pass expects, so only the bootstrap's pre_option filters can make it pass.
		update_option( 'woocommerce_custom_orders_table_enabled', $expect_hpos ? 'no' : 'yes' );
		$this->assertSame( $expect_hpos, OrderUtil::custom_orders_table_usage_is_enabled() );
	}

	public function test_po_number_reads_back_on_the_active_storage() {
		$order = wc_create_order();
		$order->update_meta_data( '_perfpo_po_number', 'PO-77' );
		$order->save();
		$this->assertSame( 'PO-77', perfpo_get_po_number( $order->get_id() ) );
	}
}
