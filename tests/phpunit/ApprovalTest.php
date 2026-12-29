<?php
/**
 * Approval: who is approved, per site, by flag or role, and the perfpo_user_is_approved filter (SPEC F1, F6, §9 Approval).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Approval;
use Performant\PurchaseOrders\Settings;
use WP_UnitTestCase;

/**
 * Covers Approval.
 */
class ApprovalTest extends WP_UnitTestCase {

	/**
	 * The capabilities each role has here, given and taken away again. WooCommerce grants manage_woocommerce to a shop
	 * manager on install, which the test database does not get. promote_users is what core needs on multisite to
	 * promote a site's members (see Approval::may_edit()). WooCommerce's shop manager does not have it, so it is not
	 * given to shop_manager: that is the case the multisite test below checks.
	 */
	const ROLE_CAPS = array(
		'administrator' => array( 'manage_woocommerce', 'promote_users' ),
		'shop_manager'  => array( 'manage_woocommerce' ),
	);

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		$this->grant_store_caps( 'add_cap' );
	}

	public function tear_down() {
		delete_option( Settings::OPTION );
		remove_all_filters( 'perfpo_user_is_approved' );
		$this->grant_store_caps( 'remove_cap' );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	private function grant_store_caps( $method ) {
		foreach ( self::ROLE_CAPS as $role => $caps ) {
			$role_object = get_role( $role );
			if ( ! $role_object ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role_object->$method( $cap );
			}
		}
	}

	private function customer() {
		return self::factory()->user->create( array( 'role' => 'customer' ) );
	}

	private function act_as( $role ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
	}

	public function test_an_administrator_approves_and_removes_a_customer() {
		$this->act_as( 'administrator' );
		$customer = $this->customer();

		$this->assertTrue( Approval::set( $customer, true ) );
		$this->assertSame( '1', get_user_meta( $customer, Approval::meta_key(), true ) );
		$this->assertTrue( Approval::is_flagged( $customer ) );
		$this->assertFalse( Approval::set( $customer, true ), 'Approving twice changes nothing.' );

		$this->assertTrue( Approval::set( $customer, false ) );
		$this->assertSame( '', get_user_meta( $customer, Approval::meta_key(), true ) );
		$this->assertFalse( Approval::is_flagged( $customer ) );
		$this->assertFalse( Approval::set( $customer, false ), 'Removing twice changes nothing.' );
	}

	public function test_a_shop_manager_can_approve_a_customer() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Multisite refuses a shop manager without promote_users: see the multisite test below.' );
		}
		if ( ! get_role( 'shop_manager' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce (bin/dev up with WOOCOMMERCE=on).' );
		}
		$this->act_as( 'shop_manager' );
		$customer = $this->customer();

		$this->assertTrue( Approval::set( $customer, true ) );
		$this->assertTrue( Approval::is_flagged( $customer ) );
	}

	public function test_others_cannot_approve_and_nothing_is_stored() {
		$customer = $this->customer();
		$target   = $this->customer();

		foreach ( array( $customer, self::factory()->user->create( array( 'role' => 'editor' ) ) ) as $actor ) {
			wp_set_current_user( $actor );
			$this->assertFalse( Approval::set( $target, true ) );
		}

		wp_set_current_user( 0 );
		$this->assertFalse( Approval::set( $target, true ) );
		$this->assertSame( '', get_user_meta( $target, Approval::meta_key(), true ) );
	}

	public function test_user_zero_and_a_missing_user_are_refused() {
		$this->act_as( 'administrator' );

		$this->assertFalse( Approval::set( 0, true ) );
		$this->assertFalse( Approval::set( 999999, true ) );
		$this->assertFalse( Approval::is_approved( 0 ) );
		$this->assertFalse( Approval::is_approved( 999999 ) );
	}

	public function test_is_approved_by_flag() {
		$customer = $this->customer();
		$this->assertFalse( Approval::is_approved( $customer ) );

		update_user_meta( $customer, Approval::meta_key(), '1' );
		$this->assertTrue( Approval::is_approved( $customer ) );
	}

	public function test_is_approved_by_role_follows_the_setting() {
		update_option( Settings::OPTION, array( 'roles' => array( 'editor' ) ) );
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->assertTrue( Approval::is_approved( $editor ) );
		$this->assertFalse( Approval::is_flagged( $editor ), 'A role approval is not a flag.' );

		update_option( Settings::OPTION, array( 'roles' => array() ) );
		$this->assertFalse( Approval::is_approved( $editor ) );
	}

	public function test_an_unprefixed_meta_key_does_not_approve() {
		$customer = $this->customer();
		update_user_meta( $customer, 'perfpo_approved', '1' );

		$this->assertFalse( Approval::is_approved( $customer ) );
	}

	public function test_the_filter_can_approve_a_logged_in_user_but_never_user_zero() {
		$customer = $this->customer();
		add_filter( 'perfpo_user_is_approved', '__return_true' );

		$this->assertTrue( Approval::is_approved( $customer ) );
		$this->assertFalse( Approval::is_approved( 0 ), 'The filter does not run for user 0.' );
	}

	public function test_approved_among_returns_the_approved_ids_in_order_with_one_query() {
		update_option( Settings::OPTION, array( 'roles' => array( 'editor' ) ) );
		$ids = array();
		for ( $i = 0; $i < 50; $i++ ) {
			$ids[] = $i < 48 ? $this->customer() : self::factory()->user->create( array( 'role' => 'editor' ) );
		}
		$flagged = array_slice( $ids, 0, 5 );
		foreach ( $flagged as $id ) {
			update_user_meta( $id, Approval::meta_key(), '1' );
		}
		$expected = array_merge( $flagged, array_slice( $ids, 48, 2 ) );

		// As the Users list loads them: the user objects are already cached.
		get_users( array( 'include' => $ids ) );
		foreach ( $ids as $id ) {
			wp_cache_delete( $id, 'user_meta' );
		}

		global $wpdb;
		$before = $wpdb->num_queries;
		$found  = Approval::approved_among( $ids );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( $expected, $found );
	}

	public function test_a_shop_manager_without_promote_users_is_refused_on_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: bin/check runs it in the multisite PHPUnit run.' );
		}
		if ( ! get_role( 'shop_manager' ) ) {
			$this->markTestSkipped( 'Needs WooCommerce (bin/dev up with WOOCOMMERCE=on).' );
		}
		$this->act_as( 'shop_manager' );
		$customer = $this->customer();

		$this->assertFalse( Approval::set( $customer, true ), 'Core gives edit_user only to network managers on multisite.' );
		$this->assertFalse( Approval::is_flagged( $customer ) );
	}

	public function test_a_site_administrator_approves_a_member_of_their_site_only() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: bin/check runs it in the multisite PHPUnit run.' );
		}
		$this->act_as( 'administrator' );
		$member   = $this->customer();
		$outsider = $this->customer();
		remove_user_from_blog( $outsider, get_current_blog_id() );

		$this->assertTrue( Approval::set( $member, true ) );
		$this->assertFalse( Approval::set( $outsider, true ), 'A user who is not a member of this site is not approved here.' );
		$this->assertFalse( Approval::is_flagged( $outsider ) );
	}

	public function test_can_change_needs_the_capability_and_edit_rights() {
		$customer = $this->customer();
		$this->act_as( 'administrator' );
		$this->assertTrue( Approval::can_change( $customer ) );

		$manager = $this->customer();
		( new \WP_User( $manager ) )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $manager );
		$this->assertFalse( Approval::can_change( $customer ), 'manage_woocommerce alone is not enough to edit the user.' );

		wp_set_current_user( $customer );
		$this->assertFalse( Approval::can_change( $customer ) );
	}

	public function test_can_change_on_multisite_is_true_for_a_member_only() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: bin/check runs it in the multisite PHPUnit run.' );
		}
		$this->act_as( 'administrator' );
		$member   = $this->customer();
		$outsider = $this->customer();
		remove_user_from_blog( $outsider, get_current_blog_id() );

		$this->assertTrue( Approval::can_change( $member ) );
		$this->assertFalse( Approval::can_change( $outsider ) );
	}

	public function test_a_flag_on_site_a_does_not_approve_on_site_b() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only: bin/check runs it in the multisite PHPUnit run.' );
		}
		$site_a   = get_current_blog_id();
		$site_b   = self::factory()->blog->create();
		$customer = $this->customer();

		update_user_meta( $customer, Approval::meta_key(), '1' );
		$this->assertTrue( Approval::is_approved( $customer ) );

		switch_to_blog( $site_b );
		$this->assertFalse( Approval::is_approved( $customer ) );
		restore_current_blog();

		switch_to_blog( $site_a );
		$this->assertTrue( Approval::is_approved( $customer ) );
		restore_current_blog();
	}
}
