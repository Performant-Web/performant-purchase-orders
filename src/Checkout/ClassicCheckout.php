<?php
/**
 * The PO number field and terms on the classic checkout and Pay for order, and their server check (SPEC F1, F2, F3,
 * §9 ClassicCheckout).
 *
 * No script or stylesheet of its own: WooCommerce's checkout script keeps typed payment-field values when it
 * refreshes the payment box.
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Checkout;

use Performant\PurchaseOrders\Eligibility;
use Performant\PurchaseOrders\Gateway;
use Performant\PurchaseOrders\PoNumber;
use Performant\PurchaseOrders\Settings;

/**
 * Field markup through an overridable template, and validation before WooCommerce creates the order.
 */
final class ClassicCheckout {

	/**
	 * Print the terms and the PO number field (templates/checkout/po-field.php, overridable by the theme).
	 */
	public static function render(): void {
		wc_get_template(
			'checkout/po-field.php',
			array(
				'terms'      => Settings::terms(),
				'required'   => Settings::po_required(),
				'max_length' => PoNumber::max_length(),
			),
			'performant-purchase-orders/',
			PERFPO_DIR . '/templates/'
		);
	}

	/**
	 * On woocommerce_after_checkout_validation, which runs before the order exists: a refused post leaves no order
	 * (F1). Only for Pay on account; another method neither requires nor stores the number (F2).
	 * Gateway::process_payment() checks both again.
	 *
	 * @param array<string, mixed> $data   The posted checkout data, as WooCommerce read it.
	 * @param \WP_Error            $errors The errors WooCommerce will show.
	 */
	public static function validate( array $data, \WP_Error $errors ): void {
		if ( Gateway::ID !== ( $data['payment_method'] ?? '' ) ) {
			return;
		}
		if ( ! Eligibility::allowed() ) {
			$errors->add( 'perfpo_not_available', Gateway::not_available_message() );
			return;
		}

		// WooCommerce has checked the checkout nonce before this action runs.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PoNumber::validate() cleans and refuses.
		$number = PoNumber::validate( wp_unslash( $_POST['perfpo_po_number'] ?? '' ), Settings::po_required() );
		if ( is_wp_error( $number ) ) {
			$errors->add( 'perfpo_po_number', $number->get_error_message(), array( 'id' => 'perfpo_po_number' ) );
		}
	}
}
