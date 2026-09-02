<?php
/**
 * Admin: custom columns for the withdrawal CPT listing.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

use Conformitico\Recesso54bis\RefundDeadlines;
use Conformitico\Recesso54bis\ReturnTracking;
use Conformitico\Recesso54bis\SubmissionHandler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds custom columns to the withdrawal CPT listing.
 */
class Columns {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_filter( 'manage_r54b_richiesta_posts_columns', array( self::class, 'admin_columns' ) );
		add_action( 'manage_r54b_richiesta_posts_custom_column', array( self::class, 'admin_column_content' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'render_refund_filter' ) );
		add_action( 'pre_get_posts', array( self::class, 'filter_by_refund' ) );
		add_action( 'load-edit.php', array( self::class, 'maybe_export' ) );
	}

	/**
	 * Add custom columns to the withdrawal listing.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public static function admin_columns( $columns ) {

		$new = array(
			'cb'            => $columns['cb'] ?? '',
			'title'         => __( 'Reference', 'conformitico-recesso-54-bis' ),
			'r54b_customer' => __( 'Customer', 'conformitico-recesso-54-bis' ),
			'r54b_email'    => __( 'Email', 'conformitico-recesso-54-bis' ),
			'r54b_order'    => __( 'Order', 'conformitico-recesso-54-bis' ),
			'r54b_scope'    => __( 'Scope', 'conformitico-recesso-54-bis' ),
			'r54b_status'   => __( 'Status', 'conformitico-recesso-54-bis' ),
			'r54b_refund'   => __( 'Refund due', 'conformitico-recesso-54-bis' ),
			'date'          => __( 'Date', 'conformitico-recesso-54-bis' ),
		);

		return $new;
	}

	/**
	 * Render values for each custom column.
	 *
	 * @param string $column Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function admin_column_content( $column, $post_id ) {

		switch ( $column ) {
			case 'r54b_customer':
				echo esc_html( get_post_meta( $post_id, '_r54b_name', true ) );
				break;

			case 'r54b_email':
				$email = get_post_meta( $post_id, '_r54b_email', true );
				if ( $email ) {
					printf( '<a href="mailto:%1$s">%1$s</a>', esc_attr( $email ) );
				}
				break;

			case 'r54b_order':
				$order = get_post_meta( $post_id, '_r54b_order', true );
				$wc_id = absint( get_post_meta( $post_id, '_r54b_wc_order_id', true ) );

				if ( $wc_id && function_exists( 'wc_get_order' ) ) {
					$wc_order = wc_get_order( $wc_id );
					if ( $wc_order ) {
						$edit_url = method_exists( $wc_order, 'get_edit_order_url' )
							? $wc_order->get_edit_order_url()
							: admin_url( 'post.php?post=' . $wc_id . '&action=edit' );
						printf(
							'<a href="%1$s">%2$s</a>',
							esc_url( $edit_url ),
							esc_html( $order )
						);
						break;
					}
				}

				echo esc_html( $order );
				break;

			case 'r54b_scope':
				$scope = get_post_meta( $post_id, '_r54b_scope', true );
				echo esc_html(
					'partial' === $scope
						? __( 'Partial', 'conformitico-recesso-54-bis' )
						: __( 'Full', 'conformitico-recesso-54-bis' )
				);
				break;

			case 'r54b_status':
				$status = get_post_meta( $post_id, '_r54b_status', true );
				$labels = array(
					'pending'   => __( 'Pending', 'conformitico-recesso-54-bis' ),
					'accepted'  => __( 'Accepted', 'conformitico-recesso-54-bis' ),
					'rejected'  => __( 'Rejected', 'conformitico-recesso-54-bis' ),
					'completed' => __( 'Completed', 'conformitico-recesso-54-bis' ),
				);

				$label = isset( $labels[ $status ] ) ? $labels[ $status ] : __( 'Pending', 'conformitico-recesso-54-bis' );
				$class = 'r54b-status-' . sanitize_html_class( $status ? $status : 'pending' );

				printf(
					'<span class="r54b-status %1$s">%2$s</span>',
					esc_attr( $class ),
					esc_html( $label )
				);
				break;

			case 'r54b_refund':
				self::render_refund_cell( $post_id );
				break;
		}
	}

	/**
	 * Render the "Refund due" cell for a request.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 */
	private static function render_refund_cell( $post_id ) {

		$bucket = RefundDeadlines::bucket( $post_id );

		if ( 'none' === $bucket ) {
			echo '—';
			return;
		}

		if ( 'settled' === $bucket ) {
			$date = SubmissionHandler::format_datetime( (string) get_post_meta( $post_id, '_r54b_refund_date', true ) );
			printf(
				'<span class="r54b-status r54b-status-accepted">%1$s</span>%2$s',
				esc_html__( 'Refunded', 'conformitico-recesso-54-bis' ),
				'' !== $date ? '<br><span class="description">' . esc_html( $date ) . '</span>' : ''
			);
			return;
		}

		$state = array(
			'overdue'  => 'rejected',
			'due_soon' => 'pending',
			'on_track' => 'accepted',
		);

		$class = isset( $state[ $bucket ] ) ? $state[ $bucket ] : 'pending';

		printf(
			'<span class="r54b-status r54b-status-%1$s">%2$s</span><br><span class="description">%3$s</span>',
			esc_attr( $class ),
			esc_html( RefundDeadlines::format_due( $post_id ) ),
			esc_html( RefundDeadlines::relative_label( $post_id ) )
		);
	}

	/**
	 * Render the status / deadline / date filters and the "Export CSV" control
	 * on the request list toolbar.
	 *
	 * The export is a second submit button inside the core list filter form, so
	 * it exports exactly the request that the current filters describe.
	 *
	 * @param string $post_type Current post type.
	 */
	public static function render_refund_filter( $post_type ) {

		if ( 'r54b_richiesta' !== $post_type ) {
			return;
		}

		$f = self::request_filters();

		// Handling-status filter (_r54b_status meta).
		$status_options = array(
			''          => __( 'Status: any', 'conformitico-recesso-54-bis' ),
			'pending'   => Export::status_label( 'pending' ),
			'accepted'  => Export::status_label( 'accepted' ),
			'rejected'  => Export::status_label( 'rejected' ),
			'completed' => Export::status_label( 'completed' ),
		);

		echo '<label class="screen-reader-text" for="r54b_status">' . esc_html__( 'Filter by status', 'conformitico-recesso-54-bis' ) . '</label>';
		echo '<select name="r54b_status" id="r54b_status">';
		foreach ( $status_options as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $f['status'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</select>';

		// Refund deadline bucket.
		$options = array(
			''         => __( 'Refund: any', 'conformitico-recesso-54-bis' ),
			'overdue'  => __( 'Refund: overdue', 'conformitico-recesso-54-bis' ),
			'due_soon' => __( 'Refund: due soon', 'conformitico-recesso-54-bis' ),
		);

		echo '<label class="screen-reader-text" for="r54b_refund_filter">' . esc_html__( 'Filter by refund deadline', 'conformitico-recesso-54-bis' ) . '</label>';
		echo '<select name="r54b_refund_filter" id="r54b_refund_filter">';

		foreach ( $options as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $f['refund'], $value, false ),
				esc_html( $label )
			);
		}

		echo '</select>';

		// Goods-return deadline bucket.
		$return_options = array(
			''         => __( 'Returns: any', 'conformitico-recesso-54-bis' ),
			'overdue'  => __( 'Returns: overdue', 'conformitico-recesso-54-bis' ),
			'due_soon' => __( 'Returns: due soon', 'conformitico-recesso-54-bis' ),
		);

		echo '<label class="screen-reader-text" for="r54b_return_filter">' . esc_html__( 'Filter by goods-return deadline', 'conformitico-recesso-54-bis' ) . '</label>';
		echo '<select name="r54b_return_filter" id="r54b_return_filter">';

		foreach ( $return_options as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $value ),
				selected( $f['return'], $value, false ),
				esc_html( $label )
			);
		}

		echo '</select>';

		// Submission date range.
		$today = gmdate( 'Y-m-d' );

		printf(
			'<label class="screen-reader-text" for="r54b_date_from">%1$s</label><input type="date" name="date_from" id="r54b_date_from" value="%2$s" max="%3$s" placeholder="%4$s" aria-label="%4$s">',
			esc_html__( 'From date', 'conformitico-recesso-54-bis' ),
			esc_attr( $f['date_from'] ),
			esc_attr( $today ),
			esc_attr__( 'From date', 'conformitico-recesso-54-bis' )
		);

		printf(
			'<label class="screen-reader-text" for="r54b_date_to">%1$s</label><input type="date" name="date_to" id="r54b_date_to" value="%2$s" max="%3$s" placeholder="%4$s" aria-label="%4$s">',
			esc_html__( 'To date', 'conformitico-recesso-54-bis' ),
			esc_attr( $f['date_to'] ),
			esc_attr( $today ),
			esc_attr__( 'To date', 'conformitico-recesso-54-bis' )
		);

		// Export control: PII toggle + submit, sharing the list filter form so it
		// exports exactly the filtered view. Nonce verified in maybe_export().
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only checkbox state, the export action itself is nonce-verified.
		$include_pii = ! empty( $_GET['include_pii'] );

		echo '<span class="r54b-export-controls">';
		printf(
			'<label class="r54b-export-controls__pii"><input type="checkbox" name="include_pii" value="1" %1$s> %2$s</label>',
			checked( $include_pii, true, false ),
			esc_html__( 'Include IP / user agent', 'conformitico-recesso-54-bis' )
		);
		wp_nonce_field( 'r54b_export', 'r54b_export_nonce', false );
		printf(
			'<button type="submit" name="r54b_do_export" value="1" class="button"><span class="dashicons dashicons-download" aria-hidden="true"></span> %s</button>',
			esc_html__( 'Export to CSV', 'conformitico-recesso-54-bis' )
		);
		echo '</span>';
	}

	/**
	 * Read and sanitize the request-list / export filters from the request.
	 *
	 * @return array{status:string, refund:string, return:string, date_from:string, date_to:string}
	 */
	private static function request_filters() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list/export filters; the export action is nonce-verified in maybe_export().
		return array(
			'status'    => isset( $_GET['r54b_status'] ) ? sanitize_key( wp_unslash( $_GET['r54b_status'] ) ) : '',
			'refund'    => isset( $_GET['r54b_refund_filter'] ) ? sanitize_key( wp_unslash( $_GET['r54b_refund_filter'] ) ) : '',
			'return'    => isset( $_GET['r54b_return_filter'] ) ? sanitize_key( wp_unslash( $_GET['r54b_return_filter'] ) ) : '',
			'date_from' => isset( $_GET['date_from'] ) ? sanitize_text_field( wp_unslash( $_GET['date_from'] ) ) : '',
			'date_to'   => isset( $_GET['date_to'] ) ? sanitize_text_field( wp_unslash( $_GET['date_to'] ) ) : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Build the meta_query / date_query clauses shared by the list view and the
	 * export, so "what you see" always matches "what you export".
	 *
	 * @param array $filters Sanitized filters from request_filters().
	 * @return array{meta:array, date:array}
	 */
	private static function filter_clauses( $filters ) {

		$meta = array();

		if ( '' !== $filters['status'] && in_array( $filters['status'], array( 'pending', 'accepted', 'rejected', 'completed' ), true ) ) {
			$meta[] = array(
				'key'   => '_r54b_status',
				'value' => $filters['status'],
			);
		}

		if ( '' !== $filters['refund'] ) {
			$mq = RefundDeadlines::filter_meta_query( $filters['refund'] );
			if ( $mq ) {
				$meta[] = $mq;
			}
		}

		if ( '' !== $filters['return'] ) {
			$mq = ReturnTracking::filter_meta_query( $filters['return'] );
			if ( $mq ) {
				$meta[] = $mq;
			}
		}

		$date = array();

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['date_from'] ) ) {
			$date['after'] = $filters['date_from'] . ' 00:00:00';
		}

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $filters['date_to'] ) ) {
			$date['before'] = $filters['date_to'] . ' 23:59:59';
		}

		if ( ! empty( $date ) ) {
			$date['inclusive'] = true;
		}

		return array(
			'meta' => $meta,
			'date' => $date,
		);
	}

	/**
	 * Combine one or more meta clauses into a single meta_query.
	 *
	 * A single clause is still wrapped in a clause list: a bare first-order
	 * clause (e.g. the status filter) passed directly as `meta_query` is silently
	 * ignored by WP_Query, so it must be nested one level.
	 *
	 * @param array $clauses Meta clauses (first-order or nested meta_queries).
	 * @return array
	 */
	private static function combine_meta( $clauses ) {

		return ( 1 === count( $clauses ) )
			? array( $clauses[0] )
			: array_merge( array( 'relation' => 'AND' ), $clauses );
	}

	/**
	 * Apply the status / refund / goods-return / date filters to the request
	 * list query.
	 *
	 * @param \WP_Query $query Current query.
	 */
	public static function filter_by_refund( $query ) {

		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( 'r54b_richiesta' !== $query->get( 'post_type' ) ) {
			return;
		}

		$clauses = self::filter_clauses( self::request_filters() );

		if ( ! empty( $clauses['meta'] ) ) {
			$query->set( 'meta_query', self::combine_meta( $clauses['meta'] ) );
		}

		if ( ! empty( $clauses['date'] ) ) {
			$query->set( 'date_query', array( $clauses['date'] ) );
		}
	}

	/**
	 * Post statuses the admin list shows, honouring the current status view.
	 *
	 * @return string|string[]
	 */
	private static function export_post_status() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; the export action is nonce-verified in maybe_export().
		$ps = isset( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';

		if ( in_array( $ps, array( 'publish', 'r54b_processata' ), true ) ) {
			return $ps;
		}

		return array( 'publish', 'r54b_processata' );
	}

	/**
	 * Stream the current filtered view as a CSV when the "Export to CSV" button
	 * is pressed on the request list. Hooked early on load-edit.php so it runs
	 * before the list table renders.
	 */
	public static function maybe_export() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below before any output.
		if ( empty( $_GET['r54b_do_export'] ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_r54b_richieste' ) ) {
			wp_die( esc_html__( 'You are not allowed to export withdrawal requests.', 'conformitico-recesso-54-bis' ) );
		}

		check_admin_referer( 'r54b_export', 'r54b_export_nonce' );

		$clauses = self::filter_clauses( self::request_filters() );

		$args = array(
			'post_type'      => 'r54b_richiesta',
			'post_status'    => self::export_post_status(),
			'posts_per_page' => -1,
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		if ( ! empty( $clauses['meta'] ) ) {
			$args['meta_query'] = self::combine_meta( $clauses['meta'] ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only, on-demand export.
		}

		if ( ! empty( $clauses['date'] ) ) {
			$args['date_query'] = array( $clauses['date'] );
		}

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		if ( '' !== $search ) {
			$args['s'] = $search;
		}

		$include_pii = ! empty( $_GET['include_pii'] );

		Export::stream_csv( get_posts( $args ), $include_pii );
	}
}
