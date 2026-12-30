<?php
/**
 * The lab's product fixture (SPEC §12).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use WC_Product;
use WC_Product_Attribute;
use WC_Product_Grouped;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * Creates the store settings, closed dates and products every test reads.
 */
class Fixture {

	/**
	 * Create everything.
	 *
	 * @return array<string,int> Ids keyed oak_table, walnut_shelf, sofa, mug, gift_card, linen_cushion, small, large, sample, table_set, furniture, sale.
	 */
	public static function create(): array {
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'date_format', 'F j, Y' );
		update_option(
			'perfmto_settings',
			array(
				'weekdays' => array(
					1 => true,
					2 => true,
					3 => true,
					4 => true,
					5 => true,
					6 => false,
					7 => false,
				),
				'cutoff'   => '',
			)
		);
		update_option(
			'perfmto_closed',
			array(
				array(
					'from'   => '2026-07-01',
					'to'     => '',
					'yearly' => true,
				),
				array(
					'from'   => '2026-12-24',
					'to'     => '2027-01-01',
					'yearly' => false,
				),
			),
			false
		);

		$ids              = array();
		$ids['furniture'] = self::term( 'Furniture' );
		$ids['sale']      = self::term( 'Sale' );

		update_option(
			'perfmto_category_rules',
			array(
				$ids['furniture'] => array(
					'from' => 10,
					'to'   => 15,
					'when' => 'always',
				),
				$ids['sale']      => array(
					'from' => 2,
					'to'   => 2,
					'when' => 'always',
				),
			),
			false
		);
		\Performant\MadeToOrder\Settings::set( 'has_category_rules', true );
		\Performant\MadeToOrder\CategoryRules::reset_cache();

		$ids = array_merge( $ids, self::term_kinds() );

		$ids['oak_table']   = self::simple( 'Oak table', array(), array( 'own', 5, 7, 'always' ) );
		$ids['walnut_shelf'] = self::simple( 'Walnut shelf', array( $ids['furniture'] ) );
		$ids['sofa']        = self::simple( 'Sofa', array( $ids['furniture'], $ids['sale'] ) );
		$ids['mug']         = self::simple( 'Mug', array(), array( 'own', 10, 10, 'backorder' ), true );
		$ids['gift_card']   = self::simple( 'Gift card' );

		$cushion = self::cushion();
		$ids     = array_merge( $ids, $cushion );

		$set = new WC_Product_Grouped();
		$set->set_name( 'Table set' );
		$set->set_children( array( $ids['oak_table'], $ids['walnut_shelf'] ) );
		$set->set_status( 'publish' );
		$ids['table_set'] = $set->save();

		return $ids;
	}

	/**
	 * The tag "Handmade", the shipping class "Bulky" and the global attribute "Finish" with its term "Lacquer"; no rules, none assigned.
	 *
	 * @return array<string,int>
	 */
	private static function term_kinds(): array {
		$out = array();
		foreach ( array(
			'handmade' => array( 'Handmade', 'product_tag' ),
			'bulky'    => array( 'Bulky', 'product_shipping_class' ),
		) as $key => $def ) {
			$term       = wp_insert_term( $def[0], $def[1] );
			$out[ $key ] = is_array( $term ) ? (int) $term['term_id'] : (int) get_term_by( 'name', $def[0], $def[1] )->term_id;
		}
		if ( ! taxonomy_exists( 'pa_finish' ) ) {
			wc_create_attribute( array( 'name' => 'Finish', 'slug' => 'finish' ) );
			register_taxonomy( 'pa_finish', 'product' );
		}
		// The test reset drops WooCommerce's own registration; brands are WooCommerce's, so mirror it.
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			register_taxonomy( 'product_brand', 'product', array( 'hierarchical' => true ) );
		}
		$term           = wp_insert_term( 'Lacquer', 'pa_finish' );
		$out['lacquer'] = is_array( $term ) ? (int) $term['term_id'] : (int) get_term_by( 'name', 'Lacquer', 'pa_finish' )->term_id;
		return $out;
	}

	/**
	 * A product category.
	 *
	 * @param string $name Its name.
	 */
	private static function term( string $name ): int {
		$term = wp_insert_term( $name, 'product_cat' );
		return is_array( $term ) ? (int) $term['term_id'] : (int) get_term_by( 'name', $name, 'product_cat' )->term_id;
	}

	/**
	 * A simple product.
	 *
	 * @param string                                    $name  Name.
	 * @param int[]                                     $cats  Category ids.
	 * @param array{0:string,1:int,2:int,3:string}|null $rule  Mode, from, to, when.
	 * @param bool                                      $stock Whether the Mug's stock setup applies.
	 */
	private static function simple( string $name, array $cats = array(), ?array $rule = null, bool $stock = false ): int {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_status( 'publish' );
		$product->set_regular_price( '10.00' );
		$product->set_category_ids( $cats );
		if ( $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( 2 );
			$product->set_backorders( 'notify' );
		}
		if ( $rule ) {
			self::rule( $product, $rule[0], $rule[1], $rule[2], $rule[3] );
		}
		return $product->save();
	}

	/**
	 * Set a product's rule meta.
	 *
	 * @param WC_Product $product The product or variation.
	 * @param string     $mode    Mode.
	 * @param int        $from    From.
	 * @param int        $to      To.
	 * @param string     $when    When.
	 */
	private static function rule( WC_Product $product, string $mode, int $from, int $to, string $when ): void {
		$product->update_meta_data( '_perfmto_mode', $mode );
		$product->update_meta_data( '_perfmto_from', $from );
		$product->update_meta_data( '_perfmto_to', $to );
		$product->update_meta_data( '_perfmto_when', $when );
	}

	/**
	 * The variable Linen cushion and its variations.
	 *
	 * @return array<string,int>
	 */
	private static function cushion(): array {
		$attribute = new WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'Small', 'Large', 'Sample' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$parent = new WC_Product_Variable();
		$parent->set_name( 'Linen cushion' );
		$parent->set_status( 'publish' );
		$parent->set_attributes( array( $attribute ) );
		self::rule( $parent, 'own', 3, 3, 'always' );
		$parent_id = $parent->save();

		$ids = array( 'linen_cushion' => $parent_id );
		foreach ( array(
			'small'  => array( 'Small', 'inherit', 0 ),
			'large'  => array( 'Large', 'own', 8 ),
			'sample' => array( 'Sample', 'off', 0 ),
		) as $key => $def ) {
			$variation = new WC_Product_Variation();
			$variation->set_parent_id( $parent_id );
			$variation->set_attributes( array( 'size' => $def[0] ) );
			$variation->set_regular_price( '10.00' );
			$variation->set_status( 'publish' );
			self::rule( $variation, $def[1], $def[2], $def[2], 'always' );
			$ids[ $key ] = $variation->save();
		}
		WC_Product_Variable::sync( $parent_id );
		return $ids;
	}
}
