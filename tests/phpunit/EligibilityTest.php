<?php
/**
 * The one rule for who may use Pay on account (SPEC F1, §9 Eligibility, §12 EligibilityTest).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Approval;
use Performant\PurchaseOrders\Eligibility;
use Performant\PurchaseOrders\Settings;
use WP_UnitTestCase;

/**
 * Covers Eligibility, the F1 matrix.
 */
class EligibilityTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		delete_option( Settings::OPTION );
		wp_set_current_user( 0 );
		parent::tear_down();
	}

	/**
	 * Turns the gateway on with the given approved roles.
	 *
	 * @param string[] $roles The roles that are always approved.
	 */
	private function enable_gateway( array $roles = array() ) {
		update_option(
			Settings::OPTION,
			array(
				'enabled' => 'yes',
				'roles'   => $roles,
			)
		);
	}

	private function flagged_customer() {
		$id = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		update_user_meta( $id, Approval::meta_key(), '1' );
		return $id;
	}

	private function unflagged_customer() {
		return $this->factory()->user->create( array( 'role' => 'subscriber' ) );
	}

	public function test_a_guest_is_never_allowed() {
		$this->enable_gateway( array( 'subscriber' ) );

		$this->assertFalse( Eligibility::allowed( 0 ) );
		$this->assertFalse( Eligibility::allowed() );
	}

	public function test_an_unflagged_customer_whose_role_is_not_approved_is_refused() {
		$this->enable_gateway();

		$this->assertFalse( Eligibility::allowed( $this->unflagged_customer() ) );
	}

	public function test_a_flagged_customer_is_allowed() {
		$this->enable_gateway();

		$this->assertTrue( Eligibility::allowed( $this->flagged_customer() ) );
	}

	public function test_a_customer_in_an_approved_role_is_allowed_until_the_role_is_removed() {
		$this->enable_gateway( array( 'subscriber' ) );
		$id = $this->unflagged_customer();
		$this->assertTrue( Eligibility::allowed( $id ) );

		$this->enable_gateway();
		$this->assertFalse( Eligibility::allowed( $id ) );
	}

	public function test_removing_the_flag_takes_effect_on_the_next_call_in_the_same_request() {
		$this->enable_gateway();
		$id = $this->flagged_customer();
		$this->assertTrue( Eligibility::allowed( $id ) );

		delete_user_meta( $id, Approval::meta_key() );

		$this->assertFalse( Eligibility::allowed( $id ) );
	}

	public function test_a_disabled_gateway_refuses_a_flagged_customer() {
		$id = $this->flagged_customer();
		$this->assertFalse( Eligibility::allowed( $id ) );

		update_option( Settings::OPTION, array( 'enabled' => 'no' ) );
		$this->assertFalse( Eligibility::allowed( $id ) );
	}

	public function test_a_disabled_gateway_refuses_a_role_approved_customer() {
		update_option(
			Settings::OPTION,
			array(
				'enabled' => 'no',
				'roles'   => array( 'subscriber' ),
			)
		);

		$this->assertFalse( Eligibility::allowed( $this->unflagged_customer() ) );
	}

	public function test_null_follows_the_current_user() {
		$this->enable_gateway();
		$id = $this->flagged_customer();

		wp_set_current_user( 0 );
		$this->assertFalse( Eligibility::allowed( null ) );

		wp_set_current_user( $id );
		$this->assertTrue( Eligibility::allowed( null ) );
	}

	public function test_a_guest_runs_no_queries_once_the_settings_are_loaded() {
		$this->enable_gateway();
		Settings::enabled();

		global $wpdb;
		$before = $wpdb->num_queries;
		Eligibility::allowed( 0 );

		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_a_flagged_current_user_costs_at_most_one_query_with_a_cold_user_meta_cache() {
		$this->enable_gateway();
		$id = $this->flagged_customer();
		wp_set_current_user( $id );
		Eligibility::allowed();

		wp_cache_delete( $id, 'user_meta' );
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assertTrue( Eligibility::allowed() );

		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
	}

	public function test_approval_is_per_site_on_multisite() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs a multisite run.' );
		}

		$site_a = get_current_blog_id();
		$site_b = $this->factory()->blog->create();
		$id     = $this->factory()->user->create( array( 'role' => 'subscriber' ) );
		add_user_to_blog( $site_b, $id, 'subscriber' );

		$this->enable_gateway();
		update_user_meta( $id, Approval::meta_key(), '1' );
		$this->assertTrue( Eligibility::allowed( $id ) );

		switch_to_blog( $site_b );
		$this->enable_gateway();
		$this->assertFalse( Eligibility::allowed( $id ) );
		restore_current_blog();

		$this->assertSame( $site_a, get_current_blog_id() );
		$this->assertTrue( Eligibility::allowed( $id ) );
	}
}
