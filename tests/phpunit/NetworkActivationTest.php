<?php
/**
 * Network activation: each site gets its own disabled settings and its own approvals (SPEC §11, §12).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Approval;
use Performant\PurchaseOrders\Eligibility;
use Performant\PurchaseOrders\Lifecycle;
use Performant\PurchaseOrders\Settings;
use WP_UnitTestCase;

/**
 * Covers what a network activation leaves on each site. Lifecycle::activate() only upgrades the current site;
 * the other sites are set up by maybe_upgrade() on their first load.
 */
class NetworkActivationTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Lifecycle::VERSION_OPTION );
		delete_option( Settings::OPTION );
		wp_set_current_user( 0 );
	}

	/**
	 * A site created after the network activation has no settings until its first load, which then stores
	 * them disabled. The site that was active at activation keeps its own settings.
	 */
	public function test_a_site_is_disabled_on_its_first_load_after_network_activation() {
		$this->require_multisite();
		$site_a = get_current_blog_id();
		update_option( Settings::OPTION, array( 'enabled' => 'yes' ) );

		Lifecycle::activate( true );
		$site_b = self::factory()->blog->create();

		switch_to_blog( $site_b );
		try {
			$this->assertFalse( get_option( Settings::OPTION ), 'A new site has no settings before its first load.' );
			$this->assertFalse( get_option( Lifecycle::VERSION_OPTION ) );

			Lifecycle::maybe_upgrade(); // What Plugin::boot() runs on each load.

			$this->assertSame( array( 'enabled' => 'no' ), get_option( Settings::OPTION ) );
			$this->assertSame( Lifecycle::DB_VERSION, get_option( Lifecycle::VERSION_OPTION ) );
			$this->assertFalse( Settings::enabled() );

			// Gateways are built on every front-end page; the settings must load with the alloptions, not by a query.
			wp_cache_delete( 'alloptions', 'options' );
			$this->assertArrayHasKey( Settings::OPTION, wp_load_alloptions() );
		} finally {
			restore_current_blog();
		}

		$this->assertSame( $site_a, get_current_blog_id() );
		$this->assertSame( array( 'enabled' => 'yes' ), get_option( Settings::OPTION ) );
	}

	/**
	 * A user approved on site A is not approved on site B after the network activation, and site B has no
	 * approval stored for anyone.
	 */
	public function test_an_approval_on_one_site_does_not_carry_to_another_after_network_activation() {
		$this->require_multisite();
		$site_a = get_current_blog_id();
		$user   = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		update_option( Settings::OPTION, array( 'enabled' => 'yes' ) );
		update_user_meta( $user, Approval::meta_key(), '1' );
		$this->assertTrue( Eligibility::allowed( $user ) );

		$site_b = self::factory()->blog->create();
		add_user_to_blog( $site_b, $user, 'subscriber' );
		Lifecycle::activate( true );

		switch_to_blog( $site_b );
		try {
			Lifecycle::maybe_upgrade();
			update_option( Settings::OPTION, array( 'enabled' => 'yes' ) ); // The owner enables it on this site.

			$this->assertFalse( Eligibility::allowed( $user ) );
			$this->assertSame( 0, $this->approval_count() );
		} finally {
			restore_current_blog();
		}

		$this->assertSame( $site_a, get_current_blog_id() );
		$this->assertTrue( Eligibility::allowed( $user ) );
	}

	/**
	 * The approval count for the current site, read from the key that carries its table prefix.
	 *
	 * @return int
	 */
	private function approval_count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s", Approval::meta_key() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Skips the test on a single-site run.
	 *
	 * @return void
	 */
	private function require_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: bin/check runs it in the multisite PHPUnit run.' );
		}
	}
}
