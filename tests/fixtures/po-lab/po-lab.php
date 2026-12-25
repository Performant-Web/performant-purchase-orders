<?php
/**
 * Mail capture for the lab (test-only): nothing is sent, each mail is kept in the option polab_mails
 * (SPEC §13: nothing leaves the site). Newest last, at most 50.
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests\Lab;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the mail instead of sending it.
 *
 * @param mixed $short_circuit Ignored.
 * @param array $atts          The wp_mail() arguments.
 */
function capture_mail( $short_circuit, $atts ): bool {
	unset( $short_circuit );
	$mails   = get_option( 'polab_mails', array() );
	$mails   = is_array( $mails ) ? $mails : array();
	$mails[] = array(
		'to'      => $atts['to'] ?? '',
		'subject' => $atts['subject'] ?? '',
		'message' => $atts['message'] ?? '',
		'headers' => $atts['headers'] ?? '',
		'time'    => time(),
	);
	update_option( 'polab_mails', array_slice( $mails, -50 ), false );
	return true;
}

add_filter( 'pre_wp_mail', __NAMESPACE__ . '\capture_mail', 1, 2 );
