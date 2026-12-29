<?php
/**
 * Approving customers on their profile and from the Users list (SPEC F6, F1, §9 UserScreens).
 *
 * Admin only. Every write goes through Approval::set(), which holds the permission rule. Nothing here approves anyone by
 * itself (Must never 6).
 *
 * @package Performant\PurchaseOrders
 */

namespace Performant\PurchaseOrders\Admin;

use Performant\PurchaseOrders\Approval;
use Performant\PurchaseOrders\Settings;
use WP_User;
use WP_Users_List_Table;

/**
 * The profile checkbox, the Users list column and the bulk actions.
 */
final class UserScreens {

	/**
	 * The approved users among the current page of the Users list, read once per request.
	 *
	 * @var int[]|null
	 */
	private static $page_approved = null;

	/**
	 * Hook the screens.
	 */
	public static function register(): void {
		add_action( 'show_user_profile', array( self::class, 'render_section' ) );
		add_action( 'edit_user_profile', array( self::class, 'render_section' ) );
		add_action( 'personal_options_update', array( self::class, 'save' ) );
		add_action( 'edit_user_profile_update', array( self::class, 'save' ) );

		add_filter( 'manage_users_columns', array( self::class, 'add_column' ) );
		add_filter( 'manage_users_custom_column', array( self::class, 'column_cell' ), 10, 3 );

		add_filter( 'bulk_actions-users', array( self::class, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-users', array( self::class, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'render_notice' ) );
	}

	/**
	 * Whether the current user may see and use the controls.
	 *
	 * @return bool
	 */
	private static function can_manage(): bool {
		return current_user_can( 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
	}

	/**
	 * The "Pay on account" section of the profile.
	 *
	 * @param \WP_User $user The user being edited.
	 */
	public static function render_section( $user ): void {
		if ( ! Approval::can_change( $user->ID ) ) {
			return;
		}
		$by_role = array() !== array_intersect( $user->roles, Settings::approved_roles() );
		?>
		<h2><?php esc_html_e( 'Pay on account', 'performant-purchase-orders' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Approval', 'performant-purchase-orders' ); ?></th>
				<td>
					<?php wp_nonce_field( 'perfpo_approve_' . $user->ID, 'perfpo_approve_nonce' ); ?>
					<label for="perfpo_approved">
						<input type="checkbox" name="perfpo_approved" id="perfpo_approved" value="1" <?php checked( Approval::is_flagged( $user->ID ) ); ?> />
						<?php esc_html_e( 'Approved to pay on account', 'performant-purchase-orders' ); ?>
					</label>
					<?php if ( $by_role ) : ?>
						<p class="description"><?php esc_html_e( 'Approved through their role.', 'performant-purchase-orders' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save the checkbox when the section was posted.
	 *
	 * @param int $user_id The user being saved.
	 */
	public static function save( $user_id ): void {
		if ( ! isset( $_POST['perfpo_approve_nonce'] ) ) {
			return;
		}
		$user_id = (int) $user_id;
		$nonce   = sanitize_text_field( wp_unslash( $_POST['perfpo_approve_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'perfpo_approve_' . $user_id ) || ! Approval::can_change( $user_id ) ) {
			wp_die( esc_html__( 'You are not allowed to change this approval.', 'performant-purchase-orders' ), '', array( 'response' => 403 ) );
		}
		Approval::set( $user_id, ! empty( $_POST['perfpo_approved'] ) );
	}

	/**
	 * Add the column after the role column.
	 *
	 * @param mixed $columns Column key => heading.
	 * @return mixed
	 */
	public static function add_column( $columns ) {
		if ( ! is_array( $columns ) || ! self::can_manage() ) {
			return $columns;
		}
		$heading = __( 'Pay on account', 'performant-purchase-orders' );
		$result  = array();
		$placed  = false;
		foreach ( $columns as $key => $label ) {
			$result[ $key ] = $label;
			if ( 'role' === $key ) {
				$result['perfpo_approved'] = $heading;
				$placed                    = true;
			}
		}
		if ( ! $placed ) {
			$result['perfpo_approved'] = $heading;
		}
		return $result;
	}

	/**
	 * Print "Approved" for an approved user, nothing otherwise.
	 *
	 * @param mixed  $output      The cell so far.
	 * @param string $column_name The column.
	 * @param int    $user_id     The user.
	 * @return mixed
	 */
	public static function column_cell( $output, $column_name, $user_id ) {
		if ( 'perfpo_approved' !== $column_name ) {
			return $output;
		}
		if ( null === self::$page_approved ) {
			self::$page_approved = Approval::approved_among( self::page_user_ids( (int) $user_id ) );
		}
		return in_array( (int) $user_id, self::$page_approved, true ) ? esc_html__( 'Approved', 'performant-purchase-orders' ) : '';
	}

	/**
	 * The ids on the list table's current page, or just this user.
	 *
	 * @param int $fallback The user of the cell being printed.
	 * @return int[]
	 */
	private static function page_user_ids( int $fallback ): array {
		$table = $GLOBALS['wp_list_table'] ?? null;
		if ( $table instanceof WP_Users_List_Table && array() !== $table->items ) {
			return array_map(
				static function ( $item ) {
					return $item instanceof WP_User ? (int) $item->ID : (int) $item;
				},
				$table->items
			);
		}
		return array( $fallback );
	}

	/**
	 * Forget the page's approvals (for tests, which render several lists in one request).
	 */
	public static function reset(): void {
		self::$page_approved = null;
	}

	/**
	 * Add the two bulk actions.
	 *
	 * @param mixed $actions Action key => label.
	 * @return mixed
	 */
	public static function add_bulk_actions( $actions ) {
		if ( ! is_array( $actions ) || ! self::can_manage() ) {
			return $actions;
		}
		$actions['perfpo_approve']   = __( 'Approve for pay on account', 'performant-purchase-orders' );
		$actions['perfpo_unapprove'] = __( 'Remove approval', 'performant-purchase-orders' );
		return $actions;
	}

	/**
	 * Run a bulk action. Core has already checked the bulk-users nonce.
	 *
	 * @param mixed  $redirect_to Where to go afterwards.
	 * @param string $action      The chosen action.
	 * @param mixed  $user_ids    The selected users.
	 * @return mixed
	 */
	public static function handle_bulk( $redirect_to, $action, $user_ids ) {
		if ( 'perfpo_approve' !== $action && 'perfpo_unapprove' !== $action ) {
			return $redirect_to;
		}
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You are not allowed to change approvals.', 'performant-purchase-orders' ), '', array( 'response' => 403 ) );
		}
		$approve = 'perfpo_approve' === $action;
		$changed = 0;
		$skipped = 0;
		foreach ( (array) $user_ids as $user_id ) {
			$user_id = (int) $user_id;
			if ( Approval::set( $user_id, $approve ) ) {
				++$changed;
			} elseif ( Approval::is_flagged( $user_id ) !== $approve ) {
				// Not changed and not already in the wanted state: refused.
				++$skipped;
			}
		}
		// The counts are stored for this user, not put in the URL: the notice shows only what we really did.
		set_transient(
			self::result_key(),
			array(
				'approve' => $approve,
				'done'    => $changed,
				'skipped' => $skipped,
			),
			5 * MINUTE_IN_SECONDS
		);
		// A bare marker, no counts: it lets the notice read the stored result only after a bulk action,
		// so a plain Users list adds no query (SPEC §10).
		return add_query_arg( 'perfpo_bulk', '1', $redirect_to );
	}

	/**
	 * The transient key of the current user's last bulk result.
	 *
	 * @return string
	 */
	private static function result_key(): string {
		return 'perfpo_bulk_' . get_current_user_id();
	}

	/**
	 * The count notice on the Users list after a bulk action, shown once from the stored result.
	 */
	public static function render_notice(): void {
		global $pagenow;
		if ( 'users.php' !== $pagenow || ! isset( $_GET['perfpo_bulk'] ) || ! self::can_manage() ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A marker only; the counts come from the stored result.
			return;
		}
		$result = get_transient( self::result_key() );
		if ( ! is_array( $result ) ) {
			return;
		}
		delete_transient( self::result_key() );
		self::print_result( $result );
	}

	/**
	 * Print the stored bulk result as a success notice.
	 *
	 * @param array<string, mixed> $result The approve flag, the number changed and the number skipped.
	 */
	private static function print_result( array $result ): void {
		$done    = (int) ( $result['done'] ?? 0 );
		$skipped = (int) ( $result['skipped'] ?? 0 );
		$approve = ! empty( $result['approve'] );

		$message = $approve
			/* translators: %s: number of users. */
			? _n( '%s user approved to pay on account.', '%s users approved to pay on account.', $done, 'performant-purchase-orders' )
			/* translators: %s: number of users. */
			: _n( 'Approval removed from %s user.', 'Approval removed from %s users.', $done, 'performant-purchase-orders' );
		$message = sprintf( $message, number_format_i18n( $done ) );
		if ( $skipped > 0 ) {
			/* translators: %s: number of users. */
			$message .= ' ' . sprintf( _n( '%s user was skipped: you can\'t edit them.', '%s users were skipped: you can\'t edit them.', $skipped, 'performant-purchase-orders' ), number_format_i18n( $skipped ) );
		}
		printf( '<div class="notice notice-success is-dismissible" data-perfpo-notice><p>%s</p></div>', esc_html( $message ) );
	}
}
