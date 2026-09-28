<?php
/**
 * Uninstall handler.
 *
 * Removes plugin options. Withdrawal request log entries (CPT) are preserved
 * by default for legal record-keeping. Set the R54B_DELETE_DATA constant
 * to true in wp-config.php to wipe everything, including stored requests.
 *
 * @package Recesso_54bis
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Remove plugin options.
delete_option( 'r54b_notify_email' );
delete_option( 'r54b_page_id' );
delete_option( 'r54b_version' );
delete_option( 'r54b_setup_completed' );
delete_option( 'r54b_setup_skipped' );

// Remove the per-user dismissal of the withdrawal page editor tip.
delete_metadata( 'user', 0, 'r54b_page_tip_dismissed', '', true );

// Optionally delete all withdrawal records.
if ( defined( 'R54B_DELETE_DATA' ) && R54B_DELETE_DATA ) {

	$r54b_posts = get_posts(
		array(
			'post_type'      => 'r54b_richiesta',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);

	foreach ( $r54b_posts as $r54b_post_id ) {
		wp_delete_post( $r54b_post_id, true );
	}

	// Drop the immutable audit-log table and its bookkeeping options. Kept by
	// default for legal record-keeping; only removed on explicit opt-in.
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-off teardown on uninstall; table name is built from $wpdb->prefix only and cannot be parameterised.
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'r54b_audit_log' );

	delete_option( 'r54b_audit_db_version' );
	delete_option( 'r54b_audit_tip_hash' );
	delete_option( 'r54b_audit_lock' );
}
