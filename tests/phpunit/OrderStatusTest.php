<?php
/**
 * Orders placed on account stay on hold; stock is reduced once (SPEC F2, §9 Order status, Must never 3).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use WP_UnitTestCase;

require_once __DIR__ . '/GatewayFixtures.php';

/**
 * Covers the order status and stock after Gateway::process_payment().
 */
class OrderStatusTest extends WP_UnitTestCase {

	use GatewayFixtures;

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
		$this->settings( array( 'po_field' => 'optional' ) );
	}

	public function tear_down() {
		$this->gateway_tear_down();
		parent::tear_down();
	}

	private function place( \WC_Product $product, int $quantity = 1 ): int {
		$user = $this->flagged_customer();
		wp_set_current_user( $user );
		$order  = $this->order_for( $user, $product, $quantity );
		$result = $this->gateway()->process_payment( $order->get_id() );
		$this->assertSame( 'success', $result['result'] );
		return $order->get_id();
	}

	public function test_an_all_virtual_order_stays_on_hold() {
		$id = $this->place( $this->product( '10.00', null, true ) );
		$this->assertSame( 'on-hold', wc_get_order( $id )->get_status() );

		$order = wc_get_order( $id );
		// WooCommerce's own hooks, fired again as its checkout and status change do.
		do_action( 'woocommerce_order_status_on-hold', $id, $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound, WordPress.NamingConventions.ValidHookName.UseUnderscores
		do_action( 'woocommerce_checkout_order_processed', $id, array(), $order ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

		$this->assertSame( 'on-hold', wc_get_order( $id )->get_status() );
	}

	public function test_stock_is_reduced_once() {
		$product = $this->product( '25.00', 100 );
		$id      = $this->place( $product, 2 );
		$this->assertSame( 98, wc_get_product( $product->get_id() )->get_stock_quantity() );

		wc_maybe_reduce_stock_levels( $id );
		$this->assertSame( 98, wc_get_product( $product->get_id() )->get_stock_quantity() );
	}

	public function test_a_total_of_zero_ends_on_hold() {
		$id = $this->place( $this->product( '0.00' ) );
		$this->assertSame( '0.00', wc_get_order( $id )->get_total() );
		$this->assertSame( 'on-hold', wc_get_order( $id )->get_status() );
	}
}
