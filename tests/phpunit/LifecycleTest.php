<?php
/**
 * Activation, upgrade, privacy-policy text and uninstall (SPEC §14, §12 LifecycleTest).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	private const SETTINGS = 'woocommerce_perfpo_account_settings';

	public function set_up() {
		parent::set_up();
		delete_option( Lifecycle::VERSION_OPTION );
		delete_option( self::SETTINGS );
	}

	public function test_activate_on_a_fresh_site_sets_the_version_and_disabled_settings_only() {
		Lifecycle::activate();

		$this->assertSame( '2', get_option( Lifecycle::VERSION_OPTION ) );
		$this->assertTrue( $this->is_autoloaded( Lifecycle::VERSION_OPTION ) );
		$this->assertSame( array( 'enabled' => 'no' ), get_option( self::SETTINGS ) );
		$this->assertTrue( $this->is_autoloaded( self::SETTINGS ) );
		$this->assertSame( 0, $this->approval_count() );

		$before = $this->our_options();
		Lifecycle::activate();
		$this->assertSame( $before, $this->our_options() );
		$this->assertSame( 0, $this->approval_count() );
	}

	/**
	 * Upgrading from no version, or version 0.
	 *
	 * @dataProvider stored_versions
	 *
	 * @param string|null $stored The stored schema version, or null for none.
	 */
	public function test_maybe_upgrade_sets_the_version_and_keeps_settings_and_approvals( $stored ) {
		if ( null !== $stored ) {
			update_option( Lifecycle::VERSION_OPTION, $stored, true );
		}
		$settings = array(
			'enabled' => 'yes',
			'title'   => 'Pay on account',
		);
		update_option( self::SETTINGS, $settings );
		$user = self::factory()->user->create();
		update_user_option( $user, 'perfpo_approved', '1' );

		Lifecycle::maybe_upgrade();

		$this->assertSame( '2', get_option( Lifecycle::VERSION_OPTION ) );
		$this->assertSame( $settings, get_option( self::SETTINGS ) );
		$this->assertSame( '1', get_user_option( 'perfpo_approved', $user ) );
	}

	public function stored_versions() {
		return array(
			'missing' => array( null ),
			'zero'    => array( '0' ),
			'one'     => array( '1' ),
		);
	}

	/**
	 * From version 1 with no saved settings: the disabled defaults, autoloaded, so building the gateway on a
	 * front-end page costs no query (SPEC §10).
	 */
	public function test_upgrade_from_one_adds_disabled_autoloaded_settings() {
		update_option( Lifecycle::VERSION_OPTION, '1', true );

		Lifecycle::maybe_upgrade();

		$this->assertSame( array( 'enabled' => 'no' ), get_option( self::SETTINGS ) );
		$this->assertTrue( $this->is_autoloaded( self::SETTINGS ) );
		$this->assertSame( 0, $this->approval_count() );
	}

	public function test_privacy_policy_text_is_suggested() {
		if ( ! class_exists( 'WP_Privacy_Policy_Content' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		}
		$this->require_woocommerce(); // Without WooCommerce boot() stops before hooking admin_init.

		$this->assertNotFalse( has_action( 'admin_init', array( Lifecycle::class, 'privacy_policy' ) ) );

		// Only our callback: core's own would check for updates on WordPress.org. The test case restores
		// the hooks afterwards. The text is accepted only in wp-admin, on admin_init.
		remove_all_actions( 'admin_init' );
		add_action( 'admin_init', array( Lifecycle::class, 'privacy_policy' ) );
		set_current_screen( 'dashboard' );
		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hook.
		set_current_screen( 'front' );

		$names = wp_list_pluck( \WP_Privacy_Policy_Content::get_suggested_policy_text(), 'plugin_name' );
		$this->assertContains( 'Performant Purchase Orders', $names );
	}

	public function test_uninstall_removes_settings_version_and_approvals_but_keeps_po_numbers() {
		$this->require_woocommerce();
		$this->seed_site();
		$order = wc_create_order();
		$order->update_meta_data( '_perfpo_po_number', 'PO-1234' );
		$order->save();

		Lifecycle::uninstall();

		$this->assert_site_is_clean();
		$this->assertSame( 'PO-1234', wc_get_order( $order->get_id() )->get_meta( '_perfpo_po_number' ) );
	}

	public function test_uninstall_removes_po_numbers_in_batches_of_200_when_ticked() {
		$this->require_woocommerce();
		$this->seed_site( 'yes' );
		$orders = array();
		for ( $i = 0; $i < 450; $i++ ) {
			$order = wc_create_order();
			$order->update_meta_data( '_perfpo_po_number', 'PO-' . $i );
			$order->save();
			$orders[] = $order->get_id();
		}
		$tables = $this->po_number_tables();
		$before = array_map( array( $this, 'po_number_rows' ), $tables );
		$this->assertContains( 450, $before, 'The suite\'s order storage holds one number per order.' );
		$batches = array_fill_keys( $tables, 0 );
		add_filter(
			'query',
			function ( $sql ) use ( &$batches ) {
				foreach ( array_keys( $batches ) as $table ) {
					if ( 0 === strpos( $sql, "DELETE FROM `{$table}` WHERE meta_key" ) ) {
						++$batches[ $table ];
					}
				}
				return $sql;
			}
		);

		Lifecycle::uninstall();

		$this->assert_site_is_clean();
		foreach ( $tables as $index => $table ) {
			$this->assertSame( 0, $this->po_number_rows( $table ), $table );
			// A table holding 450 numbers takes 200 + 200 + 50: three batches; an empty one takes one.
			$this->assertSame( intdiv( $before[ $index ], 200 ) + 1, $batches[ $table ], $table );
		}
		foreach ( $orders as $id ) {
			$order = wc_get_order( $id );
			$this->assertNotFalse( $order );
			$this->assertSame( '', $order->get_meta( '_perfpo_po_number' ) );
		}
	}

	/**
	 * Not ticked, or never saved: the number stays on the order (SPEC §14).
	 *
	 * @dataProvider kept_settings
	 *
	 * @param string|null $remove The stored remove_numbers value, or null for none.
	 */
	public function test_uninstall_keeps_po_numbers_unless_ticked( $remove ) {
		$this->require_woocommerce();
		$this->seed_site( $remove );
		$order = wc_create_order();
		$order->update_meta_data( '_perfpo_po_number', 'PO-1234' );
		$order->save();

		Lifecycle::uninstall();

		$this->assert_site_is_clean();
		$this->assertSame( 'PO-1234', wc_get_order( $order->get_id() )->get_meta( '_perfpo_po_number' ) );
	}

	public function kept_settings() {
		return array(
			'no'      => array( 'no' ),
			'missing' => array( null ),
		);
	}

	/**
	 * Each site decides for its own orders (SPEC §11 "per site"; provisional, issue #32).
	 */
	public function test_uninstall_on_multisite_removes_numbers_only_where_ticked() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: bin/check runs it in the multisite PHPUnit run.' );
		}
		$this->seed_site( 'yes' );
		$ticked = self::factory()->post->create();
		add_post_meta( $ticked, '_perfpo_po_number', 'PO-A' );
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		$this->seed_site( 'no' );
		$kept = self::factory()->post->create();
		add_post_meta( $kept, '_perfpo_po_number', 'PO-B' );
		restore_current_blog();

		Lifecycle::uninstall();

		$this->assertSame( 0, $this->po_number_rows( $GLOBALS['wpdb']->postmeta ) );
		switch_to_blog( $other );
		$this->assertSame( 1, $this->po_number_rows( $GLOBALS['wpdb']->postmeta ) );
		$this->assertSame( 'PO-B', get_post_meta( $kept, '_perfpo_po_number', true ) );
		restore_current_blog();
	}

	public function test_uninstall_without_orders_succeeds() {
		$this->seed_site();

		Lifecycle::uninstall();

		$this->assert_site_is_clean();
	}

	public function test_uninstall_on_multisite_cleans_every_site() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: bin/check runs it in the multisite PHPUnit run.' );
		}
		$this->seed_site();
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		$this->seed_site();
		restore_current_blog();

		Lifecycle::uninstall();

		$this->assert_site_is_clean();
		switch_to_blog( $other );
		$this->assert_site_is_clean();
		restore_current_blog();
	}

	/**
	 * Settings, the version option and two approved users on the current site.
	 *
	 * @param string|null $remove The remove_numbers setting to store, or null to leave it out.
	 */
	private function seed_site( $remove = null ) {
		$settings = array( 'enabled' => 'yes' );
		if ( null !== $remove ) {
			$settings['remove_numbers'] = $remove;
		}
		update_option( self::SETTINGS, $settings );
		update_option( Lifecycle::VERSION_OPTION, '1', true );
		foreach ( self::factory()->user->create_many( 2 ) as $user ) {
			update_user_option( $user, 'perfpo_approved', '1' );
		}
		$this->assertSame( 2, $this->approval_count() );
	}

	private function assert_site_is_clean() {
		$this->assertFalse( get_option( self::SETTINGS ) );
		$this->assertFalse( get_option( Lifecycle::VERSION_OPTION ) );
		$this->assertSame( 0, $this->approval_count() );
	}

	private function approval_count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s", $wpdb->get_blog_prefix() . 'perfpo_approved' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * The current site's meta tables that can hold a PO number: postmeta, and wc_orders_meta when it exists.
	 */
	private function po_number_tables() {
		global $wpdb;
		$tables = array( $wpdb->postmeta );
		$hpos   = $wpdb->prefix . 'wc_orders_meta';
		if ( $hpos === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos ) ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$tables[] = $hpos;
		}
		return $tables;
	}

	private function po_number_rows( $table ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE meta_key = %s", '_perfpo_po_number' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	private function our_options() {
		global $wpdb;
		return $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE '%perfpo%' ORDER BY option_name", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private function is_autoloaded( $option ) {
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return in_array( $autoload, wp_autoload_values_to_autoload(), true );
	}

	private function require_woocommerce() {
		if ( ! function_exists( 'wc_create_order' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce (bin/dev up with WOOCOMMERCE=on).' );
		}
	}
}
