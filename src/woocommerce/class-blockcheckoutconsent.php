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
 * Per-cart visibility: on WooCommerce versions that support conditional rules
 * for additional checkout fields, the plugin exposes two flags on the Store API
 * cart (`extensions.r54b.needs_consent_a|b`, computed from the products in the
 * cart) and registers each field with `hidden` / `required` rules written
 * against them. WooCommerce evaluates those rules in the browser (the checkbox
 * appears and becomes mandatory as the cart changes) and again on the server.
 * On older versions the fields cannot be conditional, so they are shown on every
 * checkout while the mandatory Type A consent is still enforced only when the
 * cart actually contains a product that triggers it.
 *
 * The server-side check in validate_fields() never depends on those rules: it
 * reads the real cart, so the legally mandatory consent cannot be skipped.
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
	 * Store API namespace of the cart flags.
	 */
	const EXTENSION_NAMESPACE = 'r54b';

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		// WooCommerce fires this after all plugins are loaded; the did_action() guard
		// covers a load order where it has already run.
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_cart_extension();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( self::class, 'register_cart_extension' ) );
		}
		add_action( 'woocommerce_init', array( self::class, 'register_fields' ) );
		add_action( 'woocommerce_blocks_validate_location_order_fields', array( self::class, 'validate_fields' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'mirror_consents_to_order' ), 10, 2 );
	}

	/**
	 * Whether this WooCommerce version supports conditional `hidden` / `required`
	 * rules (JSON Schema) on additional checkout fields.
	 *
	 * @return bool
	 */
	public static function supports_conditional_rules() {

		return class_exists( '\Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields' )
			&& method_exists( '\Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields', 'is_conditional_field' )
			&& function_exists( 'woocommerce_store_api_register_endpoint_data' );
	}

	/**
	 * Expose, on the Store API cart, whether each consent is needed by the cart.
	 *
	 * The flags are computed from the real cart with the same logic used by the
	 * classic checkout, and are what the field rules below are written against.
	 */
	public static function register_cart_extension() {

		if ( ! self::supports_conditional_rules() ) {
			return;
		}

		$endpoint = class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema' )
			? \Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema::IDENTIFIER
			: 'cart';

		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => $endpoint,
				'namespace'       => self::EXTENSION_NAMESPACE,
				'data_callback'   => array( self::class, 'get_cart_extension_data' ),
				'schema_callback' => array( self::class, 'get_cart_extension_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Cart flags returned by the Store API.
	 *
	 * @return array<string,bool>
	 */
	public static function get_cart_extension_data() {

		return array(
			'needs_consent_a' => CheckoutConsent::consent_is_enabled( 'a' ) && CheckoutConsent::cart_requires_consent( 'a' ),
			'needs_consent_b' => CheckoutConsent::consent_is_enabled( 'b' ) && CheckoutConsent::cart_requires_consent( 'b' ),
		);
	}

	/**
	 * Schema of the cart flags.
	 *
	 * @return array
	 */
	public static function get_cart_extension_schema() {

		return array(
			'needs_consent_a' => array(
				'description' => __( 'Whether the cart contains a product that requires the digital content consent.', 'conformitico-recesso-54-bis' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'needs_consent_b' => array(
				'description' => __( 'Whether the cart contains a product that requires the service-start consent.', 'conformitico-recesso-54-bis' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}

	/**
	 * Build a field rule that matches when a cart flag has the given value.
	 *
	 * The `required` keywords make the rule fail when the flag is missing from
	 * the cart data, so a missing flag never hides or un-requires a field by
	 * accident: JSON Schema `properties` alone would pass vacuously.
	 *
	 * @param string $type  Consent type: 'a' or 'b'.
	 * @param bool   $value Flag value to match.
	 * @return array JSON Schema rule for the checkout document object.
	 */
	private static function cart_flag_rule( $type, $value ) {

		$flag = 'needs_consent_' . $type;

		return array(
			'type'       => 'object',
			'required'   => array( 'cart' ),
			'properties' => array(
				'cart' => array(
					'type'       => 'object',
					'required'   => array( 'extensions' ),
					'properties' => array(
						'extensions' => array(
							'type'       => 'object',
							'required'   => array( self::EXTENSION_NAMESPACE ),
							'properties' => array(
								self::EXTENSION_NAMESPACE => array(
									'type'       => 'object',
									'required'   => array( $flag ),
									'properties' => array(
										$flag => array( 'const' => (bool) $value ),
									),
								),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Register the consent checkboxes as additional checkout fields.
	 *
	 * With conditional-rule support the checkbox is hidden unless the cart needs
	 * it, and the Type A consent is required whenever it is shown. Type B is
	 * optional by law (it only records the customer's request), so it stays
	 * optional and is labelled as such explicitly.
	 */
	public static function register_fields() {

		// The Store API registration helper is a single-field call
		// (`woocommerce_register_additional_checkout_field`) and throws on a bad
		// definition, so each call is guarded individually.
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		$conditional = self::supports_conditional_rules();

		foreach ( array( 'a', 'b' ) as $type ) {

			if ( ! CheckoutConsent::consent_is_enabled( $type ) ) {
				continue;
			}

			$label = wp_strip_all_tags( CheckoutConsent::get_consent_text( $type ) );

			$field = array(
				'id'            => self::FIELD_IDS[ $type ],
				'label'         => $label,
				'location'      => 'order',
				'type'          => 'checkbox',
				'required'      => false,
				// WooCommerce shows "optionalLabel" for non-required fields. The
				// mandatory consent must never read as "(optional)".
				'optionalLabel' => $label,
			);

			if ( 'b' === $type ) {
				$field['optionalLabel'] = sprintf(
					/* translators: %s: consent text shown next to the checkbox. */
					__( '%s (optional)', 'conformitico-recesso-54-bis' ),
					$label
				);
			}

			if ( $conditional ) {

				$field['hidden'] = self::cart_flag_rule( $type, false );

				if ( 'a' === $type ) {
					$field['required']      = self::cart_flag_rule( $type, true );
					$field['error_message'] = __( 'You must accept the digital content consent required to apply the withdrawal-right exception under Article 16(m) of Directive 2011/83/EU.', 'conformitico-recesso-54-bis' );
				}
			}

			try {
				woocommerce_register_additional_checkout_field( $field );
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
