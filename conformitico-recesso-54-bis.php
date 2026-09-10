<?php
/**
 * Plugin Name:       Conformitico Recesso 54-bis for WooCommerce
 * Description:       Complete right-of-withdrawal toolkit under Directive 2011/83/EU (Italian art. 54-bis, Legislative Decree 206/2005), as amended by Directive (EU) 2023/2673: withdrawal form, checkout consents, model withdrawal form (Annex I part B), Article 16 exclusions (Italian art. 59, Legislative Decree 206/2005), durable-medium confirmation. Use with or without WooCommerce.
 * Version:           1.1.0
 * Requires at least: 6.0
 * Tested up to:      7.1
 * Requires PHP:      7.4
 * Author:            Samuele Madrigali
 * Author URI:        https://www.conformitico.it/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       conformitico-recesso-54-bis
 * Domain Path:       /languages
 * WC requires at least: 7.0
 * WC tested up to:   10.9
 *
 * @package Recesso_54bis
 *
 * Credits: this plugin builds on the foundations of "EU Withdrawal Compliance"
 * by Fernando Tellado, released under the GPLv2 or later. This is an
 * independent, restructured and Italian-specialised work distributed under the
 * same licence.
 */

// Prevent direct file access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'R54B_VERSION', '1.1.0' );
define( 'R54B_FILE', __FILE__ );
define( 'R54B_DIR', plugin_dir_path( __FILE__ ) );
define( 'R54B_URL', plugin_dir_url( __FILE__ ) );
define( 'R54B_BASENAME', plugin_basename( __FILE__ ) );

// Conformitico service URLs used by the admin touchpoints and the optional
// front-end credit. Single source of truth; override either with the
// `r54b_conformitico_url` filter. Update these to the final landing pages.
define( 'R54B_CONFORMITICO_URL', 'https://www.conformitico.it/' );
define( 'R54B_CONFORMITICO_CONTACT_URL', 'https://www.conformitico.it/contatti/' );
// Dedicated conversion landing page (with request form). Conversion CTAs point here.
define( 'R54B_CONFORMITICO_LANDING_URL', 'https://www.conformitico.it/revisione-recesso/' );

/**
 * PSR-4-style autoloader following the WordPress class-file naming convention.
 *
 * Maps `Conformitico\Recesso54bis\Sub\ClassName` to
 * `src/sub/class-classname.php` (sub-namespaces lowercased, class name
 * lowercased with underscores turned into hyphens).
 */
spl_autoload_register(
	function ( $class ) {

		$prefix = 'Conformitico\\Recesso54bis\\';
		$len    = strlen( $prefix );

		if ( 0 !== strncmp( $prefix, $class, $len ) ) {
			return;
		}

		$relative   = substr( $class, $len );
		$parts      = explode( '\\', $relative );
		$class_name = array_pop( $parts );

		$path = R54B_DIR . 'src/';

		if ( $parts ) {
			$path .= strtolower( implode( '/', $parts ) ) . '/';
		}

		$path .= 'class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';

		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

// Lifecycle hooks.
register_activation_hook( __FILE__, array( 'Conformitico\\Recesso54bis\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Conformitico\\Recesso54bis\\Plugin', 'deactivate' ) );

if ( ! function_exists( 'r54b_compute_receipt_hash' ) ) {
	/**
	 * Recompute the tamper-evident SHA-256 receipt hash for a withdrawal request.
	 *
	 * Public helper for dispute resolution: feed the stored request fields and
	 * compare the result with the hash kept by the customer. Thin wrapper around
	 * the canonical implementation in
	 * \Conformitico\Recesso54bis\SubmissionHandler::compute_receipt_hash().
	 *
	 * @since 1.2.1
	 *
	 * @param int    $post_id      Request post ID.
	 * @param string $name         Customer name.
	 * @param string $email        Customer email.
	 * @param string $order        Order reference.
	 * @param string $scope        Withdrawal scope.
	 * @param string $date         Order date.
	 * @param string $submitted_at Submission timestamp.
	 * @return string SHA-256 hash of the request payload.
	 */
	function r54b_compute_receipt_hash( $post_id, $name, $email, $order, $scope, $date, $submitted_at ) {
		return \Conformitico\Recesso54bis\SubmissionHandler::compute_receipt_hash(
			$post_id,
			$name,
			$email,
			$order,
			$scope,
			$date,
			$submitted_at
		);
	}
}

// Wire up the plugin.
\Conformitico\Recesso54bis\Plugin::boot();
