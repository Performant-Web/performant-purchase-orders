<?php
/**
 * The gateway's registration, settings and availability (SPEC F1, F6, §9 Gateway).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Gateway;
use Performant\PurchaseOrders\Settings;
use WP_UnitTestCase;

require_once __DIR__ . '/GatewayFixtures.php';

/**
 * Covers Gateway apart from process_payment().
 */
class GatewayTest extends WP_UnitTestCase {

	use GatewayFixtures;

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
	}

	public function tear_down() {
		$this->gateway_tear_down();
		WC()->payment_gateways()->init();
		parent::tear_down();
	}

	/**
	 * The ids WooCommerce offers now, with the gateways built again from the stored settings.
	 *
	 * @return string[]
	 */
	private function available_ids(): array {
		WC()->payment_gateways()->init();
		return array_keys( WC()->payment_gateways()->get_available_payment_gateways() );
	}

	public function test_registered_with_woocommerce() {
		WC()->payment_gateways()->init();
		$gateways = WC()->payment_gateways()->payment_gateways();
		$this->assertArrayHasKey( 'perfpo_account', $gateways );
		$this->assertInstanceOf( Gateway::class, $gateways['perfpo_account'] );
	}

	public function test_form_fields_and_supports() {
		$gateway = $this->gateway();
		$this->assertSame( Settings::form_fields(), $gateway->form_fields );
		$this->assertFalse( $gateway->supports( 'refunds' ) );
		$this->assertTrue( $gateway->supports( 'products' ) );
		$this->assertSame( 'Pay on account', $gateway->method_title );
	}

	public function test_title_follows_the_stored_setting() {
		$this->assertSame( 'Pay on account', $this->gateway()->get_title() );
		$this->settings( array( 'title' => 'Trade account' ) );
		$this->assertSame( 'Trade account', $this->gateway()->get_title() );
	}

	public function test_disabled_is_available_for_no_one() {
		$this->settings( array( 'enabled' => 'no' ) );
		wp_set_current_user( $this->flagged_customer() );
		$this->assertNotContains( 'perfpo_account', $this->available_ids() );
		wp_set_current_user( 1 );
		$this->assertNotContains( 'perfpo_account', $this->available_ids() );
	}

	public function test_enabled_is_available_only_for_a_flagged_customer() {
		$this->settings();
		$this->assertNotContains( 'perfpo_account', $this->available_ids(), 'guest' );

		wp_set_current_user( $this->unflagged_customer() );
		$this->assertNotContains( 'perfpo_account', $this->available_ids(), 'unflagged' );

		wp_set_current_user( $this->flagged_customer() );
		$this->assertContains( 'perfpo_account', $this->available_ids(), 'flagged' );
	}

	public function test_filter_available_removes_it_for_an_unflagged_customer() {
		$this->settings();
		$gateway = $this->gateway();
		$list    = array(
			'cheque'         => 'other',
			'perfpo_account' => $gateway,
		);

		wp_set_current_user( $this->unflagged_customer() );
		$this->assertSame( array( 'cheque' => 'other' ), Gateway::filter_available( $list ) );

		wp_set_current_user( $this->flagged_customer() );
		$this->assertSame( $list, Gateway::filter_available( $list ) );
	}

	public function test_terms_too_long_keeps_the_stored_terms() {
		$this->settings( array( 'terms' => 'Net 30.' ) );
		include_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';

		$this->assertSame( 'Net 60.', $this->gateway()->validate_terms_field( 'terms', 'Net 60.' ) );

		$kept = $this->gateway()->validate_terms_field( 'terms', str_repeat( 'a', 501 ) );
		$this->assertSame( 'Net 30.', $kept );

		ob_start();
		\WC_Admin_Settings::show_messages();
		$this->assertStringContainsString( 'The terms text can be up to 500 characters.', (string) ob_get_clean() );
	}
}
