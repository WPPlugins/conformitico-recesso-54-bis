<?php
/**
 * Refund recording for withdrawal requests.
 *
 * Listens for WooCommerce refunds and, when the refunded order has a linked
 * withdrawal request, records the refunded amount and date on the request,
 * leaves an order note with the Article 56 reminder, and fires an action the
 * audit log chains. It never issues refunds itself — recording only.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records refunds against the matching withdrawal request.
 */
class Refunds {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'woocommerce_order_refunded', array( self::class, 'record_refund' ), 10, 2 );
	}

	/**
	 * Record a refund against the linked withdrawal request, if any.
	 *
	 * @param int $order_id  WooCommerce order ID.
	 * @param int $refund_id WooCommerce refund ID.
	 */
	public static function record_refund( $order_id, $refund_id ) {

		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}

		$cpt_id = Integration::get_request_for_order( $order_id );

		if ( ! $cpt_id ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// Cumulative amount refunded so far, so partial/multiple refunds keep the
		// request's recorded figure in sync with the order.
		$amount   = (string) $order->get_total_refunded();
		$currency = $order->get_currency();

		update_post_meta( $cpt_id, '_r54b_refund_amount', $amount );
		update_post_meta( $cpt_id, '_r54b_refund_currency', $currency );
		update_post_meta( $cpt_id, '_r54b_refund_date', current_time( 'mysql', true ) );
		update_post_meta( $cpt_id, '_r54b_refund_id', absint( $refund_id ) );

		$note = sprintf(
			/* translators: 1: amount, 2: currency code, 3: withdrawal log ID. */
			__( 'EU withdrawal: refund of %1$s %2$s recorded. Reminder (Art. 56 Consumer Code): the refund is due within 14 days of being informed of the withdrawal, using the same means of payment. Log ID: #%3$d', 'conformitico-recesso-54-bis' ),
			$amount,
			$currency,
			$cpt_id
		);

		$order->add_order_note( $note, 0, false );

		/**
		 * Fires after a refund has been recorded against a withdrawal request.
		 *
		 * @param int $cpt_id    Withdrawal CPT ID.
		 * @param int $order_id  WooCommerce order ID.
		 * @param int $refund_id WooCommerce refund ID.
		 */
		do_action( 'r54b_after_refund_recorded', $cpt_id, absint( $order_id ), absint( $refund_id ) );
	}
}
