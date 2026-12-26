<?php
/**
 * The gateway's stored settings, their defaults, the WooCommerce form fields and the terms check (SPEC F6, §9).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

use InvalidArgumentException;

/**
 * The one reader of the gateway's settings. Nothing else reads the option.
 */
final class Settings {

	const OPTION    = 'woocommerce_perfpo_account_settings';
	const TERMS_MAX = 500;
	const TITLE_DEF = 'Pay on account';

	/**
	 * The stored settings merged over the defaults. get_option() keeps its own in-request cache and
	 * update_option() refreshes it, so readers see a new value in the same request without a copy of
	 * our own.
	 *
	 * @return array<string, mixed>
	 */
	private static function stored() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * The default for every key. A fresh install has these, so the method is disabled and nobody is approved (F6).
	 *
	 * @return array<string, mixed>
	 */
	private static function defaults() {
		return array(
			'enabled'        => 'no',
			'title'          => self::TITLE_DEF,
			'terms'          => '',
			'po_field'       => 'required',
			'roles'          => array(),
			'remove_numbers' => 'no',
		);
	}

	/**
	 * Whether the method is switched on. Only the stored 'yes' counts.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return 'yes' === self::stored()['enabled'];
	}

	/**
	 * The title customers see at checkout; the default when the stored title is blank.
	 *
	 * @return string
	 */
	public static function title() {
		$title = self::stored()['title'];
		$title = is_string( $title ) ? trim( $title ) : '';
		return '' === $title ? self::TITLE_DEF : $title;
	}

	/**
	 * The terms text, as saved (see validate_terms()).
	 *
	 * @return string
	 */
	public static function terms() {
		$terms = self::stored()['terms'];
		return is_string( $terms ) ? $terms : '';
	}

	/**
	 * Whether a PO number is required. Only the stored 'optional' turns the requirement off; any other value means required.
	 *
	 * @return bool
	 */
	public static function po_required() {
		return 'optional' !== self::stored()['po_field'];
	}

	/**
	 * The roles that are always approved, in stored order. Roles that no longer exist are dropped.
	 *
	 * @return string[]
	 */
	public static function approved_roles() {
		$roles = self::stored()['roles'];
		if ( ! is_array( $roles ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$roles,
				static function ( $role ) {
					return is_string( $role ) && wp_roles()->is_role( $role );
				}
			)
		);
	}

	/**
	 * Whether the uninstall should remove the PO numbers from orders (SPEC §14).
	 *
	 * @return bool
	 */
	public static function remove_numbers_on_uninstall() {
		return 'yes' === self::stored()['remove_numbers'];
	}

	/**
	 * The WC_Settings_API field definitions for the gateway's settings screen, in screen order.
	 *
	 * @return array<string, mixed>
	 */
	public static function form_fields() {
		return array(
			'enabled'        => self::field( __( 'Enable/Disable', 'performant-purchase-orders' ), 'checkbox', 'no', array( 'label' => __( 'Enable Pay on account', 'performant-purchase-orders' ) ) ),
			'title'          => self::field( __( 'Title', 'performant-purchase-orders' ), 'text', self::TITLE_DEF, array( 'description' => __( 'The name customers see at checkout.', 'performant-purchase-orders' ) ) ),
			'terms'          => self::field(
				__( 'Terms', 'performant-purchase-orders' ),
				'textarea',
				'',
				array(
					'description'       => __( 'Shown under the method at checkout, on the thank-you page and in the on-hold email. Plain text, up to 500 characters.', 'performant-purchase-orders' ),
					'custom_attributes' => array( 'maxlength' => self::TERMS_MAX ),
				)
			),
			'po_field'       => self::field(
				__( 'Purchase order number', 'performant-purchase-orders' ),
				'select',
				'required',
				array(
					'options' => array(
						'required' => __( 'Required', 'performant-purchase-orders' ),
						'optional' => __( 'Optional', 'performant-purchase-orders' ),
					),
				)
			),
			'roles'          => self::field(
				__( 'Always approved roles', 'performant-purchase-orders' ),
				'multiselect',
				array(),
				array(
					'class'       => 'wc-enhanced-select',
					'description' => __( 'Every user with one of these roles can pay on account. Leave empty to approve customers one by one.', 'performant-purchase-orders' ),
					'options'     => wp_roles()->get_names(),
				)
			),
			'remove_numbers' => self::field( __( 'Uninstall', 'performant-purchase-orders' ), 'checkbox', 'no', array( 'label' => __( 'Also remove purchase order numbers from orders when the plugin is deleted', 'performant-purchase-orders' ) ) ),
		);
	}

	/**
	 * One WC_Settings_API field definition.
	 *
	 * @param string               $title The heading shown beside the field.
	 * @param string               $type  The WooCommerce field type.
	 * @param mixed                $value The default value.
	 * @param array<string, mixed> $extra Keys added to or replacing the base definition (label, description, options...).
	 * @return array<string, mixed>
	 */
	private static function field( $title, $type, $value, array $extra = array() ) {
		return array_merge(
			array(
				'title'   => $title,
				'type'    => $type,
				'default' => $value,
			),
			$extra
		);
	}

	/**
	 * Check the terms text and clean it: line breaks kept, tags removed. Refuses rather than cutting
	 * the text short (F2 does the same for the PO number).
	 *
	 * @param string $raw What the owner typed.
	 * @return string
	 * @throws InvalidArgumentException When the cleaned text is longer than 500 characters.
	 */
	public static function validate_terms( $raw ) {
		$clean = sanitize_textarea_field( (string) $raw );
		if ( mb_strlen( $clean ) > self::TERMS_MAX ) {
			throw new InvalidArgumentException( esc_html__( 'The terms text can be up to 500 characters.', 'performant-purchase-orders' ) );
		}
		return $clean;
	}
}
