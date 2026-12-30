<?php
/**
 * The SPEC §10 query budgets with every cap filled (SPEC §12, Must never 8).
 *
 * @group large
 * @package Performant\MadeToOrder
 */

// phpcs:disable WordPress.Security, WordPress.DB.DirectDatabaseQuery, WordPress.NamingConventions.PrefixAllGlobals, Generic.Formatting.MultipleStatementAlignment -- Test code.

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Admin\Screen;
use Performant\MadeToOrder\CategoryRules;
use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Admin\QuickEdit;
use Performant\MadeToOrder\Cart\OrderLine;
use Performant\MadeToOrder\Front\ArchiveLine;
use Performant\MadeToOrder\Front\ProductLine;
use Performant\MadeToOrder\TermRules;
use Performant\MadeToOrder\Rules;
use Performant\MadeToOrder\Settings;

/**
 * 500 category rules, 100 closed dates, 50-item carts.
 */
class LargeBudgetTest extends \WP_UnitTestCase {

	/**
	 * Fixture ids.
	 *
	 * @var array<string,int>
	 */
	private $ids = array();

	/**
	 * Every query of the last window.
	 *
	 * @var string[]
	 */
	private $last = array();

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}
		$GLOBALS['wpdb']->save_queries = true;
		$this->ids                     = LargeFixture::create();
		ItemData::reset();
		ProductLine::reset();
		add_filter( 'perfmto_now', static fn() => new \DateTimeImmutable( '2027-01-13 10:00', wp_timezone() ) );
		ItemData::register();
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		remove_action( 'woocommerce_before_shop_loop', array( ArchiveLine::class, 'prime' ) );
		remove_action( 'woocommerce_after_shop_loop_item_title', array( ArchiveLine::class, 'render' ), 15 );
		unset( $GLOBALS['product'] );
		remove_filter( 'woocommerce_get_item_data', array( ItemData::class, 'add' ), 10 );
		unset( $GLOBALS['wp']->query_vars['rest_route'] );
		ClosedDates::flush();
		ItemData::reset();
		parent::tear_down();
	}

	public function test_the_fixture_is_at_the_caps() {
		$this->assertCount( 500, CategoryRules::entries() );
		$this->assertCount( 100, ClosedDates::stored() );
	}

	/**
	 * Count the queries of ours (SPEC §10) that $work runs from a cold cache.
	 *
	 * @param callable      $work The work to measure.
	 * @param callable|null $warm Run after the flush, before the window: what WordPress loads before our code runs.
	 */
	private function ours_during( callable $work, ?callable $warm = null ): int {
		global $wpdb;
		wp_cache_flush();
		get_option( 'blogname' );
		$this->assertNotEmpty( $wpdb->queries, 'Query recording is off: the count measures nothing.' );
		CategoryRules::reset_cache();
		ClosedDates::flush();
		// Our settings are read once before the window: that first read is not the work's.
		Settings::get();
		if ( $warm ) {
			$warm();
		}
		$wpdb->queries = array();

		$work();

		$this->last = array_map( static fn( $q ) => substr( $q[0], 0, 160 ) . ' <= ' . substr( $q[2], -260 ), $wpdb->queries );
		return count(
			array_filter(
				$wpdb->queries,
				static fn( $q ) => 1 === preg_match( '/Performant\\\\MadeToOrder\\\\(?!Tests\\\\)/', $q[2] )
					&& false === strpos( $q[2], 'WC_' )
					&& ! preg_match( '/\b(wc_get_orders?|OrderUtil::|CustomOrdersTableController)/', $q[2] )
			)
		);
	}

	public function test_product_page() {
		$walnut  = wc_get_product( $this->ids['walnut_shelf'] );
		$cushion = wc_get_product( $this->ids['linen_cushion'] );

		$used = $this->ours_during( static fn() => ProductLine::html( $walnut ) );
		$this->assertGreaterThan( 0, $used, 'The shelf reads our options.' );
		$this->assertLessThanOrEqual( 1, $used );

		ProductLine::reset();
		$this->assertLessThanOrEqual( 2, $this->ours_during( static fn() => ProductLine::html( $cushion ) ) );
	}

	/**
	 * The Store API request, the cart and the checkout all run the same filter in the same context.
	 */
	public function test_cart_with_fifty_items() {
		$GLOBALS['wp']->query_vars['rest_route'] = '/wc/store/v1/cart';
		$lines                                   = LargeFixture::cart_lines( $this->ids );
		$this->assertCount( 50, $lines );

		$used = $this->ours_during(
			static function () use ( $lines ) {
				foreach ( $lines as $line ) {
					apply_filters( 'woocommerce_get_item_data', array(), $line );
				}
			}
		);
		$this->assertGreaterThan( 0, $used, 'Queries were counted.' );
		$this->assertLessThanOrEqual( 2, $used );
	}

	public function test_our_screen() {
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin->ID );
		\Performant\MadeToOrder\Lifecycle::activate();

		$used = $this->ours_during(
			static function () {
				ob_start();
				Screen::render();
				ob_end_clean();
			},
			// WordPress loads the active theme and the current user before any admin screen runs.
			static function () {
				wp_get_theme()->exists();
				wp_get_current_user()->exists();
			}
		);
		$this->assertGreaterThan( 0, $used, 'Queries were counted.' );
		$this->assertLessThanOrEqual( 8, $used );
	}

	public function test_autoloaded_options_stay_under_the_budget() {
		global $wpdb;
		\Performant\MadeToOrder\Lifecycle::activate();
		$bytes = 0;
		foreach ( array( 'perfmto_settings', 'perfmto_db_version' ) as $name ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT autoload, option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( $row && in_array( $row->autoload, array( 'yes', 'on', 'auto-on', 'auto' ), true ) ) {
				$bytes += strlen( $row->option_value );
			}
		}
		$this->assertGreaterThan( 0, $bytes, 'Our options are autoloaded.' );
		$this->assertLessThan( 1400, $bytes );
		// The caps live in options that are not autoloaded.
		foreach ( array( 'perfmto_category_rules', 'perfmto_closed' ) as $name ) {
			$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			$this->assertNotContains( $autoload, array( 'yes', 'on', 'auto-on', 'auto' ), $name . ' must not autoload.' );
		}
	}

	/**
	 * Add the 500 term rules.
	 *
	 * @return array<string,int[]>
	 */
	private function with_term_rules(): array {
		$terms = LargeFixture::add_term_rules( $this->ids );
		Settings::set( 'has_category_rules', true );
		return $terms;
	}

	public function test_the_fixture_has_500_term_rules() {
		$this->with_term_rules();
		$this->assertSame( 500, TermRules::count( get_option( 'perfmto_category_rules' ) ) );
		$this->assertCount( 500, CategoryRules::entries() );
	}

	public function test_the_501st_term_rule_is_refused() {
		$terms = $this->with_term_rules();
		$extra = wp_insert_term( 'One too many', 'product_tag' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST = array(
			'perfmto_from' => '1',
			'perfmto_to'   => '2',
			'perfmto_when' => 'always',
		);
		TermRules::save( (int) $extra['term_id'], 'product_tag' );
		$_POST = array();
		$map   = get_option( 'perfmto_category_rules' );
		$this->assertArrayNotHasKey( 'tag:' . $extra['term_id'], $map );
		$this->assertSame( 500, TermRules::count( $map ) );
		$this->assertCount( 200, $terms['tag'] );
	}

	/**
	 * Swap 50 of the tag rules for brand rules (still 500) and give the three products 20 brands.
	 *
	 * @param array<string,int[]> $terms What the fixture made.
	 */
	private function with_brands( array $terms ): array {
		$map    = get_option( 'perfmto_category_rules' );
		$brands = array();
		for ( $i = 0; $i < 50; $i++ ) {
			unset( $map[ 'tag:' . $terms['tag'][ 100 + $i ] ] );
			$term                                  = wp_insert_term( 'Large brand ' . $i, 'product_brand' );
			$brands[]                              = (int) $term['term_id'];
			$map[ 'brand:' . (int) $term['term_id'] ] = array(
				'from' => 1,
				'to'   => 30 + $i,
				'when' => 'always',
			);
		}
		CategoryRules::write( $map );
		$this->assertSame( 500, TermRules::count( get_option( 'perfmto_category_rules' ) ) );
		foreach ( array( 'walnut_shelf', 'oak_table', 'linen_cushion', 'sofa', 'mug', 'gift_card' ) as $key ) {
			wp_set_object_terms( $this->ids[ $key ], array_slice( $brands, 0, 20 ), 'product_brand' );
		}
		return $brands;
	}

	public function test_product_page_and_cart_with_brand_rules() {
		$terms = $this->with_term_rules();
		$this->with_brands( $terms );
		$product = wc_get_product( $this->ids['gift_card'] );
		$this->assertNotNull( Rules::for_product( $product, 1 ) );

		ProductLine::reset();
		$used = $this->ours_during( static fn() => ProductLine::html( $product ) );
		$this->assertLessThanOrEqual( 2, $used, 'A simple product: 2 at most.' );

		$GLOBALS['wp']->query_vars['rest_route'] = '/wc/store/v1/cart';
		$lines                                   = $this->cart_of( 50 );
		$used                                    = $this->ours_during(
			static function () use ( $lines ) {
				foreach ( $lines as $line ) {
					apply_filters( 'woocommerce_get_item_data', array(), $line );
				}
				OrderLine::row();
			}
		);
		WC()->cart->empty_cart();
		$this->assertLessThanOrEqual( 3, $used, implode( "\n", $this->last ) );
	}

	public function test_product_page_with_term_rules() {
		$terms = $this->with_term_rules();
		// The shelf has a category rule and the cushion its own, so neither reads terms: use products whose only rule is a term's.
		$ids = $this->loop_of( 1, $terms );
		LargeFixture::assign_terms( wc_get_product( $ids[0] ), $terms );
		$walnut = wc_get_product( $ids[0] );
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Variable by tag' );
		$parent->set_status( 'publish' );
		$parent->save();
		LargeFixture::assign_terms( $parent, $terms );
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '10' );
		$variation->set_status( 'publish' );
		$variation->save();
		$cushion = wc_get_product( $parent->get_id() );
		$this->assertNotNull( Rules::for_product( $walnut, 1 ), 'The simple product gets its rule from a term.' );

		$used = $this->ours_during( static fn() => ProductLine::html( $walnut ) );
		$this->assertGreaterThan( 0, $used );
		$this->assertLessThanOrEqual( 2, $used, 'A simple product: 2 at most.' );

		ProductLine::reset();
		$used = $this->ours_during( static fn() => ProductLine::html( $cushion ) );
		$this->assertLessThanOrEqual( 3, $used, 'A variable product: 3 at most.' );
	}

	/**
	 * A cart of $count lines, each its own line key.
	 *
	 * @param int $count Lines.
	 * @return array<int,array<string,mixed>>
	 */
	private function cart_of( int $count ): array {
		wc_load_cart();
		$lines    = array_slice( LargeFixture::cart_lines( $this->ids ), 0, $count );
		$contents = array();
		foreach ( $lines as $i => $line ) {
			$line['key']                = 'line' . $i;
			$contents[ 'line' . $i ] = $line;
		}
		WC()->cart->set_cart_contents( $contents );
		return $contents;
	}

	public function data_cart_sizes() {
		return array(
			'1 item, row off'   => array( 1, false ),
			'1 item, row on'    => array( 1, true ),
			'50 items, row off' => array( 50, false ),
			'50 items, row on'  => array( 50, true ),
		);
	}

	/**
	 * The cart, the checkout and the Store API cart, with the row on and off.
	 *
	 * @dataProvider data_cart_sizes
	 * @param int  $count Lines in the cart.
	 * @param bool $row   Whether the whole-order row is on.
	 */
	public function test_cart_with_term_rules( int $count, bool $row ) {
		$this->with_term_rules();
		Settings::set( 'show_order_line', $row );
		$GLOBALS['wp']->query_vars['rest_route'] = '/wc/store/v1/cart';
		$lines                                   = $this->cart_of( $count );
		$this->assertCount( $count, $lines );

		$used = $this->ours_during(
			static function () use ( $lines ) {
				foreach ( $lines as $line ) {
					apply_filters( 'woocommerce_get_item_data', array(), $line );
				}
				OrderLine::row();
			}
		);
		WC()->cart->empty_cart();
		$this->assertGreaterThan( 0, $used, 'Queries were counted.' );
		$this->assertLessThanOrEqual( 3, $used, implode( "\n", $this->last ) );
	}

	/**
	 * Make 24 simple products with tags and put them in the main loop.
	 *
	 * @param int                 $count Products.
	 * @param array<string,int[]> $terms What add_term_rules() made.
	 * @return int[] Their ids.
	 */
	private function loop_of( int $count, array $terms ): array {
		$ids = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$p = new \WC_Product_Simple();
			$p->set_name( 'Archive item ' . $i );
			$p->set_status( 'publish' );
			$p->set_regular_price( '10' );
			$p->set_tag_ids( array_slice( $terms['tag'], $i, 5 ) );
			$ids[] = $p->save();
		}
		return $ids;
	}

	/**
	 * The shop page with the setting on and off.
	 *
	 * @dataProvider data_archive_sizes
	 * @param int  $count Products in the loop.
	 * @param bool $on    Whether automatic placement is on.
	 */
	public function test_shop_page_with_term_rules( int $count, bool $on ) {
		$terms = $this->with_term_rules();
		$ids   = $this->loop_of( $count, $terms );
		Settings::set( 'auto_place_archive', $on );
		ArchiveLine::register();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'woocommerce_shop_page_id', $page );
		$this->go_to( get_permalink( $page ) );
		remove_all_actions( 'woocommerce_after_shop_loop_item_title' );
		remove_all_actions( 'woocommerce_before_shop_loop' );
		ArchiveLine::register();

		$posts = array_map( 'get_post', $ids );
		ProductLine::reset();
		$GLOBALS['wp_query']->posts = $posts;
		$printed                    = '';
		$used                       = $this->ours_during(
			static function () use ( $posts, $ids, &$printed ) {
				// What the main query loads: posts, terms and post meta.
				update_post_caches( $posts, 'product' );
				do_action( 'woocommerce_before_shop_loop' );
				foreach ( $ids as $id ) {
					$GLOBALS['product'] = wc_get_product( $id );
					ob_start();
					do_action( 'woocommerce_after_shop_loop_item_title' );
					$printed .= ob_get_clean();
				}
			}
		);
		if ( $on ) {
			$this->assertLessThanOrEqual( 2, $used, implode( "\n", $this->last ) );
			$this->assertSame( $count, substr_count( $printed, 'perfmto-making-time' ) );
		} else {
			$this->assertSame( 0, $used );
			$this->assertSame( '', $printed );
		}
	}

	public function data_archive_sizes() {
		return array(
			'1 product, on'    => array( 1, true ),
			'24 products, on'  => array( 24, true ),
			'24 products, off' => array( 24, false ),
		);
	}

	public function test_products_list_with_20_products() {
		$terms = $this->with_term_rules();
		$ids   = $this->loop_of( 20, $terms );
		$used  = $this->ours_during(
			static function () use ( $ids ) {
				foreach ( $ids as $id ) {
					ob_start();
					QuickEdit::render_row( 'name', $id );
					ob_end_clean();
				}
			},
			// The list already holds its product objects.
			static function () use ( $ids ) {
				array_map( 'wc_get_product', $ids );
			}
		);
		$this->assertSame( 0, $used );
	}

	public function test_our_screen_with_term_rules() {
		$this->with_term_rules();
		$this->test_our_screen();
	}
}
