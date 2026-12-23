<?php
/**
 * Overdue: the overdue orders query (SPEC §8 F7, §6 Must never 8, §15 question 4).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Overdue;

/**
 * Covers Overdue::find() and Overdue::page(), with HPOS off and on.
 */
class OverdueTest extends \WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Order' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	public function tear_down() {
		remove_all_filters( 'pre_wp_mail' );
		delete_option( 'woocommerce_custom_orders_table_enabled' );
		delete_option( 'woocommerce_custom_orders_table_data_sync_enabled' );
		parent::tear_down();
	}

	/**
	 * Both order stores, and HPOS in compatibility mode (both stores in sync).
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function stores(): array {
		return array(
			'posts' => array( 'no' ),
			'hpos'  => array( 'yes' ),
			'sync'  => array( 'sync' ),
		);
	}

	/**
	 * Switch the order store. 'sync' is HPOS authoritative with WooCommerce's data sync on.
	 *
	 * @param string $hpos 'no', 'yes' or 'sync'.
	 */
	public static function use_store( string $hpos ): void {
		if ( 'no' !== $hpos ) {
			$tables = wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class );
			if ( ! $tables->check_orders_table_exists() ) {
				$tables->create_database_tables();
			}
		}
		update_option( 'woocommerce_custom_orders_table_enabled', 'sync' === $hpos ? 'yes' : $hpos );
		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'sync' === $hpos ? 'yes' : 'no' );
	}

	/**
	 * An order with a ready-by date, placed at a given time.
	 *
	 * @param string      $status   The status.
	 * @param string|null $ready_by The ready-by date.
	 * @param string      $placed   When it was placed, UTC.
	 */
	public static function order( string $status, ?string $ready_by, string $placed ): int {
		$order = wc_create_order( array( 'status' => $status ) );
		if ( null !== $ready_by ) {
			$order->update_meta_data( '_perfmto_ready_by', $ready_by );
		}
		$order->set_date_created( strtotime( $placed . ' UTC' ) );
		$order->save();
		return $order->get_id();
	}

	/**
	 * 25 overdue Processing orders, ready by 2027-01-01 to 2027-01-25, placed in reverse so date order differs from
	 * ready-by order; the expected ids in ready-by order.
	 *
	 * @return int[]
	 */
	public static function make_25(): array {
		$ids = array();
		for ( $i = 25; $i >= 1; $i-- ) {
			$ids[ $i ] = self::order( 'processing', sprintf( '2027-01-%02d', $i ), sprintf( '2026-12-%02d 10:00', 31 - $i ) );
		}
		ksort( $ids );
		return array_values( $ids );
	}

	/**
	 * The ids of a list of orders.
	 *
	 * @param \WC_Order[] $orders The orders.
	 * @return int[]
	 */
	private function ids( array $orders ): array {
		return array_map( static fn( $o ) => $o->get_id(), $orders );
	}

	/**
	 * The 20 earliest overdue orders, with the total; others left out.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_find_20_earliest_first_with_total( string $hpos ): void {
		self::use_store( $hpos );
		$expected = self::make_25();
		self::order( 'completed', '2027-01-02', '2026-12-01 10:00' );
		self::order( 'processing', '2027-02-01', '2026-12-01 10:00' );
		self::order( 'processing', '2027-02-05', '2026-12-01 10:00' );
		self::order( 'processing', null, '2026-12-01 10:00' );

		$found = Overdue::find( '2027-02-01' );
		$this->assertSame( 25, $found['total'] );
		$this->assertSame( array_slice( $expected, 0, 20 ), $this->ids( $found['orders'] ) );
	}

	/**
	 * Ties on ready-by go oldest order first.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_ties_by_order_date_oldest_first( string $hpos ): void {
		self::use_store( $hpos );
		$late  = self::order( 'processing', '2027-01-10', '2026-12-20 10:00' );
		$early = self::order( 'processing', '2027-01-10', '2026-12-05 10:00' );
		$first = self::order( 'processing', '2027-01-09', '2026-12-25 10:00' );

		$found = Overdue::find( '2027-02-01' );
		$this->assertSame( array( $first, $early, $late ), $this->ids( $found['orders'] ) );
		$this->assertSame( 3, $found['total'] );
	}

	/**
	 * Page 2 of 10 is orders 11 to 20.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_page_two_of_ten( string $hpos ): void {
		self::use_store( $hpos );
		$expected = self::make_25();
		$this->assertSame( array_slice( $expected, 10, 10 ), $this->ids( Overdue::page( '2027-02-01', 2, 10 ) ) );
	}

	/**
	 * None overdue: nothing found.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_none_overdue( string $hpos ): void {
		self::use_store( $hpos );
		self::order( 'processing', '2027-02-01', '2026-12-01 10:00' );
		$found = Overdue::find( '2027-02-01' );
		$this->assertSame( array(), $found['orders'] );
		$this->assertSame( 0, $found['total'] );
	}

	public function test_php_sort_fallback(): void {
		self::use_store( 'no' );
		$late  = wc_get_order( self::order( 'processing', '2027-01-10', '2026-12-20 10:00' ) );
		$early = wc_get_order( self::order( 'processing', '2027-01-10', '2026-12-05 10:00' ) );
		$first = wc_get_order( self::order( 'processing', '2027-01-09', '2026-12-25 10:00' ) );
		$this->assertSame( array( $first->get_id(), $early->get_id() ), $this->ids( Overdue::sort( array( $late, $early, $first ), 2 ) ) );
	}
}
