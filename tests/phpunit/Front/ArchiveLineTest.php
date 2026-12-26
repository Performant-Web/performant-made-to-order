<?php
/**
 * ArchiveLine: the sentence on shop and category pages (SPEC §8 F11).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Front\ArchiveLine;
use Performant\MadeToOrder\Front\ProductLine;
use Performant\MadeToOrder\Settings;

/**
 * Covers ArchiveLine.
 */
class ArchiveLineTest extends \WP_UnitTestCase {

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
		// Only our own callbacks, so what the loop prints is ours.
		remove_all_actions( 'woocommerce_after_shop_loop_item_title' );
		remove_all_actions( 'woocommerce_before_shop_loop' );
	}

	public function tear_down() {
		wc_set_loop_prop( 'name', '' );
		unset( $GLOBALS['product'] );
		ProductLine::reset();
		parent::tear_down();
	}

	/**
	 * Turn the setting on or off, hook, and load the shop page.
	 *
	 * @param bool $on Whether the setting is on.
	 */
	private function shop( bool $on = true ): void {
		Settings::set( 'auto_place_archive', $on );
		ArchiveLine::register();
		$this->go_to( get_permalink( $this->shop_page() ) );
	}

	/**
	 * A page standing in for WooCommerce's shop page.
	 */
	private function shop_page(): int {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'woocommerce_shop_page_id', $page );
		return $page;
	}

	/**
	 * What the loop prints for a product.
	 *
	 * @param int $id Product id.
	 */
	private function loop_item( int $id ): string {
		$GLOBALS['product'] = wc_get_product( $id );
		ob_start();
		do_action( 'woocommerce_after_shop_loop_item_title' );
		return (string) ob_get_clean();
	}

	private function sentence( string $text ): string {
		return '<p class="perfmto-making-time">' . $text . '</p>';
	}

	public function test_shop_page_sentences() {
		$this->shop();
		$this->assertTrue( is_shop() );
		$this->assertSame( $this->sentence( 'Usually ready to ship in 5–7 working days.' ), $this->loop_item( $this->ids['oak_table'] ) );
		$this->assertSame( $this->sentence( 'Usually ready to ship in 10–15 working days.' ), $this->loop_item( $this->ids['walnut_shelf'] ) );
		$this->assertSame( $this->sentence( 'Usually ready to ship in 10–15 working days.' ), $this->loop_item( $this->ids['sofa'] ) );
		$this->assertSame( '', $this->loop_item( $this->ids['gift_card'] ) );
		$this->assertSame( '', $this->loop_item( $this->ids['linen_cushion'] ) );
		$this->assertSame( '', $this->loop_item( $this->ids['table_set'] ) );
	}

	public function test_once_per_product() {
		$this->shop();
		$this->assertNotSame( '', $this->loop_item( $this->ids['oak_table'] ) );
		$this->assertSame( '', $this->loop_item( $this->ids['oak_table'] ) );
	}

	public function test_mug_out_of_stock_backorder_rule_is_dropped_so_default_applies() {
		$mug = wc_get_product( $this->ids['mug'] );
		$mug->set_stock_quantity( 0 );
		$mug->save();
		$this->shop();
		$this->assertSame( $this->sentence( 'Usually ready to ship in 10 working days.' ), $this->loop_item( $this->ids['mug'] ) );
	}

	public function test_nothing_in_a_related_loop() {
		$this->shop();
		wc_set_loop_prop( 'name', 'related' );
		$this->assertSame( '', $this->loop_item( $this->ids['oak_table'] ) );
	}

	public function test_nothing_in_search_results() {
		Settings::set( 'auto_place_archive', true );
		ArchiveLine::register();
		$this->go_to( home_url( '/?s=oak&post_type=product' ) );
		$this->assertSame( '', $this->loop_item( $this->ids['oak_table'] ) );
	}

	public function test_setting_off_hooks_nothing() {
		$this->shop( false );
		$this->assertFalse( has_action( 'woocommerce_after_shop_loop_item_title' ) );
		$this->assertSame( '', $this->loop_item( $this->ids['oak_table'] ) );
	}

	public function test_setting_off_adds_no_queries() {
		$this->shop( false );
		$GLOBALS['product'] = wc_get_product( $this->ids['oak_table'] );
		$before             = get_num_queries();
		do_action( 'woocommerce_before_shop_loop' );
		do_action( 'woocommerce_after_shop_loop_item_title' );
		$this->assertSame( $before, get_num_queries() );
	}

	public function test_queries_stay_flat_with_many_products() {
		$this->shop();
		$count = static function ( array $ids ): int {
			$products = array_map( 'wc_get_product', $ids ); // WooCommerce's own loop has these already.
			$posts    = array_map( 'get_post', $ids );
			ProductLine::reset();
			$GLOBALS['wp_query']->posts = $posts;
			update_post_caches( $posts, 'product' ); // What the main query loads: posts, terms and post meta.
			foreach ( $ids as $id ) {
				wp_cache_delete( \WC_Data::generate_meta_cache_key( $id, 'products' ), 'products' );
			}
			$before = get_num_queries();
			ArchiveLine::prime();
			foreach ( $products as $product ) {
				$GLOBALS['product'] = $product;
				ob_start();
				do_action( 'woocommerce_after_shop_loop_item_title' );
				ob_end_clean();
			}
			return get_num_queries() - $before;
		};
		$one   = $count( array( $this->ids['walnut_shelf'] ) );
		$many  = array();
		for ( $i = 0; $i < 24; $i++ ) {
			$p = new \WC_Product_Simple();
			$p->set_name( 'Item ' . $i );
			$p->set_status( 'publish' );
			$p->set_regular_price( '10' );
			$p->set_category_ids( array( $this->ids['furniture'] ) );
			$many[] = $p->save();
		}
		$this->assertLessThanOrEqual( 2, $one );
		$this->assertLessThanOrEqual( 2, $count( $many ) );
	}
}
