<?php
/**
 * WP-CLI commands (SPEC §8 F8, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use DateTimeImmutable;
use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\Front\ProductLine;
use WC_Order;
use WC_Product;

/**
 * Read-only commands. Each *_result() method does the work and returns code, rows and message, so tests need no
 * WP-CLI; the command methods only print. Exit codes: 0 finished, 1 stopped on an error, 2 a value refused.
 */
class Cli {

	const NO_RULE = 'No making time applies.';

	/**
	 * Work out an estimate for a product or variation.
	 *
	 * ## OPTIONS
	 *
	 * <product-id>
	 * : A product or variation ID.
	 *
	 * [--qty=<n>]
	 * : Quantity, 1 or more. Default 1.
	 *
	 * [--at=<datetime>]
	 * : The moment, in store time unless it carries an offset. Default now.
	 *
	 * [--format=<format>]
	 * : table or json. Default table.
	 *
	 * @param array<int,string>   $args  Positional arguments.
	 * @param array<string,mixed> $assoc Named arguments.
	 */
	public function estimate( $args, $assoc ): void {
		$this->run(
			static fn() => self::estimate_result( $args, $assoc, Plugin::now() ),
			(string) ( $assoc['format'] ?? 'table' ),
			array( 'product', 'rule', 'source', 'day_zero', 'earliest', 'latest' )
		);
	}

	/**
	 * List every product, variation and category with its own making time, or switched off.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param array<int,string>   $args  Positional arguments.
	 * @param array<string,mixed> $assoc Named arguments.
	 */
	public function rules( $args, $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI's signature.
		$this->run(
			static fn() => self::rules_result( $assoc ),
			(string) ( $assoc['format'] ?? 'table' ),
			array( 'type', 'id', 'name', 'mode', 'from', 'to', 'applies' )
		);
	}

	/**
	 * List every overdue order, earliest ready-to-ship date first.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param array<int,string>   $args  Positional arguments.
	 * @param array<string,mixed> $assoc Named arguments.
	 */
	public function overdue( $args, $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI's signature.
		$this->run(
			static fn() => self::overdue_result( $assoc, Plugin::now() ),
			(string) ( $assoc['format'] ?? 'table' ),
			array( 'order', 'placed', 'ready_by' )
		);
	}

	/**
	 * The estimate for one product.
	 *
	 * @param array<int,mixed>    $args  Positional arguments: the product id.
	 * @param array<string,mixed> $assoc Named arguments.
	 * @param DateTimeImmutable   $now   The default moment.
	 * @return array{code:int,rows:array<int,array<string,string>>,message:string}
	 */
	public static function estimate_result( array $args, array $assoc, DateTimeImmutable $now ): array {
		Lifecycle::ensure();
		$id      = (int) ( $args[0] ?? 0 );
		$product = $id > 0 ? wc_get_product( $id ) : false;
		if ( ! $product instanceof WC_Product ) {
			return self::result( 2, 'No product with ID ' . ( $args[0] ?? '' ) . '.' );
		}
		$qty = $assoc['qty'] ?? 1;
		if ( ! is_scalar( $qty ) || ! preg_match( '/^\d+$/', (string) $qty ) || (int) $qty < 1 ) {
			return self::result( 2, '--qty must be a whole number of 1 or more.' );
		}
		$format = (string) ( $assoc['format'] ?? 'table' );
		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			return self::result( 2, 'Unknown --format: ' . $format . '.' );
		}
		if ( isset( $assoc['at'] ) ) {
			try {
				$now = new DateTimeImmutable( (string) $assoc['at'], wp_timezone() );
			} catch ( \Exception $e ) {
				return self::result( 2, '--at could not be read as a date and time.' );
			}
		}

