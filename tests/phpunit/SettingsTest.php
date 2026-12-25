<?php
/**
 * Settings: defaults, checks, save, flash, autoload budget.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use InvalidArgumentException;
use Performant\MadeToOrder\Settings;
use WP_UnitTestCase;

/**
 * Covers Settings.
 */
class SettingsTest extends WP_UnitTestCase {

	public function test_get_without_option_returns_defaults() {
		delete_option( Settings::OPTION );
		$s = Settings::get();
		$this->assertSame( $s, Settings::defaults() );
		$this->assertTrue( $s['weekdays'][1] && $s['weekdays'][5] );
		$this->assertFalse( $s['weekdays'][6] );
		$this->assertSame( '', $s['cutoff'] );
		$this->assertNull( $s['default_from'] );
		$this->assertTrue( $s['auto_place'] );
		$this->assertFalse( $s['show_on_orders'] );
		$this->assertFalse( $s['auto_place_archive'] );
		$this->assertFalse( $s['show_order_line'] );
	}

	public function test_v02_switches_save_true_when_ticked_and_false_when_not() {
		$base   = array( 'weekdays' => array( 1 => '1' ) );
		$ticked = Settings::check(
			$base + array(
				'auto_place_archive' => '1',
				'show_order_line'    => '1',
			),
			Settings::defaults()
		);
		$this->assertTrue( $ticked['values']['auto_place_archive'] );
		$this->assertTrue( $ticked['values']['show_order_line'] );

		$current  = array_merge(
			Settings::defaults(),
			array(
				'auto_place_archive' => true,
				'show_order_line'    => true,
			)
		);
		$unticked = Settings::check( $base, $current );
		$this->assertFalse( $unticked['values']['auto_place_archive'] );
		$this->assertFalse( $unticked['values']['show_order_line'] );
		$this->assertSame( array(), $unticked['errors'] );
	}

	public function test_get_fills_missing_keys_and_drops_unknown() {
		$stored = array(
			'show_on_orders' => true,
			'junk'           => 1,
		);
		update_option( Settings::OPTION, $stored );
		$s = Settings::get();
		$this->assertSame( '', $s['cutoff'] );
		$this->assertTrue( $s['show_on_orders'] );
		$this->assertArrayNotHasKey( 'junk', $s );
	}

	public function test_check_rule_valid() {
		$this->assertSame( 5, Settings::check_rule( '5', '', false )['to'] );
		$this->assertSame( 5, Settings::check_rule( '5', '', false )['from'] );
		$this->assertSame( 7, Settings::check_rule( '5', '7', false )['to'] );
		$this->assertSame( 5, Settings::check_rule( '5', '7', false )['from'] );
		$this->assertSame( 250, Settings::check_rule( '250', '', false )['to'] );
		$this->assertNull( Settings::check_rule( '', '', false ) );
	}

	public function test_check_rule_errors() {
		$missing = 'Enter a making time in working days.';
		$range   = 'Enter whole working days from 1 to 250.';
		$e       = Settings::check_rule( '', '', true );
		$this->assertSame( 'perfmto_rule_missing', $e->get_error_code() );
		$this->assertSame( $missing, $e->get_error_message() );
		$this->assertSame( 'perfmto_rule_missing', Settings::check_rule( '', '7', false )->get_error_code() );
		foreach ( array( '0', '251', '2.5', '-3', '+3', 'abc' ) as $bad ) {
			$e = Settings::check_rule( $bad, '', false );
			$this->assertSame( 'perfmto_rule_range', $e->get_error_code(), $bad );
			$this->assertSame( $range, $e->get_error_message() );
		}
		$this->assertSame( 'perfmto_rule_range', Settings::check_rule( '3', '999', false )->get_error_code() );
		$e = Settings::check_rule( '7', '5', false );
		$this->assertSame( 'perfmto_rule_order', $e->get_error_code() );
		$this->assertSame( 'The second number must be the same as the first or larger.', $e->get_error_message() );
	}

	public function test_no_weekday_keeps_earlier_and_applies_others() {
		$current = Settings::defaults();
		$r       = Settings::check( array( 'cutoff' => '14:00' ), $current );
		$this->assertSame( 'Tick at least one working day.', $r['errors']['weekdays'] );
		$this->assertSame( $current['weekdays'], $r['values']['weekdays'] );
		$this->assertSame( '14:00', $r['values']['cutoff'] );
	}

	public function test_weekdays_ticked() {
		$r = Settings::check( array( 'weekdays' => array( 6 => '1' ) ), Settings::defaults() );
		$this->assertSame( array(), $r['errors'] );
		$this->assertTrue( $r['values']['weekdays'][6] );
		$this->assertFalse( $r['values']['weekdays'][1] );
	}

