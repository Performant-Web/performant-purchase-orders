<?php
/**
 * The plugin's section in Tools → Site Health → Info, so WordPress's "Copy site info" carries it (CORE C8).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

/**
 * Adds the settings and state a support engineer needs. Nothing personal: no PO numbers, names, emails, terms text
 * or URLs (SPEC §7, CORE C8). Runs only when Site Health builds its Info screen, so other pages pay nothing (SPEC §10).
 */
final class Diagnostics {

	const SECTION = 'performant-purchase-orders';

	/**
	 * Hook the section in. Adds no query: the counts run only when the filter does.
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'add_section' ) );
	}

	/**
	 * Adds our section to Site Health's debug information.
	 *
	 * @param mixed $info The sections Site Health has so far.
	 * @return mixed
	 */
	public static function add_section( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Purchase Orders', 'performant-purchase-orders' ),
			'fields' => self::fields(),
		);
		return $info;
	}

	/**
	 * The fields, in the order support reads them.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function fields(): array {
		return array(
			self::field( __( 'Plugin version', 'performant-purchase-orders' ), PERFPO_VERSION ),
			self::field( __( 'Data version', 'performant-purchase-orders' ), (string) get_option( Lifecycle::VERSION_OPTION, '' ) ),
			self::yes_no( __( 'Pay on account enabled', 'performant-purchase-orders' ), Settings::enabled() ),
			self::po_field(),
			self::yes_no( __( 'Terms text set', 'performant-purchase-orders' ), '' !== Settings::terms() ),
			self::roles(),
			self::field( __( 'Customers approved on this site', 'performant-purchase-orders' ), (string) self::approved_customer_count() ),
			self::yes_no( __( 'Remove PO numbers on uninstall', 'performant-purchase-orders' ), Settings::remove_numbers_on_uninstall() ),
			self::checkout(),
			self::order_storage(),
			self::field( __( 'Orders placed with Pay on account', 'performant-purchase-orders' ), (string) self::account_order_count() ),
		);
	}

	/**
	 * One field: the translated label and value, and the untranslated value for the plain-text copy.
	 *
	 * @param string $label The translated label.
	 * @param string $value The value, as shown.
	 * @param string $debug The untranslated value; defaults to $value.
	 * @return array<string, string>
	 */
	private static function field( string $label, string $value, ?string $debug = null ): array {
		return array(
			'label' => $label,
			'value' => $value,
			'debug' => $debug ?? $value,
		);
	}

	/**
	 * A Yes or No field.
	 *
	 * @param string $label The translated label.
	 * @param bool   $on    The setting.
	 * @return array<string, string>
	 */
	private static function yes_no( string $label, bool $on ): array {
		return self::field(
			$label,
			$on ? __( 'Yes', 'performant-purchase-orders' ) : __( 'No', 'performant-purchase-orders' ),
			$on ? 'Yes' : 'No'
		);
	}

	/**
	 * Whether the checkout asks for a PO number.
	 *
	 * @return array<string, string>
	 */
	private static function po_field(): array {
		$required = Settings::po_required();
		return self::field(
			__( 'PO number field', 'performant-purchase-orders' ),
			$required ? __( 'Required', 'performant-purchase-orders' ) : __( 'Optional', 'performant-purchase-orders' ),
			$required ? 'Required' : 'Optional'
		);
	}

	/**
	 * The approved roles as slugs; role slugs are not translated, so they are the same in both values.
	 *
	 * @return array<string, string>
	 */
	private static function roles(): array {
		$roles = Settings::approved_roles();
		if ( array() === $roles ) {
			return self::field( __( 'Approved roles', 'performant-purchase-orders' ), __( 'None', 'performant-purchase-orders' ), 'None' );
		}
		return self::field( __( 'Approved roles', 'performant-purchase-orders' ), implode( ', ', $roles ) );
	}

	/**
	 * Which checkout the shop uses: the block checkout or the classic one.
	 *
	 * @return array<string, string>
	 */
	private static function checkout(): array {
		$page_id  = function_exists( 'wc_get_page_id' ) ? wc_get_page_id( 'checkout' ) : 0;
		$is_block = $page_id > 0 && has_block( 'woocommerce/checkout', $page_id );
		return self::field(
			__( 'Checkout', 'performant-purchase-orders' ),
			$is_block ? __( 'Block', 'performant-purchase-orders' ) : __( 'Classic', 'performant-purchase-orders' ),
			$is_block ? 'Block' : 'Classic'
		);
	}

	/**
	 * Where WooCommerce keeps orders: its own order tables (HPOS) or the posts table.
	 *
	 * @return array<string, string>
	 */
	private static function order_storage(): array {
		$hpos = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		return self::field( __( 'Order storage', 'performant-purchase-orders' ), $hpos ? 'HPOS' : 'Posts' );
	}

	/**
	 * How many customers staff have ticked as approved on this site. One COUNT, no user data.
	 *
	 * @return int
	 */
	private static function approved_customer_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key = %s AND meta_value = %s', $wpdb->usermeta, Approval::meta_key(), '1' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A count of our own flag; no WooCommerce query covers it.
	}

	/**
	 * How many orders were placed with Pay on account, in any status. The count only; no order is loaded.
	 *
	 * @return int
	 */
	private static function account_order_count(): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$result = wc_get_orders(
			array(
				'payment_method' => Gateway::ID,
				'status'         => 'any',
				'limit'          => 1,
				'paginate'       => true,
				'return'         => 'ids',
			)
		);
		return (int) $result->total;
	}
}
