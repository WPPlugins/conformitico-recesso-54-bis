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
	 * Inline-SVG menu icon: the plugin's own mark (circular arrow + check, as in
	 * .wordpress-org/icon.svg) outlined as fills only, so WordPress' svg-painter
	 * can recolour it with the admin colour scheme.
	 */
	const ICON = 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjQ4LjAgNDIuNCAxNzYuMCAxNzYuMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik0xMDcuOCA3Ny45IDEwNS4yIDc5LjEgMTAyLjYgODAuMyAxMDAuMiA4MS43IDk3LjggODMuMiA5NS41IDg0LjkgOTMuMyA4Ni42IDkxLjIgODguNSA4OS4yIDkwLjUgODcuMiA5Mi42IDg1LjQgOTQuOCA4My44IDk3LjAgODIuMiA5OS40IDgwLjggMTAxLjggNzkuNSAxMDQuMyA3OC4zIDEwNi45IDc3LjMgMTA5LjUgNzYuNCAxMTIuMiA3NS42IDExNC45IDc1LjAgMTE3LjcgNzQuNSAxMjAuNSA3NC4yIDEyMy4zIDc0LjAgMTI2LjEgNzQuMCAxMjguOSA3NC4xIDEzMS44IDc0LjQgMTM0LjYgNzQuOCAxMzcuNCA3NS40IDE0MC4xIDc2LjEgMTQyLjkgNzYuOSAxNDUuNiA3Ny45IDE0OC4yIDc5LjEgMTUwLjggODAuMyAxNTMuNCA4MS43IDE1NS44IDgzLjIgMTU4LjIgODQuOSAxNjAuNSA4Ni42IDE2Mi43IDg4LjUgMTY0LjggOTAuNSAxNjYuOCA5Mi42IDE2OC44IDk0LjggMTcwLjYgOTcuMCAxNzIuMiA5OS40IDE3My44IDEwMS44IDE3NS4yIDEwNC4zIDE3Ni41IDEwNi45IDE3Ny43IDEwOS41IDE3OC43IDExMi4yIDE3OS42IDExNC45IDE4MC40IDExNy43IDE4MS4wIDEyMC41IDE4MS41IDEyMy4zIDE4MS44IDEyNi4xIDE4Mi4wIDEyOC45IDE4Mi4wIDEzMS44IDE4MS45IDEzNC42IDE4MS42IDEzNy40IDE4MS4yIDE0MC4xIDE4MC42IDE0Mi45IDE3OS45IDE0NS42IDE3OS4xIDE0OC4yIDE3OC4xIDE1MC44IDE3Ni45IDE1My40IDE3NS43IDE1NS44IDE3NC4zIDE1OC4yIDE3Mi44IDE2MC41IDE3MS4xIDE2Mi43IDE2OS40IDE2NC44IDE2Ny41IDE2Ni44IDE2NS41IDE2OC44IDE2My40IDE3MC42IDE2MS4yIDE3Mi4yIDE1OS4wIDE3My44IDE1Ni42IDE3NS4yIDE1NC4yIDE3Ni41IDE1MS43IDE3Ny43IDE0OS4xIDE3OC43IDE0Ni41IDE3OS42IDE0My44IDE4MC40IDE0MS4xIDE4MS4wIDEzOC4zIDE4MS41IDEzNS41IDE4MS44IDEzMi43IDE4Mi4wIDEyOS45IDE4Mi4wIDEyNy4xIDE4MS45IDEyNC4yIDE4MS42IDEyMS40IDE4MS4yIDExOC42IDE4MC42IDExNS45IDE3OS45IDExMy4xIDE3OS4xIDExMC40IDE3OC4xIDEwNy44IDIwMC4zIDk4LjggMjAxLjggMTAyLjYgMjAzLjAgMTA2LjUgMjA0LjAgMTEwLjUgMjA0LjggMTE0LjUgMjA1LjQgMTE4LjUgMjA1LjggMTIyLjYgMjA2LjAgMTI2LjYgMjA2LjAgMTMwLjcgMjA1LjcgMTM0LjggMjA1LjIgMTM4LjkgMjA0LjYgMTQyLjkgMjAzLjcgMTQ2LjkgMjAyLjYgMTUwLjggMjAxLjMgMTU0LjcgMTk5LjggMTU4LjUgMTk4LjEgMTYyLjIgMTk2LjIgMTY1LjggMTk0LjEgMTY5LjMgMTkxLjkgMTcyLjcgMTg5LjUgMTc2LjAgMTg2LjkgMTc5LjIgMTg0LjEgMTgyLjIgMTgxLjIgMTg1LjAgMTc4LjEgMTg3LjggMTc0LjkgMTkwLjMgMTcxLjYgMTkyLjcgMTY4LjIgMTk0LjkgMTY0LjYgMTk2LjkgMTYxLjAgMTk4LjcgMTU3LjIgMjAwLjMgMTUzLjQgMjAxLjggMTQ5LjUgMjAzLjAgMTQ1LjUgMjA0LjAgMTQxLjUgMjA0LjggMTM3LjUgMjA1LjQgMTMzLjQgMjA1LjggMTI5LjQgMjA2LjAgMTI1LjMgMjA2LjAgMTIxLjIgMjA1LjcgMTE3LjEgMjA1LjIgMTEzLjEgMjA0LjYgMTA5LjEgMjAzLjcgMTA1LjIgMjAyLjYgMTAxLjMgMjAxLjMgOTcuNSAxOTkuOCA5My44IDE5OC4xIDkwLjIgMTk2LjIgODYuNyAxOTQuMSA4My4zIDE5MS45IDgwLjAgMTg5LjUgNzYuOCAxODYuOSA3My44IDE4NC4xIDcxLjAgMTgxLjIgNjguMiAxNzguMSA2NS43IDE3NC45IDYzLjMgMTcxLjYgNjEuMSAxNjguMiA1OS4xIDE2NC42IDU3LjMgMTYxLjAgNTUuNyAxNTcuMiA1NC4yIDE1My40IDUzLjAgMTQ5LjUgNTIuMCAxNDUuNSA1MS4yIDE0MS41IDUwLjYgMTM3LjUgNTAuMiAxMzMuNCA1MC4wIDEyOS40IDUwLjAgMTI1LjMgNTAuMyAxMjEuMiA1MC44IDExNy4xIDUxLjQgMTEzLjEgNTIuMyAxMDkuMSA1My40IDEwNS4yIDU0LjcgMTAxLjMgNTYuMiA5Ny41IDU3LjkgOTMuOCA1OS44IDkwLjIgNjEuOSA4Ni43IDY0LjEgODMuMyA2Ni41IDgwLjAgNjkuMSA3Ni44IDcxLjkgNzMuOCA3NC44IDcxLjAgNzcuOSA2OC4yIDgxLjEgNjUuNyA4NC40IDYzLjMgODcuOCA2MS4xIDkxLjQgNTkuMSA5NS4wIDU3LjMgOTguOCA1NS43WiBNMTE1LjMgNjYuOCAxMTUuMCA2OS4xIDExNC40IDcxLjQgMTEzLjMgNzMuNSAxMTEuOCA3NS4zIDEwOS45IDc2LjggMTA3LjkgNzcuOSAxMDUuNiA3OC42IDEwMy4zIDc4LjggMTAwLjkgNzguNiA5OC43IDc3LjkgOTYuNiA3Ni44IDk0LjggNzUuMyA5My4zIDczLjUgOTIuMiA3MS40IDkxLjUgNjkuMSA5MS4zIDY2LjggOTEuNSA2NC41IDkyLjIgNjIuMiA5My4zIDYwLjEgOTQuOCA1OC4zIDk2LjYgNTYuOCA5OC43IDU1LjcgMTAwLjkgNTUuMCAxMDMuMyA1NC44IDEwNS42IDU1LjAgMTA3LjkgNTUuNyAxMDkuOSA1Ni44IDExMS44IDU4LjMgMTEzLjMgNjAuMSAxMTQuNCA2Mi4yIDExNS4wIDY0LjVaIE0xNjIuNyAxMjMuMSAxNzUuMCA2OC4wIDIyMi4wIDk5LjFaIE0xMTMuOCAxMjEuMiAxMjkuOCAxMzcuMiAxMTQuMiAxNTIuOCA5OC4yIDEzNi44WiBNMTE3LjAgMTI5LjAgMTE2LjggMTMxLjEgMTE2LjIgMTMzLjIgMTE1LjEgMTM1LjEgMTEzLjggMTM2LjggMTEyLjEgMTM4LjEgMTEwLjIgMTM5LjIgMTA4LjEgMTM5LjggMTA2LjAgMTQwLjAgMTAzLjkgMTM5LjggMTAxLjggMTM5LjIgOTkuOSAxMzguMSA5OC4yIDEzNi44IDk2LjkgMTM1LjEgOTUuOCAxMzMuMiA5NS4yIDEzMS4xIDk1LjAgMTI5LjAgOTUuMiAxMjYuOSA5NS44IDEyNC44IDk2LjkgMTIyLjkgOTguMiAxMjEuMiA5OS45IDExOS45IDEwMS44IDExOC44IDEwMy45IDExOC4yIDEwNi4wIDExOC4wIDEwOC4xIDExOC4yIDExMC4yIDExOC44IDExMi4xIDExOS45IDExMy44IDEyMS4yIDExNS4xIDEyMi45IDExNi4yIDEyNC44IDExNi44IDEyNi45WiBNMTMzLjAgMTQ1LjAgMTMyLjggMTQ3LjEgMTMyLjIgMTQ5LjIgMTMxLjEgMTUxLjEgMTI5LjggMTUyLjggMTI4LjEgMTU0LjEgMTI2LjIgMTU1LjIgMTI0LjEgMTU1LjggMTIyLjAgMTU2LjAgMTE5LjkgMTU1LjggMTE3LjggMTU1LjIgMTE1LjkgMTU0LjEgMTE0LjIgMTUyLjggMTEyLjkgMTUxLjEgMTExLjggMTQ5LjIgMTExLjIgMTQ3LjEgMTExLjAgMTQ1LjAgMTExLjIgMTQyLjkgMTExLjggMTQwLjggMTEyLjkgMTM4LjkgMTE0LjIgMTM3LjIgMTE1LjkgMTM1LjkgMTE3LjggMTM0LjggMTE5LjkgMTM0LjIgMTIyLjAgMTM0LjAgMTI0LjEgMTM0LjIgMTI2LjIgMTM0LjggMTI4LjEgMTM1LjkgMTI5LjggMTM3LjIgMTMxLjEgMTM4LjkgMTMyLjIgMTQwLjggMTMyLjggMTQyLjlaIE0xMTMuNiAxMzcuOSAxNDAuNiAxMDUuOSAxNTcuNCAxMjAuMSAxMzAuNCAxNTIuMVogTTEzMy4wIDE0NS4wIDEzMi44IDE0Ny4xIDEzMi4yIDE0OS4yIDEzMS4xIDE1MS4xIDEyOS44IDE1Mi44IDEyOC4xIDE1NC4xIDEyNi4yIDE1NS4yIDEyNC4xIDE1NS44IDEyMi4wIDE1Ni4wIDExOS45IDE1NS44IDExNy44IDE1NS4yIDExNS45IDE1NC4xIDExNC4yIDE1Mi44IDExMi45IDE1MS4xIDExMS44IDE0OS4yIDExMS4yIDE0Ny4xIDExMS4wIDE0NS4wIDExMS4yIDE0Mi45IDExMS44IDE0MC44IDExMi45IDEzOC45IDExNC4yIDEzNy4yIDExNS45IDEzNS45IDExNy44IDEzNC44IDExOS45IDEzNC4yIDEyMi4wIDEzNC4wIDEyNC4xIDEzNC4yIDEyNi4yIDEzNC44IDEyOC4xIDEzNS45IDEyOS44IDEzNy4yIDEzMS4xIDEzOC45IDEzMi4yIDE0MC44IDEzMi44IDE0Mi45WiBNMTYwLjAgMTEzLjAgMTU5LjggMTE1LjEgMTU5LjIgMTE3LjIgMTU4LjEgMTE5LjEgMTU2LjggMTIwLjggMTU1LjEgMTIyLjEgMTUzLjIgMTIzLjIgMTUxLjEgMTIzLjggMTQ5LjAgMTI0LjAgMTQ2LjkgMTIzLjggMTQ0LjggMTIzLjIgMTQyLjkgMTIyLjEgMTQxLjIgMTIwLjggMTM5LjkgMTE5LjEgMTM4LjggMTE3LjIgMTM4LjIgMTE1LjEgMTM4LjAgMTEzLjAgMTM4LjIgMTEwLjkgMTM4LjggMTA4LjggMTM5LjkgMTA2LjkgMTQxLjIgMTA1LjIgMTQyLjkgMTAzLjkgMTQ0LjggMTAyLjggMTQ2LjkgMTAyLjIgMTQ5LjAgMTAyLjAgMTUxLjEgMTAyLjIgMTUzLjIgMTAyLjggMTU1LjEgMTAzLjkgMTU2LjggMTA1LjIgMTU4LjEgMTA2LjkgMTU5LjIgMTA4LjggMTU5LjggMTEwLjlaIi8+PC9zdmc+';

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
