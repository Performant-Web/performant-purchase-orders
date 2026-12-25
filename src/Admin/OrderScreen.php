<?php
/**
 * The Purchase order box on the order edit screen, and its save (SPEC F4, §9 OrderScreen).
 *
 * Admin only. The number goes through PoNumber and OrderMeta; it is never put in a redirect URL or a log (Must never 7).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Admin;

use Performant\PurchaseOrders\OrderMeta;
use Performant\PurchaseOrders\PoNumber;
use WC_Admin_Meta_Boxes;
use WC_Order;

/**
 * Shows the PO number box on every order and lets shop staff change it.
 */
final class OrderScreen {

	/**
	 * Hook the box and its save.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save' ), 10, 2 );
	}

	/**
	 * The order edit screen's id, for HPOS or classic storage.
	 */
	private static function screen_id(): string {
		$hpos = wc_get_container()->get( 'Automattic\\WooCommerce\\Internal\\DataStores\\Orders\\CustomOrdersTableController' )->custom_orders_table_usage_is_enabled();
		return $hpos ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
	}

	/**
	 * Add the box in the side column.
	 */
	public static function add_box(): void {
		add_meta_box( 'perfpo-po-number', __( 'Purchase order', 'performant-purchase-orders' ), array( self::class, 'render' ), self::screen_id(), 'side', 'default' );
	}

	/**
	 * Print the box.
	 *
	 * @param mixed $post_or_order The post (classic) or the order (HPOS) being edited.
	 */
	public static function render( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID ?? 0 );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		wp_nonce_field( 'perfpo_edit_po_' . $order->get_id(), 'perfpo_po_nonce' );
		?>
		<p>
			<label for="perfpo-po-number"><?php esc_html_e( 'PO number', 'performant-purchase-orders' ); ?></label>
			<input type="text" name="perfpo_po_number" id="perfpo-po-number" class="widefat" maxlength="<?php echo esc_attr( (string) PoNumber::max_length() ); ?>" value="<?php echo esc_attr( OrderMeta::get( $order ) ); ?>">
		</p>
		<?php
	}

	/**
	 * Save the number after WooCommerce's own checks. Refused with 403 without the capability or a good nonce.
	 *
	 * @param int   $order_id The order id.
	 * @param mixed $order    The order or post WooCommerce passes; not relied on.
	 */
	public static function save( $order_id, $order = null ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified just below.
		if ( ! isset( $_POST['perfpo_po_nonce'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['perfpo_po_nonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
		if ( ! wp_verify_nonce( $nonce, 'perfpo_edit_po_' . (int) $order_id ) || ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to change this order.', 'performant-purchase-orders' ), '', array( 'response' => 403 ) );
		}

		$order = wc_get_order( (int) $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$raw    = isset( $_POST['perfpo_po_number'] ) ? wp_unslash( $_POST['perfpo_po_number'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PoNumber cleans and validates.
		$number = PoNumber::validate( $raw, false );
		if ( is_wp_error( $number ) ) {
			WC_Admin_Meta_Boxes::add_error( $number->get_error_message() );
			return;
		}

		OrderMeta::change( $order, $number );
	}
}
