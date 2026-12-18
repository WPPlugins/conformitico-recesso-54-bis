<?php
/**
 * Email notifications.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds and sends the plugin's transactional emails.
 */
class Emails {

	/**
	 * Default bodies for the status-change emails.
	 *
	 * Single source of truth for the bundled wording, reused by the settings
	 * editor (to pre-fill the textareas) and by the sender below (as the fallback
	 * when the admin leaves a field empty).
	 *
	 * @return array<string, string>
	 */
	public static function status_email_defaults() {

		return array(
			'accepted'  => __( 'We have accepted your withdrawal request. We will proceed with the refund according to the legal deadline.', 'conformitico-recesso-54-bis' ),
			'rejected'  => __( 'We have reviewed your withdrawal request and unfortunately we cannot accept it.', 'conformitico-recesso-54-bis' ),
			'completed' => __( 'Your withdrawal has been processed and the refund issued. The funds may take a few business days to appear in your account.', 'conformitico-recesso-54-bis' ),
		);
	}

	/**
	 * Run a wp_mail() call with the plugin's configured From name/address applied.
	 *
	 * The wp_mail_from / wp_mail_from_name filters are global, so (like WooCommerce)
	 * we add them just before sending and remove them right after, to avoid leaking
	 * the override onto unrelated site emails. Each override is skipped when its
	 * setting is empty, preserving the site default and the previous behaviour.
	 *
	 * @param callable $send Callback that performs the wp_mail() call and returns its result.
	 * @return mixed Whatever $send returns (wp_mail()'s boolean).
	 */
	public static function with_sender( $send ) {

		$from_name  = trim( (string) get_option( 'r54b_from_name', '' ) );
		$from_email = trim( (string) get_option( 'r54b_from_email', '' ) );

		$name_filter  = null;
		$email_filter = null;

		if ( '' !== $from_name ) {
			$name_filter = static function () use ( $from_name ) {
				return $from_name;
			};
			add_filter( 'wp_mail_from_name', $name_filter );
		}

		if ( '' !== $from_email && is_email( $from_email ) ) {
			$email_filter = static function () use ( $from_email ) {
				return $from_email;
			};
			add_filter( 'wp_mail_from', $email_filter );
		}

		$result = call_user_func( $send );

		if ( $name_filter ) {
			remove_filter( 'wp_mail_from_name', $name_filter );
		}

		if ( $email_filter ) {
			remove_filter( 'wp_mail_from', $email_filter );
		}

		return $result;
	}

