<?php
/**
 * Display: the "Ready to ship (est.)" column in the orders list (SPEC §8 F6, §10, §15 question 4).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Order\Display;

/**
 * Covers the orders list column, with HPOS off and on.
 */
class OrdersColumnTest extends \WP_UnitTestCase {

	private const HPOS_COLUMNS  = 'manage_woocommerce_page_wc-orders_columns';
	private const HPOS_CELL     = 'manage_woocommerce_page_wc-orders_custom_column';
	private const POSTS_COLUMNS = 'manage_edit-shop_order_columns';
	private const POSTS_CELL    = 'manage_shop_order_posts_custom_column';

	/**
	 * How many dated cells the last list render printed.
	 *
	 * @var int
	 */
	private $rendered = 0;

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Order' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		update_option( 'timezone_string', 'America/Toronto' );
		add_filter( 'pre_wp_mail', '__return_true' );
		add_filter( 'perfmto_now', static fn() => new \DateTimeImmutable( '2027-01-25 10:00', wp_timezone() ) );
		Display::reset();
		Display::register_list();
	}

	public function tear_down() {
		$this->unhook();
		Display::reset();
		remove_all_filters( 'perfmto_now' );
		remove_all_filters( 'pre_wp_mail' );
		update_option( 'timezone_string', '' );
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
	private function use_store( string $hpos ): void {
		if ( 'no' !== $hpos ) {
			$tables = wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class );
			if ( ! $tables->check_orders_table_exists() ) {
				$tables->create_database_tables();
			}
		}
		update_option( 'woocommerce_custom_orders_table_enabled', 'sync' === $hpos ? 'yes' : $hpos );
		update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'sync' === $hpos ? 'yes' : 'no' );
	}

	private function unhook(): void {
		remove_filter( self::HPOS_COLUMNS, array( Display::class, 'add_column' ) );
		remove_action( self::HPOS_CELL, array( Display::class, 'order_cell' ), 10 );
		remove_filter( self::POSTS_COLUMNS, array( Display::class, 'add_column' ) );
		remove_action( self::POSTS_CELL, array( Display::class, 'post_cell' ), 10 );
	}

	private function order( string $status, ?string $ready_by ): \WC_Order {
		$order = wc_create_order( array( 'status' => $status ) );
		if ( null !== $ready_by ) {
			$order->update_meta_data( '_perfmto_ready_by', $ready_by );
		}
		$order->save();
		return wc_get_order( $order->get_id() );
	}

	/**
	 * The column's cell as the store's list screen prints it.
	 *
	 * @param string    $hpos  The HPOS option value.
	 * @param \WC_Order $order The order.
	 */
	private function cell( string $hpos, \WC_Order $order ): string {
		ob_start();
		if ( 'yes' === $hpos ) {
			do_action( self::HPOS_CELL, Display::COLUMN, $order );
		} else {
			do_action( self::POSTS_CELL, Display::COLUMN, $order->get_id() );
		}
		return (string) ob_get_clean();
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_column_follows_status( string $hpos ) {
		$this->use_store( $hpos );
		$filter  = 'yes' === $hpos ? self::HPOS_COLUMNS : self::POSTS_COLUMNS;
		$columns = apply_filters(
			$filter,
			array(
				'cb'           => '',
				'order_number' => 'Order',
				'order_date'   => 'Date',
				'order_status' => 'Status',
				'order_total'  => 'Total',
			)
		);
		$this->assertSame( array( 'cb', 'order_number', 'order_date', 'order_status', Display::COLUMN, 'order_total' ), array_keys( $columns ) );
		$this->assertSame( 'Ready to ship (est.)', $columns[ Display::COLUMN ] );
	}

	public function test_column_is_appended_without_status() {
		$columns = Display::add_column( array( 'order_number' => 'Order' ) );
		$this->assertSame( array( 'order_number', Display::COLUMN ), array_keys( $columns ) );
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_overdue_then_completed( string $hpos ) {
		$this->use_store( $hpos );
		$order = $this->order( 'processing', '2027-01-22' );
		$this->assertSame( '<strong>Overdue: January 22, 2027</strong>', $this->cell( $hpos, $order ) );

		$order->set_status( 'completed' );
		$order->save();
		$this->assertSame( 'January 22, 2027', $this->cell( $hpos, wc_get_order( $order->get_id() ) ) );
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_today_is_not_overdue_and_no_meta_is_a_dash( string $hpos ) {
		$this->use_store( $hpos );
		$this->assertSame( 'January 25, 2027', $this->cell( $hpos, $this->order( 'processing', '2027-01-25' ) ) );
		$this->assertSame( '&mdash;', $this->cell( $hpos, $this->order( 'processing', null ) ) );
		$this->assertSame( '&mdash;', $this->cell( $hpos, $this->order( 'processing', '2027-02-30' ) ) );
	}

	public function test_other_columns_print_nothing() {
		$order = $this->order( 'processing', '2027-01-22' );
		ob_start();
		do_action( self::HPOS_CELL, 'order_total', $order );
		do_action( self::POSTS_CELL, 'order_total', $order->get_id() );
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * SPEC §10: a page of 20 orders costs at most 2 more queries with the column than without.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_twenty_orders_add_at_most_two_queries( string $hpos ) {
		$this->use_store( $hpos );
		for ( $i = 0; $i < 20; $i++ ) {
			$this->order( 0 === $i % 2 ? 'processing' : 'completed', '2027-01-2' . ( $i % 10 ) );
		}

		$this->unhook();
		$without = $this->list_queries( $hpos );
		Display::register_list();
		$with = $this->list_queries( $hpos );

		$this->assertSame( 20, $this->rendered, 'Every row rendered its date.' );
		$this->assertGreaterThan( 0, $without, 'The list render recorded no queries, so the comparison means nothing.' );
		$this->assertLessThanOrEqual( $without + 2, $with );
	}

	/**
	 * Queries for one list page of 20, loaded the way the store's screen loads it, every column's cell rendered.
	 *
	 * @param string $hpos The HPOS option value.
	 */
	private function list_queries( string $hpos ): int {
		global $wpdb;
		wp_cache_flush();
		Display::reset();
		$before = $wpdb->num_queries;
		ob_start();
		if ( 'yes' === $hpos ) {
			foreach ( wc_get_orders( array( 'limit' => 20 ) ) as $order ) {
				do_action( self::HPOS_CELL, 'order_status', $order );
				do_action( self::HPOS_CELL, Display::COLUMN, $order );
			}
		} else {
			$query = new \WP_Query(
				array(
					'post_type'      => 'shop_order',
					'post_status'    => array_keys( wc_get_order_statuses() ),
					'posts_per_page' => 20,
				)
			);
			foreach ( $query->posts as $post ) {
				wc_get_order( $post->ID ); // The legacy list table loads each row's order before its cells.
				do_action( self::POSTS_CELL, 'order_status', $post->ID );
				do_action( self::POSTS_CELL, Display::COLUMN, $post->ID );
			}
		}
		$this->rendered = substr_count( (string) ob_get_clean(), ', 2027' );
		return $wpdb->num_queries - $before;
	}
}
