<?php
/**
 * Wording: working days, the product sentence, the cart label and dates (SPEC §8 F3, F4; §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\Wording;
use WP_UnitTestCase;

/**
 * Covers Wording.
 */
class WordingTest extends WP_UnitTestCase {

	public function test_days_singular_and_plural() {
		$this->assertSame( '1 working day', Wording::days( 1, 1 ) );
		$this->assertSame( '5 working days', Wording::days( 5, 5 ) );
		$this->assertSame( "5\u{2013}7 working days", Wording::days( 5, 7 ) );
	}

	public function test_days_plural_follows_the_second_number() {
		$this->assertSame( "1\u{2013}2 working days", Wording::days( 1, 2 ) );
	}

	public function test_product_sentence_with_default_text() {
		delete_option( Settings::OPTION );
		$this->assertSame(
			"Usually ready to ship in 5\u{2013}7 working days.",
			Wording::product_sentence( 5, 7, false )
		);
		$this->assertSame(
			"Usually ready to ship in 3\u{2013}8 working days. It depends on the option you choose.",
			Wording::product_sentence( 3, 8, true )
		);
	}

	public function test_product_sentence_with_saved_text() {
		update_option( Settings::OPTION, array( 'product_text' => 'Made to order: ships in {days}' ) );
		$this->assertSame(
			"Made to order: ships in 5\u{2013}7 working days",
			Wording::product_sentence( 5, 7, false )
		);
	}

	public function test_empty_saved_product_text_uses_the_default() {
		update_option( Settings::OPTION, array( 'product_text' => '' ) );
		$this->assertSame( Wording::default_product_text(), Wording::product_text() );
	}

	public function test_cart_label_default_and_saved() {
		delete_option( Settings::OPTION );
		$this->assertSame( 'Estimated ready to ship', Wording::cart_label() );
		update_option( Settings::OPTION, array( 'cart_label' => 'Ships by' ) );
		$this->assertSame( 'Ships by', Wording::cart_label() );
	}

	public function test_dates_use_the_site_format_in_store_time() {
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'date_format', 'F j, Y' );
		$this->assertSame( "January 20, 2027 \u{2013} January 22, 2027", Wording::dates( '2027-01-20', '2027-01-22' ) );
		$this->assertSame( 'January 27, 2027', Wording::dates( '2027-01-27', '2027-01-27' ) );
	}

	public function test_noon_keeps_the_date_at_the_extreme_offset() {
		update_option( 'timezone_string', 'Pacific/Kiritimati' );
		update_option( 'date_format', 'F j, Y' );
		$this->assertSame( 'January 20, 2027', Wording::date( '2027-01-20' ) );
	}

	public function test_date_format_filter() {
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'date_format', 'F j, Y' );
		add_filter( 'perfmto_date_format', static fn() => 'Y-m-d' );
		$this->assertSame( '2027-01-20', Wording::date( '2027-01-20' ) );
	}

	public function test_empty_filter_result_falls_back_to_the_site_format() {
		update_option( 'timezone_string', 'America/Toronto' );
		update_option( 'date_format', 'F j, Y' );
		add_filter( 'perfmto_date_format', static fn() => '' );
		$this->assertSame( 'January 20, 2027', Wording::date( '2027-01-20' ) );
	}
}
