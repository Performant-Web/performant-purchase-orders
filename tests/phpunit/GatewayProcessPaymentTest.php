<?php
/**
 * Placing an order on account and the server rechecks (SPEC F1, F2, §9, §10, Must never 1, 3, 4).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Eligibility;
use Performant\PurchaseOrders\OrderMeta;
use Performant\PurchaseOrders\PoNumber;
use WP_UnitTestCase;

require_once __DIR__ . '/GatewayFixtures.php';

/**
 * Covers Gateway::process_payment().
 */
class GatewayProcessPaymentTest extends WP_UnitTestCase {

	use GatewayFixtures;

	/**
	 * How many times perfpo_order_placed fired, with its arguments.
	 *
	 * @var array<int, array{0: int, 1: string}>
	 */
	private array $placed = array();

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
		$this->settings();
		$this->placed = array();
		add_action(
			'perfpo_order_placed',
			function ( $order, $number ) {
				$this->placed[] = array( $order->get_id(), $number );
			},
			10,
			2
		);
	}

	public function tear_down() {
		remove_all_actions( 'perfpo_order_placed' );
		$this->gateway_tear_down();
		parent::tear_down();
	}

	private function assert_refused_and_unchanged( array $result, int $order_id, string $message ): void {
		$this->assertSame( array( 'result' => 'failure' ), $result );
		$this->assertContains( $message, $this->error_notices() );
		$order = wc_get_order( $order_id );
		$this->assertSame( 'pending', $order->get_status() );
		$this->assertFalse( $order->meta_exists( OrderMeta::KEY ) );
		$this->assertSame( array(), $this->note_texts( $order_id ) );
		$this->assertSame( array(), $this->placed );
	}

	public function test_guest_is_refused() {
		$order                     = $this->order_for( 0, $this->product() );
		$_POST['perfpo_po_number'] = 'PO-1';
		$result                    = $this->gateway()->process_payment( $order->get_id() );
		$this->assert_refused_and_unchanged( $result, $order->get_id(), 'Pay on account is not available for your account.' );
	}

	public function test_unflagged_customer_is_refused() {
		$user = $this->unflagged_customer();
		wp_set_current_user( $user );
		$order                     = $this->order_for( $user, $this->product() );
		$_POST['perfpo_po_number'] = 'PO-1';
		$result                    = $this->gateway()->process_payment( $order->get_id() );
		$this->assert_refused_and_unchanged( $result, $order->get_id(), 'Pay on account is not available for your account.' );
	}

	public function test_not_an_order_is_refused() {
		wp_set_current_user( $this->flagged_customer() );
		$this->assertSame( array( 'result' => 'failure' ), $this->gateway()->process_payment( 999999 ) );
		$this->assertContains( 'Pay on account is not available for your account.', $this->error_notices() );
	}

	public function test_flagged_customer_places_the_order_on_hold() {
		$user = $this->flagged_customer();
		wp_set_current_user( $user );
		$order                     = $this->order_for( $user, $this->product() );
		$_POST['perfpo_po_number'] = '  PO-1 ';

		$result = $this->gateway()->process_payment( $order->get_id() );

		$reloaded = wc_get_order( $order->get_id() );
		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( $reloaded->get_checkout_order_received_url(), $result['redirect'] );
		$this->assertSame( 'on-hold', $reloaded->get_status() );
		$this->assertSame( 'PO-1', $reloaded->get_meta( '_perfpo_po_number' ) );
		$this->assert_note( 'Pay on account. Purchase order number: PO-1. Awaiting payment.', $order->get_id() );
		$this->assertSame( array( array( $order->get_id(), 'PO-1' ) ), $this->placed );
		$this->assertSame( array(), $this->error_notices() );
		$this->assertTrue( WC()->cart->is_empty() );
	}

	public function test_required_and_empty_is_refused() {
		$user = $this->flagged_customer();
		wp_set_current_user( $user );
		$order                     = $this->order_for( $user, $this->product() );
		$_POST['perfpo_po_number'] = '   ';
		$result                    = $this->gateway()->process_payment( $order->get_id() );
		$this->assert_refused_and_unchanged( $result, $order->get_id(), 'Enter your purchase order number.' );
	}

	public function test_optional_and_empty_succeeds_without_a_number() {
		$this->settings( array( 'po_field' => 'optional' ) );
		$user = $this->flagged_customer();
		wp_set_current_user( $user );
		$order = $this->order_for( $user, $this->product() );

		$result = $this->gateway()->process_payment( $order->get_id() );

		$reloaded = wc_get_order( $order->get_id() );
		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( 'on-hold', $reloaded->get_status() );
		$this->assertFalse( $reloaded->meta_exists( '_perfpo_po_number' ) );
		$this->assert_note( 'Pay on account. Awaiting payment.', $order->get_id() );
		$this->assertSame( array( array( $order->get_id(), '' ) ), $this->placed );
	}

	public function test_too_long_is_refused() {
		$user = $this->flagged_customer();
		wp_set_current_user( $user );
		$order                     = $this->order_for( $user, $this->product() );
		$_POST['perfpo_po_number'] = str_repeat( 'A', 51 );
		$result                    = $this->gateway()->process_payment( $order->get_id() );
		$this->assert_refused_and_unchanged( $result, $order->get_id(), PoNumber::invalid_message() );
	}

	/**
	 * At most 2 queries more than WooCommerce's cheque gateway for an identical order (§10).
	 */
	public function test_queries_within_two_of_the_cheque_gateway() {
		global $wpdb;
		$user = $this->flagged_customer();
		wp_set_current_user( $user );
		$product  = $this->product();
		$cheque   = $this->order_for( $user, $product );
		$ours     = $this->order_for( $user, $product );
		$gateway  = $this->gateway();
		$baseline = new \WC_Gateway_Cheque();

		$_POST['perfpo_po_number'] = 'PO-1';

		// Warm the caches both runs share: the user's approval, the settings and the product.
		Eligibility::allowed();
		wc_get_product( $product->get_id() );

		$before = $wpdb->num_queries;
		$baseline->process_payment( $cheque->get_id() );
		$cheque_queries = $wpdb->num_queries - $before;

		$before = $wpdb->num_queries;
		$gateway->process_payment( $ours->get_id() );
		$our_queries = $wpdb->num_queries - $before;

		$this->assertSame( 'on-hold', wc_get_order( $ours->get_id() )->get_status() );
		$this->assertLessThanOrEqual( $cheque_queries + 2, $our_queries, "cheque {$cheque_queries}, ours {$our_queries}" );
	}
}
