<?php
/**
 * Recorder: the estimate on each order line and the whole order (SPEC §8 F5).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Order\Recorder;

/**
 * Covers Recorder, with HPOS off and on.
 */
class RecorderTest extends \WP_UnitTestCase {

	/**
	 * Fixture ids.
	 *
	 * @var array<string,int>
	 */
	private $ids = array();

	/**
	 * Saves counted.
	 *
	 * @var int
	 */
	private $saves = 0;

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->ids = Fixture::create();
		ItemData::reset();
		ClosedDates::flush();
		add_filter( 'perfmto_now', static fn() => new \DateTimeImmutable( '2027-01-13 10:00', wp_timezone() ) );
		wc_load_cart();
		WC()->cart->empty_cart();
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		remove_all_actions( 'perfmto_order_estimated' );
		WC()->cart->empty_cart();
		ClosedDates::flush();
		ItemData::reset();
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

	/**
	 * A pending order for the given product keys and quantities, with the cart holding the same.
	 *
	 * @param array<string,int> $lines     Fixture key => quantity.
	 * @param bool              $with_cart Whether the cart holds the same lines.
	 */
	private function order( array $lines, bool $with_cart = true ): \WC_Order {
		WC()->cart->empty_cart();
		$order = wc_create_order( array( 'status' => 'pending' ) );
		foreach ( $lines as $key => $qty ) {
			$order->add_product( wc_get_product( $this->ids[ $key ] ), $qty );
			if ( $with_cart ) {
				WC()->cart->add_to_cart( $this->ids[ $key ], $qty );
			}
		}
		$order->calculate_totals();
		$order->save();
		return $order;
	}

	private function notes( \WC_Order $order ): array {
		return wc_get_order_notes( array( 'order_id' => $order->get_id() ) );
	}

