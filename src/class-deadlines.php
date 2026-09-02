<?php
/**
 * Shared deadline tracking for the 14-day windows that run from the moment the
 * trader is informed of the withdrawal (`_r54b_submitted_at`).
 *
 * Two windows share this exact logic — the refund period (Art. 13/56) and the
 * goods-return period (Art. 57) — differing only in which meta marks the window
 * as satisfied and a couple of filter/cache keys. Subclasses set those via
 * constants; everything else (buckets, counts, list filter) is inherited.
 *
 * Subclasses MUST define: SETTLED_META, CACHE_KEY, PERIOD_FILTER, DUE_SOON_FILTER.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base class: deadline math, classification, cached counts and the list filter.
 */
abstract class Deadlines {

	/**
	 * Invalidate the cached counts.
	 */
	public static function flush_cache() {

		delete_transient( static::CACHE_KEY );
	}

	/**
	 * Statutory period in days (filterable; 14 by default).
	 *
	 * @return int
	 */
	public static function period_days() {

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant is always an 'r54b_'-prefixed filter name defined by the subclass.
		return max( 1, (int) apply_filters( static::PERIOD_FILTER, 14 ) );
	}

	/**
	 * "Due soon" window in days before the deadline (filterable; 3 by default).
	 *
	 * @return int
	 */
	public static function due_soon_days() {

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The constant is always an 'r54b_'-prefixed filter name defined by the subclass.
		return max( 0, (int) apply_filters( static::DUE_SOON_FILTER, 3 ) );
	}

	/**
	 * Whether the window has been satisfied for the request.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return bool
	 */
	public static function is_settled( $post_id ) {

		return '' !== (string) get_post_meta( $post_id, static::SETTLED_META, true );
	}

	/**
	 * Unix timestamp of the deadline, or 0 when it cannot be computed.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return int
	 */
	public static function due_timestamp( $post_id ) {

		$submitted = (string) get_post_meta( $post_id, '_r54b_submitted_at', true );

		if ( '' === $submitted ) {
			return 0;
		}

		$ts = strtotime( $submitted . ' UTC' );

		if ( ! $ts ) {
			return 0;
		}

		return $ts + self::period_days() * DAY_IN_SECONDS;
	}

	/**
	 * Classify a request against the deadline.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return string One of: settled, none, overdue, due_soon, on_track.
	 */
	public static function bucket( $post_id ) {

		if ( static::is_settled( $post_id ) ) {
			return 'settled';
		}

		if ( 'rejected' === (string) get_post_meta( $post_id, '_r54b_status', true ) ) {
			return 'none';
		}

		$due = self::due_timestamp( $post_id );

		if ( ! $due ) {
			return 'none';
		}

		$now = time();

		if ( $now > $due ) {
			return 'overdue';
		}

		if ( $due - $now <= self::due_soon_days() * DAY_IN_SECONDS ) {
			return 'due_soon';
		}

		return 'on_track';
	}

	/**
	 * Whole days until the deadline (negative when overdue), or null if unknown.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return int|null
	 */
	public static function days_left( $post_id ) {

		$due = self::due_timestamp( $post_id );

		if ( ! $due ) {
			return null;
		}

		return (int) ceil( ( $due - time() ) / DAY_IN_SECONDS );
	}

	/**
	 * Localized deadline date for display.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return string
	 */
	public static function format_due( $post_id ) {

		$due = self::due_timestamp( $post_id );

		if ( ! $due ) {
			return '';
		}

		return SubmissionHandler::format_datetime( gmdate( 'Y-m-d H:i:s', $due ) );
	}

	/**
	 * Short "X days left" / "overdue by X days" label for the deadline.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return string
	 */
	public static function relative_label( $post_id ) {

		$days = self::days_left( $post_id );

		if ( null === $days ) {
			return '';
		}

		if ( $days < 0 ) {
			$n = absint( $days );
			/* translators: %d: number of days. */
			return sprintf( _n( 'overdue by %d day', 'overdue by %d days', $n, 'conformitico-recesso-54-bis' ), $n );
		}

		if ( 0 === $days ) {
			return __( 'due today', 'conformitico-recesso-54-bis' );
		}

		/* translators: %d: number of days. */
		return sprintf( _n( '%d day left', '%d days left', $days, 'conformitico-recesso-54-bis' ), $days );
	}

