<?php
/**
 * The making-time sentence on shop and archive pages (SPEC §8 F11, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Front;

use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\TermRules;
use WC_Product;

/**
 * Prints the F3 sentence inside each product of the main loop, on classic themes, when the owner asks for it.
 * Working days only, never a date: archive pages are cached more than any other (SPEC §6.4).
 */
class ArchiveLine {

	/**
	 * Hook the placement. With the setting off nothing is hooked, so the page costs nothing of ours.
	 */
	public static function register(): void {
		if ( empty( Settings::get()['auto_place_archive'] ) ) {
			return;
		}
		add_action( 'woocommerce_before_shop_loop', array( self::class, 'prime' ) );
		// WooCommerce prints the rating at 5 and the price at 10 here; the add-to-cart button comes later.
		add_action( 'woocommerce_after_shop_loop_item_title', array( self::class, 'render' ), 15 );
	}

	/**
	 * Load the terms and the WooCommerce meta of all the page's products, one query each, so the rules
	 * cost the same for 1 product or 24 (SPEC §10). The main query has usually loaded the terms already.
	 */
	public static function prime(): void {
		global $wp_query;
		if ( ! self::is_main_loop() || empty( $wp_query->posts ) ) {
			return;
		}
		$ids = array_map( 'intval', wp_list_pluck( $wp_query->posts, 'ID' ) );
		update_object_term_cache( $ids, 'product' );
		TermRules::prime( $ids );
		self::prime_meta( $ids );
	}

	/**
	 * Fill WooCommerce's meta cache for the products that are not in it yet, in one query.
	 * Bounded by the page's product count.
	 *
	 * @param int[] $ids Product ids on the page.
	 */
	private static function prime_meta( array $ids ): void {
		global $wpdb;
		$missing = array_values(
			array_filter(
				$ids,
				static function ( int $id ): bool {
					return false === wp_cache_get( \WC_Data::generate_meta_cache_key( $id, 'products' ), 'products' );
				}
			)
		);
		if ( ! $missing ) {
			return;
		}
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- WooCommerce's own row shape (meta_id included) for its cache; one query for the page.
			$wpdb->prepare(
				"SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN (" . implode( ',', array_fill( 0, count( $missing ), '%d' ) ) . ') ORDER BY meta_id', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above.
				$missing
			)
		);
		$by_id = array_fill_keys( $missing, array() );
		foreach ( (array) $rows as $row ) {
			$by_id[ (int) $row->post_id ][] = (object) array(
				'meta_id'    => $row->meta_id,
				'meta_key'   => $row->meta_key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- a row, not a query.
				'meta_value' => $row->meta_value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- a row, not a query.
			);
		}
		\WC_Data::prime_raw_meta_data_cache( $by_id, 'products' );
	}

	/**
	 * Echo the sentence for the loop's current product.
	 */
	public static function render(): void {
		if ( ! self::is_main_loop() ) {
			return;
		}
		global $product;
		if ( $product instanceof WC_Product ) {
			echo self::html( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ProductLine::html() escapes the text.
		}
	}

	/**
	 * The element for a product on an archive page, once per request, or ''. Variable, grouped and external
	 * products print nothing here: reading each variation would cost a query per product.
	 *
	 * @param WC_Product $product The product.
	 */
	public static function html( WC_Product $product ): string {
		if ( $product->is_type( array( 'variable', 'grouped', 'external' ) ) ) {
			return '';
		}
		return ProductLine::print_once( $product );
	}

	/**
	 * Is this the shop or an archive's own product loop, not related, up-sell, cross-sell or search results?
	 */
	private static function is_main_loop(): bool {
		if ( ! function_exists( 'wc_get_loop_prop' ) || is_search() ) {
			return false;
		}
		return '' === (string) wc_get_loop_prop( 'name' ) && ( is_shop() || is_product_taxonomy() );
	}
}
