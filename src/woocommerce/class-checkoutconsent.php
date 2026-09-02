<?php
/**
 * Double-consent checkboxes at the WooCommerce checkout.
 *
 * Implements the two checkout-time consents required to apply specific
 * exceptions to the EU right of withdrawal:
 *
 * - Type A (mandatory): Article 16(m) of Directive 2011/83/EU. Required for
 *   digital content supplied on a non-tangible medium so the consumer
 *   acknowledges losing the withdrawal right upon starting access.
 * - Type B (optional): Article 14(4)(a) of Directive 2011/83/EU. Lets the
 *   trader charge a pro-rated amount when the service starts within the
 *   14-day window at the consumer's explicit request.
 *
 * Whether each checkbox shows up at the checkout is decided per cart: the
 * module inspects each item, honours direct flags on the product and falls
 * back to category-level inheritance via the same helpers used by the
 * Article 16 exclusions module.
 *
 * All consent metadata (text snapshot, accepted/declined, timestamp, IP and
 * user agent) is persisted on the WC order through the HPOS-safe meta API so
 * the trader can later prove the consent in case of a dispute.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * The file declares its functions unconditionally and registers every WC
 * hook at require time. WooCommerce loads alphabetically after this plugin,
 * so `class_exists( 'WooCommerce' )` is not yet true on load — guarding the
 * whole file with it would skip every `add_action()` call below. The
 * individual callbacks check WC at call time when they need to.
 */

/**
 * Renders, validates and persists the checkout-time double-consent checkboxes.
 */
