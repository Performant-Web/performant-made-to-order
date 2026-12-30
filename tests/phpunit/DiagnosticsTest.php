<?php
/**
 * Status diagnostics: the support block and Site Health → Info.
 *
 * @package Performant\MadeToOrder
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.NamingConventions.PrefixAllGlobals -- Test code.

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\CategoryRules;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Status;
use WP_UnitTestCase;

/**
 * Covers Status::diagnostics(), diagnostics_text() and site_health().
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function tear_down() {
		ClosedDates::flush();
		CategoryRules::reset_cache();
		remove_all_filters( 'pre_wp_mail' );
		remove_all_filters( 'perfmto_now' );
		delete_option( 'perfmto_events' );
		delete_option( 'woocommerce_custom_orders_table_enabled' );
		delete_option( 'woocommerce_custom_orders_table_data_sync_enabled' );
		wp_cache_flush();
		parent::tear_down();
	}

	private function now(): \DateTimeImmutable {
		update_option( 'timezone_string', 'America/Toronto' );
		return new \DateTimeImmutable( '2027-02-01 10:00', wp_timezone() );
	}

	private function require_woocommerce(): void {
		if ( ! class_exists( 'WC_Order' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	/**
	 * The lab store (SPEC §12): the F5 order made overdue, and two no-working-day events.
	 *
	 * @param string $store The order store: 'no' (posts) or 'yes' (HPOS). Set before any order exists.
	 */
	private function lab_store( string $store = 'no' ): void {
		Fixture::create();
		OverdueTest::use_store( $store );
		OverdueTest::order( 'processing', '2027-01-22', '2027-01-13 10:00' );
		update_option(
			'perfmto_events',
			array(
				array( 'time' => '2027-01-20T10:00:00Z', 'type' => 'no_working_day', 'store_date' => '2027-01-20' ),
				array( 'time' => '2027-01-21T10:00:00Z', 'type' => 'no_working_day', 'store_date' => '2027-01-21' ),
			),
			false
		);
	}

	public function test_fields_in_order_with_closed_dates_and_events() {
		update_option(
			'perfmto_closed',
			array(
				array( 'from' => '2026-12-24', 'to' => '2027-01-01', 'yearly' => false ),
				array( 'from' => '2026-07-01', 'to' => '', 'yearly' => true ),
			)
		);
		$events = array();
		for ( $i = 1; $i <= 25; $i++ ) {
			$events[] = array( 'time' => sprintf( '2027-01-%02dT10:00:00Z', $i ), 'type' => 'no_working_day', 'store_date' => sprintf( '2027-01-%02d', $i ) );
		}
		update_option( 'perfmto_events', $events, false );

		$fields = Status::diagnostics( $this->now() );

		$this->assertSame( array( 'wordpress', 'php', 'database', 'web_server', 'woocommerce', 'plugin', 'site', 'plugins', 'theme', 'working_days', 'cutoff', 'default', 'product_text', 'cart_label', 'auto_place', 'on_orders', 'keep_data', 'timezone', 'closed', 'rules', 'overdue', 'hpos', 'cart_blocks', 'checkout', 'status', 'events' ), array_keys( $fields ) );
		$this->assertSame( '2; first 2026-07-01 (every year); last 2026-12-24 to 2027-01-01', $fields['closed']['value'] );
		$this->assertSame( 'America/Toronto', $fields['timezone']['value'] );
		$lines = explode( "\n", $fields['events']['value'] );
		$this->assertCount( 20, $lines );
		$this->assertSame( '2027-01-06T10:00:00Z no_working_day 2027-01-06', $lines[0] );
		$this->assertSame( '2027-01-25T10:00:00Z no_working_day 2027-01-25', $lines[19] );
		$this->assertStringNotContainsString( '/wp-', $fields['site']['value'] );
	}

	public function test_rules_line_counts_term_rules_as_one_more_level() {
		update_option(
			'perfmto_category_rules',
			array(
				11      => array(
					'from' => 1,
					'to'   => 1,
					'when' => 'always',
				),
				'tag:7' => array(
					'from' => 1,
					'to'   => 1,
					'when' => 'always',
				),
			)
		);
		CategoryRules::reset_cache();

		$fields = Status::diagnostics( $this->now() );

		$this->assertSame( '0 products, 0 variations, 1 category, 1 tag, shipping class, attribute or brand', $fields['rules']['value'] );
	}

	public function test_rules_line_counts_a_brand_rule_in_the_term_level() {
		update_option(
			'perfmto_category_rules',
			array(
				'brand:7' => array(
					'from' => 1,
					'to'   => 1,
					'when' => 'always',
				),
			)
		);
		CategoryRules::reset_cache();

		$fields = Status::diagnostics( $this->now() );

		$this->assertSame( '0 products, 0 variations, 0 categories, 1 tag, shipping class, attribute or brand', $fields['rules']['value'] );
	}

	public function test_rules_and_overdue_for_the_lab_store() {
		$this->require_woocommerce();
		$this->lab_store();

		$fields = Status::diagnostics( $this->now() );

		$this->assertSame( '3 products, 1 variation, 2 categories, 0 tags, shipping classes, attributes and brands', $fields['rules']['value'] );
		$this->assertSame( '1', $fields['overdue']['value'] );
	}

	/**
	 * The two order stores the HPOS line must tell apart.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function hpos_modes(): array {
		return array(
			'posts' => array( 'no', 'off' ),
			'hpos'  => array( 'yes', 'on' ),
		);
	}

	/**
	 * The HPOS line says on or off for each store.
	 *
	 * @dataProvider hpos_modes
	 * @param string $store    The HPOS option value.
	 * @param string $expected What the text should say.
	 */
	public function test_hpos_is_on_or_off( string $store, string $expected ) {
		$this->require_woocommerce();
		$this->lab_store( $store );

		$this->assertSame( $expected, Status::diagnostics( $this->now() )['hpos']['value'] );
	}

	public function test_the_text_holds_no_customer_data() {
		$this->require_woocommerce();
		$this->lab_store();
		$id    = OverdueTest::order( 'processing', '2027-01-22', '2027-01-13 10:00' );
		$order = wc_get_order( $id );
		$order->set_billing_first_name( 'Ada' );
		$order->set_billing_last_name( 'Lovelace' );
		$order->set_billing_email( 'ada@example.com' );
		$order->save();

		$fields = Status::diagnostics( $this->now() );
		$text   = Status::diagnostics_text( $fields );

		$this->assertStringNotContainsString( 'Ada', $text );
		$this->assertStringNotContainsString( 'Lovelace', $text );
		$this->assertStringNotContainsString( 'ada@example.com', $text );
		$this->assertStringNotContainsString( '#' . $id, $text );
		$home = wp_parse_url( home_url() );
		$this->assertSame( $home['scheme'] . '://' . $home['host'], $fields['site']['value'] );
	}

	public function test_cart_and_checkout_blocks_are_detected() {
		$this->require_woocommerce();
		$cart     = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '<!-- wp:woocommerce/cart /-->' ) );
		$checkout = self::factory()->post->create( array( 'post_type' => 'page', 'post_content' => '<!-- wp:woocommerce/checkout /-->' ) );
		update_option( 'woocommerce_cart_page_id', $cart );
		update_option( 'woocommerce_checkout_page_id', $checkout );

		$fields = Status::diagnostics( $this->now() );
		$this->assertSame( 'yes', $fields['cart_blocks']['value'] );
		$this->assertSame( 'yes', $fields['checkout']['value'] );

		wp_update_post( array( 'ID' => $cart, 'post_content' => '[woocommerce_cart]' ) );
		wp_update_post( array( 'ID' => $checkout, 'post_content' => '[woocommerce_checkout]' ) );

		$fields = Status::diagnostics( $this->now() );
		$this->assertSame( 'no', $fields['cart_blocks']['value'] );
		$this->assertSame( 'no', $fields['checkout']['value'] );
	}

	public function test_text_has_one_line_per_field() {
		$text = Status::diagnostics_text( array( 'a' => array( 'label' => 'A', 'value' => 'x' ), 'b' => array( 'label' => 'B', 'value' => "y\nz" ) ) );
		$this->assertSame( "A: x\nB: y\n  z", $text );
	}

	public function test_site_health_has_the_same_fields() {
		$this->require_woocommerce();
		$this->lab_store();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$clock = fn() => $this->now();
		add_filter( 'perfmto_now', $clock );

		$info = apply_filters( 'debug_information', array() );
		remove_filter( 'perfmto_now', $clock );

		$this->assertArrayHasKey( 'performant-made-to-order', $info );
		$this->assertSame( 'Performant Made to Order', $info['performant-made-to-order']['label'] );
		$this->assertSame( Status::diagnostics( $this->now() ), $info['performant-made-to-order']['fields'] );
	}
}
