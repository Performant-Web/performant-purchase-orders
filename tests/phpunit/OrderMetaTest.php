<?php
/**
 * The PO number on the order and its notes (SPEC F2, F4, §9 OrderMeta).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\OrderMeta;
use WP_UnitTestCase;

/**
 * Covers OrderMeta: storage, the placed note and the staff change.
 */
class OrderMetaTest extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_actions( 'perfpo_po_number_saved' );
		parent::tear_down();
	}

	private function notes( $order ): array {
		return wc_get_order_notes( array( 'order_id' => $order->get_id() ) );
	}

	public function test_set_then_save_stores_and_reloads() {
		$order = wc_create_order();
		OrderMeta::set( $order, 'PO-1' );
		$order->save();
		$this->assertSame( 'PO-1', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( 'PO-1', wc_get_order( $order->get_id() )->get_meta( '_perfpo_po_number' ) );
	}

	public function test_set_empty_removes_the_key() {
		$order = wc_create_order();
		OrderMeta::set( $order, 'PO-1' );
		$order->save();
		OrderMeta::set( $order, '' );
		$order->save();
		$reloaded = wc_get_order( $order->get_id() );
		$this->assertSame( '', OrderMeta::get( $reloaded ) );
		$this->assertFalse( $reloaded->meta_exists( '_perfpo_po_number' ) );
	}

	public function test_get_without_a_number_is_empty() {
		$this->assertSame( '', OrderMeta::get( wc_create_order() ) );
	}

	public function test_placed_note_texts() {
		$this->assertSame( 'Pay on account. Purchase order number: PO-7. Awaiting payment.', OrderMeta::placed_note( 'PO-7' ) );
		$this->assertSame( 'Pay on account. Awaiting payment.', OrderMeta::placed_note( '' ) );
	}

	public function test_change_saves_notes_and_fires_once() {
		$order = wc_create_order();
		OrderMeta::set( $order, 'A' );
		$order->save();

		$calls = array();
		add_action(
			'perfpo_po_number_saved',
			function ( $o, $old, $new_number ) use ( &$calls ) {
				$calls[] = array( $o->get_id(), $old, $new_number );
			},
			10,
			3
		);

		$this->assertTrue( OrderMeta::change( $order, 'B' ) );
		$this->assertSame( 'B', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( array( array( $order->get_id(), 'A', 'B' ) ), $calls );
		$notes = $this->notes( $order );
		$this->assertCount( 1, $notes );
		$this->assertSame( 'PO number changed from A to B.', $notes[0]->content );
		$this->assertFalse( $notes[0]->customer_note );
	}

	public function test_change_to_the_same_value_does_nothing() {
		$order = wc_create_order();
		OrderMeta::set( $order, 'A' );
		$order->save();
		$fired = 0;
		add_action(
			'perfpo_po_number_saved',
			function () use ( &$fired ) {
				++$fired;
			}
		);
		$this->assertFalse( OrderMeta::change( $order, 'A' ) );
		$this->assertSame( 0, $fired );
		$this->assertCount( 0, $this->notes( $order ) );
	}

	public function test_change_from_nothing_says_none() {
		$order = wc_create_order();
		OrderMeta::change( $order, 'B' );
		$notes = $this->notes( $order );
		$this->assertSame( 'PO number changed from none to B.', $notes[0]->content );
	}
}
