<?php
/**
 * Activation, schema version, privacy-policy text and uninstall (SPEC §14, CORE C12).
 *
 * The file must parse on old PHP: uninstall.php requires it directly, and uninstall can run on a site whose PHP no longer
 * meets the floor. No PHP 8 syntax, no typed properties.
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

/**
 * Keeps the stored data in step with the code, and removes it on uninstall.
 */
final class Lifecycle {

	const DB_VERSION      = '2';
	const VERSION_OPTION  = 'perfpo_db_version';
	const SETTINGS_OPTION = 'woocommerce_perfpo_account_settings';
	const APPROVAL_META   = 'perfpo_approved';
	const PLUGIN_NAME     = 'Performant Purchase Orders';
	const PO_NUMBER_META  = '_perfpo_po_number';
	const BATCH_SIZE      = 200;

	/**
	 * Activation: record the schema version and the disabled default settings for the current site (the
	 * method stays disabled until the owner enables it) and approve no one (SPEC §6, Must never 6). On network
	 * activation, other sites get theirs from maybe_upgrade() on their first load: a network can have
	 * thousands of sites, too many to loop over here.
	 *
	 * @param bool $network_wide Whether the plugin is being network-activated (unused, see above).
	 * @return void
	 */
	public static function activate( $network_wide = false ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WordPress passes it.
		self::maybe_upgrade();
	}

	/**
	 * Run the migrations when the stored schema version is missing or older, then store the new one.
	 * Never resets settings or approvals (SPEC §14). The option is autoloaded, so this costs no query.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		$stored = get_option( self::VERSION_OPTION );
		if ( is_string( $stored ) && version_compare( $stored, self::DB_VERSION, '>=' ) ) {
			return;
		}
		self::migrate( is_string( $stored ) ? $stored : '0' );
		update_option( self::VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * The migrations from a stored schema version to DB_VERSION, each guarded by version_compare().
	 *
	 * Version 2: the settings option exists, disabled, and is autoloaded. WooCommerce builds every gateway on
	 * every front-end page (the block checkout's payment registry), and a missing option costs a query each
	 * time (SPEC §10, Must never 8). add_option() never overwrites settings the owner saved.
	 *
	 * @param string $from The stored schema version ('0' when there was none).
	 * @return void
	 */
	private static function migrate( $from ) {
		if ( version_compare( $from, '2', '<' ) ) {
			add_option( self::SETTINGS_OPTION, array( 'enabled' => 'no' ), '', true );
		}
	}

	/**
	 * Suggest the privacy-policy text (Settings → Privacy), SPEC §13.
	 *
	 * @return void
	 */
	public static function privacy_policy() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = __( 'When you place an order with Pay on account, the purchase order number you enter is saved with your order. It is shown on your order, in your order emails and to the store\'s staff, and it stays with the order as part of the store\'s accounting records until the store anonymises the order. It is included when you ask for an export of your personal data.', 'performant-purchase-orders' )
			. "\n\n"
			. __( 'If the store approves your account to pay on account, that approval is kept with your account on this site. It is included in an export of your personal data and removed when your personal data is erased. This plugin sends nothing to anyone outside this site.', 'performant-purchase-orders' );
		wp_add_privacy_policy_content( self::PLUGIN_NAME, wp_kses_post( wpautop( $text, false ) ) );
	}

	/**
	 * Remove the settings, every approval and the schema version, on every site of a network. Order
	 * meta (the PO numbers) stays, orders being the store's accounting records, unless that site's owner
	 * ticked "Also remove purchase order numbers from orders" (SPEC §9 Data, §14).
	 *
	 * @return void
	 */
	public static function uninstall() {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( (int) $site_id );
			self::uninstall_site();
			restore_current_blog();
		}
	}

	/**
	 * Remove this plugin's data from the current site.
	 *
	 * @return void
	 */
	private static function uninstall_site() {
		global $wpdb;
		// Read before the settings option goes; Settings is not loaded at uninstall.
		$settings = get_option( self::SETTINGS_OPTION );
		if ( is_array( $settings ) && isset( $settings['remove_numbers'] ) && 'yes' === $settings['remove_numbers'] ) {
			self::remove_po_numbers();
		}
		delete_option( self::SETTINGS_OPTION );
		delete_option( self::VERSION_OPTION );
		// The approval is a user option: its key carries the site's table prefix (SPEC §9 Data).
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . self::APPROVAL_META, '', true );
	}

	/**
	 * Remove every PO number from the current site's orders, in batches of 200 rows (one row per order).
	 * WooCommerce may be inactive at uninstall, so this deletes our own meta key directly: from postmeta
	 * (classic storage and the HPOS sync copy) and from wc_orders_meta when that table exists (HPOS).
	 *
	 * @return void
	 */
	private static function remove_po_numbers() {
		global $wpdb;
		self::delete_in_batches( $wpdb->postmeta );
		$hpos = $wpdb->prefix . 'wc_orders_meta';
		if ( $hpos === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::delete_in_batches( $hpos );
		}
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'orders' );
			wp_cache_flush_group( 'post_meta' );
		}
	}

	/**
	 * Delete the PO-number rows from one meta table, BATCH_SIZE at a time, until a batch deletes fewer.
	 *
	 * @param string $table A meta table name from $wpdb, never user input.
	 * @return void
	 */
	private static function delete_in_batches( $table ) {
		global $wpdb;
		do {
			$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key = %s LIMIT %d', $table, self::PO_NUMBER_META, self::BATCH_SIZE ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Uninstall deletes our own meta key.
		} while ( is_int( $deleted ) && $deleted >= self::BATCH_SIZE );
	}
}
