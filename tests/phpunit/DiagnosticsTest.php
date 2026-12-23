<?php
/**
 * Status diagnostics: the support block and Site Health → Info.
 *
 * @package Performant\MadeToOrder
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.NamingConventions.PrefixAllGlobals -- Test code.

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Status;
use WP_UnitTestCase;

/**
 * Covers Status::diagnostics(), diagnostics_text() and site_health().
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function tear_down() {
		ClosedDates::flush();
		delete_option( 'perfmto_events' );
		parent::tear_down();
	}

	private function now(): \DateTimeImmutable {
		update_option( 'timezone_string', 'America/Toronto' );
		return new \DateTimeImmutable( '2027-02-01 10:00', wp_timezone() );
	}

	public function test_fields_in_order_with_closed_dates_and_events() {
		update_option(
			'perfmto_closed',
			array(
				array( 'from' => '2026-12-24', 'to' => '2027-01-01', 'yearly' => false ),
				array( 'from' => '2026-07-01', 'to' => '', 'yearly' => true ),
			)
		);
		$events = array();
		for ( $i = 1; $i <= 25; $i++ ) {
			$events[] = array( 'time' => sprintf( '2027-01-%02dT10:00:00Z', $i ), 'type' => 'no_working_day', 'store_date' => sprintf( '2027-01-%02d', $i ) );
		}
		update_option( 'perfmto_events', $events, false );

		$fields = Status::diagnostics( $this->now() );

		$this->assertSame( array( 'wordpress', 'php', 'database', 'web_server', 'woocommerce', 'plugin', 'site', 'plugins', 'theme', 'working_days', 'cutoff', 'default', 'product_text', 'cart_label', 'auto_place', 'on_orders', 'keep_data', 'timezone', 'closed', 'rules', 'overdue', 'hpos', 'cart_blocks', 'checkout', 'status', 'events' ), array_keys( $fields ) );
		$this->assertSame( '2; first 2026-07-01 (every year); last 2026-12-24 to 2027-01-01', $fields['closed']['value'] );
		$this->assertSame( 'America/Toronto', $fields['timezone']['value'] );
		$lines = explode( "\n", $fields['events']['value'] );
		$this->assertCount( 20, $lines );
		$this->assertSame( '2027-01-06T10:00:00Z no_working_day 2027-01-06', $lines[0] );
		$this->assertSame( '2027-01-25T10:00:00Z no_working_day 2027-01-25', $lines[19] );
		$this->assertStringNotContainsString( '/wp-', $fields['site']['value'] );
	}

	public function test_text_has_one_line_per_field() {
		$text = Status::diagnostics_text( array( 'a' => array( 'label' => 'A', 'value' => 'x' ), 'b' => array( 'label' => 'B', 'value' => "y\nz" ) ) );
		$this->assertSame( "A: x\nB: y\n  z", $text );
	}

	public function test_site_health_has_the_same_fields() {
		$info = apply_filters( 'debug_information', array() );
		$this->assertArrayHasKey( 'performant-made-to-order', $info );
		$this->assertSame( 'Performant Made to Order', $info['performant-made-to-order']['label'] );
		$this->assertSame( 'WordPress version', $info['performant-made-to-order']['fields']['wordpress']['label'] );
	}
}
