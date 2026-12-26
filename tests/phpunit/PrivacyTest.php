<?php
/**
 * The PO number in WooCommerce's order export and anonymisation, and the approval's exporter and eraser (SPEC §13).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Approval;
use Performant\PurchaseOrders\OrderMeta;
use Performant\PurchaseOrders\Privacy;
use WC_Order;
use WC_Privacy_Erasers;
use WC_Privacy_Exporters;
use WP_UnitTestCase;

/**
 * Covers Privacy.
 */
class PrivacyTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'WC' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce (bin/dev up with WOOCOMMERCE=on).' );
		}
		// WooCommerce loads these only when the privacy tools run.
		include_once WC()->plugin_path() . '/includes/class-wc-privacy-erasers.php';
		include_once WC()->plugin_path() . '/includes/class-wc-privacy-exporters.php';
	}

	private function customer( $email ) {
		return self::factory()->user->create(
			array(
				'role'       => 'customer',
				'user_email' => $email,
			)
		);
	}

	private function order_for( $user_id, $email, $number ) {
		$order = wc_create_order( array( 'customer_id' => $user_id ) );
		$order->set_billing_email( $email );
		OrderMeta::set( $order, $number );
		$order->save();
		return $order;
	}

	/**
	 * The rows of WooCommerce's order export for this order.
	 *
	 * @param string   $email The customer's email.
	 * @param WC_Order $order The order.
	 * @return array<string, mixed> Label => value.
	 */
	private function exported_rows( $email, $order ) {
		$export = WC_Privacy_Exporters::order_data_exporter( $email, 1 );
		foreach ( $export['data'] as $item ) {
			if ( 'order-' . $order->get_id() === $item['item_id'] ) {
				return wp_list_pluck( $item['data'], 'value', 'name' );
			}
		}
		$this->fail( 'The order is not in the export.' );
	}

	public function test_the_order_export_includes_the_number_only_when_the_order_has_one() {
		$email   = 'buyer@example.com';
		$user_id = $this->customer( $email );
		$with    = $this->order_for( $user_id, $email, 'PO-5520' );
		$without = $this->order_for( $user_id, $email, '' );

		$rows = $this->exported_rows( $email, $with );
		$this->assertSame( 'PO-5520', $rows['Purchase order number'] ?? null );
		$this->assertArrayNotHasKey( 'Purchase order number', $this->exported_rows( $email, $without ) );
	}

	public function test_the_exporter_is_registered() {
		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook.
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook.
		$this->assertSame( array( Privacy::class, 'export_approval' ), $exporters['performant-purchase-orders']['callback'] );
		$this->assertSame( array( Privacy::class, 'erase_approval' ), $erasers['performant-purchase-orders']['callback'] );
	}

	public function test_the_exporter_exports_the_flag_and_nothing_for_an_unflagged_customer() {
		$flagged = $this->customer( 'flagged@example.com' );
		$this->customer( 'plain@example.com' );
		update_user_meta( $flagged, Approval::meta_key(), '1' );

		$export = Privacy::export_approval( 'flagged@example.com' );
		$this->assertTrue( $export['done'] );
		$this->assertCount( 1, $export['data'] );
		$this->assertSame( 'perfpo-approval', $export['data'][0]['group_id'] );
		$this->assertSame( 'Pay on account', $export['data'][0]['group_label'] );
		$this->assertSame( 'perfpo-approval-' . $flagged, $export['data'][0]['item_id'] );
		$this->assertSame(
			array(
				array(
					'name'  => 'Approved to pay on account',
					'value' => 'Yes',
				),
			),
			$export['data'][0]['data']
		);

		$this->assertSame(
			array(
				'data' => array(),
				'done' => true,
			),
			Privacy::export_approval( 'plain@example.com' )
		);
		$this->assertSame( array(), Privacy::export_approval( 'nobody@example.com' )['data'] );
	}

	public function test_the_eraser_removes_the_flag_without_a_logged_in_store_manager() {
		$flagged = $this->customer( 'flagged@example.com' );
		$this->customer( 'plain@example.com' );
		update_user_meta( $flagged, Approval::meta_key(), '1' );
		wp_set_current_user( 0 );

		$erased = Privacy::erase_approval( 'flagged@example.com' );
		$this->assertTrue( $erased['items_removed'] );
		$this->assertTrue( $erased['done'] );
		$this->assertSame( array(), $erased['messages'] );
		$this->assertFalse( Approval::is_flagged( $flagged ) );

		$this->assertFalse( Privacy::erase_approval( 'plain@example.com' )['items_removed'] );
		$this->assertFalse( Privacy::erase_approval( 'nobody@example.com' )['items_removed'] );
	}

	public function test_erasing_on_site_a_leaves_the_flag_on_site_b() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: bin/check runs it in the multisite PHPUnit run.' );
		}
		$site_b   = self::factory()->blog->create();
		$customer = $this->customer( 'both@example.com' );
		update_user_meta( $customer, Approval::meta_key(), '1' );
		switch_to_blog( $site_b );
		update_user_meta( $customer, Approval::meta_key(), '1' );
		restore_current_blog();

		$this->assertTrue( Privacy::erase_approval( 'both@example.com' )['items_removed'] );
		$this->assertFalse( Approval::is_flagged( $customer ) );

		switch_to_blog( $site_b );
		$this->assertTrue( Approval::is_flagged( $customer ) );
		restore_current_blog();
	}

	public function test_anonymising_an_order_removes_its_number_and_leaves_another_customers() {
		$order = $this->order_for( $this->customer( 'a@example.com' ), 'a@example.com', 'PO-5520' );
		$other = $this->order_for( $this->customer( 'b@example.com' ), 'b@example.com', 'PO-7000' );

		WC_Privacy_Erasers::remove_order_personal_data( $order );

		$reloaded = wc_get_order( $order->get_id() );
		$this->assertFalse( $reloaded->meta_exists( OrderMeta::KEY ) );
		$this->assertSame( 'PO-7000', OrderMeta::get( wc_get_order( $other->get_id() ) ) );
	}
}
