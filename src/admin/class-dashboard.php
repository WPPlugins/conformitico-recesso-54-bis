<?php
/**
 * Dashboard widget with a summary of withdrawal requests.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds an at-a-glance dashboard widget showing request counts per status and
 * the most recent requests. Visible only to users who can manage requests.
 */
class Dashboard {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'wp_dashboard_setup', array( self::class, 'add_widget' ) );
	}

	/**
	 * Register the dashboard widget for users allowed to manage requests.
	 */
	public static function add_widget() {

		if ( ! current_user_can( 'edit_r54b_richieste' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'r54b_dashboard_summary',
			__( 'Right of withdrawal — requests', 'conformitico-recesso-54-bis' ),
			array( self::class, 'render' )
		);
	}

	/**
	 * Count the requests in a given status.
	 *
	 * Public so the Overview page can reuse the same count without duplicating
	 * the query.
	 *
	 * @param string $status Status slug (pending, accepted, rejected, completed).
	 * @return int
	 */
	public static function count_by_status( $status ) {

		$query = new \WP_Query(
			array(
				'post_type'      => 'r54b_richiesta',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => false,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only dashboard widget, runs once per dashboard load.
					array(
						'key'   => '_r54b_status',
						'value' => $status,
					),
				),
			)
		);

		return (int) $query->found_posts;
	}

	/**
	 * Render the widget body.
	 */
	public static function render() {

		$statuses = array(
			'pending'   => __( 'Pending', 'conformitico-recesso-54-bis' ),
			'accepted'  => __( 'Accepted', 'conformitico-recesso-54-bis' ),
			'rejected'  => __( 'Rejected', 'conformitico-recesso-54-bis' ),
			'completed' => __( 'Completed', 'conformitico-recesso-54-bis' ),
		);

		echo '<ul class="r54b-dashboard-counts">';

		foreach ( $statuses as $slug => $label ) {

			$count = self::count_by_status( $slug );

			printf(
				'<li><strong>%1$d</strong> %2$s</li>',
				(int) $count,
				esc_html( $label )
			);
		}

		echo '</ul>';

		$recent = new \WP_Query(
			array(
				'post_type'      => 'r54b_richiesta',
				'post_status'    => 'any',
				'posts_per_page' => 5,
				'no_found_rows'  => true,
			)
		);

		if ( $recent->have_posts() ) {

			echo '<h3>' . esc_html__( 'Latest requests', 'conformitico-recesso-54-bis' ) . '</h3>';
			echo '<ul class="r54b-dashboard-recent">';

			while ( $recent->have_posts() ) {

				$recent->the_post();

				$post_id  = get_the_ID();
				$customer = (string) get_post_meta( $post_id, '_r54b_name', true );
				$status   = (string) get_post_meta( $post_id, '_r54b_status', true );
				$label    = isset( $statuses[ $status ] ) ? $statuses[ $status ] : $status;
				$edit     = get_edit_post_link( $post_id );

				printf(
					'<li><a href="%1$s">%2$s</a> — <span class="r54b-status r54b-status-%3$s">%4$s</span></li>',
					esc_url( (string) $edit ),
					esc_html( '' !== $customer ? $customer : get_the_title() ),
					esc_attr( $status ),
					esc_html( $label )
				);
			}

			echo '</ul>';

			wp_reset_postdata();
		}

		self::render_audit_badge();

		printf(
			'<p class="r54b-dashboard-all"><a href="%1$s">%2$s</a></p>',
			esc_url( admin_url( 'edit.php?post_type=r54b_richiesta' ) ),
			esc_html__( 'View all requests', 'conformitico-recesso-54-bis' )
		);
	}

	/**
	 * Render a one-line audit-log integrity badge (admins only).
	 *
	 * Uses the cheap stored tip hash for a presence indicator and links to the
	 * audit page where a full chain verification can be run on demand.
	 */
	private static function render_audit_badge() {

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$count = \Conformitico\Recesso54bis\AuditLog::count_rows();

		printf(
			'<p class="r54b-dashboard-audit"><a href="%1$s">%2$s</a> — %3$s</p>',
			esc_url( admin_url( 'admin.php?page=r54b-audit-log' ) ),
			esc_html__( 'Audit log', 'conformitico-recesso-54-bis' ),
			esc_html(
				sprintf(
					/* translators: %d: number of audit events. */
					_n( '%d event recorded', '%d events recorded', $count, 'conformitico-recesso-54-bis' ),
					$count
				)
			)
		);
	}
}
