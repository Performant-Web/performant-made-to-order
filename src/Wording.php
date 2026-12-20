<?php
/**
 * Every shopper-facing string and date the plugin prints as plain text (SPEC §8 F3, F4; §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use DateTimeImmutable;

/**
 * Static text helpers. Registers no hooks; escaping and markup belong to the callers.
 */
class Wording {

	/**
	 * En dash, with no spaces in a range of working days and with spaces between dates (SPEC F3, F4).
	 */
	const DASH = "\u{2013}";

	/**
	 * "1 working day", "5 working days" or "5–7 working days". The plural follows the second number.
	 *
	 * @param int $from The first number.
	 * @param int $to    The second number, the same as the first or larger.
	 */
	public static function days( int $from, int $to ): string {
		$number = $from === $to
			? number_format_i18n( $from )
			: number_format_i18n( $from ) . self::DASH . number_format_i18n( $to );
		/* translators: %s: a number of working days, or a range such as 5–7. */
		return sprintf( _n( '%s working day', '%s working days', $to, 'performant-made-to-order-for-woocommerce' ), $number );
	}

	/**
	 * The product page text with {days} filled in. The "It depends" suffix is added only when the options vary.
	 *
	 * @param int  $from   The first number of working days.
	 * @param int  $to     The second number of working days.
	 * @param bool $varies Whether the price or time depends on an option the shopper chooses.
	 */
	public static function product_sentence( int $from, int $to, bool $varies ): string {
		$sentence = str_replace( '{days}', self::days( $from, $to ), self::product_text() );
		if ( $varies ) {
			$sentence .= __( ' It depends on the option you choose.', 'performant-made-to-order-for-woocommerce' );
		}
		return $sentence;
	}

	/**
	 * The saved product page text, or the translated default when none is saved.
	 */
	public static function product_text(): string {
		$text = (string) Settings::get()['product_text'];
		return '' === $text ? self::default_product_text() : $text;
	}

	/**
	 * The translated default product page text. Shipped default: says "usually".
	 */
	public static function default_product_text(): string {
		/* translators: Keep {days}: it is replaced by the working days, such as 5–7 working days. */
		return __( 'Usually ready to ship in {days}.', 'performant-made-to-order-for-woocommerce' );
	}

	/**
	 * The saved cart label, or the translated default when none is saved.
	 */
	public static function cart_label(): string {
		$label = (string) Settings::get()['cart_label'];
		return '' === $label ? self::default_cart_label() : $label;
	}

	/**
	 * The translated default cart label. Shipped default: says "estimated".
	 */
	public static function default_cart_label(): string {
		return __( 'Estimated ready to ship', 'performant-made-to-order-for-woocommerce' );
	}

	/**
	 * One date in the site's date format, in store time. Noon keeps the day the same at any UTC offset.
	 *
	 * @param string $ymd A date as YYYY-MM-DD, in store time.
	 */
	public static function date( string $ymd ): string {
		$zone = wp_timezone();
		$noon = new DateTimeImmutable( $ymd . ' 12:00', $zone );
		$text = wp_date( self::date_format(), $noon->getTimestamp(), $zone );
		return false === $text ? $ymd : $text;
	}

	/**
	 * One date, or "earliest – latest" when they differ.
	 *
	 * @param string $earliest The first date as YYYY-MM-DD.
	 * @param string $latest   The last date as YYYY-MM-DD, the same as the first or later.
	 */
	public static function dates( string $earliest, string $latest ): string {
		if ( $earliest === $latest ) {
			return self::date( $earliest );
		}
		return self::date( $earliest ) . ' ' . self::DASH . ' ' . self::date( $latest );
	}

	/**
	 * The date format: the site's own, unless the perfmto_date_format filter returns a non-empty string.
	 */
	private static function date_format(): string {
		$site   = (string) get_option( 'date_format' );
		$format = apply_filters( 'perfmto_date_format', $site );
		return is_string( $format ) && '' !== $format ? $format : $site;
	}
}
