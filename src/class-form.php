<?php
/**
 * Withdrawal form rendering.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the public withdrawal form, its confirmation screen and the shared
 * legal copy reused across the form, confirmation and acknowledgement email.
 */
class Form {

	/**
	 * Canonical reminder that a withdrawal request is subject to the statutory
	 * deadlines and conditions and is not accepted merely by being submitted.
	 *
	 * Reused across the public form, the confirmation screen and the customer
	 * acknowledgement email so the message stays consistent everywhere. Returned
	 * as a plain translatable string; callers escape it for their own context.
	 *
	 * @return string
	 */
	public static function legal_conditions_text() {

		return __( 'Your withdrawal is subject to the legal deadlines and conditions: the 14-day period (for goods, counted from delivery; for digital content, from the start of the download) and the statutory exceptions to the right of withdrawal. We verify these before confirming, so submitting a request does not by itself guarantee its acceptance.', 'conformitico-recesso-54-bis' );
	}

	/**
	 * Default intro paragraph shown above the public withdrawal form.
	 *
	 * Single source of truth so the settings editor pre-fills the textarea with the
	 * same copy used when the merchant has not customised it.
	 *
	 * @return string
	 */
	public static function form_intro_default() {

		return __( 'Use this form to exercise your withdrawal right under applicable EU consumer protection law. Submitting it registers your request and we will confirm by email; it does not by itself mean the withdrawal is accepted.', 'conformitico-recesso-54-bis' );
	}

	/**
	 * Default text of the optional "bought as a consumer" self-declaration.
	 *
	 * @return string
	 */
	public static function consumer_check_default_text() {

		return __( 'I confirm that I made this purchase as a consumer, that is, as a natural person acting for purposes outside my trade, business or profession.', 'conformitico-recesso-54-bis' );
	}

	/**
	 * Whether a form field was flagged invalid on the previous submission.
	 *
	 * @param string             $field  Field key.
	 * @param array<int, string> $errors Field keys that failed validation.
	 * @return string The error CSS class (with a leading space) or an empty string.
	 */
	public static function field_error_class( $field, $errors ) {

		return in_array( $field, (array) $errors, true ) ? ' r54b-field--error' : '';
	}

	/**
	 * Value for a field's aria-invalid attribute on the previous submission.
	 *
	 * @param string             $field  Field key.
	 * @param array<int, string> $errors Field keys that failed validation.
	 * @return string 'true' or 'false'.
	 */
	public static function field_aria_invalid( $field, $errors ) {

		return in_array( $field, (array) $errors, true ) ? 'true' : 'false';
	}

	/**
	 * Print the inline, per-field error note when a field failed validation.
	 *
	 * Keeps the feedback next to the field that needs fixing (a red highlight plus a
	 * short reason) instead of stacking every message at the top of the form.
	 *
	 * @param string             $field      Field key.
	 * @param array<int, string> $errors     Field keys that failed validation.
	 * @param string             $error_code The active error code ('fields', 'email', ...).
	 */
	public static function print_field_error( $field, $errors, $error_code ) {

		if ( ! in_array( $field, (array) $errors, true ) ) {
			return;
		}

		if ( 'email' === $error_code ) {
			$message = ( 'email' === $field ) ? __( 'Enter a valid email address.', 'conformitico-recesso-54-bis' ) : '';
		} elseif ( 'fields' === $error_code ) {
			$message = in_array( $field, array( 'privacy', 'consumer' ), true )
				? __( 'Please tick this box to continue.', 'conformitico-recesso-54-bis' )
				: __( 'This field is required.', 'conformitico-recesso-54-bis' );
		} else {
			// order / status / expired: the notice above the form already explains it.
			$message = '';
		}

		if ( '' === $message ) {
			return;
		}

		printf(
			'<span class="r54b-field-error" role="alert">%s</span>',
			esc_html( $message )
		);
	}

