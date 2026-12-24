<?php
/**
 * Screen: the save action and the rendered form.
 *
 * @package Performant\MadeToOrder
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.Security, WordPress.WP.EnqueuedResources, WordPress.NamingConventions.PrefixAllGlobals, Generic.Formatting.MultipleStatementAlignment -- Test code.

namespace Performant\MadeToOrder\Tests\Admin;

use Performant\MadeToOrder\Admin\Screen;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Overdue;
use Performant\MadeToOrder\Tests\OverdueTest;
use Performant\MadeToOrder\Settings;
use WP_UnitTestCase;

/**
 * Covers Admin\Screen.
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin->ID );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new \RuntimeException( 'redirect:' . $location );
			}
		);
		add_filter(
			'wp_die_handler',
			static function () {
				return static function ( $message, $title = '', $args = array() ) {
					throw new \WPDieException( 'die:' . ( is_array( $args ) ? ( $args['response'] ?? 0 ) : $args ) );
				};
			}
		);
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		remove_all_filters( 'pre_wp_mail' );
		delete_option( 'woocommerce_custom_orders_table_enabled' );
		delete_option( 'woocommerce_custom_orders_table_data_sync_enabled' );
		$_POST = array();
		$_GET  = array();
		parent::tear_down();
	}

	private function submit( array $input, bool $nonce = true ): string {
		$token                = $nonce ? wp_create_nonce( 'perfmto_save' ) : 'bad';
		$_POST                = array( 'perfmto' => wp_slash( $input ), '_wpnonce' => $token );
		$_REQUEST['_wpnonce'] = $token;
		try {
			Screen::save();
		} catch ( \RuntimeException $e ) {
			return $e->getMessage();
		}
		return '';
	}

	private function good(): array {
		return array(
			'weekdays'     => array_fill_keys( array( 1, 2, 3, 4, 5, 6 ), '1' ),
			'cutoff'       => '14:00',
			'default_from' => '4',
			'default_to'   => '',
			'default_when' => 'always',
			'cart_label'   => 'Ready by',
		);
	}

	public function test_saves_values_and_redirects(): void {
		$redirect = $this->submit( $this->good() + array( 'keep_data' => '1' ) );
		$this->assertStringContainsString( 'page=performant-made-to-order', $redirect );
		$s = Settings::get();
		$this->assertTrue( $s['weekdays'][6] );
		$this->assertFalse( $s['weekdays'][7] );
		$this->assertSame( '14:00', $s['cutoff'] );
		$this->assertSame( 4, $s['default_to'] );
		$this->assertSame( 'Ready by', $s['cart_label'] );
		$this->assertNotSame( '', $s['saved_at'] );
		$this->assertSame( '1', get_option( 'perfmto_keep_data' ) );
	}

	public function test_no_weekday_keeps_earlier_ones(): void {
		$input = $this->good();
		unset( $input['weekdays'] );
		$this->submit( $input );
		$this->assertTrue( Settings::get()['weekdays'][1] );
		$this->assertFalse( Settings::get()['weekdays'][6] );
		$this->assertSame( '14:00', Settings::get()['cutoff'] );
		$flash = Settings::take_flash( 'screen', 0 );
		$this->assertSame( 'Tick at least one working day.', $flash['errors']['weekdays'] );
	}

	public function test_closed_rows_saved_and_failed(): void {
		$input           = $this->good();
		$input['closed'] = array(
			array( 'from' => '2027-01-01', 'to' => '2028-01-02' ),
			array( 'from' => '2027-07-01', 'to' => '' ),
		);
		$this->submit( $input );
		$this->assertCount( 1, ClosedDates::stored() );
		$this->assertSame( '2027-07-01', ClosedDates::stored()[0]['from'] );
		$flash = Settings::take_flash( 'screen', 0 );
		$this->assertSame( 'A closed range can be 366 days at most, counting both ends.', $flash['closed'][0]['error'] );
		$this->assertSame( '2028-01-02', $flash['closed'][0]['row']['to'] );
	}

	public function test_remove_deletes_row(): void {
		ClosedDates::save( array( array( 'from' => '2027-07-01' ) ) );
		$input           = $this->good();
		$input['closed'] = array( array( 'from' => '2027-07-01', 'to' => '', 'remove' => '1' ) );
		$this->submit( $input );
		$this->assertSame( array(), ClosedDates::stored() );
	}

	public function test_long_label_keeps_earlier(): void {
		$this->submit( $this->good() );
		$input               = $this->good();
		$input['cart_label'] = str_repeat( 'a', 61 );
		$this->submit( $input );
		$this->assertSame( 'Ready by', Settings::get()['cart_label'] );
		$flash = Settings::take_flash( 'screen', 0 );
		$this->assertSame( 'The label must be 1 to 60 characters.', $flash['errors']['cart_label'] );
	}

	public function test_refused_without_capability(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		try {
			$this->submit( $this->good() );
			$this->fail( 'Expected 403' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 'die:403', $e->getMessage() );
		}
		$this->assertSame( '', Settings::get()['cutoff'] );
	}

	public function test_filtered_capability_refuses_shop_manager(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		add_filter( 'perfmto_capability', static fn() => 'manage_options' );
		try {
			$this->submit( $this->good() );
			$this->fail( 'Expected 403' );
		} catch ( \WPDieException $e ) {
			$this->assertSame( 'die:403', $e->getMessage() );
		}
		$this->assertSame( '', Settings::get()['cutoff'] );
	}

	public function test_bad_nonce_refused(): void {
		try {
			$this->submit( $this->good(), false );
			$this->fail( 'Expected 403' );
		} catch ( \WPDieException $e ) {
			$this->assertStringContainsString( '403', $e->getMessage() );
		}
		$this->assertSame( '', Settings::get()['cutoff'] );
	}

	private function html(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_render_shows_errors_and_failed_rows(): void {
		Settings::flash(
			'screen',
			0,
			array(
				'errors' => array( 'cart_label' => 'Bad label' ),
				'closed' => array( array( 'row' => array( 'from' => '2027-01-01', 'to' => '2026-12-31', 'yearly' => false ), 'error' => 'Row bad' ) ),
			)
		);
		$html = $this->html();
		$this->assertStringContainsString( 'id="perfmto-error-cart_label" role="alert">Bad label', $html );
		$this->assertStringContainsString( 'aria-describedby="perfmto-error-cart_label"', $html );
		$this->assertStringContainsString( 'value="2026-12-31"', $html );
		$this->assertStringContainsString( 'Row bad', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<link rel="stylesheet"', $html );
	}

	public function test_one_empty_row_with_99_stored(): void {
		update_option( 'perfmto_closed', array_fill( 0, 99, array( 'from' => '2027-01-01', 'to' => '', 'yearly' => false ) ) );
		$this->assertSame( 100, substr_count( $this->html(), 'name="perfmto[closed][' ) / 4 );
	}

	public function test_the_status_header_comes_first(): void {
		$html = $this->html();
		$this->assertStringContainsString( 'perfmto-status', $html );
		$this->assertLessThan( strpos( $html, '<form' ), strpos( $html, 'perfmto-status' ) );
		$this->assertSame( 1, preg_match( '/<h1>[^<]*<\/h1>\s*<div class="notice [^"]*perfmto-status/', $html ) );
	}

	public function test_a_save_clears_last_failure_date(): void {
		Settings::set( 'last_failure_date', '2027-01-13' );
		$this->submit( array( 'weekdays' => array( 1 => '1' ) ) );
		$this->assertSame( '', Settings::get()['last_failure_date'] );
	}

	public function test_query_budget(): void {
		$this->fix_clock();
		$this->assert_budget();
		// With no overdue order the header reaches the green line; the budget covers that path too.
		$this->assertStringContainsString( 'Making times are set on', $this->html() );
	}

	/**
	 * Measures the queries of ours for one render, with the header's every line reachable.
	 */
	private function assert_budget(): void {
		// A real site was activated, so the one-time first-open setup (SPEC §11) is not what the budget measures.
		\Performant\MadeToOrder\Lifecycle::activate();
		update_option( 'timezone_string', 'America/Toronto' );
		Settings::set( 'default_from', 5 );
		// 30 days after the fixed clock, so SPEC F7's 365-day look-ahead always finds it.
		update_option( 'perfmto_closed', array_fill( 0, 100, array( 'from' => '2027-03-03', 'to' => '', 'yearly' => false ) ) );
		global $wpdb;
		$wpdb->queries = array();
		if ( ! defined( 'SAVEQUERIES' ) ) {
			define( 'SAVEQUERIES', true );
		}
		// Flush the object cache so our options must be read from the database; otherwise the render may run no queries and the test measures nothing.
		wp_cache_flush();
		// WordPress loads the active theme before any admin screen runs; its queries are not ours.
		wp_get_theme()->exists();
		$wpdb->queries = array();
		$this->html();
		// SPEC §10: a query of ours has our namespace in its stack, except inside WooCommerce's own order functions.
		$ours = array_filter( $wpdb->queries, static fn( $q ) => false !== strpos( $q[2], 'Performant\\MadeToOrder' ) && ! preg_match( '/\b(wc_get_orders?|OrderUtil::|CustomOrdersTableController|WC_Order)/', $q[2] ) );
		$this->assertGreaterThanOrEqual( 1, count( $ours ), 'No query of ours ran: the budget test measured nothing.' );
		$this->assertLessThanOrEqual( 8, count( $ours ) );
		$html = $this->html();
		$this->assertStringContainsString( '<textarea id="perfmto-diagnostics"', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	/**
	 * Today is 2027-02-01 in the store; WooCommerce sends no email.
	 */
	private function overdue_clock(): void {
		if ( ! class_exists( 'WC_Order' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		add_filter( 'pre_wp_mail', '__return_true' );
		$this->fix_clock();
	}

	/**
	 * Fixes the screen's "now" so no test reads the real clock.
	 */
	private function fix_clock(): void {
		add_filter( 'perfmto_now', static fn() => new \DateTimeImmutable( '2027-02-01 10:00', wp_timezone() ) );
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_overdue_list_20_rows_and_more( string $hpos ): void {
		$this->overdue_clock();
		OverdueTest::use_store( $hpos );
		$ids  = OverdueTest::make_25();
		$html = $this->html();
		$this->assertStringContainsString( '<h2>Overdue orders</h2>', $html );
		$this->assertSame( 20, preg_match_all( '#<td><a href="[^"]*">\#\d+</a></td>#', $html ) );
		$this->assertStringContainsString( '5 more', $html );
		$this->assertStringContainsString( 'Guest', $html );
		$first = strpos( $html, '>#' . $ids[0] . '</a>' );
		$this->assertNotFalse( $first );
		$this->assertLessThan( strpos( $html, '>#' . $ids[19] . '</a>' ), $first );
		$this->assertStringNotContainsString( '>#' . $ids[20] . '</a>', $html );
		$this->assertLessThan( strpos( $html, '<form method="post"' ), strpos( $html, 'Overdue orders' ) );
	}

	/**
	 * Both order stores.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function stores(): array {
		return OverdueTest::stores();
	}

	public function test_no_overdue_no_list(): void {
		$this->overdue_clock();
		OverdueTest::order( 'processing', '2027-02-01', '2026-12-01 10:00' );
		OverdueTest::order( 'completed', '2027-01-01', '2026-12-01 10:00' );
		$this->assertStringNotContainsString( '<h2>Overdue orders</h2>', $this->html() );
	}

	public function test_customer_name_company_or_guest(): void {
		$this->overdue_clock();
		$order = wc_create_order();
		$this->assertSame( 'Guest', Overdue::customer( $order ) );
		$order->set_billing_company( 'Acme' );
		$this->assertSame( 'Acme', Overdue::customer( $order ) );
		$order->set_billing_first_name( 'Ada' );
		$order->set_billing_last_name( 'Lovelace' );
		$this->assertSame( 'Ada Lovelace', Overdue::customer( $order ) );
	}

	/**
	 * Runs on both order stores.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_query_budget_with_25_overdue( string $hpos ): void {
		$this->overdue_clock();
		OverdueTest::use_store( $hpos );
		OverdueTest::make_25();
		$this->assert_budget();
		// The header must take the overdue line, not the green one, or this test measures a different path.
		$this->assertStringContainsString( '25 orders in Processing are past their estimated ready-to-ship date.', $this->html() );
	}

	public function test_keep_data_unticked_stores_false(): void {
		$this->submit( $this->good() + array( 'keep_data' => '1' ) );
		$this->assertTrue( Settings::keep_data() );
		$this->submit( $this->good() );
		$this->assertFalse( Settings::keep_data() );
	}
}
