<?php
/**
 * A second pay-by-invoice method beside ours: it is listed, never hidden, and our checks leave it alone
 * (SPEC §11 Runs alongside, §12 conflicting plugin, §9 Availability; DECISIONS row 131).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Checkout\ClassicCheckout;
use Performant\PurchaseOrders\Gateway;
use WP_UnitTestCase;

require_once __DIR__ . '/GatewayFixtures.php';
require_once __DIR__ . '/StandInInvoiceGateway.php';

/**
 * Covers the listing and the checkout when a second pay-by-invoice method is also registered.
 */
class OtherGatewayTest extends WP_UnitTestCase {

	use GatewayFixtures;

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
		if ( ! class_exists( StandInInvoiceGateway::class ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		add_filter( 'woocommerce_payment_gateways', array( $this, 'add_stand_in' ) );
		$this->settings();
		WC()->payment_gateways()->init();
	}

	public function tear_down() {
		remove_filter( 'woocommerce_payment_gateways', array( $this, 'add_stand_in' ) );
		$this->gateway_tear_down();
		WC()->payment_gateways()->init();
		parent::tear_down();
	}

	/**
	 * Adds the stand-in to the gateways WooCommerce builds.
	 *
	 * @param string[] $gateways The gateway classes WooCommerce builds.
	 * @return string[]
	 */
	public function add_stand_in( array $gateways ): array {
		$gateways[] = StandInInvoiceGateway::class;
		return $gateways;
	}

	/**
	 * The gateways WooCommerce offers now, keyed by id, with the gateways built again from the stored settings.
	 *
	 * @return array<string, mixed>
	 */
	private function available(): array {
		WC()->payment_gateways()->init();
		return WC()->payment_gateways()->get_available_payment_gateways();
	}

	public function test_guest_sees_the_other_method_and_not_ours() {
		wp_set_current_user( 0 );
		$ids = array_keys( $this->available() );
		$this->assertContains( 'lab_invoice', $ids );
		$this->assertNotContains( 'perfpo_account', $ids );
	}

	public function test_unflagged_customer_sees_the_other_method_and_not_ours() {
		wp_set_current_user( $this->unflagged_customer() );
		$ids = array_keys( $this->available() );
		$this->assertContains( 'lab_invoice', $ids );
		$this->assertNotContains( 'perfpo_account', $ids );
	}

	public function test_flagged_customer_sees_both_and_the_others_keep_their_order() {
		wp_set_current_user( $this->flagged_customer() );
		$with_filter = array_keys( $this->available() );
		$this->assertContains( 'lab_invoice', $with_filter );
		$this->assertContains( 'perfpo_account', $with_filter );

		remove_filter( 'woocommerce_available_payment_gateways', array( Gateway::class, 'filter_available' ) );
		$without_filter = array_keys( $this->available() );
		add_filter( 'woocommerce_available_payment_gateways', array( Gateway::class, 'filter_available' ) );

		$this->assertSame(
			array_values( array_diff( $without_filter, array( 'perfpo_account' ) ) ),
			array_values( array_diff( $with_filter, array( 'perfpo_account' ) ) )
		);
	}

	public function test_choosing_the_other_method_adds_no_error_from_our_validation() {
		wp_set_current_user( $this->unflagged_customer() );
		$this->settings( array( 'po_field' => 'required' ) );
		unset( $_POST['perfpo_po_number'] );

		$errors = new \WP_Error();
		ClassicCheckout::validate( array( 'payment_method' => StandInInvoiceGateway::ID ), $errors );
		$this->assertSame( array(), $errors->get_error_codes() );
	}

	public function test_filter_available_leaves_a_broken_list_from_another_plugin_alone() {
		wp_set_current_user( $this->unflagged_customer() );
		$this->assertSame( 'not a list', Gateway::filter_available( 'not a list' ) );
		$this->assertNull( Gateway::filter_available( null ) );
	}
}
