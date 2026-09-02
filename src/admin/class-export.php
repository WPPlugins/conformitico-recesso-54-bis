<?php
/**
 * Admin: CSV export of the withdrawal log for auditing.
 *
 * The trader carries the burden of proof for withdrawal handling, so this
 * provides a full, downloadable record of every request. Two entry points feed
 * it, both on the Requests list screen: the "Export to CSV" toolbar button,
 * which exports the current filtered view (status + date range + optional PII),
 * and the bulk action, which exports the hand-picked selection. This class owns
 * the CSV engine (column layout, streaming, formula-injection guard) that both
 * paths call into.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CSV export of the withdrawal log for auditing.
 */
class Export {

	/**
	 * Register the hooks owned by this service.
	 *
	 * The export is surfaced from the Requests list screen: the toolbar button
	 * (handled by Admin\Columns) and the bulk action (handled by Admin\BulkActions)
	 * both call stream_csv() directly, so this class registers no hooks of its own.
	 */
	public static function register() {}

	/**
	 * Human-readable label for a handling status.
	 *
	 * @param string $status Stored status value.
	 * @return string Translated label.
	 */
	public static function status_label( $status ) {

		$labels = array(
			'pending'   => __( 'Pending', 'conformitico-recesso-54-bis' ),
			'accepted'  => __( 'Accepted', 'conformitico-recesso-54-bis' ),
			'rejected'  => __( 'Rejected', 'conformitico-recesso-54-bis' ),
			'completed' => __( 'Completed', 'conformitico-recesso-54-bis' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Stream the given withdrawal posts as a CSV download and exit.
	 *
	 * @param WP_Post[] $posts       Withdrawal posts to export.
	 * @param bool      $include_pii Whether to add IP address and user-agent columns.
	 */
	public static function stream_csv( $posts, $include_pii = false ) {

		$filename = 'withdrawals-' . gmdate( 'Ymd-His' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=' . $filename );

		// php://output is the HTTP response body, not the filesystem, so the
		// WordPress filesystem API does not apply here.
		$output = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		// UTF-8 BOM so spreadsheet apps open accented characters correctly.
		fwrite( $output, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite

		$columns = array(
			__( 'ID', 'conformitico-recesso-54-bis' ),
			__( 'Submitted at (UTC)', 'conformitico-recesso-54-bis' ),
			__( 'Name', 'conformitico-recesso-54-bis' ),
			__( 'Email', 'conformitico-recesso-54-bis' ),
			__( 'Order', 'conformitico-recesso-54-bis' ),
			__( 'Order date', 'conformitico-recesso-54-bis' ),
			__( 'Scope', 'conformitico-recesso-54-bis' ),
			__( 'Status', 'conformitico-recesso-54-bis' ),
			__( 'Status changed at (UTC)', 'conformitico-recesso-54-bis' ),
			__( 'Acknowledgement sent', 'conformitico-recesso-54-bis' ),
			__( 'Acknowledgement sent at (UTC)', 'conformitico-recesso-54-bis' ),
			__( 'Receipt hash (SHA-256)', 'conformitico-recesso-54-bis' ),
			__( 'Excluded items', 'conformitico-recesso-54-bis' ),
			__( 'Selected products', 'conformitico-recesso-54-bis' ),
			__( 'Goods received (UTC)', 'conformitico-recesso-54-bis' ),
		);

		if ( $include_pii ) {
			$columns[] = __( 'IP address', 'conformitico-recesso-54-bis' );
			$columns[] = __( 'User agent', 'conformitico-recesso-54-bis' );
		}

		fputcsv( $output, array_map( array( self::class, 'csv_escape' ), $columns ) );

		foreach ( $posts as $post ) {

			$id    = $post->ID;
			$scope = get_post_meta( $id, '_r54b_scope', true );
			$scope = ( 'partial' === $scope )
				? __( 'Partial', 'conformitico-recesso-54-bis' )
				: __( 'Full', 'conformitico-recesso-54-bis' );

			$excluded     = get_post_meta( $id, '_r54b_excluded_items', true );
			$excluded_str = '';

			if ( is_array( $excluded ) && ! empty( $excluded ) ) {
				$parts = array();
				foreach ( $excluded as $item ) {
					$item_name = isset( $item['name'] ) ? (string) $item['name'] : '';
					$item_qty  = isset( $item['quantity'] ) ? (int) $item['quantity'] : 1;
					$parts[]   = $item_name . ' x' . $item_qty;
				}
				$excluded_str = implode( '; ', $parts );
			}

			$selected     = get_post_meta( $id, '_r54b_withdrawal_items', true );
			$selected_str = '';

			if ( is_array( $selected ) && ! empty( $selected ) ) {
				$parts = array();
				foreach ( $selected as $item ) {
					$item_name = isset( $item['name'] ) ? (string) $item['name'] : '';
					$item_qty  = isset( $item['qty'] ) ? (int) $item['qty'] : 1;
					$parts[]   = $item_name . ' x' . $item_qty;
				}
				$selected_str = implode( '; ', $parts );
			}

			$receipt_sent = ( '1' === get_post_meta( $id, '_r54b_receipt_sent', true ) )
				? __( 'Yes', 'conformitico-recesso-54-bis' )
				: __( 'No', 'conformitico-recesso-54-bis' );

			$row = array(
				$id,
				get_post_meta( $id, '_r54b_submitted_at', true ),
				get_post_meta( $id, '_r54b_name', true ),
				get_post_meta( $id, '_r54b_email', true ),
				get_post_meta( $id, '_r54b_order', true ),
				get_post_meta( $id, '_r54b_order_date', true ),
				$scope,
				self::status_label( get_post_meta( $id, '_r54b_status', true ) ),
				get_post_meta( $id, '_r54b_status_changed_at', true ),
				$receipt_sent,
				get_post_meta( $id, '_r54b_receipt_sent_at', true ),
				get_post_meta( $id, '_r54b_receipt_hash', true ),
				$excluded_str,
				$selected_str,
				get_post_meta( $id, '_r54b_goods_received_date', true ),
			);

			if ( $include_pii ) {
				$row[] = get_post_meta( $id, '_r54b_ip', true );
				$row[] = get_post_meta( $id, '_r54b_user_agent', true );
			}

			fputcsv( $output, array_map( array( self::class, 'csv_escape' ), $row ) );
		}

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		exit;
	}

	/**
	 * Neutralise CSV/formula injection in a cell value.
	 *
	 * Free-text fields (name, details) come from the public form, so a value that
	 * starts with a formula trigger is prefixed with a single quote to stop
	 * spreadsheet apps from executing it.
	 *
	 * @param mixed $value Cell value.
	 * @return string Safe cell value.
	 */
	public static function csv_escape( $value ) {

		$value = (string) $value;

		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r", "\n", "\0" ), true ) ) {
			$value = "'" . $value;
		}

		return $value;
	}
}
