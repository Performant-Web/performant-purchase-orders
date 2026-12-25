<?php
/**
 * The few WooCommerce members PHPStan needs to know about. Not loaded at runtime.
 *
 * @package Performant\PurchaseOrders
 */

// phpcs:disable

class WC_Order {
	/** @return int */
	public function get_id() {}
	/** @return mixed */
	public function get_meta( $key = '', $single = true ) {}
	/** @return string */
	public function get_payment_method() {}
	public function update_meta_data( $key, $value ) {}
	public function delete_meta_data( $key ) {}
	public function save() {}
	public function add_order_note( $note, $is_customer_note = 0, $added_by_user = false ) {}
	/** @return bool */
	public function update_status( $new_status, $note = '', $manual = false ) {}
}

abstract class WC_Settings_API {
	/** @var string */
	public $id = '';
	/** @var array<string, mixed> */
	public $form_fields = array();
	public function init_settings() {}
	/** @return bool */
	public function process_admin_options() {}
	/** @param string $error */
	public function add_error( $error ) {}
}

abstract class WC_Payment_Gateway extends WC_Settings_API {
	/** @var string */
	public $title = '';
	/** @var string */
	public $description = '';
	/** @var string */
	public $method_title = '';
	/** @var string */
	public $method_description = '';
	/** @var bool */
	public $has_fields = false;
	/** @var string[] */
	public $supports = array();
	/** @return bool */
	public function is_available() {}
	/** @return string */
	public function get_return_url( $order = null ) {}
}

class WC_Admin_Settings {
	/** @param string $text */
	public static function add_error( $text ) {}
}

class WC_Cart {
	public function empty_cart( $clear_persistent_cart = true ) {}
}

class WooCommerce {
	/** @var WC_Cart|null */
	public $cart;
}

/** @return WooCommerce */
function WC() {}

/** @return WC_Order|false */
function wc_get_order( $the_order = false ) {}

/** @return void */
function wc_get_template( $template_name, $args = array(), $template_path = '', $default_path = '' ) {}

function wc_add_notice( $message, $notice_type = 'success', $data = array() ) {}

function wc_maybe_reduce_stock_levels( $order_id ) {}

class WC_Admin_Meta_Boxes {
	/** @return void */
	public static function add_error( $text ) {}
}

function wc_get_container() {}

function wc_get_page_screen_id( $type ) {}
