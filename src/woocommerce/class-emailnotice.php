<?php
/**
 * Inject the withdrawal notice into WooCommerce transactional emails.
 *
 * The directive obliges traders to inform consumers about the existence
 * and placement of the withdrawal function. We add a short notice with
 * a link to the form in the customer-facing emails covering the period
 * during which the right of withdrawal is exercisable.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Injects the withdrawal notice into WooCommerce transactional emails.
 */
class EmailNotice {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'woocommerce_email_after_order_table', array( self::class, 'inject_email_notice' ), 20, 4 );
	}

	/**
	 * Print the withdrawal notice inside WooCommerce emails.
	 *
	 * Hooked to woocommerce_email_after_order_table for selected email types.
	 *
	 * @param object $order         WC_Order instance.
	 * @param bool   $sent_to_admin Whether the email is going to the admin.
	 * @param bool   $plain_text    Whether the email is plain text.
	 * @param object $email         WC_Email instance.
	 */
	public static function inject_email_notice( $order, $sent_to_admin, $plain_text, $email ) {

		// Never include the notice in admin emails.
		if ( $sent_to_admin ) {
			return;
		}

		// Only on customer-facing emails relevant to the withdrawal period. The
		// manual `customer_invoice` email can fire on any status, so its order is
		// validated by `r54b_should_show_withdrawal()` below.
		$allowed_emails = array(
			'customer_processing_order',
			'customer_completed_order',
			'customer_invoice',
		);

		$email_id = isset( $email->id ) ? $email->id : '';

		/**
		 * Filter the list of WooCommerce email IDs where the notice is included.
		 *
		 * @param array $allowed_emails Default list of email IDs.
		 */
		$allowed_emails = apply_filters( 'r54b_email_ids', $allowed_emails );

		if ( ! in_array( $email_id, $allowed_emails, true ) ) {
			return;
		}

		// Order-level eligibility: the configured order statuses.
		if ( ! Integration::should_show_withdrawal( $order ) ) {
			return;
		}

		// Nothing in the order can be withdrawn from unconditionally: the notice is
		// dropped, or reworded for digital content. Digital content counts only
		// when this same email confirms the customer's consent (ConsentEmail), since
		// under Art. 16(m) the confirmation is a condition for losing the right.
		$digital_confirmed = ConsentEmail::email_confirms_consent( $order, $sent_to_admin, $email, 'a' );
		$ends_on_access    = false;

		if ( \Conformitico\Recesso54bis\Exclusions::order_is_fully_excluded( $order, $digital_confirmed ) ) {

			// Only dated services or made-to-measure/perishable goods: no right at all.
			if ( ! $digital_confirmed || ! \Conformitico\Recesso54bis\Exclusions::order_has_item_status( $order, 'art16m_digital' ) ) {
				return;
			}

			// Digital content with consent: the right ends on first access, not at
			// payment, so the customer is told how long it lasts instead of nothing.
			$ends_on_access = true;
		}

		// Resolve the URL of the withdrawal page (translation-aware for multilingual sites).
		// Only published pages: the page is created as a draft, and a link to a
		// draft would send the customer to a 404.
		$page_url = \Conformitico\Recesso54bis\Plugin::get_public_page_url();

		if ( '' === $page_url ) {
			return;
		}

		// Append order_id so the form can be pre-filled. Use the displayed order
		// number when available (Sequential Order Numbers and similar plugins) so
		// the customer sees in the form the same reference shown in their receipt.
		if ( $order ) {
			$order_ref = method_exists( $order, 'get_order_number' ) ? $order->get_order_number() : $order->get_id();
			$page_url  = add_query_arg( 'order_id', $order_ref, $page_url );
		}

		if ( $ends_on_access ) {
			$message = __( 'Your right of withdrawal for the digital content ends as soon as you start accessing, viewing or downloading it, as confirmed above. Until then you can withdraw without giving any reason.', 'conformitico-recesso-54-bis' );
		} elseif ( $plain_text ) {
			$message = __( 'You have 14 days from receipt to withdraw without giving a reason. Use our online withdrawal function:', 'conformitico-recesso-54-bis' );
		} else {
			$message = __( 'You have 14 days from receipt to exercise your withdrawal right without giving any reason.', 'conformitico-recesso-54-bis' );
		}

		if ( $plain_text ) {
			// wp_kses() with no allowed tags instead of esc_html(): WooCommerce
			// strips unknown entities such as &#039; from plain-text emails, so
			// esc_html() would delete the apostrophes of translated strings.
			echo "\n\n----------\n";
			echo wp_kses( __( 'Right of withdrawal', 'conformitico-recesso-54-bis' ), array() ) . "\n";
			echo wp_kses( $message, array() ) . "\n";
			echo esc_url( $page_url ) . "\n";
			return;
		}

		?>
		<h3><?php esc_html_e( 'Right of withdrawal', 'conformitico-recesso-54-bis' ); ?></h3>
		<p><?php echo esc_html( $message ); ?></p>
		<p>
			<a href="<?php echo esc_url( $page_url ); ?>" rel="noopener nofollow" style="display: inline-block; padding: 10px 18px; background-color: #2271b1; color: #ffffff; text-decoration: none; border-radius: 4px; font-weight: 600;">
				<?php esc_html_e( 'Withdraw from contract here', 'conformitico-recesso-54-bis' ); ?>
			</a>
		</p>
		<?php
	}
}
