<?php
/**
 * Overview landing page for the Recesso 54-bis menu.
 *
 * The first screen merchants see: how many requests need attention, whether the
 * audit log is still intact, and a setup checklist that links straight to the
 * place each item is configured. Read-only; it never writes options.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

use Conformitico\Recesso54bis\AuditLog;
use Conformitico\Recesso54bis\Plugin;
use Conformitico\Recesso54bis\RefundDeadlines;
use Conformitico\Recesso54bis\ReturnTracking;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Overview page (KPIs + setup checklist).
 */
class Overview {

	/**
	 * Transient caching the (expensive) full-chain verification result.
	 */
	const AUDIT_CACHE_KEY = 'r54b_overview_audit';

	/**
	 * URL of the Overview page.
	 *
	 * @return string
	 */
	public static function url() {

		return Menu::page_url( Menu::SLUG );
	}

	/**
	 * Render the Overview page.
	 */
	public static function render() {

		if ( ! current_user_can( 'edit_r54b_richieste' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'conformitico-recesso-54-bis' ) );
		}

		$is_admin = current_user_can( 'manage_options' );

		echo '<div class="wrap r54b-overview">';
		\Conformitico\Recesso54bis\Admin\Branding::render_brandbar();
		echo '<h1>' . esc_html__( 'Right of withdrawal — overview', 'conformitico-recesso-54-bis' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'A quick read on your withdrawal requests, the integrity of the audit log and what is left to configure.', 'conformitico-recesso-54-bis' ) . '</p>';

		self::render_kpis( $is_admin );
		self::render_checklist( $is_admin );

		Conformitico::render_hero( array( 'content' => 'overview-hero' ) );

