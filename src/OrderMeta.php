<?php
/**
 * Reads and writes the PO number on an order and words its order notes (SPEC F2, F4, F5, §9 OrderMeta).
 *
 * Everything goes through WC_Order CRUD, so HPOS and classic storage both work (SPEC §11).
 * Nothing here logs: the number never reaches a log or a URL (Must never 7).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

use WC_Order;

/**
 * The PO number stored on an order, and the notes that record it.
 */
final class OrderMeta {

	/**
	 * The documented order meta key.
	 */
	const KEY = '_perfpo_po_number';

	/**
	 * The stored number, or an empty string.
	 *
	 * @param WC_Order $order The order.
	 * @return string
	 */
	public static function get( WC_Order $order ): string {
		return (string) $order->get_meta( self::KEY, true );
	}

	/**
	 * Sets the number on the order object, or removes it when empty. Does not save: the caller's next save persists it.
	 *
	 * @param WC_Order $order  The order.
	 * @param string   $number The number, already validated by PoNumber.
	 * @return void
	 */
	public static function set( WC_Order $order, string $number ): void {
		if ( '' === $number ) {
			$order->delete_meta_data( self::KEY );
			return;
		}
		$order->update_meta_data( self::KEY, $number );
	}

	/**
	 * The note added when an order is placed (F2).
	 *
	 * @param string $number The number, or empty when the order has none.
	 * @return string
	 */
	public static function placed_note( string $number ): string {
		if ( '' === $number ) {
			return __( 'Pay on account. Awaiting payment.', 'performant-purchase-orders' );
		}
		/* translators: %s: the purchase order number. */
		return sprintf( __( 'Pay on account. Purchase order number: %s. Awaiting payment.', 'performant-purchase-orders' ), $number );
	}

	/**
	 * Changes the number on an existing order (F4): saves, adds a private note and fires perfpo_po_number_saved.
	 *
	 * @param WC_Order $order The order.
	 * @param string   $new_number The new number, already validated by PoNumber.
	 * @return bool True when the number changed.
	 */
	public static function change( WC_Order $order, string $new_number ): bool {
		$old = self::get( $order );
		if ( $old === $new_number ) {
			return false;
		}

		self::set( $order, $new_number );
		$order->save();
		self::record_change( $order, $old, $new_number );
		return true;
	}

	/**
	 * After a changed number is saved: adds the private note and fires perfpo_po_number_saved. Does not save.
	 *
	 * @param WC_Order $order      The order.
	 * @param string   $old        The previous number, or an empty string.
	 * @param string   $new_number The new number, or an empty string.
	 * @return void
	 */
	public static function record_change( WC_Order $order, string $old, string $new_number ): void {
		if ( $old === $new_number ) {
			return;
		}
		// The note is a comment; counting comments once per note costs a COUNT and an UPDATE we can skip (SPEC §10).
		wp_defer_comment_counting( true );
		$none = __( 'none', 'performant-purchase-orders' );
		$order->add_order_note(
			/* translators: 1: the old purchase order number, or "none". 2: the new one, or "none". */
			sprintf( __( 'PO number changed from %1$s to %2$s.', 'performant-purchase-orders' ), '' === $old ? $none : $old, '' === $new_number ? $none : $new_number ),
			0,
			true
		);
		wp_defer_comment_counting( false );

		/**
		 * Fires after staff change an order's PO number.
		 *
		 * @param WC_Order $order The order.
		 * @param string   $old        The previous number, or an empty string.
		 * @param string   $new_number The new number, or an empty string.
		 */
		do_action( 'perfpo_po_number_saved', $order, $old, $new_number );
	}
}
