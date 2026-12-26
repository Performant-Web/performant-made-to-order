<?php
/**
 * The estimated ready-to-ship date beside each cart and checkout item (SPEC §8 F4, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Cart;

use DateTimeImmutable;
use Performant\MadeToOrder\Calendar;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Plugin;
use Performant\MadeToOrder\Rules;
use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\Status;
use Performant\MadeToOrder\TermRules;
use Performant\MadeToOrder\Wording;
use WC_Product;

/**
 * Adds one entry per cart item through woocommerce_get_item_data, on the cart, the checkout and the Store API only.
 */
class ItemData {

	/**
	 * This request's moment (SPEC §9 "One clock").
	 *
	 * @var DateTimeImmutable|null
	 */
	private static ?DateTimeImmutable $now = null;

	/**
	 * The closed-date test, built once per request.
	 *
	 * @var callable|null
	 */
	private static $matcher = null;

	/**
	 * Whether this request's cart terms were read together already.
	 *
	 * @var bool
	 */
	private static bool $primed = false;

	/**
	 * This request's estimates, by cart item key and quantity, so the whole-order row reuses them (F10).
	 *
	 * @var array<string,array{rule:array<string,mixed>,day_zero:string,earliest:string,latest:string}|null>
	 */
	private static array $estimates = array();

	/**
	 * Hook the entry.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_get_item_data', array( self::class, 'add' ), 10, 2 );
	}

	/**
	 * Forget the request's moment (tests).
	 */
	public static function reset(): void {
		self::$now       = null;
		self::$matcher   = null;
		self::$primed    = false;
		self::$estimates = array();
	}

	/**
	 * Append our entry for a cart item.
	 *
	 * @param mixed $item_data The entries so far.
	 * @param mixed $cart_item The cart item.
	 * @return mixed
	 */
	public static function add( $item_data, $cart_item ) {
		if ( ! is_array( $item_data ) || ! is_array( $cart_item ) || ! ( $cart_item['data'] ?? null ) instanceof WC_Product || ! self::in_context() ) {
			return $item_data;
		}
		$estimate = self::for_item( $cart_item );
		if ( null === $estimate ) {
			return $item_data;
		}

		$value       = Wording::dates( $estimate['earliest'], $estimate['latest'] );
		$item_data[] = array(
			'key'     => Wording::cart_label(),
			'value'   => $value,
			'display' => $value,
			'raw_key' => 'perfmto_estimate',
		);
		return $item_data;
	}

	/**
	 * The estimate of every cart item that has one, worked out once per request with the items' entries (F10).
	 * Call it only in context (see in_context()): it reads the cart.
	 *
	 * @return array<string,array{rule:array<string,mixed>,day_zero:string,earliest:string,latest:string}> By cart item key.
	 */
	public static function estimates_for_cart(): array {
		$cart = function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart() : array();
		$out  = array();
		foreach ( $cart as $key => $item ) {
			if ( ! is_array( $item ) || ! ( $item['data'] ?? null ) instanceof WC_Product ) {
				continue;
			}
			$item['key'] ??= (string) $key;
			$estimate      = self::for_item( $item );
			if ( null !== $estimate ) {
				$out[ (string) $key ] = $estimate;
			}
		}
		return $out;
	}

	/**
	 * One cart item's estimate, from this request's moment, remembered by its key and quantity.
	 *
	 * @param array<string,mixed> $cart_item The cart item; its data is a WC_Product.
	 * @return array{rule:array<string,mixed>,day_zero:string,earliest:string,latest:string}|null
	 */
	private static function for_item( array $cart_item ): ?array {
		$product  = $cart_item['data'];
		$quantity = (int) ( $cart_item['quantity'] ?? 1 );
		$memo     = isset( $cart_item['key'] ) && is_string( $cart_item['key'] ) ? $cart_item['key'] . ':' . $quantity : null;
		if ( null !== $memo && array_key_exists( $memo, self::$estimates ) ) {
			return self::$estimates[ $memo ];
		}
		self::prime_terms();
		self::$now ??= Plugin::now();
		$estimate    = $product instanceof WC_Product ? self::estimate( $product, $quantity, self::$now, true ) : null;
		if ( null !== $memo ) {
			self::$estimates[ $memo ] = $estimate;
		}
		return $estimate;
	}

	/**
	 * Read the terms of every cart product in one go (F9), once per request.
	 */
	private static function prime_terms(): void {
		if ( self::$primed ) {
			return;
		}
		self::$primed = true;
		$cart         = function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart() : array();
		$ids          = array();
		foreach ( $cart as $item ) {
			$product = is_array( $item ) ? ( $item['data'] ?? null ) : null;
			if ( $product instanceof WC_Product ) {
				$ids[] = $product->get_parent_id() ? $product->get_parent_id() : $product->get_id();
			}
		}
		TermRules::prime( $ids );
	}

	/**
	 * The estimate for a product line, shared with the order and WP-CLI.
	 *
	 * @param WC_Product        $product  The product or variation.
	 * @param int               $quantity The line's quantity.
	 * @param DateTimeImmutable $now      The request's moment.
	 * @param bool              $record   Whether a no_working_day result is recorded.
	 * @return array{rule:array<string,mixed>,day_zero:string,earliest:string,latest:string}|null
	 */
	public static function estimate( WC_Product $product, int $quantity, DateTimeImmutable $now, bool $record ): ?array {
		$rule = Rules::for_product( $product, $quantity );
		if ( null === $rule ) {
			return null;
		}
		self::$matcher ??= ClosedDates::matcher( ClosedDates::entries() );
		$settings        = Settings::get();
		$result          = Calendar::estimate( $now, wp_timezone(), $rule['from'], $rule['to'], $settings['weekdays'], (string) $settings['cutoff'], self::$matcher );
		if ( empty( $result['ok'] ) ) {
			if ( $record && 'no_working_day' === ( $result['error'] ?? '' ) ) {
				Status::record_no_working_day( $now );
			}
			return null;
		}
		return array(
			'rule'     => $rule,
			'day_zero' => (string) ( $result['day_zero'] ?? '' ),
			'earliest' => (string) $result['earliest'],
			'latest'   => (string) $result['latest'],
		);
	}

	/**
	 * Whether this request is the cart, the checkout (and its refresh) or a Store API request.
	 */
	public static function in_context(): bool {
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads the request's action name only.
		if ( isset( $_GET['wc-ajax'] ) && 'update_order_review' === sanitize_key( wp_unslash( $_GET['wc-ajax'] ) ) ) {
			return true;
		}
		$route = isset( $GLOBALS['wp']->query_vars['rest_route'] ) ? (string) $GLOBALS['wp']->query_vars['rest_route'] : '';
		return str_starts_with( $route, '/wc/store/' );
	}
}
