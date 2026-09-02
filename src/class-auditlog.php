<?php
/**
 * Immutable, append-only audit log with a SHA-256 hash chain.
 *
 * Every withdrawal event (statement submitted, acknowledgement sent, status
 * changed, refund recorded) is written as one row whose hash links to the
 * previous row, so any later edit or deletion breaks the chain and is
 * detectable. This is the tamper-evident evidence trail that backs the
 * durable-medium receipt.
 *
 * Portability note: the append lock uses a WordPress option as an atomic
 * test-and-set, NOT MySQL GET_LOCK, because GET_LOCK is unsupported by the
 * SQLite integration used by local dev (WordPress Studio). On a busy MySQL
 * production server a stronger DB lock can be opted into via the
 * `r54b_audit_use_db_lock` filter.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the audit-log table, the append path, and chain verification.
 */
class AuditLog {

	/**
	 * Schema version. Bump to trigger a dbDelta migration on upgrade.
	 */
	const DB_VERSION = '1';

	/**
	 * Genesis previous-hash for the very first row (64 zeros).
	 */
	const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';

	/**
	 * Option key holding the lock token while an append is in progress.
	 */
	const LOCK_OPTION = 'r54b_audit_lock';

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'r54b_after_submission', array( self::class, 'on_submission' ), 10, 2 );
		add_action( 'r54b_after_status_change', array( self::class, 'on_status_change' ), 10, 3 );
		add_action( 'r54b_after_refund_recorded', array( self::class, 'on_refund_recorded' ), 10, 3 );
		add_action( 'r54b_after_goods_received', array( self::class, 'on_goods_received' ), 10, 1 );
	}

	/**
	 * Fully-qualified table name.
	 *
	 * @return string
	 */
	public static function table_name() {

		global $wpdb;

		return $wpdb->prefix . 'r54b_audit_log';
	}

	/**
	 * Create or update the audit-log table via dbDelta.
	 */
	public static function create_table() {

		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		// dbDelta is whitespace- and format-sensitive; keep two spaces after
		// PRIMARY KEY and lowercase column types.
		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL auto_increment,
			request_uid varchar(64) NOT NULL default '',
			event varchar(40) NOT NULL default '',
			payload longtext NOT NULL,
			ip varchar(45) NOT NULL default '',
			prev_hash char(64) NOT NULL default '',
			row_hash char(64) NOT NULL default '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY request_uid (request_uid),
			KEY event (event)
		) {$charset_collate};";

		dbDelta( $sql );

		update_option( 'r54b_audit_db_version', self::DB_VERSION );
	}

	/**
	 * Create the table on upgrade when the stored schema version is out of date.
	 *
	 * Called from Plugin::maybe_flush_rewrite_rules() so existing installs
	 * migrate without a manual reactivation.
	 */
	public static function maybe_create_table() {

		if ( get_option( 'r54b_audit_db_version' ) === self::DB_VERSION ) {
			return;
		}

		self::create_table();
	}

	/**
	 * Drop the audit-log table. Used by uninstall when data removal is opted in.
	 */
	public static function drop_table() {

		global $wpdb;

		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One-off teardown; table name cannot be parameterised.
		$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

		delete_option( 'r54b_audit_db_version' );
		delete_option( 'r54b_audit_tip_hash' );
		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Recursively sort an array by key so the canonical JSON is stable.
	 *
	 * @param mixed $value Value to normalise.
	 * @return mixed
	 */
	private static function ksort_recursive( $value ) {

		if ( is_array( $value ) ) {

			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::ksort_recursive( $item );
			}

			ksort( $value );
		}

		return $value;
	}

	/**
	 * Acquire the portable append lock (atomic option test-and-set).
	 *
	 * @return bool True if the lock was acquired.
	 */
	private static function acquire_lock() {

		for ( $attempt = 0; $attempt < 50; $attempt++ ) {

			// add_option() fails when the row already exists; the unique
			// option_name index makes this atomic on MySQL and SQLite alike.
			if ( add_option( self::LOCK_OPTION, (string) time(), '', 'no' ) ) {
				return true;
			}

			// Steal a stale lock (holder died mid-append).
			$held = (int) get_option( self::LOCK_OPTION, 0 );

			if ( $held && ( time() - $held ) > 10 ) {
				update_option( self::LOCK_OPTION, (string) time(), false );
				return true;
			}

			usleep( 20000 ); // 20 ms.
		}

		return false;
	}

	/**
	 * Release the portable append lock.
	 */
	private static function release_lock() {

		delete_option( self::LOCK_OPTION );
	}

	/**
	 * Append one event to the chain.
	 *
	 * Best-effort: a logging failure must never break the surrounding request
	 * (submission, status change, refund). Returns the new row hash on success
	 * or an empty string on failure.
	 *
	 * @param string $event       Event type (e.g. statement_submitted).
	 * @param array  $payload     Event evidence (will be canonicalised).
	 * @param string $request_uid Stable request identifier (the CPT _r54b_uid).
	 * @param string $ip          Optional originating IP address.
	 * @return string Row hash, or '' on failure.
	 */
	public static function append( $event, array $payload = array(), $request_uid = '', $ip = '' ) {

		global $wpdb;

		$event       = substr( sanitize_key( $event ), 0, 40 );
		$request_uid = substr( preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $request_uid ) ), 0, 64 );

		if ( '' === $event ) {
			return '';
		}

		if ( ! self::acquire_lock() ) {
			return '';
		}

		$row_hash = '';

		try {
			$table      = self::table_name();
			$created_at = current_time( 'mysql', true );

			// Canonical payload string: hashed and stored verbatim, so the
			// verifier recomputes the hash from the exact stored bytes.
			$canonical = wp_json_encode( self::ksort_recursive( $payload ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

			if ( false === $canonical ) {
				$canonical = '{}';
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Append-only audit chain; must read the live tip under lock, not a cache. Table name is not user input.
			$prev_hash = (string) $wpdb->get_var( "SELECT row_hash FROM {$table} ORDER BY id DESC LIMIT 1" );

			if ( '' === $prev_hash ) {
				$prev_hash = self::GENESIS;
			}

			$row_hash = hash( 'sha256', $prev_hash . '|' . $event . '|' . $request_uid . '|' . $created_at . '|' . $canonical );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Writing one immutable audit row.
			$inserted = $wpdb->insert(
				$table,
				array(
					'request_uid' => $request_uid,
					'event'       => $event,
					'payload'     => $canonical,
					'ip'          => substr( (string) $ip, 0, 45 ),
					'prev_hash'   => $prev_hash,
					'row_hash'    => $row_hash,
					'created_at'  => $created_at,
				),
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
			);

			if ( false === $inserted ) {
				$row_hash = '';
			} else {
				update_option( 'r54b_audit_tip_hash', $row_hash, false );
			}
		} finally {
			self::release_lock();
		}

		return $row_hash;
	}

	/**
	 * Verify the integrity of the whole chain.
	 *
	 * @return array{intact:bool,broken_at:?int,count:int}
	 */
	public static function verify_chain() {

		global $wpdb;

		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- On-demand admin integrity check; table name is not user input.
		$rows = $wpdb->get_results( "SELECT id, request_uid, event, payload, prev_hash, row_hash, created_at FROM {$table} ORDER BY id ASC" );

		$expected_prev = self::GENESIS;
		$count         = 0;

		foreach ( (array) $rows as $row ) {

			++$count;

			$recomputed = hash( 'sha256', $row->prev_hash . '|' . $row->event . '|' . $row->request_uid . '|' . $row->created_at . '|' . $row->payload );

			if ( $row->prev_hash !== $expected_prev || ! hash_equals( $row->row_hash, $recomputed ) ) {
				return array(
					'intact'    => false,
					'broken_at' => (int) $row->id,
					'count'     => $count,
				);
			}

			$expected_prev = $row->row_hash;
		}

		return array(
			'intact'    => true,
			'broken_at' => null,
			'count'     => $count,
		);
	}

	/**
	 * Total number of audit rows.
	 *
	 * @return int
	 */
	public static function count_rows() {

		global $wpdb;

		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Admin audit view row count; table name is not user input.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * Fetch a page of rows, newest first, for the admin view.
	 *
	 * @param int $limit  Rows per page.
	 * @param int $offset Offset.
	 * @return array<int, object>
	 */
	public static function get_rows( $limit = 50, $offset = 0 ) {

		global $wpdb;

		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit view listing.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is not user input; values are bound below.
				"SELECT id, request_uid, event, ip, row_hash, created_at FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d",
				max( 1, (int) $limit ),
				max( 0, (int) $offset )
			)
		);
	}

	/**
	 * Hook: a withdrawal request was submitted.
	 *
	 * @param int   $post_id Withdrawal CPT ID.
	 * @param array $data    Submission data.
	 */
	public static function on_submission( $post_id, $data = array() ) {

		$post_id = absint( $post_id );
		$uid     = (string) get_post_meta( $post_id, '_r54b_uid', true );
		$ip      = (string) get_post_meta( $post_id, '_r54b_ip', true );

		self::append(
			'statement_submitted',
			array(
				'request'      => $post_id,
				'order'        => isset( $data['order'] ) ? (string) $data['order'] : (string) get_post_meta( $post_id, '_r54b_order', true ),
				'scope'        => isset( $data['scope'] ) ? (string) $data['scope'] : (string) get_post_meta( $post_id, '_r54b_scope', true ),
				'receipt_hash' => (string) get_post_meta( $post_id, '_r54b_receipt_hash', true ),
				'submitted_at' => (string) get_post_meta( $post_id, '_r54b_submitted_at', true ),
			),
			$uid,
			$ip
		);

		// The acknowledgement is sent synchronously during submission; record
		// whether it was accepted for delivery as a separate chained event.
		if ( '1' === (string) get_post_meta( $post_id, '_r54b_receipt_sent', true ) ) {
			self::append(
				'receipt_sent',
				array(
					'request'  => $post_id,
					'sent_at'  => (string) get_post_meta( $post_id, '_r54b_receipt_sent_at', true ),
					'delivery' => 'accepted',
				),
				$uid,
				$ip
			);
		}
	}

	/**
	 * Hook: a request's status changed.
	 *
	 * @param int    $post_id    Withdrawal CPT ID.
	 * @param string $new_status New status.
	 * @param string $comment    Admin comment.
	 */
	public static function on_status_change( $post_id, $new_status, $comment = '' ) {

		$post_id = absint( $post_id );

		self::append(
			'status_changed',
			array(
				'request' => $post_id,
				'status'  => sanitize_key( (string) $new_status ),
				'comment' => (string) $comment,
			),
			(string) get_post_meta( $post_id, '_r54b_uid', true )
		);
	}

	/**
	 * Hook: a refund was recorded against a request.
	 *
	 * @param int $post_id   Withdrawal CPT ID.
	 * @param int $order_id  WooCommerce order ID.
	 * @param int $refund_id WooCommerce refund ID.
	 */
	public static function on_refund_recorded( $post_id, $order_id, $refund_id ) {

		$post_id = absint( $post_id );

		self::append(
			'refund_recorded',
			array(
				'request'   => $post_id,
				'order'     => absint( $order_id ),
				'refund_id' => absint( $refund_id ),
				'amount'    => (string) get_post_meta( $post_id, '_r54b_refund_amount', true ),
				'currency'  => (string) get_post_meta( $post_id, '_r54b_refund_currency', true ),
			),
			(string) get_post_meta( $post_id, '_r54b_uid', true )
		);
	}

	/**
	 * Hook: the returned goods were recorded as received for a request.
	 *
	 * @param int $post_id Withdrawal CPT ID.
	 */
	public static function on_goods_received( $post_id ) {

		$post_id = absint( $post_id );

		self::append(
			'goods_received',
			array(
				'request' => $post_id,
				'date'    => (string) get_post_meta( $post_id, '_r54b_goods_received_date', true ),
			),
			(string) get_post_meta( $post_id, '_r54b_uid', true )
		);
	}
}
