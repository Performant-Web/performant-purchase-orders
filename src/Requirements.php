<?php
/**
 * Minimum PHP, WordPress and WooCommerce versions.
 *
 * Loaded before the version check, so it must parse on old PHP: no PHP 8 syntax.
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

/**
 * Checks the running PHP and WordPress against the minimums (80% rule, factory DECISIONS.md row 29).
 */
final class Requirements {

	const MIN_PHP = '8.0';
	const MIN_WP  = '6.8';
	const MIN_WC  = '11.2';

	/**
	 * Whether the running versions meet the minimums. No translation calls, so it is safe while plugins load.
	 *
	 * @param string $php_version Running PHP version.
	 * @param string $wp_version  Running WordPress version (pre-release suffixes allowed).
	 * @return bool
	 */
	public static function are_met( $php_version, $wp_version ) {
		return version_compare( $php_version, self::MIN_PHP, '>=' )
			&& version_compare( self::release( $wp_version ), self::MIN_WP, '>=' );
	}

	/**
	 * Unmet requirements as human-readable messages; empty when all are met.
	 *
	 * @param string $php_version Running PHP version.
	 * @param string $wp_version  Running WordPress version (pre-release suffixes allowed).
	 * @return string[]
	 */
	public static function unmet( $php_version, $wp_version ) {
		$unmet = array();
		if ( version_compare( $php_version, self::MIN_PHP, '<' ) ) {
			/* translators: 1: required PHP version, 2: running PHP version. */
			$unmet[] = sprintf( __( 'Performant Purchase Orders needs PHP %1$s or newer; this site runs %2$s.', 'performant-purchase-orders' ), self::MIN_PHP, $php_version );
		}
		if ( version_compare( self::release( $wp_version ), self::MIN_WP, '<' ) ) {
			/* translators: 1: required WordPress version, 2: running WordPress version. */
			$unmet[] = sprintf( __( 'Performant Purchase Orders needs WordPress %1$s or newer; this site runs %2$s.', 'performant-purchase-orders' ), self::MIN_WP, $wp_version );
		}
		return $unmet;
	}

	/**
	 * Show the unmet requirements on the Plugins screen only.
	 *
	 * @return void
	 */
	public static function render_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		foreach ( self::unmet( PHP_VERSION, get_bloginfo( 'version' ) ) as $message ) {
			printf( '<div class="notice notice-error" data-perfpo-notice><p>%s</p></div>', esc_html( $message ) );
		}
	}

	/**
	 * Whether WooCommerce is active and new enough. No translation calls, so it is safe at plugins_loaded.
	 *
	 * @param string|null $wc_version Running WooCommerce version, or null when WooCommerce is not loaded.
	 * @return bool
	 */
	public static function woocommerce_is_met( $wc_version ) {
		return null !== $wc_version && version_compare( self::release( $wc_version ), self::MIN_WC, '>=' );
	}

	/**
	 * Whether WooCommerce is active and new enough, as human-readable messages; empty when it is.
	 *
	 * @param string|null $wc_version Running WooCommerce version, or null when WooCommerce is not loaded.
	 * @return string[]
	 */
	public static function woocommerce_unmet( $wc_version ) {
		if ( null === $wc_version ) {
			return array( __( 'Performant Purchase Orders needs WooCommerce to be active.', 'performant-purchase-orders' ) );
		}
		if ( version_compare( self::release( $wc_version ), self::MIN_WC, '<' ) ) {
			/* translators: 1: required WooCommerce version, 2: running WooCommerce version. */
			return array( sprintf( __( 'Performant Purchase Orders needs WooCommerce %1$s or newer; this site runs %2$s.', 'performant-purchase-orders' ), self::MIN_WC, $wc_version ) );
		}
		return array();
	}

	/**
	 * Show the unmet WooCommerce requirement on the Plugins screen only.
	 *
	 * @return void
	 */
	public static function render_woocommerce_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		foreach ( self::woocommerce_unmet( defined( 'WC_VERSION' ) ? WC_VERSION : null ) as $message ) {
			printf( '<div class="notice notice-error" data-perfpo-notice><p>%s</p></div>', esc_html( $message ) );
		}
	}

	/**
	 * The release number without a pre-release suffix, so 6.8-RC1 counts as 6.8 (and 11.2.0-beta.1 as 11.2.0).
	 *
	 * @param string $version WordPress or WooCommerce version.
	 * @return string
	 */
	private static function release( $version ) {
		return (string) preg_replace( '/-.*$/', '', $version );
	}
}
