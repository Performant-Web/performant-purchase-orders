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
}
