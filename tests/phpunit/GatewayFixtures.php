<?php
/**
 * Shared set-up for the gateway tests: settings, customers, products and orders.
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Approval;
use Performant\PurchaseOrders\Gateway;
use Performant\PurchaseOrders\Settings;

/**
 * Used by GatewayTest, GatewayProcessPaymentTest, OrderStatusTest and NoMoneyNoNetworkTest.
 */
trait GatewayFixtures {

	/**
	 * Skips without WooCommerce; a clean session, cart and settings otherwise.
	 */
	protected function gateway_set_up(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		delete_option( Settings::OPTION );
		wp_set_current_user( 0 );
		wc_load_cart();
		wc_clear_notices();
		unset( $_POST['perfpo_po_number'] );
	}

	protected function gateway_tear_down(): void {
		delete_option( Settings::OPTION );
		wp_set_current_user( 0 );
		unset( $_POST['perfpo_po_number'] );
		if ( function_exists( 'wc_clear_notices' ) ) {
			wc_clear_notices();
		}
	}

	/**
	 * Stores the gateway settings.
	 *
	 * @param array<string, mixed> $settings Keys over enabled = yes.
	 */
	protected function settings( array $settings = array() ): void {
		update_option( Settings::OPTION, array_merge( array( 'enabled' => 'yes' ), $settings ) );
	}

	protected function flagged_customer(): int {
		$id = $this->factory()->user->create( array( 'role' => 'customer' ) );
		update_user_meta( $id, Approval::meta_key(), '1' );
		return $id;
	}

	protected function unflagged_customer(): int {
		return $this->factory()->user->create( array( 'role' => 'customer' ) );
	}

	/**
	 * A simple product like the lab's.
	 *
	 * @param string   $price   The regular price.
	 * @param int|null $stock   Managed stock, or null for none.
	 * @param bool     $virtual Virtual and downloadable.
	 */
	protected function product( string $price = '25.00', ?int $stock = null, bool $virtual = false ): \WC_Product_Simple {
		$product = new \WC_Product_Simple();
		$product->set_name( 'Lab widget' );
		$product->set_regular_price( $price );
		$product->set_virtual( $virtual );
		$product->set_downloadable( $virtual );
		if ( null !== $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock );
		}
		$product->save();
		return $product;
	}

	protected function order_for( int $user_id, \WC_Product $product, int $quantity = 1 ): \WC_Order {
		$order = wc_create_order( array( 'customer_id' => $user_id ) );
		$order->add_product( $product, $quantity );
		$order->calculate_totals();
		$order->set_status( 'pending' );
		$order->save();
		return wc_get_order( $order->get_id() );
	}

	protected function gateway(): Gateway {
		return new Gateway();
	}

	/**
	 * The error notices' texts.
	 *
	 * @return string[]
	 */
	protected function error_notices(): array {
		return array_map(
			static function ( $notice ) {
				return is_array( $notice ) ? $notice['notice'] : $notice;
			},
			wc_get_notices( 'error' )
		);
	}

	/**
	 * The order notes' texts.
	 *
	 * @param int $order_id The order.
	 * @return string[]
	 */
	protected function note_texts( int $order_id ): array {
		return wp_list_pluck( wc_get_order_notes( array( 'order_id' => $order_id ) ), 'content' );
	}

	/**
	 * Whether a note begins with the text. WooCommerce appends its "Order status changed" sentence to the note given
	 * to update_status(), as for the cheque gateway.
	 *
	 * @param string $text     The note the plugin wrote.
	 * @param int    $order_id The order.
	 */
	protected function assert_note( string $text, int $order_id ): void {
		$matching = array_filter(
			$this->note_texts( $order_id ),
			static function ( $note ) use ( $text ) {
				return 0 === strpos( $note, $text );
			}
		);
		$this->assertCount( 1, $matching, 'A note starting with: ' . $text );
	}
}
