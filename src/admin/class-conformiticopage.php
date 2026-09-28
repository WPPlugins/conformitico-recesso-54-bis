<?php
/**
 * Conformitico services hub page.
 *
 * A dedicated submenu under the withdrawal menu presenting Conformitico's
 * (optional, paid) legal/technical services. Static content plus outbound links
 * only — no forms, no remote calls.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and renders the Conformitico services page.
 */
class ConformiticoPage {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'admin_menu', array( self::class, 'add_page' ) );
	}

	/**
	 * Add the services submenu under the Recesso 54-bis menu.
	 */
	public static function add_page() {

		add_submenu_page(
			'r54b-overview',
			__( 'Conformitico — Legal services', 'conformitico-recesso-54-bis' ),
			__( 'Legal services', 'conformitico-recesso-54-bis' ),
			'manage_options',
			'r54b-conformitico',
			array( self::class, 'render_page' )
		);
	}

	/**
	 * Render the services hub page.
	 */
	public static function render_page() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'conformitico-recesso-54-bis' ) );
		}

		echo '<div class="wrap r54b-conformitico-wrap">';
		\Conformitico\Recesso54bis\Admin\Branding::render_brandbar( false );
		echo '<h1>' . esc_html__( 'Conformitico — Legal services', 'conformitico-recesso-54-bis' ) . '</h1>';

		Conformitico::render_hub();

		echo '</div>';
	}
}
