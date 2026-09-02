<?php
/**
 * Guided setup wizard shown on first activation.
 *
 * A small, server-rendered, multi-step wizard (no JS framework) that walks the
 * merchant through the handful of settings that matter for a working setup. It
 * writes the very same options the Settings page uses, reusing the Settings
 * sanitizers, so the two stay perfectly consistent. The page is hidden from the
 * menu but routable, skippable and resumable from the Overview checklist.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

use Conformitico\Recesso54bis\Settings;
use Conformitico\Recesso54bis\WooCommerce\CheckoutConsent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the first-run setup wizard.
 */
class SetupWizard {

	/**
	 * Hidden submenu slug.
	 */
	const SLUG = 'r54b-setup';

	/**
	 * Number of steps.
	 */
	const STEPS = 5;

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		// Register the wizard as a real submenu of the branded menu so access
		// control and menu highlighting work natively, then hide only its menu
		// link with CSS attached to core's admin-menu stylesheet.
		// (remove_submenu_page() would keep it hidden but break
		// user_can_access_admin_page(); a null parent keeps access but loses
		// the parent-menu highlight).
		add_action( 'admin_menu', array( self::class, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'hide_menu_item' ) );

		add_action( 'admin_post_r54b_setup_save_step', array( self::class, 'handle_save_step' ) );
	}

	/**
	 * Register the wizard page under the branded menu.
	 */
	public static function add_page() {

		add_submenu_page(
			Menu::SLUG,
			__( 'Guided setup', 'conformitico-recesso-54-bis' ),
			__( 'Guided setup', 'conformitico-recesso-54-bis' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Hide the wizard's link from the menu while keeping it routable.
	 *
	 * The page stays a real submenu (so access checks and active-menu
	 * highlighting work), but its list item is hidden so it does not clutter
	 * the menu — it is reached from the Overview checklist or the activation
	 * notice. The rule rides on core's always-present admin-menu stylesheet.
	 */
	public static function hide_menu_item() {

		wp_add_inline_style(
			'admin-menu',
			'#toplevel_page_' . Menu::SLUG . ' .wp-submenu a[href$="page=' . self::SLUG . '"]{display:none;}'
		);
	}

	/**
	 * URL of a wizard step.
	 *
	 * @param int $step Step number.
	 * @return string
	 */
	public static function step_url( $step ) {

		return Menu::page_url( self::SLUG, array( 'step' => max( 1, (int) $step ) ) );
	}

	/**
	 * Persist one step, then redirect to the next (or back on skip/finish).
	 *
	 * Every $_POST read below is gated by the check_admin_referer() call at the
	 * top of this method; scalar fields are sanitized inline with core helpers
	 * and the few array/option fields are sanitized by the shared Settings::*
	 * sanitizers (flagged for PHPCS, which does not follow those callbacks).
	 */
	public static function handle_save_step() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'conformitico-recesso-54-bis' ) );
		}

		check_admin_referer( 'r54b_setup_step' );

		$step = isset( $_POST['step'] ) ? absint( wp_unslash( $_POST['step'] ) ) : 1;

		// "Skip for now": remember the choice and bail to the Overview.
		if ( isset( $_POST['r54b_skip'] ) ) {
			update_option( 'r54b_setup_skipped', '1' );
			wp_safe_redirect( Overview::url() );
			exit;
		}

		switch ( $step ) {

			case 1:
				update_option( 'r54b_trader_address', sanitize_textarea_field( wp_unslash( $_POST['r54b_trader_address'] ?? '' ) ) );
				update_option( 'r54b_trader_phone', sanitize_text_field( wp_unslash( $_POST['r54b_trader_phone'] ?? '' ) ) );
				update_option( 'r54b_from_name', sanitize_text_field( wp_unslash( $_POST['r54b_from_name'] ?? '' ) ) );
				update_option( 'r54b_from_email', sanitize_email( wp_unslash( $_POST['r54b_from_email'] ?? '' ) ) );
				update_option( 'r54b_trader_email', sanitize_email( wp_unslash( $_POST['r54b_trader_email'] ?? '' ) ) );
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Settings::sanitize_email_list().
				update_option( 'r54b_notify_email', Settings::sanitize_email_list( wp_unslash( $_POST['r54b_notify_email'] ?? '' ) ) );
				break;

			case 2:
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each entry sanitized by Settings::sanitize_allowed_statuses().
				$statuses = isset( $_POST['r54b_allowed_statuses'] ) ? (array) wp_unslash( $_POST['r54b_allowed_statuses'] ) : array();
				update_option( 'r54b_allowed_statuses', Settings::sanitize_allowed_statuses( $statuses ) );
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Settings::sanitize_deadline_basis().
				update_option( 'r54b_deadline_basis', Settings::sanitize_deadline_basis( wp_unslash( $_POST['r54b_deadline_basis'] ?? 'order_date' ) ) );
				update_option( 'r54b_grace_days', absint( wp_unslash( $_POST['r54b_grace_days'] ?? 0 ) ) );
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Settings::sanitize_deadline_mode().
				update_option( 'r54b_deadline_mode', Settings::sanitize_deadline_mode( wp_unslash( $_POST['r54b_deadline_mode'] ?? 'advisory' ) ) );
				break;

			case 3:
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Settings::sanitize_yes_no().
				update_option( 'r54b_consent_a_enabled', Settings::sanitize_yes_no( wp_unslash( $_POST['r54b_consent_a_enabled'] ?? 'no' ) ) );
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Settings::sanitize_yes_no().
				update_option( 'r54b_consent_b_enabled', Settings::sanitize_yes_no( wp_unslash( $_POST['r54b_consent_b_enabled'] ?? 'no' ) ) );
				update_option( 'r54b_consent_a_text', wp_kses_post( wp_unslash( $_POST['r54b_consent_a_text'] ?? '' ) ) );
				update_option( 'r54b_consent_b_text', wp_kses_post( wp_unslash( $_POST['r54b_consent_b_text'] ?? '' ) ) );
				break;

			case 4:
				update_option( 'r54b_page_id', absint( wp_unslash( $_POST['r54b_page_id'] ?? 0 ) ) );
				break;

			case 5:
				update_option( 'r54b_setup_completed', '1' );
				delete_option( 'r54b_setup_skipped' );
				wp_safe_redirect( add_query_arg( 'r54b_setup', 'done', Overview::url() ) );
				exit;
		}

		wp_safe_redirect( self::step_url( $step + 1 ) );
		exit;
	}

	/**
	 * Render the wizard.
	 */
	public static function render() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'conformitico-recesso-54-bis' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only step selector, no state change.
		$step = isset( $_GET['step'] ) ? min( self::STEPS, max( 1, absint( wp_unslash( $_GET['step'] ) ) ) ) : 1;

		echo '<div class="wrap r54b-setup">';
		echo '<h1>' . esc_html__( 'Recesso 54-bis — guided setup', 'conformitico-recesso-54-bis' ) . '</h1>';

		self::render_progress( $step );

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="r54b-setup-form">';
		echo '<input type="hidden" name="action" value="r54b_setup_save_step">';
		printf( '<input type="hidden" name="step" value="%d">', (int) $step );
		wp_nonce_field( 'r54b_setup_step' );

		switch ( $step ) {
			case 1:
				self::render_step_1();
				break;
			case 2:
				self::render_step_2();
				break;
			case 3:
				self::render_step_3();
				break;
			case 4:
				self::render_step_4();
				break;
			case 5:
				self::render_step_5();
				break;
		}

		self::render_nav( $step );

		echo '</form>';
		echo '</div>';
	}

	/**
	 * Render the step progress indicator.
	 *
	 * @param int $current Current step.
	 */
	private static function render_progress( $current ) {

		$titles = self::step_titles();

		echo '<ol class="r54b-setup-progress">';

		foreach ( $titles as $num => $title ) {

			$cls = 'r54b-setup-progress__step';

			if ( $num === $current ) {
				$cls .= ' is-current';
			} elseif ( $num < $current ) {
				$cls .= ' is-done';
			}

			printf(
				'<li class="%1$s"><span class="r54b-setup-progress__num">%2$d</span> <span class="r54b-setup-progress__label">%3$s</span></li>',
				esc_attr( $cls ),
				(int) $num,
				esc_html( $title )
			);
		}

		echo '</ol>';
	}

	/**
	 * Step titles, keyed by step number.
	 *
	 * @return array<int, string>
	 */
	private static function step_titles() {

		return array(
			1 => __( 'Your business', 'conformitico-recesso-54-bis' ),
			2 => __( 'Orders & timing', 'conformitico-recesso-54-bis' ),
			3 => __( 'Checkout consents', 'conformitico-recesso-54-bis' ),
			4 => __( 'Withdrawal page', 'conformitico-recesso-54-bis' ),
			5 => __( 'Review & go live', 'conformitico-recesso-54-bis' ),
		);
	}

	/**
	 * Render the Back / Skip / Continue navigation.
	 *
	 * @param int $step Current step.
	 */
	private static function render_nav( $step ) {

		echo '<p class="r54b-setup-nav">';

		if ( $step > 1 ) {
			printf(
				'<a class="button" href="%1$s">%2$s</a> ',
				esc_url( self::step_url( $step - 1 ) ),
				esc_html__( '← Back', 'conformitico-recesso-54-bis' )
			);
		}

		$continue = ( self::STEPS === $step )
			? __( 'Finish & go live', 'conformitico-recesso-54-bis' )
			: __( 'Save & continue', 'conformitico-recesso-54-bis' );

		printf(
			'<button type="submit" class="button button-primary">%s</button> ',
			esc_html( $continue )
		);

		printf(
			'<button type="submit" name="r54b_skip" value="1" class="button-link r54b-setup-skip">%s</button>',
			esc_html__( 'Skip for now', 'conformitico-recesso-54-bis' )
		);

		echo '</p>';
	}

	/**
	 * Step 1 — business contact details.
	 */
	private static function render_step_1() {

		$address = (string) get_option( 'r54b_trader_address', '' );
		$phone   = (string) get_option( 'r54b_trader_phone', '' );
		$fname   = (string) get_option( 'r54b_from_name', '' );
		$femail  = (string) get_option( 'r54b_from_email', '' );
		$cemail  = (string) get_option( 'r54b_trader_email', '' );
		$notify  = (string) get_option( 'r54b_notify_email', get_option( 'admin_email' ) );

		echo '<h2>' . esc_html__( 'Your business', 'conformitico-recesso-54-bis' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'These details appear on the model withdrawal form and on the emails your customers receive.', 'conformitico-recesso-54-bis' ) . '</p>';

		echo '<table class="form-table" role="presentation">';

		printf(
			'<tr><th scope="row"><label for="r54b_trader_address">%1$s</label></th><td><textarea name="r54b_trader_address" id="r54b_trader_address" rows="3" class="large-text">%2$s</textarea><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Postal address', 'conformitico-recesso-54-bis' ),
			esc_textarea( $address ),
			esc_html__( 'Where customers send a paper withdrawal. With WooCommerce, your store address is used if you leave this empty.', 'conformitico-recesso-54-bis' )
		);

		printf(
			'<tr><th scope="row"><label for="r54b_trader_phone">%1$s</label></th><td><input type="text" name="r54b_trader_phone" id="r54b_trader_phone" value="%2$s" class="regular-text"></td></tr>',
			esc_html__( 'Phone (optional)', 'conformitico-recesso-54-bis' ),
			esc_attr( $phone )
		);

		printf(
			'<tr><th scope="row"><label for="r54b_trader_email">%1$s</label></th><td><input type="email" name="r54b_trader_email" id="r54b_trader_email" value="%2$s" class="regular-text"><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Contact email', 'conformitico-recesso-54-bis' ),
			esc_attr( $cemail ),
			esc_html__( 'Shown on the model form as the address customers can write to.', 'conformitico-recesso-54-bis' )
		);

		printf(
			'<tr><th scope="row"><label for="r54b_notify_email">%1$s</label></th><td><input type="text" name="r54b_notify_email" id="r54b_notify_email" value="%2$s" class="regular-text"><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Notify these addresses of new requests', 'conformitico-recesso-54-bis' ),
			esc_attr( $notify ),
			esc_html__( 'Separate several addresses with commas. Defaults to the site admin email.', 'conformitico-recesso-54-bis' )
		);

		printf(
			'<tr><th scope="row"><label for="r54b_from_name">%1$s</label></th><td><input type="text" name="r54b_from_name" id="r54b_from_name" value="%2$s" class="regular-text" placeholder="%3$s"></td></tr>',
			esc_html__( 'Email sender name (optional)', 'conformitico-recesso-54-bis' ),
			esc_attr( $fname ),
			esc_attr( get_bloginfo( 'name' ) )
		);

		printf(
			'<tr><th scope="row"><label for="r54b_from_email">%1$s</label></th><td><input type="email" name="r54b_from_email" id="r54b_from_email" value="%2$s" class="regular-text"><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Email sender address (optional)', 'conformitico-recesso-54-bis' ),
			esc_attr( $femail ),
			esc_html__( 'An address on your own domain improves deliverability.', 'conformitico-recesso-54-bis' )
		);

		echo '</table>';
	}

	/**
	 * Step 2 — eligible orders and timing.
	 */
	private static function render_step_2() {

		echo '<h2>' . esc_html__( 'Orders & timing', 'conformitico-recesso-54-bis' ) . '</h2>';

		if ( ! function_exists( 'wc_get_order_statuses' ) ) {
			echo '<p class="description">' . esc_html__( 'WooCommerce is not active. You can still finish setup; these options apply once WooCommerce is installed.', 'conformitico-recesso-54-bis' ) . '</p>';
			return;
		}

		$selected = (array) get_option( 'r54b_allowed_statuses', array( 'processing', 'completed' ) );
		$basis    = (string) get_option( 'r54b_deadline_basis', 'order_date' );
		$grace    = (int) get_option( 'r54b_grace_days', 0 );
		$mode     = (string) get_option( 'r54b_deadline_mode', 'advisory' );

		echo '<table class="form-table" role="presentation">';

		echo '<tr><th scope="row">' . esc_html__( 'Order statuses that can withdraw', 'conformitico-recesso-54-bis' ) . '</th><td><fieldset>';

		foreach ( wc_get_order_statuses() as $key => $label ) {

			$slug = 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;

			printf(
				'<label style="display:block; margin-bottom:4px;"><input type="checkbox" name="r54b_allowed_statuses[]" value="%1$s" %2$s> %3$s</label>',
				esc_attr( $slug ),
				checked( in_array( $slug, $selected, true ), true, false ),
				esc_html( $label )
			);
		}

		echo '</fieldset><p class="description">' . esc_html__( 'Defaults to Processing and Completed.', 'conformitico-recesso-54-bis' ) . '</p></td></tr>';

		// Deadline basis.
		echo '<tr><th scope="row"><label for="r54b_deadline_basis">' . esc_html__( 'Start counting the 14 days from', 'conformitico-recesso-54-bis' ) . '</label></th><td><select name="r54b_deadline_basis" id="r54b_deadline_basis">';

		$basis_options = array(
			'order_date'      => __( 'The order date', 'conformitico-recesso-54-bis' ),
			'completion_date' => __( 'The completion date', 'conformitico-recesso-54-bis' ),
		);

		foreach ( $basis_options as $key => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( $basis, $key, false ), esc_html( $label ) );
		}

		echo '</select></td></tr>';

		// Grace days.
		printf(
			'<tr><th scope="row"><label for="r54b_grace_days">%1$s</label></th><td><input type="number" name="r54b_grace_days" id="r54b_grace_days" value="%2$d" min="0" max="365" class="small-text"> %3$s</td></tr>',
			esc_html__( 'Extra days you grant', 'conformitico-recesso-54-bis' ),
			(int) $grace,
			esc_html__( 'days', 'conformitico-recesso-54-bis' )
		);

		// Mode.
		echo '<tr><th scope="row"><label for="r54b_deadline_mode">' . esc_html__( 'What to do with late requests', 'conformitico-recesso-54-bis' ) . '</label></th><td><select name="r54b_deadline_mode" id="r54b_deadline_mode">';

		$mode_options = array(
			'advisory' => __( 'Advisory — only flag them for review (recommended)', 'conformitico-recesso-54-bis' ),
			'strict'   => __( 'Strict — block requests past the deadline', 'conformitico-recesso-54-bis' ),
		);

		foreach ( $mode_options as $key => $label ) {
			printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $key ), selected( $mode, $key, false ), esc_html( $label ) );
		}

		echo '</select><p class="description">' . esc_html__( 'The legal 14-day period runs from delivery, which a shop cannot detect automatically: advisory is the safe choice.', 'conformitico-recesso-54-bis' ) . '</p></td></tr>';

		echo '</table>';
	}

	/**
	 * Step 3 — checkout consents.
	 */
	private static function render_step_3() {

		echo '<h2>' . esc_html__( 'Checkout consents', 'conformitico-recesso-54-bis' ) . '</h2>';

		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<p class="description">' . esc_html__( 'WooCommerce is not active, so checkout consents cannot be shown yet. You can finish setup and configure them later.', 'conformitico-recesso-54-bis' ) . '</p>';
			return;
		}

		echo '<p class="description">' . esc_html__( 'Two optional checkboxes you can show at checkout for the products you flag in the product editor. Enable only the ones that fit what you sell.', 'conformitico-recesso-54-bis' ) . '</p>';

		$a_enabled = get_option( 'r54b_consent_a_enabled', 'yes' );
		$a_text    = (string) get_option( 'r54b_consent_a_text', '' );
		if ( '' === trim( $a_text ) && method_exists( CheckoutConsent::class, 'consent_a_default_text' ) ) {
			$a_text = CheckoutConsent::consent_a_default_text();
		}

		$b_enabled = get_option( 'r54b_consent_b_enabled', 'yes' );
		$b_text    = (string) get_option( 'r54b_consent_b_text', '' );
		if ( '' === trim( $b_text ) && method_exists( CheckoutConsent::class, 'consent_b_default_text' ) ) {
			$b_text = CheckoutConsent::consent_b_default_text();
		}

		echo '<table class="form-table" role="presentation">';

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="r54b_consent_a_enabled" value="yes" %2$s> %3$s</label><p><textarea name="r54b_consent_a_text" rows="2" class="large-text">%4$s</textarea></p><p class="description">%5$s</p></td></tr>',
			esc_html__( 'Consent for digital content', 'conformitico-recesso-54-bis' ),
			checked( 'yes', $a_enabled, false ),
			esc_html__( 'Enable for downloads, courses, software, eBooks (Art. 16(m))', 'conformitico-recesso-54-bis' ),
			esc_textarea( $a_text ),
			esc_html__( 'Shown at checkout. Leave the text empty to use the bundled default.', 'conformitico-recesso-54-bis' )
		);

		printf(
			'<tr><th scope="row">%1$s</th><td><label><input type="checkbox" name="r54b_consent_b_enabled" value="yes" %2$s> %3$s</label><p><textarea name="r54b_consent_b_text" rows="2" class="large-text">%4$s</textarea></p><p class="description">%5$s</p></td></tr>',
			esc_html__( 'Consent to start a service early', 'conformitico-recesso-54-bis' ),
			checked( 'yes', $b_enabled, false ),
			esc_html__( 'Enable for services started within the 14 days (Art. 14(4)(a))', 'conformitico-recesso-54-bis' ),
			esc_textarea( $b_text ),
			esc_html__( 'Shown at checkout. Leave the text empty to use the bundled default.', 'conformitico-recesso-54-bis' )
		);

		echo '</table>';
	}

	/**
	 * Step 4 — withdrawal page.
	 */
	private static function render_step_4() {

		$selected = (int) get_option( 'r54b_page_id', 0 );

		echo '<h2>' . esc_html__( 'Withdrawal page', 'conformitico-recesso-54-bis' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'The page that hosts the withdrawal form. The plugin created one for you on activation: confirm it here or pick another.', 'conformitico-recesso-54-bis' ) . '</p>';

		echo '<table class="form-table" role="presentation"><tr><th scope="row"><label for="r54b_page_id">' . esc_html__( 'Withdrawal page', 'conformitico-recesso-54-bis' ) . '</label></th><td>';

		echo wp_kses(
			wp_dropdown_pages(
				array(
					'name'              => 'r54b_page_id',
					'id'                => 'r54b_page_id',
					'show_option_none'  => __( '— Select a page —', 'conformitico-recesso-54-bis' ),
					'option_none_value' => '0',
					'selected'          => $selected,
					'echo'              => 0,
				)
			),
			array(
				'select' => array(
					'name' => true,
					'id'   => true,
				),
				'option' => array(
					'value'    => true,
					'selected' => true,
				),
			)
		);

		if ( $selected && get_post( $selected ) ) {
			printf(
				' <a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
				esc_url( (string) get_edit_post_link( $selected ) ),
				esc_html__( 'Edit this page', 'conformitico-recesso-54-bis' )
			);
		}

		echo '<p class="description">' . wp_kses(
			__( 'Make sure the page contains the <code>[r54b_form]</code> shortcode or the withdrawal-form block.', 'conformitico-recesso-54-bis' ),
			array( 'code' => array() )
		) . '</p>';

		echo '</td></tr></table>';
	}

	/**
	 * Step 5 — review and go live.
	 */
	private static function render_step_5() {

		echo '<h2>' . esc_html__( 'Review & go live', 'conformitico-recesso-54-bis' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'A quick recap of what you configured. You can fine-tune everything later under Settings.', 'conformitico-recesso-54-bis' ) . '</p>';

		$page_id = (int) get_option( 'r54b_page_id', 0 );
		$page    = $page_id ? get_post( $page_id ) : null;

		$rows = array(
			__( 'Postal address', 'conformitico-recesso-54-bis' )     => ( '' !== trim( (string) get_option( 'r54b_trader_address', '' ) ) ) ? __( 'Set', 'conformitico-recesso-54-bis' ) : __( 'Using store address / not set', 'conformitico-recesso-54-bis' ),
			__( 'Notification email', 'conformitico-recesso-54-bis' ) => (string) get_option( 'r54b_notify_email', get_option( 'admin_email' ) ),
			__( 'Eligible order statuses', 'conformitico-recesso-54-bis' ) => implode( ', ', array_map( array( Export::class, 'status_label' ), (array) get_option( 'r54b_allowed_statuses', array() ) ) ),
			__( 'Late requests', 'conformitico-recesso-54-bis' )      => ( 'strict' === get_option( 'r54b_deadline_mode', 'advisory' ) ) ? __( 'Strict', 'conformitico-recesso-54-bis' ) : __( 'Advisory', 'conformitico-recesso-54-bis' ),
			__( 'Digital-content consent', 'conformitico-recesso-54-bis' ) => ( 'yes' === get_option( 'r54b_consent_a_enabled', 'yes' ) ) ? __( 'On', 'conformitico-recesso-54-bis' ) : __( 'Off', 'conformitico-recesso-54-bis' ),
			__( 'Service-start consent', 'conformitico-recesso-54-bis' ) => ( 'yes' === get_option( 'r54b_consent_b_enabled', 'yes' ) ) ? __( 'On', 'conformitico-recesso-54-bis' ) : __( 'Off', 'conformitico-recesso-54-bis' ),
			__( 'Withdrawal page', 'conformitico-recesso-54-bis' )    => $page ? get_the_title( $page ) : __( 'Not set', 'conformitico-recesso-54-bis' ),
		);

		echo '<table class="widefat striped" style="max-width:640px;"><tbody>';

		foreach ( $rows as $label => $value ) {
			printf(
				'<tr><th scope="row" style="width:40%%;">%1$s</th><td>%2$s</td></tr>',
				esc_html( $label ),
				esc_html( '' !== (string) $value ? (string) $value : '—' )
			);
		}

		echo '</tbody></table>';

		echo '<p class="description" style="margin-top:1em;">' . esc_html__( 'Press “Finish & go live” to mark the setup as complete.', 'conformitico-recesso-54-bis' ) . '</p>';
	}
}
