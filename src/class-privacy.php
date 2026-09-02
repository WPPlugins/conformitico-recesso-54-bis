<?php
/**
 * Native WordPress GDPR / Personal Data integration.
 *
 * Surfaces withdrawal request data through the standard
 * Tools → Export Personal Data and Tools → Erase Personal Data
 * screens, and contributes a suggested Privacy Policy section.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Integrates withdrawal request data with WordPress' native privacy tools.
 */
class Privacy {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'admin_init', array( self::class, 'register_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_eraser' ) );
	}

	/**
	 * Register a suggested Privacy Policy section.
	 *
	 * Appears under Settings → Privacy → Policy Guide so the admin can paste
	 * the boilerplate into the public privacy policy of the site.
	 */
	public static function register_privacy_policy_content() {

		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content  = '<p>' . esc_html__( 'When you submit a withdrawal request through our right-of-withdrawal form, we collect and store the following personal data for the sole purpose of fulfilling the legal traceability of consumer rights under EU Directive 2023/2673:', 'conformitico-recesso-54-bis' ) . '</p>';
		$content .= '<ul>';
		$content .= '<li>' . esc_html__( 'Customer name and email address.', 'conformitico-recesso-54-bis' ) . '</li>';
		$content .= '<li>' . esc_html__( 'Order reference and order date.', 'conformitico-recesso-54-bis' ) . '</li>';
		$content .= '<li>' . esc_html__( 'IP address and browser User-Agent string used to submit the request.', 'conformitico-recesso-54-bis' ) . '</li>';
		$content .= '<li>' . esc_html__( 'Submission timestamp (UTC) and SHA-256 receipt hash.', 'conformitico-recesso-54-bis' ) . '</li>';
		$content .= '<li>' . esc_html__( 'Free-text details optionally provided by the customer.', 'conformitico-recesso-54-bis' ) . '</li>';
		$content .= '</ul>';
		$content .= '<p>' . esc_html__( 'Data is stored locally on this site and is never transmitted to third-party services. You can request access to or erasure of your withdrawal data through Tools → Export Personal Data and Tools → Erase Personal Data.', 'conformitico-recesso-54-bis' ) . '</p>';

		wp_add_privacy_policy_content(
			__( 'Recesso 54-bis', 'conformitico-recesso-54-bis' ),
			wp_kses_post( $content )
		);
	}

	/**
	 * Register the personal data exporter for withdrawal requests.
	 *
	 * @param array $exporters Existing exporters keyed by ID.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {

		$exporters['r54b'] = array(
			'exporter_friendly_name' => __( 'Recesso 54-bis', 'conformitico-recesso-54-bis' ),
			'callback'               => array( self::class, 'personal_data_exporter' ),
		);

		return $exporters;
	}

	/**
	 * Export every withdrawal request submitted with the given email.
	 *
	 * @param string $email_address Email address to look up.
	 * @param int    $page          Current export page (1-indexed).
	 * @return array {
	 *     @type array $data Exported groups.
	 *     @type bool  $done Whether the export has finished.
	 * }
	 */
	public static function personal_data_exporter( $email_address, $page = 1 ) {

		$export_items = array();
		$page         = max( 1, (int) $page );
		$per_page     = 50;

		$query = new \WP_Query(
			array(
				'post_type'      => 'r54b_richiesta',
				'post_status'    => 'any',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_r54b_email',
						'value'   => $email_address,
						'compare' => '=',
					),
				),
			)
		);

		foreach ( $query->posts as $post_id ) {

			$post    = get_post( $post_id );
			$details = $post ? $post->post_content : '';

			$data = array(
				array(
					'name'  => __( 'Customer name', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_name', true ),
				),
				array(
					'name'  => __( 'Customer email', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_email', true ),
				),
				array(
					'name'  => __( 'Order reference', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_order', true ),
				),
				array(
					'name'  => __( 'Order date', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_order_date', true ),
				),
				array(
					'name'  => __( 'Scope', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_scope', true ),
				),
				array(
					'name'  => __( 'Details', 'conformitico-recesso-54-bis' ),
					'value' => $details,
				),
				array(
					'name'  => __( 'IP address', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_ip', true ),
				),
				array(
					'name'  => __( 'User agent', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_user_agent', true ),
				),
				array(
					'name'  => __( 'Status', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_status', true ),
				),
				array(
					'name'  => __( 'Submitted at (UTC)', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_submitted_at', true ),
				),
				array(
					'name'  => __( 'Receipt hash (SHA-256)', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_receipt_hash', true ),
				),
				array(
					'name'  => __( 'Request identifier', 'conformitico-recesso-54-bis' ),
					'value' => get_post_meta( $post_id, '_r54b_uid', true ),
				),
			);

			// Strip empty rows so the export reads cleanly.
			$data = array_values(
				array_filter(
					$data,
					function ( $row ) {
						return '' !== (string) $row['value'];
					}
				)
			);

			$export_items[] = array(
				'group_id'    => 'r54b',
				'group_label' => __( 'Withdrawal requests', 'conformitico-recesso-54-bis' ),
				'item_id'     => 'r54b-' . $post_id,
				'data'        => $data,
			);
		}

		$done = $page >= max( 1, (int) $query->max_num_pages );

		return array(
			'data' => $export_items,
			'done' => $done,
		);
	}

	/**
	 * Register the personal data eraser for withdrawal requests.
	 *
	 * @param array $erasers Existing erasers keyed by ID.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {

		$erasers['r54b'] = array(
			'eraser_friendly_name' => __( 'Recesso 54-bis', 'conformitico-recesso-54-bis' ),
			'callback'             => array( self::class, 'personal_data_eraser' ),
		);

		return $erasers;
	}

	/**
	 * Erase every withdrawal request submitted with the given email.
	 *
	 * Always queries page 1 because each pass deletes its results, so the next
	 * batch of matching posts simply shifts up. The erase finishes as soon as
	 * a pass returns fewer rows than the page size.
	 *
	 * @param string $email_address Email address to look up.
	 * @param int    $page          Current page (unused, see method docblock).
	 * @return array
	 */
	public static function personal_data_eraser( $email_address, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found

		$items_removed  = false;
		$items_retained = false;
		$messages       = array();
		$per_page       = 50;

		$query = new \WP_Query(
			array(
				'post_type'      => 'r54b_richiesta',
				'post_status'    => 'any',
				'posts_per_page' => $per_page,
				'paged'          => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => '_r54b_email',
						'value'   => $email_address,
						'compare' => '=',
					),
				),
			)
		);

		foreach ( $query->posts as $post_id ) {

			if ( wp_delete_post( $post_id, true ) ) {
				$items_removed = true;
			} else {
				$items_retained = true;
				$messages[]     = sprintf(
					/* translators: %d: withdrawal request ID. */
					__( 'Withdrawal request #%d could not be deleted.', 'conformitico-recesso-54-bis' ),
					$post_id
				);
			}
		}

		$done = count( $query->posts ) < $per_page;

		return array(
			'items_removed'  => $items_removed,
			'items_retained' => $items_retained,
			'messages'       => $messages,
			'done'           => $done,
		);
	}
}
