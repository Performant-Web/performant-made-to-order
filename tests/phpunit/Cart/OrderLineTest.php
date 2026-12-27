<?php
/**
 * OrderLine: the whole-order row in the cart and checkout (SPEC §8 F10).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry;
use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\Cart\OrderLine;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Order\Recorder;
use Performant\MadeToOrder\Settings;

/**
 * Covers OrderLine.
 */
class OrderLineTest extends \WP_UnitTestCase {

	const ROW = '<tr class="perfmto-order-line"><th>Estimated ready to ship (all made-to-order items)</th><td data-title="Estimated ready to ship (all made-to-order items)">February 3, 2027</td></tr>';

	const NONE = array(
		'cart'     => '',
		'checkout' => '',
	);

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
		update_option( 'date_format', 'F j, Y' );
		add_filter( 'perfmto_now', static fn() => new \DateTimeImmutable( '2027-01-13 10:00', wp_timezone() ) );
		Settings::set( 'show_order_line', true );
		wc_load_cart();
		WC()->cart->empty_cart();
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		unset( $GLOBALS['wp']->query_vars['rest_route'], $_GET['wc-ajax'] );
		WC()->cart->empty_cart();
		ClosedDates::flush();
		ItemData::reset();
		parent::tear_down();
	}

	/**
	 * Fill the cart.
	 *
	 * @param string ...$keys Fixture keys.
	 */
	private function cart( string ...$keys ): void {
		WC()->cart->empty_cart();
		foreach ( $keys as $key ) {
			WC()->cart->add_to_cart( $this->ids[ $key ] );
		}
		ItemData::reset();
	}

	/**
	 * What the classic cart's and checkout's totals hooks print.
	 *
	 * @return array{cart:string,checkout:string}
	 */
	private function classic(): array {
		// The checkout's refresh request, a context F4's check accepts (§15 question 8).
		$_GET['wc-ajax'] = 'update_order_review';
		$out             = array();
		foreach ( array(
			'cart'     => 'woocommerce_cart_totals_before_order_total',
			'checkout' => 'woocommerce_review_order_before_order_total',
		) as $where => $hook ) {
			ob_start();
			do_action( $hook );
			$out[ $where ] = (string) ob_get_clean();
		}
		return $out;
	}

	/**
	 * The Store API cart response's extensions.
	 *
	 * @return array<string,mixed>
	 */
	private function store_api_extensions(): array {
		$GLOBALS['wp']->query_vars['rest_route'] = '/wc/store/v1/cart';
		$response                                = rest_do_request( new \WP_REST_Request( 'GET', '/wc/store/v1/cart' ) );
		$data                                    = rest_get_server()->response_to_data( $response, false );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $data ) );
		return (array) json_decode( (string) wp_json_encode( $data['extensions'] ?? array() ), true );
	}

	public function test_oak_table_and_walnut_shelf_print_the_row_in_the_classic_cart_and_checkout() {
		$this->cart( 'oak_table', 'walnut_shelf' );
		$out = $this->classic();
		$this->assertSame( self::ROW, $out['cart'] );
		$this->assertSame( self::ROW, $out['checkout'] );
	}

	public function test_the_row_sits_just_before_the_total_in_the_checkout_review() {
		$this->cart( 'oak_table', 'walnut_shelf' );
		$_GET['wc-ajax'] = 'update_order_review';
		WC()->cart->calculate_totals();
		ob_start();
		woocommerce_order_review();
		$html = (string) ob_get_clean();
		$this->assertMatchesRegularExpression( '#perfmto-order-line.*?</tr>\s*<tr class="order-total">#s', $html );
	}

	public function test_setting_off_prints_no_row() {
		Settings::set( 'show_order_line', false );
		$this->cart( 'oak_table', 'walnut_shelf' );
		$this->assertSame( self::NONE, $this->classic() );
		$this->assertSame( array(), OrderLine::store_api_data() );
	}

	public function test_one_estimated_item_prints_no_row() {
		$this->cart( 'oak_table' );
		$this->assertSame( self::NONE, $this->classic() );
		$this->cart( 'oak_table', 'gift_card' );
		$this->assertSame( self::NONE, $this->classic() );
	}

	public function test_outside_the_cart_and_checkout_no_row() {
		$this->cart( 'oak_table', 'walnut_shelf' );
		$this->assertNull( OrderLine::row() );
	}

	public function test_store_api_cart_response_holds_the_label_and_value() {
		$this->cart( 'oak_table', 'walnut_shelf' );
		$this->assertSame(
			array(
				'label' => 'Estimated ready to ship (all made-to-order items)',
				'value' => 'February 3, 2027',
			),
			$this->store_api_extensions()[ OrderLine::STORE_API_NAMESPACE ] ?? null
		);
	}

	public function test_empty_cart_no_row_and_no_extension_data() {
		$this->cart();
		$this->assertSame( self::NONE, $this->classic() );
		$this->assertSame( array(), $this->store_api_extensions()[ OrderLine::STORE_API_NAMESPACE ] ?? null );
	}

	public function test_the_order_placed_from_that_cart_records_the_same_date() {
		$this->cart( 'oak_table', 'walnut_shelf' );
		$out = $this->classic();

		$order = wc_create_order( array( 'status' => 'pending' ) );
		foreach ( array( 'oak_table', 'walnut_shelf' ) as $key ) {
			$order->add_product( wc_get_product( $this->ids[ $key ] ), 1 );
		}
		$order->save();
		Recorder::record( $order );

		$ready_by = (string) wc_get_order( $order->get_id() )->get_meta( '_perfmto_ready_by' );
		$this->assertSame( '2027-02-03', $ready_by );
		$this->assertStringContainsString( '>' . \Performant\MadeToOrder\Wording::date( $ready_by ) . '<', $out['cart'] );
	}

	/**
	 * Replace the clock for the rest of the test.
	 *
	 * @param string $when A date and time in the store's zone.
	 */
	private function pin( string $when ): void {
		remove_all_filters( 'perfmto_now' );
		add_filter( 'perfmto_now', static fn() => new \DateTimeImmutable( $when, wp_timezone() ) );
	}

	/**
	 * SPEC §8 F10: the cut-off is read once per request, so the row and the Store API agree, and a new request moves on.
	 */
	public function test_the_cut_off_is_read_once_per_request() {
		Settings::set( 'cutoff', '14:00' );
		$this->pin( '2027-01-13 13:59' );
		$this->cart( 'oak_table', 'walnut_shelf' );
		$_GET['wc-ajax'] = 'update_order_review';

		$before = OrderLine::row();
		$this->assertNotNull( $before );
		$api = $this->store_api_extensions()[ OrderLine::STORE_API_NAMESPACE ]['value'] ?? null;
		$this->assertSame( $before['value'], $api );

		// The same request: moving the clock past the cut-off changes nothing.
		$this->pin( '2027-01-13 14:01' );
		$this->assertSame( $before, OrderLine::row() );

		// A new request reads the clock again: past the cut-off, the row moves on.
		ItemData::reset();
		$after = OrderLine::row();
		$this->assertNotSame( $before['value'], $after['value'] );

		$now    = new \DateTimeImmutable( '2027-01-13 14:01', wp_timezone() );
		$latest = array();
		foreach ( array( 'oak_table', 'walnut_shelf' ) as $key ) {
			$estimate = ItemData::estimate( wc_get_product( $this->ids[ $key ] ), 1, $now, false );
			$latest[] = $estimate['latest'];
		}
		$this->assertSame( \Performant\MadeToOrder\Wording::date( max( $latest ) ), $after['value'] );
	}

	/**
	 * SPEC §10 v0.2: the whole-order row adds no query over the items' entries, with 1 item and with 50.
	 */
	public function test_the_row_adds_no_query_for_one_and_fifty_items() {
		global $wpdb;
		$_GET['wc-ajax'] = 'update_order_review';
		foreach ( array( 1, 50 ) as $count ) {
			WC()->cart->empty_cart();
			for ( $i = 0; $i < $count; $i++ ) {
				WC()->cart->add_to_cart( $this->ids[ 0 === $i % 2 ? 'oak_table' : 'walnut_shelf' ], 1, 0, array(), array( 'perfmto_test_line' => $i ) );
			}
			ItemData::reset();
			// The cart renders each item's entries first, as the classic templates and the Store API do.
			foreach ( WC()->cart->get_cart() as $item ) {
				apply_filters( 'woocommerce_get_item_data', array(), $item );
			}

			$before = $wpdb->num_queries;
			ob_start();
			do_action( 'woocommerce_cart_totals_before_order_total' );
			$html = (string) ob_get_clean();
			$this->assertSame( 0, $wpdb->num_queries - $before, "{$count} items" );
			$this->assertSame( 1 === $count ? '' : self::ROW, $html, "{$count} items" );
		}
	}

	/**
	 * SPEC §8 F10: the mini-cart shows no row and adds no query of ours (as F4).
	 */
	public function test_mini_cart_has_no_row() {
		$this->cart( 'oak_table', 'walnut_shelf' );
		ob_start();
		woocommerce_mini_cart();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Oak table', $html );
		$this->assertStringNotContainsString( 'all made-to-order items', $html );
		$this->assertNull( OrderLine::row() );
	}

	/**
	 * Fire one block's registration hook on a fresh registry, as WooCommerce does when it builds the block type.
	 *
	 * @param string $block 'cart' or 'checkout'.
	 */
	private function block_registry( string $block ): IntegrationRegistry {
		$registry = new IntegrationRegistry();
		$registry->initialize( $block . '_block' );
		return $registry;
	}

	/**
	 * SPEC §10 v0.2: the block script is under 3 KB gzipped.
	 */
	public function test_block_script_is_under_3kb_gzipped() {
		$js = file_get_contents( dirname( __DIR__, 3 ) . '/assets/cart-order-line/index.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertNotEmpty( $js );
		$this->assertLessThan( 3072, strlen( (string) gzencode( (string) $js ) ) );
	}

	public function test_setting_on_registers_the_script_with_the_cart_and_checkout_blocks() {
		foreach ( array( 'cart', 'checkout' ) as $block ) {
			$registry = $this->block_registry( $block );
			$this->assertSame( array( OrderLine::SCRIPT_HANDLE ), array_values( $registry->get_all_registered_script_handles() ), $block );
			$this->assertSame( array(), $registry->get_all_registered_editor_script_handles(), $block );
			$this->assertSame( array(), $registry->get_all_registered_script_data(), $block );
			$this->assertTrue( wp_script_is( OrderLine::SCRIPT_HANDLE, 'registered' ), $block );
			$this->assertFalse( wp_script_is( OrderLine::SCRIPT_HANDLE, 'enqueued' ), $block );
			$this->assertContains( 'wc-blocks-checkout', wp_scripts()->registered[ OrderLine::SCRIPT_HANDLE ]->deps );
			wp_deregister_script( OrderLine::SCRIPT_HANDLE );
		}
	}

	public function test_setting_off_registers_no_script() {
		Settings::set( 'show_order_line', false );
		foreach ( array( 'cart', 'checkout' ) as $block ) {
			$registry = $this->block_registry( $block );
			$this->assertSame( array(), $registry->get_all_registered(), $block );
			$this->assertFalse( wp_script_is( OrderLine::SCRIPT_HANDLE, 'registered' ), $block );
		}
	}
}
