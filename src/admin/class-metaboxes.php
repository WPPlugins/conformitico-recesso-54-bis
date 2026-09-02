<?php
/**
 * Admin: detail and status metaboxes plus status transition lifecycle.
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
 * Admin metaboxes for withdrawal requests and the status transition lifecycle.
 */
class Metaboxes {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'add_meta_boxes', array( self::class, 'register_metabox' ) );
		add_action( 'save_post_r54b_richiesta', array( self::class, 'save_status' ) );
		add_action( 'admin_notices', array( self::class, 'status_admin_notice' ) );
	}

	/**
	 * Add metabox with full request details.
	 */
	public static function register_metabox() {

		add_meta_box(
			'r54b_details',
			__( 'Withdrawal request details', 'conformitico-recesso-54-bis' ),
			array( self::class, 'metabox_content' ),
			'r54b_richiesta',
			'normal',
			'high'
		);

		add_meta_box(
			'r54b_status',
			__( 'Status', 'conformitico-recesso-54-bis' ),
			array( self::class, 'metabox_status' ),
			'r54b_richiesta',
			'side',
			'high'
		);
	}

	/**
	 * Render the details metabox.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function metabox_content( $post ) {

		$fields = array(
			'name'         => array(
				'label' => __( 'Customer name', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_name',
			),
			'email'        => array(
				'label' => __( 'Email', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_email',
			),
			'order'        => array(
				'label' => __( 'Order number', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_order',
			),
			'order_date'   => array(
				'label' => __( 'Order date', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_order_date',
			),
			'scope'        => array(
				'label' => __( 'Scope', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_scope',
			),
			'submitted_at' => array(
				'label' => __( 'Submitted at (UTC)', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_submitted_at',
			),
			'changed_at'   => array(
				'label' => __( 'Status changed at (UTC)', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_status_changed_at',
			),
			'receipt_hash' => array(
				'label' => __( 'Receipt hash (SHA-256)', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_receipt_hash',
			),
			'ip'           => array(
				'label' => __( 'IP address', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_ip',
			),
			'user_agent'   => array(
				'label' => __( 'User agent', 'conformitico-recesso-54-bis' ),
				'meta'  => '_r54b_user_agent',
			),
		);

		echo '<table class="r54b-meta-table"><tbody>';

		foreach ( $fields as $key => $field ) {
			$value = get_post_meta( $post->ID, $field['meta'], true );

			if ( 'scope' === $key ) {
				$value = ( 'partial' === $value )
					? __( 'Partial', 'conformitico-recesso-54-bis' )
					: __( 'Full', 'conformitico-recesso-54-bis' );
			}

			if ( 'changed_at' === $key && '' === $value ) {
				$value = '—';
			}

			printf(
				'<tr><th scope="row">%1$s</th><td>%2$s</td></tr>',
				esc_html( $field['label'] ),
				esc_html( $value )
			);
		}

		echo '</tbody></table>';

		$excluded_items = get_post_meta( $post->ID, '_r54b_excluded_items', true );

		if ( is_array( $excluded_items ) && ! empty( $excluded_items ) ) {
			echo '<h4>' . esc_html__( 'Article 16 exclusions detected in this order', 'conformitico-recesso-54-bis' ) . '</h4>';
			echo '<ul class="r54b-excluded-items">';
			foreach ( $excluded_items as $item ) {
				$name     = isset( $item['name'] ) ? (string) $item['name'] : '';
				$quantity = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
				printf(
					'<li>%1$s × %2$d</li>',
					esc_html( $name ),
					esc_html( $quantity )
				);
			}
			echo '</ul>';
			echo '<p class="description">' . esc_html__( 'Flagged as excluded from the right of withdrawal when the request was submitted. Review manually: a partial withdrawal over the rest of the order may still be valid.', 'conformitico-recesso-54-bis' ) . '</p>';
		}

		$withdrawal_items = get_post_meta( $post->ID, '_r54b_withdrawal_items', true );

		if ( is_array( $withdrawal_items ) && ! empty( $withdrawal_items ) ) {
			echo '<h4>' . esc_html__( 'Selected products (partial withdrawal)', 'conformitico-recesso-54-bis' ) . '</h4>';
			echo '<ul class="r54b-selected-items">';
			foreach ( $withdrawal_items as $sel ) {
				printf(
					'<li>%1$s × %2$d</li>',
					esc_html( isset( $sel['name'] ) ? (string) $sel['name'] : '' ),
					(int) ( isset( $sel['qty'] ) ? $sel['qty'] : 1 )
				);
			}
			echo '</ul>';
		}

		echo '<h4>' . esc_html__( 'Additional information', 'conformitico-recesso-54-bis' ) . '</h4>';
		echo '<div class="r54b-details">';
		echo wp_kses_post( wpautop( $post->post_content ) );
		echo '</div>';

		self::render_metabox_refund( (int) $post->ID );

		self::render_metabox_return( (int) $post->ID );

		self::render_metabox_checkout_consents( (int) $post->ID );

		self::render_metabox_consumer_declaration( (int) $post->ID );
	}

	/**
	 * Render the refund block: either the recorded refund or the open deadline.
	 *
	 * When a refund has been recorded (automatically from WooCommerce or manually
	 * from the Status box) it shows the amount and date. Otherwise — unless the
	 * request is rejected — it surfaces the advisory 14-day deadline (Art. 13/56)
	 * with a countdown, so the trader can see what is due and when.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 */
	public static function render_metabox_refund( $post_id ) {

		$bucket = RefundDeadlines::bucket( $post_id );

		// Rejected requests (or those with no submission date) owe no refund.
		if ( 'none' === $bucket ) {
			return;
		}

		echo '<h4>' . esc_html__( 'Refund', 'conformitico-recesso-54-bis' ) . '</h4>';

		if ( 'settled' === $bucket ) {

			$amount   = (string) get_post_meta( $post_id, '_r54b_refund_amount', true );
			$currency = (string) get_post_meta( $post_id, '_r54b_refund_currency', true );
			$date     = SubmissionHandler::format_datetime( (string) get_post_meta( $post_id, '_r54b_refund_date', true ) );

			echo '<table class="r54b-meta-table"><tbody>';

			if ( '' !== $amount ) {
				printf(
					'<tr><th>%1$s</th><td>%2$s</td></tr>',
					esc_html__( 'Refunded amount', 'conformitico-recesso-54-bis' ),
					esc_html( trim( $amount . ' ' . $currency ) )
				);
			}

			if ( '' !== $date ) {
				printf(
					'<tr><th>%1$s</th><td>%2$s</td></tr>',
					esc_html__( 'Refund date', 'conformitico-recesso-54-bis' ),
					esc_html( $date )
				);
			}

			echo '</tbody></table>';
			echo '<p class="description">' . esc_html__( 'Refund recorded. Art. 56 of the Consumer Code requires the refund within 14 days of the withdrawal notice, via the same payment method used by the customer.', 'conformitico-recesso-54-bis' ) . '</p>';
			return;
		}

		// Open: show the advisory deadline and countdown.
		$state = array(
			'overdue'  => 'rejected',
			'due_soon' => 'pending',
			'on_track' => 'accepted',
		);

		$class = isset( $state[ $bucket ] ) ? $state[ $bucket ] : 'pending';

		printf(
			'<p><span class="r54b-status r54b-status-%1$s">%2$s</span> <span class="description">%3$s</span></p>',
			esc_attr( $class ),
			esc_html( RefundDeadlines::format_due( $post_id ) ),
			esc_html( RefundDeadlines::relative_label( $post_id ) )
		);
		echo '<p class="description">' . esc_html__( 'Refund due within 14 days of the withdrawal notice (Art. 13 Directive 2011/83/EU / Art. 56 Consumer Code), via the same payment method. WooCommerce refunds are recorded automatically; otherwise record it from the Status box.', 'conformitico-recesso-54-bis' ) . '</p>';

		// Art. 56(3): until the goods are back (or proof of dispatch is provided)
		// the refund may be withheld. Only worth saying while goods are pending.
		if ( ! ReturnTracking::is_received( $post_id ) ) {
			echo '<p class="description">' . esc_html__( 'You may withhold the refund until you receive the goods back or the customer provides proof of having sent them (Art. 56(3) Consumer Code).', 'conformitico-recesso-54-bis' ) . '</p>';
		}
	}

	/**
	 * Render the goods-return block: the return deadline or the received date.
	 *
	 * The consumer must send the goods back within 14 days of communicating the
	 * withdrawal (Art. 57). Shows an advisory deadline + countdown while pending,
	 * or the recorded date once the trader marks the goods as received. Rejected
	 * requests (or those with no submission date) owe no return.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 */
	public static function render_metabox_return( $post_id ) {

		$bucket = ReturnTracking::bucket( $post_id );

		if ( 'none' === $bucket ) {
			return;
		}

		echo '<h4>' . esc_html__( 'Goods return', 'conformitico-recesso-54-bis' ) . '</h4>';

		if ( 'settled' === $bucket ) {

			$date = SubmissionHandler::format_datetime( (string) get_post_meta( $post_id, '_r54b_goods_received_date', true ) );

			printf(
				'<p><span class="r54b-status r54b-status-accepted">%1$s</span> <span class="description">%2$s</span></p>',
				esc_html__( 'Goods received', 'conformitico-recesso-54-bis' ),
				esc_html( $date )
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
			'<p><span class="r54b-status r54b-status-%1$s">%2$s</span> <span class="description">%3$s</span></p>',
			esc_attr( $class ),
			esc_html( ReturnTracking::format_due( $post_id ) ),
			esc_html( ReturnTracking::relative_label( $post_id ) )
		);
		echo '<p class="description">' . esc_html__( 'The customer must return the goods within 14 days of communicating the withdrawal (Art. 57 Consumer Code). Record receipt from the Status box once they arrive.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Render the captured checkout consents stored on the linked WC order.
	 *
	 * Outputs a clean table for each consent type that was active when the
	 * order was placed, including the exact text shown to the customer, the
	 * accepted/declined state, timestamp, IP and user agent. Skips silently
	 * when there is no WC order linked or no consent meta to display so the
	 * metabox stays compact for requests where the section does not apply.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 */
	public static function render_metabox_checkout_consents( $post_id ) {

		$wc_order_id = absint( get_post_meta( $post_id, '_r54b_wc_order_id', true ) );

		if ( ! $wc_order_id || ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$order = wc_get_order( $wc_order_id );

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$types = array(
			'a' => __( 'Type A — Digital content (Art. 16(m))', 'conformitico-recesso-54-bis' ),
			'b' => __( 'Type B — Service started early (Art. 14(4)(a))', 'conformitico-recesso-54-bis' ),
		);

		$rendered_any = false;
		ob_start();

		foreach ( $types as $type => $label ) {

			$accepted  = (string) $order->get_meta( '_r54b_consent_' . $type . '_accepted' );
			$text      = (string) $order->get_meta( '_r54b_consent_' . $type . '_text' );
			$timestamp = (string) $order->get_meta( '_r54b_consent_' . $type . '_timestamp' );
			$ip        = (string) $order->get_meta( '_r54b_consent_' . $type . '_ip' );
			$ua        = (string) $order->get_meta( '_r54b_consent_' . $type . '_ua' );

			if ( '' === $accepted && '' === $text && '' === $timestamp ) {
				continue;
			}

			$rendered_any = true;

			$accepted_label = ( 'yes' === $accepted )
				? __( 'Accepted', 'conformitico-recesso-54-bis' )
				: __( 'Declined', 'conformitico-recesso-54-bis' );

			?>
			<h5><?php echo esc_html( $label ); ?></h5>
			<table class="r54b-meta-table">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Status', 'conformitico-recesso-54-bis' ); ?></th>
						<td><?php echo esc_html( $accepted_label ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Text shown at checkout', 'conformitico-recesso-54-bis' ); ?></th>
						<td><?php echo wp_kses_post( $text ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Timestamp (UTC)', 'conformitico-recesso-54-bis' ); ?></th>
						<td><?php echo esc_html( $timestamp ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'IP address', 'conformitico-recesso-54-bis' ); ?></th>
						<td><?php echo esc_html( $ip ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'User agent', 'conformitico-recesso-54-bis' ); ?></th>
						<td><?php echo esc_html( $ua ); ?></td>
					</tr>
				</tbody>
			</table>
			<?php
		}

		$buffer = ob_get_clean();

		if ( ! $rendered_any ) {
			return;
		}

		echo '<h4>' . esc_html__( 'Checkout consents', 'conformitico-recesso-54-bis' ) . '</h4>';
		echo wp_kses_post( $buffer );
		echo '<p class="description">' . esc_html__( 'Snapshot of the exact consent text shown at checkout, with timestamp, IP and user agent, durable proof if the customer later contests the request.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Render the B2B consumer self-declaration captured with the request, if any.
	 *
	 * Shows the exact wording the customer agreed to and the timestamp, as durable
	 * proof that they declared having bought as a consumer. Outputs nothing when the
	 * declaration was not part of the request (the option was off at submission).
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 */
	public static function render_metabox_consumer_declaration( $post_id ) {

		if ( '1' !== (string) get_post_meta( $post_id, '_r54b_consumer', true ) ) {
			return;
		}

		$text = (string) get_post_meta( $post_id, '_r54b_consumer_text', true );
		$when = (string) get_post_meta( $post_id, '_r54b_consumer_at', true );

		echo '<h4>' . esc_html__( 'Consumer self-declaration', 'conformitico-recesso-54-bis' ) . '</h4>';
		echo '<table class="r54b-meta-table"><tbody>';

		printf(
			'<tr><th scope="row">%1$s</th><td>%2$s</td></tr>',
			esc_html__( 'Declared', 'conformitico-recesso-54-bis' ),
			esc_html__( 'The customer confirmed they bought as a consumer.', 'conformitico-recesso-54-bis' )
		);

		if ( '' !== trim( $text ) ) {
			printf(
				'<tr><th scope="row">%1$s</th><td>%2$s</td></tr>',
				esc_html__( 'Statement shown', 'conformitico-recesso-54-bis' ),
				esc_html( $text )
			);
		}

		printf(
			'<tr><th scope="row">%1$s</th><td>%2$s</td></tr>',
			esc_html__( 'Timestamp (UTC)', 'conformitico-recesso-54-bis' ),
			esc_html( '' !== $when ? $when : '—' )
		);

		echo '</tbody></table>';
	}

	/**
	 * Render the status metabox with a save button.
	 *
	 * @param WP_Post $post Current post.
	 */
	public static function metabox_status( $post ) {

		wp_nonce_field( 'r54b_save_status', 'r54b_status_nonce' );

		$status = get_post_meta( $post->ID, '_r54b_status', true );
		$status = $status ? $status : 'pending';

		$statuses = array(
			'pending'   => __( 'Pending', 'conformitico-recesso-54-bis' ),
			'accepted'  => __( 'Accepted', 'conformitico-recesso-54-bis' ),
			'rejected'  => __( 'Rejected', 'conformitico-recesso-54-bis' ),
			'completed' => __( 'Completed', 'conformitico-recesso-54-bis' ),
		);

		echo '<p>';
		echo '<label for="r54b_status_field"><strong>' . esc_html__( 'Set status', 'conformitico-recesso-54-bis' ) . '</strong></label><br>';
		echo '<select name="r54b_status_field" id="r54b_status_field" style="width:100%">';

		foreach ( $statuses as $key => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $key ),
				selected( $status, $key, false ),
				esc_html( $label )
			);
		}

		echo '</select>';
		echo '</p>';
		echo '<p class="description">' . esc_html__( 'Track the internal handling state of this request.', 'conformitico-recesso-54-bis' ) . '</p>';

		echo '<p>';
		echo '<label for="r54b_status_comment"><strong>' . esc_html__( 'Comments for the customer', 'conformitico-recesso-54-bis' ) . '</strong></label><br>';
		echo '<textarea name="r54b_status_comment" id="r54b_status_comment" rows="4" style="width:100%" placeholder="' . esc_attr__( 'Will be included in the email sent to the customer when the status changes.', 'conformitico-recesso-54-bis' ) . '"></textarea>';
		echo '</p>';
		echo '<p class="description">' . esc_html__( 'Required when rejecting a request, optional when marking as completed. Not stored: sent in the email and saved to the order note.', 'conformitico-recesso-54-bis' ) . '</p>';

		// Manual refund recording: only while no refund exists and not rejected.
		if ( ! RefundDeadlines::is_settled( $post->ID ) && 'rejected' !== $status ) {

			echo '<hr>';
			echo '<p><label><input type="checkbox" name="r54b_refund_mark" value="1"> <strong>' . esc_html__( 'Mark refund as issued', 'conformitico-recesso-54-bis' ) . '</strong></label></p>';
			echo '<p class="description">' . esc_html__( 'For refunds made outside WooCommerce (bank transfer, etc.). A WooCommerce refund is recorded automatically.', 'conformitico-recesso-54-bis' ) . '</p>';

			printf(
				'<p><label for="r54b_refund_amount_manual">%1$s</label><br><input type="text" name="r54b_refund_amount_manual" id="r54b_refund_amount_manual" style="width:100%%" placeholder="%2$s"></p>',
				esc_html__( 'Refunded amount (optional)', 'conformitico-recesso-54-bis' ),
				esc_attr__( 'e.g. 49.90', 'conformitico-recesso-54-bis' )
			);

			printf(
				'<p><label for="r54b_refund_date_manual">%1$s</label><br><input type="date" name="r54b_refund_date_manual" id="r54b_refund_date_manual" value="%2$s" max="%2$s"></p>',
				esc_html__( 'Refund date', 'conformitico-recesso-54-bis' ),
				esc_attr( current_time( 'Y-m-d' ) )
			);
		}

		// Goods-return recording: only while not yet received and not rejected.
		if ( ! ReturnTracking::is_received( $post->ID ) && 'rejected' !== $status ) {

			echo '<hr>';
			echo '<p><label><input type="checkbox" name="r54b_goods_mark" value="1"> <strong>' . esc_html__( 'Mark goods as received', 'conformitico-recesso-54-bis' ) . '</strong></label></p>';
			echo '<p class="description">' . esc_html__( 'Record that the returned goods have arrived (Art. 57). This is your evidence and can release the refund.', 'conformitico-recesso-54-bis' ) . '</p>';

			printf(
				'<p><label for="r54b_goods_date">%1$s</label><br><input type="date" name="r54b_goods_date" id="r54b_goods_date" value="%2$s" max="%2$s"></p>',
				esc_html__( 'Date received', 'conformitico-recesso-54-bis' ),
				esc_attr( current_time( 'Y-m-d' ) )
			);
		}
	}

	/**
	 * Save status changes from the metabox.
	 *
	 * Detects status transitions and triggers side effects: linked WC order note
	 * and a customer email. The free-form admin comment is forwarded to the
	 * customer email and the order note, but is not persisted as post meta — we
	 * deliberately keep it ephemeral to avoid stockpiling per-request comment
	 * history outside the audit trail (order notes already serve that purpose).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_status( $post_id ) {

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! isset( $_POST['r54b_status_nonce'] )
			|| ! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['r54b_status_nonce'] ) ),
				'r54b_save_status'
			)
		) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( get_post_type( $post_id ) !== 'r54b_richiesta' ) {
			return;
		}

		if ( ! isset( $_POST['r54b_status_field'] ) ) {
			return;
		}

		$new_status = sanitize_key( wp_unslash( $_POST['r54b_status_field'] ) );
		$allowed    = array( 'pending', 'accepted', 'rejected', 'completed' );

		if ( ! in_array( $new_status, $allowed, true ) ) {
			return;
		}

		$comment = isset( $_POST['r54b_status_comment'] )
			? sanitize_textarea_field( wp_unslash( $_POST['r54b_status_comment'] ) )
			: '';

		$old_status = get_post_meta( $post_id, '_r54b_status', true );
		$old_status = $old_status ? $old_status : 'pending';

		// Reject without a comment is not allowed: the customer must be told why.
		if ( 'rejected' === $new_status && '' === $comment && 'rejected' !== $old_status ) {
			set_transient(
				'r54b_status_error_' . get_current_user_id(),
				__( 'A comment is required when rejecting a withdrawal request. Status not changed.', 'conformitico-recesso-54-bis' ),
				60
			);
			return;
		}

		update_post_meta( $post_id, '_r54b_status', $new_status );

		if ( $new_status !== $old_status ) {
			self::handle_status_transition( $post_id, $new_status, $comment );
		}

		self::maybe_record_manual_refund( $post_id );
		self::maybe_record_goods_received( $post_id );
	}

	/**
	 * Record a manual refund from the Status box, if requested.
	 *
	 * For refunds issued outside WooCommerce. Idempotent: does nothing when a
	 * refund is already recorded. Fires `r54b_after_refund_recorded` so the audit
	 * log chains it, exactly like the automatic WooCommerce path.
	 *
	 * The caller (save_status) has already verified the nonce and capability.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 */
	private static function maybe_record_manual_refund( $post_id ) {

		if ( ! isset( $_POST['r54b_refund_mark'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_status().
			return;
		}

		if ( RefundDeadlines::is_settled( $post_id ) ) {
			return;
		}

		$date_raw = isset( $_POST['r54b_refund_date_manual'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_status().
			? sanitize_text_field( wp_unslash( $_POST['r54b_refund_date_manual'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_status().
			: '';

		update_post_meta( $post_id, '_r54b_refund_date', self::manual_date_to_gmt( $date_raw ) );

		$amount = isset( $_POST['r54b_refund_amount_manual'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_status().
			? sanitize_text_field( wp_unslash( $_POST['r54b_refund_amount_manual'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_status().
			: '';

		if ( '' !== trim( $amount ) ) {

			update_post_meta( $post_id, '_r54b_refund_amount', $amount );

			if ( function_exists( 'get_woocommerce_currency' ) ) {
				update_post_meta( $post_id, '_r54b_refund_currency', get_woocommerce_currency() );
			}
		}

		/** This action is documented in src/woocommerce/class-refunds.php */
		do_action( 'r54b_after_refund_recorded', $post_id, 0, 0 );
	}

	/**
	 * Record the returned goods as received from the Status box, if requested.
	 *
	 * Art. 57 evidence. Idempotent: does nothing when receipt is already recorded.
	 * Fires `r54b_after_goods_received` so the audit log chains it. The caller
	 * (save_status) has already verified the nonce and capability.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 */
	private static function maybe_record_goods_received( $post_id ) {

		if ( ! isset( $_POST['r54b_goods_mark'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_status().
			return;
		}

		if ( ReturnTracking::is_received( $post_id ) ) {
			return;
		}

		$date_raw = isset( $_POST['r54b_goods_date'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_status().
			? sanitize_text_field( wp_unslash( $_POST['r54b_goods_date'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_status().
			: '';

		update_post_meta( $post_id, '_r54b_goods_received', '1' );
		update_post_meta( $post_id, '_r54b_goods_received_date', self::manual_date_to_gmt( $date_raw ) );

		/**
		 * Fires after the returned goods are recorded as received.
		 *
		 * @param int $post_id Withdrawal CPT ID.
		 */
		do_action( 'r54b_after_goods_received', $post_id );
	}

	/**
	 * Convert a manually entered date (Y-m-d, site timezone) to a GMT datetime.
	 *
	 * Falls back to "now" when the date is missing or malformed, matching the GMT
	 * storage used elsewhere. Shared by the manual refund and goods-received boxes.
	 *
	 * @param string $date_raw Submitted date string.
	 * @return string GMT datetime (Y-m-d H:i:s).
	 */
	private static function manual_date_to_gmt( $date_raw ) {

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_raw ) ) {
			return get_gmt_from_date( $date_raw . ' 12:00:00' );
		}

		return current_time( 'mysql', true );
	}

	/**
	 * Show the metabox validation error after a redirect-after-save.
	 */
	public static function status_admin_notice() {

		$key     = 'r54b_status_error_' . get_current_user_id();
		$message = get_transient( $key );

		if ( ! $message ) {
			return;
		}

		delete_transient( $key );

		printf(
			'<div class="notice notice-error is-dismissible"><p>%s</p></div>',
			esc_html( $message )
		);
	}

	/**
	 * React to a status change: write a note on the linked WC order and email the customer.
	 *
	 * @param int    $post_id    Withdrawal CPT ID.
	 * @param string $new_status Target status.
	 * @param string $comment    Optional admin comment to forward to the customer.
	 */
	public static function handle_status_transition( $post_id, $new_status, $comment = '' ) {

		// Record when the request was acted upon. This is only reached on a real
		// transition (both the metabox and the bulk action guard against no-ops),
		// so it doubles as the resolution timestamp once the status is final.
		update_post_meta( $post_id, '_r54b_status_changed_at', current_time( 'mysql', true ) );

		$wc_order_id = absint( get_post_meta( $post_id, '_r54b_wc_order_id', true ) );

		if ( $wc_order_id ) {
			\Conformitico\Recesso54bis\WooCommerce\Integration::add_status_order_note( $wc_order_id, $post_id, $new_status, $comment );
		}

		if ( in_array( $new_status, array( 'accepted', 'rejected', 'completed' ), true ) ) {

			$email = get_post_meta( $post_id, '_r54b_email', true );
			$name  = get_post_meta( $post_id, '_r54b_name', true );
			$order = get_post_meta( $post_id, '_r54b_order', true );

			if ( $email && is_email( $email ) ) {
				\Conformitico\Recesso54bis\Emails::send_status_email( $email, $name, $order, $new_status, $comment );
			}
		}

		/**
		 * Fires after a withdrawal request status changes.
		 *
		 * @param int    $post_id    Withdrawal CPT ID.
		 * @param string $new_status New status.
		 * @param string $comment    Admin comment.
		 */
		do_action( 'r54b_after_status_change', $post_id, $new_status, $comment );
	}
}
