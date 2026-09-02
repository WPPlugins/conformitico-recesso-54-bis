<?php
/**
 * Admin: bulk actions for the withdrawal CPT listing.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bulk actions for the withdrawal CPT listing.
 */
class BulkActions {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_filter( 'bulk_actions-edit-r54b_richiesta', array( self::class, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-r54b_richiesta', array( self::class, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'bulk_action_notice' ) );
	}

	/**
	 * Register bulk actions for the withdrawal listing.
	 *
	 * Rejection is intentionally NOT a bulk action: rejecting a withdrawal
	 * request requires a written reason (legally and as a matter of customer
	 * service), and bulk mode cannot collect that reason. Accept and complete
	 * are safe in bulk because they do not require justification toward the
	 * customer.
	 *
	 * The native "Edit" bulk action is also removed because the inline editor
	 * shown by WordPress on this CPT surfaces fields that do not apply to
	 * withdrawal requests.
	 *
	 * @param array $actions Existing bulk actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {

		unset( $actions['edit'] );

		$actions['r54b_mark_accepted']  = __( 'Mark as accepted', 'conformitico-recesso-54-bis' );
		$actions['r54b_mark_completed'] = __( 'Mark as completed', 'conformitico-recesso-54-bis' );
		$actions['r54b_export_csv']     = __( 'Export to CSV', 'conformitico-recesso-54-bis' );

		return $actions;
	}

	/**
	 * Handle bulk status changes.
	 *
	 * No comment can be supplied in bulk mode, so the customer email goes out
	 * with the default body for each status. Use the per-request metabox if you
	 * need to include a custom message.
	 *
	 * @param string $redirect_to Redirect URL.
	 * @param string $action      Action key.
	 * @param array  $post_ids    Selected post IDs.
	 * @return string Redirect URL with feedback args.
	 */
	public static function handle_bulk_actions( $redirect_to, $action, $post_ids ) {

		// Export is not a status change: stream the selected requests as a CSV and
		// exit right here. We cannot hand off to admin-post.php by returning a
		// redirect URL, because edit.php strips the `action` query arg from the
		// bulk-action redirect target immediately after this filter runs — the
		// browser would land on a blank admin-post.php with no action to dispatch.
		// The bulk-action nonce was already verified by core (check_admin_referer
		// 'bulk-posts') before this filter fires, and the capability is re-checked
		// below. A hand-picked selection export never includes PII.
		if ( 'r54b_export_csv' === $action ) {

			if ( ! current_user_can( 'edit_r54b_richieste' ) ) {
				return $redirect_to;
			}

			$ids = array_filter( array_map( 'absint', (array) $post_ids ) );

			if ( empty( $ids ) ) {
				return $redirect_to;
			}

			$posts = get_posts(
				array(
					'post_type'      => 'r54b_richiesta',
					'post_status'    => 'publish',
					'posts_per_page' => -1,
					'no_found_rows'  => true,
					'orderby'        => 'date',
					'order'          => 'DESC',
					'post__in'       => $ids,
				)
			);

			Export::stream_csv( $posts );
		}

		$map = array(
			'r54b_mark_accepted'  => 'accepted',
			'r54b_mark_completed' => 'completed',
		);

		if ( ! isset( $map[ $action ] ) ) {
			return $redirect_to;
		}

		if ( ! current_user_can( 'edit_r54b_richieste' ) ) {
			return $redirect_to;
		}

		$new_status = $map[ $action ];
		$count      = 0;

		foreach ( $post_ids as $post_id ) {

			$post_id = absint( $post_id );

			if ( ! $post_id || get_post_type( $post_id ) !== 'r54b_richiesta' ) {
				continue;
			}

			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}

			$old_status = get_post_meta( $post_id, '_r54b_status', true );
			$old_status = $old_status ? $old_status : 'pending';

			if ( $old_status === $new_status ) {
				continue;
			}

			update_post_meta( $post_id, '_r54b_status', $new_status );
			Metaboxes::handle_status_transition( $post_id, $new_status, '' );

			++$count;
		}

		$redirect_to = add_query_arg(
			array(
				'r54b_bulk_done'   => $count,
				'r54b_bulk_status' => $new_status,
				'_wpnonce'         => wp_create_nonce( 'r54b_bulk_notice' ),
			),
			$redirect_to
		);

		return $redirect_to;
	}

	/**
	 * Show feedback after a bulk status change.
	 */
	public static function bulk_action_notice() {

		if ( ! isset( $_GET['_wpnonce'] )
			|| ! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ),
				'r54b_bulk_notice'
			)
		) {
			return;
		}

		if ( ! isset( $_GET['r54b_bulk_done'] ) ) {
			return;
		}

		$count  = absint( wp_unslash( $_GET['r54b_bulk_done'] ) );
		$status = isset( $_GET['r54b_bulk_status'] )
			? sanitize_key( wp_unslash( $_GET['r54b_bulk_status'] ) )
			: '';

		if ( $count <= 0 ) {
			return;
		}

		$labels = array(
			'accepted'  => __( 'accepted', 'conformitico-recesso-54-bis' ),
			'completed' => __( 'completed', 'conformitico-recesso-54-bis' ),
		);

		$label = isset( $labels[ $status ] ) ? $labels[ $status ] : $status;

		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: number of requests, 2: status label. */
					_n(
						'%1$d withdrawal request marked as %2$s.',
						'%1$d withdrawal requests marked as %2$s.',
						$count,
						'conformitico-recesso-54-bis'
					),
					$count,
					$label
				)
			)
		);
	}
}
