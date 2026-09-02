<?php
/**
 * Top-level admin menu and submenu ordering.
 *
 * Replaces the old CPT-rooted menu with a branded "Recesso 54-bis" top-level
 * menu whose first page is the Overview. The withdrawal CPT nests under it via
 * its `show_in_menu` argument, and the other plugin pages (Settings, Export,
 * Audit log, Legal services) attach to the same parent slug. A late pass
 * reorders the submenu deterministically so the layout never depends on the
 * order in which the service classes registered their pages.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the branded top-level menu and keeps the submenu order stable.
 */
class Menu {

	/**
	 * Slug of the branded top-level menu and of the Overview page.
	 */
	const SLUG = 'r54b-overview';

	/**
	 * Inline-SVG menu icon (undo arrow), shared with the former CPT menu.
	 */
	const ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iI2E3YWFhZCIgZD0iTTcgNC41TDEuNSA5IDcgMTMuNVYxMC41aDUuNWEyLjUgMi41IDAgMCAxIDAgNUg3VjE4aDUuNWE1IDUgMCAwIDAgMC0xMEg3VjQuNXoiLz48L3N2Zz4K';

	/**
	 * Register the hooks owned by this service.
	 *
	 * The top-level menu is added at priority 9 so it exists before the other
	 * service classes register their submenus (default priority 10) against it.
	 * The reorder pass runs at priority 999, after every submenu is in place.
	 */
	public static function register() {

		add_action( 'admin_menu', array( self::class, 'register_menu' ), 9 );
		add_action( 'admin_menu', array( self::class, 'reorder_submenus' ), 999 );
	}

	/**
	 * Resolve the admin URL of a plugin page that lives under the top-level menu.
	 *
	 * @param string $slug      Submenu page slug (e.g. 'r54b-settings').
	 * @param array  $extra_args Extra query args to append.
	 * @return string
	 */
	public static function page_url( $slug, $extra_args = array() ) {

		$args = array_merge( array( 'page' => $slug ), (array) $extra_args );

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * URL of the Requests list (the withdrawal CPT).
	 *
	 * @return string
	 */
	public static function requests_url() {

		return admin_url( 'edit.php?post_type=r54b_richiesta' );
	}

	/**
	 * Register the branded top-level menu and rename its auto first submenu.
	 */
	public static function register_menu() {

		add_menu_page(
			__( 'Recesso 54-bis', 'conformitico-recesso-54-bis' ),
			__( 'Recesso 54-bis', 'conformitico-recesso-54-bis' ),
			'edit_r54b_richieste',
			self::SLUG,
			array( Overview::class, 'render' ),
			self::ICON
		);

		// First-submenu rename trick: without a submenu whose slug equals the
		// parent slug, WordPress labels the auto-generated first item with the
		// branded menu title, producing "Recesso 54-bis › Recesso 54-bis".
		add_submenu_page(
			self::SLUG,
			__( 'Overview', 'conformitico-recesso-54-bis' ),
			__( 'Overview', 'conformitico-recesso-54-bis' ),
			'edit_r54b_richieste',
			self::SLUG,
			array( Overview::class, 'render' )
		);

		// The withdrawal CPT ("Requests") is attached automatically by core via
		// its show_in_menu => 'r54b-overview' argument, so it is not added here.
	}

	/**
	 * Sort the top-level submenu into a deterministic, human-friendly order.
	 *
	 * Core adds the CPT submenu and the plugin pages in a registration order we
	 * do not control, so we re-sort by an explicit slug → weight map. Unknown
	 * entries keep their relative order at the end.
	 */
	public static function reorder_submenus() {

		global $submenu;

		if ( empty( $submenu[ self::SLUG ] ) || ! is_array( $submenu[ self::SLUG ] ) ) {
			return;
		}

		$weights = array(
			self::SLUG                          => 0,  // Overview.
			'edit.php?post_type=r54b_richiesta' => 10, // Requests (CPT list).
			'r54b-settings'                     => 20,
			'r54b-audit-log'                    => 40,
			'r54b-conformitico'                 => 50,
		);

		$items = $submenu[ self::SLUG ];

		// Decorate with original index so the sort is stable for unknown slugs.
		$decorated = array();
		foreach ( $items as $index => $item ) {
			$slug        = isset( $item[2] ) ? $item[2] : '';
			$weight      = isset( $weights[ $slug ] ) ? $weights[ $slug ] : 900 + $index;
			$decorated[] = array( $weight, $index, $item );
		}

		usort(
			$decorated,
			static function ( $a, $b ) {
				$primary = $a[0] <=> $b[0];
				return 0 !== $primary ? $primary : ( $a[1] <=> $b[1] );
			}
		);

		$submenu[ self::SLUG ] = array_map( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reordering our own submenu, a documented admin-menu pattern.
			static function ( $entry ) {
				return $entry[2];
			},
			$decorated
		);
	}
}
