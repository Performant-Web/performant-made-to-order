<?php
/**
 * Calendar: the count of working days to the ready-to-ship dates (SPEC §8 F2, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Pure: no WordPress call inside, so it is tested on its own.
 */
class Calendar {

	const HORIZON = 1830;
	const MAX_DAY = 250;

	/**
	 * The earliest and latest ready-to-ship dates.
	 *
	 * @param DateTimeImmutable     $moment    The moment, in any zone.
	 * @param DateTimeZone          $store     The store's zone.
	 * @param int                   $from      Fewest working days (1 to 250).
	 * @param int                   $to        Most working days (from to 250).
	 * @param array<int,bool>       $weekdays  ISO weekday (1 to 7) => worked.
	 * @param string                $cutoff    '' or HH:MM.
	 * @param callable(string):bool $is_closed Says whether a Y-m-d date is closed.

	 * @throws InvalidArgumentException When a rule is outside 1 to 250.
	 * @return array<string,mixed> ok, day_zero, earliest, latest; or ok false, error, day_zero.
	 */
	public static function estimate( DateTimeImmutable $moment, DateTimeZone $store, int $from, int $to, array $weekdays, string $cutoff, callable $is_closed ): array {
		return self::walk( $moment, $store, $from, $to, $weekdays, $cutoff, $is_closed, 0 )['result'];
	}

	/**
	 * The estimate and the day-by-day list "Check a date" shows.
	 *
	 * @param DateTimeImmutable     $moment    The moment, in any zone.
	 * @param DateTimeZone          $store     The store's zone.
	 * @param int                   $from      Fewest working days.
	 * @param int                   $to        Most working days.
	 * @param array<int,bool>       $weekdays  ISO weekday => worked.
	 * @param string                $cutoff    '' or HH:MM.
	 * @param callable(string):bool $is_closed Closed-date test.
	 * @param int                   $limit     Most entries in the list.

	 * @throws InvalidArgumentException When a rule is outside 1 to 250.
	 * @return array{result:array<string,mixed>,days:array<int,array{date:string,kind:string,count:int}>}
	 */
	public static function days( DateTimeImmutable $moment, DateTimeZone $store, int $from, int $to, array $weekdays, string $cutoff, callable $is_closed, int $limit = 60 ): array {
		return self::walk( $moment, $store, $from, $to, $weekdays, $cutoff, $is_closed, max( 1, $limit ) );
	}

	/**
	 * One walk serves both, so the count and the list cannot disagree.
	 *
	 * @param DateTimeImmutable     $moment    Moment.
	 * @param DateTimeZone          $store     Zone.
	 * @param int                   $from      From.
	 * @param int                   $to        To.
	 * @param array<int,bool>       $weekdays  Weekdays.
	 * @param string                $cutoff    Cut-off.
	 * @param callable(string):bool $is_closed Closed test.
	 * @param int                   $limit     List size; 0 for no list.

	 * @throws InvalidArgumentException When a rule is outside 1 to 250.
	 * @return array{result:array<string,mixed>,days:array<int,array{date:string,kind:string,count:int}>}
	 */
	private static function walk( DateTimeImmutable $moment, DateTimeZone $store, int $from, int $to, array $weekdays, string $cutoff, callable $is_closed, int $limit ): array {
		if ( $from < 1 || $to < $from || $to > self::MAX_DAY ) {
			throw new InvalidArgumentException( 'A rule is 1 to 250 working days, and the end is not before the start.' );
		}
		$local = $moment->setTimezone( $store );
		$date  = $local->setTime( 12, 0 );
		if ( '' !== $cutoff && $local->format( 'H:i' ) >= $cutoff ) {
			$date = $date->modify( '+1 day' );
		}
		$zero     = $date->format( 'Y-m-d' );
		$days     = array();
		$earliest = '';
		$count    = 0;
		if ( $limit > 0 ) {
			$days[] = array(
				'date'  => $zero,
				'kind'  => 'zero',
				'count' => 0,
			);
		}
		for ( $i = 0; $i < self::HORIZON; $i++ ) {
			$date = $date->modify( '+1 day' );
			$ymd  = $date->format( 'Y-m-d' );
			if ( $is_closed( $ymd ) ) {
				$kind = 'closed';
			} elseif ( empty( $weekdays[ (int) $date->format( 'N' ) ] ) ) {
				$kind = 'off';
			} else {
				$kind = 'working';
				++$count;
			}
			if ( $limit > 0 && count( $days ) < $limit ) {
				$days[] = array(
					'date'  => $ymd,
					'kind'  => $kind,
					'count' => 'working' === $kind ? $count : 0,
				);
			}
			if ( 'working' === $kind && $count === $from ) {
				$earliest = $ymd;
			}
			if ( 'working' === $kind && $count === $to ) {
				return array(
					'result' => array(
						'ok'       => true,
						'day_zero' => $zero,
						'earliest' => $earliest,
						'latest'   => $ymd,
					),
					'days'   => $days,
				);
			}
		}
		return array(
			'result' => array(
				'ok'       => false,
				'error'    => 'no_working_day',
				'day_zero' => $zero,
			),
			'days'   => $days,
		);
	}
}
