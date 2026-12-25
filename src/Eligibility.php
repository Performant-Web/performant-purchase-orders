<?php
/**
 * The one rule for who may use Pay on account: the gateway is on, the person is logged in and approved (SPEC F1, §9).
 *
 * Every place that offers or takes the method calls this, so the answer is the same everywhere (Must never 1).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders;

/**
 * Static answer to "may this request use Pay on account".
 */
final class Eligibility {

	/**
	 * Whether this request may use Pay on account. The cheapest checks run first and the answer is not cached, so an
	 * approval removed while a checkout page is open is seen when the order is placed (F1).
	 *
	 * @param int|null $user_id The user, 0 for a guest. Null means the current user.
	 * @return bool
	 */
	public static function allowed( ?int $user_id = null ): bool {
		if ( ! Settings::enabled() ) {
			return false;
		}

		$user_id = $user_id ?? get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}

		return Approval::is_approved( $user_id );
	}
}
