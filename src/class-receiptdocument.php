<?php
/**
 * Receipt document builder.
 *
 * Single source of truth for the withdrawal-receipt content: turns a request's
 * stored meta into the ordered text lines used both by the admin "Download
 * receipt (PDF)" button and by the durable-medium PDF attached to the customer
 * acknowledgement email.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the receipt title, body lines and PDF bytes for a request (no hooks).
 */
class ReceiptDocument {

	/**
	 * The receipt document title.
	 *
	 * @return string
	 */
	public static function title() {

		return __( 'Right of withdrawal — request receipt', 'conformitico-recesso-54-bis' );
	}

	/**
	 * Build the ordered receipt lines from a request's stored meta.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return array<int, string>
	 */
	public static function build_lines( $post_id ) {

		$post_id = absint( $post_id );

		$meta = static function ( $key ) use ( $post_id ) {
			return (string) get_post_meta( $post_id, $key, true );
		};

		$submitted_at = $meta( '_r54b_submitted_at' );
		$receipt_hash = $meta( '_r54b_receipt_hash' );

		$lines = array(
			__( 'Request ID:', 'conformitico-recesso-54-bis' ) . ' #' . $post_id,
			__( 'Customer:', 'conformitico-recesso-54-bis' ) . ' ' . $meta( '_r54b_name' ),
			__( 'Email:', 'conformitico-recesso-54-bis' ) . ' ' . $meta( '_r54b_email' ),
			__( 'Order:', 'conformitico-recesso-54-bis' ) . ' ' . $meta( '_r54b_order' ),
			__( 'Order date:', 'conformitico-recesso-54-bis' ) . ' ' . $meta( '_r54b_order_date' ),
			__( 'Scope:', 'conformitico-recesso-54-bis' ) . ' ' . $meta( '_r54b_scope' ),
			__( 'Status:', 'conformitico-recesso-54-bis' ) . ' ' . $meta( '_r54b_status' ),
			__( 'Submitted at (UTC):', 'conformitico-recesso-54-bis' ) . ' ' . $submitted_at,
			__( 'IP address:', 'conformitico-recesso-54-bis' ) . ' ' . $meta( '_r54b_ip' ),
			'',
			__( 'SHA-256 verification hash:', 'conformitico-recesso-54-bis' ),
			$receipt_hash,
		);

		// When the verifiable-receipt link is enabled, anyone can confirm online
		// that this receipt matches the stored, untampered record.
		if ( '' !== $receipt_hash && ReceiptVerifier::is_enabled() ) {
			$lines[] = '';
			$lines[] = __( 'Verify this receipt online:', 'conformitico-recesso-54-bis' );
			$lines[] = ReceiptVerifier::verify_url( $post_id, $receipt_hash );
		}

		$selected = get_post_meta( $post_id, '_r54b_withdrawal_items', true );

		if ( is_array( $selected ) && ! empty( $selected ) ) {
			$lines[] = '';
			$lines[] = __( 'Products withdrawn:', 'conformitico-recesso-54-bis' );
			foreach ( $selected as $sel ) {
				$lines[] = sprintf(
					'- %s × %d',
					isset( $sel['name'] ) ? (string) $sel['name'] : '',
					isset( $sel['qty'] ) ? (int) $sel['qty'] : 1
				);
			}
		}

		$post    = get_post( $post_id );
		$details = $post ? trim( wp_strip_all_tags( (string) $post->post_content ) ) : '';

		if ( '' !== $details ) {
			$lines[] = '';
			$lines[] = __( 'Additional details:', 'conformitico-recesso-54-bis' );
			$lines[] = $details;
		}

		return $lines;
	}

	/**
	 * Render the receipt as raw PDF bytes.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 * @return string Raw PDF bytes.
	 */
	public static function build_pdf( $post_id ) {

		return Pdf::render( self::title(), self::build_lines( $post_id ) );
	}
}