	/**
	 * Send the acknowledgement of receipt to the customer.
	 *
	 * This email is the durable-medium acknowledgement required by Article 11a(4)
	 * of Directive 2011/83/EU: it reproduces the content of the declaration and
	 * the date and time of its submission, and carries the verifiable SHA-256
	 * receipt hash. The return value mirrors wp_mail() so the caller can record
	 * whether the acknowledgement was accepted for delivery (burden of proof).
	 *
	 * @param string $email        Customer email.
	 * @param string $name         Customer name.
	 * @param string $order        Order reference.
	 * @param string $scope        Withdrawal scope.
	 * @param string $receipt_hash Optional SHA-256 receipt hash to include as proof.
	 * @param string $submitted_at Optional GMT timestamp (Y-m-d H:i:s) of submission.
	 * @param string $details      Optional free-text details of the declaration.
	 * @param string $date         Optional order date as confirmed by the customer (typed, or taken from the order).
	 * @param int    $post_id      Optional request CPT ID, enabling the verify link and the PDF attachment.
	 * @return bool Whether the email was accepted for delivery.
	 */
	public static function send_customer_email( $email, $name, $order, $scope, $receipt_hash = '', $submitted_at = '', $details = '', $date = '', $post_id = 0 ) {

		$site_name = get_bloginfo( 'name' );

		$subject = sprintf(
			/* translators: %s: site name. */
			__( '[%s] We received your withdrawal request', 'conformitico-recesso-54-bis' ),
			$site_name
		);

		$scope_label = ( 'partial' === $scope )
			? __( 'Partial withdrawal (specific products only)', 'conformitico-recesso-54-bis' )
			: __( 'Full withdrawal', 'conformitico-recesso-54-bis' );

		$lines = array(
			sprintf(
				/* translators: %s: customer name. */
				__( 'Hi %s,', 'conformitico-recesso-54-bis' ),
				$name
			),
			'',
			__( 'We have received and registered your withdrawal request. This message is your acknowledgement of receipt on a durable medium, as required by EU consumer law. Please keep it as proof.', 'conformitico-recesso-54-bis' ),
			'',
			__( 'Content of your declaration:', 'conformitico-recesso-54-bis' ),
			sprintf( '- %s: %s', __( 'Name', 'conformitico-recesso-54-bis' ), $name ),
			sprintf( '- %s: %s', __( 'Order', 'conformitico-recesso-54-bis' ), $order ),
		);

		if ( '' !== $date ) {
			$lines[] = sprintf( '- %s: %s', __( 'Order date', 'conformitico-recesso-54-bis' ), $date );
		}

		$lines[] = sprintf( '- %s: %s', __( 'Scope', 'conformitico-recesso-54-bis' ), $scope_label );

		if ( '' !== $details ) {
			$lines[] = sprintf( '- %s: %s', __( 'Affected products / additional information', 'conformitico-recesso-54-bis' ), $details );
		}

		$item_lines = self::withdrawal_items_lines( $post_id );

		if ( ! empty( $item_lines ) ) {
			$lines[] = sprintf( '- %s:', __( 'Products withdrawn', 'conformitico-recesso-54-bis' ) );
			foreach ( $item_lines as $item_line ) {
				$lines[] = '    ' . $item_line;
			}
		}

		$submitted_display = \Conformitico\Recesso54bis\SubmissionHandler::format_datetime( $submitted_at );

		if ( '' !== $submitted_display ) {
			$lines[] = '';
			$lines[] = sprintf( '%s: %s', __( 'Date and time of submission', 'conformitico-recesso-54-bis' ), $submitted_display );
		}

		if ( '' !== $receipt_hash ) {
			$lines[] = '';
			$lines[] = '----';
			$lines[] = __( 'Receipt verification code (keep this email as proof of submission):', 'conformitico-recesso-54-bis' );
			$lines[] = $receipt_hash;

			// Public, login-less link to confirm online that this receipt matches
			// the stored, untampered record.
			if ( $post_id && \Conformitico\Recesso54bis\ReceiptVerifier::is_enabled() ) {
				$lines[] = '';
				$lines[] = __( 'Verify this receipt online:', 'conformitico-recesso-54-bis' );
				$lines[] = \Conformitico\Recesso54bis\ReceiptVerifier::verify_url( $post_id, $receipt_hash );
			}
		}

		$lines[] = '';
		$lines[] = \Conformitico\Recesso54bis\Form::legal_conditions_text();
		$lines[] = '';
		$lines[] = __( 'We will review the request and confirm next steps within 24 hours. If you do not hear from us, please reply to this email.', 'conformitico-recesso-54-bis' );
		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %s: site name. */
			__( 'Thanks, the %s team', 'conformitico-recesso-54-bis' ),
			$site_name
		);

		$message = implode( "\r\n", $lines );

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		// Best-effort durable-medium PDF attachment. A failure here must never
		// prevent the acknowledgement itself from going out.
		$attachments = self::maybe_build_receipt_attachment( $post_id );

		$result = self::with_sender(
			static function () use ( $email, $subject, $message, $headers, $attachments ) {
				return wp_mail( $email, $subject, $message, $headers, $attachments );
			}
		);

		foreach ( $attachments as $file ) {
			wp_delete_file( $file );
		}

