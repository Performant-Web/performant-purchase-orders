<?php
/**
 * The purchase-orders lab store (SPEC §12), test-only: `wp eval-file store.php seed|remove`.
 *
 * Tables first, then one function per job. `seed` can run twice; `remove` puts the site back.
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests\Lab;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Included a second time (a test runs seed, then remove): the functions are already defined.
if ( ! function_exists( __NAMESPACE__ . '\\run' ) ) {
	define( __NAMESPACE__ . '\\OPTION_STORE', 'polab_store' );
	define( __NAMESPACE__ . '\\OPTION_CHECKOUT', 'polab_checkout_page' );
	define( __NAMESPACE__ . '\\OPTION_MAILS', 'polab_mails' );
	define( __NAMESPACE__ . '\\ROLE_TRADE', 'lab_trade' );
	define( __NAMESPACE__ . '\\COUPON', 'lab-free' );
	define( __NAMESPACE__ . '\\CLASSIC_SLUG', 'lab-classic-checkout' );

	/** Product facts by SKU. */
	function products(): array {
		return array(
			'lab-widget'   => array(
				'name'    => 'Lab widget',
				'price'   => '25.00',
				'virtual' => false,
				'stock'   => 100,
			),
			'lab-download' => array(
				'name'    => 'Lab download',
				'price'   => '10.00',
				'virtual' => true,
				'stock'   => null,
			),
			'lab-sample'   => array(
				'name'    => 'Lab sample',
				'price'   => '0.00',
				'virtual' => false,
				'stock'   => null,
			),
		);
	}

	/** User facts by login. */
	function users(): array {
		return array(
			'lab-approved' => array(
				'role'     => 'customer',
				'approved' => true,
			),
			'lab-customer' => array(
				'role'     => 'customer',
				'approved' => false,
			),
			'lab-trade'    => array(
				'role'     => ROLE_TRADE,
				'approved' => false,
			),
			'lab-manager'  => array(
				'role'     => 'shop_manager',
				'approved' => false,
			),
		);
	}

	/** The settings seed changes, with what remove must restore. */
	function settings(): array {
		return array(
			'woocommerce_ship_to_countries' => 'disabled',
			'woocommerce_calc_taxes'        => 'no',
			// A new store is "coming soon": customers who are not staff would see that page, not the checkout.
			'woocommerce_coming_soon'       => 'no',
		);
	}

	function seed(): void {
		record_originals();
		foreach ( settings() as $name => $value ) {
			update_option( $name, $value );
		}
		$cheque            = get_option( 'woocommerce_cheque_settings' );
		$cheque            = is_array( $cheque ) ? $cheque : array();
		$cheque['enabled'] = 'yes';
		update_option( 'woocommerce_cheque_settings', $cheque );

		add_role( ROLE_TRADE, 'Lab trade', array( 'read' => true ) );
		foreach ( products() as $sku => $facts ) {
			seed_product( $sku, $facts );
		}
		seed_coupon();
		foreach ( users() as $login => $facts ) {
			seed_user( $login, $facts );
		}
		seed_classic_page();
	}

	/** Remember each value once, the first time, as { present, value }. */
	function record_originals(): void {
		if ( false !== get_option( OPTION_STORE ) ) {
			return;
		}
		$names = array_merge( array_keys( settings() ), array( 'woocommerce_cheque_settings' ) );
		$saved = array();
		foreach ( $names as $name ) {
			$value          = get_option( $name, '__polab_absent__' );
			$saved[ $name ] = array(
				'present' => '__polab_absent__' !== $value,
				'value'   => $value,
			);
		}
		add_option( OPTION_STORE, $saved, '', false );
		add_option( OPTION_CHECKOUT, get_option( 'woocommerce_checkout_page_id' ), '', false );
	}

	function seed_product( string $sku, array $facts ): void {
		$id      = wc_get_product_id_by_sku( $sku );
		$product = $id ? wc_get_product( $id ) : new \WC_Product_Simple();
		$product->set_name( $facts['name'] );
		$product->set_sku( $sku );
		$product->set_status( 'publish' );
		$product->set_regular_price( $facts['price'] );
		$product->set_virtual( $facts['virtual'] );
		$product->set_downloadable( $facts['virtual'] );
		$product->set_manage_stock( null !== $facts['stock'] );
		if ( null !== $facts['stock'] ) {
			$product->set_stock_quantity( $facts['stock'] );
		}
		$product->save();
	}

	function seed_coupon(): void {
		if ( wc_get_coupon_id_by_code( COUPON ) ) {
			return;
		}
		$coupon = new \WC_Coupon();
		$coupon->set_code( COUPON );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( 100 );
		$coupon->save();
	}

	function seed_user( string $login, array $facts ): void {
		$user = get_user_by( 'login', $login );
		$id   = $user ? $user->ID : wp_insert_user(
			array(
				'user_login' => $login,
				'user_pass'  => 'password',
				'user_email' => $login . '@example.com',
				'role'       => $facts['role'],
			)
		);
		if ( is_wp_error( $id ) ) {
			return;
		}
		wp_update_user(
			array(
				'ID'   => $id,
				'role' => $facts['role'],
			)
		);
		$billing = array(
			'first_name' => 'Lab',
			'last_name'  => ucfirst( substr( $login, 4 ) ),
			'address_1'  => '100 King St W',
			'city'       => 'Toronto',
			'state'      => 'ON',
			'postcode'   => 'M5H 1J9',
			'country'    => 'CA',
			'phone'      => '4165550100',
			'email'      => $login . '@example.com',
		);
		foreach ( $billing as $key => $value ) {
			update_user_meta( $id, 'billing_' . $key, $value );
		}
		if ( $facts['approved'] ) {
			update_user_option( $id, 'perfpo_approved', '1' );
		} else {
			delete_user_option( $id, 'perfpo_approved' );
		}
	}

	function seed_classic_page(): void {
		if ( get_page_by_path( CLASSIC_SLUG ) ) {
			return;
		}
		wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Lab classic checkout',
				'post_name'    => CLASSIC_SLUG,
				'post_content' => '[woocommerce_checkout]',
			)
		);
	}

	function remove(): void {
		remove_orders();
		foreach ( array_keys( products() ) as $sku ) {
			$id = wc_get_product_id_by_sku( $sku );
			if ( $id ) {
				wp_delete_post( $id, true );
			}
		}
		$coupon_id = wc_get_coupon_id_by_code( COUPON );
		if ( $coupon_id ) {
			wp_delete_post( $coupon_id, true );
		}
		$page = get_page_by_path( CLASSIC_SLUG );
		if ( $page ) {
			wp_delete_post( $page->ID, true );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( array_keys( users() ) as $login ) {
			$user = get_user_by( 'login', $login );
			if ( $user ) {
				if ( is_multisite() ) {
					require_once ABSPATH . 'wp-admin/includes/ms.php';
					wpmu_delete_user( $user->ID );
				} else {
					wp_delete_user( $user->ID );
				}
			}
		}
		remove_role( ROLE_TRADE );
		restore_originals();
	}

	/** Orders of the lab users whose billing email is a lab address. */
	function remove_orders(): void {
		foreach ( array_keys( users() ) as $login ) {
			$user = get_user_by( 'login', $login );
			if ( ! $user ) {
				continue;
			}
			$orders = wc_get_orders(
				array(
					'customer_id' => $user->ID,
					'limit'       => -1,
					'return'      => 'objects',
				)
			);
			foreach ( $orders as $order ) {
				if ( str_ends_with( $order->get_billing_email(), '@example.com' ) ) {
					$order->delete( true );
				}
			}
		}
	}

	function restore_originals(): void {
		$saved = get_option( OPTION_STORE );
		foreach ( is_array( $saved ) ? $saved : array() as $name => $was ) {
			if ( $was['present'] ) {
				update_option( $name, $was['value'] );
			} else {
				delete_option( $name );
			}
		}
		$page = get_option( OPTION_CHECKOUT );
		if ( false !== $page ) {
			update_option( 'woocommerce_checkout_page_id', $page );
		}
		foreach ( array( OPTION_MAILS, OPTION_STORE, OPTION_CHECKOUT ) as $name ) {
			delete_option( $name );
		}
	}

	function run( string $action ): void {
		if ( 'seed' === $action ) {
			seed();
		} elseif ( 'remove' === $action ) {
			remove();
		}
	}
}

// `wp eval-file store.php seed|remove`: WP-CLI sets $args. A test sets $perfpo_lab_action instead.
run( $perfpo_lab_action ?? ( $args[0] ?? '' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
