<?php
/**
 * The PO number and the terms where the buyer and the shop read the order (SPEC F3, §9 Display).
 *
 * Only order and email actions are hooked, and the number is read from the order WooCommerce already loaded,
 * so no other page does any work and no query is added (§10). Who may see an order is WooCommerce's decision
 * (order key, view_order); nothing here adds a route or puts the number in a URL (Must never 7).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

use WC_Order;

/**
 * Prints the number on the order-received page, the customer's order page and every order email, and the terms
 * on the order-received page and the customer's on-hold email.
 */
final class Display {

	/**
	 * The gateway's id, as WooCommerce stores it on the order.
	 */
	const METHOD = 'perfpo_account';

	/**
	 * Hook the order pages and the emails.
	 */
	public static function register(): void {
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'order_details' ) );
		add_action( 'woocommerce_thankyou_' . self::METHOD, array( self::class, 'thankyou_terms' ) );
		add_action( 'woocommerce_email_order_meta', array( self::class, 'email_number' ), 10, 3 );
		add_action( 'woocommerce_email_before_order_table', array( self::class, 'email_terms' ), 10, 4 );
	}

	/**
	 * Print the number through templates/order/po-number.php, overridable by the theme. Nothing without a number.
	 *
	 * @param WC_Order $order      The order.
	 * @param bool     $plain_text Plain text (emails) rather than HTML.
	 */
	public static function number( WC_Order $order, bool $plain_text = false ): void {
		$number = OrderMeta::get( $order );
		if ( '' === $number ) {
			return;
		}
		wc_get_template(
			'order/po-number.php',
			array(
				'number'     => $number,
				'plain_text' => $plain_text,
			),
			'performant-purchase-orders/',
			PERFPO_DIR . '/templates/'
		);
	}

	/**
	 * On woocommerce_order_details_after_order_table: the order-received page and My Account → View order.
	 *
	 * @param mixed $order The order WooCommerce is showing.
	 */
	public static function order_details( $order ): void {
		if ( $order instanceof WC_Order ) {
			self::number( $order );
		}
	}

	/**
	 * On woocommerce_thankyou_perfpo_account: the terms, as on the checkout.
	 */
	public static function thankyou_terms(): void {
		$terms = Settings::terms();
		if ( '' !== $terms ) {
			echo '<div class="perfpo-terms">' . nl2br( esc_html( $terms ) ) . '</div>';
		}
	}

	/**
	 * On woocommerce_email_order_meta: the number in every order email, customer and admin.
	 *
	 * @param mixed $order         The order.
	 * @param mixed $sent_to_admin Whether the email goes to the shop.
	 * @param mixed $plain_text    Whether the email is plain text.
	 */
	public static function email_number( $order, $sent_to_admin = false, $plain_text = false ): void {
		if ( $order instanceof WC_Order ) {
			self::number( $order, (bool) $plain_text );
		}
	}

	/**
	 * On woocommerce_email_before_order_table: the terms, only in the customer's on-hold email of a Pay on account
	 * order. Today's terms: SPEC keeps no copy taken at order time.
	 *
	 * @param mixed $order         The order.
	 * @param mixed $sent_to_admin Whether the email goes to the shop.
	 * @param mixed $plain_text    Whether the email is plain text.
	 * @param mixed $email         The WC_Email being sent.
	 */
	public static function email_terms( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void {
		if ( ! $order instanceof WC_Order || ! is_object( $email ) || ! isset( $email->id ) ) {
			return;
		}
		if ( 'customer_on_hold_order' !== $email->id || self::METHOD !== $order->get_payment_method() ) {
			return;
		}
		$terms = Settings::terms();
		if ( '' === $terms ) {
			return;
		}
		if ( $plain_text ) {
			// Plain-text mail is not HTML: the terms are printed as the shop wrote them (tags are removed on save).
			echo $terms . "\n\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			return;
		}
		echo '<div class="perfpo-terms">' . nl2br( esc_html( $terms ) ) . '</div>';
	}
}
