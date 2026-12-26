<?php
/**
 * The Made to Order block and shortcode (SPEC §8 F3, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Front;

use WC_Product;
use WP_Block;

/**
 * Prints the product page sentence anywhere: a block for block themes, a shortcode for everything else.
 */
class Embed {

	/**
	 * Register the block and the shortcode. Both stay registered when WooCommerce is off and print nothing (SPEC §11).
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
		add_shortcode( 'performant_made_to_order', array( self::class, 'render_shortcode' ) );
	}

	/**
	 * Register the server-rendered block.
	 */
	public static function register_block(): void {
		register_block_type(
			PERFMTO_DIR . '/blocks/made-to-order',
			array( 'render_callback' => array( self::class, 'render_block' ) )
		);
	}

	/**
	 * Block output, for the product of the template or page the block is in.
	 *
	 * @param array<string,mixed> $attributes Block attributes (none).
	 * @param string              $content    Saved content (none).
	 * @param WP_Block|null       $block      The block instance.
	 */
	public static function render_block( $attributes = array(), $content = '', $block = null ): string {
		unset( $attributes, $content );
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$post_id = 0;
		if ( $block instanceof WP_Block && isset( $block->context['postId'] ) && 'product' === ( $block->context['postType'] ?? '' ) ) {
			$post_id = absint( $block->context['postId'] );
		}
		if ( $post_id && self::is_loop_product( $post_id ) ) {
			return self::print_for( $post_id, true );
		}
		return self::print_for( $post_id ? $post_id : get_the_ID() );
	}

	/**
	 * Is the block in a product loop, rather than on the product's own page?
	 *
	 * @param int $post_id The block's product.
	 */
	private static function is_loop_product( int $post_id ): bool {
		return ! is_product() || get_queried_object_id() !== $post_id;
	}

	/**
	 * Shortcode output.
	 *
	 * @param array<string,string>|string $atts Shortcode attributes.
	 */
	public static function render_shortcode( $atts = array() ): string {
		if ( ! function_exists( 'wc_get_product' ) || self::in_structured_data() ) {
			return '';
		}
		$atts = shortcode_atts( array( 'id' => '' ), is_array( $atts ) ? $atts : array(), 'performant_made_to_order' );
		if ( '' !== $atts['id'] ) {
			return self::print_for( absint( $atts['id'] ) );
		}
		global $product;
		if ( $product instanceof WC_Product ) {
			return ProductLine::print_once( $product );
		}
		return self::print_for( get_the_ID() );
	}

	/**
	 * Whether WooCommerce's JSON-LD is running the shortcode on the description. That text is stripped of tags and
	 * runs before the page prints, so it must not use up the product's one printing. Matches WooCommerce's own class
	 * only: another plugin's class with a similar name must still get the sentence.
	 */
	private static function in_structured_data(): bool {
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 12 ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- bounded, to find the caller.
			if ( isset( $frame['class'] ) && \WC_Structured_Data::class === $frame['class'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The sentence for a post id when it is a product, else ''.
	 *
	 * @param int|false $post_id Post id.
	 * @param bool      $archive Whether to follow the archive rules (F11): nothing for a variable product.
	 */
	private static function print_for( $post_id, bool $archive = false ): string {
		if ( ! $post_id || 'product' !== get_post_type( $post_id ) ) {
			return '';
		}
		$product = wc_get_product( $post_id );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		return $archive ? ArchiveLine::html( $product ) : ProductLine::print_once( $product );
	}
}
