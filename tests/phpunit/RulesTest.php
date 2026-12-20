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
		$this->assertNull( $this->rule( 'walnut_shelf' ) );
		$this->assertNull( $this->rule( 'sofa' ) );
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

	public function test_store_default() {
		Settings::set( 'default_from', 4 );
		Settings::set( 'default_to', 4 );
		$this->expect( $this->rule( 'gift_card' ), 4, 4, 'store' );
		$this->expect( $this->rule( 'walnut_shelf' ), 4, 4, 'store' );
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
}
