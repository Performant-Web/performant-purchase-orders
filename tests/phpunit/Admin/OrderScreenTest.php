<?php
/**
 * The PO number box on the order screen and its save (SPEC F4, §9 OrderScreen).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests\Admin;

use Performant\PurchaseOrders\Admin\OrderScreen;
use Performant\PurchaseOrders\OrderMeta;
use WC_Admin_Meta_Boxes;
use WC_Order;
use WP_UnitTestCase;

/**
 * Covers Admin\OrderScreen.
 */
class OrderScreenTest extends WP_UnitTestCase {

	public function tear_down() {
		unset( $_POST['perfpo_po_nonce'], $_POST['perfpo_po_number'] );
		parent::tear_down();
	}

	private function order( string $number = '', string $method = 'cheque' ): WC_Order {
		$order = new WC_Order();
		$order->set_payment_method( $method );
		OrderMeta::set( $order, $number );
		$order->save();
		return $order;
	}

	private function as_role( string $role ): void {
		// Other tests may have changed the role's capabilities; WooCommerce gives shop managers this one.
		if ( 'shop_manager' === $role ) {
			get_role( 'shop_manager' )->add_cap( 'edit_shop_orders' );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function submit( WC_Order $order, string $number, ?string $nonce = null ): void {
		$_POST['perfpo_po_nonce']  = $nonce ?? wp_create_nonce( 'perfpo_edit_po_' . $order->get_id() );
		$_POST['perfpo_po_number'] = addslashes( $number );
		OrderScreen::save( $order->get_id(), $order );
	}

	private function notes( WC_Order $order ): string {
		return implode( '|', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order->get_id() ) ), 'content' ) );
	}

	public function test_manager_changes_the_number_and_a_note_is_added() {
		$this->as_role( 'shop_manager' );
		$order = $this->order( 'PO-1' );
		$this->submit( $order, 'PO-2' );
		$this->assertSame( 'PO-2', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
		$this->assertStringContainsString( 'PO number changed from PO-1 to PO-2.', $this->notes( $order ) );
	}

	public function test_same_number_adds_no_note() {
		$this->as_role( 'shop_manager' );
		$order = $this->order( 'PO-1' );
		$this->submit( $order, 'PO-1' );
		$this->assertStringNotContainsString( 'PO number changed', $this->notes( $order ) );
	}

	public function test_empty_removes_the_number() {
		$this->as_role( 'shop_manager' );
		$order = $this->order( 'PO-1' );
		$this->submit( $order, '' );
		$fresh = wc_get_order( $order->get_id() );
		$this->assertSame( '', OrderMeta::get( $fresh ) );
		$this->assertFalse( $fresh->meta_exists( OrderMeta::KEY ) );
		$this->assertStringContainsString( 'PO number changed from PO-1 to none.', $this->notes( $order ) );
	}

	public function test_customer_is_refused_with_403() {
		$this->as_role( 'customer' );
		$order = $this->order( 'PO-1' );
		$this->expectException( \WPDieException::class );
		try {
			$this->submit( $order, 'PO-2' );
		} finally {
			$this->assertSame( 'PO-1', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
		}
	}

	public function test_bad_nonce_is_refused_with_403() {
		$this->as_role( 'shop_manager' );
		$order  = $this->order( 'PO-1' );
		$status = 0;
		add_filter(
			'wp_die_handler',
			static function () use ( &$status ) {
				return static function ( $message, $title, $args ) use ( &$status ) {
					$status = $args['response'] ?? 0;
					throw new \WPDieException( 'refused' );
				};
			}
		);
		try {
			$this->submit( $order, 'PO-2', 'bad' );
			$this->fail( 'Expected a refusal.' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 403, $status );
		}
		$this->assertSame( 'PO-1', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
	}

	public function test_too_long_number_adds_error_and_keeps_old() {
		$this->as_role( 'shop_manager' );
		$order = $this->order( 'PO-1' );
		$this->submit( $order, str_repeat( 'A', 51 ) );
		$this->assertSame( 'PO-1', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
		$this->assertContains(
			'The purchase order number is too long or has characters that are not allowed.',
			WC_Admin_Meta_Boxes::$meta_box_errors
		);
	}

	public function test_box_renders_escaped_number_and_nonce() {
		$order = $this->order( 'PO & 7', 'cheque' );
		ob_start();
		OrderScreen::render( $order );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'value="PO &amp; 7"', $html );
		$this->assertStringContainsString( 'name="perfpo_po_nonce"', $html );
		$this->assertStringContainsString( 'name="perfpo_po_number"', $html );
	}

	public function test_column_comes_right_after_status() {
		OrderScreen::register(); // Plugin::boot() does this only in the admin.
		$in = array(
			'cb'           => '',
			'order_number' => 'Order',
			'order_status' => 'Status',
			'order_total'  => 'Total',
		);
		$this->assertSame(
			array( 'cb', 'order_number', 'order_status', 'perfpo_po_number', 'order_total' ),
			array_keys( OrderScreen::add_column( $in ) )
		);
		$this->assertSame( 'PO number', OrderScreen::add_column( $in )['perfpo_po_number'] );
		$this->assertTrue( has_filter( 'manage_woocommerce_page_wc-orders_columns' ) !== false );
		$this->assertTrue( has_filter( 'manage_edit-shop_order_columns' ) !== false );
	}

	public function test_cell_prints_escaped_number_or_nothing() {
		ob_start();
		OrderScreen::print_cell( 'perfpo_po_number', $this->order( 'PO & 7' ) );
		$this->assertSame( 'PO &amp; 7', ob_get_clean() );
		ob_start();
		OrderScreen::print_cell( 'perfpo_po_number', $this->order() );
		OrderScreen::print_cell( 'other', $this->order( 'PO-1' ) );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_search_finds_by_whole_or_part_of_the_number() {
		OrderScreen::register(); // Plugin::boot() does this only in the admin.
		$hit  = $this->order( 'PO-5520' );
		$miss = $this->order( 'PO-9' );
		$hpos = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$ids  = static fn( string $term ): array => array_map(
			'intval',
			$hpos
				? (array) wc_get_orders(
					array(
						's'      => $term,
						'return' => 'ids',
						'limit'  => -1,
					)
				)
				: (array) wc_order_search( $term )
		);
		$this->assertContains( $hit->get_id(), $ids( 'PO-5520' ) );
		$this->assertContains( $hit->get_id(), $ids( '5520' ) );
		$this->assertNotContains( $miss->get_id(), $ids( '5520' ) );
		$this->assertSame( array(), $ids( 'ZZ-404' ) );
	}

	public function test_column_adds_no_queries_for_50_loaded_orders() {
		global $wpdb;
		for ( $i = 0; $i < 50; $i++ ) {
			$this->order( 'PO-' . $i );
		}
		$orders = wc_get_orders( array( 'limit' => 50 ) );
		$before = $wpdb->num_queries;
		ob_start();
		foreach ( $orders as $order ) {
			OrderScreen::print_cell( 'perfpo_po_number', $order );
		}
		ob_end_clean();
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}
}
