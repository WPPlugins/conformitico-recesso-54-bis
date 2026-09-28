<?php
/**
 * Conformitico branding on the plugin's own admin screens.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows a discreet "a Conformitico product" credit in the admin footer while
 * the user is on one of this plugin's screens (the request list, its settings
 * or the export page).
 */
class Branding {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_filter( 'admin_footer_text', array( self::class, 'footer_text' ) );
	}

	/**
	 * Whether the current admin screen belongs to this plugin.
	 *
	 * @return bool
	 */
	private static function is_plugin_screen() {

		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}

		$screen = get_current_screen();

		if ( ! $screen ) {
			return false;
		}

		return 'r54b_richiesta' === $screen->post_type || false !== strpos( (string) $screen->id, 'r54b' );
	}

	/**
	 * Replace the admin footer text on the plugin's screens.
	 *
	 * @param string $text Default footer text.
	 * @return string
	 */
	public static function footer_text( $text ) {

		if ( ! self::is_plugin_screen() ) {
			return $text;
		}

		return sprintf(
			/* translators: %s: linked "Conformitico product" credit. */
			esc_html__( 'Recesso 54-bis — a %s', 'conformitico-recesso-54-bis' ),
			sprintf(
				'<a href="%1$s" target="_blank" rel="noopener" class="r54b-footer-credit"><img src="%2$s" width="14" height="14" alt="" class="r54b-footer-credit__mark"> %3$s</a>',
				esc_url( \Conformitico\Recesso54bis\Plugin::conformitico_url( 'services', 'footer' ) ),
				esc_url( R54B_URL . 'assets/images/brand-mark.svg' ),
				esc_html__( 'Conformitico product', 'conformitico-recesso-54-bis' )
			)
		);
	}

	/**
	 * Print the Conformitico brand bar at the top of a plugin admin page.
	 *
	 * Just a logo, the product name and (optionally) an invitation to ask
	 * Conformitico for help with the setup: no remote calls, no tracking.
	 * Component styling stays native WordPress.
	 *
	 * @param bool $show_cta Whether to show the technical-support call to action.
	 */
	public static function render_brandbar( $show_cta = true ) {

		echo '<div class="r54b-brandbar">';

		printf(
			'<a class="r54b-brandbar__logo" href="%1$s" target="_blank" rel="noopener"><img src="%2$s" width="122" height="28" alt="%3$s"></a>',
			esc_url( \Conformitico\Recesso54bis\Plugin::conformitico_url( 'services', 'brandbar' ) ),
			esc_url( R54B_URL . 'assets/images/logo-on-light.svg' ),
			esc_attr__( 'Conformitico', 'conformitico-recesso-54-bis' )
		);

		echo '<span class="r54b-brandbar__product">' . esc_html__( 'Recesso 54-bis', 'conformitico-recesso-54-bis' ) . '</span>';

		if ( $show_cta ) {
			echo '<span class="r54b-brandbar__cta">';
			echo '<span class="r54b-brandbar__help">' . esc_html__( 'Need help setting up the plugin?', 'conformitico-recesso-54-bis' ) . '</span> ';
			Conformitico::cta_link( __( 'Technical support', 'conformitico-recesso-54-bis' ), 'contact', true, '', 'brandbar-support' );
			echo '</span>';
		}

		echo '</div>';
	}
}
