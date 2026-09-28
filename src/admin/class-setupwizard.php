<?php
/**
 * Guided setup wizard shown on first activation.
 *
 * A small, server-rendered, two-step wizard (no JS framework) that walks the
 * merchant through the two settings that matter for a working setup: the
 * notification email and the eligible order statuses (or the trader address
 * when WooCommerce is not active). It writes the very same options the
 * Settings page uses, reusing the Settings sanitizers, so the two stay
 * perfectly consistent. Everything else is pre-configured on activation and
 * stays adjustable later under Settings. The page is hidden from the menu but
 * routable, skippable and resumable from the Overview checklist.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

use Conformitico\Recesso54bis\Settings;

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
	const STEPS = 2;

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
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by Settings::sanitize_email_list().
				self::save_option( 'r54b_notify_email', Settings::sanitize_email_list( wp_unslash( $_POST['r54b_notify_email'] ?? '' ) ) );

				if ( function_exists( 'wc_get_order_statuses' ) ) {
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each entry sanitized by Settings::sanitize_allowed_statuses().
					$statuses = isset( $_POST['r54b_allowed_statuses'] ) ? (array) wp_unslash( $_POST['r54b_allowed_statuses'] ) : array();
					self::save_option( 'r54b_allowed_statuses', Settings::sanitize_allowed_statuses( $statuses ) );
				} else {
					self::save_option( 'r54b_trader_address', sanitize_textarea_field( wp_unslash( $_POST['r54b_trader_address'] ?? '' ) ) );
				}
				break;

			case 2:
				// Opt-in credit under the public form: unticked unless explicitly chosen.
				self::save_option( 'r54b_frontend_credit_enabled', isset( $_POST['r54b_frontend_credit_enabled'] ) ? 'yes' : 'no' );

				update_option( 'r54b_setup_completed', '1' );
				delete_option( 'r54b_setup_skipped' );
				wp_safe_redirect( add_query_arg( 'r54b_setup', 'done', Overview::url() ) );
				exit;
		}

		wp_safe_redirect( self::step_url( $step + 1 ) );
		exit;
	}

	/**
	 * Persist an option even when the submitted value equals its registered default.
	 *
	 * WordPress' update_option() compares the new value with get_option(), and get_option()
	 * falls back to the default declared via register_setting() when the row
	 * does not exist yet. On a fresh install, confirming the pre-filled defaults
	 * therefore matches and update_option() bails out without creating the row.
	 * add_option() is a no-op when the row already exists, so the pair always
	 * leaves the value stored.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Sanitized value.
	 */
	private static function save_option( $name, $value ) {

		if ( ! update_option( $name, $value ) ) {
			add_option( $name, $value );
		}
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
		\Conformitico\Recesso54bis\Admin\Branding::render_brandbar();
		echo '<h1>' . esc_html__( 'Recesso 54-bis — quick setup', 'conformitico-recesso-54-bis' ) . '</h1>';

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
			1 => __( 'Essentials', 'conformitico-recesso-54-bis' ),
			2 => __( 'Final steps', 'conformitico-recesso-54-bis' ),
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
			? __( 'Finish', 'conformitico-recesso-54-bis' )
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
	 * Step 1 — essentials: notification email, plus eligible order statuses
	 * (WooCommerce) or the trader postal address (standalone, needed for the
	 * Annex I.B model form in place of a store address).
	 */
	private static function render_step_1() {

		echo '<h2>' . esc_html__( 'Essentials', 'conformitico-recesso-54-bis' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Recesso 54-bis is already working with sensible defaults. Confirm the two things that matter most below — everything else can wait.', 'conformitico-recesso-54-bis' ) . '</p>';

		$notify    = (string) get_option( 'r54b_notify_email', get_option( 'admin_email' ) );
		$wc_active = function_exists( 'wc_get_order_statuses' );

		echo '<table class="form-table" role="presentation">';

		printf(
			'<tr><th scope="row"><label for="r54b_notify_email">%1$s</label></th><td><input type="text" name="r54b_notify_email" id="r54b_notify_email" value="%2$s" class="regular-text"><p class="description">%3$s</p></td></tr>',
			esc_html__( 'Notify these addresses of new requests', 'conformitico-recesso-54-bis' ),
			esc_attr( $notify ),
			esc_html__( 'Separate several addresses with commas. Defaults to the site admin email.', 'conformitico-recesso-54-bis' )
		);

		if ( $wc_active ) {

			$selected = (array) get_option( 'r54b_allowed_statuses', array( 'processing', 'completed' ) );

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

		} else {

			$address = (string) get_option( 'r54b_trader_address', '' );

			printf(
				'<tr><th scope="row"><label for="r54b_trader_address">%1$s</label></th><td><textarea name="r54b_trader_address" id="r54b_trader_address" rows="3" class="large-text">%2$s</textarea><p class="description">%3$s</p></td></tr>',
				esc_html__( 'Postal address', 'conformitico-recesso-54-bis' ),
				esc_textarea( $address ),
				esc_html__( 'Where customers send a paper withdrawal. With WooCommerce, your store address is used if you leave this empty.', 'conformitico-recesso-54-bis' )
			);
		}

		echo '</table>';
	}

	/**
	 * Step 2 — recap of what is live, plus deep links to fine-tune everything
	 * else later. Submitting this step marks the setup as complete.
	 */
	private static function render_step_2() {

		echo '<h2>' . esc_html( self::step_titles()[2] ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'A quick recap of what you configured. You can fine-tune everything later under Settings.', 'conformitico-recesso-54-bis' ) . '</p>';

		$wc_active = class_exists( 'WooCommerce' );
		$page_id   = (int) get_option( 'r54b_page_id', 0 );
		$page      = $page_id ? get_post( $page_id ) : null;
		$mode      = (string) get_option( 'r54b_deadline_mode', 'advisory' );

		echo '<table class="widefat striped"><tbody>';

		// Withdrawal page first: it is created as a draft and needs the owner's review.
		if ( $page ) {

			$is_published = 'publish' === $page->post_status;

			printf(
				'<tr><th scope="row" style="width:40%%;">%1$s</th><td>%2$s %3$s</td></tr>',
				esc_html__( 'Withdrawal page', 'conformitico-recesso-54-bis' ),
				esc_html( get_the_title( $page ) ),
				$is_published
					? sprintf(
						'<a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
						esc_url( get_permalink( $page ) ),
						esc_html__( 'View page', 'conformitico-recesso-54-bis' )
					)
					: sprintf(
						'<strong>%1$s</strong> <a href="%2$s" class="button button-primary button-small">%3$s</a>',
						esc_html__( 'Draft', 'conformitico-recesso-54-bis' ),
						esc_url( get_edit_post_link( $page->ID, 'raw' ) ),
						esc_html__( 'Review and publish', 'conformitico-recesso-54-bis' )
					)
			);
		} else {
			printf(
				'<tr><th scope="row" style="width:40%%;">%1$s</th><td>%2$s</td></tr>',
				esc_html__( 'Withdrawal page', 'conformitico-recesso-54-bis' ),
				esc_html__( 'Not set', 'conformitico-recesso-54-bis' )
			);
		}

		printf(
			'<tr><th scope="row" style="width:40%%;">%1$s</th><td>%2$s</td></tr>',
			esc_html__( 'Notification email', 'conformitico-recesso-54-bis' ),
			esc_html( (string) get_option( 'r54b_notify_email', get_option( 'admin_email' ) ) )
		);

		if ( $wc_active ) {
			printf(
				'<tr><th scope="row" style="width:40%%;">%1$s</th><td>%2$s</td></tr>',
				esc_html__( 'Eligible order statuses', 'conformitico-recesso-54-bis' ),
				esc_html( implode( ', ', array_map( 'wc_get_order_status_name', (array) get_option( 'r54b_allowed_statuses', array( 'processing', 'completed' ) ) ) ) )
			);
		}

		printf(
			'<tr><th scope="row" style="width:40%%;">%1$s</th><td>%2$s</td></tr>',
			esc_html__( 'Late requests', 'conformitico-recesso-54-bis' ),
			( 'strict' === $mode ) ? esc_html__( 'Strict', 'conformitico-recesso-54-bis' ) : esc_html__( 'Advisory', 'conformitico-recesso-54-bis' )
		);

		echo '</tbody></table>';

		self::render_support_card();

		self::render_finetune_links();
	}

	/**
	 * Opt-in card: offer the small "Withdrawal form by Conformitico" credit.
	 *
	 * The checkbox is never pre-ticked (WordPress.org requires an explicit opt-in
	 * for any front-end credit) and the plugin works identically without it.
	 */
	private static function render_support_card() {

		printf(
			'<div class="r54b-support-card"><img src="%1$s" width="40" height="40" alt="" class="r54b-support-card__mark"><div><h3>%2$s</h3><p>%3$s</p><label><input type="checkbox" name="r54b_frontend_credit_enabled" value="yes" %4$s> %5$s</label></div></div>',
			esc_url( R54B_URL . 'assets/images/brand-mark.svg' ),
			esc_html__( 'Support the free plugin', 'conformitico-recesso-54-bis' ),
			esc_html__( 'This plugin is free and built by Conformitico. If you want, show a small credit link under your public withdrawal form. It is only a link: nothing is tracked and nothing is sent.', 'conformitico-recesso-54-bis' ),
			checked( 'yes', get_option( 'r54b_frontend_credit_enabled', 'no' ), false ),
			esc_html__( 'Show “Withdrawal form by Conformitico” under the form', 'conformitico-recesso-54-bis' )
		);
	}

	/**
	 * Render the "fine-tune later" deep links to the Settings tabs that hold
	 * everything the wizard does not ask about.
	 */
	private static function render_finetune_links() {

		$settings_url = Menu::page_url( 'r54b-settings' );

		$links = array(
			array(
				'anchor' => 'form',
				'label'  => __( 'Business details', 'conformitico-recesso-54-bis' ),
				'hint'   => __( 'postal address, phone and contact email', 'conformitico-recesso-54-bis' ),
			),
			array(
				'anchor' => 'consents',
				'label'  => __( 'Checkout consents', 'conformitico-recesso-54-bis' ),
				'hint'   => __( 'digital-content and early-service checkboxes at checkout', 'conformitico-recesso-54-bis' ),
			),
			array(
				'anchor' => 'exclusions',
				'label'  => __( 'Excluded products', 'conformitico-recesso-54-bis' ),
				'hint'   => __( 'Article 16 exceptions by product or category', 'conformitico-recesso-54-bis' ),
			),
			array(
				'anchor' => 'emails',
				'label'  => __( 'Emails', 'conformitico-recesso-54-bis' ),
				'hint'   => __( 'sender name, address and status email bodies', 'conformitico-recesso-54-bis' ),
			),
			array(
				'anchor' => 'permissions',
				'label'  => __( 'Who can manage requests', 'conformitico-recesso-54-bis' ),
				'hint'   => __( 'roles allowed to view and manage requests', 'conformitico-recesso-54-bis' ),
			),
		);

		echo '<h3 style="margin-top:1.5em;">' . esc_html__( 'Fine-tune later', 'conformitico-recesso-54-bis' ) . '</h3>';
		echo '<ul style="margin-top:0.5em;">';

		foreach ( $links as $link ) {
			printf(
				'<li><a href="%1$s">%2$s</a> — %3$s</li>',
				esc_url( $settings_url . '#r54b-tab-' . $link['anchor'] ),
				esc_html( $link['label'] ),
				esc_html( $link['hint'] )
			);
		}

		echo '</ul>';
	}
}
