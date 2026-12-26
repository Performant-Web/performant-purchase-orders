<?php
/**
 * Gateway settings: defaults, readers, form fields and terms validation (SPEC F6, §9 Settings, §12 SettingsTest).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Tests;

use InvalidArgumentException;
use Performant\PurchaseOrders\Settings;
use WP_UnitTestCase;

/**
 * Covers Settings.
 */
class SettingsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( Settings::OPTION );
	}

	public function tear_down() {
		remove_filter( 'gettext', array( $this, 'shout_our_strings' ), 10 );
		delete_option( Settings::OPTION );
		parent::tear_down();
	}

	/**
	 * Upper-cases only our own text domain, so a test can see that our strings went through __().
	 *
	 * @param string $translation The translated text.
	 * @param string $text        The original text.
	 * @param string $domain      The text domain.
	 * @return string
	 */
	public function shout_our_strings( $translation, $text, $domain ) {
		return 'performant-purchase-orders' === $domain ? strtoupper( $translation ) : $translation;
	}

	public function test_defaults_when_no_option_is_stored() {
		$this->assertFalse( Settings::enabled() );
		$this->assertSame( 'Pay on account', Settings::title() );
		$this->assertSame( '', Settings::terms() );
		$this->assertTrue( Settings::po_required() );
		$this->assertSame( array(), Settings::approved_roles() );
		$this->assertFalse( Settings::remove_numbers_on_uninstall() );
	}

	public function test_a_non_array_option_is_treated_as_missing() {
		update_option( Settings::OPTION, 'garbage' );

		$this->assertFalse( Settings::enabled() );
		$this->assertSame( 'Pay on account', Settings::title() );
		$this->assertTrue( Settings::po_required() );
	}

	public function test_stored_values_are_read_back() {
		update_option(
			Settings::OPTION,
			array(
				'enabled'        => 'yes',
				'title'          => 'Invoice me',
				'terms'          => 'Net 30',
				'po_field'       => 'optional',
				'roles'          => array( 'customer' ),
				'remove_numbers' => 'yes',
			)
		);

		$this->assertTrue( Settings::enabled() );
		$this->assertSame( 'Invoice me', Settings::title() );
		$this->assertSame( 'Net 30', Settings::terms() );
		$this->assertFalse( Settings::po_required() );
		$this->assertSame( array( 'customer' ), Settings::approved_roles() );
		$this->assertTrue( Settings::remove_numbers_on_uninstall() );
	}

	public function test_a_title_of_only_spaces_gives_the_default() {
		update_option( Settings::OPTION, array( 'title' => '   ' ) );

		$this->assertSame( 'Pay on account', Settings::title() );
	}

	public function test_enabled_is_true_only_for_yes() {
		update_option( Settings::OPTION, array( 'enabled' => 'no' ) );
		$this->assertFalse( Settings::enabled() );

		update_option( Settings::OPTION, array( 'enabled' => true ) );
		$this->assertFalse( Settings::enabled() );
	}

	public function test_po_field_optional_gives_false_and_anything_else_gives_required() {
		update_option( Settings::OPTION, array( 'po_field' => 'optional' ) );
		$this->assertFalse( Settings::po_required() );

		update_option( Settings::OPTION, array( 'po_field' => 'nonsense' ) );
		$this->assertTrue( Settings::po_required() );
	}

	public function test_unknown_roles_are_dropped_and_stored_order_is_kept() {
		update_option( Settings::OPTION, array( 'roles' => array( 'customer', 'no_such_role' ) ) );

		$this->assertSame( array( 'customer' ), Settings::approved_roles() );
	}

	public function test_a_non_array_roles_value_gives_no_roles() {
		update_option( Settings::OPTION, array( 'roles' => 'customer' ) );

		$this->assertSame( array(), Settings::approved_roles() );
	}

	public function test_readers_see_a_new_value_in_the_same_request() {
		update_option( Settings::OPTION, array( 'enabled' => 'no' ) );
		$this->assertFalse( Settings::enabled() );

		update_option(
			Settings::OPTION,
			array(
				'enabled' => 'yes',
				'title'   => 'Net 30',
			)
		);

		$this->assertTrue( Settings::enabled() );
		$this->assertSame( 'Net 30', Settings::title() );
	}

	public function test_validate_terms_keeps_line_breaks_and_strips_tags() {
		$this->assertSame( "Net 30\nNo returns", Settings::validate_terms( "Net 30\n<b>No returns</b>" ) );
	}

	public function test_validate_terms_accepts_500_characters_including_multibyte() {
		$text = str_repeat( 'é', 500 );

		$this->assertSame( $text, Settings::validate_terms( $text ) );
	}

	public function test_validate_terms_refuses_501_characters() {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'The terms text can be up to 500 characters.' );

		Settings::validate_terms( str_repeat( 'a', 501 ) );
	}

	public function test_form_fields_have_the_keys_in_order_with_the_defaults() {
		$fields = Settings::form_fields();

		$this->assertSame(
			array( 'enabled', 'title', 'terms', 'po_field', 'roles', 'remove_numbers' ),
			array_keys( $fields )
		);
		$this->assertSame( 'no', $fields['enabled']['default'] );
		$this->assertSame( 'Pay on account', $fields['title']['default'] );
		$this->assertSame( '', $fields['terms']['default'] );
		$this->assertSame( 'required', $fields['po_field']['default'] );
		$this->assertSame( array(), $fields['roles']['default'] );
		$this->assertSame( 'no', $fields['remove_numbers']['default'] );
		$this->assertSame( 500, $fields['terms']['custom_attributes']['maxlength'] );
		$this->assertSame( 'wc-enhanced-select', $fields['roles']['class'] );
		$this->assertSame( wp_roles()->get_names(), $fields['roles']['options'] );
	}

	public function test_admin_strings_and_the_terms_error_are_translatable() {
		add_filter( 'gettext', array( $this, 'shout_our_strings' ), 10, 3 );

		$fields = Settings::form_fields();
		$this->assertSame( 'TITLE', $fields['title']['title'] );
		$this->assertSame(
			'ALSO REMOVE PURCHASE ORDER NUMBERS FROM ORDERS WHEN THE PLUGIN IS DELETED',
			$fields['remove_numbers']['label']
		);

		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'THE TERMS TEXT CAN BE UP TO 500 CHARACTERS.' );
		Settings::validate_terms( str_repeat( 'a', 501 ) );
	}
}
