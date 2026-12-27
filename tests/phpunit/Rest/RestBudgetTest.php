<?php
/**
 * The query cost of the PO number on the REST orders endpoints (SPEC F7, §10).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests\Rest;

use Performant\PurchaseOrders\OrderMeta;
use Performant\PurchaseOrders\Rest\RestFields;
use WC_Order;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Budget test: queries counted with $wpdb->num_queries around rest_do_request().
 */
class RestBudgetTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		foreach ( array( 'read_private_shop_orders', 'edit_shop_orders', 'edit_others_shop_orders', 'publish_shop_orders' ) as $cap ) {
			get_user_by( 'id', $admin )->add_cap( $cap );
		}
		wp_set_current_user( $admin );
		$this->fresh_server();
	}

	public function tear_down() {
		$this->fresh_server();
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function fresh_server(): void {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- WordPress's own global.
	}

	private function order( string $number ): WC_Order {
		$order = new WC_Order();
		OrderMeta::set( $order, $number );
		$order->save();
		return $order;
	}

	/**
	 * Queries one request costs.
	 *
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $params Query (GET) or JSON body.
	 */
	private function cost( string $method, string $route, array $params = array() ): int {
		global $wpdb;
		$this->fresh_server();
		$request = new WP_REST_Request( $method, $route );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( wp_json_encode( $params ) );
		}
		$before   = $wpdb->num_queries;
		$response = rest_do_request( $request );
		$used     = $wpdb->num_queries - $before;
		$this->assertLessThan( 300, $response->get_status() );
		return $used;
	}

	/**
	 * Takes the plugin's REST hooks off, as if the plugin were not there.
	 */
	private function without_plugin(): void {
		remove_filter( 'rest_pre_dispatch', array( \Performant\PurchaseOrders\Plugin::class, 'load_rest_fields' ), 10 );
		remove_filter( 'woocommerce_rest_prepare_shop_order_object', array( RestFields::class, 'add_to_response' ) );
		remove_filter( 'rest_endpoints', array( RestFields::class, 'defer_validation' ) );
		remove_filter( 'woocommerce_rest_pre_insert_shop_order_object', array( RestFields::class, 'validate_request' ) );
		remove_filter( 'woocommerce_rest_insert_shop_order_object', array( RestFields::class, 'record_from_request' ) );
		remove_filter( 'woocommerce_rest_pre_insert_shop_order_object', array( RestFields::class, 'set_from_request' ), 20 );
	}

	public function test_listing_orders_adds_no_query() {
		for ( $i = 0; $i < 50; $i++ ) {
			$this->order( 'PO-' . $i );
		}
		$params = array( 'per_page' => 50 );
		$this->cost( 'GET', '/wc/v3/orders', $params ); // Loads the plugin's REST hooks and warms what both runs share.
		wp_cache_flush();
		$with = $this->cost( 'GET', '/wc/v3/orders', $params );

		$this->without_plugin();
		wp_cache_flush();
		$without = $this->cost( 'GET', '/wc/v3/orders', $params );

		$this->assertSame( $without, $with, 'Listing 50 orders costs no query more with the field.' );
	}

	public function test_a_number_change_costs_the_measured_extra_queries() {
		$a = $this->order( 'A' );
		$b = $this->order( 'A' );
		$this->cost( 'PUT', '/wc/v3/orders/' . $a->get_id(), array( 'customer_note' => 'warm' ) );

		$with = $this->cost( 'PUT', '/wc/v3/orders/' . $a->get_id(), array( 'perfpo_po_number' => 'B' ) );
		$this->without_plugin();
		$without = $this->cost( 'PUT', '/wc/v3/orders/' . $b->get_id(), array( 'customer_note' => 'x' ) );

		$this->assertSame( 3, $with - $without, 'A number change: the meta write and the note, comment counting deferred (SPEC §10).' );
	}

	/**
	 * Takes the five RestFields hooks off, leaving the plugin's rest_pre_dispatch loader in place.
	 */
	private function without_rest_fields_hooks(): void {
		remove_filter( 'woocommerce_rest_prepare_shop_order_object', array( RestFields::class, 'add_to_response' ) );
		remove_filter( 'rest_endpoints', array( RestFields::class, 'defer_validation' ) );
		remove_filter( 'woocommerce_rest_pre_insert_shop_order_object', array( RestFields::class, 'validate_request' ) );
		remove_filter( 'woocommerce_rest_insert_shop_order_object', array( RestFields::class, 'record_from_request' ) );
		remove_filter( 'woocommerce_rest_pre_insert_shop_order_object', array( RestFields::class, 'set_from_request' ), 20 );
	}

	/**
	 * Whether RestFields has put its hooks on WooCommerce's order responses and requests.
	 */
	private function rest_fields_hooks_registered(): bool {
		return has_filter( 'woocommerce_rest_prepare_shop_order_object', array( RestFields::class, 'add_to_response' ) ) !== false
			|| has_filter( 'rest_endpoints', array( RestFields::class, 'defer_validation' ) ) !== false
			|| has_filter( 'woocommerce_rest_pre_insert_shop_order_object', array( RestFields::class, 'validate_request' ) ) !== false
			|| has_filter( 'woocommerce_rest_insert_shop_order_object', array( RestFields::class, 'record_from_request' ) ) !== false
			|| has_filter( 'woocommerce_rest_pre_insert_shop_order_object', array( RestFields::class, 'set_from_request' ) ) !== false;
	}

	/**
	 * Asserts on hooks rather than on whether the class is loaded: a class loaded by an earlier test stays loaded
	 * for the whole PHP process, so only the hooks show what this request did.
	 */
	public function test_another_namespace_loads_none_of_our_rest_code() {
		$this->without_rest_fields_hooks();
		$loaded_before = class_exists( RestFields::class, false );

		$this->cost( 'GET', '/wp/v2/posts' );

		$this->assertFalse( $this->rest_fields_hooks_registered(), 'A request to another namespace registers none of RestFields\' hooks.' );
		if ( ! $loaded_before ) {
			$this->assertFalse( class_exists( RestFields::class, false ), 'A request to another namespace does not load RestFields.' );
		}
	}

	public function test_an_orders_request_registers_the_rest_fields_hooks() {
		$this->without_rest_fields_hooks();
		$this->assertFalse( $this->rest_fields_hooks_registered(), 'Setup: the hooks were removed.' );

		$this->cost( 'GET', '/wc/v3/orders', array( 'per_page' => 1 ) );

		$this->assertTrue( $this->rest_fields_hooks_registered(), 'An orders request registers RestFields, so the namespace test above can fail.' );
	}
}
