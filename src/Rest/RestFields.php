<?php
/**
 * The PO number in WooCommerce's REST order responses and schema (SPEC F7, §9 RestFields).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Rest;

use Performant\PurchaseOrders\OrderMeta;
use Performant\PurchaseOrders\PoNumber;
use WC_Order;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Adds perfpo_po_number to the wc/v3 orders endpoints. No route, no query parameter, no permission check of
 * our own: WooCommerce's read check runs before the response is prepared (SPEC §7).
 */
final class RestFields {

	/**
	 * The field name.
	 */
	public const FIELD = 'perfpo_po_number';

	/**
	 * The number the order had before this request set it, until the note is recorded. One request handles one
	 * order, and WooCommerce may reload the order object between the two hooks, so it is not keyed by object.
	 *
	 * @var string|null
	 */
	private static $old = null;

	/**
	 * Hooked on rest_api_init: the schema (OPTIONS and the orders' schema) and the response filter.
	 *
	 * WooCommerce has no order-schema filter; register_rest_field() is the supported way into it. The value is
	 * not given by a get_callback (that would only see the formatted array and reload the order), so the
	 * response filter, which has the order object, adds it.
	 */
	public static function register(): void {
		register_rest_field(
			'shop_order',
			self::FIELD,
			array(
				'schema' => array(
					'description' => __( 'Purchase order number.', 'performant-purchase-orders' ),
					'type'        => 'string',
					'context'     => array( 'view', 'edit' ),
					'maxLength'   => PoNumber::max_length(),
				),
			)
		);
		add_filter( 'woocommerce_rest_prepare_shop_order_object', array( self::class, 'add_to_response' ), 10, 3 );
		add_filter( 'rest_endpoints', array( self::class, 'defer_validation' ) );
		add_filter( 'woocommerce_rest_pre_insert_shop_order_object', array( self::class, 'validate_request' ), 10, 2 );
		add_filter( 'woocommerce_rest_pre_insert_shop_order_object', array( self::class, 'set_from_request' ), 20, 2 );
		add_action( 'woocommerce_rest_insert_shop_order_object', array( self::class, 'record_from_request' ), 10, 1 );
	}

	/**
	 * Let our own check word the refusal: the schema's maxLength would otherwise fail first, with WordPress's
	 * generic "Invalid parameter(s)" message. validate_request() still refuses every bad number.
	 *
	 * @param mixed $endpoints The REST routes.
	 * @return mixed
	 */
	public static function defer_validation( $endpoints ) {
		if ( ! is_array( $endpoints ) ) {
			return $endpoints;
		}
		foreach ( $endpoints as $route => $handlers ) {
			if ( 0 !== strpos( (string) $route, '/wc/v3/orders' ) || ! is_array( $handlers ) ) {
				continue;
			}
			foreach ( $handlers as $i => $handler ) {
				if ( is_array( $handler ) && isset( $handler['args'][ self::FIELD ] ) ) {
					$endpoints[ $route ][ $i ]['args'][ self::FIELD ]['validate_callback'] = '__return_true';
				}
			}
		}
		return $endpoints;
	}

	/**
	 * Before WooCommerce saves: refuse a bad number, so nothing is saved and no order is created.
	 *
	 * WooCommerce's own permission check has already run. A missing field changes nothing; "" clears the number
	 * (not required, as on the order screen, SPEC §15 question 6).
	 *
	 * @param mixed $order   The order being prepared.
	 * @param mixed $request The request.
	 * @return mixed The order, or a WP_Error with status 400.
	 */
	public static function validate_request( $order, $request = null ) {
		if ( ! $request instanceof WP_REST_Request || ! isset( $request[ self::FIELD ] ) ) {
			return $order;
		}
		if ( is_wp_error( PoNumber::validate( $request[ self::FIELD ], false ) ) ) {
			return new WP_Error( 'perfpo_po_invalid', PoNumber::invalid_message(), array( 'status' => 400 ) );
		}
		return $order;
	}

	/**
	 * Before WooCommerce saves: set the number on the order object, so its own single save writes it (no second
	 * save and reload, SPEC §10). The old number is kept for the note recorded after the save.
	 *
	 * @param mixed $order   The order being prepared.
	 * @param mixed $request The request.
	 * @return mixed
	 */
	public static function set_from_request( $order, $request = null ) {
		if ( ! $order instanceof WC_Order || ! $request instanceof WP_REST_Request || ! isset( $request[ self::FIELD ] ) ) {
			return $order;
		}
		$number = PoNumber::validate( $request[ self::FIELD ], false );
		if ( is_string( $number ) ) {
			self::$old = OrderMeta::get( $order );
			OrderMeta::set( $order, $number );
		}
		return $order;
	}

	/**
	 * After WooCommerce saved the order: the note and the action for a changed number (OrderMeta::record_change()).
	 *
	 * @param mixed $order   The saved order.
	 */
	public static function record_from_request( $order ): void {
		if ( ! $order instanceof WC_Order || null === self::$old ) {
			return;
		}
		$old       = self::$old;
		self::$old = null;
		OrderMeta::record_change( $order, $old, OrderMeta::get( $order ) );
	}

	/**
	 * Put the number into an order response.
	 *
	 * @param mixed $response The WP_REST_Response WooCommerce prepared.
	 * @param mixed $order    The order object.
	 * @param mixed $request  The request.
	 * @return mixed
	 */
	public static function add_to_response( $response, $order, $request = null ) {
		if ( ! $response instanceof WP_REST_Response || ! $order instanceof WC_Order ) {
			return $response;
		}
		$context = $request instanceof WP_REST_Request && ! empty( $request['context'] ) ? $request['context'] : 'view';
		if ( ! in_array( $context, array( 'view', 'edit' ), true ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( is_array( $data ) ) {
			$data[ self::FIELD ] = perfpo_get_po_number( $order );
			$response->set_data( $data );
		}
		return $response;
	}
}