	/**
	 * Render the withdrawal form HTML directly to output.
	 *
	 * This function echoes the form markup. Callers that need a string (e.g. the
	 * shortcode) should use r54b_get_form_html() instead.
	 *
	 * @param array $atts Optional atts. Currently supports:
	 *                    - order_id: pre-fill order number.
	 *                    - email: pre-fill email.
	 *                    - name: pre-fill full name.
	 *                    - date: pre-fill order date (Y-m-d).
	 *                    - scope: pre-select scope (full|partial).
	 *                    - details: pre-fill the free-text details.
	 *                    - lock: when true, render the order-derived fields (name,
	 *                      email, order, date) read-only. Only set by the My
	 *                      Account button, where the values come from an order the
	 *                      logged-in customer owns, so they match what we validate.
	 *                      The locked date is shown but not posted: the review step
	 *                      takes it from the order.
	 */
	public static function render_form( $atts = array() ) {

		$atts = wp_parse_args(
			$atts,
			array(
				'order_id'       => '',
				'email'          => '',
				'name'           => '',
				'date'           => '',
				'scope'          => '',
				'details'        => '',
				'lock'           => false,
				'consumer_check' => '',
			)
		);

		// Field values to render. Start from whatever the caller pre-filled; the
		// edit/recover tokens handled below may override these. The privacy consent
		// is never pre-filled or restored.
		$prefill = array(
			'name'    => $atts['name'],
			'email'   => $atts['email'],
			'order'   => $atts['order_id'],
			'date'    => $atts['date'],
			'scope'   => $atts['scope'],
			'details' => $atts['details'],
		);

		$lock = ! empty( $atts['lock'] );

		// Show success/error message if the form was just submitted. Both flags
		// only render after a redirect from functions-handler.php that adds an
		// 'r54b_form_feedback' nonce to the URL.
		$success = false;
		$error   = '';
		$errors  = array();

		if ( isset( $_GET['_wpnonce'] )
			&& wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ),
				'r54b_form_feedback'
			)
		) {
			$success = isset( $_GET['r54b_sent'] )
				&& '1' === sanitize_text_field( wp_unslash( $_GET['r54b_sent'] ) );
			$error   = isset( $_GET['r54b_error'] )
				? sanitize_key( wp_unslash( $_GET['r54b_error'] ) )
				: '';
		}

		if ( $success ) {

			$home_url    = home_url( '/' );
			$account_url = ( function_exists( 'wc_get_page_permalink' ) && is_user_logged_in() ) ? wc_get_page_permalink( 'myaccount' ) : '';
			?>
			<div class="r54b-wrapper r54b-wrapper--feedback" id="r54b-form">
				<div class="r54b-success" role="status">
					<span class="r54b-success__icon" aria-hidden="true">
						<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" focusable="false"><path d="M5 12.5l4.5 4.5L19 7.5"></path></svg>
					</span>
					<h2 class="r54b-success__title"><?php esc_html_e( 'Withdrawal request received', 'conformitico-recesso-54-bis' ); ?></h2>
					<p class="r54b-success__lead"><?php esc_html_e( 'We have received your withdrawal request and sent a confirmation email. Your request will be reviewed against the legal deadlines and conditions before it is accepted.', 'conformitico-recesso-54-bis' ); ?></p>
					<ol class="r54b-success__steps">
						<li><?php esc_html_e( 'Check your inbox: the confirmation email is your proof that we received the request. Keep it.', 'conformitico-recesso-54-bis' ); ?></li>
						<li><?php esc_html_e( 'We review the request against the legal deadlines and conditions.', 'conformitico-recesso-54-bis' ); ?></li>
						<li><?php esc_html_e( 'We will email you the outcome. If the withdrawal is accepted, the refund follows the legal terms.', 'conformitico-recesso-54-bis' ); ?></li>
					</ol>
					<p class="r54b-success__actions">
						<a class="r54b-button" href="<?php echo esc_url( $home_url ); ?>"><?php esc_html_e( 'Back to the home page', 'conformitico-recesso-54-bis' ); ?></a>
						<?php if ( '' !== $account_url ) : ?>
							<a class="r54b-button r54b-button--secondary" href="<?php echo esc_url( $account_url ); ?>"><?php esc_html_e( 'My account', 'conformitico-recesso-54-bis' ); ?></a>
						<?php endif; ?>
					</p>
				</div>
			</div>
			<?php
			return;
		}

		// Step 2: a validated declaration is waiting to be confirmed. Article
		// 11a(3) requires the consumer to confirm through a dedicated confirmation
		// function before the request is submitted. The single-use token is the
		// secret, so this does not depend on the feedback nonce checked above.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$confirm_token = isset( $_GET['r54b_confirm'] ) ? sanitize_text_field( wp_unslash( $_GET['r54b_confirm'] ) ) : '';

		if ( '' !== $confirm_token ) {
			$pending = get_transient( 'r54b_pending_' . $confirm_token );

			if ( is_array( $pending ) ) {
				self::render_confirmation( $confirm_token, $pending );
				return;
			}

			// Expired or already used: fall back to the form with a notice.
			$error = 'session';
		}

		// "Edit data" on the confirmation screen sends the customer back here with
		// the pending token so the form is repopulated and editable. The transient
		// is kept (resubmitting mints a fresh token) and expires on its own.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the single-use token is the secret.
		$edit_token = isset( $_GET['r54b_edit'] ) ? sanitize_text_field( wp_unslash( $_GET['r54b_edit'] ) ) : '';

		if ( '' !== $edit_token ) {
			$editing = get_transient( 'r54b_pending_' . $edit_token );

			if ( is_array( $editing ) ) {
				foreach ( SubmissionHandler::form_values( $editing ) as $field => $value ) {
					$prefill[ $field ] = $value;
				}

				$lock = false;
			}
		}

		// Restore the values from a failed validation attempt so the customer does
		// not have to retype everything (see r54b_redirect_with_error).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the single-use token is the secret.
		$recover_token = isset( $_GET['r54b_recover'] ) ? sanitize_text_field( wp_unslash( $_GET['r54b_recover'] ) ) : '';

		if ( '' !== $recover_token ) {
			$recovered = get_transient( 'r54b_recover_' . $recover_token );

			if ( is_array( $recovered ) ) {
				delete_transient( 'r54b_recover_' . $recover_token );

				foreach ( array( 'name', 'email', 'order', 'date', 'scope', 'details' ) as $field ) {
					if ( isset( $recovered[ $field ] ) ) {
						$prefill[ $field ] = $recovered[ $field ];
					}
				}

				if ( isset( $recovered['_invalid'] ) && is_array( $recovered['_invalid'] ) ) {
					$errors = $recovered['_invalid'];
				}

				$lock = false;
			}
		}

		$lock_attr = $lock ? 'readonly' : '';
		?>
		<div class="r54b-wrapper" id="r54b-form">

			<?php if ( $error ) : ?>
				<div class="r54b-notice r54b-notice--error" role="alert">
					<p><?php echo esc_html( self::get_error_message( $error ) ); ?></p>
				</div>
			<?php endif; ?>

			<?php
			// Intro paragraph: editable in Settings and hideable via its toggle. Empty
			// text falls back to the bundled default; unticking the toggle hides the
			// paragraph entirely (e.g. when the page already explains the withdrawal
			// above the shortcode). The legal note below stays fixed.
			$intro_enabled = 'yes' === get_option( 'r54b_form_intro_enabled', 'yes' );
			$intro_text    = (string) get_option( 'r54b_form_intro_text', '' );

			if ( '' === trim( $intro_text ) ) {
				$intro_text = self::form_intro_default();
			}

			if ( $intro_enabled && '' !== trim( $intro_text ) ) :
				?>
				<p class="r54b-intro"><?php echo esc_html( $intro_text ); ?></p>
			<?php endif; ?>

			<p class="r54b-legal-note">
				<?php echo esc_html( self::legal_conditions_text() ); ?>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="r54b-form" novalidate>

				<input type="hidden" name="action" value="r54b_review">

				<?php
				wp_nonce_field( 'r54b_review_action', 'r54b_nonce' );

				// Honeypot field for basic spam protection.
				?>
				<div class="r54b-hp" aria-hidden="true">
					<label for="r54b_website"><?php esc_html_e( 'Leave this field empty', 'conformitico-recesso-54-bis' ); ?></label>
					<input type="text" id="r54b_website" name="r54b_website" tabindex="-1" autocomplete="off">
				</div>

				<div class="r54b-field<?php echo esc_attr( self::field_error_class( 'name', $errors ) ); ?>">
					<label for="r54b_name"><?php esc_html_e( 'Full name', 'conformitico-recesso-54-bis' ); ?> <span class="r54b-required">*</span></label>
					<input type="text" id="r54b_name" name="r54b_name" value="<?php echo esc_attr( $prefill['name'] ); ?>" aria-invalid="<?php echo esc_attr( self::field_aria_invalid( 'name', $errors ) ); ?>" <?php echo esc_attr( $lock_attr ); ?> required>
					<?php self::print_field_error( 'name', $errors, $error ); ?>
				</div>

				<div class="r54b-field<?php echo esc_attr( self::field_error_class( 'email', $errors ) ); ?>">
					<label for="r54b_email"><?php esc_html_e( 'Email used in the order', 'conformitico-recesso-54-bis' ); ?> <span class="r54b-required">*</span></label>
					<input type="email" id="r54b_email" name="r54b_email" value="<?php echo esc_attr( $prefill['email'] ); ?>" aria-invalid="<?php echo esc_attr( self::field_aria_invalid( 'email', $errors ) ); ?>" <?php echo esc_attr( $lock_attr ); ?> required>
					<small class="r54b-help"><?php esc_html_e( 'The withdrawal acknowledgement will be sent to this address.', 'conformitico-recesso-54-bis' ); ?></small>
					<?php self::print_field_error( 'email', $errors, $error ); ?>
				</div>

				<div class="r54b-field<?php echo esc_attr( self::field_error_class( 'order', $errors ) ); ?>">
					<label for="r54b_order"><?php esc_html_e( 'Order number', 'conformitico-recesso-54-bis' ); ?> <span class="r54b-required">*</span></label>
					<input type="text" id="r54b_order" name="r54b_order" value="<?php echo esc_attr( $prefill['order'] ); ?>" aria-invalid="<?php echo esc_attr( self::field_aria_invalid( 'order', $errors ) ); ?>" <?php echo esc_attr( $lock_attr ); ?> required>
					<small class="r54b-help"><?php esc_html_e( 'You can find it in the confirmation email we sent you.', 'conformitico-recesso-54-bis' ); ?></small>
					<?php self::print_field_error( 'order', $errors, $error ); ?>
				</div>

				<div class="r54b-field">
					<label for="r54b_date"><?php esc_html_e( 'Order date', 'conformitico-recesso-54-bis' ); ?></label>
					<?php if ( $lock ) : ?>
						<?php
						// The locked date is the order's own: shown, never posted. The review
						// step takes it from the order and marks it as such, so it cannot
						// outlive a change of order number after an error or "Edit data".
						?>
						<input type="date" id="r54b_date" value="<?php echo esc_attr( $prefill['date'] ); ?>" readonly>
					<?php else : ?>
						<input type="date" id="r54b_date" name="r54b_date" value="<?php echo esc_attr( $prefill['date'] ); ?>" max="<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>">
					<?php endif; ?>
				</div>

				<div class="r54b-field">
					<label for="r54b_scope"><?php esc_html_e( 'Scope of the withdrawal', 'conformitico-recesso-54-bis' ); ?> <span class="r54b-required">*</span></label>
					<select id="r54b_scope" name="r54b_scope" required>
						<option value="full" <?php selected( $prefill['scope'], 'full' ); ?>><?php esc_html_e( 'Full order', 'conformitico-recesso-54-bis' ); ?></option>
						<option value="partial" <?php selected( $prefill['scope'], 'partial' ); ?>><?php esc_html_e( 'Specific products only', 'conformitico-recesso-54-bis' ); ?></option>
					</select>
				</div>

				<div class="r54b-field">
					<label for="r54b_details"><?php esc_html_e( 'Affected products / additional information', 'conformitico-recesso-54-bis' ); ?></label>
					<textarea id="r54b_details" name="r54b_details" rows="5"><?php echo esc_textarea( $prefill['details'] ); ?></textarea>
					<small class="r54b-help"><?php esc_html_e( 'If you have selected partial withdrawal, list the products affected here.', 'conformitico-recesso-54-bis' ); ?></small>
				</div>

				<?php
				// Optional B2B self-declaration. Shown when enabled globally or forced
				// on via the shortcode attribute; integrators can override per request
				// (e.g. only for VIES-verified buyers) through the filter.
				$consumer_att = isset( $atts['consumer_check'] ) ? sanitize_key( (string) $atts['consumer_check'] ) : '';

				if ( 'yes' === $consumer_att ) {
					$show_consumer = true;
				} elseif ( 'no' === $consumer_att ) {
					$show_consumer = false;
				} else {
					$show_consumer = ( 'yes' === get_option( 'r54b_consumer_check_enabled', 'no' ) );
				}

				$show_consumer = (bool) apply_filters( 'r54b_show_consumer_check', $show_consumer, $prefill );

				if ( $show_consumer ) :
					$consumer_text = (string) get_option( 'r54b_consumer_check_text', '' );

					if ( '' === trim( $consumer_text ) ) {
						$consumer_text = self::consumer_check_default_text();
					}
					?>
					<div class="r54b-field r54b-field--checkbox<?php echo esc_attr( self::field_error_class( 'consumer', $errors ) ); ?>">
						<label for="r54b_consumer">
							<input type="checkbox" id="r54b_consumer" name="r54b_consumer" value="1" aria-invalid="<?php echo esc_attr( self::field_aria_invalid( 'consumer', $errors ) ); ?>" required>
							<span><?php echo esc_html( $consumer_text ); ?></span>
						</label>
						<?php self::print_field_error( 'consumer', $errors, $error ); ?>
					</div>
					<?php
				endif;
				?>

				<?php
				// get_privacy_policy_url() returns '' unless the page is published, so a
				// draft Privacy Policy never becomes a link that 404s for visitors.
				$privacy_url = get_privacy_policy_url();
				?>
				<div class="r54b-field r54b-field--checkbox<?php echo esc_attr( self::field_error_class( 'privacy', $errors ) ); ?>">
					<label for="r54b_privacy">
						<input type="checkbox" id="r54b_privacy" name="r54b_privacy" value="1" aria-invalid="<?php echo esc_attr( self::field_aria_invalid( 'privacy', $errors ) ); ?>" required>
						<span>
							<?php
							if ( $privacy_url ) {
								printf(
									wp_kses(
										/* translators: %s: privacy policy URL. */
										__( 'I have read and accept the <a href="%s" target="_blank" rel="noopener nofollow">privacy policy</a>.', 'conformitico-recesso-54-bis' ),
										array(
											'a' => array(
												'href'   => array(),
												'target' => array(),
												'rel'    => array(),
											),
										)
									),
									esc_url( $privacy_url )
								);
							} else {
								esc_html_e( 'I confirm that the information provided is correct.', 'conformitico-recesso-54-bis' );
							}
							?>
						</span>
					</label>
					<?php self::print_field_error( 'privacy', $errors, $error ); ?>
				</div>

				<?php
				/**
				 * Fires inside the form, right before the submit button.
				 *
				 * Use it to render an anti-spam / captcha widget or an extra
				 * informational field: anything echoed here is posted with the form
				 * and can be rejected through the `r54b_validation_result`
				 * filter. The required legal fields above cannot be removed.
				 *
				 * @param array $prefill Current field values being rendered.
				 * @param bool  $lock    Whether order-derived fields are read-only.
				 */
				do_action( 'r54b_form_before_submit', $prefill, $lock );
				?>

				<div class="r54b-submit">
					<button type="submit" class="r54b-button"><?php esc_html_e( 'Continue', 'conformitico-recesso-54-bis' ); ?></button>
				</div>
			</form>

			<?php
			/**
			 * Fires inside the withdrawal-form wrapper, right after the form.
			 *
			 * Used by the Annex I.B module to render the collapsible model
			 * withdrawal form. Hook with a higher priority to inject content
			 * below the form without coupling either module to the other.
			 */
			do_action( 'r54b_after_form' );

			self::render_frontend_credit();
			?>
		</div>
		<?php
	}

	/**
	 * Render the optional, opt-in "by Conformitico" front-end credit.
	 *
	 * Off by default (WordPress.org guideline 10: front-end credits must be
	 * opt-in and never required to function). Shows a discreet link only when the
	 * shop owner has enabled it in the settings.
	 */
	public static function render_frontend_credit() {

		if ( 'yes' !== get_option( 'r54b_frontend_credit_enabled', 'no' ) ) {
			return;
		}

		// No rel="nofollow": the credit is an opt-in, editorial mention.
		printf(
			'<p class="r54b-credit"><a href="%1$s" target="_blank" rel="noopener"><img src="%2$s" width="16" height="16" alt="" class="r54b-credit__mark"> %3$s</a></p>',
			esc_url( Plugin::conformitico_url( 'services', 'credit' ) ),
			esc_url( R54B_URL . 'assets/images/brand-mark.svg' ),
			esc_html__( 'Withdrawal form by Conformitico', 'conformitico-recesso-54-bis' )
		);
	}

	/**
	 * Return the withdrawal form HTML as a string.
	 *
	 * Thin wrapper around r54b_render_form() for callers (like the
	 * shortcode) that need a return value rather than direct output.
	 *
	 * @param array $atts Optional atts. See r54b_render_form().
	 * @return string HTML markup of the form.
	 */
	public static function get_form_html( $atts = array() ) {

		ob_start();
		self::render_form( $atts );
		return ob_get_clean();
	}

	/**
	 * Render the confirmation screen (step 2).
	 *
	 * Echoes a read-only summary of the declaration plus the dedicated confirmation
	 * function required by Article 11a(3) of Directive 2011/83/EU: a button
	 * labelled only with "Confirm withdrawal". The request is registered only when
	 * this button is pressed, which prevents the unintended exercise of the right.
	 *
	 * @param string $token Single-use token identifying the pending declaration.
	 * @param array  $data  Validated declaration recovered from the transient.
	 */
	public static function render_confirmation( $token, $data ) {

		$scope_label = ( 'partial' === $data['scope'] )
			? __( 'Specific products only', 'conformitico-recesso-54-bis' )
			: __( 'Full order', 'conformitico-recesso-54-bis' );

		?>
		<div class="r54b-wrapper" id="r54b-form">

			<h2 class="r54b-confirm-title"><?php esc_html_e( 'Review and confirm your withdrawal', 'conformitico-recesso-54-bis' ); ?></h2>

			<p class="r54b-intro">
				<?php esc_html_e( 'Please review the details below. Your withdrawal will only be submitted when you press the “Confirm withdrawal” button.', 'conformitico-recesso-54-bis' ); ?>
			</p>

			<p class="r54b-legal-note">
				<?php echo esc_html( self::legal_conditions_text() ); ?>
			</p>

			<table class="r54b-summary">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Full name', 'conformitico-recesso-54-bis' ); ?></th>
						<td><?php echo esc_html( $data['name'] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Order number', 'conformitico-recesso-54-bis' ); ?></th>
						<td><?php echo esc_html( $data['order'] ); ?></td>
					</tr>
					<?php if ( ! empty( $data['date'] ) ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Order date', 'conformitico-recesso-54-bis' ); ?></th>
							<td><?php echo esc_html( $data['date'] ); ?></td>
						</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Scope of the withdrawal', 'conformitico-recesso-54-bis' ); ?></th>
						<td><?php echo esc_html( $scope_label ); ?></td>
					</tr>
					<?php if ( ! empty( $data['details'] ) ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Affected products / additional information', 'conformitico-recesso-54-bis' ); ?></th>
							<td><?php echo wp_kses( nl2br( esc_html( $data['details'] ) ), array( 'br' => array() ) ); ?></td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<p class="r54b-confirm-channel">
				<?php esc_html_e( 'You will receive the acknowledgement of receipt at this address:', 'conformitico-recesso-54-bis' ); ?>
				<strong><?php echo esc_html( $data['email'] ); ?></strong>
			</p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="r54b-form r54b-confirm-form">

				<input type="hidden" name="action" value="r54b_confirm">
				<input type="hidden" name="r54b_token" value="<?php echo esc_attr( $token ); ?>">
				<?php wp_nonce_field( 'r54b_confirm_action', 'r54b_confirm_nonce' ); ?>

				<?php self::render_item_picker( $data ); ?>

				<div class="r54b-submit r54b-confirm-actions">
					<a class="r54b-button r54b-button--secondary" href="<?php echo esc_url( add_query_arg( 'r54b_edit', $token, remove_query_arg( 'r54b_confirm' ) ) . '#r54b-form' ); ?>"><?php esc_html_e( 'Edit data', 'conformitico-recesso-54-bis' ); ?></a>
					<button type="submit" class="r54b-button"><?php esc_html_e( 'Confirm withdrawal', 'conformitico-recesso-54-bis' ); ?></button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the partial-withdrawal product picker inside the confirmation form.
	 *
	 * Shown only for a partial withdrawal of a resolved WooCommerce order that has
	 * line items. Each row is a checkbox plus a quantity input capped at the
	 * ordered quantity. With no WooCommerce, an unresolved order or a full-order
	 * withdrawal it renders nothing, leaving the free-text note as the fallback.
	 *
	 * @param array $data Validated declaration (includes the resolved order_id).
	 */
	public static function render_item_picker( $data ) {

		if ( 'partial' !== ( isset( $data['scope'] ) ? $data['scope'] : '' ) ) {
			return;
		}

		$order_id = isset( $data['order_id'] ) ? (int) $data['order_id'] : 0;

		if ( ! $order_id ) {
			return;
		}

		$items = \Conformitico\Recesso54bis\WooCommerce\Integration::get_order_line_items( $order_id );

		if ( empty( $items ) ) {
			return;
		}
		?>
		<fieldset class="r54b-item-picker">
			<legend><?php esc_html_e( 'Select the products you are withdrawing from', 'conformitico-recesso-54-bis' ); ?></legend>
			<p class="r54b-help"><?php esc_html_e( 'Tick each product and adjust the quantity if you are not returning all of it.', 'conformitico-recesso-54-bis' ); ?></p>
			<ul class="r54b-item-list">
				<?php foreach ( $items as $line ) : ?>
					<?php $iid = (int) $line['item_id']; ?>
					<li class="r54b-item">
						<label class="r54b-item__check">
							<input type="checkbox" name="r54b_items[<?php echo esc_attr( $iid ); ?>][sel]" value="1">
							<span class="r54b-item__name"><?php echo esc_html( $line['name'] ); ?></span>
						</label>
						<span class="r54b-item__qty">
							<label for="r54b_qty_<?php echo esc_attr( $iid ); ?>"><?php esc_html_e( 'Quantity', 'conformitico-recesso-54-bis' ); ?></label>
							<input type="number" id="r54b_qty_<?php echo esc_attr( $iid ); ?>" name="r54b_items[<?php echo esc_attr( $iid ); ?>][qty]" value="<?php echo esc_attr( $line['qty'] ); ?>" min="1" max="<?php echo esc_attr( $line['qty'] ); ?>" step="1" inputmode="numeric">
							<span class="r54b-item__ordered">
								<?php
								printf(
									/* translators: %d: quantity ordered. */
									esc_html__( 'of %d', 'conformitico-recesso-54-bis' ),
									(int) $line['qty']
								);
								?>
							</span>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
		</fieldset>
		<?php
	}

	/**
	 * Translate an error code into a human-readable message.
	 *
	 * @param string $code Error code.
	 * @return string Translated message.
	 */
	public static function get_error_message( $code ) {

		$messages = array(
			'nonce'   => __( 'Security check failed. Please refresh the page and try again.', 'conformitico-recesso-54-bis' ),
			'spam'    => __( 'Your request looks like spam and was rejected.', 'conformitico-recesso-54-bis' ),
			'fields'  => __( 'Please complete the fields highlighted below.', 'conformitico-recesso-54-bis' ),
			'email'   => __( 'The email address is not valid.', 'conformitico-recesso-54-bis' ),
			'order'   => __( 'We could not match this email with the order number provided.', 'conformitico-recesso-54-bis' ),
			'status'  => __( 'This order is not eligible for withdrawal because of its current order status. If you believe this is a mistake, please contact us.', 'conformitico-recesso-54-bis' ),
			'expired' => __( 'The withdrawal period for this order has passed. If you believe this is a mistake, please contact us.', 'conformitico-recesso-54-bis' ),
			'session' => __( 'Your confirmation link has expired or was already used. Please fill in the form again.', 'conformitico-recesso-54-bis' ),
			'general' => __( 'An error occurred. Please try again later.', 'conformitico-recesso-54-bis' ),
		);

		return isset( $messages[ $code ] ) ? $messages[ $code ] : $messages['general'];
	}
}
