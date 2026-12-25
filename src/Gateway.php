<?php
/**
 * The Pay on account payment method: availability, settings and placing the order on hold (SPEC F1, F2, F6, §9).
 *
 * Loaded by the autoloader only when WooCommerce builds its gateway list, so other pages never load it (Must never 8).
 * It never takes, captures or refunds money, never sets a status but on hold, never logs and never calls out
 * (Must never 2, 3, 5, 7).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

use InvalidArgumentException;
use WC_Order;

/**
 * The WC_Payment_Gateway subclass.
 */
class Gateway extends \WC_Payment_Gateway {

	/**
	 * The gateway id; WooCommerce derives the settings option name from it.
	 */
	const ID = 'perfpo_account';

	/**
	 * Set up the method and its settings.
	 */
	public function __construct() {
		$this->id                 = self::ID;
		$this->method_title       = __( 'Pay on account', 'performant-purchase-orders' );
		$this->method_description = __( 'Let customers you approve order on account with a purchase order number. Orders are put on hold until you have been paid.', 'performant-purchase-orders' );
		$this->has_fields         = true;
		$this->supports           = array( 'products' );
		$this->form_fields        = Settings::form_fields();

		$this->init_settings();

		$this->title       = Settings::title();
		$this->description = '';

		// WooCommerce's own save, behind its manage_woocommerce check; its bool return is ignored by do_action().
		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) ); // @phpstan-ignore-line
	}

	/**
	 * The terms and the PO number field on the classic checkout and Pay for order (F2, F3).
	 *
	 * @return void
	 */
	public function payment_fields() {
		Checkout\ClassicCheckout::render();
	}

	/**
	 * The refusal shown when someone not approved tries to pay on account (F1, exact text).
	 *
	 * @return string
	 */
	public static function not_available_message(): string {
		return __( 'Pay on account is not available for your account.', 'performant-purchase-orders' );
	}

	/**
	 * Whether the method is offered: enabled (parent) and the current user is allowed (§9, one place).
	 *
	 * @return bool
	 */
	public function is_available() {
		return parent::is_available() && Eligibility::allowed();
	}

	/**
	 * The second guard on woocommerce_available_payment_gateways: removes the method for anyone not allowed.
	 *
	 * @param mixed $gateways The gateways WooCommerce will offer; another plugin's filter may have broken the array.
	 * @return mixed
	 */
	public static function filter_available( $gateways ) {
		if ( is_array( $gateways ) && isset( $gateways[ self::ID ] ) && ! Eligibility::allowed() ) {
			unset( $gateways[ self::ID ] );
		}
		return $gateways;
	}

	/**
	 * WooCommerce's save calls this for the terms field. A text that is too long is refused and the earlier one kept.
	 *
	 * @param string $key   The field key.
	 * @param mixed  $value The posted value.
	 * @return string
	 */
	public function validate_terms_field( $key, $value ) {
		try {
			return Settings::validate_terms( (string) $value );
		} catch ( InvalidArgumentException $e ) {
			if ( class_exists( \WC_Admin_Settings::class ) ) {
				\WC_Admin_Settings::add_error( $e->getMessage() );
			} else {
				$this->add_error( $e->getMessage() );
			}
			return Settings::terms();
		}
	}

	/**
	 * Place the order on account: recheck who is paying and the number, then on hold with the note (F2, §9).
	 * Nothing on the order changes before both checks pass.
	 *
	 * @param int $order_id The order.
	 * @return array<string, string>
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ! Eligibility::allowed() ) {
			wc_add_notice( self::not_available_message(), 'error' );
			return array( 'result' => 'failure' );
		}

		// The nonce is checked by WooCommerce's checkout, Store API or Pay for order handler before it calls us.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PoNumber::validate() cleans and refuses.
		$number = PoNumber::validate( wp_unslash( $_POST['perfpo_po_number'] ?? '' ), Settings::po_required() );
		if ( is_wp_error( $number ) ) {
			wc_add_notice( $number->get_error_message(), 'error' );
			return array( 'result' => 'failure' );
		}

		OrderMeta::set( $order, $number );
		$order->update_status( 'on-hold', OrderMeta::placed_note( $number ) );

		// Guarded by the order's stock-reduced flag, so stock is reduced exactly once.
		wc_maybe_reduce_stock_levels( $order->get_id() );

		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}

		/**
		 * Fires after an order is placed with Pay on account.
		 *
		 * @param WC_Order $order  The order, now on hold.
		 * @param string   $number The PO number, or an empty string.
		 */
		do_action( 'perfpo_order_placed', $order, $number );

		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}
}
