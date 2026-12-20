<?php
/**
 * ProductLine: the product page sentence and its placement.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Front\ProductLine;
use Performant\MadeToOrder\Settings;

/**
 * Covers ProductLine.
 */
class ProductLineTest extends \WP_UnitTestCase {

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
		ProductLine::reset();
	}

	public function tear_down() {
		remove_all_actions( 'woocommerce_single_product_summary' );
		ProductLine::reset();
		parent::tear_down();
	}

	private function html( string $key ): string {
		return ProductLine::html( wc_get_product( $this->ids[ $key ] ) );
	}

	private function line( string $text ): string {
		return '<p class="perfmto-making-time">' . $text . '</p>';
	}

	public function test_oak_table() {
		$this->assertSame( $this->line( 'Usually ready to ship in 5–7 working days.' ), $this->html( 'oak_table' ) );
	}

	public function test_walnut_shelf_uses_the_category() {
		$this->assertSame( $this->line( 'Usually ready to ship in 10–15 working days.' ), $this->html( 'walnut_shelf' ) );
	}

	public function test_linen_cushion_varies() {
		$this->assertSame( $this->line( 'Usually ready to ship in 3–8 working days. It depends on the option you choose.' ), $this->html( 'linen_cushion' ) );
	}

	public function test_same_rule_has_no_suffix() {
		$large = wc_get_product( $this->ids['large'] );
		$large->update_meta_data( '_perfmto_mode', 'inherit' );
		$large->save();
		$sample = wc_get_product( $this->ids['sample'] );
		$sample->set_stock_status( 'outofstock' );
		$sample->save();
		\WC_Product_Variable::sync( $this->ids['linen_cushion'] );
		$this->assertSame( $this->line( 'Usually ready to ship in 3 working days.' ), $this->html( 'linen_cushion' ) );
	}

	public function test_only_backorder_rules_on_a_variable_product_print_nothing() {
		foreach ( array( 'small', 'large', 'sample' ) as $key ) {
			$v = wc_get_product( $this->ids[ $key ] );
			$v->update_meta_data( '_perfmto_mode', 'own' );
			$v->update_meta_data( '_perfmto_from', 4 );
			$v->update_meta_data( '_perfmto_to', 4 );
			$v->update_meta_data( '_perfmto_when', 'backorder' );
			$v->save();
		}
		$this->assertSame( '', $this->html( 'linen_cushion' ) );
	}

	public function test_mug_depends_on_stock() {
		$this->assertSame( '', $this->html( 'mug' ) );
		$mug = wc_get_product( $this->ids['mug'] );
		$mug->set_stock_quantity( 0 );
		$mug->save();
		$this->assertSame( $this->line( 'Usually ready to ship in 10 working days.' ), $this->html( 'mug' ) );
	}

	public function test_gift_card_and_grouped_print_nothing() {
		$this->assertSame( '', $this->html( 'gift_card' ) );
		$this->assertSame( '', $this->html( 'table_set' ) );
		$external = new \WC_Product_External();
		$external->set_name( 'Ext' );
		$external->set_status( 'publish' );
		$external->save();
		$this->assertSame( '', ProductLine::html( $external ) );
	}

	public function test_custom_text() {
		Settings::set( 'product_text', 'Made to order: ships in {days}' );
		$this->assertSame( $this->line( 'Made to order: ships in 5–7 working days' ), $this->html( 'oak_table' ) );
	}

	public function test_html_in_text_is_escaped() {
		Settings::set( 'product_text', '<b>{days}</b>' );
		$this->assertSame( $this->line( '&lt;b&gt;5–7 working days&lt;/b&gt;' ), $this->html( 'oak_table' ) );
	}

	public function test_print_once() {
		$product = wc_get_product( $this->ids['oak_table'] );
		$this->assertNotSame( '', ProductLine::print_once( $product ) );
		$this->assertSame( '', ProductLine::print_once( $product ) );
	}

	public function test_auto_place_hook() {
		Settings::set( 'auto_place', true );
		ProductLine::register();
		$this->assertSame( 21, has_action( 'woocommerce_single_product_summary', array( ProductLine::class, 'render_auto' ) ) );

		remove_all_actions( 'woocommerce_single_product_summary' );
		Settings::set( 'auto_place', false );
		ProductLine::register();
		$this->assertFalse( has_action( 'woocommerce_single_product_summary', array( ProductLine::class, 'render_auto' ) ) );
	}

	public function test_query_counts() {
		$oak     = wc_get_product( $this->ids['oak_table'] );
		$cushion = wc_get_product( $this->ids['linen_cushion'] );
		Settings::set( 'has_category_rules', false );
		\Performant\MadeToOrder\CategoryRules::reset_cache();
		$this->assertSame( 0, $this->queries_during( $oak ) );

		Settings::set( 'has_category_rules', true );
		\Performant\MadeToOrder\CategoryRules::reset_cache();
		$walnut = wc_get_product( $this->ids['walnut_shelf'] );
		$this->assertLessThanOrEqual( 1, $this->queries_during( $walnut ) );
		$this->assertLessThanOrEqual( 2, $this->queries_during( $cushion ) );
	}

	private function queries_during( \WC_Product $product ): int {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) ) {
			$this->markTestSkipped( 'SAVEQUERIES is off.' );
		}
		$wpdb->queries = array();
		$html          = ProductLine::html( $product );
		$this->assertNotSame( '', $html );
		return count(
			array_filter(
				$wpdb->queries,
				fn( $q ) => false !== strpos( $q[2], 'Performant\\MadeToOrder' ) && false === strpos( $q[2], 'WC_' )
			)
		);
	}
}
