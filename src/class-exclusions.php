<?php
/**
 * Article 16 exclusions: products that fall outside the right of withdrawal.
 *
 * Article 16 of Directive 2011/83/EU lists categories of goods and services
 * exempted from the right of withdrawal (custom-made, perishable, sealed
 * digital content, hygiene-sealed items, etc.). This module lets the shop
 * mark individual products or whole categories as excluded so that any
 * withdrawal request landing on an order containing those items is flagged
 * for the admin to review — never auto-rejected, since a partial withdrawal
 * over the non-excluded items can still be valid.
 *
 * Hierarchical exclusion: when a parent category is marked, all of its
 * descendants inherit the exclusion automatically.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Article 16 exclusion service: per-product and per-category withdrawal
 * status, inheritance resolution and the public excluded-product notice.
 */
class Exclusions {

	/**
	 * Register the hooks owned by this service.
	 */
	public static function register() {

		add_action( 'admin_init', array( self::class, 'migrate_excluded_categories_option' ) );
		add_action( 'woocommerce_product_options_general_product_data', array( self::class, 'render_product_exclusion_field' ) );
		add_action( 'woocommerce_process_product_meta', array( self::class, 'save_product_exclusion_field' ) );
		add_action( 'product_cat_edit_form_fields', array( self::class, 'render_category_status_field' ) );
		add_action( 'edited_product_cat', array( self::class, 'save_category_status_field' ) );
		add_action( 'create_product_cat', array( self::class, 'save_category_status_field' ) );
		add_action( 'woocommerce_single_product_summary', array( self::class, 'render_product_excluded_notice' ), 25 );
		add_shortcode( 'r54b_avviso_esclusione', array( self::class, 'excluded_notice_shortcode' ) );

		// Snapshot of each line item's withdrawal status at purchase time. The
		// hook runs for the classic checkout and for the Checkout block (Store
		// API OrderController calls WC_Checkout::create_order_line_items()).
		add_action( 'woocommerce_checkout_create_order_line_item', array( self::class, 'snapshot_line_item_status' ), 10, 4 );
	}

	/**
	 * Read the excluded categories option as a clean array of integer term IDs.
	 *
	 * Back-compat helper for the pre-1.5.0 settings-page chip picker that has
	 * been retired in favour of per-category and per-product dropdowns. The
	 * resolver still consults this list when computing inheritance so existing
	 * configurations keep working until the merchant saves the new dropdown on
	 * each category. `self::migrate_excluded_categories_option()` rewrites
	 * those values into term meta on the next admin request, after which this
	 * function simply returns an empty list.
	 *
	 * @return array<int, int>
	 */
	public static function get_excluded_category_ids() {

		$value = (array) get_option( 'r54b_excluded_categories', array() );

		return array_values( array_unique( array_filter( array_map( 'absint', $value ) ) ) );
	}

	/**
	 * One-time migration from the retired `r54b_excluded_categories`
	 * option (used by 1.4.x) to the per-category `_r54b_withdrawal_status`
	 * term meta.
	 *
	 * Every category previously listed in the option gets its term meta set to
	 * 'art16_other' (the closest equivalent of the old "excluded, no consent"
	 * semantics). Categories already carrying an explicit non-standard status
	 * are left untouched. Runs once per install — the migration flag is what
	 * gates re-entry.
	 */
	public static function migrate_excluded_categories_option() {

		if ( get_option( 'r54b_excluded_categories_migrated' ) ) {
			return;
		}

		$ids = (array) get_option( 'r54b_excluded_categories', array() );

		foreach ( $ids as $term_id ) {

			$term_id = absint( $term_id );

			if ( ! $term_id ) {
				continue;
			}

			$existing = (string) get_term_meta( $term_id, '_r54b_withdrawal_status', true );

			if ( '' === $existing ) {
				update_term_meta( $term_id, '_r54b_withdrawal_status', 'art16_other' );
			}
		}

		delete_option( 'r54b_excluded_categories' );

		update_option( 'r54b_excluded_categories_migrated', 1, false );
	}

