<?php
/**
 * The lab clock (tests/e2e/fixtures/lab-clock.php): a header or an environment variable sets Plugin::now().
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Plugin;
use WP_UnitTestCase;

/**
 * Covers the lab's mu-plugin fixture.
 */
class LabClockTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		update_option( 'timezone_string', 'America/Toronto' );
		// The fixture adds its filter when required; the spec that copies it does the same.
		require dirname( __DIR__, 2 ) . '/tests/e2e/fixtures/lab-clock.php';
	}

	public function tear_down() {
		unset( $_SERVER['HTTP_X_PERFMTO_LAB_NOW'] );
		remove_all_filters( 'perfmto_now' );
		update_option( 'timezone_string', '' );
		parent::tear_down();
	}

	public function test_header_sets_the_clock_in_store_time() {
		$_SERVER['HTTP_X_PERFMTO_LAB_NOW'] = '2027-01-13 10:00';

		$this->assertSame( '2027-01-13 10:00', Plugin::now()->format( 'Y-m-d H:i' ) );
	}

	public function test_an_offset_is_kept_and_converted_to_store_time_in_daylight_time() {
		$_SERVER['HTTP_X_PERFMTO_LAB_NOW'] = '2027-03-15T18:30:00Z';

		$this->assertSame( '2027-03-15 14:30', Plugin::now()->format( 'Y-m-d H:i' ) );
	}

	public function test_a_value_that_does_not_parse_leaves_the_real_time() {
		$_SERVER['HTTP_X_PERFMTO_LAB_NOW'] = 'nonsense';

		$this->assertLessThanOrEqual( 5, abs( time() - Plugin::now()->getTimestamp() ) );
	}

	public function test_no_header_leaves_the_real_time() {
		$this->assertLessThanOrEqual( 5, abs( time() - Plugin::now()->getTimestamp() ) );
	}
}
