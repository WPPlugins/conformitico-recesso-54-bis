<?php
/**
 * Form submission handler.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the withdrawal form submission flow: collect, validate, review and
 * confirm, plus the redirect and receipt helpers used along the way.
 */
class SubmissionHandler {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'admin_post_r54b_review', array( self::class, 'handle_review' ) );
		add_action( 'admin_post_nopriv_r54b_review', array( self::class, 'handle_review' ) );
		add_action( 'admin_post_r54b_confirm', array( self::class, 'handle_confirm' ) );
		add_action( 'admin_post_nopriv_r54b_confirm', array( self::class, 'handle_confirm' ) );
	}

	/**
	 * Collect and sanitize the withdrawal form fields from the request.
	 *
	 * The caller is responsible for verifying the nonce before invoking this.
	 *
	 * @return array Sanitized field values.
	 */
	public static function collect_form_data() {

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce is verified by the caller before this runs.
		$data = array(
			'name'     => isset( $_POST['r54b_name'] ) ? sanitize_text_field( wp_unslash( $_POST['r54b_name'] ) ) : '',
			'email'    => isset( $_POST['r54b_email'] ) ? sanitize_email( wp_unslash( $_POST['r54b_email'] ) ) : '',
			'order'    => isset( $_POST['r54b_order'] ) ? sanitize_text_field( wp_unslash( $_POST['r54b_order'] ) ) : '',
			'date'     => isset( $_POST['r54b_date'] ) ? sanitize_text_field( wp_unslash( $_POST['r54b_date'] ) ) : '',
			'scope'    => isset( $_POST['r54b_scope'] ) ? sanitize_key( wp_unslash( $_POST['r54b_scope'] ) ) : 'full',
			'details'  => isset( $_POST['r54b_details'] ) ? sanitize_textarea_field( wp_unslash( $_POST['r54b_details'] ) ) : '',
			'privacy'  => isset( $_POST['r54b_privacy'] ) ? '1' : '',
			'consumer' => isset( $_POST['r54b_consumer'] ) ? '1' : '',
		);
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! in_array( $data['scope'], array( 'full', 'partial' ), true ) ) {
			$data['scope'] = 'full';
		}

		return $data;
	}

	/**
	 * Validate a collected submission.
	 *
	 * On failure it redirects back with an error code and exits. On success it
	 * returns the WooCommerce validation result so the caller can reuse it.
	 *
	 * @param array $data Sanitized values from self::collect_form_data().
	 * @return array WC validation result: array( 'valid', 'order_id', 'error' ).
	 */
	public static function validate_submission( $data ) {

		// Collect every missing required field so the form can highlight each one in
		// red, instead of failing on the first one with a single generic message.
		$missing = array();

		foreach ( array( 'name', 'email', 'order', 'privacy' ) as $required ) {
			if ( empty( $data[ $required ] ) ) {
				$missing[] = $required;
			}
		}

		// When the B2B self-declaration is enabled globally it is required just like
		// the privacy consent. The shortcode attribute only controls display, so the
		// hard requirement keys off the global option to keep validation predictable.
		if ( 'yes' === get_option( 'r54b_consumer_check_enabled', 'no' ) && empty( $data['consumer'] ) ) {
			$missing[] = 'consumer';
		}

		if ( ! empty( $missing ) ) {
			self::redirect_with_error( 'fields', $data, $missing );
		}

		if ( ! is_email( $data['email'] ) ) {
			self::redirect_with_error( 'email', $data, array( 'email' ) );
		}

		$wc_validation = \Conformitico\Recesso54bis\WooCommerce\Integration::validate_wc_order( $data['order'], $data['email'] );

		/**
		 * Filter the validation result before it decides whether to proceed.
		 *
		 * Return an array with 'valid' => false and an 'error' code to reject the
		 * submission, e.g. from a captcha integration that rendered its widget through
		 * the `r54b_form_before_submit` action. Custom error codes fall back to
		 * the generic message unless added to `r54b_get_error_message`.
		 *
		 * @param array $wc_validation Result: array( 'valid', 'error', 'order_id' ).
		 * @param array $data          Sanitized submission data.
		 */
		$wc_validation = apply_filters( 'r54b_validation_result', $wc_validation, $data );

		if ( false === $wc_validation['valid'] ) {
			// Highlight the order and email fields when the pair did not match; the
			// other codes (status, expired) are about the order itself, so only the
			// notice shows, with no field marked.
			$highlight = ( 'order' === $wc_validation['error'] ) ? array( 'order', 'email' ) : array();
			self::redirect_with_error( $wc_validation['error'], $data, $highlight );
		}

		return $wc_validation;
	}

	/**
	 * Fill an empty "Order date" from the validated WooCommerce order.
	 *
	 * The field is optional on the public form, so a consumer may leave it empty
	 * even though the order it names carries the date. Taking it from the order
	 * here, at the review step, shows it on the confirmation screen, and the
	 * request is then registered (receipt, hash, email, PDF) with exactly what
	 * the consumer confirmed. A date the consumer typed is kept as typed (one
	 * equal to the order's date is treated as taken from the order); without
	 * a matched order (WooCommerce inactive, or an unverified order let through
	 * by the `r54b_allow_unverified_order` filter) the field stays empty.
	 *
	 * A filled date is marked with 'date_from_order' (never stored or hashed):
	 * when the form is shown again for editing, self::form_values() gives the
	 * field back empty, so a corrected order number gets its own order's date.
	 *
	 * @param array $data Validated submission, with the resolved 'order_id'.
	 * @return array The submission, with 'date' filled when it was empty.
	 */
	public static function fill_order_date( $data ) {

		unset( $data['date_from_order'] );

		if ( ! isset( $data['date'] ) ) {
			$data['date'] = '';
		}

		if ( empty( $data['order_id'] ) || ! function_exists( 'wc_get_order' ) ) {
			return $data;
		}

		$order_date = \Conformitico\Recesso54bis\WooCommerce\Integration::get_order_date( wc_get_order( $data['order_id'] ) );

		if ( '' === $order_date ) {
			return $data;
		}

		// An empty field takes the order's date. A typed date equal to it is the
		// order's date too, and must not survive a change of order number after
		// "Edit data" either. The locked My Account form does not post the date.
		if ( '' === (string) $data['date'] || $order_date === (string) $data['date'] ) {
			$data['date']            = $order_date;
			$data['date_from_order'] = true;
		}

		return $data;
	}

	/**
	 * The values of a pending declaration to put back into the editable form.
	 *
	 * Used by the "Edit data" link of the confirmation screen and by the
	 * recovery after a failed validation. A date taken from the order by
	 * self::fill_order_date() is not the consumer's own entry: the field is
	 * given back empty, as the consumer left it.
	 *
	 * @param array $data Pending or submitted declaration.
	 * @return array Field values keyed by name, email, order, date, scope, details.
	 */
	public static function form_values( $data ) {

		$values = array();

		foreach ( array( 'name', 'email', 'order', 'date', 'scope', 'details' ) as $field ) {
			if ( isset( $data[ $field ] ) ) {
				$values[ $field ] = $data[ $field ];
			}
		}

		if ( ! empty( $data['date_from_order'] ) ) {
			$values['date'] = '';
		}

		return $values;
	}

	/**
	 * Step 1: validate the declaration and show the confirmation screen.
	 *
	 * The request is NOT registered here. Article 11a(3) of Directive 2011/83/EU
	 * requires the consumer to confirm the decision through a dedicated
	 * confirmation function before the withdrawal is submitted, to prevent its
	 * unintended exercise. We stash the validated declaration in a short-lived,
	 * single-use transient and redirect to the confirmation screen. Keeping the
	 * data server-side (not in the URL or in editable hidden fields) guarantees
	 * that what is registered on confirmation is exactly what was validated here.
	 *
	 * Hooked to admin-post.php for both logged-in and guest users.
	 */
	public static function handle_review() {

		// 1. Verify nonce.
		if ( ! isset( $_POST['r54b_nonce'] ) ) {
			self::redirect_with_error( 'nonce' );
			exit;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['r54b_nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'r54b_review_action' ) ) {
			self::redirect_with_error( 'nonce' );
			exit;
		}

		// 2. Honeypot: if filled, treat as spam.
		if ( ! empty( $_POST['r54b_website'] ) ) {
			self::redirect_with_error( 'spam' );
		}

		// 3. Collect and validate the declaration.
		$data = self::collect_form_data();

		$wc_validation = self::validate_submission( $data );

		// Remember the resolved order so the confirmation screen can list its line
		// items for a partial withdrawal without re-resolving the order reference.
		$data['order_id'] = (int) $wc_validation['order_id'];

		$data = self::fill_order_date( $data );

		// 4. Stash the validated declaration and send the consumer to confirm it.
		$token = wp_generate_password( 40, false );
		set_transient( 'r54b_pending_' . $token, $data, 15 * MINUTE_IN_SECONDS );

		$referer = wp_get_referer();
		$url     = $referer ? $referer : home_url();
		$url     = remove_query_arg( array( 'r54b_error', 'r54b_sent' ), $url );
		$url     = add_query_arg( 'r54b_confirm', $token, $url );

		wp_safe_redirect( $url . '#r54b-form' );
		exit;
	}

	/**
	 * Step 2: register the withdrawal once the consumer confirms.
	 *
	 * Triggered by the "confirm withdrawal" function (Article 11a(3)). Recovers
	 * the validated declaration from the single-use transient, re-validates it
	 * (the order could have changed status during the confirmation window),
	 * registers the request and sends the durable-medium acknowledgement.
	 *
	 * Hooked to admin-post.php for both logged-in and guest users.
	 */
	public static function handle_confirm() {

		// 1. Verify the confirmation nonce.
		if ( ! isset( $_POST['r54b_confirm_nonce'] ) ) {
			self::redirect_with_error( 'nonce' );
			exit;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['r54b_confirm_nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'r54b_confirm_action' ) ) {
			self::redirect_with_error( 'nonce' );
			exit;
		}

		// 2. Recover and immediately consume the pending declaration (single use).
		$token = isset( $_POST['r54b_token'] ) ? sanitize_text_field( wp_unslash( $_POST['r54b_token'] ) ) : '';
		$data  = $token ? get_transient( 'r54b_pending_' . $token ) : false;

		if ( ! is_array( $data ) ) {
			self::redirect_with_error( 'session' );
		}

		delete_transient( 'r54b_pending_' . $token );

		// 3. Re-validate: the order may have changed status during the window.
		$wc_validation = self::validate_submission( $data );

		// 4. Store the withdrawal request as a CPT entry.
		$post_id = wp_insert_post(
			array(
				'post_type'    => 'r54b_richiesta',
				'post_status'  => 'publish',
				'post_title'   => sprintf(
					/* translators: 1: order number, 2: customer name. */
					__( 'Order %1$s — %2$s', 'conformitico-recesso-54-bis' ),
					$data['order'],
					$data['name']
				),
				'post_content' => $data['details'],
			),
			true
		);

		if ( is_wp_error( $post_id ) || ! $post_id ) {
			self::redirect_with_error( 'general' );
		}

		// 5. Save metadata.
		update_post_meta( $post_id, '_r54b_name', $data['name'] );
		update_post_meta( $post_id, '_r54b_email', $data['email'] );
		update_post_meta( $post_id, '_r54b_order', $data['order'] );
		update_post_meta( $post_id, '_r54b_order_date', $data['date'] );
		update_post_meta( $post_id, '_r54b_scope', $data['scope'] );
		update_post_meta( $post_id, '_r54b_ip', self::get_user_ip() );
		update_post_meta( $post_id, '_r54b_user_agent', isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' );
		update_post_meta( $post_id, '_r54b_status', 'pending' );

		// The acknowledgement records the exact date and time of submission
		// (Article 11a(4)). That is the moment the consumer confirms, i.e. now.
		// The SHA-256 hash lets the customer verify later, from the same fields,
		// that the stored request was not altered.
		$submitted_at = current_time( 'mysql', true );
		update_post_meta( $post_id, '_r54b_submitted_at', $submitted_at );

		$receipt_hash = self::compute_receipt_hash( $post_id, $data['name'], $data['email'], $data['order'], $data['scope'], $data['date'], $submitted_at );
		update_post_meta( $post_id, '_r54b_receipt_hash', $receipt_hash );

		// Stable request identifier for the immutable audit chain. Stored as meta
		// so a reference to the request survives even if the CPT post is later
		// trashed; the audit rows key off this value, not the post ID.
		update_post_meta( $post_id, '_r54b_uid', self::generate_uid() );

		// B2B self-declaration: when the consumer ticked it, store the flag, a
		// snapshot of the exact wording shown and the timestamp, as proof for the
		// merchant (same durable-record approach used for the checkout consents).
		if ( ! empty( $data['consumer'] ) ) {

			$consumer_text = (string) get_option( 'r54b_consumer_check_text', '' );

			if ( '' === trim( $consumer_text ) && method_exists( \Conformitico\Recesso54bis\Form::class, 'consumer_check_default_text' ) ) {
				$consumer_text = \Conformitico\Recesso54bis\Form::consumer_check_default_text();
			}

			update_post_meta( $post_id, '_r54b_consumer', '1' );
			update_post_meta( $post_id, '_r54b_consumer_text', $consumer_text );
			update_post_meta( $post_id, '_r54b_consumer_at', $submitted_at );
		}

		$excluded_items = array();
		$deadline_ts    = 0;

		if ( $wc_validation['order_id'] ) {
			update_post_meta( $post_id, '_r54b_wc_order_id', $wc_validation['order_id'] );
			\Conformitico\Recesso54bis\WooCommerce\Integration::add_wc_order_note( $wc_validation['order_id'], $post_id, $data['scope'], $data['details'] );

			// Structured partial-withdrawal selection: the products (and quantities)
			// the customer ticked on the confirmation screen, validated against the
			// real order line items. Stored before the emails so the acknowledgement
			// and PDF receipt can include them.
			if ( 'partial' === $data['scope'] ) {

				$selected_items = self::collect_selected_items( $wc_validation['order_id'] );

				if ( ! empty( $selected_items ) ) {
					update_post_meta( $post_id, '_r54b_withdrawal_items', $selected_items );
				}
			}

			// Flag any items in the order that fall under Article 16 exceptions
			// so the admin reviews the request manually. Never auto-rejected.
			$excluded_items = \Conformitico\Recesso54bis\Exclusions::get_excluded_items_in_order( $wc_validation['order_id'] );

			if ( ! empty( $excluded_items ) ) {
				update_post_meta( $post_id, '_r54b_excluded_items', $excluded_items );
			}

			// Approximate deadline (from order/completion date) for the advisory
			// flag in the admin email. The real period runs from delivery, which
			// we cannot detect, so this only warns; it never blocks the request.
			if ( function_exists( 'wc_get_order' ) ) {
				$deadline_order = wc_get_order( $wc_validation['order_id'] );

				if ( $deadline_order ) {
					$deadline_ts = \Conformitico\Recesso54bis\WooCommerce\Integration::get_order_deadline_timestamp( $deadline_order );
				}
			}
		}

		// 6. Send notifications. The customer email is the durable-medium
		// acknowledgement of receipt (Article 11a(4)); record whether it was
		// accepted for delivery as proof the trader fulfilled that duty.
		$receipt_sent = \Conformitico\Recesso54bis\Emails::send_customer_email( $data['email'], $data['name'], $data['order'], $data['scope'], $receipt_hash, $submitted_at, $data['details'], $data['date'], $post_id );

		update_post_meta( $post_id, '_r54b_receipt_sent', $receipt_sent ? '1' : '0' );

		if ( $receipt_sent ) {
			update_post_meta( $post_id, '_r54b_receipt_sent_at', current_time( 'mysql', true ) );
		}

		\Conformitico\Recesso54bis\Emails::send_admin_email( $post_id, $data['name'], $data['email'], $data['order'], $data['scope'], $data['details'], $excluded_items, $deadline_ts );

		/**
		 * Fires after a withdrawal request has been processed.
		 *
		 * @param int   $post_id Withdrawal CPT ID.
		 * @param array $data    Submission data.
		 */
		do_action(
			'r54b_after_submission',
			$post_id,
			array(
				'name'    => $data['name'],
				'email'   => $data['email'],
				'order'   => $data['order'],
				'scope'   => $data['scope'],
				'details' => $data['details'],
			)
		);

		// 7. Redirect back to the form page with success flag.
		self::redirect_with_success();
	}

	/**
	 * Collect the customer's partial-withdrawal product selection from the
	 * confirmation form, validated against the real order line items.
	 *
	 * The posted `r54b_items` map is keyed by order-item ID with `sel` and `qty`.
	 * We never trust the posted product names or IDs: every entry is matched to an
	 * actual line item of the order and the quantity is clamped to [1, ordered].
	 * Items not present in the order are dropped. The confirmation nonce is
	 * verified by the caller (handle_confirm) before this runs.
	 *
	 * @param int $order_id WooCommerce order ID.
	 * @return array<int, array{item_id:int, product_id:int, variation_id:int, name:string, qty:int}>
	 */
	public static function collect_selected_items( $order_id ) {

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in handle_confirm().
		$posted = isset( $_POST['r54b_items'] ) && is_array( $_POST['r54b_items'] )
			? wp_unslash( $_POST['r54b_items'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in handle_confirm(); each value is validated/clamped against the real order below.
			: array();

		if ( empty( $posted ) ) {
			return array();
		}

		$selected = array();

		foreach ( \Conformitico\Recesso54bis\WooCommerce\Integration::get_order_line_items( $order_id ) as $line ) {

			$item_id = (int) $line['item_id'];

			if ( ! isset( $posted[ $item_id ] ) || ! is_array( $posted[ $item_id ] ) ) {
				continue;
			}

			$row = $posted[ $item_id ];

			if ( empty( $row['sel'] ) ) {
				continue;
			}

			$qty = isset( $row['qty'] ) ? absint( $row['qty'] ) : $line['qty'];
			$qty = max( 1, min( $qty, (int) $line['qty'] ) );

			$selected[] = array(
				'item_id'      => $item_id,
				'product_id'   => (int) $line['product_id'],
				'variation_id' => (int) $line['variation_id'],
				'name'         => (string) $line['name'],
				'qty'          => $qty,
			);
		}

		return $selected;
	}

	/**
	 * Generate a random, stable request identifier (32 hex chars).
	 *
	 * Uses random_bytes() when available, falling back to wp_generate_password()
	 * on the rare host where it is not, so a value is always produced.
	 *
	 * @return string
	 */
	public static function generate_uid() {

		if ( function_exists( 'random_bytes' ) ) {
			try {
				return bin2hex( random_bytes( 16 ) );
			} catch ( \Exception $e ) {
				// Fall through to the WordPress fallback below.
				unset( $e );
			}
		}

		return strtolower( wp_generate_password( 32, false ) );
	}

	/**
	 * Get the visitor IP address respecting common proxies.
	 *
	 * @return string IP address or empty string.
	 */
	public static function get_user_ip() {

		$keys = array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR' );

		foreach ( $keys as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$ip = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );

				// X-Forwarded-For can be a comma-separated list.
				if ( false !== strpos( $ip, ',' ) ) {
					$parts = explode( ',', $ip );
					$ip    = trim( $parts[0] );
				}

				if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
					return $ip;
				}
			}
		}

		return '';
	}

	/**
	 * Redirect back to the previous page with an error code.
	 *
	 * When the collected submission is passed in, its values are stashed in a
	 * short-lived, single-use transient and a recovery token is added to the URL,
	 * so the form can be re-rendered with what the customer already typed instead
	 * of an empty form. The privacy consent is deliberately never preserved: the
	 * consumer must actively re-accept it on each attempt.
	 *
	 * @param string $code    Error code.
	 * @param array  $data    Optional collected submission to preserve across the redirect.
	 * @param array  $invalid Optional list of field keys that failed, so the re-rendered
	 *                        form can highlight each one.
	 */
	public static function redirect_with_error( $code, $data = array(), $invalid = array() ) {

		$referer = wp_get_referer();
		$url     = $referer ? $referer : home_url();

		// Drop the confirmation/edit tokens so an error raised during step 2 lands
		// back on the form (showing the error) instead of the confirmation screen,
		// and clear any stale recovery token before we add a fresh one.
		$url = remove_query_arg( array( 'r54b_confirm', 'r54b_edit', 'r54b_recover' ), $url );

		$args = array(
			'r54b_error' => $code,
			'_wpnonce'   => wp_create_nonce( 'r54b_form_feedback' ),
		);

		if ( ! empty( $data ) && is_array( $data ) ) {
			$recover = array_merge(
				array(
					'name'    => '',
					'email'   => '',
					'order'   => '',
					'date'    => '',
					'scope'   => '',
					'details' => '',
				),
				self::form_values( $data ),
				array( '_invalid' => array_map( 'sanitize_key', (array) $invalid ) )
			);

			$recover_token = wp_generate_password( 20, false );
			set_transient( 'r54b_recover_' . $recover_token, $recover, 5 * MINUTE_IN_SECONDS );
			$args['r54b_recover'] = $recover_token;
		}

		$url = add_query_arg( $args, $url );

		wp_safe_redirect( $url . '#r54b-form' );
		exit;
	}

	/**
	 * Redirect back to the previous page with success flag.
	 */
	public static function redirect_with_success() {

		$referer = wp_get_referer();
		$url     = $referer ? $referer : home_url();

		$url = remove_query_arg( array( 'r54b_error', 'r54b_confirm' ), $url );
		$url = add_query_arg(
			array(
				'r54b_sent' => '1',
				'_wpnonce'  => wp_create_nonce( 'r54b_form_feedback' ),
			),
			$url
		);

		wp_safe_redirect( $url . '#r54b-form' );
		exit;
	}

	/**
	 * Compute the SHA-256 receipt hash for a withdrawal request.
	 *
	 * The same input always produces the same output, so this can be re-run from
	 * the stored meta fields to verify that the original submission was not
	 * tampered with.
	 *
	 * @param int    $post_id      Withdrawal CPT ID.
	 * @param string $name         Customer name.
	 * @param string $email        Customer email.
	 * @param string $order        Order reference.
	 * @param string $scope        Withdrawal scope (full|partial).
	 * @param string $date         Order date as confirmed by the customer (typed, or taken from the order).
	 * @param string $submitted_at GMT timestamp (Y-m-d H:i:s) the request was registered.
	 * @return string Lowercase 64-char SHA-256 hex digest.
	 */
	public static function compute_receipt_hash( $post_id, $name, $email, $order, $scope, $date, $submitted_at ) {

		$payload = implode(
			'|',
			array(
				(string) absint( $post_id ),
				$name,
				$email,
				$order,
				$scope,
				$date,
				$submitted_at,
			)
		);

		return hash( 'sha256', $payload );
	}

	/**
	 * Format a stored GMT timestamp for display in the site's timezone.
	 *
	 * Used for the acknowledgement email, the admin detail metabox and the CSV
	 * export so submission and resolution times read consistently.
	 *
	 * @param string $gmt GMT datetime in MySQL format (Y-m-d H:i:s), or empty.
	 * @return string Localised datetime with timezone abbreviation, or empty string.
	 */
	public static function format_datetime( $gmt ) {

		if ( empty( $gmt ) ) {
			return '';
		}

		$timestamp = strtotime( $gmt . ' UTC' );

		if ( ! $timestamp ) {
			return '';
		}

		return wp_date( 'Y-m-d H:i T', $timestamp );
	}
}
