<?php
/**
 * ItemData: the cart and checkout entry.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Status;

/**
 * Covers ItemData.
 */
class ItemDataTest extends \WP_UnitTestCase {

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
		ItemData::reset();
		ClosedDates::flush();
		add_filter(
			'perfmto_now',
			static fn() => new \DateTimeImmutable( '2027-01-13 10:00', wp_timezone() )
		);
		ItemData::register();
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		remove_all_filters( 'perfmto_closed_dates' );
		remove_filter( 'woocommerce_get_item_data', array( ItemData::class, 'add' ), 10 );
		unset( $GLOBALS['wp']->query_vars['rest_route'] );
		ClosedDates::flush();
		ItemData::reset();
		parent::tear_down();
	}

	private function in_context(): void {
		$GLOBALS['wp']->query_vars['rest_route'] = '/wc/store/v1/cart';
	}

	private function entries( string $key, int $quantity = 1 ): array {
		return apply_filters(
			'woocommerce_get_item_data',
			array(),
			array(
				'data'     => wc_get_product( $this->ids[ $key ] ),
				'quantity' => $quantity,
			)
		);
	}

	public function test_oak_table() {
		$this->in_context();
		$entry = $this->entries( 'oak_table' )[0];

		$this->assertSame( 'Estimated ready to ship', $entry['key'] );
		$this->assertSame( 'January 20, 2027 – January 22, 2027', $entry['value'] );
		$this->assertSame( 'perfmto_estimate', $entry['raw_key'] );
	}

	public function test_walnut_shelf_from_the_category_rule() {
		$this->in_context();
		$this->assertSame( 'January 27, 2027 – February 3, 2027', $this->entries( 'walnut_shelf' )[0]['value'] );
	}

	public function test_mug_depends_on_quantity() {
		$this->in_context();
		$this->assertSame( array(), $this->entries( 'mug', 2 ) );
		$this->assertSame( 'January 27, 2027', $this->entries( 'mug', 3 )[0]['value'] );
	}

	public function test_gift_card_has_no_entry() {
		$this->in_context();
		$this->assertSame( array(), $this->entries( 'gift_card' ) );
	}

	public function test_outside_the_context_nothing_happens_and_no_queries() {
		global $wpdb;
		$item = array(
			'data'     => wc_get_product( $this->ids['oak_table'] ),
			'quantity' => 1,
		);

		$before = $wpdb->num_queries;
		$this->assertSame( array(), apply_filters( 'woocommerce_get_item_data', array(), $item ) );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_fifty_lines_cost_two_queries_of_ours_at_most() {
		global $wpdb;
		$this->in_context();
		$item = array(
			'data'     => wc_get_product( $this->ids['walnut_shelf'] ),
			'quantity' => 1,
		);
		// Warm the product's own caches, then forget ours so each is read once.
		apply_filters( 'woocommerce_get_item_data', array(), $item );
		ClosedDates::flush();
		\Performant\MadeToOrder\CategoryRules::reset_cache();
		wp_cache_flush();

		$before = $wpdb->num_queries;
		for ( $i = 0; $i < 50; $i++ ) {
			apply_filters( 'woocommerce_get_item_data', array(), $item );
		}
		$used = $wpdb->num_queries - $before;

		$this->assertGreaterThan( 0, $used, 'Queries were counted.' );
		$this->assertLessThanOrEqual( 2, $used );
	}

	public function test_no_working_day_records_once_per_store_date() {
		$this->in_context();
		add_filter(
			'perfmto_closed_dates',
			static function (): array {
				// Ranges are limited to a year each, so close eight years in a row.
				$rows = array();
				for ( $year = 2026; $year < 2034; $year++ ) {
					$rows[] = array(
						'from'   => $year . '-01-01',
						'to'     => $year . '-12-31',
						'yearly' => false,
					);
				}
				return $rows;
			}
		);

		$this->assertSame( array(), $this->entries( 'oak_table' ) );
		$this->assertSame( array(), $this->entries( 'oak_table' ) );

		$this->assertCount( 1, Status::events() );
		$this->assertSame( '2027-01-13', \Performant\MadeToOrder\Settings::get()['last_failure_date'] );
	}

	/**
	 * SPEC §8 F4: the classic mini-cart widget shows no estimate and adds no query of ours.
	 */
	public function test_mini_cart_widget_adds_no_query() {
		global $wpdb;
		// Set here, not left to another test: without it no query is recorded and the count is meaningless.
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}
		$wpdb->save_queries = true;

		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $this->ids['oak_table'] );
		$this->assertFalse( ItemData::in_context(), 'The mini-cart is not a context where we act.' );

		// Read our settings once before the counted window, as ProductLineTest does.
		\Performant\MadeToOrder\Settings::get();
		$wpdb->queries = array();

		ob_start();
		woocommerce_mini_cart();
		$html = ob_get_clean();

		// The guard: a render that records nothing would count zero queries and pass any budget.
		$this->assertNotEmpty( $wpdb->queries, 'Query recording is off: the count measures nothing.' );
		// Our frames only: this test's own class lives in Performant\MadeToOrder\Tests and is on every stack.
		$ours = array_filter(
			$wpdb->queries,
			fn( $q ) => 1 === preg_match( '/Performant\\\\MadeToOrder\\\\(?!Tests\\\\)/', $q[2] ) && false === strpos( $q[2], 'WC_' )
		);
		$this->assertSame( array(), $ours, 'The mini-cart widget ran a query of ours.' );

		$this->assertStringContainsString( 'Oak table', $html );
		$this->assertStringNotContainsString( 'Estimated ready to ship', $html );

		WC()->cart->empty_cart();
	}

	/**
	 * SPEC §10 v0.2: with a tag rule, one term lookup for every item together, so 3 queries at most.
	 */
	public function test_tag_rule_in_the_cart_costs_three_queries_at_most_for_one_and_fifty_items() {
		global $wpdb;
		$this->in_context();
		$tag = $this->ids['handmade'];
		wp_set_object_terms( $this->ids['gift_card'], array( $tag ), 'product_tag' );
		$map                 = get_option( 'perfmto_category_rules' );
		$map[ "tag:{$tag}" ] = array(
			'from' => 6,
			'to'   => 6,
			'when' => 'always',
		);
		\Performant\MadeToOrder\CategoryRules::write( $map );

		WC()->cart = new \WC_Cart();
		WC()->cart->add_to_cart( $this->ids['gift_card'], 1 );
		$item = array_values( WC()->cart->get_cart() )[0];

		foreach ( array( 1, 50 ) as $count ) {
			ClosedDates::flush();
			ItemData::reset();
			\Performant\MadeToOrder\CategoryRules::reset_cache();
			// Forget only what we read: the option copies and the product's term relationships.
			wp_cache_delete( 'perfmto_category_rules', 'options' );
			wp_cache_delete( 'perfmto_closed', 'options' );
			clean_object_term_cache( $this->ids['gift_card'], 'product' );
			$wpdb->save_queries = true;
			$wpdb->queries      = array();
			$before             = $wpdb->num_queries;
			for ( $i = 0; $i < $count; $i++ ) {
				$entries = apply_filters( 'woocommerce_get_item_data', array(), $item );
			}
			$used = $wpdb->num_queries - $before;
			$this->assertNotEmpty( $entries, 'The tag rule gives an entry.' );
			$this->assertLessThanOrEqual( 3, $used, "{$count} items: " . implode( ' | ', array_column( $wpdb->queries, 0 ) ) );
		}
	}
}
