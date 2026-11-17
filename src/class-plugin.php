<?php
/**
 * Plugin bootstrap: wires the service classes and the plugin lifecycle.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central bootstrap. Instantiates the service classes and owns the
 * activation/deactivation lifecycle plus a few cross-cutting helpers.
 */
class Plugin {

	/**
	 * Register every service and the plugin's own cross-cutting hooks.
	 */
	public static function boot() {

		// Form and Emails are helper-only classes (no hooks of their own); they
		// are autoloaded on demand by the services that call them.
		PostType::register();
		AuditLog::register();
		Assets::register();
		Shortcodes::register();
		Block::register();
		SubmissionHandler::register();
		ReceiptVerify::register();
		RefundDeadlines::register();
		ReturnTracking::register();
		Settings::register();
		Exclusions::register();
		Annex::register();
		Privacy::register();

		WooCommerce\Integration::register();
		WooCommerce\CheckoutConsent::register();
		WooCommerce\BlockCheckoutConsent::register();
		WooCommerce\ConsentEmail::register();
		WooCommerce\EmailNotice::register();
		WooCommerce\Refunds::register();

		Admin\Menu::register();
		Admin\SetupWizard::register();
		Admin\Columns::register();
		Admin\Metaboxes::register();
		Admin\BulkActions::register();
		Admin\Export::register();
		Admin\Dashboard::register();
		Admin\Branding::register();
		Admin\Receipt::register();
		Admin\AuditLogPage::register();
		Admin\Conformitico::register();
		Admin\ConformiticoPage::register();
		Admin\PageNotice::register();

		self::register();
	}

	/**
	 * Cross-cutting hooks owned by the bootstrap itself.
	 */
	public static function register() {

		add_action( 'init', array( self::class, 'maybe_flush_rewrite_rules' ), 100 );
		add_action( 'before_woocommerce_init', array( self::class, 'declare_hpos_compatibility' ) );
		add_filter( 'plugin_action_links_' . R54B_BASENAME, array( self::class, 'plugin_action_links' ) );
		add_action( 'admin_notices', array( self::class, 'activation_notice' ) );
	}