		return $result;
	}

	/**
	 * Plain-text "Name × qty" lines for the selected partial-withdrawal products.
	 *
	 * Reads the structured selection stored on the request; returns an empty array
	 * when there is none (full withdrawal, free-text only, or no WooCommerce).
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return array<int, string>
	 */
	private static function withdrawal_items_lines( $post_id ) {

		$items = $post_id ? get_post_meta( absint( $post_id ), '_r54b_withdrawal_items', true ) : array();

		if ( ! is_array( $items ) || empty( $items ) ) {
			return array();
		}

		$out = array();

		foreach ( $items as $item ) {
			$out[] = sprintf(
				'%s × %d',
				isset( $item['name'] ) ? (string) $item['name'] : '',
				isset( $item['qty'] ) ? (int) $item['qty'] : 1
			);
		}

		return $out;
	}

	/**
	 * Build the receipt PDF as a temporary file to attach to the acknowledgement.
	 *
	 * Returns an array of file paths for wp_mail()'s $attachments argument (empty
	 * when the feature is off, no request ID is known, or anything fails). The
	 * caller deletes the temp file after sending.
	 *
	 * @param int $post_id Request CPT ID.
	 * @return array<int, string>
	 */
	private static function maybe_build_receipt_attachment( $post_id ) {

		$post_id = absint( $post_id );

		if ( ! $post_id || 'yes' !== get_option( 'r54b_attach_receipt_pdf', 'yes' ) ) {
			return array();
		}

		$pdf = \Conformitico\Recesso54bis\ReceiptDocument::build_pdf( $post_id );

		if ( '' === (string) $pdf ) {
			return array();
		}

		// Use a clean, .pdf-named path in the system temp dir so the attachment
		// reaches the customer with a sensible filename.
		$path = trailingslashit( get_temp_dir() ) . 'recesso-' . $post_id . '-' . wp_generate_password( 8, false ) . '.pdf';

		require_once ABSPATH . 'wp-admin/includes/file.php';

		global $wp_filesystem;

		if ( ! WP_Filesystem() || ! $wp_filesystem->put_contents( $path, $pdf, FS_CHMOD_FILE ) ) {
			return array();
		}

		return array( $path );
	}

	/**
	 * Send notification to the shop admin.
	 *
	 * @param int    $post_id        Withdrawal CPT ID.
	 * @param string $name           Customer name.
	 * @param string $email          Customer email.
	 * @param string $order          Order reference.
	 * @param string $scope          Withdrawal scope.
	 * @param string $details        Free-text details.
	 * @param array  $excluded_items Items in the order that match an Article 16 exclusion, if any.
	 * @param int    $deadline_ts    Approximate withdrawal-window close timestamp; when in the past, an advisory flag is added.
	 */
	public static function send_admin_email( $post_id, $name, $email, $order, $scope, $details, $excluded_items = array(), $deadline_ts = 0 ) {

		$notify_option = (string) get_option( 'r54b_notify_email', get_option( 'admin_email' ) );

		// The notification option may hold several comma-separated recipients.
		// Validate each and drop the invalid ones; if none survive, fall back to the
		// site admin email so a request is never silently un-notified. wp_mail()
		// accepts the resulting array of recipients directly.
		$admin_email = array();

		foreach ( explode( ',', $notify_option ) as $candidate ) {

			$candidate = sanitize_email( trim( $candidate ) );

			if ( '' !== $candidate && is_email( $candidate ) ) {
				$admin_email[] = $candidate;
			}
		}

		if ( empty( $admin_email ) ) {
			$admin_email = array( get_option( 'admin_email' ) );
		}

		$site_name = get_bloginfo( 'name' );

		$subject = sprintf(
			/* translators: 1: site name, 2: order number. */
			__( '[%1$s] New withdrawal request — order %2$s', 'conformitico-recesso-54-bis' ),
			$site_name,
			$order
		);

		$scope_label = ( 'partial' === $scope )
			? __( 'Partial withdrawal', 'conformitico-recesso-54-bis' )
			: __( 'Full withdrawal', 'conformitico-recesso-54-bis' );

		// This email is composed inside the customer's public submission request, where the
		// current user is the (often logged-out) customer and lacks the capability to edit the
		// request. get_edit_post_link() checks that capability and would return an empty string,
		// leaving the admin notification without a link. Build the URL directly instead; wp-admin
		// re-checks capabilities when the recipient opens it.
		$edit_link = add_query_arg(
			array(
				'post'   => (int) $post_id,
				'action' => 'edit',
			),
			admin_url( 'post.php' )
		);

		$lines = array(
			__( 'A new withdrawal request has just been submitted.', 'conformitico-recesso-54-bis' ),
			'',
			sprintf( '%s: %s', __( 'Customer', 'conformitico-recesso-54-bis' ), $name ),
			sprintf( '%s: %s', __( 'Email', 'conformitico-recesso-54-bis' ), $email ),
			sprintf( '%s: %s', __( 'Order', 'conformitico-recesso-54-bis' ), $order ),
			sprintf( '%s: %s', __( 'Scope', 'conformitico-recesso-54-bis' ), $scope_label ),
			'',
			__( 'Details:', 'conformitico-recesso-54-bis' ),
			( ! empty( $details ) ? $details : __( '(empty)', 'conformitico-recesso-54-bis' ) ),
		);

		$item_lines = self::withdrawal_items_lines( $post_id );

		if ( ! empty( $item_lines ) ) {
			$lines[] = '';
			$lines[] = sprintf( '%s:', __( 'Products withdrawn (partial)', 'conformitico-recesso-54-bis' ) );
			foreach ( $item_lines as $item_line ) {
				$lines[] = sprintf( '- %s', $item_line );
			}
		}

		if ( ! empty( $excluded_items ) ) {
			$lines[] = '';
			$lines[] = __( '⚠ The order contains items flagged as excluded from the right of withdrawal (Article 16):', 'conformitico-recesso-54-bis' );
			foreach ( $excluded_items as $item ) {
				$lines[] = sprintf( '- %s × %d', $item['name'], (int) $item['quantity'] );
			}
			$lines[] = __( 'Review manually before accepting or rejecting. A partial withdrawal over non-excluded items may still be valid.', 'conformitico-recesso-54-bis' );
		}

		if ( $deadline_ts && time() > $deadline_ts ) {
			$lines[] = '';
			$lines[] = __( '⚠ This request may be outside the 14-day window based on the order date.', 'conformitico-recesso-54-bis' );
			$lines[] = __( 'The legal period runs from the delivery date (or, for digital content, from the start of the download), which the plugin cannot detect automatically. Check the actual delivery date (e.g. the carrier tracking) before deciding. Never auto-rejected.', 'conformitico-recesso-54-bis' );
		}

		$lines[] = '';
		$lines[] = __( 'View in admin:', 'conformitico-recesso-54-bis' );
		$lines[] = $edit_link;

		/**
		 * Filter the lines of the admin notification email before they are joined.
		 *
		 * Each entry is one plain-text line, so integrators can add, remove or
		 * reorder lines to customise the notification without rebuilding the email.
		 *
		 * @param array $lines   Lines of the notification body.
		 * @param array $context Request context: post_id, name, email, order, scope, details.
		 */
		$lines = apply_filters(
			'r54b_admin_email_lines',
			$lines,
			array(
				'post_id' => (int) $post_id,
				'name'    => $name,
				'email'   => $email,
				'order'   => $order,
				'scope'   => $scope,
				'details' => $details,
			)
		);

		$message = implode( "\r\n", (array) $lines );

		// Sanitize the Reply-To header values to prevent CRLF header injection.
		$clean_name  = sanitize_text_field( $name );
		$clean_email = sanitize_email( $email );

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		if ( $clean_email ) {
			$headers[] = sprintf( 'Reply-To: %s <%s>', $clean_name, $clean_email );
		}

		self::with_sender(
			static function () use ( $admin_email, $subject, $message, $headers ) {
				return wp_mail( $admin_email, $subject, $message, $headers );
			}
		);
	}

	/**
	 * Notify the customer that the status of their withdrawal request changed.
	 *
	 * Only fires for accepted/rejected/completed transitions; pending is the
	 * initial state and already covered by the submission acknowledgement.
	 *
	 * @param string $email   Customer email.
	 * @param string $name    Customer name.
	 * @param string $order   Order reference.
	 * @param string $status  New status (accepted|rejected|completed).
	 * @param string $comment Optional admin comment.
	 */
	public static function send_status_email( $email, $name, $order, $status, $comment = '' ) {

		$site_name = get_bloginfo( 'name' );

		$subjects = array(
			'accepted'  => sprintf(
				/* translators: %s: site name. */
				__( '[%s] Your withdrawal request has been accepted', 'conformitico-recesso-54-bis' ),
				$site_name
			),
			'rejected'  => sprintf(
				/* translators: %s: site name. */
				__( '[%s] Your withdrawal request has been rejected', 'conformitico-recesso-54-bis' ),
				$site_name
			),
			'completed' => sprintf(
				/* translators: %s: site name. */
				__( '[%s] Your withdrawal has been completed', 'conformitico-recesso-54-bis' ),
				$site_name
			),
		);

		if ( ! isset( $subjects[ $status ] ) ) {
			return;
		}

		// Admins can override each status body in Settings; an empty field falls back
		// to the bundled default. The order number and sign-off below are always
		// appended in code, so the editable text is only the lead paragraph.
		$defaults = self::status_email_defaults();
		$body     = (string) get_option( 'r54b_status_email_body_' . $status, '' );

		if ( '' === trim( $body ) ) {
			$body = $defaults[ $status ];
		}

		$lines = array(
			sprintf(
				/* translators: %s: customer name. */
				__( 'Hi %s,', 'conformitico-recesso-54-bis' ),
				$name
			),
			'',
			$body,
			'',
			sprintf( '%s: %s', __( 'Order', 'conformitico-recesso-54-bis' ), $order ),
		);

		if ( '' !== $comment ) {
			$lines[] = '';
			$lines[] = __( 'Additional information from our team:', 'conformitico-recesso-54-bis' );
			$lines[] = $comment;
		}

		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %s: site name. */
			__( 'Thanks, the %s team', 'conformitico-recesso-54-bis' ),
			$site_name
		);

		$message = implode( "\r\n", $lines );

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		self::with_sender(
			static function () use ( $email, $subjects, $status, $message, $headers ) {
				return wp_mail( $email, $subjects[ $status ], $message, $headers );
			}
		);
	}
}
