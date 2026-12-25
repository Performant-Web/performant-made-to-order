<?php
/**
 * The product page sentence and its automatic placement (SPEC §8 F3, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Front;

use Performant\MadeToOrder\Rules;
use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\Wording;
use WC_Product;

/**
 * Builds the working-days sentence for a product. It never prints a date (SPEC §6.4).
 */
class ProductLine {

	/**
	 * Product ids already printed in this request.
	 *
	 * @var int[]
	 */
	private static array $printed = array();

	/**
	 * Hook the automatic placement on classic themes.
	 */
	public static function register(): void {
		if ( ! empty( Settings::get()['auto_place'] ) ) {
			add_action( 'woocommerce_single_product_summary', array( self::class, 'render_auto' ), 21 );
		}
	}

	/**
	 * Echo the sentence for the current product, once.
	 */
	public static function render_auto(): void {
		// On a block template the owner places the block; WooCommerce still fires the action there (#113).
		if ( self::in_blockified_template() ) {
			return;
		}
		global $product;
		$current = $product instanceof WC_Product ? $product : wc_get_product( get_the_ID() );
		if ( $current instanceof WC_Product ) {
			echo self::print_once( $current ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- html() escapes the text.
		}
	}

	/**
	 * Is a block theme rendering a block template that lacks the classic single-product block?
	 *
	 * WordPress sets the template's markup in a global while it renders a block template; the
	 * classic block (woocommerce/legacy-template) is the only way the classic template gets in.
	 */
	private static function in_blockified_template(): bool {
		if ( ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() ) {
			return false;
		}
		$content = $GLOBALS['_wp_current_template_content'] ?? null;
		if ( ! is_string( $content ) || '' === $content ) {
			return false;
		}
		return ! has_block( 'woocommerce/legacy-template', $content );
	}

	/**
	 * The element the first time a product is asked in this request, then ''.
	 *
	 * @param WC_Product $product The product.
	 */
	public static function print_once( WC_Product $product ): string {
		$id = $product->get_id();
		if ( in_array( $id, self::$printed, true ) ) {
			return '';
		}
		$html = self::html( $product );
		if ( '' !== $html ) {
			self::$printed[] = $id;
		}
		return $html;
	}

	/**
	 * Forget what was printed (tests).
	 */
	public static function reset(): void {
		self::$printed = array();
	}

	/**
	 * The whole element, or ''.
	 *
	 * @param WC_Product $product The product.
	 */
	public static function html( WC_Product $product ): string {
		if ( $product->is_type( array( 'grouped', 'external' ) ) ) {
			return '';
		}
		$range = $product->is_type( 'variable' ) ? self::variable_range( $product ) : self::simple_range( $product );
		if ( null === $range ) {
			return '';
		}

		$html = '<p class="perfmto-making-time">' . esc_html( Wording::product_sentence( $range[0], $range[1], $range[2] ) ) . '</p>';
		/**
		 * Filters the product page element (SPEC §9).
		 *
		 * @param string     $html    The element.
		 * @param WC_Product $product The product.
		 */
		/**
		 * A callback may return anything.
		 *
		 * @var mixed $filtered
		 */
		$filtered = apply_filters( 'perfmto_product_text', $html, $product );
		return is_string( $filtered ) ? $filtered : $html;
	}

	/**
	 * The shortest and longest making time over a variable product's options, for WP-CLI.
	 *
	 * @param WC_Product $product The variable product.
	 * @return array{0:int,1:int}|null
	 */
	public static function variation_range( WC_Product $product ): ?array {
		$range = self::variable_range( $product );
		return $range ? array( $range[0], $range[1] ) : null;
	}

	/**
	 * From, to and whether the options vary, for a simple product.
	 *
	 * @param WC_Product $product The product.
	 * @return array{0:int,1:int,2:bool}|null
	 */
	private static function simple_range( WC_Product $product ): ?array {
		$rule = Rules::for_product( $product, 0 );
		return $rule ? array( $rule['from'], $rule['to'], false ) : null;
	}

	/**
	 * From, to and whether the options vary, over the options a shopper can buy.
	 *
	 * @param WC_Product $product The variable product.
	 * @return array{0:int,1:int,2:bool}|null
	 */
	private static function variable_range( WC_Product $product ): ?array {
		$rules   = array();
		$counted = 0;
		foreach ( $product->get_children() as $child_id ) {
			$variation = wc_get_product( $child_id );
			if ( ! $variation || ! $variation->is_purchasable() || 'outofstock' === $variation->get_stock_status() ) {
				continue;
			}
			++$counted;
			$rule = Rules::for_product_page( $variation );
			if ( $rule ) {
				$rules[] = $rule;
			}
		}
		if ( ! $rules ) {
			return null;
		}

		$from = min( array_column( $rules, 'from' ) );
		$to   = max( array_column( $rules, 'to' ) );
		$same = count( $rules ) === $counted
			&& count( array_unique( array_map( fn( $r ) => $r['from'] . '-' . $r['to'], $rules ) ) ) === 1;
		return array( $from, $to, ! $same );
	}
}