	/**
	 * Build a short breadcrumb-style label for a product_cat term so the admin
	 * can disambiguate two categories that share the same leaf name.
	 *
	 * @param WP_Term $term Term object.
	 * @return string Empty string if the term has no parent.
	 */
	public static function get_category_breadcrumb( $term ) {

		if ( ! $term instanceof \WP_Term ) {
			return '';
		}

		$ancestors = get_ancestors( $term->term_id, 'product_cat' );

		if ( empty( $ancestors ) ) {
			return '';
		}

		$ancestors = array_reverse( $ancestors );
		$names     = array();

		foreach ( $ancestors as $ancestor_id ) {

			$ancestor = get_term( (int) $ancestor_id, 'product_cat' );

			if ( $ancestor instanceof \WP_Term ) {
				$names[] = $ancestor->name;
			}
		}

		return implode( ' › ', $names );
	}

	/**
	 * Find the WP_Term that makes a product inherit an *excluded* status from
	 * its categories. Back-compat wrapper around the new resolver: returns the
	 * inherited term only when its status excludes the product from withdrawal
	 * (Art. 16(m) digital content or any other Article 16 exception). Returns
	 * null when the inheritance is "service-start consent", which keeps the
	 * withdrawal right and therefore does not count as excluded.
	 *
	 * @param int $product_id Product ID.
	 * @return WP_Term|null
	 */
	public static function get_inherited_exclusion_term( $product_id ) {

		$inherited = self::get_inherited_withdrawal_status( $product_id );

		if ( ! $inherited ) {
			return null;
		}

		if ( ! self::is_excluded_status( $inherited['status'] ) ) {
			return null;
		}

		return $inherited['term'];
	}

	/**
	 * Allowed values for the per-product / per-category withdrawal status.
	 *
	 * One dropdown drives both the Article 16 exclusion flag and the matching
	 * checkout consent in a single choice. The empty value means "inherit from
	 * category" when used on a product and "no status" when used on a category
	 * (status='standard' effectively).
	 *
	 * @return array<string, string>
	 */
	public static function get_withdrawal_status_options() {

		return array(
			'standard'             => __( 'Standard — withdrawal applies', 'conformitico-recesso-54-bis' ),
			'art16m_digital'       => __( 'Digital content (art. 59(1)(o) Consumer Code / Art. 16(m) Dir. 2011/83/EU) — excluded, mandatory checkout consent', 'conformitico-recesso-54-bis' ),
			'art14_4a_service'     => __( 'Service started early (art. 57(3) Consumer Code / Art. 14(4)(a) Dir. 2011/83/EU) — withdrawal applies, optional consent for pro-rata billing', 'conformitico-recesso-54-bis' ),
			'art16l_accommodation' => __( 'Dated accommodation, transport, car rental, catering or leisure (art. 59(1)(n) Consumer Code / Art. 16(l) Dir. 2011/83/EU) — excluded, no consent needed', 'conformitico-recesso-54-bis' ),
			'art16cd_goods'        => __( 'Made-to-measure, personalised or perishable goods (art. 59(1)(c)(d) Consumer Code / Art. 16(c)(d) Dir. 2011/83/EU) — excluded, no consent needed', 'conformitico-recesso-54-bis' ),
			'art16_other'          => __( 'Sealed goods or other exclusion — hygiene-sealed goods, sealed audio, video or software media (art. 59(1)(e)(i) Consumer Code / Art. 16(e)(i) Dir. 2011/83/EU) — withdrawal applies until unsealed, so order emails keep the withdrawal notice', 'conformitico-recesso-54-bis' ),
		);
	}

	/**
	 * Whether a withdrawal status string is one of the valid non-standard values.
	 *
	 * @param string $status Status candidate.
	 * @return bool
	 */
	public static function is_valid_withdrawal_status( $status ) {

		return in_array(
			(string) $status,
			array( 'standard', 'art16m_digital', 'art14_4a_service', 'art16l_accommodation', 'art16cd_goods', 'art16_other' ),
			true
		);
	}

	/**
	 * Whether a withdrawal status is one of the "excluded from withdrawal" values.
	 *
	 * The four excluded statuses are Article 16(m) digital content, Article
	 * 16(l) dated services (accommodation, transport, car rental, catering,
	 * leisure), Article 16(c)(d) made-to-measure or perishable goods and the
	 * "sealed goods or other Article 16 exception" (16(e)(i), which still
	 * allows withdrawal until the goods are unsealed). The
	 * service-start status (Art. 14(4)(a)) is *not* excluded — the consumer keeps
	 * the right and only the pro-rata billing changes — so it returns false.
	 *
	 * Centralises the membership test that used to be repeated inline across the
	 * exclusion and settings modules, so adding another excluded status later is
	 * a one-line change here.
	 *
	 * @param string $status Status candidate.
	 * @return bool
	 */
	public static function is_excluded_status( $status ) {

		return in_array(
			(string) $status,
			array( 'art16m_digital', 'art16l_accommodation', 'art16cd_goods', 'art16_other' ),
			true
		);
	}

