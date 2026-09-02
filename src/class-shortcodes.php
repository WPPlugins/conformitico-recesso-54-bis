<?php
/**
 * Shortcode and block registration.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the plugin's frontend shortcodes.
 */
class Shortcodes {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_shortcode( 'r54b_form', array( self::class, 'shortcode' ) );
		add_shortcode( 'r54b_link', array( self::class, 'withdrawal_link_shortcode' ) );
	}

	/**
	 * Register the [r54b_form] shortcode.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string Form HTML.
	 */
	public static function shortcode( $atts ) {

		$atts = shortcode_atts(
			array(
				'order_id'       => '',
				'email'          => '',
				'name'           => '',
				'date'           => '',
				'scope'          => '',
				'details'        => '',
				'consumer_check' => '',
			),
			$atts,
			'r54b_form'
		);

		return \Conformitico\Recesso54bis\Form::get_form_html( $atts );
	}

	/**
	 * Render the `[r54b_link]` shortcode.
	 *
	 * Returns an empty string if no withdrawal page is configured, so the
	 * shortcode never breaks a layout when used speculatively.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public static function withdrawal_link_shortcode( $atts ) {

		$atts = shortcode_atts(
			array(
				'text'  => '',
				'class' => '',
			),
			$atts,
			'r54b_link'
		);

		$page_id = \Conformitico\Recesso54bis\Plugin::get_page_id();

		if ( ! $page_id || ! get_post( $page_id ) ) {
			return '';
		}

		$url = get_permalink( $page_id );

		if ( ! $url ) {
			return '';
		}

		$text = '' !== trim( (string) $atts['text'] )
			? (string) $atts['text']
			: __( 'Right of withdrawal', 'conformitico-recesso-54-bis' );

		$classes = trim( 'r54b-withdrawal-link ' . sanitize_html_class( (string) $atts['class'], '' ) );

		return sprintf(
			'<a href="%1$s" class="%2$s" rel="noopener nofollow">%3$s</a>',
			esc_url( $url ),
			esc_attr( $classes ),
			esc_html( $text )
		);
	}
}
