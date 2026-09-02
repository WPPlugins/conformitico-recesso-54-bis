<?php
/**
 * Conformitico promotion helpers.
 *
 * Central, reusable building blocks for the (WordPress.org-compliant) Conformitico
 * touchpoints: the CTA button renderer, the services hub markup and the
 * Plugins-screen row link. Every destination goes through
 * Plugin::conformitico_url() so URLs live in one place. No remote calls, no
 * tracking — just outbound links the admin can choose to click.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

use Conformitico\Recesso54bis\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared markup and hooks for the Conformitico promotion.
 */
class Conformitico {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_filter( 'plugin_row_meta', array( self::class, 'plugin_row_meta' ), 10, 2 );
	}

	/**
	 * Add a discreet "Legal services" link to the plugin's row on the Plugins screen.
	 *
	 * @param array  $links Existing row meta links.
	 * @param string $file  Plugin file being rendered.
	 * @return array
	 */
	public static function plugin_row_meta( $links, $file ) {

		if ( R54B_BASENAME === $file ) {
			$links[] = sprintf(
				'<a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
				esc_url( Plugin::conformitico_url( 'services' ) ),
				esc_html__( 'Legal services', 'conformitico-recesso-54-bis' )
			);
		}

		return $links;
	}

	/**
	 * Echo a CTA button linking to a Conformitico page.
	 *
	 * @param string $label   Button label.
	 * @param string $context URL context: 'services' or 'contact'.
	 * @param bool   $primary Whether to render as the primary button style.
	 * @param string $icon    Optional dashicon name (without the `dashicons-` prefix).
	 */
	public static function cta_link( $label, $context = 'services', $primary = true, $icon = '' ) {

		$icon_html = '' !== $icon
			? '<span class="dashicons dashicons-' . esc_attr( $icon ) . '" aria-hidden="true"></span> '
			: '';

		printf(
			'<a href="%1$s" class="button %2$s" target="_blank" rel="noopener">%3$s%4$s</a>',
			esc_url( Plugin::conformitico_url( $context ) ),
			esc_attr( $primary ? 'button-primary' : 'button-secondary' ),
			$icon_html, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from an esc_attr'd dashicon slug above.
			esc_html( $label )
		);
	}

	/**
	 * The Conformitico services Conformitico offers, most plugin-relevant first.
	 *
	 * @return array<int, array{title:string, body:string}>
	 */
	private static function services() {

		return array(
			array(
				'title' => __( 'Legal review of your withdrawal texts', 'conformitico-recesso-54-bis' ),
				'body'  => __( 'We review and tailor the texts this plugin generates (withdrawal page, Article 59 exclusions, checkout consents and emails) to your business model and catalogue.', 'conformitico-recesso-54-bis' ),
			),
			array(
				'title' => __( 'Terms & Conditions', 'conformitico-recesso-54-bis' ),
				'body'  => __( 'Sale terms and conditions drafted to be compliant and consistent with your withdrawal policy.', 'conformitico-recesso-54-bis' ),
			),
		);
	}

	/**
	 * Render the services hub panel (used by the Conformitico admin page).
	 */
	public static function render_hub() {

		echo '<div class="r54b-conformitico-hub">';

		// Vertical hero: the most plugin-relevant offer first.
		echo '<div class="r54b-conformitico-hero">';
		echo '<h2>' . esc_html__( 'Your withdrawal texts, validated by lawyers', 'conformitico-recesso-54-bis' ) . '</h2>';
		echo '<p>' . esc_html__( 'This plugin provides the technical withdrawal function and sample legal texts. Conformitico, lawyers and technicians, turns those samples into solid, shop-tailored texts, and drafts matching Terms & Conditions.', 'conformitico-recesso-54-bis' ) . '</p>';
		echo '<p class="r54b-conformitico-actions">';
		self::cta_link( __( 'Request a review', 'conformitico-recesso-54-bis' ), 'landing', true );
		echo ' ';
		self::cta_link( __( 'Explore the services', 'conformitico-recesso-54-bis' ), 'services', false );
		echo '</p>';
		echo '</div>';

		// Services grid.
		echo '<ul class="r54b-conformitico-services">';
		foreach ( self::services() as $service ) {
			echo '<li>';
			echo '<h3>' . esc_html( $service['title'] ) . '</h3>';
			echo '<p>' . esc_html( $service['body'] ) . '</p>';
			echo '</li>';
		}
		echo '</ul>';

		echo '<p class="description">' . esc_html__( 'This plugin stays free and fully functional on its own. These are optional professional services from the plugin’s makers.', 'conformitico-recesso-54-bis' ) . '</p>';

		echo '</div>';
	}
}
