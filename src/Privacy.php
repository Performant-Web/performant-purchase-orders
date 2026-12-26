<?php
/**
 * WordPress's personal data tools for the PO number and the approval (SPEC §13, §9 Privacy, CORE C13).
 *
 * The number rides in WooCommerce's own order export and leaves with WooCommerce's own order anonymisation. The
 * approval flag has its own exporter and eraser. The eraser is the only removal of a number besides staff's edit
 * (Must never 9).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

use WC_Order;

/**
 * Exporters and erasers.
 */
final class Privacy {

	/**
	 * The id of our exporter and eraser, and the prop name in WooCommerce's order export.
	 */
	const ID   = 'performant-purchase-orders';
	const PROP = 'perfpo_po_number';

	/**
	 * Hook into WordPress's and WooCommerce's privacy tools.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_privacy_export_order_personal_data_props', array( self::class, 'order_export_props' ) );
		add_filter( 'woocommerce_privacy_export_order_personal_data_prop', array( self::class, 'order_export_value' ), 10, 3 );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( self::class, 'remove_order_number' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_eraser' ) );
	}

	/**
	 * Add the PO number to the props WooCommerce exports for an order.
	 *
	 * @param mixed $props Prop => label.
	 * @return mixed
	 */
	public static function order_export_props( $props ) {
		if ( is_array( $props ) ) {
			$props[ self::PROP ] = __( 'Purchase order number', 'performant-purchase-orders' );
		}
		return $props;
	}

	/**
	 * The PO number as the value of our prop. WooCommerce leaves empty values out of the export.
	 *
	 * @param mixed  $value The value WooCommerce found.
	 * @param string $prop  The prop.
	 * @param mixed  $order The order.
	 * @return mixed
	 */
	public static function order_export_value( $value, $prop, $order ) {
		if ( self::PROP !== $prop || ! $order instanceof WC_Order ) {
			return $value;
		}
		return OrderMeta::get( $order );
	}

	/**
	 * Remove the number when WooCommerce anonymises the order. WooCommerce has already saved the order when this
	 * action fires, so save again.
	 *
	 * @param mixed $order The order.
	 */
	public static function remove_order_number( $order ): void {
		if ( ! $order instanceof WC_Order || '' === OrderMeta::get( $order ) ) {
			return;
		}
		OrderMeta::set( $order, '' );
		$order->save();
	}

	/**
	 * Register the approval exporter.
	 *
	 * @param mixed $exporters The exporters.
	 * @return mixed
	 */
	public static function register_exporter( $exporters ) {
		if ( is_array( $exporters ) ) {
			$exporters[ self::ID ] = array(
				'exporter_friendly_name' => __( 'Performant Purchase Orders', 'performant-purchase-orders' ),
				'callback'               => array( self::class, 'export_approval' ),
			);
		}
		return $exporters;
	}

	/**
	 * Register the approval eraser.
	 *
	 * @param mixed $erasers The erasers.
	 * @return mixed
	 */
	public static function register_eraser( $erasers ) {
		if ( is_array( $erasers ) ) {
			$erasers[ self::ID ] = array(
				'eraser_friendly_name' => __( 'Performant Purchase Orders', 'performant-purchase-orders' ),
				'callback'             => array( self::class, 'erase_approval' ),
			);
		}
		return $erasers;
	}

	/**
	 * This site's approval flag for the email's user. A role approval is the role, which WordPress exports itself.
	 *
	 * @param string $email_address The email.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public static function export_approval( $email_address ): array {
		$user_id = self::user_id( $email_address );
		$data    = array();

		if ( $user_id > 0 && Approval::is_flagged( $user_id ) ) {
			$data[] = array(
				'group_id'    => 'perfpo-approval',
				'group_label' => __( 'Pay on account', 'performant-purchase-orders' ),
				'item_id'     => 'perfpo-approval-' . $user_id,
				'data'        => array(
					array(
						'name'  => __( 'Approved to pay on account', 'performant-purchase-orders' ),
						'value' => __( 'Yes', 'performant-purchase-orders' ),
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Delete the email's user's flag on this site. Not Approval::set(): a privacy request is not a staff approval change,
	 * and WordPress's privacy tools already require erase_others_personal_data.
	 *
	 * @param string $email_address The email.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public static function erase_approval( $email_address ): array {
		$user_id = self::user_id( $email_address );
		$removed = $user_id > 0 && Approval::is_flagged( $user_id ) && delete_user_meta( $user_id, Approval::meta_key() );

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * The user with this email, or 0.
	 *
	 * @param mixed $email_address The email.
	 * @return int
	 */
	private static function user_id( $email_address ): int {
		$user = is_string( $email_address ) ? get_user_by( 'email', $email_address ) : false;
		return $user ? (int) $user->ID : 0;
	}
}
