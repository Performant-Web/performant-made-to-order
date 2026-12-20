<?php
/**
 * Shows the recorded estimate on the order screen, the customer's order and WooCommerce's emails (SPEC §8 F6, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Order;

use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\Wording;
use WC_Order_Item;

/**
 * Reads what the Recorder stored and prints it. Works nothing out again, changes nothing, sends nothing.
 */
class Display {

	private const KEYS = array( '_perfmto_from_date', '_perfmto_to_date', '_perfmto_days', '_perfmto_source' );

	/**
	 * Hook the order screen and WooCommerce's customer-facing order details and emails.
	 */
	public static function register(): void {
		add_action( 'woocommerce_after_order_itemmeta', array( self::class, 'admin_line' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( self::class, 'hide_keys' ) );
		add_action( 'woocommerce_order_item_meta_end', array( self::class, 'customer_line' ), 10, 4 );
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
