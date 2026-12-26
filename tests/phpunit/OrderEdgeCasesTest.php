<?php
/**
 * What happens to the PO number on an order after it is placed: the same number twice, a deleted customer, a refund
 * and an admin-created order (SPEC §12 edge cases, §7 duplicates, §9 data, F4).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Performant\PurchaseOrders\Admin\OrderScreen;
use Performant\PurchaseOrders\Gateway;
use Performant\PurchaseOrders\OrderMeta;
use WP_UnitTestCase;

require_once __DIR__ . '/GatewayFixtures.php';
require_once ABSPATH . 'wp-admin/includes/user.php';

/**
 * Covers the order edge cases the spec names. No product code: these pin behaviour that already holds.
 */
class OrderEdgeCasesTest extends WP_UnitTestCase {

	use GatewayFixtures;

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
		$this->settings();
	}

	public function tear_down() {
		unset( $_POST['perfpo_po_nonce'] );
		$this->gateway_tear_down();
		parent::tear_down();
	}

	/**
	 * Places an order for the customer through the gateway, as checkout does, with the number in the posted field.
	 *
	 * @param int    $user_id The flagged customer, who must be the current user.
	 * @param string $number  The PO number the buyer typed.
	 * @return int The order id.
	 */
	private function place( int $user_id, string $number ): int {
		wp_set_current_user( $user_id );
		$order                     = $this->order_for( $user_id, $this->product() );
		$_POST['perfpo_po_number'] = $number;
		$result                    = $this->gateway()->process_payment( $order->get_id() );
		$this->assertSame( 'success', $result['result'] );
		return $order->get_id();
	}

	/**
	 * The same number on two orders: both are placed, both keep it, and staff search finds both.
	 */
	public function test_the_same_number_on_two_orders_is_allowed_and_both_are_found() {
		$user   = $this->flagged_customer();
		$first  = $this->place( $user, 'PO-77' );
		$second = $this->place( $user, 'PO-77' );

		$this->assertSame( 'PO-77', perfpo_get_po_number( $first ) );
		$this->assertSame( 'PO-77', perfpo_get_po_number( $second ) );
		$this->assertSame( 'on-hold', wc_get_order( $first )->get_status() );
		$this->assertSame( 'on-hold', wc_get_order( $second )->get_status() );

		OrderScreen::register(); // Plugin::boot() does this only in the admin.
		$hpos = OrderUtil::custom_orders_table_usage_is_enabled();
		$ids  = $hpos
			? array_map(
				'intval',
				(array) wc_get_orders(
					array(
						's'      => 'PO-77',
						'return' => 'ids',
						'limit'  => -1,
					)
				)
			)
			: array_map( 'intval', (array) wc_order_search( 'PO-77' ) );
		sort( $ids );

		$expected = array( $first, $second );
		sort( $expected );
		$this->assertSame( $expected, $ids );
	}

	/**
	 * A customer deleted after ordering: the order keeps its number and its on-hold status.
	 */
	public function test_the_number_survives_the_customer_being_deleted() {
		$user     = $this->flagged_customer();
		$order_id = $this->place( $user, 'PO-78' );

		if ( is_multisite() ) {
			wpmu_delete_user( $user );
		} else {
			wp_delete_user( $user );
		}
		wp_set_current_user( 0 );

		$this->assertSame( 'PO-78', perfpo_get_po_number( $order_id ) );
		$this->assertSame( 'on-hold', wc_get_order( $order_id )->get_status() );
	}

	/**
	 * A full refund of an on-hold order: the number stays, WooCommerce sets the status, and the plugin adds no note.
	 */
	public function test_a_refund_of_an_on_hold_order_keeps_the_number_and_adds_no_note() {
		$user     = $this->flagged_customer();
		$order_id = $this->place( $user, 'PO-79' );
		$before   = $this->note_texts( $order_id );

		$order = wc_get_order( $order_id );
		wc_create_refund(
			array(
				'order_id' => $order_id,
				'amount'   => $order->get_total(),
			)
		);

		$reloaded = wc_get_order( $order_id );
		$this->assertSame( 'PO-79', perfpo_get_po_number( $order_id ) );
		$this->assertSame( 'refunded', $reloaded->get_status() );

		$added = array_diff( $this->note_texts( $order_id ), $before );
		foreach ( $added as $note ) {
			$this->assertStringNotContainsString( 'PO number', $note );
			$this->assertStringNotContainsString( 'Pay on account', $note );
		}
	}

	/**
	 * An admin-created order for an approved customer: staff save a number, the note is added, and the status stays put.
	 */
	public function test_an_admin_created_order_keeps_its_status_when_staff_save_a_number() {
		$customer = $this->flagged_customer();
		$order    = wc_create_order( array( 'customer_id' => $customer ) );
		$order->set_payment_method( Gateway::ID );
		$order->set_status( 'pending' );
		$order->save();
		$order_id = $order->get_id();

		// Grant WooCommerce's capability before the user is loaded: WP_User caches its capabilities.
		get_role( 'shop_manager' )->add_cap( 'edit_shop_orders' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$_POST['perfpo_po_nonce']  = wp_create_nonce( 'perfpo_edit_po_' . $order_id );
		$_POST['perfpo_po_number'] = 'PO-80';
		OrderScreen::save( $order_id, wc_get_order( $order_id ) );

		$reloaded = wc_get_order( $order_id );
		$this->assertSame( 'PO-80', OrderMeta::get( $reloaded ) );
		$this->assertSame( 'pending', $reloaded->get_status() );
		$this->assert_note( 'PO number changed from none to PO-80.', $order_id );
	}
}
