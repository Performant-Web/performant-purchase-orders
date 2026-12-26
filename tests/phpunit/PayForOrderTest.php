<?php
/**
 * Who may pay an existing unpaid order with Pay on account, on WooCommerce's Pay for order page (SPEC F1, §9,
 * Must never 1 and 4).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Gateway;
use Performant\PurchaseOrders\OrderMeta;
use WP_UnitTestCase;

require_once __DIR__ . '/GatewayFixtures.php';

/**
 * Covers the Pay for order page. WC_Form_Handler::pay_action() picks the gateway from get_available_payment_gateways()
 * and refuses with "Invalid payment method." when ours is missing (woocommerce/includes/class-wc-form-handler.php,
 * pay_action(): `$available_gateways[ $payment_method_id ]`, then `throw new Exception( 'Invalid payment method.' )`).
 * On that path it neither calls process_payment() nor redirects, so the test can call pay_action() directly.
 */
class PayForOrderTest extends WP_UnitTestCase {

	use GatewayFixtures;

	/**
	 * The output buffer count before pay_action() ran, which it leaves open on a refusal.
	 *
	 * @var int
	 */
	private int $buffer_level = 0;

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
		$this->settings();
		$this->buffer_level = ob_get_level();
	}

	public function tear_down() {
		while ( ob_get_level() > $this->buffer_level ) {
			ob_end_clean();
		}
		$_GET     = array();
		$_POST    = array();
		$_REQUEST = array();
		$this->set_order_pay_query_var( 0 );
		$this->gateway_tear_down();
		parent::tear_down();
	}

	private function set_order_pay_query_var( int $order_id ): void {
		global $wp;
		if ( $order_id > 0 ) {
			$wp->query_vars['order-pay'] = $order_id;
		} else {
			unset( $wp->query_vars['order-pay'] );
		}
	}

	/**
	 * The gateway ids WooCommerce offers on the Pay for order request for this order.
	 *
	 * @param int $user_id  The user viewing the page.
	 * @param int $order_id The unpaid order.
	 * @return string[]
	 */
	private function offered_on_pay_for_order( int $user_id, int $order_id ): array {
		wp_set_current_user( $user_id );
		$this->set_order_pay_query_var( $order_id );
		// Reloads the gateways' stored settings, which WooCommerce otherwise keeps from the first load in the process.
		WC()->payment_gateways()->init();
		return array_keys( WC()->payment_gateways()->get_available_payment_gateways() );
	}

	/**
	 * Posts the Pay for order form as the current user, as a browser would, and runs WooCommerce's handler.
	 *
	 * @param \WC_Order $order The order to pay.
	 * @param string    $po    The purchase order number posted.
	 */
	private function submit_pay_for_order( \WC_Order $order, string $po ): void {
		$_GET['key'] = $order->get_order_key();
		$_POST       = array(
			'woocommerce_pay'       => '1',
			'payment_method'        => Gateway::ID,
			'perfpo_po_number'      => $po,
			'woocommerce-pay-nonce' => wp_create_nonce( 'woocommerce-pay' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification -- the test builds the request pay_action() reads.
		$_REQUEST = array_merge( $_GET, $_POST );
		$this->set_order_pay_query_var( $order->get_id() );
		\WC_Form_Handler::pay_action();
	}

	public function test_guest_is_not_offered_pay_on_account() {
		$order = $this->order_for( $this->flagged_customer(), $this->product() );
		$this->assertNotContains( Gateway::ID, $this->offered_on_pay_for_order( 0, $order->get_id() ) );
	}

	public function test_unflagged_customer_is_not_offered_pay_on_account() {
		$user  = $this->unflagged_customer();
		$order = $this->order_for( $user, $this->product() );
		$this->assertNotContains( Gateway::ID, $this->offered_on_pay_for_order( $user, $order->get_id() ) );
	}

	public function test_flagged_customer_is_offered_pay_on_account() {
		$user  = $this->flagged_customer();
		$order = $this->order_for( $user, $this->product() );
		$this->assertContains( Gateway::ID, $this->offered_on_pay_for_order( $user, $order->get_id() ) );
	}

	public function test_unflagged_customer_hand_made_post_is_refused_by_woocommerce() {
		$user  = $this->unflagged_customer();
		$order = $this->order_for( $user, $this->product() );
		wp_set_current_user( $user );

		$this->submit_pay_for_order( $order, 'PO-1' );

		$reloaded = wc_get_order( $order->get_id() );
		$this->assertContains( 'Invalid payment method.', $this->error_notices() );
		$this->assertSame( 'pending', $reloaded->get_status() );
		$this->assertFalse( $reloaded->meta_exists( OrderMeta::KEY ) );
		$this->assertSame( array(), $this->note_texts( $order->get_id() ) );
	}

	public function test_flagged_customer_payment_puts_the_order_on_hold_with_the_number() {
		$user  = $this->flagged_customer();
		$order = $this->order_for( $user, $this->product() );
		wp_set_current_user( $user );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the test stands in for WooCommerce's checked form.
		$_POST['perfpo_po_number'] = 'PO-2';
		$result                    = $this->gateway()->process_payment( $order->get_id() );

		$reloaded = wc_get_order( $order->get_id() );
		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( 'on-hold', $reloaded->get_status() );
		$this->assertSame( 'PO-2', $reloaded->get_meta( OrderMeta::KEY ) );
	}
}
