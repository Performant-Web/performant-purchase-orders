<?php
/**
 * The plugin never takes or refunds money and never calls out (SPEC Must never 2, 5, §12 NoMoneyNoNetworkTest).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use WP_UnitTestCase;

require_once __DIR__ . '/GatewayFixtures.php';

/**
 * A scan of the shipped code, and a full order placed with outside requests recorded.
 */
class NoMoneyNoNetworkTest extends WP_UnitTestCase {

	use GatewayFixtures;

	private const FORBIDDEN = array(
		'payment_complete(',
		'process_refund',
		'wc_create_refund',
		'wp_remote_',
		'wp_safe_remote_',
		'WP_Http',
		'curl_',
		'fsockopen',
		'stream_socket_client',
	);

	/**
	 * Every shipped PHP and JS file this scan covers.
	 *
	 * @return string[]
	 */
	private function shipped_files(): array {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/performant-purchase-orders.php', $root . '/uninstall.php' );
		foreach ( array( 'src', 'templates', 'assets' ) as $dir ) {
			if ( ! is_dir( $root . '/' . $dir ) ) {
				continue;
			}
			$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $iterator as $file ) {
				if ( $file->isFile() ) {
					$files[] = $file->getPathname();
				}
			}
		}
		return $files;
	}

	public function test_shipped_code_has_no_money_or_network_calls() {
		$files = $this->shipped_files();
		$this->assertContains( dirname( __DIR__, 2 ) . '/src/Gateway.php', $files );

		$found = array();
		foreach ( $files as $file ) {
			$source = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			foreach ( self::FORBIDDEN as $needle ) {
				if ( false !== strpos( $source, $needle ) ) {
					$found[] = basename( $file ) . ': ' . $needle;
				}
			}
		}
		$this->assertSame( array(), $found );
	}

	public function test_placing_an_order_makes_no_outside_request() {
		$this->gateway_set_up();
		$this->settings();
		$user = $this->flagged_customer();
		wp_set_current_user( $user );
		$order = $this->order_for( $user, $this->product( '25.00', 10 ) );

		$calls    = array();
		$recorder = static function ( $response, $args, $url ) use ( &$calls ) {
			$calls[] = $url;
			return new \WP_Error( 'perfpo_blocked', 'Outside requests are blocked in this test.' );
		};
		add_filter( 'pre_http_request', $recorder, 10, 3 );

		$_POST['perfpo_po_number'] = 'PO-1';
		$result                    = $this->gateway()->process_payment( $order->get_id() );

		remove_filter( 'pre_http_request', $recorder, 10 );
		$this->gateway_tear_down();

		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( array(), $calls );
	}
}
