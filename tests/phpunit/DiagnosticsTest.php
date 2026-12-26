<?php
/**
 * Copy diagnostics: the plugin's section in Site Health → Info (CORE C8, SPEC §9).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use Performant\PurchaseOrders\Diagnostics;
use Performant\PurchaseOrders\Gateway;
use Performant\PurchaseOrders\OrderMeta;
use Performant\PurchaseOrders\Settings;
use WP_UnitTestCase;

/**
 * Covers Diagnostics: the section's fields, and that it stores nothing personal (Must never 7).
 */
class DiagnosticsTest extends WP_UnitTestCase {

	use GatewayFixtures;

	public function set_up() {
		parent::set_up();
		$this->gateway_set_up();
	}

	public function tear_down() {
		$this->gateway_tear_down();
		parent::tear_down();
	}

	/**
	 * The section as Site Health builds it.
	 *
	 * @return array<string, mixed>
	 */
	private function section(): array {
		$info = apply_filters( 'debug_information', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Site Health's own filter.
		return $info[ Diagnostics::SECTION ];
	}

	public function test_section_has_eleven_fields_in_order() {
		$section = $this->section();

		$this->assertSame( 'Performant Purchase Orders', $section['label'] );
		$this->assertSame(
			array(
				'Plugin version',
				'Data version',
				'Pay on account enabled',
				'PO number field',
				'Terms text set',
				'Approved roles',
				'Customers approved on this site',
				'Remove PO numbers on uninstall',
				'Checkout',
				'Order storage',
				'Orders placed with Pay on account',
			),
			array_column( $section['fields'], 'label' )
		);
	}

	public function test_every_field_has_a_value_and_an_untranslated_debug_value() {
		foreach ( $this->section()['fields'] as $field ) {
			$this->assertArrayHasKey( 'value', $field );
			$this->assertArrayHasKey( 'debug', $field );
		}
	}

	public function test_customer_count_counts_flagged_customers() {
		$this->flagged_customer();
		$this->flagged_customer();
		$this->unflagged_customer();

		$this->assertSame( '2', $this->field_value( 'Customers approved on this site' ) );
	}

	public function test_terms_text_is_reported_as_set_but_never_shown() {
		$this->settings( array( 'terms' => 'IBAN DE00 1234' ) );

		$this->assertSame( 'Yes', $this->field_value( 'Terms text set' ) );
		$this->assertStringNotContainsString( 'IBAN', wp_json_encode( $this->section() ) );
	}

	public function test_no_po_number_appears_in_the_section() {
		$product = $this->product();
		$order   = $this->order_for( $this->flagged_customer(), $product );
		$order->set_payment_method( Gateway::ID );
		$order->save();
		OrderMeta::set( $order, 'PO-5520' );

		$this->assertSame( '1', $this->field_value( 'Orders placed with Pay on account' ) );
		$this->assertStringNotContainsString( '5520', wp_json_encode( $this->section() ) );
	}

	public function test_settings_are_reported_with_their_stored_values() {
		$this->settings(
			array(
				'po_field'       => 'optional',
				'roles'          => array( 'customer' ),
				'remove_numbers' => 'yes',
			)
		);

		$this->assertSame( 'Optional', $this->field_value( 'PO number field' ) );
		$this->assertSame( 'customer', $this->field_value( 'Approved roles' ) );
		$this->assertSame( 'Yes', $this->field_value( 'Remove PO numbers on uninstall' ) );
		$this->assertSame( 'Yes', $this->field_value( 'Pay on account enabled' ) );
	}

	public function test_registering_adds_no_query() {
		global $wpdb;
		$before = $wpdb->num_queries;

		Diagnostics::register();

		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertNotFalse( has_filter( 'debug_information', array( Diagnostics::class, 'add_section' ) ) );
	}

	/**
	 * The value of one field, by its label.
	 *
	 * @param string $label The field's label.
	 * @return string
	 */
	private function field_value( string $label ): string {
		foreach ( $this->section()['fields'] as $field ) {
			if ( $field['label'] === $label ) {
				return (string) $field['value'];
			}
		}
		$this->fail( "No field labelled {$label}." );
	}
}
