<?php
/**
 * Shows the recorded estimate on the order screen, the customer's order and WooCommerce's emails (SPEC §8 F6, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Order;

use Performant\MadeToOrder\Plugin;
use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\Wording;
use WC_Order;
use WC_Order_Item;

/**
 * Reads what the Recorder stored and prints it. Works nothing out again, changes nothing, sends nothing.
 */
class Display {

	private const KEYS = array( '_perfmto_from_date', '_perfmto_to_date', '_perfmto_days', '_perfmto_source' );

	public const COLUMN = 'perfmto_ready_by';

	/**
	 * Today's store date, worked out once per request for the orders list.
	 *
	 * @var string|null
	 */
	private static $today = null;

	/**
	 * Hook the order screen and WooCommerce's customer-facing order details and emails.
	 */
	public static function register(): void {
		add_action( 'woocommerce_after_order_itemmeta', array( self::class, 'admin_line' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( self::class, 'hide_keys' ) );
		add_action( 'woocommerce_order_item_meta_end', array( self::class, 'customer_line' ), 10, 4 );
		if ( is_admin() ) {
			self::register_list();
		}
	}

	/**
	 * Hook the orders list column on both order storages (SPEC §15 question 4).
	 */
	public static function register_list(): void {
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( self::class, 'add_column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( self::class, 'order_cell' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( self::class, 'add_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'post_cell' ), 10, 2 );
	}

	/**
	 * Forget today's store date; the next cell works it out again.
	 */
	public static function reset(): void {
		self::$today = null;
	}

	/**
	 * Our column, right after Status, or at the end when the list has no Status column.
	 *
	 * @param mixed $columns The list's columns, key => title.
	 * @return array<string,string>
	 */
	public static function add_column( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		$title   = __( 'Ready to ship (est.)', 'performant-made-to-order-for-woocommerce' );
		$at      = array_search( 'order_status', array_keys( $columns ), true );
		if ( false === $at ) {
			$columns[ self::COLUMN ] = $title;
			return $columns;
		}
		return array_slice( $columns, 0, $at + 1, true ) + array( self::COLUMN => $title ) + array_slice( $columns, $at + 1, null, true );
	}

	/**
	 * A cell on the HPOS orders screen.
	 *
	 * @param mixed $column The column key.
	 * @param mixed $order  The row's order.
	 */
	public static function order_cell( $column, $order = null ): void {
		if ( self::COLUMN === $column && $order instanceof WC_Order ) {
			echo self::cell( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in cell().
		}
	}

	/**
	 * A cell on the legacy (posts) orders screen.
	 *
	 * @param mixed $column  The column key.
	 * @param mixed $post_id The row's order id.
	 */
	public static function post_cell( $column, $post_id = 0 ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$order = wc_get_order( (int) $post_id );
		if ( $order instanceof WC_Order ) {
			echo self::cell( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in cell().
		}
	}

	/**
	 * The cell's HTML: the recorded ready-to-ship date, "Overdue: <date>" in bold, or "—".
	 *
	 * @param WC_Order $order The order.
	 */
	public static function cell( WC_Order $order ): string {
		$ready = (string) $order->get_meta( '_perfmto_ready_by' );
		if ( ! self::is_date( $ready ) ) {
			return '&mdash;';
		}
		if ( null === self::$today ) {
			self::$today = Plugin::now()->format( 'Y-m-d' );
		}
		if ( 'processing' === $order->get_status() && $ready < self::$today ) {
			/* translators: %s: the recorded ready-to-ship date, such as January 22, 2027. */
			$text = sprintf( __( 'Overdue: %s', 'performant-made-to-order-for-woocommerce' ), Wording::date( $ready ) );
			return '<strong>' . esc_html( $text ) . '</strong>';
		}
		return esc_html( Wording::date( $ready ) );
	}

	/**
	 * The recorded dates of a line, in the site's format, or null when it has no valid estimate.
	 *
	 * @param WC_Order_Item $item The order line.
	 */
	public static function line_dates( WC_Order_Item $item ): ?string {
		$from = (string) $item->get_meta( '_perfmto_from_date' );
		$to   = (string) $item->get_meta( '_perfmto_to_date' );
		if ( ! self::is_date( $from ) || ! self::is_date( $to ) || $from > $to ) {
			return null;
		}
		return Wording::dates( $from, $to );
	}

	/**
	 * Under a line on the admin order screen.
	 *
	 * @param mixed $item_id The line's id.
	 * @param mixed $item    The line.
	 */
	public static function admin_line( $item_id, $item = null ): void {
		unset( $item_id );
		$dates = $item instanceof WC_Order_Item ? self::line_dates( $item ) : null;
		if ( null === $dates ) {
			return;
		}
		/* translators: %s: the estimated dates, such as January 20, 2027 – January 22, 2027. */
		$text = sprintf( __( 'Estimated ready to ship (at checkout): %s', 'performant-made-to-order-for-woocommerce' ), $dates );
		echo '<div class="perfmto-estimate">' . esc_html( $text ) . '</div>';
	}

	/**
	 * Keep our raw keys out of the listed item meta.
	 *
	 * @param mixed $hidden The hidden keys.
	 * @return array<int,string>
	 */
	public static function hide_keys( $hidden ): array {
		return array_merge( is_array( $hidden ) ? $hidden : array(), self::KEYS );
	}

	/**
	 * Under a line on the customer's order and in WooCommerce's order emails, only while the owner has switched it on.
	 *
	 * There is deliberately no is_admin() guard. WooCommerce's admin order views fire woocommerce_after_order_itemmeta
	 * (admin_line) and not woocommerce_order_item_meta_end, so the order screen shows one line. A guard here would also
	 * drop the line from emails WooCommerce sends during an admin request, such as an order marked Processing from the
	 * order screen, which SPEC §8 F6 says must carry it while the setting is on.
	 *
	 * @param mixed $item_id    The line's id.
	 * @param mixed $item       The line.
	 * @param mixed $order      The order.
	 * @param mixed $plain_text Whether the email is plain text.
	 */
	public static function customer_line( $item_id, $item = null, $order = null, $plain_text = false ): void {
		unset( $item_id, $order );
		if ( empty( Settings::get()['show_on_orders'] ) || ! $item instanceof WC_Order_Item ) {
			return;
		}
		$dates = self::line_dates( $item );
		if ( null === $dates ) {
			return;
		}
		$text = Wording::cart_label() . ': ' . $dates;
		if ( $plain_text ) {
			echo "\n" . esc_html( $text );
			return;
		}
		echo '<div class="perfmto-estimate">' . esc_html( $text ) . '</div>';
	}

	/**
	 * Whether a value is a real Y-m-d date.
	 *
	 * @param string $value The value.
	 */
	private static function is_date( string $value ): bool {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		return false !== $date && $date->format( 'Y-m-d' ) === $value;
	}
}
