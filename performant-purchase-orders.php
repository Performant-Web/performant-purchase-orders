<?php
/**
 * Plugin Name:       Performant Purchase Orders
 * Description:       Let customers you approve order on account: a purchase order number at checkout, your terms, and the number on the order, emails and invoices.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.3
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-purchase-orders
 *
 * @package Performant\PurchaseOrders
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFPO_VERSION', '0.1.0' );
define( 'PERFPO_FILE', __FILE__ );
define( 'PERFPO_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';
require_once __DIR__ . '/src/Lifecycle.php';

register_activation_hook( PERFPO_FILE, array( 'Performant\\PurchaseOrders\\Lifecycle', 'activate' ) );

if ( ! Performant\PurchaseOrders\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\PurchaseOrders\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\PurchaseOrders\Autoloader::register( __DIR__ . '/src' );
require_once __DIR__ . '/src/functions.php';

add_action( 'plugins_loaded', array( Performant\PurchaseOrders\Plugin::class, 'boot' ) );
