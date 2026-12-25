<?php
/**
 * Pay on account on the block checkout: the payment-method registration, the Store API data and its validation
 * (SPEC F1, F2, F3, §9 BlockCheckout).
 *
 * Loaded only when WooCommerce is active (Plugin::boot() checks first), since it extends WooCommerce's class.
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Checkout;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Payments\PaymentContext;
use Automattic\WooCommerce\StoreApi\Payments\PaymentResult;
use Performant\PurchaseOrders\Eligibility;
use Performant\PurchaseOrders\Gateway;
use Performant\PurchaseOrders\PoNumber;
use Performant\PurchaseOrders\Settings;

/**
 * The block payment method type, and the two Store API checks.
 */
final class BlockCheckout extends AbstractPaymentMethodType {

	/**
	 * The script that renders the terms and the field on the block checkout.
	 */
	const SCRIPT = 'perfpo-checkout-block';

	/**
	 * The method's name: the gateway's id.
	 *
	 * @var string
	 */
	protected $name = Gateway::ID;

	/**
	 * On woocommerce_blocks_payment_method_type_registration.
	 *
	 * @param mixed $registry WooCommerce's payment method registry.
	 */
	public static function register( $registry ): void {
		if ( $registry instanceof PaymentMethodRegistry ) {
			$registry->register( new self() );
		}
	}

	/**
	 * Nothing to read up front: Settings is read when asked.
	 *
	 * @return void
	 */
	public function initialize() {
	}

	/**
	 * Whether the block checkout offers the method: the same rule as everywhere (§9, one place).
	 *
	 * @return bool
	 */
	public function is_active() {
		return Eligibility::allowed();
	}

	/**
	 * Registers the script, once. WooCommerce enqueues it only where the cart or checkout block renders (§10).
	 *
	 * @return string[]
	 */
	public function get_payment_method_script_handles() {
		if ( ! wp_script_is( self::SCRIPT, 'registered' ) ) {
			/**
			 * The script's URL: plugins_url() never returns an empty string.
			 *
			 * @var non-empty-string $src
			 */
			$src = plugins_url( 'assets/checkout-block.js', PERFPO_FILE );
			wp_register_script(
				self::SCRIPT,
				$src,
				array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-i18n' ),
				PERFPO_VERSION,
				true
			);
			wp_set_script_translations( self::SCRIPT, 'performant-purchase-orders' );
		}
		return array( self::SCRIPT );
	}

	/**
	 * What the script needs. The terms are plain text; the script builds text nodes, never HTML (§13).
	 *
	 * @return array<string, mixed>
	 */
	public function get_payment_method_data() {
		return array(
			'title'     => Settings::title(),
			'terms'     => Settings::terms(),
			'required'  => Settings::po_required(),
			'maxLength' => PoNumber::max_length(),
			'supports'  => array( 'products' ),
		);
	}

	/**
	 * On woocommerce_rest_checkout_process_payment_with_context, before WooCommerce's legacy handler (999) calls
	 * Gateway::process_payment(), which checks both again. The browser's check is a convenience only (Must never 4).
	 * WooCommerce returns the message as a 400 payment error to the block's payment area.
	 *
	 * @param PaymentContext $context The payment method and its data.
	 * @param PaymentResult  $result  The result; left alone.
	 * @throws RouteException When the customer is not allowed or the number is refused.
	 */
	public static function process_payment( PaymentContext $context, PaymentResult &$result ): void {
		if ( Gateway::ID !== $context->payment_method ) {
			return;
		}
		if ( ! Eligibility::allowed() ) {
			throw new RouteException( 'perfpo_payment_error', esc_html( Gateway::not_available_message() ), 400 );
		}

		$number = PoNumber::validate( $context->payment_data['perfpo_po_number'] ?? '', Settings::po_required() );
		if ( is_wp_error( $number ) ) {
			throw new RouteException( 'perfpo_payment_error', esc_html( $number->get_error_message() ), 400 );
		}
	}

	/**
	 * On rest_request_before_callbacks: a Store API checkout naming Pay on account from someone not allowed is refused
	 * with the F1 message before the Store API sets the method on any order. Every other request passes untouched.
	 *
	 * @param mixed            $response The response so far, usually null.
	 * @param mixed            $handler  The route's handler.
	 * @param \WP_REST_Request $request  The request.
	 * @return mixed
	 */
	public static function refuse_forged( $response, $handler, \WP_REST_Request $request ) {
		if ( 'POST' !== $request->get_method()
			|| 1 !== preg_match( '#^/wc/store(/v\d+)?/checkout$#', $request->get_route() )
			|| Gateway::ID !== $request->get_param( 'payment_method' )
			|| Eligibility::allowed()
		) {
			return $response;
		}
		return new \WP_Error( 'perfpo_not_available', Gateway::not_available_message(), array( 'status' => 400 ) );
	}
}