	/**
	 * Activation hook: register the CPT/endpoint, set capabilities and create the
	 * default withdrawal page.
	 *
	 * Note: the text domain is loaded automatically by WordPress (just-in-time
	 * translation loading, since WP 4.6) from the bundled /languages folder and
	 * from WordPress.org language packs, so no explicit load_plugin_textdomain()
	 * call is needed.
	 */
	public static function activate() {

		// Register the CPT and the WooCommerce My Account "withdrawal" endpoint
		// BEFORE flushing rewrite rules. Both register on the `init` hook
		// during normal page loads, but `init` does not run during activation
		// hooks, so we have to call them explicitly here. Otherwise the flush
		// would persist a rewrite ruleset without our endpoint, leading to a
		// 404 on /my-account/withdrawal/.
		PostType::register_cpt();
		WooCommerce\Integration::register_wc_endpoint();
		flush_rewrite_rules();

		// Create the immutable audit-log table.
		AuditLog::create_table();

		// Scope the request CPT to the administrator by granting the dedicated
		// capabilities. On a fresh install only the administrator gets them; the
		// admin opts other roles in from the Permissions section.
		PostType::setup_capabilities( false );

		// Track the version we just installed so subsequent updates can detect
		// schema changes that require another flush_rewrite_rules() pass.
		update_option( 'r54b_version', R54B_VERSION );

		// Trigger the welcome notice on the next admin page load.
		set_transient( 'r54b_just_activated', 1, MINUTE_IN_SECONDS );

		// Create the withdrawal page if it does not exist yet. It is created as a
		// DRAFT on purpose: the shop owner must review the legal texts (and delete
		// the exclusion sections that do not apply) before it goes public.
		$page_id = (int) get_option( 'r54b_page_id', 0 );

		if ( ! $page_id || ! get_post( $page_id ) ) {

			$h2_right = __( 'Your 14-day right of withdrawal', 'conformitico-recesso-54-bis' );
			$p_right  = __( 'You have a 14-day withdrawal period from the moment you receive your order to cancel your purchase, without giving any reason and without penalty, as established by EU Directive 2023/2673 and the consumer protection laws applicable in your country.', 'conformitico-recesso-54-bis' );

			$h2_how = __( 'How to exercise it', 'conformitico-recesso-54-bis' );
			$p_how  = __( 'Fill in the form below. You will receive an automatic confirmation by email once your request is registered. The refund will be processed within the legal deadline that applies to your purchase.', 'conformitico-recesso-54-bis' );

			$h2_excl = __( 'When the right of withdrawal does not apply', 'conformitico-recesso-54-bis' );
			$p_excl  = __( 'EU Directive 2011/83/EU lists several categories of goods and services excluded from the 14-day right of withdrawal. The sections below describe the main cases that may apply to purchases made in this shop.', 'conformitico-recesso-54-bis' );

			$h3_digital = __( 'Digital content downloaded with your express consent', 'conformitico-recesso-54-bis' );
			$p_digital  = __( 'When you purchase digital content (downloadable files, streamed videos, online courses with immediate access, software licences, etc.) and expressly request its immediate supply, acknowledging that you lose the withdrawal right by doing so, the 14-day withdrawal period no longer applies (Art. 16(m) of Directive 2011/83/EU). The express consent is collected at checkout.', 'conformitico-recesso-54-bis' );

			$h3_service = __( 'Services started during the withdrawal period at your request', 'conformitico-recesso-54-bis' );
			$p_service  = __( 'When you ask us to start providing a service before the 14-day withdrawal period has expired, you may still withdraw, but you owe us a pro-rated amount for the work already performed (Art. 14(4)(a) of Directive 2011/83/EU). Your express request is collected at checkout.', 'conformitico-recesso-54-bis' );

			$h3_goods = __( 'Custom-made, perishable, hygiene-sealed or sealed media items', 'conformitico-recesso-54-bis' );
			$p_goods  = __( 'Items made to your specifications or clearly personalised, goods likely to deteriorate or expire rapidly (perishables), items sealed for hygiene or health protection and unsealed after delivery, and sealed audio, video or software recordings unsealed after delivery are excluded from the right of withdrawal (Art. 16(a), (c), (d), (e), (i) of Directive 2011/83/EU).', 'conformitico-recesso-54-bis' );

			$h3_dated = __( 'Dated accommodation, rentals, catering or leisure services', 'conformitico-recesso-54-bis' );
			$p_dated  = __( 'Services tied to a specific date or period of performance, accommodation other than for residential purpose (hotels, vacation rentals), vehicle rental, transport of goods, catering and leisure services such as event tickets, are excluded from the right of withdrawal (Art. 16(l) of Directive 2011/83/EU).', 'conformitico-recesso-54-bis' );

			$blocks = array(
				sprintf( "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">%s</h2>\n<!-- /wp:heading -->", esc_html( $h2_right ) ),
				sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", esc_html( $p_right ) ),
				sprintf( "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">%s</h2>\n<!-- /wp:heading -->", esc_html( $h2_how ) ),
				sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", esc_html( $p_how ) ),
				sprintf( "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">%s</h2>\n<!-- /wp:heading -->", esc_html( $h2_excl ) ),
				sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", esc_html( $p_excl ) ),
				sprintf( "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">%s</h3>\n<!-- /wp:heading -->", esc_html( $h3_digital ) ),
				sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", esc_html( $p_digital ) ),
				sprintf( "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">%s</h3>\n<!-- /wp:heading -->", esc_html( $h3_service ) ),
				sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", esc_html( $p_service ) ),
				sprintf( "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">%s</h3>\n<!-- /wp:heading -->", esc_html( $h3_goods ) ),
				sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", esc_html( $p_goods ) ),
				sprintf( "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">%s</h3>\n<!-- /wp:heading -->", esc_html( $h3_dated ) ),
				sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", esc_html( $p_dated ) ),
				'<!-- wp:shortcode -->[r54b_form]<!-- /wp:shortcode -->',
			);

			$content = implode( "\n\n", $blocks );

			$new_page_id = wp_insert_post(
				array(
					'post_title'   => __( 'Right of withdrawal', 'conformitico-recesso-54-bis' ),
					'post_content' => $content,
					'post_status'  => 'draft',
					'post_type'    => 'page',
					'post_author'  => get_current_user_id(),
				),
				true
			);

			if ( ! is_wp_error( $new_page_id ) ) {
				update_option( 'r54b_page_id', $new_page_id );
			}
		}
	}

	/**
	 * Deactivation hook.
	 */
	public static function deactivate() {
		flush_rewrite_rules();
	}

	/**
	 * Flush rewrite rules once after a plugin upgrade.
	 *
	 * Runs at init priority 100 (after add_rewrite_endpoint registers our
	 * endpoint at default priority 10), so the new ruleset includes the
	 * My Account withdrawal endpoint. Only triggers when the stored version
	 * differs from the running version, so we never pay the cost on regular
	 * requests.
	 */
	public static function maybe_flush_rewrite_rules() {

		if ( get_option( 'r54b_version' ) === R54B_VERSION ) {
			return;
		}

		flush_rewrite_rules();

		// Set up the scoped CPT capabilities on upgrade.
		PostType::setup_capabilities( true );

		// Create/upgrade the audit-log table when its schema version changed.
		AuditLog::maybe_create_table();

		update_option( 'r54b_version', R54B_VERSION );
	}

	/**
	 * Declare WooCommerce HPOS compatibility.
	 */
	public static function declare_hpos_compatibility() {

		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				R54B_FILE,
				true
			);
		}
	}

	/**
	 * Resolve a Conformitico destination URL for a marketing touchpoint.
	 *
	 * Single source of truth for every CTA in the plugin: pass 'services' for the
	 * services/landing page or 'contact' for the contact/quote page. The result is
	 * filterable so the URLs can be changed without touching the touchpoints.
	 *
	 * Every link carries UTM parameters so the site owner of Conformitico can tell
	 * which touchpoint of the plugin a visit came from. Nothing is sent by the
	 * plugin itself: these are plain query arguments on an outbound link.
	 *
	 * @param string $context 'services' (site), 'contact', or 'landing' (conversion page with form).
	 * @param string $content Optional touchpoint identifier, sent as utm_content (e.g. 'page-notice').
	 * @return string
	 */
	public static function conformitico_url( $context = 'services', $content = '' ) {

		switch ( $context ) {
			case 'contact':
				$url = R54B_CONFORMITICO_CONTACT_URL;
				break;
			case 'landing':
				$url = R54B_CONFORMITICO_LANDING_URL;
				break;
			default:
				$url = R54B_CONFORMITICO_URL;
				break;
		}

		$utm = array(
			'utm_source'   => 'wp-plugin',
			'utm_medium'   => is_admin() ? 'admin' : 'frontend',
			'utm_campaign' => 'recesso-54-bis',
		);

		if ( '' !== $content ) {
			$utm['utm_content'] = sanitize_key( $content );
		}

		$url = add_query_arg( $utm, $url );

		/**
		 * Filter a Conformitico destination URL.
		 *
		 * @param string $url     Default URL for the given context (UTM parameters included).
		 * @param string $context Requested context ('services'|'contact'|'landing').
		 */
		return esc_url_raw( (string) apply_filters( 'r54b_conformitico_url', $url, $context ) );
	}

	/**
	 * Resolve the URL of the settings page.
	 *
	 * @return string
	 */
	public static function get_settings_url() {

		return admin_url( 'admin.php?page=r54b-settings' );
	}

	/**
	 * Resolve the ID of the configured withdrawal page for the current language.
	 *
	 * Reads the canonical page stored in `r54b_page_id` and, on a multilingual
	 * site, maps it to its translation in the active language. Polylang
	 * (`pll_get_post()`) and WPML (the `wpml_object_id` filter) are both
	 * supported; with no multilingual plugin the canonical ID is returned
	 * unchanged, so this is a no-op on single-language sites.
	 *
	 * @return int Resolved page ID, or 0 when none is configured.
	 */
	public static function get_page_id() {

		$page_id = (int) get_option( 'r54b_page_id', 0 );

		if ( ! $page_id ) {
			return 0;
		}

		// Polylang: use the translation in the current language when it exists,
		// otherwise fall back to the canonical page.
		if ( function_exists( 'pll_get_post' ) ) {

			$translated = (int) pll_get_post( $page_id );

			return $translated ? $translated : $page_id;
		}

		// WPML: the filter returns the canonical ID itself when no translation
		// exists (fourth argument true), so the result is always usable.
		if ( has_filter( 'wpml_object_id' ) ) {

			$translated = (int) apply_filters( 'wpml_object_id', $page_id, 'page', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Consuming WPML's own documented filter, not a hook defined by this plugin.

			return $translated ? $translated : $page_id;
		}

		return $page_id;
	}

	/**
	 * Permalink of the withdrawal page, but only when it is publicly reachable.
	 *
	 * The page is created as a draft, so every front-end or email link must go
	 * through this helper: linking a draft would send customers to a 404.
	 *
	 * @return string Permalink, or an empty string when the page is missing or not published.
	 */
	public static function get_public_page_url() {

		$page_id = self::get_page_id();

		if ( ! $page_id || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}

		$url = get_permalink( $page_id );

		return $url ? (string) $url : '';
	}

	/**
	 * Add quick links (Settings, Withdrawals) to the plugin row in Plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public static function plugin_action_links( $links ) {

		$custom = array(
			'settings'    => sprintf(
				'<a href="%s">%s</a>',
				esc_url( self::get_settings_url() ),
				esc_html__( 'Settings', 'conformitico-recesso-54-bis' )
			),
			'withdrawals' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'edit.php?post_type=r54b_richiesta' ) ),
				esc_html__( 'Withdrawals', 'conformitico-recesso-54-bis' )
			),
		);

		return array_merge( $custom, $links );
	}

	/**
	 * Show a one-time admin notice right after the plugin is activated.
	 */
	public static function activation_notice() {

		if ( ! get_transient( 'r54b_just_activated' ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		delete_transient( 'r54b_just_activated' );

		$wc_active = class_exists( 'WooCommerce' );
		$page_id   = (int) get_option( 'r54b_page_id', 0 );
		$page      = ( $page_id && get_post( $page_id ) ) ? get_post( $page_id ) : null;
		$is_draft  = $page && 'publish' !== $page->post_status;
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<strong><?php esc_html_e( 'Recesso 54-bis is active and already working.', 'conformitico-recesso-54-bis' ); ?></strong>
			</p>
			<?php if ( $wc_active ) : ?>
				<p>
					<?php
					$statuses = (array) get_option( 'r54b_allowed_statuses', array( 'processing', 'completed' ) );
					$labels   = array_map( 'wc_get_order_status_name', $statuses );

					printf(
						/* translators: %s: comma-separated list of eligible order status labels. */
						esc_html__( 'The "Withdraw from contract" button is live in My Account for orders in the following statuses: %s.', 'conformitico-recesso-54-bis' ),
						esc_html( implode( ', ', $labels ) )
					);
					?>
				</p>
			<?php elseif ( ! $page ) : ?>
				<p><?php esc_html_e( 'Recesso 54-bis is ready to use.', 'conformitico-recesso-54-bis' ); ?></p>
			<?php endif; ?>

			<?php if ( $is_draft ) : ?>
				<p>
					<strong><?php esc_html_e( 'Next step:', 'conformitico-recesso-54-bis' ); ?></strong>
					<?php
					printf(
						/* translators: %s: withdrawal page title. */
						esc_html__( 'we prepared the page "%s" as a draft. Review the texts, adapt them to your shop and publish it. Nothing is visible to your customers until you do.', 'conformitico-recesso-54-bis' ),
						esc_html( get_the_title( $page ) )
					);
					?>
				</p>
			<?php elseif ( $page ) : ?>
				<p>
					<?php
					printf(
						/* translators: %s: withdrawal page title. */
						esc_html__( 'The withdrawal form is published on the page "%s".', 'conformitico-recesso-54-bis' ),
						esc_html( get_the_title( $page ) )
					);
					?>
				</p>
			<?php endif; ?>

			<p>
				<?php
				esc_html_e( 'Optional: a two-step quick setup lets you confirm the notification email and the eligible order statuses. Everything else is pre-configured and adjustable later under Settings.', 'conformitico-recesso-54-bis' );
				?>
			</p>
			<p>
				<?php if ( $is_draft ) : ?>
					<a href="<?php echo esc_url( get_edit_post_link( $page->ID, 'raw' ) ); ?>" class="button button-primary">
						<?php esc_html_e( 'Review and publish the page', 'conformitico-recesso-54-bis' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=r54b-setup' ) ); ?>" class="button">
						<?php esc_html_e( 'Quick setup (2 steps)', 'conformitico-recesso-54-bis' ); ?>
					</a>
				<?php else : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=r54b-setup' ) ); ?>" class="button button-primary">
						<?php esc_html_e( 'Quick setup (2 steps)', 'conformitico-recesso-54-bis' ); ?>
					</a>
					<?php if ( $page ) : ?>
						<a href="<?php echo esc_url( get_permalink( $page ) ); ?>" class="button" target="_blank" rel="noopener">
							<?php esc_html_e( 'View withdrawal page', 'conformitico-recesso-54-bis' ); ?>
						</a>
					<?php endif; ?>
				<?php endif; ?>
				<a href="<?php echo esc_url( self::get_settings_url() ); ?>" class="button">
					<?php esc_html_e( 'Open settings', 'conformitico-recesso-54-bis' ); ?>
				</a>
			</p>
		</div>
		<?php
	}
}
