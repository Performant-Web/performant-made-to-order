<?php
/**
 * Rules: F1's table, the filter and the "applies" check.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Rules;
use Performant\MadeToOrder\Settings;
use WC_Product;

/**
 * Covers Rules.
 */
class RulesTest extends \WP_UnitTestCase {

	/**
	 * Fixture ids.
	 *
	 * @var array<string,int>
	 */
	private $ids = array();

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->ids = Fixture::create();
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_rule' );
		remove_all_filters( 'woocommerce_is_purchasable' );
		parent::tear_down();
	}

	private function product( string $key ): WC_Product {
		return wc_get_product( $this->ids[ $key ] );
	}

	private function rule( string $key, int $qty = 1 ): ?array {
		return Rules::for_product( $this->product( $key ), $qty );
	}

	private function expect( ?array $rule, int $from, int $to, string $source ): void {
		$this->assertIsArray( $rule );
		$this->assertSame( array( $from, $to, $source ), array( $rule['from'], $rule['to'], $rule['source'] ) );
	}

	private function set_meta( string $key, array $meta ): void {
		$p = $this->product( $key );
		foreach ( $meta as $k => $v ) {
			$p->update_meta_data( $k, $v );
		}
		$p->save();
	}

	public function test_fixture_table() {
		$this->expect( $this->rule( 'oak_table' ), 5, 7, 'product' );
		$this->expect( $this->rule( 'small' ), 3, 3, 'product' );
		$this->expect( $this->rule( 'large' ), 8, 8, 'variation' );
		$this->assertNull( $this->rule( 'sample' ) );
		$this->assertNull( $this->rule( 'gift_card' ) );
		$this->expect( $this->rule( 'walnut_shelf' ), 10, 15, 'category:' . $this->ids['furniture'] );
		$this->expect( $this->rule( 'sofa' ), 10, 15, 'category:' . $this->ids['furniture'] );
		$this->assertNull( $this->rule( 'table_set' ) );
	}

	public function test_mug_applies_on_backorder_only() {
		$this->assertNull( $this->rule( 'mug', 2 ) );
		$this->expect( $this->rule( 'mug', 3 ), 10, 10, 'product' );
		$mug = $this->product( 'mug' );
		$mug->set_stock_quantity( 0 );
		$mug->save();
		$this->expect( $this->rule( 'mug', 0 ), 10, 10, 'product' );
	}

	/**
	 * Every stock setup of SPEC §11: managed or not, backorders No, notify and Allow. Each row is
	 * label, managed, backorders, stock, status, when, quantity, and whether the estimate applies.
	 *
	 * @return array<int,array{0:string,1:bool,2:string,3:?int,4:string,5:string,6:int,7:bool}>
	 */
	public static function stock_setups(): array {
		return array(
			array( 'unmanaged, in stock, backorder rule, qty 1', false, 'no', null, 'instock', 'backorder', 1, false ),
			array( 'unmanaged, on backorder, backorder rule, qty 0', false, 'no', null, 'onbackorder', 'backorder', 0, true ),
			array( 'unmanaged, on backorder, backorder rule, qty 1', false, 'no', null, 'onbackorder', 'backorder', 1, true ),
			array( 'unmanaged, in stock, always, qty 1', false, 'no', null, 'instock', 'always', 1, true ),
			array( 'managed, No, 2 in stock, backorder rule, qty 3', true, 'no', 2, '', 'backorder', 3, false ),
			array( 'managed, No, 0 (out of stock), always, qty 1', true, 'no', 0, '', 'always', 1, false ),
			array( 'managed, notify, 2 in stock, backorder rule, qty 2', true, 'notify', 2, '', 'backorder', 2, false ),
			array( 'managed, notify, 2 in stock, backorder rule, qty 3', true, 'notify', 2, '', 'backorder', 3, true ),
			array( 'managed, Allow, 2 in stock, backorder rule, qty 2', true, 'yes', 2, '', 'backorder', 2, false ),
			array( 'managed, Allow, 2 in stock, backorder rule, qty 3', true, 'yes', 2, '', 'backorder', 3, true ),
			array( 'managed, Allow, 0 in stock, backorder rule, qty 0', true, 'yes', 0, '', 'backorder', 0, true ),
		);
	}

	/**
	 * A simple product with its own rule (10 to 10, from the given "when") and the given stock setup.
	 *
	 * @param bool   $managed    Whether WooCommerce manages stock for it.
	 * @param string $backorders no, notify or yes.
	 * @param ?int   $stock      Stock quantity, when managed.
	 * @param string $status     Stock status, when not managed (WooCommerce sets it when managed).
	 * @param string $when       always or backorder.
	 * @return int Product id.
	 */
	private function stock_product( bool $managed, string $backorders, ?int $stock, string $status, string $when ): int {
		$p = new \WC_Product_Simple();
		$p->set_name( 'Stock setup' );
		$p->set_status( 'publish' );
		$p->set_regular_price( '10.00' );
		$p->set_manage_stock( $managed );
		$p->set_backorders( $backorders );
		if ( $managed ) {
			$p->set_stock_quantity( $stock );
		} else {
			$p->set_stock_status( $status );
		}
		$p->update_meta_data( '_perfmto_mode', 'own' );
		$p->update_meta_data( '_perfmto_from', 10 );
		$p->update_meta_data( '_perfmto_to', 10 );
		$p->update_meta_data( '_perfmto_when', $when );
		return $p->save();
	}

	/**
	 * Read the stock setup fresh from the database, as the "Must never 2" check needs it.
	 *
	 * @param int $id Product id.
	 * @return array{0:bool,1:mixed,2:string,3:string}
	 */
	private function stock_snapshot( int $id ): array {
		$p = wc_get_product( $id );
		return array( $p->get_manage_stock(), $p->get_stock_quantity(), $p->get_stock_status(), $p->get_backorders() );
	}

	/**
	 * Runs every stock setup: the applies check, and that the stock setup is unchanged after the call.
	 *
	 * @dataProvider stock_setups
	 * @param string $label      The setup, for a failure message.
	 * @param bool   $managed    Whether WooCommerce manages stock.
	 * @param string $backorders no, notify or yes.
	 * @param ?int   $stock      Stock quantity, when managed.
	 * @param string $status     Stock status, when not managed.
	 * @param string $when       The rule's when.
	 * @param int    $qty        The line's quantity.
	 * @param bool   $applies    Whether the estimate applies.
	 */
	public function test_applies_check_on_every_stock_setup( string $label, bool $managed, string $backorders, ?int $stock, string $status, string $when, int $qty, bool $applies ): void {
		$id     = $this->stock_product( $managed, $backorders, $stock, $status, $when );
		$before = $this->stock_snapshot( $id );

		$rule = Rules::for_product( wc_get_product( $id ), $qty );
		if ( $applies ) {
			$this->expect( $rule, 10, 10, 'product' );
		} else {
			$this->assertNull( $rule, $label );
		}
		$this->assertSame( $before, $this->stock_snapshot( $id ), $label );
	}

	public function test_for_product_page() {
		// A backorder-only rule is dropped on a product page, where there is no quantity to test stock against.
		$this->assertNull( Rules::for_product_page( $this->product( 'mug' ) ) );
		$this->expect( Rules::for_product_page( $this->product( 'oak_table' ) ), 5, 7, 'product' );
	}

	public function test_store_default() {
		Settings::set( 'default_from', 4 );
		Settings::set( 'default_to', 4 );
		$this->expect( $this->rule( 'gift_card' ), 4, 4, 'store' );
		$this->set_meta( 'gift_card', array( '_perfmto_mode' => 'off' ) );
		$this->assertNull( $this->rule( 'gift_card' ) );
	}

	public function test_variation_set_back_to_inherit() {
		$this->set_meta( 'large', array( '_perfmto_mode' => 'inherit' ) );
		$this->expect( $this->rule( 'large' ), 3, 3, 'product' );
	}

	public function test_variation_own_under_product_off() {
		$this->set_meta( 'linen_cushion', array( '_perfmto_mode' => 'off' ) );
		$this->expect( $this->rule( 'large' ), 8, 8, 'variation' );
		$this->assertNull( $this->rule( 'small' ) );
	}

	public function test_tampered_meta_is_inherit() {
		$this->set_meta( 'oak_table', array( '_perfmto_to' => '300' ) );
		$this->assertNull( $this->rule( 'oak_table' ) );
	}

	public function test_out_of_stock_and_not_purchasable() {
		$oak = $this->product( 'oak_table' );
		$oak->set_stock_status( 'outofstock' );
		$oak->save();
		$this->assertNull( $this->rule( 'oak_table' ) );

		add_filter( 'woocommerce_is_purchasable', '__return_false' );
		$this->assertNull( $this->rule( 'large' ) );
	}

	public function test_filter() {
		$set = function ( $result ) {
			remove_all_filters( 'perfmto_rule' );
			add_filter(
				'perfmto_rule',
				static function () use ( $result ) {
					return $result;
				}
			);
		};
		$set( null );
		$this->assertNull( $this->rule( 'oak_table' ) );

		$set(
			array(
				'from' => 2,
				'to'   => 3,
				'when' => 'always',
			)
		);
		$this->expect( $this->rule( 'oak_table' ), 2, 3, 'filter' );

		$set(
			array(
				'from'   => 5,
				'to'     => 9,
				'when'   => 'always',
				'source' => 'product',
			)
		);
		$this->expect( $this->rule( 'oak_table' ), 5, 9, 'filter' );

		$set(
			array(
				'from'   => 5,
				'to'     => 7,
				'when'   => 'always',
				'source' => 'custom',
			)
		);
		$this->expect( $this->rule( 'oak_table' ), 5, 7, 'custom' );

		$set(
			array(
				'from' => 5,
				'to'   => 251,
				'when' => 'always',
			)
		);
		$this->assertNull( $this->rule( 'oak_table' ) );

		$set(
			array(
				'from' => 5,
				'to'   => 7,
				'when' => 'backorder',
			)
		);
		$this->assertNull( $this->rule( 'oak_table' ) );
	}

	public function test_parent_category_rule_is_not_used() {
		$child = wp_insert_term( 'Shelves', 'product_cat', array( 'parent' => $this->ids['furniture'] ) );
		$shelf = $this->product( 'walnut_shelf' );
		$shelf->set_category_ids( array( (int) $child['term_id'] ) );
		$shelf->save();
		$this->assertNull( $this->rule( 'walnut_shelf' ) );
	}

	public function test_deleting_a_category_removes_its_rule() {
		wp_delete_term( $this->ids['furniture'], 'product_cat' );
		$this->assertArrayNotHasKey( $this->ids['furniture'], get_option( 'perfmto_category_rules' ) );
		$this->expect( $this->rule( 'sofa' ), 2, 2, 'category:' . $this->ids['sale'] );
		$this->assertNull( $this->rule( 'walnut_shelf' ) );
	}

	public function test_tie_picks_the_lower_term_id() {
		$map = array(
			$this->ids['sale']      => array(
				'from' => 10,
				'to'   => 15,
				'when' => 'always',
			),
			$this->ids['furniture'] => array(
				'from' => 10,
				'to'   => 15,
				'when' => 'always',
			),
		);
		update_option( 'perfmto_category_rules', $map, false );
		\Performant\MadeToOrder\CategoryRules::reset_cache();
		$low = min( $this->ids['sale'], $this->ids['furniture'] );
		$this->expect( $this->rule( 'sofa' ), 10, 15, 'category:' . $low );
	}

	/**
	 * Store a rule for a term, in the option's own key shape.
	 *
	 * @param string $key  tag, shipping_class or attribute.
	 * @param int    $id   Term id.
	 * @param int    $from First number.
	 * @param int    $to   Second number.
	 */
	private function term_rule( string $key, int $id, int $from, int $to ): void {
		$map                   = get_option( 'perfmto_category_rules' );
		$map[ "{$key}:{$id}" ] = array(
			'from' => $from,
			'to'   => $to,
			'when' => 'always',
		);
		\Performant\MadeToOrder\CategoryRules::write( $map );
	}

	private function assign( string $key, string $taxonomy, int $term_id ): void {
		wp_set_object_terms( $this->ids[ $key ], array( $term_id ), $taxonomy, true );
		clean_post_cache( $this->ids[ $key ] );
	}

	public function test_tag_rule_applies_when_no_category_rule() {
		$this->term_rule( 'tag', $this->ids['handmade'], 6, 6 );
		$this->assign( 'gift_card', 'product_tag', $this->ids['handmade'] );
		$this->expect( $this->rule( 'gift_card' ), 6, 6, 'tag:' . $this->ids['handmade'] );
	}

	public function test_product_and_category_come_before_tags() {
		$this->term_rule( 'tag', $this->ids['handmade'], 6, 6 );
		$this->assign( 'oak_table', 'product_tag', $this->ids['handmade'] );
		$this->assign( 'walnut_shelf', 'product_tag', $this->ids['handmade'] );
		$this->expect( $this->rule( 'oak_table' ), 5, 7, 'product' );
		$this->expect( $this->rule( 'walnut_shelf' ), 10, 15, 'category:' . $this->ids['furniture'] );
	}

	public function test_larger_to_then_larger_from_then_tag() {
		$tag   = $this->ids['handmade'];
		$class = $this->ids['bulky'];
		$this->assign( 'gift_card', 'product_tag', $tag );
		$this->assign( 'gift_card', 'product_shipping_class', $class );

		$this->term_rule( 'tag', $tag, 6, 6 );
		$this->term_rule( 'shipping_class', $class, 8, 9 );
		$this->expect( $this->rule( 'gift_card' ), 8, 9, 'shipping_class:' . $class );

		$this->term_rule( 'tag', $tag, 7, 9 );
		$this->term_rule( 'shipping_class', $class, 8, 9 );
		$this->expect( $this->rule( 'gift_card' ), 8, 9, 'shipping_class:' . $class );

		$this->term_rule( 'tag', $tag, 8, 9 );
		$this->expect( $this->rule( 'gift_card' ), 8, 9, 'tag:' . $tag );
	}

	/**
	 * Give a product the global attribute Finish with one of its terms.
	 *
	 * @param string $key  Fixture key of the product.
	 * @param int    $term Term id of the Finish term.
	 */
	private function give_finish( string $key, int $term ): void {
		$prod = $this->product( $key );
		$a    = new \WC_Product_Attribute();
		$a->set_id( (int) wc_attribute_taxonomy_id_by_name( 'pa_finish' ) );
		$a->set_name( 'pa_finish' );
		$a->set_options( array( $term ) );
		$a->set_visible( true );
		$prod->set_attributes( array( $a ) );
		$prod->save();
		wp_set_object_terms( $prod->get_id(), array( $term ), 'pa_finish' );
		clean_post_cache( $prod->get_id() );
	}

	public function test_attribute_term_rule() {
		$term = $this->ids['lacquer'];
		$this->give_finish( 'gift_card', $term );

		$this->term_rule( 'attribute', $term, 12, 12 );
		$this->expect( $this->rule( 'gift_card' ), 12, 12, 'attribute:' . $term );
	}

	public function test_tag_then_shipping_class_then_attribute_with_the_same_rule() {
		$tag   = $this->ids['handmade'];
		$class = $this->ids['bulky'];
		$term  = $this->ids['lacquer'];
		$this->give_finish( 'gift_card', $term );
		$this->assign( 'gift_card', 'product_tag', $tag );
		$this->assign( 'gift_card', 'product_shipping_class', $class );

		$this->term_rule( 'tag', $tag, 8, 9 );
		$this->term_rule( 'shipping_class', $class, 8, 9 );
		$this->term_rule( 'attribute', $term, 8, 9 );
		$this->expect( $this->rule( 'gift_card' ), 8, 9, 'tag:' . $tag );

		wp_set_object_terms( $this->ids['gift_card'], array(), 'product_tag' );
		clean_post_cache( $this->ids['gift_card'] );
		$this->expect( $this->rule( 'gift_card' ), 8, 9, 'shipping_class:' . $class );
	}

	public function test_one_term_id_under_two_kinds_is_told_apart_by_its_prefix() {
		$tag = $this->ids['handmade'];

		$map = get_option( 'perfmto_category_rules' );

		$map[ "tag:{$tag}" ] = array(
			'from' => 3,
			'to'   => 3,
			'when' => 'always',
		);

		$map[ "attribute:{$tag}" ] = array(
			'from' => 9,
			'to'   => 9,
			'when' => 'always',
		);

		\Performant\MadeToOrder\CategoryRules::write( $map );

		$this->assign( 'gift_card', 'product_tag', $tag );
		$this->expect( $this->rule( 'gift_card' ), 3, 3, 'tag:' . $tag );

		// A product with no tag and no Finish gets neither entry.
		$plain = new \WC_Product_Simple();
		$plain->set_name( 'Plain card' );
		$plain->save();
		$this->assertNull( Rules::for_product( wc_get_product( $plain->get_id() ), 1 ) );
	}

	public function test_sample_off_beats_terms_and_lost_term_gives_none() {
		$tag = $this->ids['handmade'];
		$this->term_rule( 'tag', $tag, 6, 6 );
		$this->assign( 'linen_cushion', 'product_tag', $tag );
		$this->assertNull( $this->rule( 'sample' ) );

		$this->assign( 'gift_card', 'product_tag', $tag );
		$this->assertNotNull( $this->rule( 'gift_card' ) );
		wp_set_object_terms( $this->ids['gift_card'], array(), 'product_tag' );
		clean_post_cache( $this->ids['gift_card'] );
		$this->assertNull( $this->rule( 'gift_card' ) );
	}

	private function brand_for( string $product, string $name = 'Acme' ): int {
		$term = wp_insert_term( $name, 'product_brand' );
		$id   = (int) $term['term_id'];
		$this->assign( $product, 'product_brand', $id );
		return $id;
	}

	public function test_brand_rule_applies_when_nothing_else_does() {
		$brand = $this->brand_for( 'gift_card' );
		$this->term_rule( 'brand', $brand, 9, 9 );
		$this->expect( $this->rule( 'gift_card' ), 9, 9, 'brand:' . $brand );
	}

	public function test_tag_beats_an_equal_brand() {
		$tag   = $this->ids['handmade'];
		$brand = $this->brand_for( 'gift_card' );
		$this->assign( 'gift_card', 'product_tag', $tag );
		$this->term_rule( 'brand', $brand, 8, 9 );
		$this->term_rule( 'tag', $tag, 8, 9 );
		$this->expect( $this->rule( 'gift_card' ), 8, 9, 'tag:' . $tag );
	}

	public function test_attribute_beats_an_equal_brand() {
		$term  = $this->ids['lacquer'];
		$brand = $this->brand_for( 'gift_card' );
		$this->give_finish( 'gift_card', $term );
		$this->term_rule( 'brand', $brand, 8, 9 );
		$this->term_rule( 'attribute', $term, 8, 9 );
		$this->expect( $this->rule( 'gift_card' ), 8, 9, 'attribute:' . $term );
	}

	public function test_brand_with_a_larger_to_wins() {
		$tag   = $this->ids['handmade'];
		$brand = $this->brand_for( 'gift_card' );
		$this->assign( 'gift_card', 'product_tag', $tag );
		$this->term_rule( 'tag', $tag, 8, 9 );
		$this->term_rule( 'brand', $brand, 8, 12 );
		$this->expect( $this->rule( 'gift_card' ), 8, 12, 'brand:' . $brand );
	}

	public function test_category_rule_comes_before_a_brand() {
		$brand = $this->brand_for( 'walnut_shelf' );
		$this->term_rule( 'brand', $brand, 30, 30 );
		$this->expect( $this->rule( 'walnut_shelf' ), 10, 15, 'category:' . $this->ids['furniture'] );
	}
}
