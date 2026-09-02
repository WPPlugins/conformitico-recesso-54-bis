<?php
/**
 * Public, login-less receipt verification endpoint.
 *
 * Renders a self-contained page that confirms whether a withdrawal receipt
 * matches the stored, untampered record. The link carries an HMAC token
 * (see ReceiptVerifier) instead of a nonce, so it stays valid and shareable
 * for the customer and the trader.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles the admin-post r54b_verify action for logged-in and guest users.
 */
class ReceiptVerify {

	/**
	 * Max verification attempts allowed per IP within the window.
	 */
	const RATE_LIMIT = 20;

	/**
	 * Rate-limit window in seconds.
	 */
	const RATE_WINDOW = 300;

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'admin_post_nopriv_r54b_verify', array( self::class, 'render' ) );
		add_action( 'admin_post_r54b_verify', array( self::class, 'render' ) );
	}

	/**
	 * Whether the current IP is within its rate-limit budget.
	 *
	 * @return bool True when the request is allowed.
	 */
	private static function check_rate_limit() {

		$ip = SubmissionHandler::get_user_ip();

		if ( '' === $ip ) {
			return true;
		}

		$key   = 'r54b_vrl_' . md5( $ip );
		$count = (int) get_transient( $key );

		if ( $count >= self::RATE_LIMIT ) {
			return false;
		}

		set_transient( $key, $count + 1, self::RATE_WINDOW );

		return true;
	}

	/**
	 * Render the verification result page, then exit.
	 */
	public static function render() {

		if ( ! self::check_rate_limit() ) {
			status_header( 429 );
			nocache_headers();
			wp_die(
				esc_html__( 'Too many verification attempts. Please try again later.', 'conformitico-recesso-54-bis' ),
				esc_html__( 'Receipt verification', 'conformitico-recesso-54-bis' ),
				array( 'response' => 429 )
			);
		}

		// The HMAC token authenticates this public link; no nonce is used.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Public HMAC-signed verification link; the token authenticates instead of a nonce.
		$post_id = isset( $_GET['request'] ) ? absint( wp_unslash( $_GET['request'] ) ) : 0;
		$token   = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$valid = false;
		$post  = $post_id ? get_post( $post_id ) : null;

		if ( $post && 'r54b_richiesta' === $post->post_type ) {

			$hash  = (string) get_post_meta( $post_id, '_r54b_receipt_hash', true );
			$valid = ReceiptVerifier::verify_token( $post_id, $token, $hash );
		}

		nocache_headers();
		self::output_page( $valid, $post_id );
		exit;
	}

	/**
	 * Output the self-contained verification page (no theme dependency).
	 *
	 * @param bool $valid   Whether the receipt verified.
	 * @param int  $post_id Request CPT ID.
	 */
	private static function output_page( $valid, $post_id ) {

		$title = __( 'Receipt verification', 'conformitico-recesso-54-bis' );

		// The page is rendered outside the theme, so its stylesheet is
		// registered here and printed in the <head> below (same pattern as the
		// Annex I.B print page).
		wp_register_style(
			'r54b-receipt-verify',
			R54B_URL . 'assets/css/receipt-verify.css',
			array(),
			R54B_VERSION
		);

		header( 'Content-Type: text/html; charset=utf-8' );

		$rows = array();

		if ( $valid ) {

			$rows[ __( 'Request', 'conformitico-recesso-54-bis' ) ]                   = '#' . $post_id;
			$rows[ __( 'Order', 'conformitico-recesso-54-bis' ) ]                     = (string) get_post_meta( $post_id, '_r54b_order', true );
			$rows[ __( 'Submitted at', 'conformitico-recesso-54-bis' ) ]              = SubmissionHandler::format_datetime( (string) get_post_meta( $post_id, '_r54b_submitted_at', true ) );
			$rows[ __( 'SHA-256 verification hash', 'conformitico-recesso-54-bis' ) ] = (string) get_post_meta( $post_id, '_r54b_receipt_hash', true );
		}

		// Minimal, escaped HTML document.
		echo '<!DOCTYPE html><html lang="' . esc_attr( str_replace( '_', '-', get_locale() ) ) . '"><head><meta charset="utf-8" />';
		echo '<meta name="viewport" content="width=device-width, initial-scale=1" />';
		echo '<meta name="robots" content="noindex,nofollow" />';
		echo '<title>' . esc_html( $title ) . '</title>';
		wp_print_styles( array( 'r54b-receipt-verify' ) );
		echo '</head><body><div class="box">';

		echo '<h1>' . esc_html( $title ) . '</h1>';

		if ( $valid ) {

			echo '<div class="badge ok">' . esc_html__( 'This receipt is authentic and unaltered.', 'conformitico-recesso-54-bis' ) . '</div>';

			echo '<table>';
			foreach ( $rows as $label => $value ) {

				if ( '' === (string) $value ) {
					continue;
				}

				echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
			}
			echo '</table>';

			echo '<p class="note">' . esc_html__( 'The details above match the record stored at the time of submission. If any field had been changed, this page would report the receipt as invalid.', 'conformitico-recesso-54-bis' ) . '</p>';

		} else {

			echo '<div class="badge bad">' . esc_html__( 'This verification link is invalid or has expired.', 'conformitico-recesso-54-bis' ) . '</div>';
			echo '<p class="note">' . esc_html__( 'The link may have been copied incompletely, or the receipt could not be matched to a stored request.', 'conformitico-recesso-54-bis' ) . '</p>';
		}

		echo '</div></body></html>';
	}
}
