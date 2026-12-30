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

	/**
	 * The theme to switch back to after a block-theme test.
	 *
	 * @var string|null
	 */
	private $theme_before = null;

	/**
	 * The get_block_template filter a block-theme test added.
	 *
	 * @var callable|null
	 */
	private $template_filter = null;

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
		remove_all_filters( 'pre_wp_mail' );
		if ( $this->template_filter ) {
			remove_filter( 'get_block_template', $this->template_filter );
		}
		if ( $this->theme_before ) {
			switch_theme( $this->theme_before );
		}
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

	public function test_a_term_rule_alone_is_green_not_grey() {
		$now = $this->now();
		$this->closed( '2027-12-25' );
		update_option(
			'perfmto_category_rules',
			array(
				'tag:7' => array(
					'from' => 1,
					'to'   => 1,
					'when' => 'always',
				),
			)
		);

		$header = Status::header( $now );

		$this->assertSame( 'green', $header['colour'] );
		$this->assertSame( 'Making times are set on 0 products, 0 variations and 0 categories, 1 tag, shipping class, attribute or brand.', $header['text'] );
	}

	public function test_one_brand_rule_is_named_in_the_green_line() {
		$now = $this->now();
		$this->closed( '2027-12-25' );
		update_option(
			'perfmto_category_rules',
			array(
				'brand:7' => array(
					'from' => 1,
					'to'   => 1,
					'when' => 'always',
				),
			)
		);

		$header = Status::header( $now );

		$this->assertSame( 'green', $header['colour'] );
		$this->assertSame( 'Making times are set on 0 products, 0 variations and 0 categories, 1 tag, shipping class, attribute or brand.', $header['text'] );
	}

	public function test_one_tag_and_two_brands_are_three_term_rules_in_the_green_line() {
		$now = $this->now();
		$this->closed( '2027-12-25' );
		$rule = array(
			'from' => 1,
			'to'   => 1,
			'when' => 'always',
		);
		update_option(
			'perfmto_category_rules',
			array(
				'tag:7'   => $rule,
				'brand:8' => $rule,
				'brand:9' => $rule,
			)
		);

		$header = Status::header( $now );

		$this->assertSame( 'Making times are set on 0 products, 0 variations and 0 categories, 3 tags, shipping classes, attributes and brands.', $header['text'] );
	}

	public function test_term_entries_are_not_counted_as_categories() {
		$now = $this->now();
		$this->closed( '2027-12-25' );
		update_option(
			'perfmto_category_rules',
			array(
				11                 => array(
					'from' => 1,
					'to'   => 1,
					'when' => 'always',
				),
				'tag:7'            => array(
					'from' => 1,
					'to'   => 1,
					'when' => 'always',
				),
				'shipping_class:8' => array(
					'from' => 1,
					'to'   => 1,
					'when' => 'always',
				),
				'attribute:9'      => array(
					'from' => 1,
					'to'   => 1,
					'when' => 'always',
				),
			)
		);

		$header = Status::header( $now );

		$this->assertSame( 'Making times are set on 0 products, 0 variations and 1 category, 3 tags, shipping classes, attributes and brands.', $header['text'] );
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

	private function woocommerce_clock(): void {
		if ( ! class_exists( 'WC_Order' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	public function test_overdue_line_counts_orders_in_processing() {
		$this->woocommerce_clock();
		$now = $this->now();
		OverdueTest::use_store( 'yes' );
		OverdueTest::order( 'processing', '2027-01-22', '2027-01-13 10:00' );

		$header = Status::header( $now );
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertSame( '1 order in Processing is past its estimated ready-to-ship date.', $header['text'] );

		OverdueTest::order( 'processing', '2027-01-23', '2027-01-13 10:00' );
		wp_cache_flush(); // The overdue count is cached per request day; a new order must be counted.
		$this->assertSame( '2 orders in Processing are past their estimated ready-to-ship date.', Status::header( $now )['text'] );
	}

	public function test_overdue_beats_the_fixed_offset_time_zone() {
		$this->woocommerce_clock();
		update_option( 'timezone_string', '' );
		update_option( 'gmt_offset', -5 );
		OverdueTest::use_store( 'yes' );
		OverdueTest::order( 'processing', '2027-01-22', '2027-01-13 10:00' );

		$header = Status::header( new \DateTimeImmutable( '2027-02-01 10:00', wp_timezone() ) );
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertSame( '1 order in Processing is past its estimated ready-to-ship date.', $header['text'] );
	}

	/**
	 * Switch to a block theme whose Single Product template has the given content.
	 *
	 * @param string $content The template's block markup.
	 */
	private function use_block_template( string $content ): void {
		$this->theme_before = $this->theme_before ?? get_stylesheet();
		switch_theme( 'twentytwentyfive' );
		if ( $this->template_filter ) {
			remove_filter( 'get_block_template', $this->template_filter );
		}
		$template              = new \WP_Block_Template();
		$template->content     = $content;
		$this->template_filter = static fn() => $template;
		add_filter( 'get_block_template', $this->template_filter );
	}

	public function test_block_theme_without_either_block_is_amber_with_a_link() {
		$this->use_block_template( '<!-- wp:post-title /-->' );

		$header = Status::header( $this->now() );
		$this->assertSame( 'amber', $header['colour'] );
		$this->assertStringStartsWith( 'Your theme uses blocks, so product pages show no making time', $header['text'] );
		$this->assertSame( 'Open the Site Editor', $header['label'] );
		$this->assertStringContainsString( 'site-editor.php?postType=wp_template&postId=twentytwentyfive%2F%2Fsingle-product', $header['link'] );
	}

	public function test_either_block_clears_the_block_theme_line() {
		foreach ( array( '<!-- wp:performant/made-to-order /-->', '<!-- wp:woocommerce/legacy-template {"template":"single-product"} /-->' ) as $content ) {
			$this->use_block_template( $content );
			$header = Status::header( $this->now() );
			$this->assertStringStartsWith( 'No making times yet.', $header['text'], $content );
		}
	}

	public function test_red_clears_after_a_save() {
		$now = $this->now();
		Status::record_no_working_day( $now->modify( '-2 hours' ) );
		update_option( Settings::OPTION, array( 'saved_at' => gmdate( 'Y-m-d\TH:i:s\Z', $now->getTimestamp() - 3600 ) ) );
		$this->assertNotSame( 'red', Status::header( $now )['colour'] );
	}
}
