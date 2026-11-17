<?php
/**
 * Confirm the checkout consents to the customer on a durable medium.
 *
 * Article 8(7)(b) of Directive 2011/83/EU (art. 51(7)(b) Consumer Code in
 * Italy) requires the trader to confirm, on a durable medium, the consumer's
 * prior express consent to the immediate supply of digital content and the
 * acknowledgement of losing the right of withdrawal; under Art. 16(m) that
 * confirmation is one of the conditions for the right to be lost. Storing the
 * consent on the order is the trader's proof; this service delivers the
 * confirmation to the consumer by quoting, in the customer order emails, the
 * exact wording accepted at checkout.
 *
 * The early service start request (Art. 14(4)(a), Art. 8(8)) is quoted too.
 * For distance contracts the directive asks only for an express request, not
 * for a durable-medium record, but the request is the basis of the
 * proportionate amount owed on withdrawal (Art. 14(3)), so the customer gets a
 * copy of it.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the confirmation of the accepted checkout consents to customer emails.
 */
class ConsentEmail {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		// Priority 15: before the withdrawal notice (priority 20) printed by EmailNotice.
		add_action( 'woocommerce_email_after_order_table', array( self::class, 'inject_consent_confirmation' ), 15, 4 );
	}

	/**
	 * HTML allowed in the quoted consent wording: the same tags the checkout
	 * renders, so links to terms or policies survive in HTML emails.
	 *
	 * @return array<string, array<string, array>>
	 */
	private static function allowed_html() {

		return array(
			'a'      => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
		);
	}

	/**
	 * Whether a given customer email carries the consent confirmation at all.
	 *
	 * Shared by the printer below and by EmailNotice, which relies on the
	 * confirmation actually being in the same email before it changes the
	 * withdrawal notice.
	 *
	 * @param object $order         WC_Order instance.
	 * @param bool   $sent_to_admin Whether the email is going to the admin.
	 * @param object $email         WC_Email instance.
	 * @return bool
	 */
	public static function email_carries_confirmation( $order, $sent_to_admin, $email ) {

		if ( $sent_to_admin || ! $order instanceof \WC_Order ) {
			return false;
		}

		/**
		 * Filter whether the consent confirmation is added to customer emails.
		 *
		 * @param bool      $enabled Default true.
		 * @param \WC_Order $order   The order.
		 */
		if ( ! apply_filters( 'r54b_consent_email_enabled', true, $order ) ) {
			return false;
		}

		// The order emails sent around the moment the contract is concluded and
		// the content delivered, plus the manual invoice email.
		$allowed_emails = array(
			'customer_on_hold_order',
			'customer_processing_order',
			'customer_completed_order',
			'customer_invoice',
		);

		/**
		 * Filter the WooCommerce email IDs that carry the consent confirmation.
		 *
		 * @param array $allowed_emails Default list of email IDs.
		 */
		$allowed_emails = apply_filters( 'r54b_consent_email_ids', $allowed_emails );

		$email_id = isset( $email->id ) ? $email->id : '';

		return in_array( $email_id, (array) $allowed_emails, true );
	}

	/**
	 * Whether this email confirms a given consent type to the customer.
	 *
	 * @param object $order         WC_Order instance.
	 * @param bool   $sent_to_admin Whether the email is going to the admin.
	 * @param object $email         WC_Email instance.
	 * @param string $type          Consent type: 'a' (digital content) or 'b' (service start).
	 * @return bool
	 */
	public static function email_confirms_consent( $order, $sent_to_admin, $email, $type ) {

		if ( ! self::email_carries_confirmation( $order, $sent_to_admin, $email ) ) {
			return false;
		}

		$blocks = self::get_accepted_consents( $order );

		return isset( $blocks[ $type ] );
	}

	/**
	 * Print the confirmation of the accepted consents inside WooCommerce emails.
	 *
	 * @param object $order         WC_Order instance.
	 * @param bool   $sent_to_admin Whether the email is going to the admin.
	 * @param bool   $plain_text    Whether the email is plain text.
	 * @param object $email         WC_Email instance.
	 */
	public static function inject_consent_confirmation( $order, $sent_to_admin, $plain_text, $email ) {

		if ( ! self::email_carries_confirmation( $order, $sent_to_admin, $email ) ) {
			return;
		}

		foreach ( self::get_accepted_consents( $order ) as $block ) {

			/* translators: %s: date and time the consent was given. */
			$given_on = '' !== $block['when'] ? sprintf( __( 'Given on: %s', 'conformitico-recesso-54-bis' ), $block['when'] ) : '';

			if ( $plain_text ) {
				// wp_kses() with no allowed tags instead of esc_html(): WooCommerce
				// strips unknown entities such as &#039; from plain-text emails, so
				// esc_html() would delete every apostrophe from the quoted wording.
				echo "\n\n----------\n";
				echo wp_kses( $block['title'], array() ) . "\n";
				echo wp_kses( $block['intro'], array() ) . "\n";
				echo '"' . wp_kses( $block['text_plain'], array() ) . "\"\n";
				if ( '' !== $given_on ) {
					echo wp_kses( $given_on, array() ) . "\n";
				}
				continue;
			}

			?>
			<h3><?php echo esc_html( $block['title'] ); ?></h3>
			<p><?php echo esc_html( $block['intro'] ); ?></p>
			<blockquote style="margin: 0 0 12px; padding: 8px 12px; border-left: 3px solid #cccccc;"><?php echo wp_kses( $block['text'], self::allowed_html() ); ?></blockquote>
			<?php if ( '' !== $given_on ) : ?>
				<p><?php echo esc_html( $given_on ); ?></p>
			<?php endif; ?>
			<?php
		}
	}

	/**
	 * Collect the consents accepted on an order, ready to print.
	 *
	 * Uses the snapshot stored at checkout (`_r54b_consent_{a|b}_*`), so the
	 * email quotes exactly the wording the customer accepted even if the
	 * consent text is changed in the settings later on.
	 *
	 * @param \WC_Order $order WooCommerce order.
	 * @return array<string, array<string, string>> Keyed by consent type ('a', 'b'); each block
	 *                                              has title, intro, text (limited HTML),
	 *                                              text_plain (links as "text (URL)") and when.
	 */
	public static function get_accepted_consents( $order ) {

		$labels = array(
			'a' => array(
				'title' => __( 'Your consent to the immediate supply of digital content', 'conformitico-recesso-54-bis' ),
				'intro' => __( 'At checkout you gave the following express consent:', 'conformitico-recesso-54-bis' ),
			),
			'b' => array(
				'title' => __( 'Your request for the service to start during the withdrawal period', 'conformitico-recesso-54-bis' ),
				'intro' => __( 'At checkout you made the following express request:', 'conformitico-recesso-54-bis' ),
			),
		);

		$blocks = array();

		foreach ( $labels as $type => $label ) {

			if ( 'yes' !== $order->get_meta( '_r54b_consent_' . $type . '_accepted' ) ) {
				continue;
			}

			$text       = trim( wp_kses( (string) $order->get_meta( '_r54b_consent_' . $type . '_text' ), self::allowed_html() ) );
			$text_plain = self::to_plain_text( $text );

			if ( '' === $text_plain ) {
				continue;
			}

			$blocks[ $type ] = array(
				'title'      => $label['title'],
				'intro'      => $label['intro'],
				'text'       => $text,
				'text_plain' => $text_plain,
				'when'       => self::format_timestamp( (string) $order->get_meta( '_r54b_consent_' . $type . '_timestamp' ) ),
			);
		}

		return $blocks;
	}

	/**
	 * Turn the limited consent HTML into plain text, keeping link targets.
	 *
	 * `<a href="URL">label</a>` becomes `label (URL)`, so a plain-text email
	 * still tells the customer which document the consent referred to.
	 *
	 * @param string $html Consent wording with limited HTML.
	 * @return string
	 */
	private static function to_plain_text( $html ) {

		$html = preg_replace( '#<br\s*/?>#i', ' ', $html );

		$html = preg_replace_callback(
			'#<a\s[^>]*href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( $m ) {
				$label = trim( wp_strip_all_tags( $m[3] ) );
				$url   = trim( $m[2] );

				if ( '' === $url || $label === $url ) {
					return $label;
				}

				return $label . ' (' . $url . ')';
			},
			(string) $html
		);

		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $html ) ) );
	}

	/**
	 * Format the stored ISO-8601 UTC timestamp in the site's timezone and formats.
	 *
	 * Sites set to a named timezone get its abbreviation (CET, CEST); sites set
	 * to a bare UTC offset get "UTC+01:00" instead of PHP's "GMT+0100".
	 *
	 * @param string $iso ISO-8601 timestamp.
	 * @return string Empty string when the timestamp is missing or invalid.
	 */
	private static function format_timestamp( $iso ) {

		$time = '' !== $iso ? strtotime( $iso ) : false;

		if ( ! $time ) {
			return '';
		}

		$formatted = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time );

		if ( '' !== (string) get_option( 'timezone_string' ) ) {
			return $formatted . ' ' . wp_date( 'T', $time );
		}

		return $formatted . ' UTC' . wp_timezone_string();
	}
}
