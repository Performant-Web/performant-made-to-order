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

	/**
	 * The theme active before a test switched to a block theme.
	 *
	 * @var string|null
	 */
	private $theme_before = null;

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
		unset( $GLOBALS['_wp_current_template_content'], $GLOBALS['product'] );
		if ( isset( $this->theme_before ) ) {
			switch_theme( $this->theme_before );
		}
		ProductLine::reset();
		parent::tear_down();
	}

	/**
	 * Theme a block theme and render a block template, as WordPress does while it prints a block template.
	 *
	 * @param string $content The template's block markup.
	 */
	private function render_inside_block_template( string $content ): string {
		$this->theme_before = $this->theme_before ?? get_stylesheet();
		switch_theme( 'twentytwentyfive' );
		$GLOBALS['_wp_current_template_content'] = $content;
		$GLOBALS['product']                      = wc_get_product( $this->ids['oak_table'] );
		ob_start();
		ProductLine::render_auto();
		return ob_get_clean();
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

	public function test_automatic_placement_prints_nothing_in_a_blockified_template_without_the_classic_block() {
		$this->assertSame( '', $this->render_inside_block_template( '<!-- wp:post-title /-->' ) );
	}

	public function test_automatic_placement_prints_in_the_classic_single_product_block() {
		$html = $this->render_inside_block_template( '<!-- wp:woocommerce/legacy-template {"template":"single-product"} /-->' );
		$this->assertSame( $this->line( 'Usually ready to ship in 5–7 working days.' ), $html );
	}

	public function test_skipped_placement_does_not_mark_the_product_printed() {
		$this->render_inside_block_template( '<!-- wp:post-title /-->' );
		$this->assertSame( $this->line( 'Usually ready to ship in 5–7 working days.' ), ProductLine::print_once( wc_get_product( $this->ids['oak_table'] ) ) );
	}

	public function test_classic_theme_automatic_placement_prints() {
		unset( $GLOBALS['_wp_current_template_content'] );
		$GLOBALS['product'] = wc_get_product( $this->ids['oak_table'] );
		ob_start();
		ProductLine::render_auto();
		$this->assertSame( $this->line( 'Usually ready to ship in 5–7 working days.' ), ob_get_clean() );
	}

	public function test_query_counts() {
		$oak     = wc_get_product( $this->ids['oak_table'] );
		$cushion = wc_get_product( $this->ids['linen_cushion'] );
		$walnut  = wc_get_product( $this->ids['walnut_shelf'] );

		Settings::set( 'has_category_rules', false );
		$this->assertSame( 0, $this->queries_during( $oak ) );

		// The Oak table has its own rule (_perfmto_mode own), so Rules::resolve() returns before CategoryRules::rule_for() is called: 0 with the flag on too.
		Settings::set( 'has_category_rules', true );
		$this->assertSame( 0, $this->queries_during( $oak ) );
		// Self-check: the Walnut shelf is in a category, so it reads the rules once. A filter that drops our own read fails here.
		$this->assertSame( 1, $this->queries_during( $walnut ) );
		$this->assertLessThanOrEqual( 2, $this->queries_during( $cushion ) );
	}

	/**
	 * SPEC §10 v0.2: one term lookup more than v0.1, so 2 queries of ours for a simple product with a tag rule.
	 */
	public function test_tag_rule_adds_one_term_lookup() {
		$tag = $this->ids['handmade'];
		wp_set_object_terms( $this->ids['gift_card'], array( $tag ), 'product_tag' );
		$map                 = get_option( 'perfmto_category_rules' );
		$map[ "tag:{$tag}" ] = array(
			'from' => 6,
			'to'   => 6,
			'when' => 'always',
		);
		\Performant\MadeToOrder\CategoryRules::write( $map );
		$count = $this->queries_during( wc_get_product( $this->ids['gift_card'] ) );
		// The option (v0.1's read) plus the term lookup. WordPress runs the lookup as two queries (the relationships,
		// then the term rows), so the simple product's count is 3, one above SPEC §10's 2; the PR names this.
		$this->assertGreaterThan( 1, $count );
		$this->assertLessThanOrEqual( 3, $count );
	}

	/**
	 * Renders one product from a cold cache and counts the queries of ours.
	 *
	 * @param \WC_Product $product The product to render.
	 * @return int The number of queries with our namespace in their stack, excluding WooCommerce's frames.
	 */
	private function queries_during( \WC_Product $product ): int {
		global $wpdb;
		// Set here, not left to another test: without it no query is recorded and the count is meaningless.
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}
		$wpdb->save_queries = true;
		// The guard: a render that records nothing would count zero queries and pass any budget. A render may
		// legitimately run no query (the Oak table with the flag off), so prove recording works with a control query.
		wp_cache_flush();
		get_option( 'blogname' );
		$this->assertNotEmpty( $wpdb->queries, 'Query recording is off: the count measures nothing.' );

		\Performant\MadeToOrder\CategoryRules::reset_cache();
		ProductLine::reset();
		// Read our settings once before the counted window: that first read after a flush is a query of ours but not the render's.
		\Performant\MadeToOrder\Settings::get();
		$wpdb->queries = array();

		$html = ProductLine::html( $product );
		$this->assertNotSame( '', $html );

		return count(
			array_filter(
				$wpdb->queries,
				fn( $q ) => false !== strpos( $q[2], 'Performant\\MadeToOrder' ) && false === strpos( $q[2], 'WC_' ) && false === strpos( $q[2], 'wc_change_term_counts' ) && false === strpos( $q[2], 'WP_Post::get_instance' )
			)
		);
	}
}
