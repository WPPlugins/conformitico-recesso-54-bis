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
				'<a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
				esc_url( \Conformitico\Recesso54bis\Plugin::conformitico_url( 'services' ) ),
				esc_html__( 'Conformitico product', 'conformitico-recesso-54-bis' )
			)
		);
	}
}
