<?php
/**
 * The WooCommerce block checkout and Store API classes PHPStan needs to know about. Not loaded at runtime.
 *
 * @package Performant\PurchaseOrders
 */

// phpcs:disable

namespace Automattic\WooCommerce\Blocks\Integrations;

interface IntegrationInterface {
	/** @return string */
	public function get_name();
	/** @return void */
	public function initialize();
	/** @return string[] */
	public function get_script_handles();
	/** @return string[] */
	public function get_editor_script_handles();
	/** @return array<string, mixed> */
	public function get_script_data();
}

namespace Automattic\WooCommerce\Blocks\Payments\Integrations;

abstract class AbstractPaymentMethodType implements \Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface {
	/** @var string */
	protected $name = '';
	/** @var array<string, mixed> */
	protected $settings = array();
	/** @return bool */
	public function is_active() {}
	/** @return string[] */
	public function get_payment_method_script_handles() {}
	/** @return array<string, mixed> */
	public function get_payment_method_data() {}
	/** @return string */
	public function get_name() {}
	/** @return string[] */
	public function get_script_handles() {}
	/** @return string[] */
	public function get_editor_script_handles() {}
	/** @return array<string, mixed> */
	public function get_script_data() {}
}

namespace Automattic\WooCommerce\Blocks\Payments;

class PaymentMethodRegistry {
	/** @return bool */
	public function register( $integration ) {}
}

namespace Automattic\WooCommerce\StoreApi\Payments;

/**
 * @property-read string               $payment_method
 * @property-read \WC_Order            $order
 * @property-read array<string, mixed> $payment_data
 */
class PaymentContext {
	public function set_payment_method( $payment_method ) {}
	public function set_payment_data( $payment_data = array() ) {}
	public function set_order( \WC_Order $order ) {}
}

class PaymentResult {}

namespace Automattic\WooCommerce\StoreApi\Exceptions;

class RouteException extends \Exception {
	/**
	 * @param string               $error_code       Machine readable code.
	 * @param string               $message          The message.
	 * @param int                  $http_status_code The HTTP status.
	 * @param array<string, mixed> $additional_data  Extra data.
	 */
	public function __construct( $error_code, $message, $http_status_code = 400, $additional_data = array() ) {}
}
