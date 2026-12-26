<?php
/**
 * The PO number in WooCommerce's REST order responses and schema (SPEC F7, read half).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests\Rest;

use Performant\PurchaseOrders\OrderMeta;
use WC_Order;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rest\RestFields through rest_do_request on /wc/v3/orders, on whichever storage the run uses.
 */
class RestFieldsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		// The REST server may have been built before this plugin's hook ran in an earlier test.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's own global.
		$GLOBALS['wp_rest_server'] = null;

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		// The test site may not have WooCommerce's order capabilities on its roles.
		foreach ( array( 'read_private_shop_orders', 'edit_shop_orders', 'edit_others_shop_orders', 'publish_shop_orders' ) as $cap ) {
			get_user_by( 'id', $admin )->add_cap( $cap );
		}
		wp_set_current_user( $admin );
	}

	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's own global.
		remove_all_filters( 'perfpo_order_po_number' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function order( string $number = '' ): WC_Order {
		$order = new WC_Order();
		OrderMeta::set( $order, $number );
		$order->save();
		return $order;
	}

	private function get( string $route, string $method = 'GET' ) {
		return rest_do_request( new WP_REST_Request( $method, $route ) );
	}

	public function test_field_is_in_the_schema() {
		$data = $this->get( '/wc/v3/orders', 'OPTIONS' )->get_data();
		$prop = $data['schema']['properties']['perfpo_po_number'];
		$this->assertSame( 'string', $prop['type'] );
		$this->assertSame( array( 'view', 'edit' ), $prop['context'] );
		$this->assertSame( 'Purchase order number.', $prop['description'] );
		$this->assertSame( \Performant\PurchaseOrders\PoNumber::max_length(), $prop['maxLength'] );
	}

	public function test_single_order_returns_the_number_or_an_empty_string() {
		$with    = $this->order( 'PO-1' );
		$without = $this->order();
		$res     = $this->get( '/wc/v3/orders/' . $with->get_id() );
		$this->assertSame( 200, $res->get_status(), wp_json_encode( $res->get_data() ) );
		$this->assertSame( 'PO-1', $res->get_data()['perfpo_po_number'] );
		$this->assertSame( '', $this->get( '/wc/v3/orders/' . $without->get_id() )->get_data()['perfpo_po_number'] );
	}

	public function test_list_returns_the_field_on_every_order() {
		$this->order( 'PO-A' );
		$this->order();
		$rows = json_decode( wp_json_encode( $this->get( '/wc/v3/orders' )->get_data() ), true );
		$this->assertGreaterThanOrEqual( 2, count( $rows ) );
		foreach ( $rows as $row ) {
			$this->assertArrayHasKey( 'perfpo_po_number', $row );
		}
		$this->assertContains( 'PO-A', wp_list_pluck( $rows, 'perfpo_po_number' ) );
	}

	public function test_the_filter_applies() {
		$order = $this->order( 'PO-1' );
		add_filter(
			'perfpo_order_po_number',
			static function () {
				return 'FILTERED';
			}
		);
		$this->assertSame( 'FILTERED', $this->get( '/wc/v3/orders/' . $order->get_id() )->get_data()['perfpo_po_number'] );
	}

	public function test_a_user_who_cannot_read_orders_gets_woocommerces_refusal() {
		$order = $this->order( 'PO-SECRET' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		foreach ( array( '/wc/v3/orders/' . $order->get_id(), '/wc/v3/orders' ) as $route ) {
			$response = $this->get( $route );
			$this->assertContains( $response->get_status(), array( 401, 403 ) );
			$this->assertStringNotContainsString( 'perfpo_po_number', wp_json_encode( $response->get_data() ) );
			$this->assertStringNotContainsString( 'PO-SECRET', wp_json_encode( $response->get_data() ) );
		}
	}

	public function test_no_query_parameter_is_added() {
		$data = $this->get( '/wc/v3/orders', 'OPTIONS' )->get_data();
		foreach ( array_keys( $data['endpoints'][0]['args'] ) as $key ) {
			$this->assertStringStartsNotWith( 'perfpo_', $key );
		}
	}

	private function write( string $method, string $route, array $params ) {
		$request = new WP_REST_Request( $method, $route );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $params ) );
		return rest_do_request( $request );
	}

	private function notes( int $id ): array {
		return wp_list_pluck( wc_get_order_notes( array( 'order_id' => $id ) ), 'content' );
	}

	public function test_update_saves_the_number_with_note_and_action() {
		$order = $this->order( 'A' );
		$calls = array();
		add_action(
			'perfpo_po_number_saved',
			static function ( $o, $old, $new_number ) use ( &$calls ) {
				$calls[] = array( $old, $new_number );
			},
			10,
			3
		);
		$response = $this->write( 'PUT', '/wc/v3/orders/' . $order->get_id(), array( 'perfpo_po_number' => 'B' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'B', $response->get_data()['perfpo_po_number'] );
		$this->assertSame( 'B', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
		$this->assertContains( 'PO number changed from A to B.', $this->notes( $order->get_id() ) );
		$this->assertSame( array( array( 'A', 'B' ) ), $calls );
	}

	public function test_create_saves_the_number_with_note() {
		$response = $this->write( 'POST', '/wc/v3/orders', array( 'perfpo_po_number' => 'N-1' ) );
		$this->assertSame( 201, $response->get_status() );
		$id = $response->get_data()['id'];
		$this->assertSame( 'N-1', OrderMeta::get( wc_get_order( $id ) ) );
		$this->assertContains( 'PO number changed from none to N-1.', $this->notes( $id ) );
	}

	public function test_absent_field_changes_nothing() {
		$order = $this->order( 'A' );
		$this->write( 'PUT', '/wc/v3/orders/' . $order->get_id(), array( 'customer_note' => 'x' ) );
		$this->assertSame( 'A', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( array(), $this->notes( $order->get_id() ) );
	}

	public function test_same_value_adds_no_note() {
		$order = $this->order( 'A' );
		$this->write( 'PUT', '/wc/v3/orders/' . $order->get_id(), array( 'perfpo_po_number' => 'A' ) );
		$this->assertSame( array(), $this->notes( $order->get_id() ) );
	}

	public function test_empty_string_clears_even_when_required() {
		update_option( 'woocommerce_perfpo_account_settings', array( 'po_field' => 'required' ) );
		$order    = $this->order( 'A' );
		$response = $this->write( 'PUT', '/wc/v3/orders/' . $order->get_id(), array( 'perfpo_po_number' => '' ) );
		delete_option( 'woocommerce_perfpo_account_settings' );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
		$this->assertContains( 'PO number changed from A to none.', $this->notes( $order->get_id() ) );
	}

	public function test_invalid_numbers_are_refused_and_nothing_changes() {
		$order = $this->order( 'A' );
		foreach ( array( str_repeat( 'x', 51 ), "a\nb", '<b>' ) as $bad ) {
			$response = $this->write( 'PUT', '/wc/v3/orders/' . $order->get_id(), array( 'perfpo_po_number' => $bad ) );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( \Performant\PurchaseOrders\PoNumber::invalid_message(), $response->get_data()['message'] );
			$this->assertStringNotContainsString( trim( $bad ), wp_json_encode( $response->get_data() ) );
			$this->assertSame( 'A', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
			$this->assertSame( array(), $this->notes( $order->get_id() ) );

			$created = $this->write( 'POST', '/wc/v3/orders', array( 'perfpo_po_number' => $bad ) );
			$this->assertSame( 400, $created->get_status() );
		}
		$args = array(
			'limit'  => -1,
			'return' => 'ids',
		);
		$this->assertCount( 1, wc_get_orders( $args ) );
	}

	public function test_users_without_edit_rights_get_woocommerces_refusal() {
		$order = $this->order( 'A' );
		foreach ( array( 'customer', 'subscriber' ) as $role ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$response = $this->write( 'PUT', '/wc/v3/orders/' . $order->get_id(), array( 'perfpo_po_number' => 'Z' ) );
			$this->assertContains( $response->get_status(), array( 401, 403 ) );
			$this->assertContains( $this->write( 'POST', '/wc/v3/orders', array( 'perfpo_po_number' => 'Z' ) )->get_status(), array( 401, 403 ) );
		}
		$this->assertSame( 'A', OrderMeta::get( wc_get_order( $order->get_id() ) ) );
	}
}
