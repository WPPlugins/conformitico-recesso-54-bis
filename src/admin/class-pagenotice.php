<?php
/**
 * Admin reminders about the withdrawal page.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

use Conformitico\Recesso54bis\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The withdrawal page is created as a DRAFT on activation, because the shop
 * owner has to review the legal texts (and delete the exclusion sections that
 * do not apply to the shop) before it goes public.
 *
 * Two notices live here:
 *
 * 1. A persistent warning while the page is not published. It is a real
 *    "setup incomplete" state, not marketing: it disappears by itself as soon
 *    as the page is published, and it only appears on the plugin's own
 *    screens, the Dashboard and the page's own editor.
 * 2. A dismissible tip on the page's editor once it is published, reminding
 *    the owner which sections to keep. Dismissal is stored per user.
 *
 * The block editor hides classic `admin_notices` output, so on the page's own
 * editor the same messages are raised through the editor's notices store
 * (`core/notices`) instead.
 */
class PageNotice {

	/**
	 * User meta flagging the editor tip as dismissed.
	 */
	const TIP_META = 'r54b_page_tip_dismissed';

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		// Priority 5: run before the one-shot activation notice (priority 10),
		// which already carries the same reminder right after activation.
		add_action( 'admin_notices', array( self::class, 'render' ), 5 );
		add_action( 'admin_init', array( self::class, 'maybe_dismiss_tip' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_editor_notice' ) );
	}

	/**
	 * The configured withdrawal page, when it exists and is not in the trash.
	 *
	 * @return \WP_Post|null
	 */
	private static function get_page() {

		$page_id = (int) get_option( 'r54b_page_id', 0 );

		if ( ! $page_id ) {
			return null;
		}

		$page = get_post( $page_id );

		if ( ! $page || 'trash' === $page->post_status ) {
			return null;
		}

		return $page;
	}

	/**
	 * Whether the current screen is the editor of the withdrawal page.
	 *
	 * @param \WP_Screen $screen Current screen.
	 * @param \WP_Post   $page   Withdrawal page.
	 * @return bool
	 */
	private static function is_page_editor( $screen, $page ) {

		if ( 'post' !== $screen->base || 'page' !== $screen->post_type ) {
			return false;
		}

		$current = get_post();

		return $current && (int) $current->ID === (int) $page->ID;
	}

	/**
	 * Render whichever notice applies to the current screen.
	 */
	public static function render() {

		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();
		$page   = self::get_page();

		if ( ! $screen || ! $page ) {
			return;
		}

		// On the block editor the notice is raised by enqueue_editor_notice().
		if ( method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() && self::is_page_editor( $screen, $page ) ) {
			return;
		}

		if ( 'publish' !== $page->post_status ) {
			self::render_draft_warning( $screen, $page );
			return;
		}

		self::render_editor_tip( $screen, $page );
	}

	/**
	 * Persistent warning while the page is not published.
	 *
	 * @param \WP_Screen $screen Current screen.
	 * @param \WP_Post   $page   Withdrawal page.
	 */
	private static function render_draft_warning( $screen, $page ) {

		$on_editor = self::is_page_editor( $screen, $page );
		$on_plugin = 'r54b_richiesta' === $screen->post_type || false !== strpos( (string) $screen->id, 'r54b' );

		if ( ! $on_editor && ! $on_plugin && 'dashboard' !== $screen->id ) {
			return;
		}

		// The wizard already shows the page status, and the activation notice
		// carries the same reminder right after activation.
		if ( false !== strpos( (string) $screen->id, 'r54b-setup' ) || get_transient( 'r54b_just_activated' ) ) {
			return;
		}
		?>
		<div class="notice notice-warning r54b-page-notice">
			<p>
				<strong><?php esc_html_e( 'Your withdrawal page is still a draft.', 'conformitico-recesso-54-bis' ); ?></strong>
				<?php esc_html_e( 'Review the texts, delete the exclusion sections that do not apply to your shop (digital content, services, custom or perishable goods, dated accommodation) and publish the page. Then add it to your menu or footer so customers can always find it.', 'conformitico-recesso-54-bis' ); ?>
			</p>
			<p>
				<?php if ( ! $on_editor ) : ?>
					<a href="<?php echo esc_url( get_edit_post_link( $page->ID, 'raw' ) ); ?>" class="button button-primary">
						<?php esc_html_e( 'Review and publish the page', 'conformitico-recesso-54-bis' ); ?>
					</a>
				<?php endif; ?>
				<a href="<?php echo esc_url( Plugin::conformitico_url( 'landing', 'page-notice' ) ); ?>" class="button" target="_blank" rel="noopener">
					<?php esc_html_e( 'Have Conformitico review the texts', 'conformitico-recesso-54-bis' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Dismissible tip on the editor of the published withdrawal page.
	 *
	 * @param \WP_Screen $screen Current screen.
	 * @param \WP_Post   $page   Withdrawal page.
	 */
	private static function render_editor_tip( $screen, $page ) {

		if ( ! self::is_page_editor( $screen, $page ) ) {
			return;
		}

		if ( get_user_meta( get_current_user_id(), self::TIP_META, true ) ) {
			return;
		}

		$dismiss_url = wp_nonce_url( add_query_arg( 'r54b_dismiss_tip', '1' ), 'r54b_dismiss_tip' );
		?>
		<div class="notice notice-info r54b-page-notice">
			<p>
				<strong><?php esc_html_e( 'This is your withdrawal page.', 'conformitico-recesso-54-bis' ); ?></strong>
				<?php esc_html_e( 'Keep the [r54b_form] shortcode: it is the form your customers use. The sections about exclusions are a sample, so keep only the ones that match what you sell. If you are unsure, a lawyer should check them.', 'conformitico-recesso-54-bis' ); ?>
			</p>
			<p>
				<a href="<?php echo esc_url( Plugin::conformitico_url( 'landing', 'page-tip' ) ); ?>" class="button" target="_blank" rel="noopener">
					<?php esc_html_e( 'Have Conformitico review the texts', 'conformitico-recesso-54-bis' ); ?>
				</a>
				<a href="<?php echo esc_url( $dismiss_url ); ?>" class="button-link">
					<?php esc_html_e( 'Do not show this again', 'conformitico-recesso-54-bis' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Raise the draft warning / editor tip inside the block editor.
	 *
	 * Uses the editor's own notices store, because the block editor does not
	 * display markup printed on `admin_notices`.
	 */
	public static function enqueue_editor_notice() {

		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();
		$page   = self::get_page();

		if ( ! $screen || ! $page || ! self::is_page_editor( $screen, $page ) ) {
			return;
		}

		$review_action = array(
			'label' => __( 'Have Conformitico review the texts', 'conformitico-recesso-54-bis' ),
			'url'   => Plugin::conformitico_url( 'landing', 'page-notice-editor' ),
		);

		if ( 'publish' !== $page->post_status ) {

			$notice = array(
				'status'        => 'warning',
				'message'       => __( 'Your withdrawal page is still a draft.', 'conformitico-recesso-54-bis' ) . ' ' . __( 'Review the texts, delete the exclusion sections that do not apply to your shop (digital content, services, custom or perishable goods, dated accommodation) and publish the page. Then add it to your menu or footer so customers can always find it.', 'conformitico-recesso-54-bis' ),
				'isDismissible' => false,
				'actions'       => array( $review_action ),
			);

		} elseif ( ! get_user_meta( get_current_user_id(), self::TIP_META, true ) ) {

			// Built with add_query_arg() rather than wp_nonce_url(): the latter
			// HTML-escapes "&" to "&amp;", which breaks the URL once it is handed to
			// JavaScript as data.
			$dismiss_url = add_query_arg(
				array(
					'post'             => $page->ID,
					'action'           => 'edit',
					'r54b_dismiss_tip' => '1',
					'_wpnonce'         => wp_create_nonce( 'r54b_dismiss_tip' ),
				),
				admin_url( 'post.php' )
			);

			$notice = array(
				'status'        => 'info',
				'message'       => __( 'This is your withdrawal page.', 'conformitico-recesso-54-bis' ) . ' ' . __( 'Keep the [r54b_form] shortcode: it is the form your customers use. The sections about exclusions are a sample, so keep only the ones that match what you sell. If you are unsure, a lawyer should check them.', 'conformitico-recesso-54-bis' ),
				'isDismissible' => true,
				'actions'       => array(
					$review_action,
					array(
						'label' => __( 'Do not show this again', 'conformitico-recesso-54-bis' ),
						'url'   => $dismiss_url,
						'self'  => true,
					),
				),
			);

		} else {
			return;
		}

		wp_register_script( 'r54b-editor-notice', false, array( 'wp-data', 'wp-notices', 'wp-dom-ready' ), R54B_VERSION, true );
		wp_enqueue_script( 'r54b-editor-notice' );

		// External links open in a new tab so the editor (and unsaved changes) stay put.
		$script = '( function ( wp, n ) {'
			. 'wp.domReady( function () {'
			. 'var actions = n.actions.map( function ( a ) {'
			. 'return a.self ? { label: a.label, url: a.url } : { label: a.label, onClick: function () { window.open( a.url, "_blank", "noopener" ); } };'
			. '} );'
			. 'wp.data.dispatch( "core/notices" ).createNotice( n.status, n.message, { id: "r54b-page-notice", isDismissible: n.isDismissible, actions: actions } );'
			. '} );'
			. '} )( window.wp, ' . wp_json_encode( $notice ) . ' );';

		wp_add_inline_script( 'r54b-editor-notice', $script );
	}

	/**
	 * Store the per-user dismissal of the editor tip (nonce and capability checked).
	 */
	public static function maybe_dismiss_tip() {

		if ( ! isset( $_GET['r54b_dismiss_tip'], $_GET['_wpnonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'r54b_dismiss_tip' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		update_user_meta( get_current_user_id(), self::TIP_META, '1' );

		wp_safe_redirect( remove_query_arg( array( 'r54b_dismiss_tip', '_wpnonce' ) ) );
		exit;
	}
}
