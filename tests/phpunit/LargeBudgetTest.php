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
use Performant\MadeToOrder\Front\ProductLine;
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
}
