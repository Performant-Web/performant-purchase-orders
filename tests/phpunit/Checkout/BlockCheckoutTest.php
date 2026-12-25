<?php
/**
 * The block checkout payment method and its Store API checks (SPEC F1, F2, F3, §9 BlockCheckout).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests\Checkout;

use Automattic\WooCommerce\StoreApi\Payments\PaymentContext;
use Automattic\WooCommerce\StoreApi\Payments\PaymentResult;
use Performant\PurchaseOrders\Checkout\BlockCheckout;
use Performant\PurchaseOrders\Tests\GatewayFixtures;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/GatewayFixtures.php';

/**
 * Covers BlockCheckout's registration, process_payment() and refuse_forged().
 */
class BlockCheckoutTest extends WP_UnitTestCase {

	use GatewayFixtures;

	const NOT_AVAILABLE = 'Pay on account is not available for your account.';

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
		if ( ! class_exists( PaymentContext::class ) ) {
			$this->markTestSkipped( 'The Store API is not available.' );
		}
	}

	public function tear_down() {
		$this->gateway_tear_down();
		wp_deregister_script( 'perfpo-checkout-block' );
		parent::tear_down();
	}

	/**
	 * Runs process_payment() for a method and payment data; returns the exception's message, or null.
	 *
	 * @param string               $method The payment method.
	 * @param array<string, mixed> $data   The payment_data.
	 */
	private function payment_error( string $method, array $data ): ?string {
		$context = new PaymentContext();
		$context->set_payment_method( $method );
		$context->set_payment_data( $data );
		$result = new PaymentResult();
		try {
			BlockCheckout::process_payment( $context, $result );
		} catch ( \Exception $e ) {
			return $e->getMessage();
		}
		return null;
	}

	/**
	 * A Store API checkout request with the method.
	 *
	 * @param string $method The payment_method.
	 */
	private function checkout_request( string $method ): \WP_REST_Request {
		$request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			(string) wp_json_encode(
				array(
					'payment_method'  => $method,
					'payment_data'    => array(
						array(
							'key'   => 'perfpo_po_number',
							'value' => 'PO-1',
						),
					),
					'billing_address' => array( 'email' => 'buyer@example.com' ),
				)
			)
		);
		return $request;
	}

	/**
	 * The ids of every order paid with Pay on account.
	 *
	 * @return int[]
	 */
	private function account_orders(): array {
		return wc_get_orders(
			array(
				'payment_method' => 'perfpo_account',
				'status'         => 'any',
				'return'         => 'ids',
				'limit'          => -1,
			)
		);
	}

	public function test_is_active_follows_eligibility() {
		$this->settings();
		$method = new BlockCheckout();
		$this->assertFalse( $method->is_active(), 'guest' );

		wp_set_current_user( $this->unflagged_customer() );
		$this->assertFalse( $method->is_active(), 'unflagged' );

		wp_set_current_user( $this->flagged_customer() );
		$this->assertTrue( $method->is_active(), 'flagged' );

		$this->settings( array( 'enabled' => 'no' ) );
		$this->assertFalse( $method->is_active(), 'gateway disabled' );
	}

	public function test_name() {
		$this->assertSame( 'perfpo_account', ( new BlockCheckout() )->get_name() );
	}

	public function test_payment_method_data() {
		$this->settings(
			array(
				'title'    => 'On account',
				'terms'    => "Net 30.\nPay to us.",
				'po_field' => 'optional',
			)
		);
		$this->assertSame(
			array(
				'title'     => 'On account',
				'terms'     => "Net 30.\nPay to us.",
				'required'  => false,
				'maxLength' => 50,
				'supports'  => array( 'products' ),
			),
			( new BlockCheckout() )->get_payment_method_data()
		);
	}

	public function test_script_is_registered() {
		$this->assertSame( array( 'perfpo-checkout-block' ), ( new BlockCheckout() )->get_payment_method_script_handles() );

		$script = wp_scripts()->registered['perfpo-checkout-block'];
		$this->assertSame( array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-i18n' ), $script->deps );
		$this->assertSame( plugins_url( 'assets/checkout-block.js', PERFPO_FILE ), $script->src );
		$this->assertFileExists( PERFPO_DIR . '/assets/checkout-block.js' );
		$this->assertFalse( wp_script_is( 'perfpo-checkout-block', 'enqueued' ), 'WooCommerce enqueues it, only where the block renders.' );
	}

	public function test_hooks() {
		$this->assertSame( 10, has_action( 'woocommerce_rest_checkout_process_payment_with_context', array( BlockCheckout::class, 'process_payment' ) ) );
		$this->assertSame( 10, has_filter( 'rest_request_before_callbacks', array( BlockCheckout::class, 'refuse_forged' ) ) );
		$this->assertNotFalse( has_action( 'woocommerce_blocks_payment_method_type_registration' ) );
	}

	public function test_process_payment_refuses_unflagged_customer() {
		$this->settings();
		wp_set_current_user( $this->unflagged_customer() );
		$this->assertSame( self::NOT_AVAILABLE, $this->payment_error( 'perfpo_account', array( 'perfpo_po_number' => 'PO-9' ) ) );
	}

	public function test_process_payment_refuses_guest() {
		$this->settings();
		$this->assertSame( self::NOT_AVAILABLE, $this->payment_error( 'perfpo_account', array( 'perfpo_po_number' => 'PO-9' ) ) );
	}

	public function test_process_payment_checks_the_number() {
		$this->settings();
		wp_set_current_user( $this->flagged_customer() );

		$this->assertSame( 'Enter your purchase order number.', $this->payment_error( 'perfpo_account', array( 'perfpo_po_number' => '  ' ) ) );
		$this->assertSame( 'Enter your purchase order number.', $this->payment_error( 'perfpo_account', array() ) );
		$this->assertSame(
			'The purchase order number is too long or has characters that are not allowed.',
			$this->payment_error( 'perfpo_account', array( 'perfpo_po_number' => str_repeat( 'a', 51 ) ) )
		);
		$this->assertNull( $this->payment_error( 'perfpo_account', array( 'perfpo_po_number' => 'PO-9' ) ) );
	}

	public function test_process_payment_ignores_other_methods() {
		$this->settings();
		$this->assertNull( $this->payment_error( 'cheque', array( 'perfpo_po_number' => str_repeat( 'a', 51 ) ) ) );
	}

	public function test_forged_checkout_is_refused_for_guest_and_unflagged() {
		$this->settings();
		$this->product();

		$users = array(
			'guest'     => 0,
			'unflagged' => $this->unflagged_customer(),
		);
		foreach ( $users as $who => $user_id ) {
			wp_set_current_user( $user_id );
			$response = rest_do_request( $this->checkout_request( 'perfpo_account' ) );

			$this->assertSame( 400, $response->get_status(), $who );
			$this->assertSame( 'perfpo_not_available', $response->get_data()['code'], $who );
			$this->assertSame( self::NOT_AVAILABLE, $response->get_data()['message'], $who );
		}

		$this->assertSame( array(), $this->account_orders() );
	}

	public function test_other_requests_pass_through() {
		$this->settings();
		$given   = new \WP_REST_Response( 'given' );
		$handler = array();

		$this->assertSame( $given, BlockCheckout::refuse_forged( $given, $handler, $this->checkout_request( 'cheque' ) ) );
		$this->assertNull( BlockCheckout::refuse_forged( null, $handler, $this->checkout_request( 'cheque' ) ) );

		$get = new \WP_REST_Request( 'GET', '/wc/store/v1/checkout' );
		$get->set_param( 'payment_method', 'perfpo_account' );
		$this->assertNull( BlockCheckout::refuse_forged( null, $handler, $get ), 'not a POST' );

		$other = new \WP_REST_Request( 'POST', '/wc/store/v1/cart/add-item' );
		$other->set_param( 'payment_method', 'perfpo_account' );
		$this->assertNull( BlockCheckout::refuse_forged( null, $handler, $other ), 'another route' );

		wp_set_current_user( $this->flagged_customer() );
		$this->assertNull( BlockCheckout::refuse_forged( null, $handler, $this->checkout_request( 'perfpo_account' ) ), 'approved' );
	}
}
