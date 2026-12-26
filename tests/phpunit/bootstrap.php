<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite (wp-env tests-cli sets WP_TESTS_DIR) and the plugin.
 *
 * @package Performant\PurchaseOrders
 */

$perfpo_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $perfpo_tests_dir ) {
	$perfpo_tests_dir = '/wordpress-phpunit';
}

if ( ! file_exists( $perfpo_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test suite not found in {$perfpo_tests_dir}. Run the tests inside wp-env (see CLAUDE.md).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// The WordPress test suite reads this exact name.
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

require_once $perfpo_tests_dir . '/includes/functions.php';

// WooCommerce, when the site has it (bin/dev up with WOOCOMMERCE=on); its tests skip without it.
$perfpo_woocommerce = dirname( __DIR__, 3 ) . '/woocommerce/woocommerce.php';

// PERFPO_ORDER_STORAGE=posts runs the suite on WooCommerce's classic posts storage; anything else is HPOS.
// A filter, not a stored option, so nothing leaks between runs.
if ( 'posts' === getenv( 'PERFPO_ORDER_STORAGE' ) ) {
	tests_add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', static fn() => 'no' );
	tests_add_filter( 'pre_option_woocommerce_custom_orders_table_data_sync_enabled', static fn() => 'no' );
} else {
	// Enforced, so the default pass does not depend on the test database's stored value.
	tests_add_filter( 'pre_option_woocommerce_custom_orders_table_enabled', static fn() => 'yes' );
}

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $perfpo_woocommerce ) {
		if ( file_exists( $perfpo_woocommerce ) ) {
			require $perfpo_woocommerce;
		}
		require dirname( __DIR__, 2 ) . '/performant-purchase-orders.php';
	}
);

// WooCommerce's tables in the test database, as its own test suite creates them.
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
			// The HPOS tables, in case the test database predates them (a no-op when they exist).
			if ( class_exists( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class ) ) {
				wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
			}
			// Headers are already sent in a test run: no session cookie at logout.
			add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
		}
	}
);

require $perfpo_tests_dir . '/includes/bootstrap.php';

// get_plugin_data() for the header tests.
require_once ABSPATH . 'wp-admin/includes/plugin.php';
