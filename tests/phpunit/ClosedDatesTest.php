<?php
/**
 * ClosedDates: checks, save, entries, matcher.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\ClosedDates;
use WP_UnitTestCase;

/**
 * Covers ClosedDates.
 */
class ClosedDatesTest extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_filters( 'perfmto_closed_dates' );
		ClosedDates::flush();
		parent::tear_down();
	}

	private function row( string $from, string $to = '', bool $yearly = false ): array {
		return array(
			'from'   => $from,
			'to'     => $to,
			'yearly' => $yearly,
		);
	}

	public function test_range_lengths() {
		$this->assertIsArray( ClosedDates::check_row( $this->row( '2027-01-01', '2027-12-31' ) ) );
		$this->assertIsArray( ClosedDates::check_row( $this->row( '2028-01-01', '2028-12-31' ) ) );
		$this->assertIsArray( ClosedDates::check_row( $this->row( '2027-01-01', '2028-01-01' ) ) );
		$e = ClosedDates::check_row( $this->row( '2027-01-01', '2028-01-02' ) );
		$this->assertWPError( $e );
		$this->assertSame( 'A closed range can be 366 days at most, counting both ends.', $e->get_error_message() );
	}

	public function test_bad_dates_and_order() {
		foreach ( array( '2027-02-30', '27-01-01', '2027/01/01' ) as $bad ) {
			$e = ClosedDates::check_row( $this->row( $bad ) );
			$this->assertSame( 'Enter a date as YYYY-MM-DD.', $e->get_error_message() );
		}
		$e = ClosedDates::check_row( $this->row( '2027-02-02', '2027-02-01' ) );
		$this->assertSame( 'The end date must be on or after the start date.', $e->get_error_message() );
	}

	public function test_same_to_is_stored_blank() {
		$e = ClosedDates::check_row( $this->row( '2027-02-02', '2027-02-02' ) );
		$this->assertSame( '', $e['to'] );
	}

	public function test_save_caps_skips_blanks_and_sorts() {
		$rows = array( $this->row( '', '' ) );
		for ( $i = 0; $i < 101; $i++ ) {
			$rows[] = $this->row( gmdate( 'Y-m-d', strtotime( '2030-01-01' ) + ( 100 - $i ) * 86400 ) );
		}
		$r = ClosedDates::save( $rows );
		$this->assertCount( 100, $r['saved'] );
		$this->assertCount( 1, $r['failed'] );
		$this->assertSame( 'Up to 100 closed dates.', $r['failed'][0]['error'] );
		$this->assertSame( '2030-01-02', $r['saved'][0]['from'] );
		$this->assertSame( $r['saved'], get_option( ClosedDates::OPTION ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$auto = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", ClosedDates::OPTION ) );
		$this->assertContains( $auto, array( 'off', 'no' ) );
	}

	public function test_mixed_rows_and_past_dates() {
		$r = ClosedDates::save( array( $this->row( '2001-01-01' ), $this->row( 'x' ) ) );
		$this->assertCount( 1, $r['saved'] );
		$this->assertCount( 1, $r['failed'] );
	}

	public function test_matcher() {
		$m = ClosedDates::matcher( array( $this->row( '2026-12-24', '2027-01-01' ), $this->row( '2026-07-01', '', true ) ) );
		$this->assertTrue( $m( '2026-12-26' ) );
		$this->assertTrue( $m( '2027-07-01' ) );
		$this->assertFalse( $m( '2027-12-26' ) );
		$this->assertFalse( $m( '2027-01-02' ) );

		$m = ClosedDates::matcher( array( $this->row( '2024-02-29', '', true ) ) );
		$this->assertTrue( $m( '2028-02-29' ) );
		$this->assertFalse( $m( '2027-03-01' ) );

		$m = ClosedDates::matcher( array( $this->row( '2026-12-24', '2027-01-01', true ) ) );
		$this->assertTrue( $m( '2027-12-31' ) );
		$this->assertTrue( $m( '2028-01-01' ) );
		$this->assertFalse( $m( '2028-01-02' ) );

		$m = ClosedDates::matcher( array( $this->row( '2027-12-24', '2028-02-29', true ) ) );
		$this->assertTrue( $m( '2027-02-28' ) );

		$m = ClosedDates::matcher( array( $this->row( '2027-01-01', '2028-01-01', true ) ) );
		$this->assertTrue( $m( '2027-06-15' ) );
		$this->assertFalse( ClosedDates::matcher( array() )( '2027-06-15' ) );
	}

	public function test_overlaps_both_apply() {
		$m = ClosedDates::matcher( array( $this->row( '2027-03-01', '2027-03-10' ), $this->row( '2027-03-08', '2027-03-20' ) ) );
		$this->assertTrue( $m( '2027-03-05' ) );
		$this->assertTrue( $m( '2027-03-15' ) );
	}

	public function test_filter_adds_valid_only() {
		update_option( ClosedDates::OPTION, array( $this->row( '2027-05-05' ) ), false );
		add_filter(
			'perfmto_closed_dates',
			function ( $e ) {
				$e[] = $this->row( '2027-06-06' );
				$e[] = $this->row( 'nope' );
				return $e;
			}
		);
		ClosedDates::flush();
		$this->assertCount( 2, ClosedDates::entries() );
		$this->assertCount( 1, get_option( ClosedDates::OPTION ) );
	}
}
