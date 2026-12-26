<?php
/**
 * The making-time sentence on shop and archive pages (SPEC §8 F11, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Front;

use Performant\MadeToOrder\Settings;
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
		add_action( 'woocommerce_before_shop_loop', array( self::class, 'prime_terms' ) );
		// WooCommerce prints the rating at 5 and the price at 10 here; the add-to-cart button comes later.
		add_action( 'woocommerce_after_shop_loop_item_title', array( self::class, 'render' ), 15 );
	}

	/**
	 * Load the terms of all the page's products in one query, for the category and tag rules.
	 */
	public static function prime_terms(): void {
		global $wp_query;
		if ( ! self::is_main_loop() || empty( $wp_query->posts ) ) {
			return;
		}
		update_object_term_cache( wp_list_pluck( $wp_query->posts, 'ID' ), 'product' );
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
