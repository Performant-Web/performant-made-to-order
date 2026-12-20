<?php
/**
 * Calendar: worked examples W1 to W15 and edge cases (SPEC §8 F2, §12).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Performant\MadeToOrder\Calendar;
use Performant\MadeToOrder\ClosedDates;
use PHPUnit\Framework\TestCase;

/**
 * Covers Calendar.
 */
class CalendarTest extends TestCase {

	const MON_FRI = array(
		1 => true,
		2 => true,
		3 => true,
		4 => true,
		5 => true,
		6 => false,
		7 => false,
	);

	private function lab_closed( bool $yearly_break = false ): callable {
		return ClosedDates::matcher(
			array(
				array(
					'from'   => '2026-12-24',
					'to'     => '2027-01-01',
					'yearly' => $yearly_break,
				),
				array(
					'from'   => '2026-07-01',
					'to'     => '',
					'yearly' => true,
				),
			)
		);
	}

	private function run_estimate( string $moment, int $from, int $to, array $weekdays = self::MON_FRI, string $cutoff = '', bool $yearly_break = false ): array {
		$zone = new DateTimeZone( 'America/Toronto' );
		return Calendar::estimate( new DateTimeImmutable( $moment ), $zone, $from, $to, $weekdays, $cutoff, $this->lab_closed( $yearly_break ) );
	}

	public function worked_examples(): array {
		$sat    = self::MON_FRI;
		$sat[6] = true;
		return array(
			'W1'  => array( '2027-01-13 10:00 America/Toronto', 5, 5, self::MON_FRI, '', false, '2027-01-20', '2027-01-20' ),
			'W2'  => array( '2027-01-13 15:30 America/Toronto', 5, 5, self::MON_FRI, '14:00', false, '2027-01-21', '2027-01-21' ),
			'W3'  => array( '2027-01-16 09:00 America/Toronto', 5, 5, self::MON_FRI, '', false, '2027-01-22', '2027-01-22' ),
			'W4'  => array( '2026-12-21 10:00 America/Toronto', 5, 5, self::MON_FRI, '', false, '2027-01-06', '2027-01-06' ),
			'W5'  => array( '2027-01-13 03:30 UTC', 5, 5, self::MON_FRI, '', false, '2027-01-19', '2027-01-19' ),
			'W6'  => array( '2027-01-13 03:30 UTC', 5, 5, self::MON_FRI, '14:00', false, '2027-01-20', '2027-01-20' ),
			'W7'  => array( '2027-03-15 18:30 UTC', 3, 3, self::MON_FRI, '14:00', false, '2027-03-19', '2027-03-19' ),
			'W8'  => array( '2027-01-13 10:00 America/Toronto', 5, 7, self::MON_FRI, '', false, '2027-01-20', '2027-01-22' ),
			'W9'  => array( '2027-06-29 10:00 America/Toronto', 2, 2, self::MON_FRI, '', false, '2027-07-02', '2027-07-02' ),
			'W10' => array( '2027-01-14 15:00 America/Toronto', 1, 1, self::MON_FRI, '14:00', false, '2027-01-18', '2027-01-18' ),
			'W11' => array( '2027-01-13 10:00 America/Toronto', 5, 5, $sat, '', false, '2027-01-19', '2027-01-19' ),
			'W12' => array( '2027-01-12 23:50 America/Toronto', 5, 5, self::MON_FRI, '23:45', false, '2027-01-20', '2027-01-20' ),
			'W13' => array( '2027-01-12 23:40 America/Toronto', 5, 5, self::MON_FRI, '23:45', false, '2027-01-19', '2027-01-19' ),
			'W14' => array( '2027-01-13 00:10 America/Toronto', 5, 5, self::MON_FRI, '00:00', false, '2027-01-21', '2027-01-21' ),
			'W15' => array( '2027-12-20 10:00 America/Toronto', 5, 5, self::MON_FRI, '', true, '2028-01-04', '2028-01-04' ),
		);
	}

