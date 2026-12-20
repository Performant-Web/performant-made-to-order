<?php
/**
 * Plugin::now(): the one clock (SPEC §8 F2 step 1, §9 "One clock").
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Plugin;
use WP_UnitTestCase;

/**
 * Covers Plugin::now().
 */
class PluginNowTest extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		update_option( 'timezone_string', '' );
		parent::tear_down();
	}

	public function test_filtered_moment_is_returned_in_store_time() {
		update_option( 'timezone_string', 'America/Toronto' );
		add_filter(
			'perfmto_now',
			static function () {
				return new \DateTimeImmutable( '2027-01-13T03:30:00Z' );
			}
		);

		$now = Plugin::now();

		$this->assertSame( '2027-01-12 22:30', $now->format( 'Y-m-d H:i' ) );
		$this->assertSame( 'America/Toronto', $now->getTimezone()->getName() );
	}

	public function test_a_value_that_is_not_a_moment_is_ignored() {
		add_filter(
			'perfmto_now',
			static function () {
				return 'not a date';
			}
		);

		$this->assertLessThanOrEqual( 5, abs( time() - Plugin::now()->getTimestamp() ) );
	}

	public function test_without_a_filter_the_time_zone_is_the_store_time_zone() {
		update_option( 'timezone_string', 'America/Toronto' );

		$this->assertSame( wp_timezone_string(), Plugin::now()->getTimezone()->getName() );
		$this->assertSame( 'America/Toronto', Plugin::now()->getTimezone()->getName() );
	}
}
