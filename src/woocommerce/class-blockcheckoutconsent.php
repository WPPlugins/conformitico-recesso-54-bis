<?php
/**
 * Checkout-time consents on the WooCommerce block (Store API) checkout.
 *
 * The classic checkout consents live in CheckoutConsent, hooked to the
 * shortcode-based checkout. The block checkout (now the WooCommerce default)
 * ignores those hooks, so this service re-exposes the same two consents through
 * the Additional Checkout Fields API and mirrors the captured values onto the
 * identical `_r54b_consent_*` order meta, so the admin display and any reporting
 * keep working unchanged.
 *
 * Known limitation: the Additional Checkout Fields API has no per-cart
 * conditional visibility. A registered field is shown on every block checkout
 * for which its consent type is globally enabled. We therefore only *enforce*
 * the mandatory Type A consent (and only mirror meaningful meta) when the cart
 * actually contains a product that triggers it. Merchants who never sell the
 * relevant goods can disable the consent type in settings.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers, validates and mirrors the block-checkout consent fields.
 */
class BlockCheckoutConsent {

	/**
	 * Field IDs in the plugin namespace, keyed by consent type.
	 */
	const FIELD_IDS = array(
		'a' => 'conformitico-recesso-54-bis/consent-a',
		'b' => 'conformitico-recesso-54-bis/consent-b',
	);

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'woocommerce_init', array( self::class, 'register_fields' ) );
		add_action( 'woocommerce_blocks_validate_location_order_fields', array( self::class, 'validate_fields' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'mirror_consents_to_order' ), 10, 2 );
	}

	/**
	 * Register the consent checkboxes as additional checkout fields.
	 *
	 * Required-ness is enforced conditionally in validate_fields(), so both
	 * fields register as optional here.
	 */
	public static function register_fields() {

		// The Store API registration helper is a single-field call
		// (`woocommerce_register_additional_checkout_field`) and throws on a bad
		// definition, so each call is guarded individually.
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		foreach ( array( 'a', 'b' ) as $type ) {

			if ( ! CheckoutConsent::consent_is_enabled( $type ) ) {
				continue;
			}

			try {
				woocommerce_register_additional_checkout_field(
					array(
						'id'       => self::FIELD_IDS[ $type ],
						'label'    => wp_strip_all_tags( CheckoutConsent::get_consent_text( $type ) ),
						'location' => 'order',
						'type'     => 'checkbox',
						'required' => false,
					)
				);
			} catch ( \Exception $e ) {
				// A duplicate registration or invalid definition must not fatal the
				// request; the consent simply will not appear on the block checkout.
				unset( $e );
			}
		}
	}

	/**
	 * Enforce the mandatory Type A consent when the cart requires it.
	 *
	 * @param \WP_Error $errors Accumulating validation errors.
	 * @param array     $fields Submitted additional fields for the order location.
	 */
	public static function validate_fields( $errors, $fields ) {

		if ( ! $errors instanceof \WP_Error ) {
			return;
		}

		if ( ! CheckoutConsent::consent_is_enabled( 'a' ) || ! CheckoutConsent::cart_requires_consent( 'a' ) ) {
			return;
		}

		$field_id = self::FIELD_IDS['a'];

		if ( empty( $fields[ $field_id ] ) ) {
			$errors->add(
				'r54b_consent_a_required',
				esc_html__( 'You must accept the digital content consent required to apply the withdrawal-right exception under Article 16(m) of Directive 2011/83/EU.', 'conformitico-recesso-54-bis' )
			);
		}
	}

	/**
	 * Mirror the submitted consent values onto the classic `_r54b_consent_*` meta.
	 *
	 * @param \WC_Order        $order   Order being created from the Store API request.
	 * @param \WP_REST_Request $request Incoming checkout request.
	 */
	public static function mirror_consents_to_order( $order, $request ) {

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$additional = isset( $request['additional_fields'] ) && is_array( $request['additional_fields'] )
			? $request['additional_fields']
			: array();

		$timestamp = gmdate( 'c' );
		$ip        = \Conformitico\Recesso54bis\SubmissionHandler::get_user_ip();
		$ua        = isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
			: '';

		$saved = false;

		foreach ( array( 'a', 'b' ) as $type ) {

			if ( ! CheckoutConsent::consent_is_enabled( $type ) || ! CheckoutConsent::cart_requires_consent( $type ) ) {
				continue;
			}

			$accepted = ! empty( $additional[ self::FIELD_IDS[ $type ] ] ) ? 'yes' : 'no';

			$order->update_meta_data( '_r54b_consent_' . $type . '_accepted', $accepted );
			$order->update_meta_data( '_r54b_consent_' . $type . '_text', CheckoutConsent::get_consent_text( $type ) );
			$order->update_meta_data( '_r54b_consent_' . $type . '_timestamp', $timestamp );
			$order->update_meta_data( '_r54b_consent_' . $type . '_ip', $ip );
			$order->update_meta_data( '_r54b_consent_' . $type . '_ua', $ua );

			$saved = true;
		}

		if ( $saved ) {
			$order->save();
		}
	}
}
