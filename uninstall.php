<?php
/**
 * Uninstall: removes the gateway settings, every approval and the schema version (SPEC §14).
 *
 * @package Performant\PurchaseOrders
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Lifecycle.php';

Performant\PurchaseOrders\Lifecycle::uninstall();
