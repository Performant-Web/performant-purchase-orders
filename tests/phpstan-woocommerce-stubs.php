<?php
/**
 * The few WooCommerce members PHPStan needs to know about. Not loaded at runtime.
 *
 * @package Performant\PurchaseOrders
 */

// phpcs:disable

class WC_Order {
	/** @return mixed */
	public function get_meta( $key = '', $single = true ) {}
	public function update_meta_data( $key, $value ) {}
	public function delete_meta_data( $key ) {}
	public function save() {}
	public function add_order_note( $note, $is_customer_note = 0, $added_by_user = false ) {}
}
