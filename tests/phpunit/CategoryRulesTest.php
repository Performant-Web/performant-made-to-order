<?php
/**
 * CategoryRules: saving, deleting and reading the map.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\CategoryRules;
use Performant\MadeToOrder\Settings;

/**
 * Covers CategoryRules.
 */
class CategoryRulesTest extends \WP_UnitTestCase {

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
		$user      = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'manage_product_terms' );
		$user->add_cap( 'edit_product_terms' );
		wp_set_current_user( $user->ID );
		CategoryRules::register();
	}

	public function tear_down() {
		$_POST = array();
		CategoryRules::reset_cache();
		parent::tear_down();
	}

	private function post( int $id, ?string $from, ?string $to, string $when = 'always' ): void {
		$_POST = array(
			'perfmto_from' => $from,
			'perfmto_to'   => $to,
			'perfmto_when' => $when,
		);
		CategoryRules::save( $id );
		$_POST = array();
	}

	private function map(): array {
		return get_option( 'perfmto_category_rules' );
	}

	public function test_invalid_order_keeps_the_rule_and_flashes() {
		$id = $this->ids['furniture'];
		$this->post( $id, '7', '5' );
		$this->assertSame( 10, $this->map()[ $id ]['from'] );
		$flash = Settings::take_flash( 'term', $id );
		$this->assertSame( 'The second number must be the same as the first or larger.', $flash['perfmto_from'] );
	}

	public function test_blank_removes_and_clears_the_flag() {
		$this->post( $this->ids['furniture'], '', '' );
		$this->assertTrue( Settings::get()['has_category_rules'] );
		$this->post( $this->ids['sale'], '', '' );
		$this->assertFalse( Settings::get()['has_category_rules'] );
		$this->assertSame( array(), $this->map() );
	}

	public function test_range_250_and_251() {
		$id = $this->ids['sale'];
		$this->post( $id, '250', '250' );
		$this->assertSame( 250, $this->map()[ $id ]['to'] );
		$this->post( $id, '251', '251' );
		$this->assertSame( 250, $this->map()[ $id ]['to'] );
		$flash = Settings::take_flash( 'term', $id );
		$this->assertSame( 'Enter whole working days from 1 to 250.', $flash['perfmto_from'] );
	}

	public function test_backorder_is_stored() {
		$this->post( $this->ids['sale'], '3', '4', 'backorder' );
		$this->assertSame( 'backorder', $this->map()[ $this->ids['sale'] ]['when'] );
		$this->post( $this->ids['sale'], '3', '4', 'whatever' );
		$this->assertSame( 'always', $this->map()[ $this->ids['sale'] ]['when'] );
	}

	public function test_limit_of_500() {
		$map     = $this->map();
		$missing = 500 - count( $map );
		for ( $i = 1; $i <= $missing; $i++ ) {
			$map[ 900000 + $i ] = array(
				'from' => 1,
				'to'   => 1,
				'when' => 'always',
			);
		}
		update_option( 'perfmto_category_rules', $map, false );
		CategoryRules::reset_cache();

		$extra = (int) wp_insert_term( 'Extra', 'product_cat' )['term_id'];
		$this->post( $extra, '3', '3' );
		$this->assertArrayNotHasKey( $extra, $this->map() );
		$flash = Settings::take_flash( 'term', $extra );
		$this->assertSame( 'Up to 500 categories can have a making time.', $flash['perfmto_from'] );

		$this->post( $this->ids['furniture'], '3', '3' );
		$this->assertSame( 3, $this->map()[ $this->ids['furniture'] ]['from'] );
	}

	public function test_category_cap_counts_category_keys_only() {
		$map = $this->map();
		for ( $i = 1; $i <= 500; $i++ ) {
			$map[ 'tag:' . ( 900000 + $i ) ] = array(
				'from' => 1,
				'to'   => 1,
				'when' => 'always',
			);
		}
		update_option( 'perfmto_category_rules', $map, false );
		CategoryRules::reset_cache();
		$extra = (int) wp_insert_term( 'Extra', 'product_cat' )['term_id'];
		$this->post( $extra, '3', '3' );
		$this->assertSame( 3, $this->map()[ $extra ]['from'] );
		$this->assertCount( 3, CategoryRules::entries() );
	}

	public function test_update_without_our_fields_changes_nothing() {
		wp_update_term( $this->ids['furniture'], 'product_cat', array( 'name' => 'Furniture 2' ) );
		$this->assertSame( 10, $this->map()[ $this->ids['furniture'] ]['from'] );
	}

	public function test_no_queries_when_flag_is_off() {
		Settings::set( 'has_category_rules', false );
		CategoryRules::reset_cache();
		$product = wc_get_product( $this->ids['sofa'] );
		$before  = get_num_queries();
		$this->assertNull( CategoryRules::rule_for( $product ) );
		$this->assertSame( $before, get_num_queries() );
	}

	public function test_option_is_read_once() {
		CategoryRules::reset_cache();
		$sofa  = wc_get_product( $this->ids['sofa'] );
		$shelf = wc_get_product( $this->ids['walnut_shelf'] );
		wp_cache_delete( 'perfmto_category_rules', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		CategoryRules::rule_for( $sofa );
		$after_first = get_num_queries();
		CategoryRules::rule_for( $shelf );
		CategoryRules::rule_for( $sofa );
		$this->assertSame( $after_first, get_num_queries() );
	}
}
