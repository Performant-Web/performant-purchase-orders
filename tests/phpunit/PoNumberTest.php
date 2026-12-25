<?php
/**
 * The rules of F2 for a purchase order number (SPEC F2, F3, F4, §9 PoNumber, §12 PoNumberTest).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\PoNumber;
use WP_Error;
use WP_UnitTestCase;

/**
 * Covers PoNumber: required and optional, trimming, the limit, the refusals and the label.
 */
class PoNumberTest extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_filters( 'perfpo_po_number_max_length' );
		parent::tear_down();
	}

	private function assert_required_error( $result ) {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfpo_po_required', $result->get_error_code() );
		$this->assertSame( 'Enter your purchase order number.', $result->get_error_message() );
	}

	private function assert_invalid_error( $result ) {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'perfpo_po_invalid', $result->get_error_code() );
		$this->assertSame(
			'The purchase order number is too long or has characters that are not allowed.',
			$result->get_error_message()
		);
	}

	public function test_required_and_empty_or_only_spaces_gives_the_required_error() {
		$this->assert_required_error( PoNumber::validate( '', true ) );
		$this->assert_required_error( PoNumber::validate( '   ', true ) );
		$this->assert_required_error( PoNumber::validate( "\u{00A0}", true ) );
	}

	public function test_optional_and_empty_is_placed_with_no_number() {
		$this->assertSame( '', PoNumber::validate( '', false ) );
		$this->assertSame( '', PoNumber::validate( '   ', false ) );
	}

	public function test_surrounding_spaces_are_trimmed() {
		$this->assertSame( 'PO-1234/A', PoNumber::validate( '  PO-1234/A ', true ) );
	}

	public function test_a_number_of_exactly_the_limit_is_accepted_unchanged() {
		$fifty = str_repeat( 'A', 50 );
		$this->assertSame( $fifty, PoNumber::validate( $fifty, true ) );
	}

	public function test_a_number_one_over_the_limit_is_refused() {
		$this->assert_invalid_error( PoNumber::validate( str_repeat( 'A', 51 ), true ) );
	}

	public function test_fifty_multibyte_characters_are_accepted_as_typed() {
		$accented = str_repeat( 'é', 50 );
		$this->assertSame( $accented, PoNumber::validate( $accented, true ) );
	}

	public function test_an_emoji_is_accepted_as_typed() {
		$this->assertSame( 'PO 🚚 42', PoNumber::validate( 'PO 🚚 42', true ) );
	}

	public function test_line_breaks_and_tabs_are_refused() {
		$this->assert_invalid_error( PoNumber::validate( "PO\n1", true ) );
		$this->assert_invalid_error( PoNumber::validate( "PO\r1", true ) );
		$this->assert_invalid_error( PoNumber::validate( "PO\t1", true ) );
	}

	public function test_html_tags_and_angle_brackets_are_refused() {
		$this->assert_invalid_error( PoNumber::validate( '<b>PO</b>', true ) );
		$this->assert_invalid_error( PoNumber::validate( 'PO>1', true ) );
		$this->assert_invalid_error( PoNumber::validate( 'PO<1', true ) );
	}

	public function test_invalid_utf8_is_refused() {
		$this->assert_invalid_error( PoNumber::validate( "\xC3\x28", true ) );
	}

	public function test_an_array_is_treated_as_empty() {
		$this->assert_required_error( PoNumber::validate( array( 'PO-1' ), true ) );
		$this->assertSame( '', PoNumber::validate( array( 'PO-1' ), false ) );
	}

	public function test_a_number_is_cast_to_a_string() {
		$this->assertSame( '12345', PoNumber::validate( 12345, true ) );
	}

	public function test_the_limit_can_be_changed_with_the_filter() {
		add_filter(
			'perfpo_po_number_max_length',
			static function () {
				return 10;
			}
		);
		$this->assertSame( 10, PoNumber::max_length() );
		$this->assertSame( str_repeat( 'A', 10 ), PoNumber::validate( str_repeat( 'A', 10 ), true ) );
		$this->assert_invalid_error( PoNumber::validate( str_repeat( 'A', 11 ), true ) );
	}

	public function test_the_limit_is_never_below_one() {
		add_filter(
			'perfpo_po_number_max_length',
			static function () {
				return 0;
			}
		);
		$this->assertSame( 1, PoNumber::max_length() );
		$this->assertSame( 'A', PoNumber::validate( 'A', true ) );
		$this->assert_invalid_error( PoNumber::validate( 'AB', true ) );
	}

	public function test_the_default_limit_is_fifty() {
		$this->assertSame( 50, PoNumber::max_length() );
	}

	public function test_the_label_is_plain_text_and_not_escaped() {
		$this->assertSame( 'Purchase order number: A&B', PoNumber::label( 'A&B' ) );
	}

	public function test_refusal_messages_never_contain_the_number() {
		$refused = '<script>PO-SECRET</script>';
		$result  = PoNumber::validate( $refused, true );
		$this->assert_invalid_error( $result );
		$this->assertStringNotContainsString( 'PO-SECRET', $result->get_error_message() );
		$this->assertStringNotContainsString( '<script>', $result->get_error_message() );
	}
}
