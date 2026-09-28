<?php
/**
 * Admin view for the immutable audit log.
 *
 * Shows the chain-integrity badge and a read-only, paginated list of audit
 * events. A nonce-protected "Verify now" action runs the full chain check on
 * demand; the cheap page load trusts the stored tip hash.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

use Conformitico\Recesso54bis\AuditLog;
use Conformitico\Recesso54bis\SubmissionHandler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the audit-log admin page.
 */
class AuditLogPage {

	/**
	 * Rows shown per page.
	 */
	const PER_PAGE = 50;

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_post_r54b_verify_audit', array( self::class, 'handle_verify' ) );
	}

	/**
	 * Add the audit-log submenu under the Recesso 54-bis menu.
	 */
	public static function add_page() {

		add_submenu_page(
			'r54b-overview',
			__( 'Audit log', 'conformitico-recesso-54-bis' ),
			__( 'Audit log', 'conformitico-recesso-54-bis' ),
			'manage_options',
			'r54b-audit-log',
			array( self::class, 'render_page' )
		);
	}

	/**
	 * Human-readable label for an event slug.
	 *
	 * @param string $event Event slug.
	 * @return string
	 */
	private static function event_label( $event ) {

		$labels = array(
			'statement_submitted' => __( 'Statement submitted', 'conformitico-recesso-54-bis' ),
			'receipt_sent'        => __( 'Receipt sent', 'conformitico-recesso-54-bis' ),
			'status_changed'      => __( 'Status changed', 'conformitico-recesso-54-bis' ),
			'refund_recorded'     => __( 'Refund recorded', 'conformitico-recesso-54-bis' ),
			'goods_received'      => __( 'Goods received', 'conformitico-recesso-54-bis' ),
		);

		return isset( $labels[ $event ] ) ? $labels[ $event ] : $event;
	}

	/**
	 * Handle the on-demand full-chain verification, then redirect back.
	 */
	public static function handle_verify() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'conformitico-recesso-54-bis' ) );
		}

		check_admin_referer( 'r54b_verify_audit' );

		$result = AuditLog::verify_chain();

		set_transient(
			'r54b_audit_verify_result',
			array(
				'intact'    => (bool) $result['intact'],
				'broken_at' => $result['broken_at'],
				'count'     => (int) $result['count'],
			),
			MINUTE_IN_SECONDS
		);

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'     => 'r54b-audit-log',
					'verified' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Render the integrity badge markup for a verification result.
	 *
	 * @param array $result Result from AuditLog::verify_chain().
	 */
	private static function render_badge( $result ) {

		if ( $result['intact'] ) {
			printf(
				'<p><span class="r54b-status r54b-status-accepted">%s</span> %s</p>',
				esc_html__( 'Chain intact', 'conformitico-recesso-54-bis' ),
				esc_html(
					sprintf(
						/* translators: %d: number of audit events. */
						_n( '%d event recorded.', '%d events recorded.', (int) $result['count'], 'conformitico-recesso-54-bis' ),
						(int) $result['count']
					)
				)
			);
			return;
		}

		printf(
			'<p><span class="r54b-status r54b-status-rejected">%s</span> %s</p>',
			esc_html__( 'Chain broken', 'conformitico-recesso-54-bis' ),
			esc_html(
				sprintf(
					/* translators: %d: audit row ID where the chain breaks. */
					__( 'Integrity broken at row #%d: investigate before relying on the log.', 'conformitico-recesso-54-bis' ),
					(int) $result['broken_at']
				)
			)
		);
	}

	/**
	 * Render the audit-log page.
	 */
	public static function render_page() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'conformitico-recesso-54-bis' ) );
		}

		$total = AuditLog::count_rows();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter.
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1;
		$offset = ( $paged - 1 ) * self::PER_PAGE;
		$rows   = AuditLog::get_rows( self::PER_PAGE, $offset );

		echo '<div class="wrap">';
		\Conformitico\Recesso54bis\Admin\Branding::render_brandbar();
		echo '<h1>' . esc_html__( 'Audit log', 'conformitico-recesso-54-bis' ) . '</h1>';

		echo '<p class="description">' . esc_html__( 'Append-only, hash-chained record of every withdrawal event. Any later change or deletion breaks the chain and is detectable below.', 'conformitico-recesso-54-bis' ) . '</p>';

		// Show the full-verification outcome when we just ran it; otherwise the
		// cheap default badge based on whether any rows exist.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag; the action itself was nonce-checked.
		$just_verified = isset( $_GET['verified'] );
		$verify_result = $just_verified ? get_transient( 'r54b_audit_verify_result' ) : false;

		if ( is_array( $verify_result ) ) {
			delete_transient( 'r54b_audit_verify_result' );
			self::render_badge( $verify_result );
		} else {
			printf(
				'<p><span class="r54b-status r54b-status-pending">%s</span> %s</p>',
				esc_html__( 'Not yet verified', 'conformitico-recesso-54-bis' ),
				esc_html(
					sprintf(
						/* translators: %d: number of audit events. */
						_n( '%d event recorded. Run a verification to check integrity.', '%d events recorded. Run a verification to check integrity.', $total, 'conformitico-recesso-54-bis' ),
						$total
					)
				)
			);
		}

		// "Verify now" button.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:1em 0;">';
		echo '<input type="hidden" name="action" value="r54b_verify_audit" />';
		wp_nonce_field( 'r54b_verify_audit' );
		submit_button( __( 'Verify now', 'conformitico-recesso-54-bis' ), 'secondary', 'submit', false );
		echo '</form>';

		// Events table.
		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		echo '<th>' . esc_html__( 'ID', 'conformitico-recesso-54-bis' ) . '</th>';
		echo '<th>' . esc_html__( 'When (UTC)', 'conformitico-recesso-54-bis' ) . '</th>';
		echo '<th>' . esc_html__( 'Event', 'conformitico-recesso-54-bis' ) . '</th>';
		echo '<th>' . esc_html__( 'Request', 'conformitico-recesso-54-bis' ) . '</th>';
		echo '<th>' . esc_html__( 'Row hash', 'conformitico-recesso-54-bis' ) . '</th>';
		echo '</tr></thead><tbody>';

		if ( empty( $rows ) ) {
			echo '<tr><td colspan="5">' . esc_html__( 'No events recorded yet.', 'conformitico-recesso-54-bis' ) . '</td></tr>';
		} else {
			foreach ( $rows as $row ) {
				echo '<tr>';
				echo '<td>' . esc_html( (string) $row->id ) . '</td>';
				echo '<td>' . esc_html( (string) $row->created_at ) . '</td>';
				echo '<td>' . esc_html( self::event_label( $row->event ) ) . '</td>';
				echo '<td>' . esc_html( (string) $row->request_uid ) . '</td>';
				echo '<td><code>' . esc_html( substr( (string) $row->row_hash, 0, 16 ) ) . '…</code></td>';
				echo '</tr>';
			}
		}

		echo '</tbody></table>';

		// Pagination.
		$total_pages = (int) ceil( $total / self::PER_PAGE );

		if ( $total_pages > 1 ) {

			$links = paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'current'   => $paged,
					'total'     => $total_pages,
					'prev_text' => __( '« Previous', 'conformitico-recesso-54-bis' ),
					'next_text' => __( 'Next »', 'conformitico-recesso-54-bis' ),
				)
			);

			if ( $links ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
			}
		}

		echo '</div>';

		unset( $just_verified, $verify_result );
	}
}
