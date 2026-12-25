<?php
/**
 * The purchase order number on the order-received page, the customer's order page and the order emails (SPEC F3).
 *
 * Override it by copying it to yourtheme/performant-purchase-orders/order/po-number.php.
 *
 * @package Performant\PurchaseOrders
 *
 * @var string $number     The purchase order number, never empty here.
 * @var bool   $plain_text Plain text (an email) rather than HTML.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! empty( $plain_text ) ) {
	// Plain-text mail is not HTML: the number is printed as the buyer entered it.
	echo __( 'Purchase order number:', 'performant-purchase-orders' ) . ' ' . $number . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	return;
}
?>
<p class="perfpo-po-number"><strong><?php esc_html_e( 'Purchase order number:', 'performant-purchase-orders' ); ?></strong> <?php echo esc_html( $number ); ?></p>
