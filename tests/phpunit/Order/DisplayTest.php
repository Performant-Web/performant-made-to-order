<?php
/**
 * Display: the estimate on the order screen, the customer's order and emails (SPEC §8 F6).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Order\Display;
use Performant\MadeToOrder\Order\Recorder;

/**
 * Covers Display on the F5 order: Oak table, W1's moment.
 */
class DisplayTest extends \WP_UnitTestCase {

	private const DATES = 'January 20, 2027 – January 22, 2027';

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
		add_filter( 'perfmto_now', static fn() => new \DateTimeImmutable( '2027-01-13 10:00', wp_timezone() ) );
		wc_load_cart();
		WC()->cart->empty_cart();
		Display::register();
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		remove_action( 'woocommerce_after_order_itemmeta', array( Display::class, 'admin_line' ), 10 );
		remove_filter( 'woocommerce_hidden_order_itemmeta', array( Display::class, 'hide_keys' ) );
		remove_action( 'woocommerce_order_item_meta_end', array( Display::class, 'customer_line' ), 10 );
		remove_all_filters( 'pre_wp_mail' );
		WC()->cart->empty_cart();
		ClosedDates::flush();
		ItemData::reset();
		parent::tear_down();
	}

	private function order(): \WC_Order {
		$order = wc_create_order( array( 'status' => 'pending' ) );
		$order->add_product( wc_get_product( $this->ids['oak_table'] ), 1 );
		WC()->cart->add_to_cart( $this->ids['oak_table'], 1 );
		$order->calculate_totals();
		$order->save();
		Recorder::record( $order );
		return wc_get_order( $order->get_id() );
	}

	private function item( \WC_Order $order ): \WC_Order_Item_Product {
		return array_values( $order->get_items() )[0];
	}

	private function show( bool $on ): void {
		$stored                   = get_option( 'perfmto_settings', array() );
		$stored['show_on_orders'] = $on;
		update_option( 'perfmto_settings', $stored );
	}

	/**
	 * The processing email's body.
	 *
	 * @param \WC_Order $order The order.
	 * @param bool      $plain Plain text, not HTML.
	 */
	private function email( \WC_Order $order, bool $plain ): string {
		$email         = WC()->mailer()->get_emails()['WC_Email_Customer_Processing_Order'];
		$email->object = $order;
		$body          = $plain ? $email->get_content_plain() : $email->get_content_html();
		// The test site's email template may leave the items table to a later hook; WooCommerce's own item
		// template is what fires woocommerce_order_item_meta_end, so include it as the email does.
		return $body . wc_get_email_order_items( $order, array( 'plain_text' => $plain ) );
	}

	public function test_order_screen_line_and_hidden_keys() {
		$order = $this->order();
		$this->assertSame( self::DATES, Display::line_dates( $this->item( $order ) ) );

		ob_start();
		do_action( 'woocommerce_after_order_itemmeta', 1, $this->item( $order ), null );
		$out = ob_get_clean();
		$this->assertStringContainsString( 'Estimated ready to ship (at checkout): ' . self::DATES, $out );

		$hidden = apply_filters( 'woocommerce_hidden_order_itemmeta', array() );
		foreach ( array( '_perfmto_from_date', '_perfmto_to_date', '_perfmto_days', '_perfmto_source' ) as $key ) {
			$this->assertContains( $key, $hidden );
		}
	}

	public function test_line_without_our_meta_prints_nothing() {
		$item = new \WC_Order_Item_Product();
		$this->assertNull( Display::line_dates( $item ) );
		$this->show( true );
		ob_start();
		do_action( 'woocommerce_after_order_itemmeta', 1, $item, null );
		do_action( 'woocommerce_order_item_meta_end', 1, $item, null, false );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_a_reversed_range_is_not_shown() {
		$item = new \WC_Order_Item_Product();
		$item->update_meta_data( '_perfmto_from_date', '2027-01-22' );
		$item->update_meta_data( '_perfmto_to_date', '2027-01-20' );
		$this->assertNull( Display::line_dates( $item ) );
	}

	public function test_email_with_setting_off_is_unchanged() {
		$mails = 0;
		add_filter(
			'pre_wp_mail',
			static function () use ( &$mails ) {
				++$mails;
				return true;
			}
		);
		$order = $this->order();
		$this->show( false );
		foreach ( array( false, true ) as $plain ) {
			$with = $this->email( $order, $plain );
			remove_action( 'woocommerce_order_item_meta_end', array( Display::class, 'customer_line' ), 10 );
			$without = $this->email( $order, $plain );
			add_action( 'woocommerce_order_item_meta_end', array( Display::class, 'customer_line' ), 10, 4 );
			$this->assertStringNotContainsString( 'Estimated ready to ship', $with );
			$this->assertSame( $without, $with );
		}
		$this->assertSame( 0, $mails );
	}

	public function test_email_with_setting_on_shows_the_line() {
		$order = $this->order();
		$this->show( true );
		$this->assertMatchesRegularExpression(
			'/Estimated ready to ship: ' . preg_quote( self::DATES, '/' ) . '/u',
			html_entity_decode( $this->email( $order, false ) )
		);
		$this->assertMatchesRegularExpression(
			'/^Estimated ready to ship: ' . preg_quote( self::DATES, '/' ) . '$/mu',
			html_entity_decode( $this->email( $order, true ) )
		);
	}
}
