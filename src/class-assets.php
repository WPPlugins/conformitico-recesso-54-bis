<?php
/**
 * Conditional asset loading: only enqueues CSS where it is needed.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads frontend and admin stylesheets only on the screens that need them.
 */
class Assets {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_frontend' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_excluded_notice_assets' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_admin' ) );
	}

	/**
	 * Detect whether the current request shows the withdrawal form,
	 * either via shortcode, the configured page, or the WC My Account endpoint.
	 *
	 * @return bool
	 */
	public static function is_form_visible() {

		// Configured withdrawal page (resolved to the current language).
		$page_id = \Conformitico\Recesso54bis\Plugin::get_page_id();

		if ( $page_id && is_page( $page_id ) ) {
			return true;
		}

		// Any post containing the shortcode or the form block.
		if ( is_singular() ) {

			$post = get_post();

			if ( $post && ( has_shortcode( $post->post_content, 'r54b_form' ) || has_block( 'conformitico/recesso-form', $post ) ) ) {
				return true;
			}
		}

		// WooCommerce My Account "withdrawal" endpoint.
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'withdrawal' ) ) {
			return true;
		}

		// Order-detail pages, where the withdrawal button / status notice render
		// under the order table.
		if ( function_exists( 'is_wc_endpoint_url' )
			&& ( is_wc_endpoint_url( 'view-order' ) || is_wc_endpoint_url( 'order-received' ) )
		) {
			return true;
		}

		// Fallback: WC account page where the withdrawal query var is set.
		// is_wc_endpoint_url() can return false during early enqueue depending on
		// WC's query parsing order, so we double-check the global query vars.
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {

			global $wp;

			if ( isset( $wp->query_vars['withdrawal'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Enqueue frontend CSS only on the form page.
	 */
	public static function enqueue_frontend() {

		if ( ! self::is_form_visible() ) {
			return;
		}

		wp_enqueue_style(
			'r54b-frontend',
			R54B_URL . 'assets/css/frontend.css',
			array(),
			R54B_VERSION
		);

		// Optional accent colour chosen in Settings; empty means "follow the theme".
		$accent = sanitize_hex_color( (string) get_option( 'r54b_accent_color', '' ) );

		if ( $accent ) {
			wp_add_inline_style( 'r54b-frontend', '.r54b-wrapper{--r54b-accent:' . $accent . ';}' );
		}
	}

	/**
	 * Enqueue the excluded-product notice stylesheet (and its dashicons dependency).
	 *
	 * Shared by the automatic single-product enqueue and the
	 * `[r54b_avviso_esclusione]` shortcode, so the notice is styled
	 * wherever it ends up being printed. Dashicons is enqueued alongside because
	 * the front-end does not load it by default and the notice uses a dashicon
	 * glyph.
	 */
	public static function enqueue_excluded_notice_styles() {

		wp_enqueue_style( 'dashicons' );

		wp_enqueue_style(
			'r54b-excluded-notice',
			R54B_URL . 'assets/css/excluded-notice.css',
			array( 'dashicons' ),
			R54B_VERSION
		);
	}

	/**
	 * Enqueue the excluded-product notice CSS where the notice can appear.
	 *
	 * Two cases are covered: the standard WooCommerce single product page (only
	 * when that product is actually excluded, to avoid loading CSS for nothing),
	 * and any singular content carrying the `[r54b_avviso_esclusione]`
	 * shortcode, which is how page builders that bypass the single-product hook
	 * place the notice. The product ID is resolved via the queried object instead
	 * of the `$product` global because the global isn't populated yet when
	 * `wp_enqueue_scripts` fires.
	 */
	public static function enqueue_excluded_notice_assets() {

		if ( ! method_exists( '\Conformitico\Recesso54bis\Exclusions', 'excluded_notice_is_enabled' )
			|| ! \Conformitico\Recesso54bis\Exclusions::excluded_notice_is_enabled()
		) {
			return;
		}

		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		// Case 1 — standard single product page: only load when this product is
		// on an excluded status.
		if ( function_exists( 'is_product' ) && is_product() ) {

			$product_id = (int) get_queried_object_id();

			if ( $product_id
				&& method_exists( '\Conformitico\Recesso54bis\Exclusions', 'is_product_excluded' )
				&& \Conformitico\Recesso54bis\Exclusions::is_product_excluded( $product_id )
			) {
				self::enqueue_excluded_notice_styles();
			}

			return;
		}

		// Case 2 — any singular content that drops the shortcode into its body
		// (a plain page, or a builder that stores the shortcode in post_content).
		if ( is_singular() ) {

			$post = get_post();

			if ( $post && has_shortcode( $post->post_content, 'r54b_avviso_esclusione' ) ) {
				self::enqueue_excluded_notice_styles();
			}
		}
	}

	/**
	 * Enqueue admin CSS on the withdrawal CPT screens and on the settings page,
	 * plus the small tab-switcher script on the settings page.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_admin( $hook ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen ) {
			return;
		}

		$screen_id          = (string) $screen->id;
		$is_cpt_screen      = ( 'r54b_richiesta' === $screen->post_type );
		$is_settings_screen = ( false !== strpos( $screen_id, 'r54b-settings' ) );

		// Any of the plugin's own admin pages (Overview, Setup wizard, Settings,
		// Export, Audit log, Legal services) share the same admin stylesheet.
		$is_plugin_page = ( false !== strpos( $screen_id, 'r54b-' ) );

		// WC orders list (legacy and HPOS): we paint the withdrawal status badge
		// in the "Withdrawal" column there too, so the same admin CSS is needed.
		$is_wc_orders = ( 'edit-shop_order' === $screen_id || 'woocommerce_page_wc-orders' === $screen_id );

		if ( ! $is_cpt_screen && ! $is_plugin_page && ! $is_wc_orders ) {
			return;
		}

		wp_enqueue_style(
			'r54b-admin',
			R54B_URL . 'assets/css/admin.css',
			array(),
			R54B_VERSION
		);

		// Tabbed settings page: small vanilla-JS switcher.
		if ( $is_settings_screen ) {

			// Colour picker for the optional accent colour of the public form.
			wp_enqueue_style( 'wp-color-picker' );

			wp_enqueue_script(
				'r54b-admin-settings',
				R54B_URL . 'assets/js/admin-settings.js',
				array( 'wp-color-picker' ),
				R54B_VERSION,
				true
			);
		}
	}
}
