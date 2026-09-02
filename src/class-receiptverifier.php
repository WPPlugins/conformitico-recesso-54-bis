<?php
/**
 * Receipt verification token helper.
 *
 * Mints and checks the HMAC token that authenticates the public, login-less
 * receipt-verification link. The token is derived from the request ID and its
 * stored SHA-256 receipt hash using a WordPress salt, so no secret is persisted
 * and an attacker cannot forge a valid link without the salt.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stateless helper for the verifiable-receipt link (no hooks).
 */
class ReceiptVerifier {

	/**
	 * Derive the verification token for a request.
	 *
	 * @param int    $post_id      Withdrawal CPT ID.
	 * @param string $receipt_hash Stored SHA-256 receipt hash.
	 * @return string Lowercase 64-char HMAC-SHA-256 hex digest.
	 */
	public static function make_token( $post_id, $receipt_hash ) {

		return hash_hmac( 'sha256', absint( $post_id ) . '|' . (string) $receipt_hash, wp_salt( 'r54b_receipt' ) );
	}

	/**
	 * Constant-time check of a supplied token against the expected one.
	 *
	 * @param int    $post_id      Withdrawal CPT ID.
	 * @param string $token        Token supplied in the verification link.
	 * @param string $receipt_hash Stored SHA-256 receipt hash.
	 * @return bool
	 */
	public static function verify_token( $post_id, $token, $receipt_hash ) {

		if ( '' === (string) $receipt_hash || '' === (string) $token ) {
			return false;
		}

		return hash_equals( self::make_token( $post_id, $receipt_hash ), (string) $token );
	}

	/**
	 * Build the public verification URL for a request.
	 *
	 * @param int    $post_id      Withdrawal CPT ID.
	 * @param string $receipt_hash Stored SHA-256 receipt hash.
	 * @return string
	 */
	public static function verify_url( $post_id, $receipt_hash ) {

		return add_query_arg(
			array(
				'action'  => 'r54b_verify',
				'request' => absint( $post_id ),
				'token'   => self::make_token( $post_id, $receipt_hash ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Whether the verifiable-receipt link feature is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {

		return 'yes' === get_option( 'r54b_receipt_verify_enabled', 'yes' );
	}
}
