<?php
/**
 * The HPOS order tables exist as real tables before any test runs, so MySQL can query them twice in one statement.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- checking which tables exist.

/**
 * The test suite turns tables created during a test into temporary ones. MySQL, unlike MariaDB, can't use a temporary
 * table twice in one query or rename it, so the WooCommerce order tables must already be real when a test starts.
 */
class OrderTablesTest extends \WP_UnitTestCase {

	const HPOS_TABLES = array( 'wc_orders', 'wc_order_addresses', 'wc_order_operational_data', 'wc_orders_meta' );

	public function test_hpos_tables_are_real_tables_when_a_test_starts(): void {
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		global $wpdb;
		foreach ( self::HPOS_TABLES as $table ) {
			$name = $wpdb->prefix . $table;
			$this->assertSame(
				$name,
				$wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ),
				"{$name} must be a real table, not a temporary one"
			);
		}
	}
}
