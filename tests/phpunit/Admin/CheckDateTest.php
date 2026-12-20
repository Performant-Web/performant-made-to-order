<?php
/**
 * Screen: "Check a date" (SPEC §8 F8).
 *
 * @package Performant\MadeToOrder
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals, Generic.Formatting.MultipleStatementAlignment -- Test code.

namespace Performant\MadeToOrder\Tests\Admin;

use Performant\MadeToOrder\Admin\Screen;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Settings;
use WP_UnitTestCase;

/**
 * Covers Admin\Screen::check_result().
 */
class CheckDateTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( Settings::OPTION, array() );
		ClosedDates::save(
			array(
				array( 'from' => '2026-12-24', 'to' => '2027-01-01' ),
				array( 'from' => '2026-07-01', 'to' => '', 'yearly' => '1' ),
			)
		);
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		remove_all_filters( 'perfmto_closed_dates' );
		update_option( 'timezone_string', '' );
		parent::tear_down();
	}

	private function now( string $when = '2027-01-13 10:00' ): \DateTimeImmutable {
		return new \DateTimeImmutable( $when, wp_timezone() );
	}

	private function query( string $date, string $time, string $from, string $to = '' ): array {
		return array(
			'perfmto_check_date' => $date,
			'perfmto_check_time' => $time,
			'perfmto_check_from' => $from,
			'perfmto_check_to'   => $to,
		);
	}

	public function test_the_spec_criterion_over_the_holiday() {
		$r = Screen::check_result( $this->query( '2026-12-21', '10:00', '5' ), $this->now() );

		$this->assertSame( 'Wed Jan 6, 2027', $r['latest'] );
		$this->assertContains( 'Thu Dec 24, 2026: closed', $r['lines'] );
		$this->assertContains( 'Sat Dec 26, 2026: closed', $r['lines'] );
		$this->assertContains( 'Sun Dec 27, 2026: closed', $r['lines'] );
		$this->assertContains( 'Fri Jan 1, 2027: closed', $r['lines'] );
		$this->assertContains( 'Sat Jan 2, 2027: not a working day', $r['lines'] );
		$this->assertContains( 'Sun Jan 3, 2027: not a working day', $r['lines'] );
		$this->assertSame( 'Wed Jan 6, 2027: working day 5', end( $r['lines'] ) );
		$this->assertSame( 'Mon Dec 21, 2026: day zero (not counted)', $r['lines'][0] );
	}

	public function test_defaults_come_from_the_clock_and_the_store_default() {
		$r = Screen::check_result( array(), $this->now() );
		$this->assertFalse( $r['submitted'] );
		$this->assertSame( '2027-01-13', $r['values']['date'] );
		$this->assertSame( '10:00', $r['values']['time'] );
		$this->assertSame( '5', $r['values']['from'] );

		Settings::set( 'default_from', 4 );
		Settings::set( 'default_to', 4 );
		$this->assertSame( '4', Screen::check_result( array(), $this->now() )['values']['from'] );
	}

	public function test_a_long_list_stops_at_sixty_lines_then_an_ellipsis() {
		$r = Screen::check_result( $this->query( '2027-01-13', '10:00', '250' ), $this->now() );
		$this->assertCount( 61, $r['lines'] );
		$this->assertSame( '…', end( $r['lines'] ) );
	}

	public function test_a_bad_date_shows_its_error_and_no_result() {
		$r = Screen::check_result( $this->query( '2027-02-30', '10:00', '5' ), $this->now() );
		$this->assertSame( 'Enter a date as YYYY-MM-DD.', $r['errors']['date'] );
		$this->assertSame( array(), $r['lines'] );
	}

	public function test_a_bad_time_shows_its_error() {
		$r = Screen::check_result( $this->query( '2027-01-13', '25:00', '5' ), $this->now() );
		$this->assertSame( 'Enter a time as HH:MM.', $r['errors']['time'] );
	}

	public function test_a_reversed_rule_shows_the_f1_message() {
		$r = Screen::check_result( $this->query( '2027-01-13', '10:00', '7', '5' ), $this->now() );
		$this->assertSame( 'The second number must be the same as the first or larger.', $r['errors']['rule'] );
		$this->assertSame( array(), $r['lines'] );
	}

	public function test_no_working_day_shows_the_text_and_records_nothing() {
		add_filter( 'perfmto_closed_dates', array( $this, 'close_everything' ) );
		$before = get_option( Settings::OPTION );

		$r = Screen::check_result( $this->query( '2027-01-13', '10:00', '5' ), $this->now() );

		$this->assertStringContainsString( 'no working day within five years', $r['failure'] );
		$this->assertSame( '', Settings::get()['last_failure_date'] );
		$this->assertSame( $before, get_option( Settings::OPTION ) );
	}

	public function close_everything(): array {
		return array(
			array(
				'from'   => '2000-01-01',
				'to'     => '2000-12-31',
				'yearly' => true,
			),
		);
	}
}
