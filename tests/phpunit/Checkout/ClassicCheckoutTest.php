<?php
/**
 * The classic checkout field, terms and server check (SPEC F1, F2, F3, §9 ClassicCheckout).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests\Checkout;

use Performant\PurchaseOrders\Checkout\ClassicCheckout;
use Performant\PurchaseOrders\Tests\GatewayFixtures;
use WP_Error;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/GatewayFixtures.php';

/**
 * Covers ClassicCheckout::render() and ClassicCheckout::validate().
 */
class ClassicCheckoutTest extends WP_UnitTestCase {

	use GatewayFixtures;

	/**
	 * A theme folder made for one test, or ''.
	 *
	 * @var string
	 */
	private string $theme_dir = '';

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
	}

	public function tear_down() {
		$this->gateway_tear_down();
		if ( '' !== $this->theme_dir ) {
			wp_delete_file( $this->theme_dir . '/performant-purchase-orders/checkout/po-field.php' );
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing the test theme.
			rmdir( $this->theme_dir . '/performant-purchase-orders/checkout' );
			rmdir( $this->theme_dir . '/performant-purchase-orders' );
			rmdir( $this->theme_dir );
			// phpcs:enable
			$this->theme_dir = '';
		}
		parent::tear_down();
	}

	private function rendered(): string {
		ob_start();
		ClassicCheckout::render();
		return (string) ob_get_clean();
	}

	/**
	 * Runs validate() for a payment method and a posted number.
	 *
	 * @param string      $method The payment_method WooCommerce read.
	 * @param string|null $number The posted perfpo_po_number, or null for none.
	 */
	private function validated( string $method, ?string $number ): WP_Error {
		if ( null !== $number ) {
			$_POST['perfpo_po_number'] = wp_slash( $number );
		}
		$errors = new WP_Error();
		ClassicCheckout::validate( array( 'payment_method' => $method ), $errors );
		return $errors;
	}

	public function test_terms_are_plain_text_with_line_breaks() {
		$this->settings( array( 'terms' => "Net 30.\nPay to <b>us</b>" ) );
		$html = $this->rendered();

		$this->assertStringContainsString( 'class="perfpo-terms"', $html );
		$this->assertStringContainsString( 'Net 30.<br />', $html );
		$this->assertStringContainsString( '&lt;b&gt;us&lt;/b&gt;', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_no_terms_element_when_terms_are_empty() {
		$this->settings();
		$this->assertStringNotContainsString( 'perfpo-terms', $this->rendered() );
	}

	public function test_required_field() {
		$this->settings();
		$html = $this->rendered();

		$this->assertMatchesRegularExpression( '/<input type="text"[^>]*name="perfpo_po_number"/', $html );
		$this->assertStringContainsString( 'maxlength="50"', $html );
		$this->assertStringContainsString( 'Purchase order number', $html );
		$this->assertStringContainsString( 'class="required"', $html );
		$this->assertStringNotContainsString( '(optional)', $html );
		$this->assertStringContainsString( 'value=""', $html, 'The field starts empty.' );
	}

	public function test_optional_field() {
		$this->settings( array( 'po_field' => 'optional' ) );
		$html = $this->rendered();

		$this->assertStringContainsString( '(optional)', $html );
		$this->assertStringNotContainsString( 'class="required"', $html );
	}

	public function test_a_posted_number_is_not_printed_back() {
		$this->settings();
		$_POST['perfpo_po_number'] = 'PO-SECRET-1';
		$this->assertStringNotContainsString( 'PO-SECRET-1', $this->rendered() );
	}

	public function test_the_theme_template_is_used_instead() {
		$this->settings();
		$this->theme_dir = get_temp_dir() . 'perfpo-theme-' . wp_generate_password( 8, false );
		wp_mkdir_p( $this->theme_dir . '/performant-purchase-orders/checkout' );
		file_put_contents( $this->theme_dir . '/performant-purchase-orders/checkout/po-field.php', 'THEME PO FIELD' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test theme.
		$dir = $this->theme_dir;
		add_filter(
			'stylesheet_directory',
			static function () use ( $dir ) {
				return $dir;
			}
		);
		add_filter(
			'template_directory',
			static function () use ( $dir ) {
				return $dir;
			}
		);

		$html = $this->rendered();
		$this->assertStringContainsString( 'THEME PO FIELD', $html );
		$this->assertStringNotContainsString( 'perfpo_po_number', $html );
	}

	public function test_guest_and_unflagged_customer_are_refused() {
		$this->settings();
		$this->assertSame(
			array( 'Pay on account is not available for your account.' ),
			$this->validated( 'perfpo_account', 'PO-1' )->get_error_messages( 'perfpo_not_available' ),
			'guest'
		);

		wp_set_current_user( $this->unflagged_customer() );
		$this->assertSame(
			array( 'Pay on account is not available for your account.' ),
			$this->validated( 'perfpo_account', 'PO-1' )->get_error_messages( 'perfpo_not_available' ),
			'unflagged'
		);
	}

	public function test_required_number_missing() {
		$this->settings();
		wp_set_current_user( $this->flagged_customer() );
		$errors = $this->validated( 'perfpo_account', '   ' );

		$this->assertSame( array( 'perfpo_po_number' ), $errors->get_error_codes() );
		$this->assertSame( 'Enter your purchase order number.', $errors->get_error_message( 'perfpo_po_number' ) );
		$this->assertSame( array( 'id' => 'perfpo_po_number' ), $errors->get_error_data( 'perfpo_po_number' ) );
	}

	public function test_required_number_not_posted_at_all() {
		$this->settings();
		wp_set_current_user( $this->flagged_customer() );
		$this->assertSame(
			'Enter your purchase order number.',
			$this->validated( 'perfpo_account', null )->get_error_message( 'perfpo_po_number' ),
			'A theme that hides the field: the server still requires the number.'
		);
	}

	public function test_optional_number_missing_is_fine() {
		$this->settings( array( 'po_field' => 'optional' ) );
		wp_set_current_user( $this->flagged_customer() );
		$this->assertFalse( $this->validated( 'perfpo_account', '   ' )->has_errors() );
	}

	public function test_valid_number_passes() {
		$this->settings();
		wp_set_current_user( $this->flagged_customer() );
		$this->assertFalse( $this->validated( 'perfpo_account', '  PO-4471 ' )->has_errors() );
	}

	public function test_invalid_numbers_are_refused() {
		$this->settings();
		wp_set_current_user( $this->flagged_customer() );
		$message = 'The purchase order number is too long or has characters that are not allowed.';

		$this->assertSame( $message, $this->validated( 'perfpo_account', str_repeat( 'a', 51 ) )->get_error_message( 'perfpo_po_number' ) );
		$this->assertSame( $message, $this->validated( 'perfpo_account', "PO\n1" )->get_error_message( 'perfpo_po_number' ) );
	}

	public function test_another_method_is_left_alone() {
		$this->settings();
		$this->assertFalse( $this->validated( 'cheque', str_repeat( 'a', 51 ) )->has_errors(), 'guest' );

		wp_set_current_user( $this->flagged_customer() );
		$this->assertFalse( $this->validated( 'cheque', str_repeat( 'a', 51 ) )->has_errors(), 'flagged' );
	}

	public function test_hooked_after_woocommerce_validation() {
		$this->assertSame( 10, has_action( 'woocommerce_after_checkout_validation', array( ClassicCheckout::class, 'validate' ) ) );
	}

	public function test_gateway_payment_fields_prints_the_field() {
		$this->settings();
		ob_start();
		$this->gateway()->payment_fields();
		$this->assertStringContainsString( 'name="perfpo_po_number"', (string) ob_get_clean() );
	}
}
