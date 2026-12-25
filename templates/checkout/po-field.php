<?php
/**
 * The Pay on account terms and PO number field on the classic checkout and Pay for order (SPEC F2, F3).
 *
 * Override it by copying it to yourtheme/performant-purchase-orders/checkout/po-field.php. The server still requires
 * the number when the setting says so, whatever the template prints.
 *
 * The field starts empty: no value is printed back, so a number never appears in cached output.
 *
 * @package Performant\PurchaseOrders
 *
 * @var string $terms      The terms, plain text.
 * @var bool   $required   Whether the number is required.
 * @var int    $max_length The longest number allowed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( '' !== $terms ) : ?>
	<div class="perfpo-terms"><?php echo nl2br( esc_html( $terms ) ); ?></div>
	<?php
endif;

woocommerce_form_field(
	'perfpo_po_number',
	array(
		'type'         => 'text',
		'label'        => __( 'Purchase order number', 'performant-purchase-orders' ),
		'required'     => (bool) $required,
		'maxlength'    => (int) $max_length,
		'autocomplete' => 'off',
		'class'        => array( 'form-row-wide' ),
	)
);
