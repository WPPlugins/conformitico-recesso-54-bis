<?php
/**
 * Custom Post Type to log withdrawal requests, plus its scoped capabilities.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the withdrawal request CPT, its custom status and the dedicated
 * capabilities that scope access to the personal data it stores.
 */
class PostType {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'init', array( self::class, 'register_cpt' ) );
		add_action( 'init', array( self::class, 'register_status' ) );
		add_action( 'update_option_r54b_manager_roles', array( self::class, 'sync_manager_roles' ) );
		add_action( 'add_option_r54b_manager_roles', array( self::class, 'sync_manager_roles' ) );
	}

	/**
	 * Register the withdrawal CPT used to store every request received.
	 *
	 * It is non-public, only visible in the admin area, so logs cannot be
	 * crawled or accessed from the frontend.
	 */
	public static function register_cpt() {

		$labels = array(
			'name'                  => _x( 'Withdrawals', 'post type general name', 'conformitico-recesso-54-bis' ),
			'singular_name'         => _x( 'Withdrawal', 'post type singular name', 'conformitico-recesso-54-bis' ),
			'menu_name'             => _x( 'Requests', 'admin menu', 'conformitico-recesso-54-bis' ),
			'name_admin_bar'        => _x( 'Withdrawal', 'add new on admin bar', 'conformitico-recesso-54-bis' ),
			'all_items'             => __( 'Requests', 'conformitico-recesso-54-bis' ),
			'edit_item'             => __( 'Edit withdrawal', 'conformitico-recesso-54-bis' ),
			'new_item'              => __( 'New withdrawal', 'conformitico-recesso-54-bis' ),
			'view_item'             => __( 'View withdrawal', 'conformitico-recesso-54-bis' ),
			'view_items'            => __( 'View withdrawals', 'conformitico-recesso-54-bis' ),
			'search_items'          => __( 'Search withdrawals', 'conformitico-recesso-54-bis' ),
			'not_found'             => __( 'No withdrawals found.', 'conformitico-recesso-54-bis' ),
			'not_found_in_trash'    => __( 'No withdrawals in Trash.', 'conformitico-recesso-54-bis' ),
			'filter_items_list'     => __( 'Filter withdrawals list', 'conformitico-recesso-54-bis' ),
			'items_list_navigation' => __( 'Withdrawals list navigation', 'conformitico-recesso-54-bis' ),
			'items_list'            => __( 'Withdrawals list', 'conformitico-recesso-54-bis' ),
		);

		$args = array(
			'labels'             => $labels,
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			// Nest the request list under the branded "Recesso 54-bis" top-level
			// menu (registered by Admin\Menu) instead of owning its own menu.
			'show_in_menu'       => 'r54b-overview',
			'show_in_rest'       => false,
			'query_var'          => false,
			'rewrite'            => false,
			'capability_type'    => array( 'r54b_richiesta', 'r54b_richieste' ),
			'capabilities'       => array(
				'create_posts' => 'do_not_allow', // Only created via the frontend form.
			),
			'map_meta_cap'       => true,
			'has_archive'        => false,
			'hierarchical'       => false,
			'supports'           => array( 'title' ),
		);

		register_post_type( 'r54b_richiesta', $args );
	}

	/**
	 * Register a custom status for processed withdrawals.
	 */
	public static function register_status() {

		register_post_status(
			'r54b_processata',
			array(
				'label'                     => _x( 'Processed', 'withdrawal status', 'conformitico-recesso-54-bis' ),
				'public'                    => false,
				'internal'                  => false,
				'protected'                 => true,
				'show_in_admin_status_list' => true,
				'show_in_admin_all_list'    => true,
				/* translators: %s: number of items. */
				'label_count'               => _n_noop(
					'Processed <span class="count">(%s)</span>',
					'Processed <span class="count">(%s)</span>',
					'conformitico-recesso-54-bis'
				),
			)
		);
	}

	/**
	 * Primitive capabilities that govern the withdrawal CPT.
	 *
	 * Granted to the administrator (always) and to the roles the admin selects in
	 * the Permissions section, so access to requests (which hold personal data) is
	 * scoped instead of riding on the generic `edit_others_posts` capability.
	 *
	 * @return array<int, string>
	 */
	public static function get_manager_caps() {

		return array(
			'edit_r54b_richieste',
			'edit_others_r54b_richieste',
			'edit_published_r54b_richieste',
			'edit_private_r54b_richieste',
			'read_private_r54b_richieste',
			'publish_r54b_richieste',
			'delete_r54b_richieste',
			'delete_others_r54b_richieste',
			'delete_published_r54b_richieste',
			'delete_private_r54b_richieste',
		);
	}

	/**
	 * Roles (other than administrator) that could manage requests before this
	 * dedicated capability existed, i.e. those holding `edit_others_posts`.
	 *
	 * Used to seed the Permissions option on upgrade so existing setups keep the
	 * access they had instead of being silently locked out.
	 *
	 * @return array<int, string>
	 */
	public static function detect_legacy_manager_roles() {

		$roles = array();

		if ( ! function_exists( 'wp_roles' ) ) {
			return $roles;
		}

		foreach ( array_keys( wp_roles()->roles ) as $slug ) {

			if ( 'administrator' === $slug ) {
				continue;
			}

			$role_obj = get_role( $slug );

			if ( $role_obj && $role_obj->has_cap( 'edit_others_posts' ) ) {
				$roles[] = $slug;
			}
		}

		return $roles;
	}

	/**
	 * Grant the CPT capabilities to the selected roles and remove them from the rest.
	 *
	 * The administrator is skipped here (always granted in self::setup_capabilities)
	 * so it can never be locked out. Idempotent: safe to call on every save or upgrade.
	 *
	 * @param array<int, string> $roles Role slugs allowed to manage requests.
	 */
	public static function apply_manager_roles( $roles ) {

		if ( ! function_exists( 'wp_roles' ) ) {
			return;
		}

		$caps  = self::get_manager_caps();
		$roles = array_map( 'sanitize_key', (array) $roles );

		foreach ( array_keys( wp_roles()->roles ) as $slug ) {

			if ( 'administrator' === $slug ) {
				continue;
			}

			$role_obj = get_role( $slug );

			if ( ! $role_obj ) {
				continue;
			}

			$grant = in_array( $slug, $roles, true );

			foreach ( $caps as $cap ) {
				if ( $grant ) {
					$role_obj->add_cap( $cap );
				} else {
					$role_obj->remove_cap( $cap );
				}
			}
		}
	}

	/**
	 * Ensure the administrator always holds the CPT capabilities and apply the
	 * configured manager roles.
	 *
	 * The first time it runs it seeds the Permissions option: on a fresh install
	 * ($seed_from_existing = false) it stays admin-only; on an upgrade from a version
	 * that used generic post caps ($seed_from_existing = true) it seeds the roles
	 * that could see requests before, so nobody loses access on update and the admin
	 * can then tighten it. A one-shot flag keeps later upgrades from re-seeding.
	 *
	 * @param bool $seed_from_existing Whether to seed the option from legacy roles.
	 */
	public static function setup_capabilities( $seed_from_existing = false ) {

		$admin = get_role( 'administrator' );

		if ( $admin ) {
			foreach ( self::get_manager_caps() as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		if ( '' === (string) get_option( 'r54b_caps_setup_done', '' ) ) {

			$seed = $seed_from_existing ? self::detect_legacy_manager_roles() : array();

			update_option( 'r54b_manager_roles', $seed );
			update_option( 'r54b_caps_setup_done', '1' );
		}

		self::apply_manager_roles( (array) get_option( 'r54b_manager_roles', array() ) );
	}

	/**
	 * Re-apply the manager roles whenever the Permissions option changes.
	 *
	 * Hooked to both add_ and update_option so it fires on the first save too; it
	 * reads the fresh value so the hook signatures do not matter.
	 */
	public static function sync_manager_roles() {

		self::apply_manager_roles( (array) get_option( 'r54b_manager_roles', array() ) );
	}
}
