<?php
/**
 * Overdue: the query for Processing orders past their ready-to-ship date, and their list (SPEC §8 F7, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use Automattic\WooCommerce\Utilities\OrderUtil;
use WC_Order;

/**
 * Asks WooCommerce for the overdue orders, earliest ready-to-ship date first. Read only: changes no order.
 */
final class Overdue {

	/** How many the screen lists (SPEC §6 Must never 8). */
	public const LIMIT = 20;

	/** The meta_query clause name, used to order by its value on both order stores. */
	private const CLAUSE = 'perfmto_ready';

	/**
	 * The first overdue orders and how many there are in all.
	 *
	 * @param string $today Today's store date as YYYY-MM-DD.
	 * @param int    $limit How many to return, at most 20.
	 * @return array{orders: WC_Order[], total: int}
	 */
	public static function find( string $today, int $limit = self::LIMIT ): array {
		$limit  = max( 1, min( self::LIMIT, $limit ) );
		$result = self::query( self::args( $today, $limit, 1 ) + array( 'paginate' => true ) );
		if ( ! is_object( $result ) || ! isset( $result->orders, $result->total ) ) {
			return array(
				'orders' => array(),
				'total'  => 0,
			);
		}
		return array(
			'orders' => self::sort( (array) $result->orders, $limit ),
			'total'  => (int) $result->total,
		);
	}

	/**
	 * One page of overdue orders in the same order, for WP-CLI.
	 *
	 * @param string $today    Today's store date as YYYY-MM-DD.
	 * @param int    $page     The page, from 1.
	 * @param int    $per_page How many on a page, 1 to 100.
	 * @return WC_Order[]
	 */
	public static function page( string $today, int $page, int $per_page = 100 ): array {
		$per_page = max( 1, min( 100, $per_page ) );
		$orders   = self::query( self::args( $today, $per_page, max( 1, $page ) ) );
		return self::sort( is_array( $orders ) ? $orders : array(), $per_page );
	}

	/**
	 * The buyer as WooCommerce's orders list shows them: billing name, else billing company, else "Guest".
	 *
	 * @param WC_Order $order The order.
	 */
	public static function customer( WC_Order $order ): string {
		$name = trim( (string) $order->get_formatted_billing_full_name() );
		if ( '' === $name ) {
			$name = trim( (string) $order->get_billing_company() );
		}
		return '' !== $name ? $name : __( 'Guest', 'performant-made-to-order-for-woocommerce' );
	}

	/**
	 * Orders sorted by ready-to-ship date, then order date, then id; the first $limit of them.
	 *
	 * WooCommerce already returns them in this order on both stores; sorting again keeps ties within one second
	 * stable, and is the PHP sort SPEC F7 names should a store stop ordering by meta value.
	 *
	 * @param array<int,mixed> $orders The orders.
	 * @param int              $limit  How many to keep.
	 * @return WC_Order[]
	 */
	public static function sort( array $orders, int $limit ): array {
		$keyed = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof WC_Order ) {
				$created = $order->get_date_created();
				$keyed[] = array( (string) $order->get_meta( '_perfmto_ready_by' ), $created ? $created->getTimestamp() : 0, $order->get_id(), $order );
			}
		}
		usort( $keyed, static fn( $a, $b ) => array( $a[0], $a[1], $a[2] ) <=> array( $b[0], $b[1], $b[2] ) );
		return array_slice( array_column( $keyed, 3 ), 0, $limit );
	}

	/**
	 * Run the query. HPOS reads meta_query and orders by its named clause itself; the posts store does not accept
	 * meta_query in wc_get_orders() (WooCommerce 9.2+ flags it), so there our clause goes straight to its WP_Query
	 * through WooCommerce's filter for that, only for this one call (SPEC §15 question 4).
	 *
	 * @param array<string,mixed> $args The wc_get_orders() arguments.
	 * @return mixed
	 */
	private static function query( array $args ) {
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return wc_get_orders( $args );
		}
		$clause = array(
			'meta_query' => $args['meta_query'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by limit; SPEC F7.
			'orderby'    => $args['orderby'],
		);
		unset( $args['meta_query'], $args['orderby'] );
		$filter = static fn( $wp_args ) => array_merge( is_array( $wp_args ) ? $wp_args : array(), $clause );
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $filter );
		try {
			return wc_get_orders( $args );
		} finally {
			remove_filter( 'woocommerce_order_data_store_cpt_get_orders_query', $filter );
		}
	}

	/**
	 * The query: Processing, ready-by before today (a string comparison of Y-m-d values), earliest ready-by first.
	 *
	 * @param string $today Today's store date.
	 * @param int    $limit How many.
	 * @param int    $page  Which page.
	 * @return array<string,mixed>
	 */
	private static function args( string $today, int $limit, int $page ): array {
		return array(
			'status'     => array( 'wc-processing' ),
			'type'       => 'shop_order',
			'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by limit; SPEC F7.
				self::CLAUSE => array(
					'key'     => '_perfmto_ready_by',
					'value'   => $today,
					'compare' => '<',
					'type'    => 'CHAR',
				),
			),
			'orderby'    => array(
				self::CLAUSE => 'ASC',
				'date'       => 'ASC',
				'ID'         => 'ASC',
			),
			'limit'      => $limit,
			'paged'      => $page,
		);
	}
}
