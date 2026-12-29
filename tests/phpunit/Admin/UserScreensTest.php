<?php
/**
 * The approval controls on the profile and the Users list (SPEC F6, F1, §9 UserScreens).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests\Admin;

use Performant\PurchaseOrders\Admin\UserScreens;
use Performant\PurchaseOrders\Approval;
use Performant\PurchaseOrders\Settings;
use WP_UnitTestCase;

/**
 * Covers Admin\UserScreens.
 */
class UserScreensTest extends WP_UnitTestCase {

	public function tear_down() {
		unset( $_POST['perfpo_approve_nonce'], $_POST['perfpo_approved'], $_GET['perfpo_done'], $_GET['perfpo_action'], $_GET['perfpo_bulk'] );
		unset( $GLOBALS['pagenow'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		UserScreens::reset();
		parent::tear_down();
	}

	public function set_up() {
		parent::set_up();
		get_role( 'shop_manager' )->add_cap( 'manage_woocommerce' );
	}

	private function as_role( string $role ): int {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		if ( is_multisite() && 'customer' !== $role ) {
			grant_super_admin( $id );
		}
		wp_set_current_user( $id );
		return $id;
	}

	private function die_code( callable $callback ): int {
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message, $title, $args ) {
					throw new \RuntimeException( 'died', (int) $args['response'] ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				};
			}
		);
		try {
			$callback();
		} catch ( \RuntimeException $e ) {
			return $e->getCode();
		}
		return 0;
	}

	private function post( int $user_id, bool $ticked, ?string $nonce = null ): void {
		$_POST['perfpo_approve_nonce'] = $nonce ?? wp_create_nonce( 'perfpo_approve_' . $user_id );
		if ( $ticked ) {
			$_POST['perfpo_approved'] = '1';
		} else {
			unset( $_POST['perfpo_approved'] );
		}
	}

	public function test_admin_saves_and_clears_the_flag() {
		$customer = self::factory()->user->create( array( 'role' => 'customer' ) );
		$this->as_role( 'shop_manager' );

		$this->post( $customer, true );
		UserScreens::save( $customer );
		$this->assertTrue( Approval::is_flagged( $customer ) );

		$this->post( $customer, false );
		UserScreens::save( $customer );
		$this->assertFalse( Approval::is_flagged( $customer ) );
	}

	public function test_customer_and_bad_nonce_get_403_and_nothing_changes() {
		$target = self::factory()->user->create( array( 'role' => 'customer' ) );
		$this->as_role( 'customer' );
		$this->post( $target, true );
		$this->assertSame( 403, $this->die_code( fn() => UserScreens::save( $target ) ) );
		$this->assertFalse( Approval::is_flagged( $target ) );

		$this->as_role( 'shop_manager' );
		$this->post( $target, true, 'bad' );
		$this->assertSame( 403, $this->die_code( fn() => UserScreens::save( $target ) ) );
		$this->assertFalse( Approval::is_flagged( $target ) );
	}

