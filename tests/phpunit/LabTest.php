<?php
/**
 * The purchase-orders lab: store fixture and mail capture (SPEC §12).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use WP_UnitTestCase;

/**
 * Covers tests/fixtures/store/store.php and tests/fixtures/po-lab/po-lab.php.
 */
class LabTest extends WP_UnitTestCase {

	private const OPTIONS = array(
		'woocommerce_checkout_page_id',
		'woocommerce_ship_to_countries',
		'woocommerce_calc_taxes',
		'woocommerce_cheque_settings',
		'woocommerce_coming_soon',
	);

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
	}

	private function run_store( string $action ): void {
		$perfpo_lab_action = $action; // phpcs:ignore VariableAnalysis
		include dirname( __DIR__ ) . '/fixtures/store/store.php';
	}

	public function test_seed_creates_products_users_page_and_settings() {
		$this->run_store( 'seed' );

		$widget = wc_get_product( wc_get_product_id_by_sku( 'lab-widget' ) );
		$this->assertSame( '25.00', $widget->get_regular_price() );
		$this->assertTrue( $widget->get_manage_stock() );
		$this->assertSame( 100, $widget->get_stock_quantity() );
		$this->assertFalse( $widget->is_virtual() );

		$download = wc_get_product( wc_get_product_id_by_sku( 'lab-download' ) );
		$this->assertSame( '10.00', $download->get_regular_price() );
		$this->assertTrue( $download->is_virtual() );
		$this->assertTrue( $download->is_downloadable() );
		$this->assertFalse( $download->get_manage_stock() );

		$sample = wc_get_product( wc_get_product_id_by_sku( 'lab-sample' ) );
		$this->assertSame( '0.00', $sample->get_regular_price() );
		$this->assertFalse( $sample->is_virtual() );

		$roles = array(
			'lab-approved' => 'customer',
			'lab-customer' => 'customer',
			'lab-trade'    => 'lab_trade',
			'lab-manager'  => 'shop_manager',
		);
		foreach ( $roles as $login => $role ) {
			$user = get_user_by( 'login', $login );
			$this->assertNotFalse( $user, $login );
			$this->assertSame( array( $role ), $user->roles, $login );
			$this->assertSame( 'M5H 1J9', get_user_meta( $user->ID, 'billing_postcode', true ) );
		}

		global $wpdb;
		$key = $wpdb->get_blog_prefix() . 'perfpo_approved';
		$this->assertSame( '1', get_user_meta( get_user_by( 'login', 'lab-approved' )->ID, $key, true ) );
		foreach ( array( 'lab-customer', 'lab-trade', 'lab-manager' ) as $login ) {
			$this->assertSame( '', get_user_meta( get_user_by( 'login', $login )->ID, $key, true ), $login );
		}

		$this->assertNotEmpty( wc_get_coupon_id_by_code( 'lab-free' ) );
		$page = get_page_by_path( 'lab-classic-checkout' );
		$this->assertStringContainsString( '[woocommerce_checkout]', $page->post_content );
		$cheque = get_option( 'woocommerce_cheque_settings' );
		$this->assertSame( 'yes', $cheque['enabled'] );
		$this->assertSame( 'disabled', get_option( 'woocommerce_ship_to_countries' ) );
	}

	public function test_remove_leaves_nothing_and_restores_settings() {
		update_option( 'woocommerce_ship_to_countries', 'all' );
		update_option( 'woocommerce_calc_taxes', 'yes' );
		update_option( 'woocommerce_cheque_settings', array( 'enabled' => 'no' ) );
		$before = array();
		foreach ( self::OPTIONS as $name ) {
			$before[ $name ] = get_option( $name );
		}

		$this->run_store( 'seed' );
		update_option( 'polab_mails', array( 'x' ) );
		$this->run_store( 'remove' );

		foreach ( array( 'lab-approved', 'lab-customer', 'lab-trade', 'lab-manager' ) as $login ) {
			$this->assertFalse( get_user_by( 'login', $login ), $login );
		}
		$this->assertNull( get_role( 'lab_trade' ) );
		foreach ( array( 'lab-widget', 'lab-download', 'lab-sample' ) as $sku ) {
			$this->assertSame( 0, wc_get_product_id_by_sku( $sku ), $sku );
		}
		$this->assertSame( 0, wc_get_coupon_id_by_code( 'lab-free' ) );
		$this->assertNull( get_page_by_path( 'lab-classic-checkout' ) );
		foreach ( array( 'polab_mails', 'polab_store', 'polab_checkout_page' ) as $name ) {
			$this->assertFalse( get_option( $name ), $name );
		}
		foreach ( self::OPTIONS as $name ) {
			$this->assertSame( $before[ $name ], get_option( $name ), $name );
		}
	}

	public function test_mail_is_captured_not_sent_and_capped_at_fifty() {
		require_once dirname( __DIR__ ) . '/fixtures/po-lab/po-lab.php';
		delete_option( 'polab_mails' );
		add_action(
			'phpmailer_init',
			function () {
				$this->fail( 'PHPMailer was asked to send.' );
			}
		);

		$this->assertTrue( wp_mail( 'a@example.com', 'S', 'M' ) );
		$mails = get_option( 'polab_mails' );
		$this->assertCount( 1, $mails );
		$this->assertSame( 'a@example.com', $mails[0]['to'] );
		$this->assertSame( 'S', $mails[0]['subject'] );
		$this->assertSame( 'M', $mails[0]['message'] );

		for ( $i = 2; $i <= 51; $i++ ) {
			wp_mail( 'a@example.com', 'S' . $i, 'M' );
		}
		$mails = get_option( 'polab_mails' );
		$this->assertCount( 50, $mails );
		$this->assertSame( 'S2', $mails[0]['subject'] );
		$this->assertSame( 'S51', $mails[49]['subject'] );
		$this->assertSame( 0, did_action( 'phpmailer_init' ) );
	}
}