	/**
	 * Overdue and due-soon counts across all open requests, cached for 5 minutes.
	 *
	 * @return array{overdue:int, due_soon:int}
	 */
	public static function counts() {

		$cached = get_transient( static::CACHE_KEY );

		if ( is_array( $cached ) && isset( $cached['overdue'], $cached['due_soon'] ) ) {
			return $cached;
		}

		$counts = array(
			'overdue'  => self::query_count( self::submitted_clause( 'overdue' ) ),
			'due_soon' => self::query_count( self::submitted_clause( 'due_soon' ) ),
		);

		set_transient( static::CACHE_KEY, $counts, 5 * MINUTE_IN_SECONDS );

		return $counts;
	}

	/**
	 * GMT datetime thresholds for the overdue / due-soon windows.
	 *
	 * @return array{overdue:string, soon:string}
	 */
	private static function thresholds() {

		$period = self::period_days();
		$soon   = self::due_soon_days();
		$now    = time();

		return array(
			// Submitted on/before this point → already past the deadline.
			'overdue' => gmdate( 'Y-m-d H:i:s', $now - $period * DAY_IN_SECONDS ),
			// Submitted on/before this point (but after the overdue one) → due soon.
			'soon'    => gmdate( 'Y-m-d H:i:s', $now - ( $period - $soon ) * DAY_IN_SECONDS ),
		);
	}

	/**
	 * `_r54b_submitted_at` comparison clause for a bucket filter.
	 *
	 * @param string $filter 'overdue' or 'due_soon'.
	 * @return array|null
	 */
	private static function submitted_clause( $filter ) {

		$t = self::thresholds();

		if ( 'overdue' === $filter ) {
			return array(
				'key'     => '_r54b_submitted_at',
				'value'   => $t['overdue'],
				'compare' => '<',
				'type'    => 'DATETIME',
			);
		}

		if ( 'due_soon' === $filter ) {
			return array(
				'key'     => '_r54b_submitted_at',
				'value'   => array( $t['overdue'], $t['soon'] ),
				'compare' => 'BETWEEN',
				'type'    => 'DATETIME',
			);
		}

		return null;
	}

	/**
	 * Full meta_query for the request-list filter ('overdue' / 'due_soon').
	 *
	 * @param string $filter Filter key.
	 * @return array|null Meta query, or null for an unknown filter.
	 */
	public static function filter_meta_query( $filter ) {

		$clause = self::submitted_clause( $filter );

		return $clause ? self::open_meta_query( $clause ) : null;
	}

	/**
	 * Build the shared meta_query for "open" requests (window not satisfied, not rejected).
	 *
	 * @param array|null $submitted_clause Optional `_r54b_submitted_at` comparison clause.
	 * @return array<int|string, mixed>
	 */
	public static function open_meta_query( $submitted_clause = null ) {

		$meta = array(
			'relation' => 'AND',
			array(
				'key'     => static::SETTLED_META,
				'compare' => 'NOT EXISTS',
			),
			array(
				'key'     => '_r54b_status',
				'value'   => 'rejected',
				'compare' => '!=',
			),
		);

		if ( is_array( $submitted_clause ) ) {
			$meta[] = $submitted_clause;
		}

		return $meta;
	}

	/**
	 * Count open requests matching a `_r54b_submitted_at` clause.
	 *
	 * @param array $submitted_clause Comparison clause for the submission date.
	 * @return int
	 */
	private static function query_count( $submitted_clause ) {

		$query = new \WP_Query(
			array(
				'post_type'      => 'r54b_richiesta',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => false,
				'meta_query'     => self::open_meta_query( $submitted_clause ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only KPI, cached for 5 minutes.
			)
		);

		return (int) $query->found_posts;
	}
}