class CheckoutConsent {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'woocommerce_after_order_notes', array( self::class, 'checkout_render_consent_fields' ), 10 );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'checkout_validate_consents' ) );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'checkout_save_consents' ), 10, 2 );
	}

	/**
	 * Default text for the Type A consent checkbox (Art. 16(m), digital content).
	 *
	 * @return string
	 */
	public static function consent_a_default_text() {

		return __( 'I expressly request immediate access to the digital content and acknowledge that, as soon as I start accessing, viewing or downloading it, I lose the 14-day right of withdrawal under Article 16(m) of Directive 2011/83/EU (art. 59(1)(o) Legislative Decree 206/2005, Italy).', 'conformitico-recesso-54-bis' );
	}

	/**
	 * Default text for the Type B consent checkbox (Art. 14(4)(a), prorated service).
	 *
	 * @return string
	 */
	public static function consent_b_default_text() {

		return __( 'I expressly request that the service starts within the 14-day withdrawal period. I understand that if I withdraw before the period ends, I will have to pay the amount proportionate to the service already provided up to the date of my withdrawal request, under Article 14(4)(a) of Directive 2011/83/EU (art. 57(3) Legislative Decree 206/2005, Italy).', 'conformitico-recesso-54-bis' );
	}

	/**
	 * Whether a product (by ID) requires a given checkout consent type.
	 *
	 * Both consents are now derived from the canonical withdrawal status set
	 * on the product (or inherited from its categories):
	 *   - 'a' → required only when the status is 'art16m_digital'.
	 *   - 'b' → required only when the status is 'art14_4a_service'.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $type       Consent type: 'a' or 'b'.
	 * @return bool
	 */
	public static function product_requires_consent( $product_id, $type ) {

		$product_id = absint( $product_id );
		$type       = ( 'a' === $type || 'b' === $type ) ? $type : '';

		if ( ! $product_id || '' === $type || ! method_exists( '\Conformitico\Recesso54bis\Exclusions', 'get_product_withdrawal_status' ) ) {
			return false;
		}

		$status = \Conformitico\Recesso54bis\Exclusions::get_product_withdrawal_status( $product_id );

		if ( 'a' === $type ) {
			return 'art16m_digital' === $status;
		}

		return 'art14_4a_service' === $status;
	}

	/**
	 * Whether the current cart contains at least one item requiring a consent type.
	 *
	 * @param string $type Consent type: 'a' or 'b'.
	 * @return bool
	 */
	public static function cart_requires_consent( $type ) {

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {

			$product_id   = isset( $cart_item['product_id'] ) ? (int) $cart_item['product_id'] : 0;
			$variation_id = isset( $cart_item['variation_id'] ) ? (int) $cart_item['variation_id'] : 0;

			if ( self::product_requires_consent( $product_id, $type ) ) {
				return true;
			}

			if ( $variation_id && self::product_requires_consent( $variation_id, $type ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolve the configured text for a consent type, falling back to the default.
	 *
	 * @param string $type Consent type: 'a' or 'b'.
	 * @return string
	 */
	public static function get_consent_text( $type ) {

		$type = ( 'a' === $type || 'b' === $type ) ? $type : '';

		if ( '' === $type ) {
			return '';
		}

		$stored  = (string) get_option( 'r54b_consent_' . $type . '_text', '' );
		$default = ( 'a' === $type )
			? self::consent_a_default_text()
			: self::consent_b_default_text();

		return '' !== trim( $stored ) ? $stored : $default;
	}

	/**
	 * Whether a consent type is globally enabled in settings.
	 *
	 * @param string $type Consent type: 'a' or 'b'.
	 * @return bool
	 */
	public static function consent_is_enabled( $type ) {

		$type = ( 'a' === $type || 'b' === $type ) ? $type : '';

		if ( '' === $type ) {
			return false;
		}

		// Enabled by default — opt-out, not opt-in.
		$value = get_option( 'r54b_consent_' . $type . '_enabled', 'yes' );

		return 'yes' === $value;
	}

	/**
	 * Render the consent checkboxes inside the checkout form.
	 *
	 * Hooked to `woocommerce_after_order_notes`, in the customer-details column.
	 * This is deliberately NOT the order-review panel
	 * (`woocommerce_review_order_before_submit` /
	 * `woocommerce_checkout_after_terms_and_conditions`): WooCommerce re-renders
	 * that panel on every `update_order_review` AJAX call, which (a) duplicated
	 * the checkbox, because the AJAX render runs in a separate request where the
	 * static guard below cannot see the page-load render, and (b) reset the
	 * required checkbox whenever the customer changed address, shipping or
	 * payment. The customer-details column is rendered once on page load and is
	 * left untouched by that AJAX refresh, so the consent stays put and keeps its
	 * checked state.
	 *
	 * The static guard remains as a cheap safety net against a theme firing the
	 * hook more than once in the same request.
	 */
	public static function checkout_render_consent_fields() {

		static $rendered = false;

		if ( $rendered ) {
			return;
		}

		$show_a = self::consent_is_enabled( 'a' ) && self::cart_requires_consent( 'a' );
		$show_b = self::consent_is_enabled( 'b' ) && self::cart_requires_consent( 'b' );

		if ( ! $show_a && ! $show_b ) {
			return;
		}

		$rendered = true;

		$allowed_html = array(
			'a'      => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
		);

		echo '<div class="r54b-checkout-consents">';

		if ( $show_a ) {
			?>
			<p class="form-row form-row-wide validate-required r54b-checkout-consent r54b-checkout-consent--a">
				<label class="checkbox" for="r54b_consent_a">
					<input type="checkbox"
						id="r54b_consent_a"
						name="r54b_consent_a"
						value="1"
						class="input-checkbox"
						required>
					<span class="r54b-checkout-consent__text">
						<?php echo wp_kses( self::get_consent_text( 'a' ), $allowed_html ); ?>
						<span class="required" aria-hidden="true">*</span>
					</span>
				</label>
			</p>
			<?php
		}

		if ( $show_b ) {
			?>
			<p class="form-row form-row-wide r54b-checkout-consent r54b-checkout-consent--b">
				<label class="checkbox" for="r54b_consent_b">
					<input type="checkbox"
						id="r54b_consent_b"
						name="r54b_consent_b"
						value="1"
						class="input-checkbox">
					<span class="r54b-checkout-consent__text">
						<?php echo wp_kses( self::get_consent_text( 'b' ), $allowed_html ); ?>
					</span>
				</label>
			</p>
			<?php
		}

		echo '</div>';
	}

	/**
	 * Reject the checkout submission when the mandatory Type A consent is missing.
	 *
	 * Hooked to `woocommerce_after_checkout_validation` rather than the earlier
	 * `woocommerce_checkout_process`. Both fire during the classic checkout
	 * submission, but express gateways that render their own button (WooCommerce
	 * PayPal Payments and similar smart buttons) run their pre-popup form check on
	 * `woocommerce_after_checkout_validation` only; `woocommerce_checkout_process`
	 * fires later, when the order is created after the PayPal window is approved.
	 * Validating here makes the missing-consent error block the PayPal popup from
	 * opening at all, instead of letting the customer through PayPal and rejecting
	 * the order on return (the confusing flow reported with PayPal Payments). The
	 * native "Place order" button keeps working, because this hook runs on that
	 * submission too.
	 */
	public static function checkout_validate_consents() {

		if ( ! self::consent_is_enabled( 'a' ) || ! self::cart_requires_consent( 'a' ) ) {
			return;
		}

		if ( empty( $_POST['r54b_consent_a'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verifies the checkout nonce earlier on the same hook chain.

			wc_add_notice(
				esc_html__( 'You must accept the digital content consent required to apply the withdrawal-right exception under Article 16(m) of Directive 2011/83/EU.', 'conformitico-recesso-54-bis' ),
				'error'
			);
		}
	}

	/**
	 * Persist consent metadata on the WC order in an HPOS-safe way.
	 *
	 * @param WC_Order $order WooCommerce order.
	 * @param array    $data  Posted checkout data (unused).
	 */
	public static function checkout_save_consents( $order, $data ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$timestamp = gmdate( 'c' );
		$ip        = method_exists( '\Conformitico\Recesso54bis\SubmissionHandler', 'get_user_ip' ) ? \Conformitico\Recesso54bis\SubmissionHandler::get_user_ip() : '';
		$ua        = isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';

		$types = array( 'a', 'b' );

		foreach ( $types as $type ) {

			if ( ! self::consent_is_enabled( $type ) || ! self::cart_requires_consent( $type ) ) {
				continue;
			}

			$accepted = ! empty( $_POST[ 'r54b_consent_' . $type ] ) ? 'yes' : 'no'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the checkout nonce earlier in the request lifecycle.

			$order->update_meta_data( '_r54b_consent_' . $type . '_accepted', $accepted );
			$order->update_meta_data( '_r54b_consent_' . $type . '_text', self::get_consent_text( $type ) );
			$order->update_meta_data( '_r54b_consent_' . $type . '_timestamp', $timestamp );
			$order->update_meta_data( '_r54b_consent_' . $type . '_ip', $ip );
			$order->update_meta_data( '_r54b_consent_' . $type . '_ua', $ua );
		}

		$order->save();
	}
}
