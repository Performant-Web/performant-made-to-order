<?php
/**
 * Which making time applies to a product or variation (SPEC §8 F1, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use WC_Product;
use WC_Product_Variation;

/**
 * F1's table and the "applies" check. Registers no hooks and never writes anything.
 */
class Rules {

	/**
	 * The rule that applies to a product at a quantity, or null for none.
	 *
	 * @param WC_Product $product  The product or variation.
	 * @param int        $quantity The line's quantity; 0 on product pages.
	 * @return array{from:int,to:int,when:string,source:string}|null
	 */
	public static function for_product( WC_Product $product, int $quantity ): ?array {
		return self::applicable( $product, $quantity, true );
	}

	/**
	 * Like for_product() at quantity 0, but a rule that applies only on backorder gives null without testing
	 * stock: on a product page each option's stock differs (SPEC §8 F3). Used for variations only.
	 *
	 * @param WC_Product $product The variation.
	 * @return array{from:int,to:int,when:string,source:string}|null
	 */
	public static function for_product_page( WC_Product $product ): ?array {
		return self::applicable( $product, 0, false );
	}

	/**
	 * The shared steps of for_product() and for_product_page().
	 *
	 * @param WC_Product $product    The product or variation.
	 * @param int        $quantity   The line's quantity.
	 * @param bool       $test_stock Whether a backorder rule is tested against stock (else it is dropped).
	 * @return array{from:int,to:int,when:string,source:string}|null
	 */
	private static function applicable( WC_Product $product, int $quantity, bool $test_stock ): ?array {
		if ( $product->is_type( array( 'grouped', 'external' ) ) || ! $product->is_purchasable() || 'outofstock' === $product->get_stock_status() ) {
			return null;
		}

		$before = self::resolve( $product );
		/**
		 * Filters the making time rule for a product (SPEC §9). Return null for none.
		 *
		 * @param array|null $rule     The rule: from, to, when, source.
		 * @param WC_Product $product  The product or variation.
		 * @param int        $quantity The line's quantity; 0 on product pages.
		 */
		$rule = apply_filters( 'perfmto_rule', $before, $product, $quantity );
		$rule = self::checked( $rule, $before );

		if ( null === $rule ) {
			return null;
		}
		if ( 'backorder' === $rule['when'] && ( ! $test_stock || ! $product->is_on_backorder( $quantity ) ) ) {
			return null;
		}
		return $rule;
	}

	/**
	 * F1's table only: lines 1 to 7, before the filter and the "applies" check.
	 *
	 * @param WC_Product $product The product or variation.
	 * @return array{from:int,to:int,when:string,source:string}|null
	 */
	public static function resolve( WC_Product $product ): ?array {
		$level = $product;
		if ( $product instanceof WC_Product_Variation ) {
			$own = self::own_level( $product, 'variation' );
			if ( false !== $own ) {
				return $own;
			}
			$parent = wc_get_product( $product->get_parent_id() );
			if ( ! $parent ) {
				return null;
			}
			$level = $parent;
		}

		$own = self::own_level( $level, 'product' );
		if ( false !== $own ) {
			return $own;
		}

		$category = CategoryRules::rule_for( $level );
		if ( $category ) {
			return $category;
		}

		$term = TermRules::rule_for( $level );
		if ( $term ) {
			return $term;
		}

		$settings = Settings::get();
		if ( null === $settings['default_from'] ) {
			return null;
		}
		return self::shape( $settings['default_from'], $settings['default_to'], $settings['default_when'], 'store' );
	}

	/**
	 * What one level says: false to continue upward, null for "off", or its own rule.
	 *
	 * @param WC_Product $product The product or variation.
	 * @param string     $source  variation or product.
	 * @return array{from:int,to:int,when:string,source:string}|null|false
	 */
	private static function own_level( WC_Product $product, string $source ) {
		$mode = $product->get_meta( '_perfmto_mode' );
		if ( 'off' === $mode ) {
			return null;
		}
		if ( 'own' !== $mode ) {
			return false;
		}
		$rule = self::shape( $product->get_meta( '_perfmto_from' ), $product->get_meta( '_perfmto_to' ), $product->get_meta( '_perfmto_when' ), $source );
		return $rule ? $rule : false;
	}

	/**
	 * A valid rule from loose values, or null.
	 *
	 * @param mixed  $from   First number.
	 * @param mixed  $to     Second number.
	 * @param mixed  $when   always or backorder.
	 * @param string $source Where it came from.
	 * @return array{from:int,to:int,when:string,source:string}|null
	 */
	private static function shape( $from, $to, $when, string $source ): ?array {
		if ( ! is_scalar( $from ) || ! is_scalar( $to ) || ! in_array( $when, array( 'always', 'backorder' ), true ) ) {
			return null;
		}
		$numbers = Settings::check_rule( (string) $from, (string) $to, true );
		if ( ! is_array( $numbers ) ) {
			return null;
		}
		return array(
			'from'   => $numbers['from'],
			'to'     => $numbers['to'],
			'when'   => $when,
			'source' => $source,
		);
	}

	/**
	 * Check what the filter returned and record the source.
	 *
	 * @param mixed                    $rule   What the filter returned.
	 * @param array<string,mixed>|null $before What went in.
	 * @return array{from:int,to:int,when:string,source:string}|null
	 */
	private static function checked( $rule, ?array $before ): ?array {
		if ( ! is_array( $rule ) || ! isset( $rule['from'], $rule['to'], $rule['when'] ) ) {
			return null;
		}
		$source  = isset( $rule['source'] ) && is_string( $rule['source'] ) && '' !== $rule['source'] ? $rule['source'] : 'filter';
		$changed = null === $before
			|| $rule['from'] !== $before['from'] || $rule['to'] !== $before['to'] || $rule['when'] !== $before['when'];
		if ( $changed && $before && $source === $before['source'] ) {
			$source = 'filter';
		}
		return self::shape( $rule['from'], $rule['to'], $rule['when'], $source );
	}
}
