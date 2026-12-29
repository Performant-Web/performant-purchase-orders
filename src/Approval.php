<?php
/**
 * Who is approved to see Pay on account: the per-site flag, the approved roles and the public filter (SPEC F1, F6, §9).
 *
 * This is the only code that reads or writes who is approved. Nothing here runs on a hook, so nothing approves anyone by
 * itself (Must never 6).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

/**
 * Static reads and writes of a customer's approval.
 */
final class Approval {

	const FLAG = 'perfpo_approved';

	/**
	 * The user meta key for this site's flag. The blog prefix keeps approval per site on multisite; get_user_option() is
	 * not used because it falls back to the unprefixed key and would approve the user on every site.
	 *
	 * @return string
	 */
	public static function meta_key() {
		global $wpdb;
		return $wpdb->get_blog_prefix() . self::FLAG;
	}

	/**
	 * Whether the staff member has ticked this user as approved on this site. A role approval does not count.
	 *
	 * @param int $user_id The user.
	 * @return bool
	 */
	public static function is_flagged( $user_id ) {
		return '1' === get_user_meta( (int) $user_id, self::meta_key(), true );
	}

	/**
	 * Whether this user may see Pay on account on this site: flagged, or has an approved role, unless the filter says otherwise.
	 * Guests and missing users are never approved, and the filter does not run for them.
	 *
	 * @param int $user_id The user, 0 for a guest.
	 * @return bool
	 */
	public static function is_approved( $user_id ) {
		$user_id = (int) $user_id;
		$user    = $user_id > 0 ? get_userdata( $user_id ) : false;
		if ( ! $user ) {
			return false;
		}

		$approved = self::is_flagged( $user_id ) || array() !== array_intersect( $user->roles, Settings::approved_roles() );

		/**
		 * Lets other code decide whether a user is approved to pay on account (public API).
		 *
		 * @param bool $approved The stored answer.
		 * @param int  $user_id  The user.
		 */
		return (bool) apply_filters( 'perfpo_user_is_approved', $approved, $user_id );
	}

	/**
	 * Whether the current user may change this user's approval. The screens use it too, so a control is shown only to
	 * someone whose save would be accepted.
	 *
	 * @param int $user_id The customer.
	 * @return bool
	 */
	public static function can_change( $user_id ) {
		$user_id = (int) $user_id;
		return current_user_can( 'manage_woocommerce' ) && self::may_edit( $user_id ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
	}

	/**
	 * Flags or unflags a user. Only a person who can manage WooCommerce and edit that user can do it, here as well as on
	 * the screens, so no caller can approve without the check.
	 *
	 * @param int  $user_id  The customer.
	 * @param bool $approved True to approve, false to remove the flag.
	 * @return bool True only when the stored flag changed.
	 */
	public static function set( $user_id, $approved ) {
		$user_id = (int) $user_id;
		if ( $user_id <= 0 || ! get_userdata( $user_id ) ) {
			return false;
		}
		if ( ! self::can_change( $user_id ) ) {
			return false;
		}

		if ( $approved ) {
			if ( self::is_flagged( $user_id ) ) {
				return false;
			}
			return false !== update_user_meta( $user_id, self::meta_key(), '1' );
		}

		if ( ! self::is_flagged( $user_id ) ) {
			return false;
		}
		return delete_user_meta( $user_id, self::meta_key() );
	}

	/**
	 * Whether the current user may edit this user. Multisite keeps edit_user network-wide, so only network managers get
	 * it there; a site's administrator is checked with promote_user instead. Core does not limit promote_user to this
	 * site's members, so the membership check is here: approval is per site (F1).
	 *
	 * @param int $user_id The user.
	 * @return bool
	 */
	private static function may_edit( $user_id ) {
		if ( current_user_can( 'edit_user', $user_id ) ) {
			return true;
		}
		return is_multisite() && is_user_member_of_blog( $user_id ) && current_user_can( 'promote_user', $user_id );
	}

	/**
	 * The approved ones among these users, in the order given. Loads their meta in one query for the Users list.
	 *
	 * @param int[] $user_ids The users.
	 * @return int[]
	 */
	public static function approved_among( array $user_ids ) {
		$ids = array_values( array_map( 'intval', $user_ids ) );
		update_meta_cache( 'user', $ids );

		return array_values(
			array_filter(
				$ids,
				static function ( $id ) {
					return self::is_approved( $id );
				}
			)
		);
	}
}
