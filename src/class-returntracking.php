<?php
/**
 * Goods-return tracking (Art. 57 Consumer Code).
 *
 * After a valid withdrawal the consumer must send the goods back within 14 days
 * of communicating the withdrawal, so the return deadline runs from
 * `_r54b_submitted_at`. The window is satisfied once the trader records that the
 * goods were received (`_r54b_goods_received_date`). All the math, buckets,
 * counts and the list filter are inherited from the shared Deadlines base.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Goods-return 14-day window (Art. 57).
 */
class ReturnTracking extends Deadlines {

	/**
	 * Meta whose presence marks the goods as received.
	 */
	const SETTLED_META = '_r54b_goods_received_date';

	/**
	 * Transient caching the overdue / due-soon counts.
	 */
	const CACHE_KEY = 'r54b_return_counts';

	/**
	 * Filter for the return period length in days.
	 */
	const PERIOD_FILTER = 'r54b_return_period_days';

	/**
	 * Filter for the "due soon" window in days.
	 */
	const DUE_SOON_FILTER = 'r54b_return_due_soon_days';

	/**
	 * Register the hooks owned by this service (cache invalidation only).
	 */
	public static function register() {

		add_action( 'r54b_after_goods_received', array( self::class, 'flush_cache' ) );
		add_action( 'r54b_after_status_change', array( self::class, 'flush_cache' ) );
	}

	/**
	 * Whether the goods have been recorded as received.
	 *
	 * Readable alias of is_settled() for call sites that read better.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return bool
	 */
	public static function is_received( $post_id ) {

		return self::is_settled( $post_id );
	}
}