	/**
	 * What the shop and the shopper see of an order (SPEC §12 Must never 2): status, totals, each line's totals and each product's stock.
	 *
	 * @param \WC_Order $order The order.
	 * @return array<string,mixed>
	 */
	private function snapshot( \WC_Order $order ): array {
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			$lines[] = array(
				'total'    => $item->get_total(),
				'subtotal' => $item->get_subtotal(),
				'stock'    => wc_get_product( $item->get_product_id() )->get_stock_quantity(),
			);
		}
		return array(
			'status' => $order->get_status(),
			'total'  => $order->get_total(),
			'lines'  => $lines,
		);
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_oak_table( string $hpos ) {
		$this->use_store( $hpos );
		$fired = array();
		add_action(
			'perfmto_order_estimated',
			static function ( $o, $ready ) use ( &$fired ) {
				$fired[] = $ready;
			},
			10,
			2
		);
		add_action( 'woocommerce_after_order_object_save', fn() => ++$this->saves );
		$order       = $this->order( array( 'oak_table' => 1 ) );
		$this->saves = 0;
		$before      = $this->snapshot( $order );

		Recorder::record( $order );

		$order = wc_get_order( $order->get_id() );
		$item  = array_values( $order->get_items() )[0];
		$this->assertSame( '2027-01-20', $item->get_meta( '_perfmto_from_date' ) );
		$this->assertSame( '2027-01-22', $item->get_meta( '_perfmto_to_date' ) );
		$this->assertSame( '5-7', $item->get_meta( '_perfmto_days' ) );
		$this->assertSame( 'product', $item->get_meta( '_perfmto_source' ) );
		$this->assertSame( '2027-01-22', $order->get_meta( '_perfmto_ready_by' ) );
		$this->assertCount( 1, $this->notes( $order ) );
		$this->assertFalse( $this->notes( $order )[0]->customer_note );
		$this->assertSame( $before, $this->snapshot( $order ) );
		$this->assertSame( array( '2027-01-22' ), $fired );
		$this->assertSame( 1, $this->saves );
		if ( 'sync' === $hpos ) {
			// In compatibility mode the posts copy of the order's meta must match the HPOS copy.
			$this->assertSame( '2027-01-22', get_post_meta( $order->get_id(), '_perfmto_ready_by', true ) );
		}
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_two_lines_and_a_rerun( string $hpos ) {
		$this->use_store( $hpos );
		$order = $this->order(
			array(
				'oak_table'    => 1,
				'walnut_shelf' => 1,
			)
		);
		Recorder::record( $order );
		$this->assertSame( '2027-02-03', wc_get_order( $order->get_id() )->get_meta( '_perfmto_ready_by' ) );
		$notes = $this->notes( $order );
		$this->assertCount( 1, $notes );
		$this->assertStringContainsString( 'Oak table', $notes[0]->content );
		$this->assertStringContainsString( 'Walnut shelf', $notes[0]->content );

		Recorder::record( wc_get_order( $order->get_id() ) );
		$this->assertCount( 1, $this->notes( $order ) );
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_gift_card_alone( string $hpos ) {
		$this->use_store( $hpos );
		$order = $this->order( array( 'gift_card' => 1 ) );
		Recorder::record( $order );
		$order = wc_get_order( $order->get_id() );
		$this->assertSame( '', $order->get_meta( '_perfmto_ready_by' ) );
		$this->assertCount( 0, $this->notes( $order ) );
	}

	/**
	 * A tag's rule is recorded with its source.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_tag_rule_source_is_recorded( string $hpos ) {
		$this->use_store( $hpos );
		$tag = $this->ids['handmade'];
		wp_set_object_terms( $this->ids['gift_card'], array( $tag ), 'product_tag' );
		$map                 = get_option( 'perfmto_category_rules' );
		$map[ "tag:{$tag}" ] = array(
			'from' => 6,
			'to'   => 6,
			'when' => 'always',
		);
		\Performant\MadeToOrder\CategoryRules::write( $map );

		$order = $this->order( array( 'gift_card' => 1 ) );
		Recorder::record( $order );
		$order = wc_get_order( $order->get_id() );
		foreach ( $order->get_items() as $item ) {
			$this->assertSame( 'tag:' . $tag, $item->get_meta( '_perfmto_source' ) );
		}
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_changed_quantity_adds_a_note( string $hpos ) {
		$this->use_store( $hpos );
		$order = $this->order(
			array(
				'oak_table' => 1,
				'mug'       => 2,
			)
		);
		Recorder::record( $order );
		$this->assertCount( 1, $this->notes( $order ) );
		$order = wc_get_order( $order->get_id() );
		$item  = array_values( $order->get_items() )[1];
		$item->set_quantity( 3 );
		$item->save();
		Recorder::record( wc_get_order( $order->get_id() ) );
		$notes = $this->notes( $order );
		$this->assertCount( 2, $notes );
		$this->assertStringContainsString( 'Mug', $notes[0]->content . $notes[1]->content );
	}

	/**
	 * Runs on both order stores. A managed-stock line on backorder: the recorder keeps the stock and changes no line.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_backorder_line_keeps_stock_and_totals( string $hpos ) {
		$this->use_store( $hpos );
		$order  = $this->order( array( 'mug' => 3 ) );
		$before = $this->snapshot( $order );

		Recorder::record( $order );

		$this->assertSame( $before, $this->snapshot( wc_get_order( $order->get_id() ) ) );
		$this->assertSame( 2, wc_get_product( $this->ids['mug'] )->get_stock_quantity() );
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_no_estimate_any_more( string $hpos ) {
		$this->use_store( $hpos );
		$order = $this->order( array( 'oak_table' => 1 ) );
		Recorder::record( $order );
		$order = wc_get_order( $order->get_id() );
		foreach ( $order->get_items() as $item ) {
			$order->remove_item( $item->get_id() );
		}
		$order->add_product( wc_get_product( $this->ids['gift_card'] ), 1 );
		$order->save();
		$fired = 0;
		$count = static function () use ( &$fired ) {
			++$fired;
		};
		add_action( 'perfmto_order_estimated', $count );
		Recorder::record( wc_get_order( $order->get_id() ) );
		$order = wc_get_order( $order->get_id() );
		$this->assertSame( '', $order->get_meta( '_perfmto_ready_by' ) );
		$this->assertSame( '', $order->get_meta( '_perfmto_computed_at' ) );
		$this->assertSame( 0, $fired );
		$contents = wp_list_pluck( $this->notes( $order ), 'content' );
		$this->assertContains( 'Made to order: no estimate applies to this order any more.', $contents );
	}

	public function test_pay_for_order_without_cart_changes_nothing() {
		$order = $this->order( array( 'oak_table' => 1 ), false );
		$order->update_meta_data( '_perfmto_computed_at', '2027-01-01T00:00:00-05:00' );
		$order->save();
		Recorder::record( wc_get_order( $order->get_id() ) );
		$order = wc_get_order( $order->get_id() );
		$this->assertSame( '2027-01-01T00:00:00-05:00', $order->get_meta( '_perfmto_computed_at' ) );
		$this->assertSame( '', $order->get_meta( '_perfmto_ready_by' ) );
		$this->assertCount( 0, $this->notes( $order ) );
	}
}
