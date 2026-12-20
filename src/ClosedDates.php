<?php
/**
 * Closed dates: check, store, read and match (SPEC §8 F2, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use WP_Error;

/**
 * Registers no hooks and checks no capability: callers do.
 */
class ClosedDates {

	const OPTION    = 'perfmto_closed';
	const MAX       = 100;
	const MAX_SPAN  = 366;
	const YEAR_DAYS = 365;

	/**
	 * Entries kept for the request.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private static $cache = null;

	/**
	 * Check one posted row.
	 *
	 * @param array<string,mixed> $row Keys from, to, yearly.
	 * @return array{from:string,to:string,yearly:bool}|WP_Error
	 */
	public static function check_row( array $row ) {
		$from   = isset( $row['from'] ) && is_scalar( $row['from'] ) ? trim( (string) $row['from'] ) : '';
		$to     = isset( $row['to'] ) && is_scalar( $row['to'] ) ? trim( (string) $row['to'] ) : '';
		$yearly = ! empty( $row['yearly'] );

		if ( ! self::is_date( $from ) || ( '' !== $to && ! self::is_date( $to ) ) ) {
			return new WP_Error( 'perfmto_closed_date', __( 'Enter a date as YYYY-MM-DD.', 'performant-made-to-order-for-woocommerce' ) );
		}
		if ( '' !== $to && $to < $from ) {
			return new WP_Error( 'perfmto_closed_order', __( 'The end date must be on or after the start date.', 'performant-made-to-order-for-woocommerce' ) );
		}
		if ( '' !== $to && self::span_days( $from, $to ) > self::MAX_SPAN ) {
			return new WP_Error( 'perfmto_closed_span', __( 'A closed range can be 366 days at most, counting both ends.', 'performant-made-to-order-for-woocommerce' ) );
		}
		return array(
			'from'   => $from,
			'to'     => $to === $from ? '' : $to,
			'yearly' => $yearly,
		);
	}

	/**
	 * Save a submitted list: valid rows are stored, failing rows are returned.
	 *
	 * @param array<int,mixed> $rows Posted rows.
	 * @return array{saved:array<int,array<string,mixed>>,failed:array<int,array{row:array<string,mixed>,error:string}>}
	 */
	public static function save( array $rows ): array {
		$saved  = array();
		$failed = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$from = isset( $row['from'] ) && is_scalar( $row['from'] ) ? trim( (string) $row['from'] ) : '';
			$to   = isset( $row['to'] ) && is_scalar( $row['to'] ) ? trim( (string) $row['to'] ) : '';
			if ( '' === $from && '' === $to ) {
				continue;
			}
			$entry = self::check_row( $row );
			if ( is_wp_error( $entry ) ) {
				$failed[] = array(
					'row'   => $row,
					'error' => $entry->get_error_message(),
				);
			} elseif ( count( $saved ) >= self::MAX ) {
				$failed[] = array(
					'row'   => $row,
					'error' => __( 'Up to 100 closed dates.', 'performant-made-to-order-for-woocommerce' ),
				);
			} else {
				$saved[] = $entry;
			}
		}
		usort(
			$saved,
			static function ( array $a, array $b ): int {
				return array( $a['from'], $a['to'], $a['yearly'] ) <=> array( $b['from'], $b['to'], $b['yearly'] );
			}
		);
		update_option( self::OPTION, $saved, false );
		self::flush();
		return array(
			'saved'  => $saved,
			'failed' => $failed,
		);
	}

	/**
	 * The stored list.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function stored(): array {
		$stored = get_option( self::OPTION, array() );
		return is_array( $stored ) ? array_values( $stored ) : array();
	}

	/**
	 * Stored entries plus the filter's valid ones, read once per request.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function entries(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$stored  = self::stored();
		$added   = apply_filters( 'perfmto_closed_dates', $stored );
		$entries = $stored;
		if ( is_array( $added ) ) {
			$entries = array();
			foreach ( $added as $row ) {
				$entry = is_array( $row ) ? self::check_row( $row ) : null;
				if ( is_array( $entry ) ) {
					$entries[] = $entry;
				}
			}
		}
		self::$cache = $entries;
		return $entries;
	}

	/**
	 * Forget the per-request entries.
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * A pure matcher: says whether a Y-m-d date is closed.
	 *
	 * @param array<int,array<string,mixed>> $entries Entries from, to, yearly.
	 * @return Closure(string):bool
	 */
	public static function matcher( array $entries ): Closure {
		return static function ( string $ymd ) use ( $entries ): bool {
			foreach ( $entries as $entry ) {
				if ( self::entry_closes( $entry, $ymd ) ) {
					return true;
				}
			}
			return false;
		};
	}

	/**
	 * Whether one entry closes the date.
	 *
	 * @param array<string,mixed> $entry Entry.
	 * @param string              $ymd   Date.
	 */
	private static function entry_closes( array $entry, string $ymd ): bool {
		$from = (string) ( $entry['from'] ?? '' );
		$to   = (string) ( $entry['to'] ?? '' );
		if ( '' === $to ) {
			$to = $from;
		}
		if ( empty( $entry['yearly'] ) ) {
			return $from <= $ymd && $ymd <= $to;
		}
		$md = substr( $ymd, 5 );
		if ( $to === $from ) {
			return substr( $from, 5 ) === $md;
		}
		if ( self::span_days( $from, $to ) >= self::YEAR_DAYS ) {
			return true;
		}
		$leap  = checkdate( 2, 29, (int) substr( $ymd, 0, 4 ) );
		$start = self::month_day( $from, $leap );
		$end   = self::month_day( $to, $leap );
		if ( $start <= $end ) {
			return $md >= $start && $md <= $end;
		}
		return $md >= $start || $md <= $end;
	}

	/**
	 * Month-day of a date, reading 02-29 as 02-28 in years without it.
	 *
	 * @param string $ymd  Date.
	 * @param bool   $leap Whether the year being tested has 29 February.
	 */
	private static function month_day( string $ymd, bool $leap ): string {
		$md = substr( $ymd, 5 );
		return ( '02-29' === $md && ! $leap ) ? '02-28' : $md;
	}

	/**
	 * Days from one date to another, counting both ends.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 */
	private static function span_days( string $from, string $to ): int {
		$utc = new DateTimeZone( 'UTC' );
		$a   = new DateTimeImmutable( $from, $utc );
		$b   = new DateTimeImmutable( $to, $utc );
		return (int) $a->diff( $b )->days + 1;
	}

	/**
	 * Whether the string is a real Y-m-d date.
	 *
	 * @param string $value Value.
	 */
	private static function is_date( string $value ): bool {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}
}