	/**
	 * Effective withdrawal status for a product, walking up category inheritance
	 * and applying back-compat with the pre-1.5.0 flags.
	 *
	 * Resolution order:
	 *   1. The product's own `_r54b_withdrawal_status` meta if it carries
	 *      any valid status — including 'standard', which here means "override
	 *      whatever the category inheritance would otherwise apply".
	 *   2. Back-compat with the 1.5.0 beta consent/exclusion checkboxes.
	 *   3. Inherited from the product's categories (and their ancestors).
	 *   4. 'standard' (no exclusion, no consent).
	 *
	 * @param int $product_id Product ID.
	 * @return string One of the keys of get_withdrawal_status_options().
	 */
	public static function get_product_withdrawal_status( $product_id ) {

		$product_id = absint( $product_id );

		if ( ! $product_id ) {
			return 'standard';
		}

		$own = (string) get_post_meta( $product_id, '_r54b_withdrawal_status', true );

		if ( self::is_valid_withdrawal_status( $own ) ) {
			return $own;
		}

		// Back-compat: products coming from 1.4.x carry a `_r54b_excluded`
		// boolean instead of the new status. Treat it as "other Article 16
		// exception" so the exclusion keeps working until the merchant edits
		// the product and the save handler upgrades the meta.
		$legacy_excluded = (string) get_post_meta( $product_id, '_r54b_excluded', true );
		if ( 'yes' === $legacy_excluded ) {
			return 'art16_other';
		}

		$inherited = self::get_inherited_withdrawal_status( $product_id );

		if ( null !== $inherited ) {
			return $inherited['status'];
		}

		return 'standard';
	}

	/**
	 * Find the closest product_cat ancestor that defines a non-standard status.
	 *
	 * Mirrors the previous `self::get_inherited_exclusion_term()` helper
	 * but resolves the full status string instead of a boolean, so a parent
	 * category flagged as Art. 16(m) digital propagates the consent down too.
	 *
	 * @param int $product_id Product ID.
	 * @return array{term: WP_Term, status: string}|null
	 */
	public static function get_inherited_withdrawal_status( $product_id ) {

		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return null;
		}

		$product_id = absint( $product_id );

		if ( ! $product_id ) {
			return null;
		}

