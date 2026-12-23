<?php
/**
 * SPEC §12 edge cases not covered elsewhere: a cart across midnight, a refunded order, a time zone change.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Order\Recorder;
use Performant\MadeToOrder\Overdue;

/**
 * Covers three SPEC §12 edge cases. Each test pins the clock with the perfmto_now filter (SPEC §6 Must never 3).
 */
class EdgeCasesTest extends \WP_UnitTestCase {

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
		wc_load_cart();
		WC()->cart->empty_cart();
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		remove_all_filters( 'perfmto_closed_dates' );
		remove_all_actions( 'perfmto_order_estimated' );
		unset( $GLOBALS['wp']->query_vars['rest_route'] );
		WC()->cart->empty_cart();
		ClosedDates::flush();
		ItemData::reset();
		delete_option( 'woocommerce_custom_orders_table_enabled' );
		update_option( 'timezone_string', 'America/Toronto' );
		parent::tear_down();
	}

	/**
	 * Pin the clock to a local time in the store's zone.
	 *
	 * @param string $local A date and time in the store's zone, Y-m-d H:i.
	 */
	private function clock( string $local ): void {
		remove_all_filters( 'perfmto_now' );
		add_filter( 'perfmto_now', static fn() => new \DateTimeImmutable( $local, wp_timezone() ) );
	}

	/**
	 * The estimate text the cart shows for the Oak table, as a new request would render it.
	 */
	private function cart_value(): string {
		$GLOBALS['wp']->query_vars['rest_route'] = '/wc/store/v1/cart';
		$item                                    = array(
			'data'     => wc_get_product( $this->ids['oak_table'] ),
			'quantity' => 1,
		);
		return apply_filters( 'woocommerce_get_item_data', array(), $item )[0]['value'];
	}

	/**
	 * A cart across midnight: the request before shows the old day's dates, the next request the new day's.
	 */
	public function test_cart_across_midnight_shows_the_new_days_dates(): void {
		ItemData::register();

		$this->clock( '2027-01-13 23:59' );
		$this->assertSame( 'January 20, 2027 – January 22, 2027', $this->cart_value() );

		// A new request: the per-request moment is forgotten and the clock has moved past midnight.
		ItemData::reset();
		$this->clock( '2027-01-14 00:01' );
		$this->assertSame( 'January 21, 2027 – January 25, 2027', $this->cart_value() );
	}

	/**
	 * A refunded order keeps its estimate: refunds do not change the ready-by date, the lines or the notes.
	 */
	public function test_a_refund_leaves_the_estimate_unchanged(): void {
		OverdueTest::use_store( 'yes' );
		$this->clock( '2027-01-13 10:00' );

		WC()->cart->empty_cart();
		$order = wc_create_order( array( 'status' => 'pending' ) );
		$order->add_product( wc_get_product( $this->ids['oak_table'] ), 1 );
		WC()->cart->add_to_cart( $this->ids['oak_table'], 1 );
		$order->calculate_totals();
		$order->save();
		Recorder::record( $order );

		$order = wc_get_order( $order->get_id() );
		$item  = array_values( $order->get_items() )[0];
		$keys  = array( '_perfmto_from_date', '_perfmto_to_date', '_perfmto_days', '_perfmto_source' );

		$before = array();
		foreach ( $keys as $key ) {
			$before[ $key ] = $item->get_meta( $key );
		}
		$ready_by    = $order->get_meta( '_perfmto_ready_by' );
		$computed_at = $order->get_meta( '_perfmto_computed_at' );
		$this->assertSame( '2027-01-22', $ready_by );

		wc_create_refund(
			array(
				'order_id'   => $order->get_id(),
				'amount'     => $item->get_total(),
				'line_items' => array(
					$item->get_id() => array(
						'qty'          => 1,
						'refund_total' => $item->get_total(),
					),
				),
			)
		);

		$order = wc_get_order( $order->get_id() );
		$item  = array_values( $order->get_items() )[0];
		foreach ( $keys as $key ) {
			$this->assertSame( $before[ $key ], $item->get_meta( $key ), $key );
		}
		$this->assertSame( $ready_by, $order->get_meta( '_perfmto_ready_by' ) );
		$this->assertSame( $computed_at, $order->get_meta( '_perfmto_computed_at' ) );

		$ours = array_filter(
			wc_get_order_notes( array( 'order_id' => $order->get_id() ) ),
			static fn( $note ) => str_contains( $note->content, 'Made to order' )
		);
		$this->assertCount( 1, $ours );
	}

	/**
	 * A time zone change: stored dates stay as recorded, and overdue uses the new zone's today.
	 */
	public function test_overdue_uses_the_new_time_zones_today(): void {
		OverdueTest::use_store( 'yes' );
		update_option( 'timezone_string', 'America/Toronto' );
		OverdueTest::order( 'processing', '2027-01-22', '2027-01-10 10:00' );

		update_option( 'timezone_string', 'Pacific/Kiritimati' );
		// 2027-01-22 11:00 UTC is 2027-01-23 01:00 in Kiritimati (UTC+14), and 06:00 on the 22nd in Toronto.
		$this->clock( '2027-01-23 01:00' );

		$store_today = \Performant\MadeToOrder\Plugin::now()->format( 'Y-m-d' );
		$this->assertSame( '2027-01-23', $store_today );

		$orders = wc_get_orders(
			array(
				'status' => 'processing',
				'limit'  => -1,
			)
		);
		$this->assertSame( '2027-01-22', $orders[0]->get_meta( '_perfmto_ready_by' ) );
		$this->assertSame( 1, Overdue::find( $store_today )['total'] );
		// In Toronto's today (the 22nd) the order is not yet overdue, so the zone is what makes the difference.
		$this->assertSame( 0, Overdue::find( '2027-01-22' )['total'] );
	}
}