		echo '</div>';
	}

	/**
	 * Render the KPI tiles (pending requests and, for admins, audit integrity).
	 *
	 * @param bool $is_admin Whether the current user can manage options.
	 */
	private static function render_kpis( $is_admin ) {

		$pending = Dashboard::count_by_status( 'pending' );

		echo '<div class="r54b-overview-kpis">';

		// Pending requests.
		printf(
			'<a class="card r54b-overview-card" href="%1$s"><span class="r54b-overview-card__value">%2$d</span><span class="r54b-overview-card__label">%3$s</span></a>',
			esc_url( Menu::requests_url() ),
			(int) $pending,
			esc_html__( 'Requests awaiting your reply', 'conformitico-recesso-54-bis' )
		);

		// Refund deadlines (Art. 13/56).
		self::render_refund_card();

		// Goods-return deadlines (Art. 57).
		self::render_returns_card();

		// Audit-log integrity (admins only — verify_chain() scans the table).
		if ( $is_admin ) {
			self::render_audit_card();
		}

		echo '</div>';
	}

	/**
	 * Render the goods-return KPI card.
	 */
	private static function render_returns_card() {

		$counts   = ReturnTracking::counts();
		$overdue  = (int) $counts['overdue'];
		$due_soon = (int) $counts['due_soon'];

		if ( $overdue > 0 ) {
			$state  = 'rejected';
			$filter = 'overdue';
			$badge  = sprintf(
				/* translators: %d: number of returns. */
				_n( '%d overdue', '%d overdue', $overdue, 'conformitico-recesso-54-bis' ),
				$overdue
			);
		} elseif ( $due_soon > 0 ) {
			$state  = 'pending';
			$filter = 'due_soon';
			$badge  = sprintf(
				/* translators: %d: number of returns. */
				_n( '%d due soon', '%d due soon', $due_soon, 'conformitico-recesso-54-bis' ),
				$due_soon
			);
		} else {
			$state  = 'accepted';
			$filter = '';
			$badge  = __( 'All on track', 'conformitico-recesso-54-bis' );
		}

		$url = '' !== $filter
			? add_query_arg( 'r54b_return_filter', $filter, Menu::requests_url() )
			: Menu::requests_url();

		$hint = sprintf(
			/* translators: 1: overdue count, 2: due-soon count. */
			__( '%1$d overdue · %2$d due soon', 'conformitico-recesso-54-bis' ),
			$overdue,
			$due_soon
		);

		printf(
			'<a class="card r54b-overview-card" href="%1$s"><span class="r54b-status r54b-status-%2$s r54b-overview-card__badge">%3$s</span><span class="r54b-overview-card__label">%4$s</span><span class="r54b-overview-card__hint">%5$s</span></a>',
			esc_url( $url ),
			esc_attr( $state ),
			esc_html( $badge ),
			esc_html__( 'Goods returns', 'conformitico-recesso-54-bis' ),
			esc_html( $hint )
		);
	}

	/**
	 * Render the refund-deadline KPI card.
	 */
	private static function render_refund_card() {

		$counts   = RefundDeadlines::counts();
		$overdue  = (int) $counts['overdue'];
		$due_soon = (int) $counts['due_soon'];

		if ( $overdue > 0 ) {
			$state  = 'rejected';
			$filter = 'overdue';
			$badge  = sprintf(
				/* translators: %d: number of refunds. */
				_n( '%d overdue', '%d overdue', $overdue, 'conformitico-recesso-54-bis' ),
				$overdue
			);
		} elseif ( $due_soon > 0 ) {
			$state  = 'pending';
			$filter = 'due_soon';
			$badge  = sprintf(
				/* translators: %d: number of refunds. */
				_n( '%d due soon', '%d due soon', $due_soon, 'conformitico-recesso-54-bis' ),
				$due_soon
			);
		} else {
			$state  = 'accepted';
			$filter = '';
			$badge  = __( 'All on track', 'conformitico-recesso-54-bis' );
		}

		$url = '' !== $filter
			? add_query_arg( 'r54b_refund_filter', $filter, Menu::requests_url() )
			: Menu::requests_url();

		$hint = sprintf(
			/* translators: 1: overdue count, 2: due-soon count. */
			__( '%1$d overdue · %2$d due soon', 'conformitico-recesso-54-bis' ),
			$overdue,
			$due_soon
		);

		printf(
			'<a class="card r54b-overview-card" href="%1$s"><span class="r54b-status r54b-status-%2$s r54b-overview-card__badge">%3$s</span><span class="r54b-overview-card__label">%4$s</span><span class="r54b-overview-card__hint">%5$s</span></a>',
			esc_url( $url ),
			esc_attr( $state ),
			esc_html( $badge ),
			esc_html__( 'Refund deadlines', 'conformitico-recesso-54-bis' ),
			esc_html( $hint )
		);
	}

	/**
	 * Render the audit-integrity KPI card, caching the full-chain check.
	 */
	private static function render_audit_card() {

		$count = AuditLog::count_rows();

		$result = get_transient( self::AUDIT_CACHE_KEY );

		if ( ! is_array( $result ) ) {
			$result = AuditLog::verify_chain();
			set_transient(
				self::AUDIT_CACHE_KEY,
				array(
					'intact'    => (bool) $result['intact'],
					'broken_at' => $result['broken_at'],
					'count'     => (int) $result['count'],
				),
				5 * MINUTE_IN_SECONDS
			);
		}

		if ( $result['intact'] ) {
			$state = 'accepted';
			$badge = __( 'Intact', 'conformitico-recesso-54-bis' );
		} else {
			$state = 'rejected';
			$badge = __( 'Broken', 'conformitico-recesso-54-bis' );
		}

		printf(
			'<a class="card r54b-overview-card" href="%1$s"><span class="r54b-status r54b-status-%2$s r54b-overview-card__badge">%3$s</span><span class="r54b-overview-card__label">%4$s</span><span class="r54b-overview-card__hint">%5$s</span></a>',
			esc_url( Menu::page_url( 'r54b-audit-log' ) ),
			esc_attr( $state ),
			esc_html( $badge ),
			esc_html__( 'Audit log integrity', 'conformitico-recesso-54-bis' ),
			esc_html(
				sprintf(
					/* translators: %d: number of audit events. */
					_n( '%d event recorded', '%d events recorded', $count, 'conformitico-recesso-54-bis' ),
					$count
				)
			)
		);
	}

	/**
	 * Render the setup checklist with deep links to each setting, plus a
	 * separate "Suggestions" block for the items the plugin cannot verify.
	 *
	 * @param bool $is_admin Whether the current user can manage options.
	 */
	private static function render_checklist( $is_admin ) {

		$items     = self::get_checklist( $is_admin );
		$completed = (bool) get_option( 'r54b_setup_completed', '' );

		$core_items = array();
		$todo_items = array();
		$info_items = array();

		foreach ( $items as $item ) {

			if ( 'info' === $item['state'] ) {
				$info_items[] = $item;
				continue;
			}

			$core_items[] = $item;

			if ( 'todo' === $item['state'] ) {
				$todo_items[] = $item;
			}
		}

		echo '<div class="r54b-overview-setup">';
		echo '<h2>' . esc_html__( 'Setup checklist', 'conformitico-recesso-54-bis' ) . '</h2>';

		if ( empty( $todo_items ) ) {

			echo '<p class="r54b-overview-checklist__done"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> ' . esc_html__( 'Everything required is configured.', 'conformitico-recesso-54-bis' ) . '</p>';

			if ( $is_admin ) {
				printf(
					'<p><a class="button" href="%1$s">%2$s</a></p>',
					esc_url( Menu::page_url( 'r54b-setup' ) ),
					esc_html__( 'Run the quick setup', 'conformitico-recesso-54-bis' )
				);
			}
		} elseif ( $is_admin && ! $completed ) {

			// Prominent call to action for admins until setup is done.
			printf(
				'<p><a class="button button-primary" href="%1$s">%2$s</a></p>',
				esc_url( Menu::page_url( 'r54b-setup' ) ),
				esc_html__( 'Quick setup (2 steps)', 'conformitico-recesso-54-bis' )
			);
		}

		echo '<ul class="r54b-overview-checklist">';

		foreach ( $core_items as $item ) {

			$is_done = 'done' === $item['state'];

			self::render_checklist_item(
				$item,
				$is_done ? 'dashicons-yes-alt' : 'dashicons-warning',
				'r54b-overview-checklist__item ' . ( $is_done ? 'is-done' : 'is-todo' )
			);
		}

		echo '</ul>';

		if ( ! empty( $info_items ) ) {

			echo '<h3>' . esc_html__( 'Suggestions', 'conformitico-recesso-54-bis' ) . '</h3>';
			echo '<ul class="r54b-overview-suggestions">';

			foreach ( $info_items as $item ) {
				self::render_checklist_item( $item, '', 'r54b-overview-suggestions__item' );
			}

			echo '</ul>';
		}

		echo '</div>';
	}

	/**
	 * Render one checklist/suggestion list item.
	 *
	 * @param array<string,string> $item     Item with label/hint/url.
	 * @param string               $icon     Dashicon slug, or '' for no icon (Suggestions).
	 * @param string               $li_class Full class attribute for the <li>.
	 */
	private static function render_checklist_item( $item, $icon, $li_class ) {

		echo '<li class="' . esc_attr( $li_class ) . '">';

		if ( '' !== $icon ) {
			echo '<span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span> ';
		}

		if ( ! empty( $item['url'] ) ) {
			printf( '<a href="%1$s">%2$s</a>', esc_url( $item['url'] ), esc_html( $item['label'] ) );
		} else {
			echo esc_html( $item['label'] );
		}

		if ( ! empty( $item['hint'] ) ) {
			echo ' <span class="r54b-overview-checklist__hint">— ' . esc_html( $item['hint'] ) . '</span>';
		}

		echo '</li>';
	}

	/**
	 * Build the setup-checklist items.
	 *
	 * Each item is { state: done|todo|info, label, hint, url }. "info" items are
	 * things the plugin cannot detect (e.g. a footer link) and are shown as
	 * reminders rather than pass/fail.
	 *
	 * @param bool $is_admin Whether the current user can manage options.
	 * @return array<int, array<string, string>>
	 */
	private static function get_checklist( $is_admin ) {

		$settings_url = $is_admin ? Plugin::get_settings_url() : '';
		$wc_active    = class_exists( 'WooCommerce' );

		$items = array();

		// Withdrawal page published and carrying the form. The page is created as a
		// draft, so the usual to-do is "review the texts and publish it".
		$page_ready = self::withdrawal_page_ready();
		$page_post  = get_post( (int) get_option( 'r54b_page_id', 0 ) );
		$page_draft = $page_post && 'publish' !== $page_post->post_status;

		if ( $page_ready ) {
			$page_hint = '';
			$page_url  = $is_admin ? Menu::page_url( 'r54b-settings' ) . '#r54b-tab-general' : '';
		} elseif ( $page_draft ) {
			$page_hint = __( 'the page is still a draft: review the texts, delete the sections that do not apply to your shop and publish it', 'conformitico-recesso-54-bis' );
			$page_url  = $is_admin ? (string) get_edit_post_link( $page_post->ID, 'raw' ) : '';
		} else {
			$page_hint = __( 'assign a page that contains the withdrawal form', 'conformitico-recesso-54-bis' );
			$page_url  = $is_admin ? Menu::page_url( 'r54b-settings' ) . '#r54b-tab-general' : '';
		}

		$items[] = array(
			'state' => $page_ready ? 'done' : 'todo',
			'label' => __( 'Withdrawal page published with the form', 'conformitico-recesso-54-bis' ),
			'hint'  => $page_hint,
			'url'   => $page_url,
		);

		// Trader/professional address (used in the Annex I.B model form).
		$has_address = '' !== trim( (string) get_option( 'r54b_trader_address', '' ) );
		$items[]     = array(
			'state' => ( $has_address || $wc_active ) ? 'done' : 'todo',
			'label' => __( 'Business contact details', 'conformitico-recesso-54-bis' ),
			'hint'  => ( $has_address || $wc_active ) ? '' : __( 'add the address shown on the model form', 'conformitico-recesso-54-bis' ),
			'url'   => $is_admin ? Menu::page_url( 'r54b-settings' ) . '#r54b-tab-form' : '',
		);

		// Sender address for the plugin emails.
		$from_email = trim( (string) get_option( 'r54b_from_email', '' ) );
		$items[]    = array(
			'state' => '' !== $from_email ? 'done' : 'info',
			'label' => __( 'Email sender address', 'conformitico-recesso-54-bis' ),
			'hint'  => '' !== $from_email ? '' : __( 'optional, improves deliverability', 'conformitico-recesso-54-bis' ),
			'url'   => $is_admin ? Menu::page_url( 'r54b-settings' ) . '#r54b-tab-emails' : '',
		);

		// Eligible order statuses (WooCommerce only).
		if ( $wc_active ) {
			// Same default as the registered setting and the front-end gate, so a
			// fresh install (option row not yet written) does not read as "to do".
			$has_statuses = ! empty( (array) get_option( 'r54b_allowed_statuses', array( 'processing', 'completed' ) ) );
			$items[]      = array(
				'state' => $has_statuses ? 'done' : 'todo',
				'label' => __( 'Order statuses that can withdraw', 'conformitico-recesso-54-bis' ),
				'hint'  => $has_statuses ? '' : __( 'choose at least one order status', 'conformitico-recesso-54-bis' ),
				'url'   => $is_admin ? Menu::page_url( 'r54b-settings' ) . '#r54b-tab-woocommerce' : '',
			);
		}

		// Checkout consents that are switched on but that no product would trigger.
		if ( $wc_active ) {

			$consent_map = array(
				'a' => array( 'art16m_digital', __( 'The checkout consent for digital content is on, but no product or category uses it', 'conformitico-recesso-54-bis' ), __( 'set the “Withdrawal status” to Digital content on the products you sell as downloads or online courses', 'conformitico-recesso-54-bis' ) ),
				'b' => array( 'art14_4a_service', __( 'The checkout consent for services is on, but no product or category uses it', 'conformitico-recesso-54-bis' ), __( 'set the “Withdrawal status” to Service started early on your services', 'conformitico-recesso-54-bis' ) ),
			);

			foreach ( $consent_map as $type => $consent ) {

				if ( ! \Conformitico\Recesso54bis\WooCommerce\CheckoutConsent::consent_is_enabled( $type ) || \Conformitico\Recesso54bis\Exclusions::has_items_with_status( $consent[0] ) ) {
					continue;
				}

				$items[] = array(
					'state' => 'info',
					'label' => $consent[1],
					'hint'  => $consent[2],
					'url'   => $is_admin ? Menu::page_url( 'r54b-settings' ) . '#r54b-tab-consents' : '',
				);
			}
		}

		// Footer link — not auto-detectable, shown as a reminder.
		$items[] = array(
			'state' => 'info',
			'label' => __( 'Link the withdrawal page from your footer', 'conformitico-recesso-54-bis' ),
			'hint'  => __( 'so customers can always find it: add it to your menu or footer, or use the [r54b_link] shortcode', 'conformitico-recesso-54-bis' ),
			'url'   => $is_admin ? Menu::page_url( 'r54b-settings' ) . '#r54b-tab-form' : '',
		);

		return $items;
	}

	/**
	 * Whether the configured withdrawal page exists, is published and contains
	 * the withdrawal form (shortcode or block).
	 *
	 * @return bool
	 */
	private static function withdrawal_page_ready() {

		$page_id = (int) get_option( 'r54b_page_id', 0 );

		if ( ! $page_id ) {
			return false;
		}

		$post = get_post( $page_id );

		if ( ! $post || 'publish' !== $post->post_status ) {
			return false;
		}

		return has_shortcode( $post->post_content, 'r54b_form' )
			|| has_block( 'conformitico/recesso-form', $post );
	}
}
