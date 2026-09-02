<?php
/**
 * Gutenberg block for the withdrawal form.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers a dynamic (server-rendered) block that outputs the withdrawal
 * form — the block-editor equivalent of the [r54b_form] shortcode. The
 * directive frames the right of withdrawal as a "function", so a first-class
 * block is provided alongside the shortcode.
 */
class Block {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'init', array( self::class, 'register_block' ) );
	}

	/**
	 * Register the editor script and the block type.
	 */
	public static function register_block() {

		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'r54b-block-editor',
			R54B_URL . 'blocks/recesso-form/editor.js',
			array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor' ),
			R54B_VERSION,
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'r54b-block-editor', 'conformitico-recesso-54-bis', R54B_DIR . 'languages' );
		}

		register_block_type(
			R54B_DIR . 'blocks/recesso-form',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * Server-side render: output the withdrawal form markup.
	 *
	 * @param array  $attributes Block attributes (unused).
	 * @param string $content    Inner content (unused).
	 * @return string
	 */
	public static function render( $attributes = array(), $content = '' ) {

		return Form::get_form_html();
	}
}
