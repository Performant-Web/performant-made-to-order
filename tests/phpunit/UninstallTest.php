<?php
/**
 * Uninstall: SPEC §14's list, with and without "Keep data", one site and a network (SPEC §11).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Cart\ItemData;
use Performant\MadeToOrder\CategoryRules;
use Performant\MadeToOrder\Cli;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Lifecycle;
use Performant\MadeToOrder\Order\Recorder;
use Performant\MadeToOrder\Settings;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- test reads of our rows.

/**
 * Covers Lifecycle::uninstall() and uninstall_site().
 */
class UninstallTest extends \WP_UnitTestCase {

	const SIX = array( 'perfmto_settings', 'perfmto_closed', 'perfmto_category_rules', 'perfmto_events', 'perfmto_db_version', 'perfmto_keep_data' );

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
		ItemData::reset();
		ClosedDates::flush();
		add_filter( 'perfmto_now', array( $this, 'w1' ) );
	}

	public function tear_down() {
		remove_all_filters( 'perfmto_now' );
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->empty_cart();
		}
		ClosedDates::flush();
		ItemData::reset();
		CategoryRules::reset_cache();
		delete_option( 'woocommerce_custom_orders_table_enabled' );
		parent::tear_down();
	}

	/**
	 * W1's moment.
	 */
	public function w1(): \DateTimeImmutable {
		return new \DateTimeImmutable( '2027-01-13 10:00', wp_timezone() );
	}

	/**
	 * Both order stores.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function stores(): array {
		return array(
			'posts' => array( 'no' ),
			'hpos'  => array( 'yes' ),
		);
	}

	/**
	 * The lab fixture, the F5 Oak table order, the last two options and an error transient.
	 *
	 * @param string $hpos The HPOS option value.
	 */
	private function lab( string $hpos ): int {
		if ( 'yes' === $hpos ) {
			$this->real_order_tables();
		}
		update_option( 'woocommerce_custom_orders_table_enabled', $hpos );
		$this->ids = Fixture::create();
		Lifecycle::activate();
		update_option( 'perfmto_events', array( array( 'kind' => 'test' ) ), false );
		Settings::set_keep_data( false );
		set_transient( 'perfmto_err_1_post_5', array( 'from' => 'x' ), 60 );

		wc_load_cart();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $this->ids['oak_table'], 1 );
		$order = wc_create_order( array( 'status' => 'pending' ) );
		$order->add_product( wc_get_product( $this->ids['oak_table'] ), 1 );
		$order->calculate_totals();
		$order->save();
		Recorder::record( $order );
		return $order->get_id();
	}

	/**
	 * The HPOS tables, created as real tables: the test suite makes tables created during a test temporary,
	 * and SHOW TABLES, which uninstall asks, does not list temporary tables.
	 */
	private function real_order_tables(): void {
		global $wpdb;
		$table = $wpdb->prefix . 'wc_orders_meta';
		if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return;
		}
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS {$wpdb->prefix}wc_orders, {$wpdb->prefix}wc_order_addresses, {$wpdb->prefix}wc_order_operational_data, {$wpdb->prefix}wc_orders_meta" );
		wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class )->create_database_tables();
		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );
	}

	/**
	 * Our meta rows in a table, as key => values, or an empty list where the table is missing.
	 *
	 * @param string $table The table, without the prefix.
	 * @return array<int,string>
	 */
	private function meta( string $table ): array {
		global $wpdb;
		$table = $wpdb->prefix . $table;
		$id    = 'wc_orders_meta' === substr( $table, -14 ) ? 'id' : 'meta_id';
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return array();
		}
		return $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT( meta_key, '=', meta_value ) FROM {$table} WHERE meta_key LIKE %s ORDER BY {$id}", $wpdb->esc_like( '_perfmto_' ) . '%' ) );
	}

	/**
	 * Every row of ours: options (raw), the three meta tables, and transients.
	 *
	 * @return array<string,array<int,string>>
	 */
	private function ours(): array {
		global $wpdb;
		return array(
			'options'    => $wpdb->get_col( $wpdb->prepare( "SELECT CONCAT( option_name, '=', option_value ) FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_name", $wpdb->esc_like( 'perfmto_' ) . '%' ) ),
			'postmeta'   => $this->meta( 'postmeta' ),
			'orders'     => $this->meta( 'wc_orders_meta' ),
			'items'      => $this->meta( 'woocommerce_order_itemmeta' ),
			'transients' => $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", '%' . $wpdb->esc_like( 'perfmto_err_' ) . '%' ) ),
		);
	}

	private function notes( int $order_id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_post_ID = %d AND comment_type = 'order_note'", $order_id ) );
	}

	/**
	 * Without "Keep data", nothing of ours is left and the private note stays.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_deletes_everything_without_keep_data( string $hpos ) {
		$order  = $this->lab( $hpos );
		$before = $this->ours();
		$this->assertCount( 6, $before['options'] );
		$this->assertNotEmpty( $before['postmeta'] );
		$this->assertNotEmpty( 'yes' === $hpos ? $before['orders'] : $before['postmeta'] );
		$this->assertCount( 4, $before['items'] );
		$this->assertNotEmpty( $before['transients'] );
		$this->assertSame( 1, $this->notes( $order ) );

		Lifecycle::uninstall();

		$this->assertSame(
			array(
				'options'    => array(),
				'postmeta'   => array(),
				'orders'     => array(),
				'items'      => array(),
				'transients' => array(),
			),
			$this->ours()
		);
		$this->assertSame( 1, $this->notes( $order ) );
		foreach ( self::SIX as $option ) {
			$this->assertFalse( get_option( $option ), $option );
		}
		$this->assertSame( '', get_post_meta( $this->ids['oak_table'], '_perfmto_mode', true ) );
	}

	/**
	 * With "Keep data", only the error transients go.
	 *
	 * @dataProvider stores
	 * @param string $hpos The HPOS option value.
	 */
	public function test_keeps_everything_but_transients_with_keep_data( string $hpos ) {
		$order = $this->lab( $hpos );
		Settings::set_keep_data( true );
		$before = $this->ours();

		Lifecycle::uninstall();

		$after = $this->ours();
		$this->assertSame( array(), $after['transients'] );
		unset( $before['transients'], $after['transients'] );
		$this->assertSame( $before, $after );
		$this->assertCount( 6, $after['options'] );
		$this->assertSame( 1, $this->notes( $order ) );
	}

	/**
	 * 2,500 products are all cleaned, no query deleting more than 1,000 rows.
	 */
	public function test_batches() {
		global $wpdb;
		$posts = array();
		for ( $i = 0; $i < 2500; $i++ ) {
			$posts[] = $wpdb->prepare( '(%s, %s, %s)', 'Batch ' . $i, 'product', 'publish' );
		}
		$wpdb->query( "INSERT INTO {$wpdb->posts} (post_title, post_type, post_status) VALUES " . implode( ', ', $posts ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- each row is prepared.
		$ids  = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_title LIKE 'Batch %' AND post_type = 'product'" );
		$meta = array();
		foreach ( $ids as $id ) {
			$meta[] = $wpdb->prepare( '(%d, %s, %s)', $id, '_perfmto_mode', 'own' );
		}
		$wpdb->query( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES " . implode( ', ', $meta ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- each row is prepared.
		$this->assertSame( 2500, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_perfmto_mode'" ) );

		$deletes = array();
		$count   = static function ( $query ) use ( &$deletes ) {
			if ( 0 === stripos( ltrim( $query ), 'DELETE' ) && false !== stripos( $query, 'postmeta' ) && preg_match( '/IN \((.*)\)/s', $query, $m ) ) {
				$deletes[] = count( explode( ',', $m[1] ) );
			}
			return $query;
		};
		add_filter( 'query', $count );
		Lifecycle::uninstall();
		remove_filter( 'query', $count );

		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_perfmto_mode'" ) );
		$this->assertGreaterThanOrEqual( 3, count( $deletes ) );
		$this->assertLessThanOrEqual( 1000, max( $deletes ) );
		$this->assertSame( 2500, array_sum( $deletes ) );
	}

	/**
	 * With "Keep data", uninstall then activate gives the same estimates as before.
	 */
	public function test_keep_data_round_trip() {
		$this->lab( 'no' );
		Settings::set_keep_data( true );
		$before = $this->estimates();

		Lifecycle::uninstall();
		Settings::set( 'has_category_rules', false );
		CategoryRules::reset_cache();
		Lifecycle::activate();

		$this->assertTrue( Settings::get()['has_category_rules'] );
		$this->assertSame( $before, $this->estimates() );
		$this->assertSame( '10–15', $before['walnut_shelf']['rule'] ?? '' );
		$this->assertStringStartsWith( 'category', $before['walnut_shelf']['source'] ?? '' );
	}

	/**
	 * Each fixture product's rule, source, earliest and latest, by key.
	 *
	 * @return array<string,array<string,string>>
	 */
	private function estimates(): array {
		$out = array();
		foreach ( array( 'oak_table', 'walnut_shelf', 'sofa', 'mug', 'gift_card', 'linen_cushion', 'small', 'large', 'sample' ) as $key ) {
			$result      = Cli::estimate_result( array( $this->ids[ $key ] ), array(), $this->w1() );
			$row         = $result['rows'][0] ?? array();
			$out[ $key ] = array_intersect_key( $row, array_flip( array( 'rule', 'source', 'earliest', 'latest' ) ) ) + array( 'message' => $result['message'] );
		}
		return $out;
	}

	/**
	 * On a network, each site's own "Keep data" decides.
	 */
	public function test_network_each_site_decides() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$first = $this->seed_site();
		$blog  = self::factory()->blog->create();
		switch_to_blog( $blog );
		$second = $this->seed_site();
		Settings::set_keep_data( true );
		$kept = $this->ours();
		restore_current_blog();

		Lifecycle::uninstall();

		$this->assertSame( array(), $this->ours()['options'] );
		$this->assertSame( '', get_post_meta( $first, '_perfmto_mode', true ) );
		switch_to_blog( $blog );
		$this->assertSame( $kept, $this->ours() );
		$this->assertSame( 'own', get_post_meta( $second, '_perfmto_mode', true ) );
		restore_current_blog();
	}

	/**
	 * Settings, a product rule and keep data off, on the current site.
	 */
	private function seed_site(): int {
		Lifecycle::activate();
		Settings::set_keep_data( false );
		$post = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $post, '_perfmto_mode', 'own' );
		return $post;
	}
}