	public function test_section_is_not_printed_without_the_capability() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'customer' ) );
		$this->as_role( 'customer' );
		ob_start();
		UserScreens::render_section( $user );
		$this->assertSame( '', ob_get_clean() );

		$this->as_role( 'shop_manager' );
		ob_start();
		UserScreens::render_section( $user );
		$this->assertStringContainsString( 'perfpo_approved', ob_get_clean() );
	}

	public function test_a_manager_who_cannot_edit_the_user_sees_no_control_and_cannot_save() {
		$target  = self::factory()->user->create_and_get( array( 'role' => 'customer' ) );
		$manager = self::factory()->user->create( array( 'role' => 'customer' ) );
		( new \WP_User( $manager ) )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $manager );

		ob_start();
		UserScreens::render_section( $target );
		$this->assertSame( '', ob_get_clean(), 'A checkbox that saves nothing is not shown.' );

		$this->post( $target->ID, true );
		$this->assertSame( 403, $this->die_code( fn() => UserScreens::save( $target->ID ) ) );
		$this->assertFalse( Approval::is_flagged( $target->ID ) );
	}

	public function test_bulk_actions() {
		$ids = self::factory()->user->create_many( 3, array( 'role' => 'customer' ) );
		$this->as_role( 'shop_manager' );

		$url = UserScreens::handle_bulk( 'users.php', 'perfpo_approve', $ids );
		$this->assertSame( 'users.php?perfpo_bulk=1', $url, 'The redirect carries a marker, no counts.' );
		foreach ( $ids as $id ) {
			$this->assertTrue( Approval::is_flagged( $id ) );
		}

		UserScreens::handle_bulk( 'users.php', 'perfpo_unapprove', array_slice( $ids, 0, 2 ) );
		$this->assertFalse( Approval::is_flagged( $ids[0] ) );
		$this->assertTrue( Approval::is_flagged( $ids[2] ) );

		$this->as_role( 'customer' );
		$this->assertSame( 403, $this->die_code( fn() => UserScreens::handle_bulk( 'users.php', 'perfpo_approve', $ids ) ) );
	}

	private function render_notice_on_users_list(): string {
		$GLOBALS['pagenow'] = 'users.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		ob_start();
		UserScreens::render_notice();
		return ob_get_clean();
	}

	public function test_url_counts_alone_print_no_notice() {
		$this->as_role( 'shop_manager' );
		$_GET['perfpo_done']   = '99';
		$_GET['perfpo_action'] = 'approve';

		$this->assertSame( '', $this->render_notice_on_users_list() );
	}

	public function test_bulk_notice_shows_the_stored_count_once() {
		$ids = self::factory()->user->create_many( 2, array( 'role' => 'customer' ) );
		$this->as_role( 'shop_manager' );
		UserScreens::handle_bulk( 'users.php', 'perfpo_approve', $ids );
		$_GET['perfpo_bulk'] = '1';

		$first = $this->render_notice_on_users_list();
		$this->assertStringContainsString( '2 users approved', $first );
		$this->assertSame( '', $this->render_notice_on_users_list() );
	}

	public function test_bulk_notice_is_not_shown_to_a_user_without_the_capability() {
		$ids = self::factory()->user->create_many( 2, array( 'role' => 'customer' ) );
		$this->as_role( 'shop_manager' );
		UserScreens::handle_bulk( 'users.php', 'perfpo_approve', $ids );

		$this->as_role( 'customer' );
		$_GET['perfpo_bulk'] = '1';
		$this->assertSame( '', $this->render_notice_on_users_list() );
	}

	public function test_users_list_without_the_marker_reads_no_stored_result() {
		global $wpdb;
		$ids = self::factory()->user->create_many( 2, array( 'role' => 'customer' ) );
		$this->as_role( 'shop_manager' );
		UserScreens::handle_bulk( 'users.php', 'perfpo_approve', $ids );

		wp_cache_flush(); // As on a site without an object cache, where each request starts cold.
		$before = $wpdb->num_queries;
		$this->assertSame( '', $this->render_notice_on_users_list() );
		$this->assertSame( 0, $wpdb->num_queries - $before, 'A plain Users list adds no query (SPEC §10).' );
	}

	public function test_column_costs_one_query_for_fifty_users() {
		global $wpdb;
		$this->as_role( 'shop_manager' );
		$ids = self::factory()->user->create_many( 50, array( 'role' => 'customer' ) );
		foreach ( array_slice( $ids, 0, 5 ) as $id ) {
			Approval::set( $id, true );
		}
		add_role( 'perfpo_vip', 'VIP' );
		update_option( Settings::OPTION, array( 'roles' => array( 'perfpo_vip' ) ) );
		foreach ( array_slice( $ids, 5, 2 ) as $id ) {
			( new \WP_User( $id ) )->set_role( 'perfpo_vip' );
		}

		// Cold meta cache, warm user cache: as get_users() leaves them on the list page.
		$items = array_map( 'get_userdata', $ids );
		foreach ( $ids as $id ) {
			wp_cache_delete( $id, 'user_meta' );
		}
		UserScreens::reset();
		set_current_screen( 'users' );
		$table        = _get_list_table( 'WP_Users_List_Table' );
		$table->items = $items;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['wp_list_table'] = $table;

		$before = $wpdb->num_queries;
		$shown  = array();
		foreach ( $ids as $id ) {
			if ( 'Approved' === UserScreens::column_cell( '', 'perfpo_approved', $id ) ) {
				$shown[] = $id;
			}
		}
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( array_slice( $ids, 0, 7 ), $shown );
		unset( $GLOBALS['wp_list_table'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}
}
