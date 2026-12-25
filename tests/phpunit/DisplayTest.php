<?php
/**
 * The PO number and terms on the order pages and in the emails (SPEC F3, §9 Display).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Display;
use Performant\PurchaseOrders\OrderMeta;
use WC_Order;
use WP_UnitTestCase;

require_once __DIR__ . '/GatewayFixtures.php';

/**
 * Covers Display's hooks and templates/order/po-number.php.
 */
class DisplayTest extends WP_UnitTestCase {

	use GatewayFixtures;

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
	}

	public function tear_down() {
		$this->gateway_tear_down();
		parent::tear_down();
	}

	private function order( string $method = 'perfpo_account', string $number = '' ): WC_Order {
		$order = new WC_Order();
		$order->set_payment_method( $method );
		OrderMeta::set( $order, $number );
		$order->save();
		return $order;
	}

	private function email( string $id ): object {
		return (object) array( 'id' => $id );
	}

	/**
	 * Output of do_action( $hook, ...$args ).
	 *
	 * @param string $hook The action.
	 * @param mixed  ...$args Its arguments.
	 */
	private function output( string $hook, ...$args ): string {
		ob_start();
		do_action( $hook, ...$args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- WooCommerce's hooks, fired as WooCommerce would.
		return (string) ob_get_clean();
	}

	public function test_hooks_are_registered() {
		$this->assertNotFalse( has_action( 'woocommerce_order_details_after_order_table', array( Display::class, 'order_details' ) ) );
		$this->assertNotFalse( has_action( 'woocommerce_thankyou_perfpo_account', array( Display::class, 'thankyou_terms' ) ) );
		$this->assertNotFalse( has_action( 'woocommerce_email_order_meta', array( Display::class, 'email_number' ) ) );
		$this->assertNotFalse( has_action( 'woocommerce_email_before_order_table', array( Display::class, 'email_terms' ) ) );
	}

	public function test_order_details_prints_the_number_escaped_once() {
		$html = $this->output( 'woocommerce_order_details_after_order_table', $this->order( 'perfpo_account', 'PO & 7' ) );
		$this->assertStringContainsString( 'Purchase order number:', $html );
		$this->assertStringContainsString( 'PO &amp; 7', $html );
		$this->assertStringNotContainsString( 'PO & 7', $html );
		$this->assertSame( 1, substr_count( $html, 'perfpo-po-number' ) );
	}

	public function test_email_prints_the_number_in_html_and_plain_text() {
		$order = $this->order( 'perfpo_account', 'PO & 7' );
		$html  = $this->output( 'woocommerce_email_order_meta', $order, false, false );
		$this->assertStringContainsString( 'PO &amp; 7', $html );

		$plain = $this->output( 'woocommerce_email_order_meta', $order, true, true );
		$this->assertStringContainsString( "Purchase order number: PO & 7\n", $plain );
		$this->assertStringNotContainsString( '<', $plain );
	}

	public function test_email_prints_the_number_whatever_the_method() {
		$html = $this->output( 'woocommerce_email_order_meta', $this->order( 'cheque', 'PO-9' ), true, false );
		$this->assertStringContainsString( 'PO-9', $html );
	}

	public function test_nothing_without_a_number() {
		$order = $this->order( 'perfpo_account', '' );
		$this->assertSame( '', $this->output( 'woocommerce_order_details_after_order_table', $order ) );
		$this->assertSame( '', $this->output( 'woocommerce_email_order_meta', $order, false, false ) );
		$this->assertSame( '', $this->output( 'woocommerce_email_order_meta', $order, false, true ) );
	}

	public function test_on_hold_email_prints_the_terms_escaped_with_line_breaks() {
		$this->settings( array( 'terms' => "Net 30.\n<script>x</script>" ) );
		$order = $this->order();
		$html  = $this->output( 'woocommerce_email_before_order_table', $order, false, false, $this->email( 'customer_on_hold_order' ) );
		$this->assertStringContainsString( 'Net 30.<br />', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
		$this->assertStringNotContainsString( '<script>', $html );

		$plain = $this->output( 'woocommerce_email_before_order_table', $order, false, true, $this->email( 'customer_on_hold_order' ) );
		$this->assertStringStartsWith( "Net 30.\n", $plain );
		$this->assertStringEndsWith( "\n\n", $plain );
	}

	public function test_terms_not_in_other_emails_methods_or_when_empty() {
		$this->settings( array( 'terms' => "Net 30.\nPay to account 123." ) );
		$this->assertSame( '', $this->output( 'woocommerce_email_before_order_table', $this->order(), false, false, $this->email( 'customer_processing_order' ) ) );
		$this->assertSame( '', $this->output( 'woocommerce_email_before_order_table', $this->order( 'cheque' ), false, false, $this->email( 'customer_on_hold_order' ) ) );

		$this->settings( array( 'terms' => '' ) );
		$this->assertSame( '', $this->output( 'woocommerce_email_before_order_table', $this->order(), false, false, $this->email( 'customer_on_hold_order' ) ) );
	}

	public function test_thankyou_prints_the_terms_or_nothing() {
		$this->settings( array( 'terms' => "Net 30.\nPay to account 123." ) );
		$order = $this->order();
		$html  = $this->output( 'woocommerce_thankyou_perfpo_account', $order->get_id() );
		$this->assertStringContainsString( '<div class="perfpo-terms">Net 30.<br />', $html );
		$this->assertStringContainsString( 'Pay to account 123.', $html );

		$this->settings( array( 'terms' => '' ) );
		$this->assertSame( '', $this->output( 'woocommerce_thankyou_perfpo_account', $order->get_id() ) );
	}
}
