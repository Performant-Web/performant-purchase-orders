<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\PurchaseOrders
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfpo_like  = '%' . $wpdb->esc_like( 'perfpo' ) . '%';
$perfpo_found = array();
$perfpo_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfpo_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfpo_found[] = $where . ':' . $name;
	}
};

$perfpo_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfpo_sites as $perfpo_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfpo_site );
	}
	$perfpo_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfpo_like ) );
	$perfpo_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfpo_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfpo_hooks ) {
		foreach ( array_keys( (array) $perfpo_hooks ) as $perfpo_hook ) {
			if ( false !== strpos( (string) $perfpo_hook, 'perfpo' ) ) {
				$perfpo_found[] = 'cron:' . $perfpo_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfpo_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfpo' ) . '%' ) );
	$perfpo_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfpo_groups ) ) ) ) {
		$perfpo_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfpo_groups} WHERE slug LIKE %s", $perfpo_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfpo_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfpo_like ) );
}
$perfpo_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfpo_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfpo*' ) as $perfpo_path ) {
	$perfpo_found[] = 'uploads:' . basename( (string) $perfpo_path );
}

$perfpo_found = array_values( array_unique( $perfpo_found ) );
sort( $perfpo_found );
echo wp_json_encode( $perfpo_found );