		$product_terms = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );

		if ( is_wp_error( $product_terms ) || empty( $product_terms ) ) {
			return null;
		}

		$legacy_excluded_ids = self::get_excluded_category_ids();

		foreach ( $product_terms as $term_id ) {

			$term_id = (int) $term_id;
			$chain   = array_merge(
				array( $term_id ),
				array_map( 'intval', get_ancestors( $term_id, 'product_cat' ) )
			);

			foreach ( $chain as $candidate_id ) {

				$term_status = (string) get_term_meta( $candidate_id, '_r54b_withdrawal_status', true );

				if ( self::is_valid_withdrawal_status( $term_status ) && 'standard' !== $term_status ) {

					$term = get_term( $candidate_id, 'product_cat' );

					if ( $term instanceof \WP_Term ) {
						return array(
							'term'   => $term,
							'status' => $term_status,
						);
					}
				}

				if ( in_array( $candidate_id, $legacy_excluded_ids, true ) ) {

					$term = get_term( $candidate_id, 'product_cat' );

					if ( $term instanceof \WP_Term ) {
						return array(
							'term'   => $term,
							'status' => 'art16_other',
						);
					}
				}
			}
		}

		return null;
	}

	/**
	 * Render the per-product withdrawal status dropdown in the product editor.
	 *
	 * The select is always enabled — choosing any explicit option (including
	 * "Standard") overrides whatever the categories would otherwise inherit.
	 * Leaving it on "Inherit from category" simply clears the per-product meta
	 * and lets the inheritance resolver decide.
	 *
	 * Inheritance is signalled in the description (not by disabling the field)
	 * so the merchant can always override per product, even when a category is
	 * already marked.
	 */
	public static function render_product_exclusion_field() {

		global $post;

		$product_id = ( $post && isset( $post->ID ) ) ? (int) $post->ID : 0;
		$own        = $product_id ? (string) get_post_meta( $product_id, '_r54b_withdrawal_status', true ) : '';
		$inherited  = $product_id ? self::get_inherited_withdrawal_status( $product_id ) : null;
		$options    = self::get_withdrawal_status_options();

		if ( $inherited ) {

			$inherited_status_label = isset( $options[ $inherited['status'] ] )
				? $options[ $inherited['status'] ]
				: $inherited['status'];

			/* translators: %s: short label of the status inherited from the category, e.g. "Digital content (Art. 16(m))". */
			$inherit_option_label = sprintf( __( '— Inherit from category: %s', 'conformitico-recesso-54-bis' ), $inherited_status_label );

			$description = sprintf(
				/* translators: 1: status label, 2: parent category name. */
				__( 'This product inherits “%1$s” from the “%2$s” category. Pick an explicit status to override it for this product only, including <em>Standard</em> to restore the regular right of withdrawal.', 'conformitico-recesso-54-bis' ),
				$inherited_status_label,
				$inherited['term']->name
			);

		} else {

			$inherit_option_label = __( '— Inherit from category (Standard)', 'conformitico-recesso-54-bis' );
			$description          = __( 'Defines whether this product is excluded from the EU right of withdrawal and which checkout consent (if any) is shown to the customer. Categories can set a default that products inherit.', 'conformitico-recesso-54-bis' );
		}

		$select_options = array( '' => $inherit_option_label ) + $options;
		?>
		<p class="form-field _r54b_withdrawal_status_field">
			<label for="_r54b_withdrawal_status"><?php esc_html_e( 'Withdrawal status', 'conformitico-recesso-54-bis' ); ?></label>
			<select id="_r54b_withdrawal_status" name="_r54b_withdrawal_status" class="select short">
				<?php foreach ( $select_options as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $own, $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="form-field r54b-status-description-row">
			<span class="description">
				<?php
				echo wp_kses(
					$description,
					array(
						'em'     => array(),
						'strong' => array(),
					)
				);
				?>
			</span>
		</p>
		<?php
	}

	/**
	 * Persist the per-product withdrawal status when the product is saved.
	 *
	 * Any of the four valid statuses (Standard, Digital content, Service early,
	 * Other Article 16) is stored verbatim — including 'standard', which the
	 * merchant can pick to explicitly override an inherited category status.
	 * An empty value means "inherit from category" and clears the meta.
	 *
	 * @param int $post_id Product ID.
	 */
	public static function save_product_exclusion_field( $post_id ) {

		if ( ! isset( $_POST['woocommerce_meta_nonce'] )
			|| ! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ),
				'woocommerce_save_data'
			)
		) {
			return;
		}

		if ( ! current_user_can( 'edit_product', $post_id ) ) {
			return;
		}

		$raw = isset( $_POST['_r54b_withdrawal_status'] )
			? sanitize_key( wp_unslash( $_POST['_r54b_withdrawal_status'] ) )
			: '';

		if ( self::is_valid_withdrawal_status( $raw ) ) {
			update_post_meta( $post_id, '_r54b_withdrawal_status', $raw );
		} else {
			delete_post_meta( $post_id, '_r54b_withdrawal_status' );
		}

		// Tidy up the 1.4.x boolean flag so the effective status is always
		// driven by the new dropdown after the first save.
		delete_post_meta( $post_id, '_r54b_excluded' );
	}

	/**
	 * Render the same withdrawal-status dropdown in the product category editor.
	 *
	 * @param WP_Term $term Term being edited.
	 */
	public static function render_category_status_field( $term ) {

		if ( ! $term instanceof \WP_Term ) {
			return;
		}

		$current = (string) get_term_meta( $term->term_id, '_r54b_withdrawal_status', true );

		// The category dropdown has no use for an explicit "Standard" entry: the
		// empty option below already means "standard, no exclusion", and the save
		// handler stores no term meta for it. Offering both confused merchants, who
		// picked the explicit "Standard" and saw it apparently not persist (the
		// handler clears the meta for 'standard' exactly as it does for ''). Drop it
		// here; the per-product selector keeps it because there it is a real override
		// of whatever the category would otherwise inherit.
		$status_options = self::get_withdrawal_status_options();
		unset( $status_options['standard'] );

		$options = array(
			'' => __( '— Standard (no exclusion, no checkout consent)', 'conformitico-recesso-54-bis' ),
		) + $status_options;

		wp_nonce_field( 'r54b_save_category_status', 'r54b_category_status_nonce' );
		?>
		<tr class="form-field r54b-status-row">
			<th scope="row"><label for="_r54b_withdrawal_status"><?php esc_html_e( 'Withdrawal status', 'conformitico-recesso-54-bis' ); ?></label></th>
			<td>
				<select name="_r54b_withdrawal_status" id="_r54b_withdrawal_status" style="width: 30em; max-width: 100%;">
					<?php foreach ( $options as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><?php esc_html_e( 'Default status for every product in this category and its descendants. Individual products can override this.', 'conformitico-recesso-54-bis' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Persist the withdrawal status from the category editor.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save_category_status_field( $term_id ) {

		if ( ! isset( $_POST['r54b_category_status_nonce'] )
			|| ! wp_verify_nonce(
				sanitize_text_field( wp_unslash( $_POST['r54b_category_status_nonce'] ) ),
				'r54b_save_category_status'
			)
		) {
			return;
		}

		if ( ! current_user_can( 'manage_product_terms' ) ) {
			return;
		}

		$raw = isset( $_POST['_r54b_withdrawal_status'] )
			? sanitize_key( wp_unslash( $_POST['_r54b_withdrawal_status'] ) )
			: '';

		if ( '' === $raw || ! self::is_valid_withdrawal_status( $raw ) || 'standard' === $raw ) {
			delete_term_meta( $term_id, '_r54b_withdrawal_status' );
		} else {
			update_term_meta( $term_id, '_r54b_withdrawal_status', $raw );
		}
	}

	/**
	 * Whether at least one product or product category carries a given withdrawal status.
	 *
	 * Used by the Overview checklist to tell the owner when a checkout consent is
	 * switched on but nothing in the catalogue would ever trigger it. Only the
	 * first match is fetched, so this stays cheap on large catalogues.
	 *
	 * @param string $status Canonical withdrawal status (e.g. 'art16m_digital').
	 * @return bool
	 */
	public static function has_items_with_status( $status ) {

		$status = sanitize_key( $status );

		if ( '' === $status || ! post_type_exists( 'product' ) ) {
			return false;
		}

		$meta_query = array(
			array(
				'key'   => '_r54b_withdrawal_status',
				'value' => $status,
			),
		);

		$products = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'meta_query'     => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only single-row existence check.
			)
		);

		if ( ! empty( $products ) ) {
			return true;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 1,
				'meta_query' => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only single-row existence check.
			)
		);

		return ! is_wp_error( $terms ) && ! empty( $terms );
	}

	/**
	 * Whether a product (by ID) is excluded from the right of withdrawal.
	 *
	 * Derived from the canonical withdrawal status: the three "excluded" statuses
	 * — Article 16(m) digital content, Article 16(l) dated services and any other
	 * Article 16 exception — return true; the service-start consent does not
	 * exclude the product since the consumer keeps the right (only the pro-rata
	 * billing changes).
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function is_product_excluded( $product_id ) {

		$status = self::get_product_withdrawal_status( $product_id );

		return self::is_excluded_status( $status );
	}

	/**
	 * Resolve the withdrawal status of a product line, variation-aware.
	 *
	 * A variation carrying its own non-standard status wins over its parent;
	 * otherwise the parent product decides (variations have no categories).
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID, 0 when none.
	 * @return string
	 */
	public static function resolve_line_status( $product_id, $variation_id = 0 ) {

		if ( $variation_id ) {
			$variation_status = self::get_product_withdrawal_status( $variation_id );

			if ( 'standard' !== $variation_status ) {
				return $variation_status;
			}
		}

		return self::get_product_withdrawal_status( $product_id );
	}

	/**
	 * Store the withdrawal status of a line item at checkout.
	 *
	 * Hooked to `woocommerce_checkout_create_order_line_item`. The status is
	 * kept in hidden item meta so later emails and withdrawal requests judge the
	 * item by what applied at purchase time, even if the product is deleted or
	 * its status or category changes afterwards.
	 *
	 * @param \WC_Order_Item_Product $item          Line item being created.
	 * @param string                 $cart_item_key Cart item key (unused).
	 * @param array                  $values        Cart item values (unused).
	 * @param \WC_Order              $order         Order (unused).
	 */
	public static function snapshot_line_item_status( $item, $cart_item_key, $values, $order ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed

		if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) || ! method_exists( $item, 'update_meta_data' ) ) {
			return;
		}

		$variation_id = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;

		$item->update_meta_data( '_r54b_withdrawal_status', self::resolve_line_status( (int) $item->get_product_id(), $variation_id ) );
	}

	/**
	 * Withdrawal status of an order line item.
	 *
	 * Prefers the snapshot taken at checkout; falls back to the current product
	 * status for orders without one (created in the admin, via REST, or before
	 * version 1.3.0).
	 *
	 * @param object $item WC order item.
	 * @return string
	 */
	public static function get_item_withdrawal_status( $item ) {

		if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) ) {
			return 'standard';
		}

		$snapshot = method_exists( $item, 'get_meta' ) ? (string) $item->get_meta( '_r54b_withdrawal_status' ) : '';

		if ( self::is_valid_withdrawal_status( $snapshot ) ) {
			return $snapshot;
		}

		$variation_id = method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0;

		return self::resolve_line_status( (int) $item->get_product_id(), $variation_id );
	}

	/**
	 * Build the list of excluded items contained in a WooCommerce order.
	 *
	 * Returns an array of associative arrays with `product_id`, `name` and
	 * `quantity` so the admin notification and the CPT detail screen can show
	 * them without re-loading the order.
	 *
	 * @param int $wc_order_id WC order ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_excluded_items_in_order( $wc_order_id ) {

		if ( ! function_exists( 'wc_get_order' ) ) {
			return array();
		}

		$order = wc_get_order( absint( $wc_order_id ) );

		if ( ! $order ) {
			return array();
		}

		$excluded = array();

		foreach ( $order->get_items() as $item ) {

			if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) ) {
				continue;
			}

			if ( ! self::is_excluded_status( self::get_item_withdrawal_status( $item ) ) ) {
				continue;
			}

			$excluded[] = array(
				'product_id' => (int) $item->get_product_id(),
				'name'       => $item->get_name(),
				'quantity'   => method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 1,
			);
		}

		return $excluded;
	}

	/**
	 * Whether no line item of an order can be withdrawn from at the time of the order emails.
	 *
	 * Used to avoid telling the customer, in the order emails, that they can
	 * withdraw within 14 days when nothing in the order can be withdrawn from.
	 * Deliberately narrower than is_excluded_status(): an item counts only when
	 * its exclusion does not depend on what happens after the order.
	 *
	 * - 'art16l_accommodation' (Art. 16(l)) and 'art16cd_goods' (Art. 16(c)(d)): always.
	 * - 'art16m_digital' (Art. 16(m)): only when $digital_consent_confirmed is
	 *   true. The right is lost only with the consent *and* its confirmation on
	 *   a durable medium, and even then only once access begins: callers that
	 *   suppress the notice for these items should say so (see EmailNotice).
	 * - 'art16_other' never counts: it covers hygiene-sealed goods and sealed
	 *   media (Art. 16(e) and (i)), which keep the right until unsealed after
	 *   delivery.
	 *
	 * @param \WC_Order|int $order                     WC order or order ID.
	 * @param bool|null     $digital_consent_confirmed Whether the digital-content consent is
	 *                                                 recorded and confirmed to the customer.
	 *                                                 Null: read the consent recorded on the order.
	 * @return bool False for empty orders or when WooCommerce is unavailable.
	 */
	public static function order_is_fully_excluded( $order, $digital_consent_confirmed = null ) {

		if ( ! is_object( $order ) ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order ) ) : null;
		}

		if ( ! $order || ! method_exists( $order, 'get_items' ) || ! method_exists( $order, 'get_meta' ) ) {
			return false;
		}

		$items = $order->get_items();

		if ( empty( $items ) ) {
			return false;
		}

		if ( null === $digital_consent_confirmed ) {
			$digital_consent_confirmed = ( 'yes' === $order->get_meta( '_r54b_consent_a_accepted' ) );
		}

		$certain = array( 'art16l_accommodation', 'art16cd_goods' );

		if ( $digital_consent_confirmed ) {
			$certain[] = 'art16m_digital';
		}

		foreach ( $items as $item ) {

			if ( ! in_array( self::get_item_withdrawal_status( $item ), $certain, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether an order contains at least one line item with the given status.
	 *
	 * @param \WC_Order $order  WC order.
	 * @param string    $status Withdrawal status.
	 * @return bool
	 */
	public static function order_has_item_status( $order, $status ) {

		if ( ! is_object( $order ) || ! method_exists( $order, 'get_items' ) ) {
			return false;
		}

		foreach ( $order->get_items() as $item ) {

			if ( self::get_item_withdrawal_status( $item ) === $status ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the public-facing excluded-product notice is enabled in settings.
	 *
	 * @return bool
	 */
	public static function excluded_notice_is_enabled() {

		return 'yes' === get_option( 'r54b_excluded_notice_enabled', 'yes' );
	}

	/**
	 * Bundled defaults for the per-status notice title/body pairs.
	 *
	 * Returns one entry per excluded status (`art16m_digital`,
	 * `art16l_accommodation`, `art16cd_goods` and `art16_other`); the service-start status keeps
	 * the withdrawal right and therefore has no notice. Each entry carries a
	 * `title` and a `body`,
	 * both translatable. The body supports `{withdrawal_page_link}` and basic
	 * HTML (a, strong, em).
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function excluded_notice_defaults() {

		return array(
			'art16m_digital'       => array(
				'title' => __( 'Digital content — withdrawal right lost on access', 'conformitico-recesso-54-bis' ),
				'body'  => __( 'This is digital content under art. 59(1)(o) of the Consumer Code (Art. 16(m) Directive 2011/83/EU). Starting access, downloading or viewing it after purchase means you request immediate supply and lose the 14-day right of withdrawal. {withdrawal_page_link}', 'conformitico-recesso-54-bis' ),
			),
			'art16l_accommodation' => array(
				'title' => __( 'Dated service — excluded from the right of withdrawal', 'conformitico-recesso-54-bis' ),
				'body'  => __( 'This service is excluded from the right of withdrawal under art. 59(1)(n) of the Consumer Code (Art. 16(l) Directive 2011/83/EU): accommodation, transport, car rental, catering or leisure services tied to a specific date. Check the booking conditions before purchasing. {withdrawal_page_link}', 'conformitico-recesso-54-bis' ),
			),
			'art16cd_goods'        => array(
				'title' => __( 'Made-to-measure or perishable — excluded from the right of withdrawal', 'conformitico-recesso-54-bis' ),
				'body'  => __( 'This product is excluded from the right of withdrawal under art. 59(1)(c) and (d) of the Consumer Code (Art. 16(c) and (d) Directive 2011/83/EU): goods made to the consumer\'s specifications or clearly personalised, or goods liable to deteriorate or expire rapidly. Check the conditions before purchasing. {withdrawal_page_link}', 'conformitico-recesso-54-bis' ),
			),
			'art16_other'          => array(
				'title' => __( 'Excluded from the right of withdrawal', 'conformitico-recesso-54-bis' ),
				'body'  => __( 'This product is excluded from the right of withdrawal under art. 59 of the Consumer Code (Art. 16 Directive 2011/83/EU): made-to-measure or personalised goods (lett. c), perishable goods (lett. d), hygiene-sealed goods unsealed after delivery (lett. e), or sealed audio, video or software media unsealed after delivery (lett. i). Check the conditions before purchasing. {withdrawal_page_link}', 'conformitico-recesso-54-bis' ),
			),
		);
	}

	/**
	 * Resolve the notice title for a given status, with stored override and
	 * translatable bundled default as fallbacks.
	 *
	 * Also accepts the no-status argument (legacy callers) and returns the
	 * generic "art16_other" title for back-compat.
	 *
	 * @param string $status Withdrawal status the notice should describe.
	 * @return string
	 */
	public static function excluded_notice_title( $status = 'art16_other' ) {

		$status = self::is_excluded_status( $status ) ? $status : 'art16_other';

		$option_key = 'r54b_excluded_notice_title_' . $status;
		$stored     = (string) get_option( $option_key, '' );

		if ( '' !== trim( $stored ) ) {
			return $stored;
		}

		$defaults = self::excluded_notice_defaults();

		return $defaults[ $status ]['title'];
	}

	/**
	 * Resolve the notice body for a given status, with stored override and
	 * translatable bundled default as fallbacks.
	 *
	 * Supports the `{withdrawal_page_link}` placeholder, expanded by the
	 * renderer to a link pointing to the configured withdrawal page.
	 *
	 * @param string $status Withdrawal status the notice should describe.
	 * @return string
	 */
	public static function excluded_notice_body( $status = 'art16_other' ) {

		$status = self::is_excluded_status( $status ) ? $status : 'art16_other';

		$option_key = 'r54b_excluded_notice_body_' . $status;
		$stored     = (string) get_option( $option_key, '' );

		if ( '' !== trim( $stored ) ) {
			return $stored;
		}

		$defaults = self::excluded_notice_defaults();

		return $defaults[ $status ]['body'];
	}

	/**
	 * Echo the "excluded from withdrawal" notice for a given product.
	 *
	 * Shared core used both by the automatic single-product hook and the
	 * `[r54b_avviso_esclusione]` shortcode (through output buffering),
	 * so page builders that never fire `woocommerce_single_product_summary`
	 * (Elementor, Bricks, Divi) can still place the notice. Outputs nothing when
	 * the notice is disabled, the product is missing or the product is not on an
	 * excluded status, so callers can invoke it unconditionally.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function render_excluded_notice_for_product( $product_id ) {

		if ( ! self::excluded_notice_is_enabled() ) {
			return;
		}

		$product_id = absint( $product_id );

		if ( ! $product_id ) {
			return;
		}

		$status = self::get_product_withdrawal_status( $product_id );

		if ( ! self::is_excluded_status( $status ) ) {
			return;
		}

		$title = self::excluded_notice_title( $status );
		$body  = self::excluded_notice_body( $status );

		if ( false !== strpos( $body, '{withdrawal_page_link}' ) ) {

			$page_url  = \Conformitico\Recesso54bis\Plugin::get_public_page_url();
			$page_link = '';

			if ( '' !== $page_url ) {
				$page_link = sprintf(
					'<a href="%1$s" rel="noopener nofollow">%2$s</a>',
					esc_url( $page_url ),
					esc_html__( 'See the full withdrawal policy', 'conformitico-recesso-54-bis' )
				);
			}

			$body = str_replace( '{withdrawal_page_link}', $page_link, $body );
		}

		$allowed_html = array(
			'a'      => array(
				'href'   => array(),
				'target' => array(),
				'rel'    => array(),
			),
			'strong' => array(),
			'em'     => array(),
			'br'     => array(),
		);

		?>
		<div class="r54b-excluded-notice" role="note">
			<p class="r54b-excluded-notice__title">
				<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
				<strong><?php echo esc_html( $title ); ?></strong>
			</p>
			<p class="r54b-excluded-notice__body"><?php echo wp_kses( $body, $allowed_html ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render an "excluded from withdrawal" notice on the single product page.
	 *
	 * Sits between price and add-to-cart so the consumer notices it before
	 * committing to the purchase, which reinforces informed consent. The title
	 * and body are chosen from settings according to the product's effective
	 * withdrawal status (digital content vs. any other Article 16 exception),
	 * so a perishable item and a digital course can be described separately.
	 */
	public static function render_product_excluded_notice() {

		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}

		global $product;

		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		self::render_excluded_notice_for_product( $product->get_id() );
	}

	/**
	 * Shortcode that prints the excluded-product notice outside the standard
	 * WooCommerce single-product hook.
	 *
	 * Page builders (Elementor, Bricks, Divi) render their own product templates
	 * and never fire `woocommerce_single_product_summary`, so the automatic notice
	 * never appears. Dropping `[r54b_avviso_esclusione]` into the
	 * product layout restores it. With no `id` attribute the shortcode resolves
	 * the current product from the loop's `$product` global or the queried object,
	 * so the same layout works for every product; the notice is only printed when
	 * that product is actually on an excluded status.
	 *
	 * @param array|string $atts Shortcode attributes. `id` targets a specific
	 *                           product; defaults to the current product.
	 * @return string Notice HTML, or empty string when there is nothing to show.
	 */
	public static function excluded_notice_shortcode( $atts ) {

		$atts = shortcode_atts(
			array(
				'id' => 0,
			),
			$atts,
			'r54b_avviso_esclusione'
		);

		$product_id = absint( $atts['id'] );

		if ( ! $product_id ) {
			global $product;

			$product_id = ( $product instanceof \WC_Product )
				? (int) $product->get_id()
				: (int) get_queried_object_id();
		}

		if ( ! $product_id || ! function_exists( 'wc_get_product' ) || ! wc_get_product( $product_id ) ) {
			return '';
		}

		// The wp_enqueue_scripts pass already covers content that stores the
		// shortcode in post_content; this best-effort call also styles builders
		// that render it from their own data store.
		if ( method_exists( '\Conformitico\Recesso54bis\Assets', 'enqueue_excluded_notice_styles' ) ) {
			\Conformitico\Recesso54bis\Assets::enqueue_excluded_notice_styles();
		}

		ob_start();
		self::render_excluded_notice_for_product( $product_id );

		return (string) ob_get_clean();
	}
}
