<?php
/**
 * Status: the event log and the header.
 *
 * @package Performant\MadeToOrder
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Test code.

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Settings;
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

	public function tear_down() {
		ClosedDates::flush();
		remove_all_filters( 'perfmto_closed_dates' );
		delete_option( 'perfmto_category_rules' );
		parent::tear_down();
	}

	private function now(): \DateTimeImmutable {
		update_option( 'timezone_string', 'America/Toronto' );
		return new \DateTimeImmutable( '2027-02-01 10:00', wp_timezone() );
	}

	private function closed( string $date ): void {
		update_option( 'perfmto_closed', array( array( 'from' => $date, 'to' => '', 'yearly' => false ) ) );
		ClosedDates::flush();
	}

	private function product( string $type, string $mode = 'own' ): void {
		$id = self::factory()->post->create( array( 'post_type' => $type ) );
		update_post_meta( $id, '_perfmto_mode', $mode );
	}

	public function test_grey_with_no_rule() {
		$header = Status::header( $this->now() );
		$this->assertSame( 'grey', $header['colour'] );
		$this->assertStringStartsWith( 'No making times yet.', $header['text'] );
	}

	public function test_no_closed_dates_is_amber_and_far_dates_count() {
		$now = $this->now();
		Settings::set( 'default_from', 5 );
		$this->assertSame( 'No closed dates in the next 12 months: estimates count every working day, holidays included.', Status::header( $now )['text'] );
		$this->closed( '2028-03-12' ); // 405 days ahead.
		$this->assertSame( 'amber', Status::header( $now )['colour'] );
		$this->closed( '2027-11-28' ); // 300 days ahead.
		$this->assertSame( 'green', Status::header( $now )['colour'] );
	}

	public function test_green_counts_and_store_default() {
		$now = $this->now();
		$this->closed( '2027-12-25' );
		Settings::set( 'default_from', 5 );
		Settings::set( 'default_to', 5 );
		$this->product( 'product' );
		$this->product( 'product' );
		$this->product( 'product' );
		$this->product( 'product', 'default' );
		$this->product( 'product_variation' );
		update_option( 'perfmto_category_rules', array( 11 => array( 'from' => 1, 'to' => 1 ), 12 => array( 'from' => 2, 'to' => 2 ) ) );

		$header = Status::header( $now );

		$this->assertSame( 'green', $header['colour'] );
		$this->assertSame( 'Making times are set on 3 products, 1 variation and 2 categories. Store default: 5 working days.', $header['text'] );
	}

	public function test_fixed_offset_time_zone_beats_green() {
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', -5 );
		Settings::set( 'default_from', 5 );
		$header = Status::header( new \DateTimeImmutable( '2027-02-01 10:00', wp_timezone() ) );
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertStringContainsString( '(UTC-05:00)', $header['text'] );
	}

	public function test_red_wins_and_clears_on_save_or_after_24_hours() {
		$now = $this->now();
		Settings::set( 'default_from', 5 );
		Status::record_no_working_day( $now->modify( '-2 hours' ) );
		$this->assertSame( 'red', Status::header( $now )['colour'] );
		$this->assertStringStartsWith( 'An estimate could not be worked out', Status::header( $now )['text'] );

		$this->assertSame( 'red', Status::header( $now->modify( '+21 hours' ) )['colour'] );
		$this->assertNotSame( 'red', Status::header( $now->modify( '+23 hours' ) )['colour'] );
	}

	public function test_red_clears_after_a_save() {
		$now = $this->now();
		Status::record_no_working_day( $now->modify( '-2 hours' ) );
		update_option( Settings::OPTION, array( 'saved_at' => gmdate( 'Y-m-d\TH:i:s\Z', $now->getTimestamp() - 3600 ) ) );
		$this->assertNotSame( 'red', Status::header( $now )['colour'] );
	}
}