	public function test_bad_cutoff_and_when_keep_value_silently() {
		$current           = Settings::defaults();
		$current['cutoff'] = '09:00';
		$input             = array(
			'weekdays'     => array( 1 => '1' ),
			'cutoff'       => '14:10',
			'default_when' => 'x',
		);
		$r                 = Settings::check( $input, $current );
		$this->assertSame( '09:00', $r['values']['cutoff'] );
		$this->assertSame( 'always', $r['values']['default_when'] );
		$this->assertArrayNotHasKey( 'cutoff', $r['errors'] );
		$this->assertArrayNotHasKey( 'default_when', $r['errors'] );
	}

	public function test_product_text() {
		$base = array( 'weekdays' => array( 1 => '1' ) );
		$bad  = 'The text must contain {days} and be 150 characters or fewer.';
		$r    = Settings::check( $base + array( 'product_text' => 'no token' ), Settings::defaults() );
		$this->assertSame( $bad, $r['errors']['product_text'] );
		$r = Settings::check( $base + array( 'product_text' => '{days}' . str_repeat( 'a', 145 ) ), Settings::defaults() );
		$this->assertSame( $bad, $r['errors']['product_text'] );
		$four = '{days}' . str_repeat( "\u{1F600}", 144 );
		$r    = Settings::check( $base + array( 'product_text' => $four ), Settings::defaults() );
		$this->assertArrayNotHasKey( 'product_text', $r['errors'] );
		$this->assertSame( $four, $r['values']['product_text'] );
		$r = Settings::check( $base + array( 'product_text' => '<b>{days}</b>' ), Settings::defaults() );
		$this->assertSame( '<b>{days}</b>', $r['values']['product_text'] );
		$r = Settings::check( $base + array( 'product_text' => 'Usually ready to ship in {days}.' ), Settings::defaults() );
		$this->assertSame( '', $r['values']['product_text'] );
	}

	public function test_cart_label() {
		$base = array( 'weekdays' => array( 1 => '1' ) );
		foreach ( array( '', str_repeat( 'a', 61 ) ) as $bad ) {
			$r = Settings::check( $base + array( 'cart_label' => $bad ), Settings::defaults() );
			$this->assertSame( 'The label must be 1 to 60 characters.', $r['errors']['cart_label'] );
		}
		$r = Settings::check( $base + array( 'cart_label' => str_repeat( "\u{1F600}", 60 ) ), Settings::defaults() );
		$this->assertArrayNotHasKey( 'cart_label', $r['errors'] );
	}

	public function test_default_rule_error_keeps_earlier() {
		$input = array(
			'weekdays'     => array( 1 => '1' ),
			'default_from' => '9',
			'default_to'   => '2',
		);
		$r     = Settings::check( $input, Settings::defaults() );
		$this->assertArrayHasKey( 'default_from', $r['errors'] );
		$this->assertNull( $r['values']['default_from'] );
	}

	public function test_save_and_set() {
		$v                      = Settings::defaults();
		$v['last_failure_date'] = '2027-01-13';
		Settings::save( $v );
		$s = Settings::get();
		$this->assertNotSame( '', $s['saved_at'] );
		$this->assertSame( '', $s['last_failure_date'] );
		Settings::set( 'last_failure_date', '2027-01-13' );
		$after = Settings::get();
		$this->assertSame( '2027-01-13', $after['last_failure_date'] );
		$this->assertSame( $s['saved_at'], $after['saved_at'] );
		$this->expectException( InvalidArgumentException::class );
		Settings::set( 'nope', 1 );
	}

	public function test_keep_data_is_not_autoloaded() {
		$this->assertFalse( Settings::keep_data() );
		Settings::set_keep_data( true );
		$this->assertTrue( Settings::keep_data() );
		$this->assertArrayNotHasKey( Settings::KEEP_OPTION, wp_load_alloptions( true ) );
	}

	public function test_flash_round_trip() {
		$uid = get_current_user_id();
		Settings::flash( 'post', 12, array( 'perfmto_from' => 'x' ) );
		$this->assertNotFalse( get_transient( "perfmto_err_{$uid}_post_12" ) );
		$this->assertSame( array( 'perfmto_from' => 'x' ), Settings::take_flash( 'post', 12 ) );
		$this->assertSame( array(), Settings::take_flash( 'post', 12 ) );
		$this->expectException( InvalidArgumentException::class );
		Settings::flash( 'other', 1, array() );
	}

	public function test_autoload_budget() {
		$v = array_merge(
			Settings::defaults(),
			array(
				'product_text'       => '{days}' . str_repeat( "\u{1F600}", 144 ),
				'cart_label'         => str_repeat( "\u{1F600}", 60 ),
				'cutoff'             => '23:45',
				'default_from'       => 250,
				'default_to'         => 250,
				'default_when'       => 'backorder',
				'saved_at'           => '2027-01-13T10:00:00Z',
				'last_failure_date'  => '2027-01-13',
				'has_category_rules' => true,
				'auto_place_archive' => true,
				'show_order_line'    => true,
			)
		);
		$this->assertLessThan( 1400, strlen( maybe_serialize( $v ) ) + strlen( maybe_serialize( '1' ) ) );
	}
}
