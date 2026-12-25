<?php
/**
 * The plugin's one public function (SPEC F5, §9 public API).
 *
 * @package Performant\PurchaseOrders
 */

use Performant\PurchaseOrders\OrderMeta;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'perfpo_get_po_number' ) ) {
	/**
	 * The purchase order number on an order, or an empty string.
	 *
	 * @param WC_Order|int $order The order or its id.
	 * @return string
	 */
	function perfpo_get_po_number( $order ): string {
		if ( is_int( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order );
		}
		if ( ! $order instanceof WC_Order ) {
			return '';
		}

		/**
		 * Filters the PO number returned by perfpo_get_po_number().
		 *
		 * @param string   $number The stored number, or an empty string.
		 * @param WC_Order $order  The order.
		 */
		return (string) apply_filters( 'perfpo_order_po_number', OrderMeta::get( $order ), $order );
	}
}
