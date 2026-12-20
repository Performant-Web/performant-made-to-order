<?php
/**
 * Status: the event log.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Status;
use WP_UnitTestCase;

/**
 * Covers Status.
 */
class StatusTest extends WP_UnitTestCase {

	public function test_old_events_are_dropped_and_the_log_is_capped() {
		$now    = time();
		$events = array( array( 'time' => gmdate( 'Y-m-d\TH:i:s\Z', $now - 31 * DAY_IN_SECONDS ) ) );
		for ( $i = 0; $i < 1005; $i++ ) {
			$events[] = array(
				'time' => gmdate( 'Y-m-d\TH:i:s\Z', $now - 60 ),
				'n'    => (string) $i,
			);
		}

		$kept = Status::trim( $events, $now );

		$this->assertCount( 1000, $kept );
		$this->assertSame( '1004', $kept[999]['n'] );
		$this->assertSame( '5', $kept[0]['n'] );
		$this->assertCount( 0, Status::trim( array( $events[0] ), $now ) );
	}

	public function test_the_option_is_not_autoloaded_and_a_date_is_recorded_once() {
		update_option( 'timezone_string', 'America/Toronto' );
		$now = new \DateTimeImmutable( '2027-01-13 10:00', wp_timezone() );

		Status::record_no_working_day( $now );
		Status::record_no_working_day( $now );

		$events = Status::events();
		$this->assertCount( 1, $events );
		$this->assertSame( 'no_working_day', $events[0]['type'] );
		$this->assertSame( '2027-01-13', $events[0]['store_date'] );
		$this->assertSame( '2027-01-13T15:00:00Z', $events[0]['time'] );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The test reads the autoload column itself.
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Status::OPTION ) );
		$this->assertContains( $autoload, array( 'off', 'no' ) );
	}
}
