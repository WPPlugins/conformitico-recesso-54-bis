<?php
/**
 * Refund-deadline tracking (Art. 13 Directive 2011/83 / Art. 56 Consumer Code).
 *
 * The trader must refund within 14 days of being informed of the withdrawal.
 * "Being informed" is the moment the request was submitted, so the deadline runs
 * from `_r54b_submitted_at`, and the window is satisfied once a refund is
 * recorded (`_r54b_refund_date`). All the math, buckets, counts and the list
 * filter live in the shared Deadlines base; this class only sets the keys and
 * the cache-invalidation hooks.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Refund 14-day window (Art. 13/56).
 */
class RefundDeadlines extends Deadlines {

	/**
	 * Meta whose presence marks the refund as settled.
	 */
	const SETTLED_META = '_r54b_refund_date';

	/**
	 * Transient caching the overdue / due-soon counts.
	 */
	const CACHE_KEY = 'r54b_refund_counts';

	/**
	 * Filter for the period length in days.
	 */
	const PERIOD_FILTER = 'r54b_refund_period_days';

	/**
	 * Filter for the "due soon" window in days.
	 */
	const DUE_SOON_FILTER = 'r54b_refund_due_soon_days';

	/**
	 * Register the hooks owned by this service (cache invalidation only).
	 */
	public static function register() {

		add_action( 'r54b_after_refund_recorded', array( self::class, 'flush_cache' ) );
		add_action( 'r54b_after_status_change', array( self::class, 'flush_cache' ) );
	}
}
