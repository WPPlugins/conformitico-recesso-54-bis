<?php
/**
 * Settings page using the Settings API.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the plugin settings page, its sections, fields and sanitizers.
 */
class Settings {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'admin_menu', array( self::class, 'register_settings_page' ) );
		add_action( 'admin_init', array( self::class, 'register_settings' ) );
	}

	/**
	 * Add the settings page as a submenu of the branded "Recesso 54-bis" menu.
	 *
	 * The plugin exposes a top-level "Recesso 54-bis" menu (registered by
	 * Admin\Menu) and hangs the settings page below it. The same menu layout is
	 * used whether WooCommerce is active or not so admins always find the plugin
	 * in the same place.
	 */
	public static function register_settings_page() {

		add_submenu_page(
			'r54b-overview',
			__( 'Withdrawal settings', 'conformitico-recesso-54-bis' ),
			__( 'Settings', 'conformitico-recesso-54-bis' ),
			'manage_options',
			'r54b-settings',
			array( self::class, 'settings_page_html' )
		);
	}

	/**
	 * Register settings, sections and fields.
	 */
	public static function register_settings() {

		register_setting(
			'r54b_settings_group',
			'r54b_notify_email',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_email_list' ),
				'default'           => get_option( 'admin_email' ),
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_page_id',
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => 0,
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_grace_days',
			array(
				'type'              => 'integer',
				'sanitize_callback' => 'absint',
				'default'           => 0,
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_deadline_basis',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_deadline_basis' ),
				'default'           => 'order_date',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_allowed_statuses',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize_allowed_statuses' ),
				'default'           => array( 'processing', 'completed' ),
			)
		);

		// Public, login-less verifiable-receipt link.
		register_setting(
			'r54b_settings_group',
			'r54b_receipt_verify_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);

		add_settings_section(
			'r54b_main_section',
			__( 'Notifications & withdrawal page', 'conformitico-recesso-54-bis' ),
			array( self::class, 'settings_section_callback' ),
			'r54b-settings'
		);

		add_settings_field(
			'r54b_notify_email',
			__( 'Notification email', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_email_callback' ),
			'r54b-settings',
			'r54b_main_section'
		);

		add_settings_field(
			'r54b_page_id',
			__( 'Withdrawal page', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_page_callback' ),
			'r54b-settings',
			'r54b_main_section'
		);

		add_settings_field(
			'r54b_receipt_verify_enabled',
			__( 'Verifiable receipt link', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_receipt_verify_callback' ),
			'r54b-settings',
			'r54b_main_section'
		);

		add_settings_section(
			'r54b_eligibility_section',
			__( 'When to offer withdrawal', 'conformitico-recesso-54-bis' ),
			array( self::class, 'eligibility_section_callback' ),
			'r54b-settings'
		);

		add_settings_field(
			'r54b_allowed_statuses',
			__( 'Order statuses that can withdraw', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_allowed_statuses_callback' ),
			'r54b-settings',
			'r54b_eligibility_section'
		);

		add_settings_section(
			'r54b_deadline_section',
			__( 'Withdrawal time limit', 'conformitico-recesso-54-bis' ),
			array( self::class, 'deadline_section_callback' ),
			'r54b-settings'
		);

		add_settings_field(
			'r54b_deadline_basis',
			__( 'Start counting the 14 days from', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_deadline_basis_callback' ),
			'r54b-settings',
			'r54b_deadline_section'
		);

		add_settings_field(
			'r54b_grace_days',
			__( 'Extra days you grant', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_grace_days_callback' ),
			'r54b-settings',
			'r54b_deadline_section'
		);

		add_settings_field(
			'r54b_deadline_mode',
			__( 'What to do with late requests', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_deadline_mode_callback' ),
			'r54b-settings',
			'r54b_deadline_section'
		);

		add_settings_section(
			'r54b_exclusions_section',
			__( 'Products without a withdrawal right', 'conformitico-recesso-54-bis' ),
			array( self::class, 'exclusions_section_callback' ),
			'r54b-settings'
		);

		// Checkout consent settings (Art. 16(m) and Art. 14(4)(a)).
		register_setting(
			'r54b_settings_group',
			'r54b_consent_a_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_consent_a_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_consent_b_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_consent_b_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
				'default'           => '',
			)
		);

		// Annex I.B settings.
		register_setting(
			'r54b_settings_group',
			'r54b_annex_b_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_trader_address',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_trader_phone',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		// Excluded-product notice settings.
		register_setting(
			'r54b_settings_group',
			'r54b_excluded_notice_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_excluded_notice_title_art16m_digital',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_excluded_notice_body_art16m_digital',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_excluded_notice_title_art16l_accommodation',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_excluded_notice_body_art16l_accommodation',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_excluded_notice_title_art16cd_goods',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_excluded_notice_body_art16cd_goods',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_excluded_notice_title_art16_other',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_excluded_notice_body_art16_other',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'wp_kses_post',
				'default'           => '',
			)
		);

		// Withdrawal deadline enforcement mode (advisory by default; strict re-enables the gate).
		register_setting(
			'r54b_settings_group',
			'r54b_deadline_mode',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_deadline_mode' ),
				'default'           => 'advisory',
			)
		);

		// Trader contact email shown in the Annex I.B model form.
		register_setting(
			'r54b_settings_group',
			'r54b_trader_email',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_email',
				'default'           => '',
			)
		);

		// Email sender overrides, applied only to this plugin's own emails.
		register_setting(
			'r54b_settings_group',
			'r54b_from_name',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_text_field',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_from_email',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_email',
				'default'           => '',
			)
		);

		// Editable bodies for the status-change emails (empty falls back to default).
		register_setting(
			'r54b_settings_group',
			'r54b_status_email_body_accepted',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_status_email_body_rejected',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_status_email_body_completed',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		// Public-form intro text: toggle plus editable copy (the legal note stays fixed).
		register_setting(
			'r54b_settings_group',
			'r54b_form_intro_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_form_intro_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		// Optional B2B self-declaration checkbox on the public form (off by default).
		register_setting(
			'r54b_settings_group',
			'r54b_consumer_check_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_yes_no' ),
				'default'           => 'no',
			)
		);

		register_setting(
			'r54b_settings_group',
			'r54b_consumer_check_text',
			array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_textarea_field',
				'default'           => '',
			)
		);

		// Roles (besides administrator) allowed to view and manage requests.
		register_setting(
			'r54b_settings_group',
			'r54b_manager_roles',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize_manager_roles' ),
				'default'           => array(),
			)
		);

		// New sections (rendered after the existing General/Eligibility/Deadline/Exclusions sections).
		add_settings_section(
			'r54b_consent_section',
			__( 'Consents asked at checkout', 'conformitico-recesso-54-bis' ),
			array( self::class, 'consent_section_callback' ),
			'r54b-settings'
		);

		add_settings_field(
			'r54b_consent_a_enabled',
			__( 'Consent for digital content', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_consent_a_callback' ),
			'r54b-settings',
			'r54b_consent_section'
		);

		add_settings_field(
			'r54b_consent_b_enabled',
			__( 'Consent to start a service early', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_consent_b_callback' ),
			'r54b-settings',
			'r54b_consent_section'
		);

		add_settings_section(
			'r54b_annex_b_section',
			__( 'Standard withdrawal form (Annex I.B)', 'conformitico-recesso-54-bis' ),
			array( self::class, 'annex_b_section_callback' ),
			'r54b-settings'
		);

		add_settings_field(
			'r54b_annex_b_enabled',
			__( 'Show model form', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_annex_b_enabled_callback' ),
			'r54b-settings',
			'r54b_annex_b_section'
		);

		add_settings_field(
			'r54b_trader_address',
			__( 'Trader postal address', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_trader_address_callback' ),
			'r54b-settings',
			'r54b_annex_b_section'
		);

		add_settings_field(
			'r54b_trader_phone',
			__( 'Trader phone (optional)', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_trader_phone_callback' ),
			'r54b-settings',
			'r54b_annex_b_section'
		);

		add_settings_field(
			'r54b_trader_email',
			__( 'Trader contact email', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_trader_email_callback' ),
			'r54b-settings',
			'r54b_annex_b_section'
		);

		add_settings_section(
			'r54b_excluded_notice_section',
			__( 'On-page notice for excluded products', 'conformitico-recesso-54-bis' ),
			array( self::class, 'excluded_notice_section_callback' ),
			'r54b-settings'
		);

		add_settings_field(
			'r54b_excluded_notice_enabled',
			__( 'Show notice on excluded products', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_excluded_notice_enabled_callback' ),
			'r54b-settings',
			'r54b_excluded_notice_section'
		);

		add_settings_field(
			'r54b_excluded_notice_digital',
			__( 'Notice for digital content (Art. 16(m))', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_excluded_notice_digital_callback' ),
			'r54b-settings',
			'r54b_excluded_notice_section'
		);

		add_settings_field(
			'r54b_excluded_notice_accommodation',
			__( 'Notice for dated services (Art. 16(l))', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_excluded_notice_accommodation_callback' ),
			'r54b-settings',
			'r54b_excluded_notice_section'
		);

		add_settings_field(
			'r54b_excluded_notice_goods',
			__( 'Notice for made-to-measure or perishable goods (Art. 16(c)(d))', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_excluded_notice_goods_callback' ),
			'r54b-settings',
			'r54b_excluded_notice_section'
		);

		add_settings_field(
			'r54b_excluded_notice_other',
			__( 'Notice for sealed goods and other Article 16 exceptions', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_excluded_notice_other_callback' ),
			'r54b-settings',
			'r54b_excluded_notice_section'
		);

		// Durable-medium PDF attachment on the customer acknowledgement.
		register_setting(
			'r54b_settings_group',
			'r54b_attach_receipt_pdf',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_yes_no' ),
				'default'           => 'yes',
			)
		);

		add_settings_section(
			'r54b_emails_section',
			__( 'Emails sent to customers', 'conformitico-recesso-54-bis' ),
			array( self::class, 'emails_section_callback' ),
			'r54b-settings'
		);

		add_settings_field(
			'r54b_from_name',
			__( 'From name', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_from_name_callback' ),
			'r54b-settings',
			'r54b_emails_section'
		);

		add_settings_field(
			'r54b_from_email',
			__( 'From address', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_from_email_callback' ),
			'r54b-settings',
			'r54b_emails_section'
		);

		add_settings_field(
			'r54b_attach_receipt_pdf',
			__( 'Attach PDF receipt', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_attach_receipt_pdf_callback' ),
			'r54b-settings',
			'r54b_emails_section'
		);

		add_settings_field(
			'r54b_status_email_body_accepted',
			__( 'Accepted email text', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_status_email_accepted_callback' ),
			'r54b-settings',
			'r54b_emails_section'
		);

		add_settings_field(
			'r54b_status_email_body_rejected',
			__( 'Rejected email text', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_status_email_rejected_callback' ),
			'r54b-settings',
			'r54b_emails_section'
		);

		add_settings_field(
			'r54b_status_email_body_completed',
			__( 'Completed email text', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_status_email_completed_callback' ),
			'r54b-settings',
			'r54b_emails_section'
		);

		// Optional accent colour of the public form (empty = follow the theme).
		register_setting(
			'r54b_settings_group',
			'r54b_accent_color',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_accent_color' ),
				'default'           => '',
			)
		);

		// Optional front-end "by Conformitico" credit (off by default).
		register_setting(
			'r54b_settings_group',
			'r54b_frontend_credit_enabled',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( self::class, 'sanitize_yes_no' ),
				'default'           => 'no',
			)
		);

		add_settings_section(
			'r54b_form_section',
			__( 'The form your customers fill in', 'conformitico-recesso-54-bis' ),
			array( self::class, 'form_section_callback' ),
			'r54b-settings'
		);

		add_settings_field(
			'r54b_form_intro_text',
			__( 'Intro text', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_form_intro_callback' ),
			'r54b-settings',
			'r54b_form_section'
		);

		add_settings_field(
			'r54b_consumer_check_enabled',
			__( 'Consumer self-declaration', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_consumer_check_callback' ),
			'r54b-settings',
			'r54b_form_section'
		);

		add_settings_field(
			'r54b_accent_color',
			__( 'Accent colour', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_accent_color_callback' ),
			'r54b-settings',
			'r54b_form_section'
		);

		add_settings_field(
			'r54b_frontend_credit_enabled',
			__( 'Conformitico credit', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_frontend_credit_callback' ),
			'r54b-settings',
			'r54b_form_section'
		);

		add_settings_section(
			'r54b_permissions_section',
			__( 'Who can manage requests', 'conformitico-recesso-54-bis' ),
			array( self::class, 'permissions_section_callback' ),
			'r54b-settings'
		);

		add_settings_field(
			'r54b_manager_roles',
			__( 'Roles allowed to see requests', 'conformitico-recesso-54-bis' ),
			array( self::class, 'field_manager_roles_callback' ),
			'r54b-settings',
			'r54b_permissions_section'
		);

		add_settings_section(
			'r54b_link_visibility_section',
			__( 'Linking the withdrawal page', 'conformitico-recesso-54-bis' ),
			array( self::class, 'link_visibility_section_callback' ),
			'r54b-settings'
		);
	}

	/**
	 * Sanitize an option that only accepts the literal values "yes" or "no".
	 *
	 * @param mixed $value Submitted value.
	 * @return string Either 'yes' or 'no'.
	 */
	public static function sanitize_yes_no( $value ) {

		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * Sanitize the accent colour: a valid hex colour, or an empty string.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_accent_color( $value ) {

		$color = sanitize_hex_color( (string) $value );

		return $color ? $color : '';
	}

	/**
	 * Sanitize a comma-separated list of notification emails.
	 *
	 * Splits on commas, validates each address with is_email() and drops the
	 * invalid ones, so a typo in one address never discards the rest. Returns the
	 * cleaned addresses joined back with ", " (de-duplicated, case-insensitively);
	 * an empty result lets the notification fall back to the site admin email.
	 *
	 * @param mixed $value Submitted value (one address or a comma-separated list).
	 * @return string Comma-separated list of valid emails, possibly empty.
	 */
	public static function sanitize_email_list( $value ) {

		$emails = array();

		foreach ( explode( ',', (string) $value ) as $candidate ) {

			$candidate = sanitize_email( trim( $candidate ) );

			if ( '' !== $candidate && is_email( $candidate ) ) {
				$emails[ strtolower( $candidate ) ] = $candidate;
			}
		}

		return implode( ', ', $emails );
	}

	/**
	 * Sanitize the manager-roles option to a list of valid, non-administrator roles.
	 *
	 * The administrator is always granted in code and is never stored here, so it
	 * can never be unticked and locked out.
	 *
	 * @param mixed $value Submitted value.
	 * @return array<int, string>
	 */
	public static function sanitize_manager_roles( $value ) {

		$value = is_array( $value ) ? $value : array();
		$roles = function_exists( 'wp_roles' ) ? wp_roles()->roles : array();
		$valid = array();

		foreach ( $value as $slug ) {

			$slug = sanitize_key( (string) $slug );

			if ( '' === $slug || 'administrator' === $slug ) {
				continue;
			}

			if ( isset( $roles[ $slug ] ) ) {
				$valid[ $slug ] = $slug;
			}
		}

		return array_values( $valid );
	}

	/**
	 * Section description.
	 */
	public static function settings_section_callback() {

		echo '<p>' . esc_html__( 'Configure where notifications are sent and which page hosts the withdrawal form.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Email field callback.
	 */
	public static function field_email_callback() {

		$value = get_option( 'r54b_notify_email', get_option( 'admin_email' ) );

		printf(
			'<input type="email" name="r54b_notify_email" value="%s" class="regular-text" multiple>',
			esc_attr( $value )
		);

		echo '<p class="description">' . wp_kses( __( '<strong>Recommended.</strong> Receives a notification for each withdrawal request. Use commas for multiple addresses. Defaults to the site admin email.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * Page selector field callback.
	 */
	public static function field_page_callback() {

		$selected = (int) get_option( 'r54b_page_id', 0 );

		echo wp_kses(
			wp_dropdown_pages(
				array(
					'name'              => 'r54b_page_id',
					'show_option_none'  => __( '— Select a page —', 'conformitico-recesso-54-bis' ),
					'option_none_value' => '0',
					'selected'          => $selected,
					'echo'              => 0,
				)
			),
			array(
				'select' => array(
					'name'  => true,
					'id'    => true,
					'class' => true,
				),
				'option' => array(
					'class'    => true,
					'value'    => true,
					'selected' => true,
				),
			)
		);

		echo '<p class="description">' . wp_kses(
			__( '<strong>Mandatory.</strong> Page hosting the withdrawal form via the <code>[r54b_form]</code> shortcode. Created automatically on activation.', 'conformitico-recesso-54-bis' ),
			array(
				'strong' => array(),
				'code'   => array(),
			)
		) . '</p>';
	}

	/**
	 * Eligibility section description.
	 */
	public static function eligibility_section_callback() {

		echo '<p>' . esc_html__( 'Order statuses that trigger the withdrawal button and email notice, in both the "My Account" page and transactional emails. Unchecking every status disables the prompt without disabling the plugin.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Sanitize the allowed statuses option.
	 *
	 * Accepts both prefixed (`wc-processing`) and unprefixed (`processing`) keys
	 * and stores the unprefixed form, aligned with `WC_Order::get_status()`.
	 *
	 * @param mixed $value Submitted value.
	 * @return array<int, string>
	 */
	public static function sanitize_allowed_statuses( $value ) {

		if ( ! is_array( $value ) ) {
			return array();
		}

		$valid_keys = function_exists( 'wc_get_order_statuses' )
			? array_map(
				static function ( $key ) {
					return 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;
				},
				array_keys( wc_get_order_statuses() )
			)
			: array();

		$normalized = array();

		foreach ( $value as $candidate ) {

			$candidate = sanitize_key( (string) $candidate );

			if ( 0 === strpos( $candidate, 'wc-' ) ) {
				$candidate = substr( $candidate, 3 );
			}

			if ( '' === $candidate ) {
				continue;
			}

			if ( ! empty( $valid_keys ) && ! in_array( $candidate, $valid_keys, true ) ) {
				continue;
			}

			$normalized[ $candidate ] = $candidate;
		}

		return array_values( $normalized );
	}

	/**
	 * Allowed statuses checkbox list callback.
	 */
	public static function field_allowed_statuses_callback() {

		if ( ! function_exists( 'wc_get_order_statuses' ) ) {
			echo '<p class="description">' . esc_html__( 'WooCommerce is not active, so there are no order statuses to choose from.', 'conformitico-recesso-54-bis' ) . '</p>';
			return;
		}

		$statuses = wc_get_order_statuses();
		$selected = (array) get_option( 'r54b_allowed_statuses', array( 'processing', 'completed' ) );

		echo '<fieldset>';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Order statuses eligible for withdrawal', 'conformitico-recesso-54-bis' ) . '</legend>';

		foreach ( $statuses as $key => $label ) {

			$slug = 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;

			printf(
				'<label style="display:block; margin-bottom:4px;"><input type="checkbox" name="r54b_allowed_statuses[]" value="%1$s" %2$s> %3$s (<code>%1$s</code>)</label>',
				esc_attr( $slug ),
				checked( in_array( $slug, $selected, true ), true, false ),
				esc_html( $label )
			);
		}

		echo '</fieldset>';

		echo '<p class="description">' . wp_kses( __( '<strong>Recommended.</strong> Defaults to Processing and Completed. Plugins that register additional statuses (e.g. shipping plugins) appear here automatically.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * Deadline section description.
	 */
	public static function deadline_section_callback() {

		echo '<p>' . esc_html__( 'Directive 2011/83/EU sets a 14-day withdrawal period. Since it legally runs from delivery (which the shop cannot detect automatically), late-looking requests are flagged for manual review instead of blocked. These settings tune that calculation.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Sanitize the deadline basis option to one of the allowed values.
	 *
	 * @param mixed $value Submitted value.
	 * @return string Allowed key, falling back to 'order_date'.
	 */
	public static function sanitize_deadline_basis( $value ) {

		$value   = sanitize_key( (string) $value );
		$allowed = array( 'order_date', 'completion_date' );

		return in_array( $value, $allowed, true ) ? $value : 'order_date';
	}

	/**
	 * Sanitize the deadline enforcement mode.
	 *
	 * @param mixed $value Submitted value.
	 * @return string Either 'advisory' (default) or 'strict'.
	 */
	public static function sanitize_deadline_mode( $value ) {

		return 'strict' === $value ? 'strict' : 'advisory';
	}

	/**
	 * Deadline basis selector callback.
	 */
	public static function field_deadline_basis_callback() {

		$value = get_option( 'r54b_deadline_basis', 'order_date' );

		$options = array(
			'order_date'      => __( 'Order date (when the customer placed the order)', 'conformitico-recesso-54-bis' ),
			'completion_date' => __( 'Completion date (when the WooCommerce order was marked as completed)', 'conformitico-recesso-54-bis' ),
		);

		echo '<select name="r54b_deadline_basis" id="r54b_deadline_basis">';
		foreach ( $options as $key => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $key ),
				selected( $value, $key, false ),
				esc_html( $label )
			);
		}
		echo '</select>';

		echo '<p class="description">' . wp_kses( __( '<strong>Recommended.</strong> Date used to compute the advisory deadline flag. Falls back to the order date if the order is not yet completed.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * Grace days numeric field callback.
	 */
	public static function field_grace_days_callback() {

		$value = (int) get_option( 'r54b_grace_days', 0 );

		printf(
			'<input type="number" name="r54b_grace_days" id="r54b_grace_days" value="%d" min="0" max="365" step="1" class="small-text"> %s',
			(int) $value,
			esc_html__( 'days', 'conformitico-recesso-54-bis' )
		);

		echo '<p class="description">' . wp_kses( __( '<strong>Optional.</strong> Extra days added to the 14-day minimum when computing the deadline flag, useful if you offer a longer return window.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * Deadline enforcement mode selector callback.
	 */
	public static function field_deadline_mode_callback() {

		$value = get_option( 'r54b_deadline_mode', 'advisory' );

		$options = array(
			'advisory' => __( 'Advisory — never block, only flag late requests for manual review', 'conformitico-recesso-54-bis' ),
			'strict'   => __( 'Strict — hide the button and reject requests past the deadline plus grace days', 'conformitico-recesso-54-bis' ),
		);

		echo '<select name="r54b_deadline_mode" id="r54b_deadline_mode">';
		foreach ( $options as $key => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $key ),
				selected( $value, $key, false ),
				esc_html( $label )
			);
		}
		echo '</select>';

		echo '<p class="description">' . wp_kses( __( '<strong>Recommended: Advisory.</strong> Since the legal period runs from delivery, strict mode risks turning away consumers still within their real window. Use it only if the order or completion date reliably tracks delivery.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * Article 16 exclusions section — informational block.
	 *
	 * Article 16 of EU Directive 2011/83 lets traders exempt certain goods or
	 * services from the right of withdrawal. Since 1.5.0, that flag is set per
	 * product (and inherited from product categories) via the "Withdrawal
	 * status" dropdown — no longer from a global list in this settings page.
	 * The two buttons below are short-cuts to those two screens; we never
	 * managed exclusions in two places at the same time on purpose, so this
	 * section is intentionally informational only.
	 *
	 * Existing values from the pre-1.5.0 chip picker are migrated to the new
	 * per-category term meta by `\Conformitico\Recesso54bis\Exclusions::migrate_excluded_categories_option()`,
	 * so upgrading does not lose any configuration.
	 */
	public static function exclusions_section_callback() {

		echo '<p>' . esc_html__( 'Article 16 of Directive 2011/83/EU exempts categories such as custom-made goods, perishables, opened sealed digital content and hygiene-sealed items. Orders containing excluded items are flagged for manual review, not auto-rejected, since a partial withdrawal on the rest of the order can still be valid.', 'conformitico-recesso-54-bis' ) . '</p>';

		echo '<p>' . wp_kses(
			__( 'Each product (and category) has its own <strong>Withdrawal status</strong> dropdown, controlling both the Article 16 exclusion and the matching checkout consent in one place. Set it on a category to apply it to every product underneath, or override it per product.', 'conformitico-recesso-54-bis' ),
			array( 'strong' => array() )
		) . '</p>';

		if ( ! class_exists( 'WooCommerce' ) ) {

			echo '<p class="description">' . esc_html__( 'WooCommerce is not active, so there are no product categories or products to configure yet.', 'conformitico-recesso-54-bis' ) . '</p>';

			return;
		}

		$categories_url = admin_url( 'edit-tags.php?taxonomy=product_cat&post_type=product' );
		$products_url   = admin_url( 'edit.php?post_type=product' );
		?>
		<p>
			<a href="<?php echo esc_url( $categories_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary">
				<?php esc_html_e( 'Open product categories', 'conformitico-recesso-54-bis' ); ?>
				<span class="dashicons dashicons-external" aria-hidden="true" style="font-size:14px;line-height:1.4;vertical-align:middle;margin-left:4px;"></span>
			</a>
			<a href="<?php echo esc_url( $products_url ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary">
				<?php esc_html_e( 'Open products list', 'conformitico-recesso-54-bis' ); ?>
				<span class="dashicons dashicons-external" aria-hidden="true" style="font-size:14px;line-height:1.4;vertical-align:middle;margin-left:4px;"></span>
			</a>
		</p>
		<p class="description">
			<?php esc_html_e( 'Edit a category or product, pick the right "Withdrawal status" and save. Categories from earlier plugin versions were migrated automatically.', 'conformitico-recesso-54-bis' ); ?>
		</p>
		<?php
	}

	/**
	 * Checkout consent section description.
	 */
	public static function consent_section_callback() {

		echo '<p>' . esc_html__( 'These checkboxes record, at checkout, the customer’s express consent needed to apply an Article 16 exception to the right of withdrawal. Here you only switch each checkbox on or off and choose its wording.', 'conformitico-recesso-54-bis' ) . '</p>';

		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		$link_kses = array(
			'a' => array(
				'href'           => array(),
				'data-r54b-goto' => array(),
			),
		);

		$exclusions_link = '<a href="#r54b-tab-exclusions" data-r54b-goto="exclusions">' . esc_html__( 'Set the withdrawal status on your products', 'conformitico-recesso-54-bis' ) . '</a>';

		// A block checkout on a WooCommerce too old for conditional field rules can
		// only show the checkbox on every checkout: say so plainly.
		if ( self::checkout_uses_block() && ! \Conformitico\Recesso54bis\WooCommerce\BlockCheckoutConsent::supports_conditional_rules() ) {

			echo '<div class="notice notice-warning inline r54b-inline-notice"><p><strong>' . esc_html__( 'Your checkout shows these checkboxes to everyone.', 'conformitico-recesso-54-bis' ) . '</strong> ';
			echo esc_html__( 'Your checkout page uses the WooCommerce Checkout block, and this version of WooCommerce cannot show or hide a field depending on the cart. An enabled checkbox therefore appears on every checkout, but it is only mandatory and recorded when the cart contains a product that requires it. Update WooCommerce to show each checkbox only when it is needed.', 'conformitico-recesso-54-bis' );
			echo '</p><p>' . wp_kses( $exclusions_link, $link_kses ) . '</p></div>';
			return;
		}

		echo '<div class="notice notice-info inline r54b-inline-notice"><p><strong>' . esc_html__( 'How it works at checkout', 'conformitico-recesso-54-bis' ) . '</strong></p>';
		echo '<p>' . esc_html__( 'The two checkboxes below are not shown to everyone: each one appears only when the cart contains a product (or a category) with the matching “Withdrawal status”.', 'conformitico-recesso-54-bis' ) . '</p>';
		echo '<ul class="r54b-inline-notice__list">';
		echo '<li><strong>' . esc_html__( 'Consent for digital content', 'conformitico-recesso-54-bis' ) . '</strong> — ' . esc_html__( 'products with the status “Digital content”. Mandatory: without the tick the order cannot be placed.', 'conformitico-recesso-54-bis' ) . '</li>';
		echo '<li><strong>' . esc_html__( 'Consent to start a service early', 'conformitico-recesso-54-bis' ) . '</strong> — ' . esc_html__( 'products with the status “Service started early”. Optional: it only records the customer’s request.', 'conformitico-recesso-54-bis' ) . '</li>';
		echo '</ul>';
		echo '<p>' . esc_html__( 'Works with both the classic and the block checkout.', 'conformitico-recesso-54-bis' ) . '</p>';
		echo '<p>' . wp_kses( $exclusions_link, $link_kses ) . '</p></div>';
	}

	/**
	 * Detect whether the configured WooCommerce checkout page uses the block.
	 *
	 * @return bool
	 */
	public static function checkout_uses_block() {

		if ( ! function_exists( 'wc_get_page_id' ) || ! function_exists( 'has_block' ) ) {
			return false;
		}

		$checkout_page_id = wc_get_page_id( 'checkout' );

		if ( $checkout_page_id <= 0 ) {
			return false;
		}

		$page = get_post( $checkout_page_id );

		if ( ! $page ) {
			return false;
		}

		return has_block( 'woocommerce/checkout', $page );
	}

	/**
	 * Type A consent field callback (mandatory, digital content).
	 */
	public static function field_consent_a_callback() {

		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<p class="description">' . esc_html__( 'WooCommerce is not active, so checkout consents cannot be injected.', 'conformitico-recesso-54-bis' ) . '</p>';
			return;
		}

		$enabled = get_option( 'r54b_consent_a_enabled', 'yes' );
		$text    = (string) get_option( 'r54b_consent_a_text', '' );

		if ( '' === trim( $text ) && method_exists( \Conformitico\Recesso54bis\WooCommerce\CheckoutConsent::class, 'consent_a_default_text' ) ) {
			$text = \Conformitico\Recesso54bis\WooCommerce\CheckoutConsent::consent_a_default_text();
		}

		?>
		<fieldset>
			<label>
				<input type="checkbox" name="r54b_consent_a_enabled" value="yes" <?php checked( 'yes', $enabled ); ?>>
				<?php esc_html_e( 'Enable globally', 'conformitico-recesso-54-bis' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Turning this on is not enough: the checkbox only appears at checkout when the cart contains a product or category whose “Withdrawal status” is Digital content.', 'conformitico-recesso-54-bis' ); ?>
			</p>
			<p class="description">
				<?php
				echo wp_kses(
					__( '<strong>This is the consent that lets you apply the Article 16(m) exception of Directive 2011/83/EU</strong> for digital content (courses, downloads, software, eBooks, memberships): the customer requests immediate access and accepts losing the 14-day right of withdrawal. Without it, the customer keeps that right even after accessing the content. <strong>Mandatory if you sell this kind of product</strong>; otherwise optional, consult a lawyer if unsure.', 'conformitico-recesso-54-bis' ),
					array( 'strong' => array() )
				);
				?>
				<a href="<?php echo esc_url( \Conformitico\Recesso54bis\Plugin::conformitico_url( 'landing', 'consent-a' ) ); ?>" target="_blank" rel="noopener">
					<?php esc_html_e( 'Not sure? Have Conformitico review your texts.', 'conformitico-recesso-54-bis' ); ?>
				</a>
			</p>
			<p>
				<label for="r54b_consent_a_text"><strong><?php esc_html_e( 'Checkbox text shown at checkout', 'conformitico-recesso-54-bis' ); ?></strong></label>
				<textarea name="r54b_consent_a_text" id="r54b_consent_a_text" rows="3" class="large-text"><?php echo esc_textarea( $text ); ?></textarea>
			</p>
			<p class="description">
				<?php esc_html_e( 'Leave empty to fall back to the bundled default. Basic HTML allowed: links, strong, em.', 'conformitico-recesso-54-bis' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Type B consent field callback (optional, service started early).
	 */
	public static function field_consent_b_callback() {

		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<p class="description">' . esc_html__( 'WooCommerce is not active, so checkout consents cannot be injected.', 'conformitico-recesso-54-bis' ) . '</p>';
			return;
		}

		$enabled = get_option( 'r54b_consent_b_enabled', 'yes' );
		$text    = (string) get_option( 'r54b_consent_b_text', '' );

		if ( '' === trim( $text ) && method_exists( \Conformitico\Recesso54bis\WooCommerce\CheckoutConsent::class, 'consent_b_default_text' ) ) {
			$text = \Conformitico\Recesso54bis\WooCommerce\CheckoutConsent::consent_b_default_text();
		}

		?>
		<fieldset>
			<label>
				<input type="checkbox" name="r54b_consent_b_enabled" value="yes" <?php checked( 'yes', $enabled ); ?>>
				<?php esc_html_e( 'Enable globally', 'conformitico-recesso-54-bis' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Turning this on is not enough: the checkbox only appears at checkout when the cart contains a product or category whose “Withdrawal status” is Service started early.', 'conformitico-recesso-54-bis' ); ?>
			</p>
			<p class="description">
				<?php
				echo wp_kses(
					__( '<strong>Optional.</strong> For services that start within the 14-day withdrawal period (maintenance, consultancy, SaaS, subscriptions), under Article 14(4)(a) of Directive 2011/83/EU. If the customer accepts it and later withdraws early, you may charge a pro-rated amount for the work already done; if not accepted, an early withdrawal requires a full refund.', 'conformitico-recesso-54-bis' ),
					array( 'strong' => array() )
				);
				?>
			</p>
			<p>
				<label for="r54b_consent_b_text"><strong><?php esc_html_e( 'Checkbox text shown at checkout', 'conformitico-recesso-54-bis' ); ?></strong></label>
				<textarea name="r54b_consent_b_text" id="r54b_consent_b_text" rows="3" class="large-text"><?php echo esc_textarea( $text ); ?></textarea>
			</p>
			<p class="description">
				<?php esc_html_e( 'Leave empty to fall back to the bundled default. Basic HTML allowed: links, strong, em.', 'conformitico-recesso-54-bis' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Annex I.B section description.
	 */
	public static function annex_b_section_callback() {

		echo '<p>' . esc_html__( 'Annex I.B of Directive 2011/83/EU defines a standard model withdrawal form. Providing it is a pre-contractual obligation under Art. 6(1)(h), which the online function from Directive 2023/2673 complements but does not replace. Enable it to show the model below the public form, with a printable view.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Annex I.B enabled field callback.
	 */
	public static function field_annex_b_enabled_callback() {

		$enabled = get_option( 'r54b_annex_b_enabled', 'yes' );

		?>
		<label>
			<input type="checkbox" name="r54b_annex_b_enabled" value="yes" <?php checked( 'yes', $enabled ); ?>>
			<?php esc_html_e( 'Display the model form below the public withdrawal form', 'conformitico-recesso-54-bis' ); ?>
		</label>
		<p class="description">
			<?php
			echo wp_kses(
				__( '<strong>Recommended.</strong> Required under Art. 6(1)(h) of Directive 2011/83/EU. Generated automatically from the shop name, address and notification email.', 'conformitico-recesso-54-bis' ),
				array( 'strong' => array() )
			);
			?>
		</p>
		<?php
	}

	/**
	 * Trader postal address field callback.
	 *
	 * Free-text address shown in the Annex I.B model form as the destination the
	 * consumer sends the withdrawal to. When empty, the model falls back to the
	 * WooCommerce store address (if WooCommerce is active); on non-WooCommerce
	 * sites there is no fallback, so this field is the only way to provide the
	 * address that Annex I.B requires.
	 */
	public static function field_trader_address_callback() {

		$value = (string) get_option( 'r54b_trader_address', '' );

		printf(
			'<textarea name="r54b_trader_address" id="r54b_trader_address" rows="4" class="large-text" placeholder="%1$s">%2$s</textarea>',
			esc_attr__( 'Acme Ltd., 123 Example Street, 28001 Madrid, Spain', 'conformitico-recesso-54-bis' ),
			esc_textarea( $value )
		);

		if ( class_exists( 'WooCommerce' ) ) {
			echo '<p class="description">' . wp_kses( __( '<strong>Recommended.</strong> Address the consumer sends the withdrawal to, shown in the Annex I.B form. Leave empty to use your WooCommerce store address, or override it (e.g. a dedicated returns address).', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
		} else {
			echo '<p class="description">' . wp_kses( __( '<strong>Required for the model form.</strong> Address the consumer sends the withdrawal to, as required by Annex I.B of Directive 2011/83/EU. Without WooCommerce there is no store address to fall back on: enter it here, or the form shows a placeholder instead.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
		}
	}

	/**
	 * Trader phone field callback.
	 */
	public static function field_trader_phone_callback() {

		$value = (string) get_option( 'r54b_trader_phone', '' );

		printf(
			'<input type="text" name="r54b_trader_phone" value="%1$s" class="regular-text" placeholder="%2$s">',
			esc_attr( $value ),
			esc_attr__( '+34 600 123 456', 'conformitico-recesso-54-bis' )
		);

		echo '<p class="description">' . wp_kses( __( '<strong>Optional.</strong> Annex I.B includes a phone line in the trader address block: leave empty if you only want email contact.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * Trader contact email field callback.
	 *
	 * Dedicated contact address shown in the Annex I.B model form. Read with
	 * priority over the (possibly multi-recipient) notification email, so the
	 * public model form can point consumers to a clean contact mailbox.
	 */
	public static function field_trader_email_callback() {

		$value = (string) get_option( 'r54b_trader_email', '' );

		printf(
			'<input type="email" name="r54b_trader_email" value="%s" class="regular-text">',
			esc_attr( $value )
		);

		echo '<p class="description">' . wp_kses( __( '<strong>Optional.</strong> Contact email shown in the Annex I.B model form. Leave empty to use the first notification address above, falling back to the site admin email.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * Excluded-notice section description.
	 */
	public static function excluded_notice_section_callback() {

		echo '<p>' . esc_html__( 'Shows a visible warning on the product page when it is flagged as excluded from the right of withdrawal (directly or via category). Not legally required, but reinforces informed consent and reduces post-purchase complaints.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Excluded-notice enabled field callback.
	 */
	public static function field_excluded_notice_enabled_callback() {

		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<p class="description">' . esc_html__( 'WooCommerce is not active, so there are no product pages where the notice could be rendered.', 'conformitico-recesso-54-bis' ) . '</p>';
			return;
		}

		$enabled = get_option( 'r54b_excluded_notice_enabled', 'yes' );

		?>
		<label>
			<input type="checkbox" name="r54b_excluded_notice_enabled" value="yes" <?php checked( 'yes', $enabled ); ?>>
			<?php esc_html_e( 'Show the notice on excluded product pages', 'conformitico-recesso-54-bis' ); ?>
		</label>
		<p class="description">
			<?php
			echo wp_kses(
				__( '<strong>Recommended.</strong> Shown between price and add-to-cart on the product page when it is marked as excluded, reinforcing informed consent before purchase.', 'conformitico-recesso-54-bis' ),
				array( 'strong' => array() )
			);
			?>
		</p>
		<?php
	}

	/**
	 * Field: toggle the public verifiable-receipt link.
	 */
	public static function field_receipt_verify_callback() {

		$enabled = get_option( 'r54b_receipt_verify_enabled', 'yes' );

		?>
		<label>
			<input type="checkbox" name="r54b_receipt_verify_enabled" value="yes" <?php checked( 'yes', $enabled ); ?>>
			<?php esc_html_e( 'Include a public verification link in the acknowledgement email and PDF receipt', 'conformitico-recesso-54-bis' ); ?>
		</label>
		<p class="description">
			<?php
			echo wp_kses(
				__( '<strong>Recommended.</strong> Anyone with the link can confirm online that a receipt matches the stored, untampered record (no login required). The link is signed; it reveals only the request reference, order, submission time and hash.', 'conformitico-recesso-54-bis' ),
				array( 'strong' => array() )
			);
			?>
		</p>
		<?php
	}

	/**
	 * Field: toggle the durable-medium PDF attachment on the customer email.
	 */
	public static function field_attach_receipt_pdf_callback() {

		$enabled = get_option( 'r54b_attach_receipt_pdf', 'yes' );

		?>
		<label>
			<input type="checkbox" name="r54b_attach_receipt_pdf" value="yes" <?php checked( 'yes', $enabled ); ?>>
			<?php esc_html_e( 'Attach a PDF copy of the receipt to the acknowledgement email', 'conformitico-recesso-54-bis' ); ?>
		</label>
		<p class="description">
			<?php
			echo wp_kses(
				__( '<strong>Recommended.</strong> Gives the customer a self-contained durable-medium record of the request, including its SHA-256 verification hash. If the PDF cannot be generated, the email is still sent without it.', 'conformitico-recesso-54-bis' ),
				array( 'strong' => array() )
			);
			?>
		</p>
		<?php
	}

	/**
	 * Field: optional accent colour of the public form.
	 */
	public static function field_accent_color_callback() {

		$color = sanitize_hex_color( (string) get_option( 'r54b_accent_color', '' ) );

		?>
		<input type="text" name="r54b_accent_color" value="<?php echo esc_attr( (string) $color ); ?>" class="r54b-color-field" maxlength="7" size="9">
		<p class="description">
			<?php esc_html_e( 'Colour of the buttons and links in the public form. Leave empty to follow your theme. Pick a colour that stays readable with white text on top.', 'conformitico-recesso-54-bis' ); ?>
		</p>
		<?php
	}

	/**
	 * Field: toggle the optional front-end "by Conformitico" credit.
	 */
	public static function field_frontend_credit_callback() {

		$enabled = get_option( 'r54b_frontend_credit_enabled', 'no' );

		?>
		<label>
			<input type="checkbox" name="r54b_frontend_credit_enabled" value="yes" <?php checked( 'yes', $enabled ); ?>>
			<?php esc_html_e( 'Show a small “Withdrawal form by Conformitico” credit under the public form', 'conformitico-recesso-54-bis' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'Off by default. Optional and never required for the form to work. Turn it on to display a discreet credit link to Conformitico on the front-end form.', 'conformitico-recesso-54-bis' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the title+body editor for a given excluded-notice status.
	 *
	 * Outputs the input + textarea pair and a single description so the admin
	 * sees one cohesive editor per status (digital content, Article 16(l) dated
	 * services, Article 16(c)(d) goods, sealed goods or other Article 16
	 * exception). Reused by the status-specific callbacks below.
	 *
	 * @param string $status One of the excluded statuses (Exclusions::is_excluded_status()).
	 */
	public static function render_excluded_notice_status_editor( $status ) {

		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<p class="description">' . esc_html__( 'WooCommerce is not active, so there are no product pages where the notice could be rendered.', 'conformitico-recesso-54-bis' ) . '</p>';
			return;
		}

		if ( ! \Conformitico\Recesso54bis\Exclusions::is_excluded_status( $status ) ) {
			return;
		}

		$title_option = 'r54b_excluded_notice_title_' . $status;
		$body_option  = 'r54b_excluded_notice_body_' . $status;

		$title = (string) get_option( $title_option, '' );
		if ( '' === trim( $title ) && method_exists( \Conformitico\Recesso54bis\Exclusions::class, 'excluded_notice_title' ) ) {
			$title = \Conformitico\Recesso54bis\Exclusions::excluded_notice_title( $status );
		}

		$body = (string) get_option( $body_option, '' );
		if ( '' === trim( $body ) && method_exists( \Conformitico\Recesso54bis\Exclusions::class, 'excluded_notice_body' ) ) {
			$body = \Conformitico\Recesso54bis\Exclusions::excluded_notice_body( $status );
		}
		?>
		<p>
			<label for="<?php echo esc_attr( $title_option ); ?>"><strong><?php esc_html_e( 'Title', 'conformitico-recesso-54-bis' ); ?></strong></label>
			<br>
			<input type="text" name="<?php echo esc_attr( $title_option ); ?>" id="<?php echo esc_attr( $title_option ); ?>" value="<?php echo esc_attr( $title ); ?>" class="regular-text">
		</p>
		<p>
			<label for="<?php echo esc_attr( $body_option ); ?>"><strong><?php esc_html_e( 'Body', 'conformitico-recesso-54-bis' ); ?></strong></label>
			<br>
			<textarea name="<?php echo esc_attr( $body_option ); ?>" id="<?php echo esc_attr( $body_option ); ?>" rows="3" class="large-text"><?php echo esc_textarea( $body ); ?></textarea>
		</p>
		<p class="description">
			<?php
			echo wp_kses(
				__( '<strong>Optional.</strong> Leave empty to use the bundled default. The body supports basic HTML and the <code>{withdrawal_page_link}</code> placeholder, which links to the configured withdrawal page.', 'conformitico-recesso-54-bis' ),
				array(
					'strong' => array(),
					'code'   => array(),
				)
			);
			?>
		</p>
		<?php
	}

	/**
	 * Excluded-notice digital-content editor callback.
	 */
	public static function field_excluded_notice_digital_callback() {

		self::render_excluded_notice_status_editor( 'art16m_digital' );
	}

	/**
	 * Excluded-notice dated-services (Art. 16(l)) editor callback.
	 */
	public static function field_excluded_notice_accommodation_callback() {

		self::render_excluded_notice_status_editor( 'art16l_accommodation' );
	}

	/**
	 * Excluded-notice made-to-measure or perishable goods (Art. 16(c)(d)) editor callback.
	 */
	public static function field_excluded_notice_goods_callback() {

		self::render_excluded_notice_status_editor( 'art16cd_goods' );
	}

	/**
	 * Excluded-notice sealed goods and other Article 16 editor callback.
	 */
	public static function field_excluded_notice_other_callback() {

		self::render_excluded_notice_status_editor( 'art16_other' );
	}

	/**
	 * Withdrawal link visibility section description and how-to.
	 *
	 * Pure documentation: no fields to register — the section explains how to
	 * link the withdrawal page from the footer using the three available paths
	 * (classic menus, block-theme editor, shortcode).
	 */
	public static function link_visibility_section_callback() {

		echo '<p>' . esc_html__( 'Article 11a of Directive 2023/2673 requires the withdrawal function to stay clearly identifiable and accessible throughout the withdrawal period, typically a permanent footer link next to the privacy policy and terms of service. The plugin never injects it automatically: pick whichever route below fits your theme.', 'conformitico-recesso-54-bis' ) . '</p>';

		echo '<ol class="r54b-link-howto">';

		echo '<li><strong>' . esc_html__( 'Classic themes (Appearance → Menus)', 'conformitico-recesso-54-bis' ) . '</strong><br>';
		echo esc_html__( 'Open your footer menu, add the "Right of withdrawal" page from the left column, and save.', 'conformitico-recesso-54-bis' );
		echo '</li>';

		echo '<li><strong>' . esc_html__( 'Block themes (Appearance → Editor)', 'conformitico-recesso-54-bis' ) . '</strong><br>';
		echo esc_html__( 'Open the Editor, edit the Footer template part, insert a Navigation or Page List block linked to the "Right of withdrawal" page, and save.', 'conformitico-recesso-54-bis' );
		echo '</li>';

		echo '<li><strong>' . esc_html__( 'Shortcode', 'conformitico-recesso-54-bis' ) . '</strong><br>';
		echo esc_html__( 'Use this shortcode anywhere shortcodes are accepted (widgets, classic pages, the "Shortcode" block in block themes):', 'conformitico-recesso-54-bis' );
		echo ' <code>[r54b_link]</code><br>';
		echo esc_html__( 'Optional attributes:', 'conformitico-recesso-54-bis' );
		echo ' <code>text="Withdrawal"</code>, <code>class="my-footer-link"</code>.';
		echo '</li>';

		echo '</ol>';
	}

	/**
	 * Withdrawal emails section description.
	 */
	public static function emails_section_callback() {

		echo '<p>' . esc_html__( 'Customise who the plugin emails come from and the wording of the status-change messages your customers receive. Leave a field empty to keep the current default.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * From-name field callback.
	 */
	public static function field_from_name_callback() {

		$value = (string) get_option( 'r54b_from_name', '' );

		printf(
			'<input type="text" name="r54b_from_name" value="%1$s" class="regular-text" placeholder="%2$s">',
			esc_attr( $value ),
			esc_attr( get_bloginfo( 'name' ) )
		);

		echo '<p class="description">' . wp_kses( __( '<strong>Optional.</strong> Sender name for the plugin’s emails (acknowledgement, admin notification, status updates). Leave empty to use the site default.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * From-address field callback.
	 */
	public static function field_from_email_callback() {

		$value = (string) get_option( 'r54b_from_email', '' );

		printf(
			'<input type="email" name="r54b_from_email" value="%s" class="regular-text">',
			esc_attr( $value )
		);

		echo '<p class="description">' . wp_kses( __( '<strong>Optional.</strong> Sender address for the plugin’s emails, using your own domain improves deliverability. Leave empty for the WordPress default.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * Render the editable body for a status-change email.
	 *
	 * Shows a textarea pre-filled with the current effective text (the stored
	 * override or the bundled default) so the admin can tweak the wording. An empty
	 * value falls back to the bundled default, mirroring the consent and excluded-
	 * notice editors.
	 *
	 * @param string $status One of 'accepted', 'rejected' or 'completed'.
	 */
	public static function render_status_email_body_editor( $status ) {

		$defaults = method_exists( \Conformitico\Recesso54bis\Emails::class, 'status_email_defaults' ) ? \Conformitico\Recesso54bis\Emails::status_email_defaults() : array();

		if ( ! isset( $defaults[ $status ] ) ) {
			return;
		}

		$option = 'r54b_status_email_body_' . $status;
		$text   = (string) get_option( $option, '' );

		if ( '' === trim( $text ) ) {
			$text = $defaults[ $status ];
		}

		printf(
			'<textarea name="%1$s" id="%1$s" rows="3" class="large-text">%2$s</textarea>',
			esc_attr( $option ),
			esc_textarea( $text )
		);

		echo '<p class="description">' . esc_html__( 'Leave empty to fall back to the bundled default. The order number and a sober sign-off are always appended automatically, as is any per-request comment you add when changing the status.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Accepted status email body callback.
	 */
	public static function field_status_email_accepted_callback() {

		self::render_status_email_body_editor( 'accepted' );
	}

	/**
	 * Rejected status email body callback.
	 */
	public static function field_status_email_rejected_callback() {

		self::render_status_email_body_editor( 'rejected' );
	}

	/**
	 * Completed status email body callback.
	 */
	public static function field_status_email_completed_callback() {

		self::render_status_email_body_editor( 'completed' );
	}

	/**
	 * Public form section description.
	 */
	public static function form_section_callback() {

		echo '<p>' . esc_html__( 'Fine-tune the public withdrawal form. The fixed legal note shown below the intro cannot be edited because it must stay identical across the form, the confirmation screen and the acknowledgement email.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Form intro text field callback.
	 */
	public static function field_form_intro_callback() {

		$enabled = get_option( 'r54b_form_intro_enabled', 'yes' );
		$text    = (string) get_option( 'r54b_form_intro_text', '' );

		if ( '' === trim( $text ) && method_exists( \Conformitico\Recesso54bis\Form::class, 'form_intro_default' ) ) {
			$text = \Conformitico\Recesso54bis\Form::form_intro_default();
		}

		?>
		<fieldset>
			<label>
				<input type="checkbox" name="r54b_form_intro_enabled" value="yes" <?php checked( 'yes', $enabled ); ?>>
				<?php esc_html_e( 'Show the intro paragraph above the form', 'conformitico-recesso-54-bis' ); ?>
			</label>
			<p>
				<label for="r54b_form_intro_text"><strong><?php esc_html_e( 'Intro text', 'conformitico-recesso-54-bis' ); ?></strong></label>
				<textarea name="r54b_form_intro_text" id="r54b_form_intro_text" rows="3" class="large-text"><?php echo esc_textarea( $text ); ?></textarea>
			</p>
			<p class="description">
				<?php esc_html_e( 'Untick the box to hide the intro entirely. Leave the text empty to use the bundled default. Plain text only; the fixed legal note is always shown below it.', 'conformitico-recesso-54-bis' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Consumer self-declaration (B2B) field callback.
	 */
	public static function field_consumer_check_callback() {

		$enabled = get_option( 'r54b_consumer_check_enabled', 'no' );
		$text    = (string) get_option( 'r54b_consumer_check_text', '' );

		if ( '' === trim( $text ) && method_exists( \Conformitico\Recesso54bis\Form::class, 'consumer_check_default_text' ) ) {
			$text = \Conformitico\Recesso54bis\Form::consumer_check_default_text();
		}

		?>
		<fieldset>
			<label>
				<input type="checkbox" name="r54b_consumer_check_enabled" value="yes" <?php checked( 'yes', $enabled ); ?>>
				<?php esc_html_e( 'Require a “bought as a consumer” self-declaration on the form', 'conformitico-recesso-54-bis' ); ?>
			</label>
			<p class="description">
				<?php
				echo wp_kses(
					__( '<strong>Optional, off by default.</strong> The right of withdrawal protects consumers, not B2B buyers. When enabled, the form requires a checkbox declaring the purchase was made as a consumer (a good-faith declaration, not a legal guarantee).', 'conformitico-recesso-54-bis' ),
					array( 'strong' => array() )
				);
				?>
			</p>
			<p>
				<label for="r54b_consumer_check_text"><strong><?php esc_html_e( 'Declaration text shown on the form', 'conformitico-recesso-54-bis' ); ?></strong></label>
				<textarea name="r54b_consumer_check_text" id="r54b_consumer_check_text" rows="2" class="large-text"><?php echo esc_textarea( $text ); ?></textarea>
			</p>
			<p class="description">
				<?php esc_html_e( 'Leave empty to use the bundled default. Plain text only.', 'conformitico-recesso-54-bis' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Permissions section description.
	 */
	public static function permissions_section_callback() {

		echo '<p>' . esc_html__( 'Choose which user roles, besides the administrator, can view and manage withdrawal requests. Because each request stores personal data (name, email, IP), access is scoped to the roles you select here instead of every editor on the site.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Manager roles field callback: a checkbox per editable role.
	 */
	public static function field_manager_roles_callback() {

		$selected = (array) get_option( 'r54b_manager_roles', array() );
		$roles    = function_exists( 'wp_roles' ) ? wp_roles()->roles : array();

		echo '<fieldset>';
		echo '<legend class="screen-reader-text">' . esc_html__( 'Roles allowed to manage withdrawal requests', 'conformitico-recesso-54-bis' ) . '</legend>';

		printf(
			'<label style="display:block; margin-bottom:4px;"><input type="checkbox" checked disabled> %s</label>',
			esc_html__( 'Administrator (always allowed)', 'conformitico-recesso-54-bis' )
		);

		foreach ( $roles as $slug => $role ) {

			if ( 'administrator' === $slug ) {
				continue;
			}

			$name = isset( $role['name'] ) ? translate_user_role( $role['name'] ) : $slug;

			printf(
				'<label style="display:block; margin-bottom:4px;"><input type="checkbox" name="r54b_manager_roles[]" value="%1$s" %2$s> %3$s</label>',
				esc_attr( $slug ),
				checked( in_array( $slug, $selected, true ), true, false ),
				esc_html( $name )
			);
		}

		echo '</fieldset>';

		echo '<p class="description">' . wp_kses( __( '<strong>Privacy hardening.</strong> The administrator always has access. Tick a role to let it view and manage requests; unticking it revokes access immediately. New sites start with the administrator only.', 'conformitico-recesso-54-bis' ), array( 'strong' => array() ) ) . '</p>';
	}

	/**
	 * Render the legal disclaimer block shown right before the Save button.
	 *
	 * Rendered once on the settings page (not as a WP notice) so it reads as a
	 * sober reminder rather than an alarm. Uses the section dashicon in neutral
	 * grey so it does not compete with form fields above.
	 */
	public static function render_legal_disclaimer() {

		\Conformitico\Recesso54bis\Admin\Conformitico::render_hero(
			array(
				'content'    => 'settings-disclaimer',
				'title'      => __( 'Legal note', 'conformitico-recesso-54-bis' ),
				'title_icon' => 'info-outline',
				'paragraphs' => array(
					__( 'This plugin provides technical tools to help comply with the EU right of withdrawal (Directive 2011/83/EU, as amended by Directive 2023/2673). It does not guarantee legal compliance: the correct setup depends on your business model, catalogue and jurisdiction. Consult a lawyer for your specific case.', 'conformitico-recesso-54-bis' ),
					__( 'Conformitico, the plugin’s lawyers, can review and tailor your withdrawal texts and draft your Terms & Conditions.', 'conformitico-recesso-54-bis' ),
				),
				'buttons'    => array(
					array(
						'label'   => __( 'Request a review', 'conformitico-recesso-54-bis' ),
						'context' => 'landing',
						'primary' => true,
						'icon'    => 'external',
						'content' => 'settings-disclaimer',
					),
					array(
						'label'   => __( 'Technical support', 'conformitico-recesso-54-bis' ),
						'context' => 'contact',
						'primary' => false,
						'content' => 'settings-support',
					),
				),
			)
		);
	}

	/**
	 * Tab definitions: groups the registered settings sections into tabs.
	 *
	 * @return array<string, array{label:string, sections:array<int,string>}>
	 */
	public static function get_settings_tabs() {

		return array(
			'general'     => array(
				'label'    => __( 'Getting started', 'conformitico-recesso-54-bis' ),
				'sections' => array( 'r54b_main_section' ),
			),
			'woocommerce' => array(
				'label'    => __( 'Orders & timing', 'conformitico-recesso-54-bis' ),
				'sections' => array( 'r54b_eligibility_section', 'r54b_deadline_section' ),
			),
			'consents'    => array(
				'label'    => __( 'Checkout consents', 'conformitico-recesso-54-bis' ),
				'sections' => array( 'r54b_consent_section' ),
			),
			'exclusions'  => array(
				'label'    => __( 'Excluded products', 'conformitico-recesso-54-bis' ),
				'sections' => array( 'r54b_exclusions_section', 'r54b_excluded_notice_section' ),
			),
			'form'        => array(
				'label'    => __( 'Withdrawal page & form', 'conformitico-recesso-54-bis' ),
				'sections' => array( 'r54b_form_section', 'r54b_annex_b_section', 'r54b_link_visibility_section' ),
			),
			'emails'      => array(
				'label'    => __( 'Emails', 'conformitico-recesso-54-bis' ),
				'sections' => array( 'r54b_emails_section' ),
			),
			'permissions' => array(
				'label'    => __( 'Who can manage requests', 'conformitico-recesso-54-bis' ),
				'sections' => array( 'r54b_permissions_section' ),
			),
		);
	}

	/**
	 * Render every registered section, grouped into tab panels.
	 *
	 * Mirrors do_settings_sections() but wraps each tab's sections in a panel so
	 * a small script can show one tab at a time. All fields stay inside the same
	 * form, so saving is unaffected and works even with JavaScript disabled.
	 */
	public static function render_tabbed_sections() {

		global $wp_settings_sections, $wp_settings_fields;

		$page = 'r54b-settings';
		$tabs = self::get_settings_tabs();

		echo '<div class="r54b-settings-tabs">';

		echo '<nav class="nav-tab-wrapper r54b-tabs" aria-label="' . esc_attr__( 'Settings sections', 'conformitico-recesso-54-bis' ) . '">';

		foreach ( $tabs as $key => $tab ) {
			printf(
				'<a href="#r54b-tab-%1$s" class="nav-tab" data-tab="%1$s">%2$s</a>',
				esc_attr( $key ),
				esc_html( $tab['label'] )
			);
		}

		echo '</nav>';

		foreach ( $tabs as $key => $tab ) {

			printf( '<div id="r54b-tab-%1$s" class="r54b-tab-panel" data-tab="%1$s">', esc_attr( $key ) );

			foreach ( $tab['sections'] as $section_id ) {

				if ( ! isset( $wp_settings_sections[ $page ][ $section_id ] ) ) {
					continue;
				}

				$section = $wp_settings_sections[ $page ][ $section_id ];

				if ( $section['title'] ) {
					echo '<h2>' . esc_html( $section['title'] ) . '</h2>';
				}

				if ( $section['callback'] ) {
					call_user_func( $section['callback'], $section );
				}

				if ( ! isset( $wp_settings_fields[ $page ][ $section_id ] ) ) {
					continue;
				}

				echo '<table class="form-table" role="presentation">';
				do_settings_fields( $page, $section_id );
				echo '</table>';
			}

			echo '</div>';
		}

		echo '</div>';
	}

	/**
	 * Render the settings page.
	 */
	public static function settings_page_html() {

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<?php \Conformitico\Recesso54bis\Admin\Branding::render_brandbar(); ?>
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php
			// The page is created as a draft: only show the public URL once published
			// (the page notice above already reminds the owner to publish it).
			$page_url = \Conformitico\Recesso54bis\Plugin::get_public_page_url();

			if ( '' !== $page_url ) {
				printf(
					'<p>%1$s <a href="%2$s" target="_blank" rel="noopener nofollow">%3$s</a></p>',
					esc_html__( 'Withdrawal form public URL:', 'conformitico-recesso-54-bis' ),
					esc_url( $page_url ),
					esc_html( $page_url )
				);
			}
			?>

			<form action="options.php" method="post">
				<?php
				settings_fields( 'r54b_settings_group' );
				self::render_tabbed_sections();
				self::render_legal_disclaimer();
				submit_button( __( 'Save changes', 'conformitico-recesso-54-bis' ) );
				?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'How to use this plugin', 'conformitico-recesso-54-bis' ); ?></h2>

			<p><?php esc_html_e( 'You can place the withdrawal form anywhere on your site using the following shortcode:', 'conformitico-recesso-54-bis' ); ?></p>
			<p><code>[r54b_form]</code></p>

			<?php if ( function_exists( 'wc_get_account_endpoint_url' ) ) : ?>
				<p>
					<?php
					$endpoint_url = wc_get_account_endpoint_url( 'withdrawal' );
					printf(
						/* translators: %s: WooCommerce My Account withdrawal endpoint URL. */
						esc_html__( 'WooCommerce customers can also access the form from their account at: %s', 'conformitico-recesso-54-bis' ),
						'<a href="' . esc_url( $endpoint_url ) . '" target="_blank" rel="noopener"><code>' . esc_html( $endpoint_url ) . '</code></a>'
					);
					?>
				</p>
			<?php endif; ?>

			<p>
				<?php
				esc_html_e(
					'Link the withdrawal page from your footer, next to your privacy policy and terms of service, so customers can find it within a couple of clicks from any page.',
					'conformitico-recesso-54-bis'
				);
				?>
			</p>

			<hr>

			<h2><?php esc_html_e( 'About the EU withdrawal function', 'conformitico-recesso-54-bis' ); ?></h2>
			<p>
				<?php
				echo wp_kses(
					__( 'This plugin implements the digital withdrawal function required by <a href="https://eur-lex.europa.eu/eli/dir/2023/2673/oj" target="_blank" rel="noopener">EU Directive 2023/2673</a>, applicable to all EU online retailers from June 19, 2026.', 'conformitico-recesso-54-bis' ),
					array(
						'a' => array(
							'href'   => array(),
							'target' => array(),
							'rel'    => array(),
						),
					)
				);
				?>
			</p>

		</div>
		<?php
	}
}
