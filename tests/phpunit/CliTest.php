<?php
/**
 * Cli: the work behind the WP-CLI commands (SPEC §8 F8).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\CategoryRules;
use Performant\MadeToOrder\Cli;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Settings;

/**
 * Covers the three *_result() methods.
 */
class CliTest extends \WP_UnitTestCase {

	/**
	 * Fixture ids.
	 *
	 * @var array<string,int>
	 */
	private $ids = array();

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->ids = Fixture::create();
		ItemData::reset();
		ClosedDates::flush();
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_closed_dates' );
		ClosedDates::flush();
		ItemData::reset();
		parent::tear_down();
	}

	private function now(): \DateTimeImmutable {
		return new \DateTimeImmutable( '2027-01-13 10:00', wp_timezone() );
	}

	private function estimate( string $key, array $assoc = array() ): array {
		return Cli::estimate_result( array( (string) $this->ids[ $key ] ), $assoc, $this->now() );
	}

	public function test_oak_table(): void {
		$r = $this->estimate( 'oak_table', array( 'at' => '2027-01-13 10:00' ) );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( '2027-01-20', $r['rows'][0]['earliest'] );
		$this->assertSame( '2027-01-22', $r['rows'][0]['latest'] );
		$this->assertSame( 'product', $r['rows'][0]['source'] );
		$this->assertSame( '2027-01-13', $r['rows'][0]['day_zero'] );
	}

	public function test_refused_values(): void {
		$this->assertSame( 2, $this->estimate( 'oak_table', array( 'qty' => '0' ) )['code'] );
		$this->assertSame( 2, $this->estimate( 'oak_table', array( 'at' => 'not a date' ) )['code'] );
		$this->assertSame( 2, $this->estimate( 'oak_table', array( 'format' => 'xml' ) )['code'] );
		$this->assertSame( 2, Cli::estimate_result( array( '999999' ), array(), $this->now() )['code'] );
		$this->assertSame( 2, Cli::rules_result( array( 'format' => 'xml' ) )['code'] );
		$this->assertSame( 2, Cli::overdue_result( array( 'format' => 'xml' ), $this->now() )['code'] );
	}

	public function test_variable_product_gives_range(): void {
		$r = $this->estimate( 'linen_cushion' );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( "3\u{2013}8", $r['rows'][0]['rule'] );
		$this->assertSame( 'variations', $r['rows'][0]['source'] );
		$this->assertSame( '', $r['rows'][0]['earliest'] );
		$this->assertSame( '', $r['rows'][0]['latest'] );
	}

	public function test_no_rule(): void {
		$r = $this->estimate( 'gift_card' );
		$this->assertSame( 0, $r['code'] );
		$this->assertSame( 'No making time applies.', $r['message'] );
		$this->assertSame( array(), $r['rows'] );
	}

	public function test_no_working_day_records_nothing(): void {
		update_option( 'perfmto_settings', array_merge( Settings::get(), array( 'weekdays' => array_fill( 1, 7, false ) ) ) );
		$events = get_option( 'perfmto_events' );
		$failed = Settings::get()['last_failure_date'];
		$r      = $this->estimate( 'oak_table' );
		$this->assertSame( 1, $r['code'] );
		$this->assertSame( $events, get_option( 'perfmto_events' ) );
		$this->assertSame( $failed, Settings::get()['last_failure_date'] );
	}

	public function test_rules_lists_in_order(): void {
		$r     = Cli::rules_result( array() );
		$pairs = array_map( static fn( $row ) => $row['type'] . ':' . $row['id'] . ':' . $row['mode'], $r['rows'] );
		$this->assertSame(
			array(
				'product:' . $this->ids['oak_table'] . ':own',
				'product:' . $this->ids['mug'] . ':own',
				'product:' . $this->ids['linen_cushion'] . ':own',
				'variation:' . $this->ids['large'] . ':own',
				'variation:' . $this->ids['sample'] . ':off',
				'category:' . $this->ids['furniture'] . ':own',
				'category:' . $this->ids['sale'] . ':own',
			),
			$pairs
		);
		$sample = $r['rows'][4];
		$this->assertSame( array( '', '', '' ), array( $sample['from'], $sample['to'], $sample['applies'] ) );
	}

	public function test_rules_lists_term_rules_after_categories(): void {
		$tag = self::factory()->term->create(
			array(
				'taxonomy' => 'product_tag',
				'name'     => 'Hand made',
			)
		);

		$map = get_option( 'perfmto_category_rules', array() );

		$map[ "tag:{$tag}" ]     = $this->rule( 1, 2, 'always' );
		$map['shipping_class:5'] = $this->rule( 3, 3, 'backorder' );
		$map['attribute:6']      = $this->rule( 4, 5, 'always' );
		update_option( 'perfmto_category_rules', $map );
		CategoryRules::reset_cache();

		$rows = array_slice( Cli::rules_result( array() )['rows'], -3 );

		$this->assertSame( array( 'tag', 'shipping_class', 'attribute' ), array_column( $rows, 'type' ) );
		$this->assertSame( array( (string) $tag, '5', '6' ), array_column( $rows, 'id' ) );
		$this->assertSame( 'Hand made', $rows[0]['name'] );
		$this->assertSame( array( '1', '2', 'always' ), array( $rows[0]['from'], $rows[0]['to'], $rows[0]['applies'] ) );
		$this->assertSame( 'backorder', $rows[1]['applies'] );
	}

	public function test_rules_lists_brand_rules_last_by_term_id(): void {
		$map = get_option( 'perfmto_category_rules', array() );

		$map['brand:12']    = $this->rule( 2, 4, 'always' );
		$map['attribute:6'] = $this->rule( 4, 5, 'always' );
		$map['brand:4']     = $this->rule( 1, 1, 'backorder' );
		update_option( 'perfmto_category_rules', $map );
		CategoryRules::reset_cache();

		$rows = array_slice( Cli::rules_result( array() )['rows'], -3 );

		$this->assertSame( array( 'attribute', 'brand', 'brand' ), array_column( $rows, 'type' ) );
		$this->assertSame( array( '6', '4', '12' ), array_column( $rows, 'id' ) );
		$this->assertSame( 'backorder', $rows[1]['applies'] );
	}

	/**
	 * A stored term rule.
	 *
	 * @param int    $from The working days from.
	 * @param int    $to   The working days to.
	 * @param string $when The applies value.
	 * @return array<string,mixed>
	 */
	private function rule( int $from, int $to, string $when ): array {
		return array(
			'from' => $from,
			'to'   => $to,
			'when' => $when,
		);
	}

	public function test_overdue_reads_two_pages(): void {
		$first = null;
		for ( $i = 0; $i < 150; $i++ ) {
			$ready = gmdate( 'Y-m-d', strtotime( '2027-01-01 +' . ( $i % 10 ) . ' days' ) );
			$id    = OverdueTest::order( 'wc-processing', $ready, '2026-12-01 12:00:00' );
			$first = $first ?? $id;
		}
		$r = Cli::overdue_result( array(), $this->now() );
		$this->assertSame( 0, $r['code'] );
		$this->assertCount( 150, $r['rows'] );
		$this->assertSame( '2027-01-01', $r['rows'][0]['ready_by'] );
		$this->assertSame( '2026-12-01', $r['rows'][0]['placed'] );
		$this->assertSame( 'No overdue orders.', Cli::overdue_result( array(), new \DateTimeImmutable( '2026-01-01', wp_timezone() ) )['message'] );
	}
}
