<?php
/**
 * The public function perfpo_get_po_number() (SPEC F5, §9 public API, §12 PublicApiTest).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use WP_UnitTestCase;

/**
 * Covers perfpo_get_po_number().
 */
class PublicApiTest extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_filters( 'perfpo_order_po_number' );
		parent::tear_down();
	}

	private function order_with( string $number ) {
		$order = wc_create_order();
		$order->update_meta_data( '_perfpo_po_number', $number );
		$order->save();
		return $order;
	}

	public function test_returns_the_number_for_an_object_and_an_id() {
		$order = $this->order_with( 'PO-9' );
		$this->assertSame( 'PO-9', perfpo_get_po_number( $order ) );
		$this->assertSame( 'PO-9', perfpo_get_po_number( $order->get_id() ) );
	}

	public function test_empty_without_a_number() {
		$this->assertSame( '', perfpo_get_po_number( wc_create_order() ) );
	}

	public function test_unknown_order_and_null_return_empty_without_the_filter() {
		$ran = 0;
		add_filter(
			'perfpo_order_po_number',
			function ( $v ) use ( &$ran ) {
				++$ran;
				return $v;
			}
		);
		$this->assertSame( '', perfpo_get_po_number( 999999 ) );
		$this->assertSame( '', perfpo_get_po_number( null ) );
		$this->assertSame( 0, $ran );
	}

	public function test_filter_changes_the_value_and_receives_the_order() {
		$order    = $this->order_with( 'PO-9' );
		$received = null;
		add_filter(
			'perfpo_order_po_number',
			function ( $v, $o ) use ( &$received ) {
				$received = $o;
				return $v . '-X';
			},
			10,
			2
		);
		$this->assertSame( 'PO-9-X', perfpo_get_po_number( $order ) );
		$this->assertSame( $order->get_id(), $received->get_id() );
	}

	public function test_meta_matches_and_nothing_is_logged() {
		$order  = $this->order_with( 'PO-9' );
		$logged = 0;
		$prev   = ini_set( 'error_log', '' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		add_action(
			'doing_it_wrong_run',
			function () use ( &$logged ) {
				++$logged;
			}
		);
		$this->assertSame( $order->get_meta( '_perfpo_po_number' ), perfpo_get_po_number( $order ) );
		$this->assertSame( 0, $logged );
		ini_set( 'error_log', (string) $prev ); // phpcs:ignore WordPress.PHP.IniSet.Risky
	}
}
