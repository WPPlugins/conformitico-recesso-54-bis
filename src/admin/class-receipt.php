<?php
/**
 * Downloadable PDF receipt for a withdrawal request.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

use Conformitico\Recesso54bis\ReceiptDocument;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds a "Download receipt (PDF)" metabox to each request and streams a
 * tamper-evident PDF (the request data plus its SHA-256 hash) on demand. The
 * PDF is a durable-medium record the trader can archive or forward.
 */
class Receipt {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'add_meta_boxes', array( self::class, 'add_metabox' ) );
		add_action( 'admin_post_r54b_receipt_pdf', array( self::class, 'download' ) );
	}

	/**
	 * Register the receipt metabox on the request screen.
	 */
	public static function add_metabox() {

		add_meta_box(
			'r54b_receipt',
			__( 'Receipt (PDF)', 'conformitico-recesso-54-bis' ),
			array( self::class, 'render_metabox' ),
			'r54b_richiesta',
			'side'
		);
	}

	/**
	 * Build the nonce-protected download URL for a request.
	 *
	 * @param int $post_id Request ID.
	 * @return string
	 */
	public static function download_url( $post_id ) {

		return wp_nonce_url(
			admin_url( 'admin-post.php?action=r54b_receipt_pdf&request=' . absint( $post_id ) ),
			'r54b_receipt_' . absint( $post_id )
		);
	}

	/**
	 * Render the metabox body.
	 *
	 * @param \WP_Post $post Current request.
	 */
	public static function render_metabox( $post ) {

		printf(
			'<p><a href="%1$s" class="button button-secondary">%2$s</a></p>',
			esc_url( self::download_url( $post->ID ) ),
			esc_html__( 'Download receipt (PDF)', 'conformitico-recesso-54-bis' )
		);

		echo '<p class="description">' . esc_html__( 'A durable-medium copy of the request, including its SHA-256 verification hash.', 'conformitico-recesso-54-bis' ) . '</p>';
	}

	/**
	 * Handle the PDF download request.
	 */
	public static function download() {

		$post_id = isset( $_GET['request'] ) ? absint( $_GET['request'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked immediately below.

		if ( ! $post_id || ! current_user_can( 'edit_r54b_richieste' ) ) {
			wp_die( esc_html__( 'You are not allowed to download this receipt.', 'conformitico-recesso-54-bis' ) );
		}

		check_admin_referer( 'r54b_receipt_' . $post_id );

		$post = get_post( $post_id );

		if ( ! $post || 'r54b_richiesta' !== $post->post_type ) {
			wp_die( esc_html__( 'Request not found.', 'conformitico-recesso-54-bis' ) );
		}

		$pdf = ReceiptDocument::build_pdf( $post_id );

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="recesso-' . $post_id . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf ) );

		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw binary PDF stream.
		exit;
	}
}
