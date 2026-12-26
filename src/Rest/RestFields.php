<?php
/**
 * The PO number in WooCommerce's REST order responses and schema (SPEC F7, §9 RestFields).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Rest;

use Performant\PurchaseOrders\PoNumber;
use WC_Order;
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