		if ( $product->is_type( 'variable' ) ) {
			return self::variable_estimate( $product );
		}
		$rule = Rules::for_product( $product, (int) $qty );
		if ( null === $rule ) {
			return self::result( 0, self::NO_RULE );
		}
		$estimate = ItemData::estimate( $product, (int) $qty, $now, false );
		if ( null === $estimate ) {
			return self::result( 1, 'An estimate could not be worked out: no working day within five years. Check Working days and Closed dates.' );
		}
		return self::result(
			0,
			'',
			array(
				array(
					'product'  => (string) $id,
					'rule'     => self::numbers( $rule['from'], $rule['to'] ),
					'source'   => (string) $rule['source'],
					'day_zero' => $estimate['day_zero'],
					'earliest' => $estimate['earliest'],
					'latest'   => $estimate['latest'],
				),
			)
		);
	}

	/**
	 * Products, variations, then categories with their own or switched-off rule.
	 *
	 * @param array<string,mixed> $assoc Named arguments.
	 * @return array{code:int,rows:array<int,array<string,string>>,message:string}
	 */
	public static function rules_result( array $assoc ): array {
		Lifecycle::ensure();
		$bad = self::bad_format( $assoc, array( 'table', 'json', 'csv' ) );
		if ( null !== $bad ) {
			return $bad;
		}
		$rows = array();
		foreach ( array( 'product', 'variation' ) as $type ) {
			foreach ( self::modes( $type ) as $product ) {
				$mode   = (string) $product->get_meta( '_perfmto_mode' );
				$own    = 'own' === $mode;
				$rows[] = array(
					'type'    => $type,
					'id'      => (string) $product->get_id(),
					'name'    => $product->get_name(),
					'mode'    => $mode,
					'from'    => $own ? (string) $product->get_meta( '_perfmto_from' ) : '',
					'to'      => $own ? (string) $product->get_meta( '_perfmto_to' ) : '',
					'applies' => $own ? (string) $product->get_meta( '_perfmto_when' ) : '',
				);
			}
		}
		foreach ( CategoryRules::entries() as $term_id => $entry ) {
			$term   = get_term( $term_id, 'product_cat' );
			$rows[] = array(
				'type'    => 'category',
				'id'      => (string) $term_id,
				'name'    => $term instanceof \WP_Term ? $term->name : '',
				'mode'    => 'own',
				'from'    => (string) $entry['from'],
				'to'      => (string) $entry['to'],
				'applies' => $entry['when'],
			);
		}
		foreach ( TermRules::entries() as $entry ) {
			$rows[] = array(
				'type'    => $entry['type'],
				'id'      => (string) $entry['id'],
				'name'    => $entry['name'],
				'mode'    => 'own',
				'from'    => (string) $entry['from'],
				'to'      => (string) $entry['to'],
				'applies' => $entry['when'],
			);
		}
		return self::result( 0, '', $rows );
	}

	/**
	 * Every overdue order, in pages of 100.
	 *
	 * @param array<string,mixed> $assoc Named arguments.
	 * @param DateTimeImmutable   $now   The moment.
	 * @return array{code:int,rows:array<int,array<string,string>>,message:string}
	 */
	public static function overdue_result( array $assoc, DateTimeImmutable $now ): array {
		Lifecycle::ensure();
		$bad = self::bad_format( $assoc, array( 'table', 'json', 'csv' ) );
		if ( null !== $bad ) {
			return $bad;
		}
		$today = $now->setTimezone( wp_timezone() )->format( 'Y-m-d' );
		$rows  = array();
		$page  = 1;
		do {
			$orders = Overdue::page( $today, $page++, 100 );
			foreach ( $orders as $order ) {
				$created = $order instanceof WC_Order ? $order->get_date_created() : null;
				$rows[]  = array(
					'order'    => (string) $order->get_order_number(),
					'placed'   => $created ? $created->setTimezone( wp_timezone() )->format( 'Y-m-d' ) : '',
					'ready_by' => (string) $order->get_meta( '_perfmto_ready_by' ),
				);
			}
			$more = count( $orders ) >= 100;
		} while ( $more );
		return self::result( 0, $rows ? '' : 'No overdue orders.', $rows );
	}

	/**
	 * F3's range for a variable product's own id.
	 *
	 * @param WC_Product $product The variable product.
	 * @return array{code:int,rows:array<int,array<string,string>>,message:string}
	 */
	private static function variable_estimate( WC_Product $product ): array {
		$range = ProductLine::variation_range( $product );
		if ( null === $range ) {
			return self::result( 0, self::NO_RULE );
		}
		$row = array(
			'product'  => (string) $product->get_id(),
			'rule'     => self::numbers( $range[0], $range[1] ),
			'source'   => 'variations',
			'day_zero' => '',
			'earliest' => '',
			'latest'   => '',
		);
		return self::result( 0, '', array( $row ) );
	}

	/**
	 * Products or variations whose mode is own or off, by id ascending, read in pages of 100.
	 *
	 * @param string $type product or variation.
	 * @return \Generator<int,WC_Product>
	 */
	private static function modes( string $type ): \Generator {
		$filter = static function ( $query ) {
			$query['meta_query'][] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded: pages of 100; SPEC F8.
				'key'     => '_perfmto_mode',
				'value'   => array( 'own', 'off' ),
				'compare' => 'IN',
			);
			return $query;
		};
		add_filter( 'woocommerce_product_data_store_cpt_get_products_query', $filter );
		try {
			$page = 1;
			do {
				$found = wc_get_products(
					array(
						'type'    => 'variation' === $type ? 'variation' : array_diff( array_keys( wc_get_product_types() ), array( 'variation' ) ),
						'status'  => 'any',
						'limit'   => 100,
						'page'    => $page++,
						'orderby' => 'ID',
						'order'   => 'ASC',
						'return'  => 'objects',
					)
				);
				foreach ( $found as $product ) {
					yield $product;
				}
				$more = count( $found ) >= 100;
			} while ( $more );
		} finally {
			remove_filter( 'woocommerce_product_data_store_cpt_get_products_query', $filter );
		}
	}

	/**
	 * Run a result, print it and exit with its code.
	 *
	 * @param callable          $work   Returns the result.
	 * @param string            $format The requested format.
	 * @param array<int,string> $fields The columns.
	 */
	private function run( callable $work, string $format, array $fields ): void {
		if ( null !== Requirements::woocommerce_unmet( defined( 'WC_VERSION' ) ? WC_VERSION : null ) ) {
			\WP_CLI::error( 'WooCommerce is not active.', 1 );
			return;
		}
		$result = $work();
		if ( 0 !== $result['code'] ) {
			\WP_CLI::error( $result['message'], $result['code'] );
			return;
		}
		if ( $result['rows'] ) {
			\WP_CLI\Utils\format_items( $format, $result['rows'], $fields );
		} elseif ( '' !== $result['message'] ) {
			\WP_CLI::log( $result['message'] );
		}
	}

	/**
	 * A code 2 result for a format we don't offer, or null.
	 *
	 * @param array<string,mixed> $assoc   Named arguments.
	 * @param array<int,string>   $allowed The formats.
	 * @return array{code:int,rows:array<int,array<string,string>>,message:string}|null
	 */
	private static function bad_format( array $assoc, array $allowed ): ?array {
		$format = (string) ( $assoc['format'] ?? 'table' );
		return in_array( $format, $allowed, true ) ? null : self::result( 2, 'Unknown --format: ' . $format . '.' );
	}

	/**
	 * "5–7", or "5" when both are the same.
	 *
	 * @param int $from First number.
	 * @param int $to   Second number.
	 */
	private static function numbers( int $from, int $to ): string {
		return $from === $to ? (string) $from : $from . Wording::DASH . $to;
	}

	/**
	 * Build a result.
	 *
	 * @param int                             $code    Exit code.
	 * @param string                          $message Text for the person.
	 * @param array<int,array<string,string>> $rows    Rows.
	 * @return array{code:int,rows:array<int,array<string,string>>,message:string}
	 */
	private static function result( int $code, string $message, array $rows = array() ): array {
		return array(
			'code'    => $code,
			'rows'    => $rows,
			'message' => $message,
		);
	}
}
