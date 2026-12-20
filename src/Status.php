<?php
/**
 * The failure record (SPEC §8 F2 step 4, §9). The header that reads it comes later.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use DateTimeImmutable;

/**
 * Keeps the small event log in the option `perfmto_events`. Nothing about a shopper is stored (SPEC §6.7).
 */
class Status {

	const OPTION   = 'perfmto_events';
	const KEEP_FOR = 30 * DAY_IN_SECONDS;
	const KEEP_MAX = 1000;

	/**
	 * Record that no working day was found, at most once per store date.
	 *
	 * @param DateTimeImmutable $now The request's moment.
	 */
	public static function record_no_working_day( DateTimeImmutable $now ): void {
		$date = $now->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		if ( Settings::get()['last_failure_date'] === $date ) {
			return;
		}

		$events   = self::events();
		$events[] = array(
			'time'       => $now->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
			'type'       => 'no_working_day',
			'store_date' => $date,
		);
		update_option( self::OPTION, self::trim( $events, $now->getTimestamp() ), false );
		Settings::set( 'last_failure_date', $date );
	}

	/**
	 * The stored events, oldest first.
	 *
	 * @return array<int,array<string,string>>
	 */
	public static function events(): array {
		$events = get_option( self::OPTION, array() );
		return is_array( $events ) ? array_values( $events ) : array();
	}

	/**
	 * Drop entries older than 30 days and keep the newest 1,000.
	 *
	 * @param array<int,array<string,string>> $events The events, oldest first.
	 * @param int                             $now    A Unix timestamp.
	 * @return array<int,array<string,string>>
	 */
	public static function trim( array $events, int $now ): array {
		$events = array_filter(
			$events,
			static function ( $event ) use ( $now ): bool {
				$time = isset( $event['time'] ) ? strtotime( (string) $event['time'] ) : false;
				return false !== $time && $time >= $now - self::KEEP_FOR;
			}
		);
		return array_slice( array_values( $events ), -self::KEEP_MAX );
	}
}
