<?php
/**
 * Plugin entry point.
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::maybe_upgrade();

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		// WordPress blocks activation without WooCommerce (Requires Plugins), but WooCommerce can be older
		// than the floor or deactivated later: then a notice on the Plugins screen and a clean stop (SPEC §14).
		// The message is translated when the notice renders: translating at plugins_loaded is too early.
		if ( ! Requirements::woocommerce_is_met( defined( 'WC_VERSION' ) ? WC_VERSION : null ) ) {
			add_action( 'admin_notices', array( Requirements::class, 'render_woocommerce_notice' ) );
			return;
		}

		add_action( 'admin_init', array( Lifecycle::class, 'privacy_policy' ) );

		// The section in Site Health → Info; it adds nothing to pages that don't build that screen (SPEC §10).
		Diagnostics::register();

		// Gateway.php loads only when WooCommerce builds its gateway list (Must never 8).
		add_filter( 'woocommerce_payment_gateways', array( self::class, 'register_gateway' ) );
		add_filter( 'woocommerce_available_payment_gateways', array( Gateway::class, 'filter_available' ) );

		// Before WooCommerce creates the order, so a refused classic checkout leaves no order (F1, F2).
		add_action( 'woocommerce_after_checkout_validation', array( Checkout\ClassicCheckout::class, 'validate' ), 10, 2 );

		// The block checkout: the method, the payment step (before WooCommerce's legacy handler at 999), and a
		// forged Store API checkout refused before it touches an order (F1, F2).
		add_action( 'woocommerce_blocks_payment_method_type_registration', array( Checkout\BlockCheckout::class, 'register' ) );
		add_action( 'woocommerce_rest_checkout_process_payment_with_context', array( Checkout\BlockCheckout::class, 'process_payment' ), 10, 2 );
		add_filter( 'rest_request_before_callbacks', array( Checkout\BlockCheckout::class, 'refuse_forged' ), 10, 3 );

		// The number and the terms on the order pages and in the emails (F3).
		Display::register();

		// The number in WooCommerce's order export and anonymisation; the approval's exporter and eraser (SPEC 13).
		Privacy::register();

		// The PO number in WooCommerce's REST order responses (F7). rest_api_init runs for every REST request, so
		// RestFields loads only when a request for the orders endpoints is about to be dispatched (SPEC §10).
		add_filter( 'rest_pre_dispatch', array( self::class, 'load_rest_fields' ), 10, 3 );

		// The PO number box on the order edit screen (F4).
		if ( is_admin() ) {
			Admin\OrderScreen::register();
			Admin\UserScreens::register();
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfpo_loaded' );
	}

	/**
	 * Add Pay on account to WooCommerce's payment methods.
	 *
	 * @param mixed $gateways The gateway classes or objects WooCommerce knows.
	 * @return mixed
	 */
	public static function register_gateway( $gateways ) {
		if ( is_array( $gateways ) ) {
			$gateways[] = Gateway::class;
		}
		return $gateways;
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFPO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFPO_FILE, true );
		}
	}

	/**
	 * Loads RestFields for a request to the wc/v3 orders endpoints; any other REST request loads none of it.
	 *
	 * @param mixed $result  The pre-dispatch result, passed through.
	 * @param mixed $server  The REST server.
	 * @param mixed $request The request.
	 * @return mixed
	 */
	public static function load_rest_fields( $result, $server = null, $request = null ) {
		if ( $request instanceof \WP_REST_Request && 0 === strpos( $request->get_route(), '/wc/v3/orders' ) ) {
			Rest\RestFields::register();
		}
		return $result;
	}
}
