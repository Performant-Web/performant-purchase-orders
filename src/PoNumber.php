<?php
/**
 * Cleans, validates and labels a purchase order number: the one place the rules of F2 live (SPEC F2, F3, F4, §9).
 *
 * Pure functions: no hooks, no storage, no logging. The number is never logged or put in a message (Must never 7).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

/**
 * Static checks and formatting of a customer's purchase order number.
 */
final class PoNumber {

	/**
	 * Characters trimmed from both ends: ordinary whitespace, no-break space and the byte order mark.
	 */
	const TRIM_PATTERN = '/^[\s\x{00A0}\x{FEFF}]+|[\s\x{00A0}\x{FEFF}]+$/u';

	/**
	 * Characters refused anywhere: angle brackets (HTML) and control characters, which include line breaks and tabs.
	 */
	const REFUSED_PATTERN = '/[<>\p{Cc}]/u';

	/**
	 * The message for a required number that is empty.
	 *
	 * @return string
	 */
	public static function required_message(): string {
		return __( 'Enter your purchase order number.', 'performant-purchase-orders' );
	}

	/**
	 * The message for a number that is too long or has refused characters. It never contains the number.
	 *
	 * @return string
	 */
	public static function invalid_message(): string {
		return __( 'The purchase order number is too long or has characters that are not allowed.', 'performant-purchase-orders' );
	}

	/**
	 * The longest number allowed, in characters. Sites may change it with the perfpo_po_number_max_length filter; it is
	 * never below 1.
	 *
	 * @return int
	 */
	public static function max_length(): int {
		return max( 1, (int) apply_filters( 'perfpo_po_number_max_length', 50 ) );
	}

	/**
	 * Turns the raw input into a string and trims its ends. Nothing inside the number is changed: bad input is refused,
	 * not rewritten. Input that is not valid UTF-8 is returned untrimmed so that validate() refuses it.
	 *
	 * @param mixed $raw What was submitted, already unslashed. Arrays, objects and null give ''.
	 * @return string
	 */
	public static function clean( $raw ): string {
		if ( null === $raw || is_array( $raw ) || is_object( $raw ) ) {
			return '';
		}

		$text    = (string) $raw;
		$trimmed = preg_replace( self::TRIM_PATTERN, '', $text );

		return null === $trimmed ? $text : $trimmed;
	}

	/**
	 * Checks a submitted number. Returns the cleaned number to store, or an error with the SPEC message.
	 *
	 * @param mixed $raw      What was submitted.
	 * @param bool  $required Whether the number must be given.
	 * @return string|\WP_Error
	 */
	public static function validate( $raw, bool $required ) {
		$number = self::clean( $raw );

		if ( '' === $number ) {
			if ( $required ) {
				return new \WP_Error( 'perfpo_po_required', self::required_message() );
			}
			return '';
		}

		if ( 1 !== preg_match( '//u', $number )
			|| mb_strlen( $number, 'UTF-8' ) > self::max_length()
			|| 1 === preg_match( self::REFUSED_PATTERN, $number )
		) {
			return new \WP_Error( 'perfpo_po_invalid', self::invalid_message() );
		}

		return $number;
	}

	/**
	 * The line shown on the order, the thank-you page and in the emails. Plain text: templates escape it on output.
	 *
	 * @param string $number The stored number.
	 * @return string
	 */
	public static function label( string $number ): string {
		/* translators: %s: the purchase order number the customer typed. */
		return sprintf( __( 'Purchase order number: %s', 'performant-purchase-orders' ), $number );
	}
}
