<?php
/**
 * A stand-in for another plugin's pay-by-invoice method: enabled, and offered to everyone (SPEC §12).
 *
 * Its own file, because PHPCS allows one class per file; OtherGatewayTest requires it.
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

if ( class_exists( 'WC_Payment_Gateway' ) ) {
	/**
	 * The other plugin's method, as far as the listing and the checkout can tell.
	 */
	class StandInInvoiceGateway extends \WC_Payment_Gateway {

		const ID = 'lab_invoice';

		/**
		 * Set up the method as enabled and titled "Pay by invoice".
		 */
		public function __construct() {
			$this->id                 = self::ID;
			$this->method_title       = 'Pay by invoice';
			$this->title              = 'Pay by invoice';
			$this->method_description = 'Stand-in for a second plugin.';
			$this->enabled            = 'yes';
			$this->has_fields         = false;
			$this->supports           = array( 'products' );
		}

		/**
		 * Offered to everyone, as the other plugin's method is.
		 *
		 * @return bool
		 */
		public function is_available() {
			return true;
		}
	}
}