	/**
	 * One row of W1 to W15.
	 *
	 * @dataProvider worked_examples
	 *
	 * @param string          $moment   Moment.
	 * @param int             $from     From.
	 * @param int             $to       To.
	 * @param array<int,bool> $weekdays Weekdays.
	 * @param string          $cutoff   Cut-off.
	 * @param bool            $yearly   Whether the break repeats.
	 * @param string          $earliest Expected earliest.
	 * @param string          $latest   Expected latest.
	 */
	public function test_worked_examples( string $moment, int $from, int $to, array $weekdays, string $cutoff, bool $yearly, string $earliest, string $latest ) {
		$r = $this->run_estimate( $moment, $from, $to, $weekdays, $cutoff, $yearly );
		$this->assertTrue( $r['ok'] );
		$this->assertSame( $earliest, $r['earliest'] );
		$this->assertSame( $latest, $r['latest'] );
	}

	public function test_without_cutoff_and_at_exactly_the_cutoff() {
		$this->assertSame( '2027-01-15', $this->run_estimate( '2027-01-14 15:00 America/Toronto', 1, 1 )['earliest'] );
		$this->assertSame( '2027-01-20', $this->run_estimate( '2027-01-13 00:10 America/Toronto', 5, 5 )['earliest'] );
		$r = $this->run_estimate( '2027-01-13 14:00 America/Toronto', 1, 1, self::MON_FRI, '14:00' );
		$this->assertSame( '2027-01-14', $r['day_zero'] );
	}

	public function test_no_working_day_past_the_horizon() {
		$entries = array();
		$start   = new DateTimeImmutable( '2027-01-14' );
		for ( $i = 0; $i < 6; $i++ ) {
			$from      = $start->modify( '+' . ( $i * 366 ) . ' days' );
			$entries[] = array(
				'from'   => $from->format( 'Y-m-d' ),
				'to'     => $from->modify( '+365 days' )->format( 'Y-m-d' ),
				'yearly' => false,
			);
		}
		$zone = new DateTimeZone( 'America/Toronto' );
		$r    = Calendar::estimate( new DateTimeImmutable( '2027-01-13 10:00 America/Toronto' ), $zone, 1, 1, self::MON_FRI, '', ClosedDates::matcher( $entries ) );
		$this->assertFalse( $r['ok'] );
		$this->assertSame( 'no_working_day', $r['error'] );

		$this->assertTrue( $this->run_estimate( '2027-01-13 10:00 America/Toronto', 250, 250 )['ok'] );
	}

	public function test_days_list() {
		$zone = new DateTimeZone( 'America/Toronto' );
		$out  = Calendar::days( new DateTimeImmutable( '2026-12-21 10:00 America/Toronto' ), $zone, 5, 5, self::MON_FRI, '', $this->lab_closed() );
		$this->assertSame( '2027-01-06', $out['result']['latest'] );
		$by = array();
		foreach ( $out['days'] as $d ) {
			$by[ $d['date'] ] = $d;
		}
		$this->assertSame( 'zero', $by['2026-12-21']['kind'] );
		foreach ( array( '2026-12-24', '2026-12-25', '2026-12-26', '2026-12-27', '2027-01-01' ) as $ymd ) {
			$this->assertSame( 'closed', $by[ $ymd ]['kind'] );
		}
		$this->assertSame( 'off', $by['2027-01-02']['kind'] );
		$this->assertSame( 'off', $by['2027-01-03']['kind'] );
		$counts = array_values( array_filter( array_column( $out['days'], 'count' ) ) );
		$this->assertSame( array( 1, 2, 3, 4, 5 ), $counts );
		$this->assertSame( '2027-01-06', end( $out['days'] )['date'] );

		$long = Calendar::days( new DateTimeImmutable( '2027-01-13 10:00 America/Toronto' ), $zone, 250, 250, self::MON_FRI, '', $this->lab_closed() );
		$this->assertCount( 60, $long['days'] );
	}

	public function test_bad_rules_throw() {
		foreach ( array( 0, 251 ) as $bad ) {
			try {
				$this->run_estimate( '2027-01-13 10:00 America/Toronto', $bad, $bad );
				$this->fail( 'Expected an exception.' );
			} catch ( InvalidArgumentException $e ) {
				$this->assertInstanceOf( InvalidArgumentException::class, $e );
			}
		}
	}
}
