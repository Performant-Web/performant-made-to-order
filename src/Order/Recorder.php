<?php
/**
 * Records the estimate on each order line and on the whole order at checkout (SPEC §8 F5, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Order;

use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\Plugin;
use Performant\MadeToOrder\Wording;
use WC_Order;
use WC_Order_Item_Product;

/**
 * Writes our own item and order meta and at most one private note. Never touches status, stock, price or email.
 */
class Recorder {

	private const KEYS = array( '_perfmto_from_date', '_perfmto_to_date', '_perfmto_days', '_perfmto_source' );

	/**
	 * Hook the two checkouts.
	 */
	public static function register(): void {
		add_action( 'woocommerce_checkout_order_processed', array( self::class, 'on_classic' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'record' ) );
	}

	/**
	 * The classic checkout's hook: ( $order_id, $posted_data, $order ).
	 *
	 * @param mixed $order_id Order id.
	 * @param mixed $posted   Posted data.
	 * @param mixed $order    The order.
	 */
	public static function on_classic( $order_id, $posted = null, $order = null ): void {
		unset( $posted );
		$order = $order instanceof WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( $order instanceof WC_Order ) {
			self::record( $order );
		}
	}

	/**
	 * Record the estimates on a cart-checkout order that is new, draft, pending or failed.
	 *
	 * @param mixed $order The order.
	 */
	public static function record( $order ): void {
		if ( ! $order instanceof WC_Order || ! self::is_cart_checkout( $order ) ) {
			return;
		}

		$now    = Plugin::now();
		$before = array();
		$after  = array();
		$lines  = array();
		foreach ( $order->get_items() as $index => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}
			$key            = (string) ( $item->get_id() ? $item->get_id() : 'n' . $index );
			$before[ $key ] = self::stored( $item );
			$product        = $item->get_product();
			$quantity       = (int) $item->get_quantity();
			$estimate       = $product ? ItemData::estimate( $product, $quantity, $now, true ) : null;
			if ( null === $estimate ) {
				foreach ( self::KEYS as $meta_key ) {
					$item->delete_meta_data( $meta_key );
				}
				continue;
			}
			$values = array(
				'_perfmto_from_date' => $estimate['earliest'],
				'_perfmto_to_date'   => $estimate['latest'],
				'_perfmto_days'      => $estimate['rule']['from'] === $estimate['rule']['to'] ? (string) $estimate['rule']['from'] : $estimate['rule']['from'] . '-' . $estimate['rule']['to'],
				'_perfmto_source'    => (string) $estimate['rule']['source'],
			);
			foreach ( $values as $meta_key => $value ) {
				$item->update_meta_data( $meta_key, $value );
			}
			$after[ $key ] = $values;
			$lines[ $key ] = array( $item, $values );
		}
		$before = array_filter( $before );
		if ( ! $before && '' !== (string) $order->get_meta( '_perfmto_ready_by' ) ) {
			// The lines that carried the estimate are gone; the order's own key still says it had one.
			$before = array( 'order' => array( 'ready_by' => (string) $order->get_meta( '_perfmto_ready_by' ) ) );
		}

		$ready_by = '';
		foreach ( $after as $values ) {
			$ready_by = max( $ready_by, $values['_perfmto_to_date'] );
		}
		if ( '' === $ready_by ) {
			$order->delete_meta_data( '_perfmto_ready_by' );
			$order->delete_meta_data( '_perfmto_computed_at' );
		} else {
			$order->update_meta_data( '_perfmto_ready_by', $ready_by );
			$order->update_meta_data( '_perfmto_computed_at', $now->format( DATE_ATOM ) );
		}

		$order->save();

		ksort( $before );
		ksort( $after );
		if ( $before === $after ) {
			return;
		}
		if ( '' === $ready_by ) {
			$order->add_order_note( 'Made to order: no estimate applies to this order any more.', 0, false );
			return;
		}
		$order->add_order_note( self::note( $now, $lines, $ready_by ), 0, false );
		do_action( 'perfmto_order_estimated', $order, $ready_by );
	}

	/**
	 * Whether this is a cart checkout of an order still being placed.
	 *
	 * @param WC_Order $order The order.
	 */
	private static function is_cart_checkout( WC_Order $order ): bool {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return false;
		}
		return in_array( $order->get_status(), array( 'checkout-draft', 'pending', 'failed' ), true );
	}

	/**
	 * The four stored values of a line, or an empty array when it has no estimate.
	 *
	 * @param WC_Order_Item_Product $item The line.
	 * @return array<string,string>
	 */
	private static function stored( WC_Order_Item_Product $item ): array {
		$values = array();
		foreach ( self::KEYS as $meta_key ) {
			$values[ $meta_key ] = (string) $item->get_meta( $meta_key );
		}
		return '' === $values['_perfmto_from_date'] ? array() : $values;
	}

	/**
	 * The private note's text.
	 *
	 * @param \DateTimeImmutable  $now      The moment.
	 * @param array<string,mixed> $lines    Estimated lines: item and its four values.
	 * @param string              $ready_by The whole order's date.
	 */
	private static function note( \DateTimeImmutable $now, array $lines, string $ready_by ): string {
		$parts = array();
		foreach ( $lines as list( $item, $values ) ) {
			$parts[] = sprintf(
				'%1$s × %2$d: %3$s (%4$s working days, %5$s)',
				$item->get_name(),
				(int) $item->get_quantity(),
				Wording::dates( $values['_perfmto_from_date'], $values['_perfmto_to_date'] ),
				str_replace( '-', '–', $values['_perfmto_days'] ),
				$values['_perfmto_source']
			);
		}
		return sprintf(
			'Made to order estimates shown at checkout, %1$s %2$s %3$s: %4$s. Whole order: ready to ship %5$s (estimate).',
			$now->format( 'Y-m-d' ),
			$now->format( 'H:i' ),
			wp_timezone_string(),
			implode( '; ', $parts ),
			Wording::date( $ready_by )
		);
	}
}
