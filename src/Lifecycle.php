<?php
/**
 * Activation, upgrade, uninstall, the WooCommerce feature declarations and the privacy-policy text.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

/**
 * Sets up what the plugin needs on one site, idempotently (SPEC §14, CORE C12). Creates no table, schedules
 * nothing, makes no request and shows no notice.
 */
final class Lifecycle {

	const DB_VERSION        = 2;
	const DB_VERSION_OPTION = 'perfmto_db_version';

	/** Rows per query on uninstall (SPEC §14). */
	const BATCH = 1000;

	/** Sites per page on a network uninstall (SPEC §11). */
	const SITES_PER_PAGE = 100;

	/** The options SPEC §14 lists. */
	const OPTIONS = array( 'perfmto_settings', 'perfmto_closed', 'perfmto_category_rules', 'perfmto_events', 'perfmto_db_version', 'perfmto_keep_data' );

	/** Product and variation meta, and the posts-store order meta. */
	const POST_META = array( '_perfmto_mode', '_perfmto_from', '_perfmto_to', '_perfmto_when', '_perfmto_ready_by', '_perfmto_computed_at' );

	/** Order meta in the HPOS order meta table. */
	const ORDER_META = array( '_perfmto_ready_by', '_perfmto_computed_at' );

	/** Order line meta. */
	const ITEM_META = array( '_perfmto_from_date', '_perfmto_to_date', '_perfmto_days', '_perfmto_source' );

	/**
	 * Hook the declarations and the privacy text. before_woocommerce_init fires only when WooCommerce is
	 * active; the privacy text does not need WooCommerce.
	 */
	public static function register(): void {
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );
		add_action( 'admin_init', array( self::class, 'privacy_policy' ) );
	}

	/**
	 * Suggest a paragraph for the site's privacy policy under Settings → Privacy (SPEC §13, CORE C13).
	 * No exporter or eraser: the dates on an order name no one.
	 */
	public static function privacy_policy(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = __( 'When an order is placed, this plugin stores on the order the estimated ready-to-ship dates shown at checkout, the number of working days and where that making time came from. It stores nothing else about shoppers, sets no cookies and sends nothing to other sites.', 'performant-made-to-order-for-woocommerce' );
		wp_add_privacy_policy_content( 'Performant Made to Order for WooCommerce', wp_kses_post( wpautop( $text, false ) ) );
	}

	/**
	 * Plugin activation, for the current site only.
	 */
	public static function activate(): void {
		self::ensure();
	}

	/**
	 * Add what is missing and change nothing that is set. Safe to call again.
	 */
	public static function ensure(): void {
		self::ensure_settings();

		$rules = get_option( 'perfmto_category_rules' );
		Settings::set( 'has_category_rules', is_array( $rules ) && array() !== $rules );

		$stored = get_option( self::DB_VERSION_OPTION, null );
		if ( null === $stored || false === $stored ) {
			add_option( self::DB_VERSION_OPTION, (string) self::DB_VERSION, '', true );
		} elseif ( (int) $stored < self::DB_VERSION ) {
			self::migrate( (int) $stored );
			update_option( self::DB_VERSION_OPTION, (string) self::DB_VERSION, true );
		}
	}

	/**
	 * Steps from an older database version. 1 to 2 (v0.2) adds the two switches where missing, off; nothing
	 * else changes. ensure() already adds missing keys, so this step only makes that explicit for the upgrade.
	 *
	 * @param int $from The stored version.
	 */
	public static function migrate( int $from ): void {
		if ( $from < 2 ) {
			self::ensure_settings();
		}
	}

	/**
	 * Uninstall on every site of a network, 100 sites at a time, or on this site (SPEC §11, §14).
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}
		$offset = 0;
		do {
			$ids = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => self::SITES_PER_PAGE,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				self::uninstall_site();
				restore_current_blog();
			}
			$offset += self::SITES_PER_PAGE;
			$full    = count( $ids ) === self::SITES_PER_PAGE;
		} while ( $full );
	}

	/**
	 * Uninstall on the current site: SPEC §14's list, unless the site keeps its data. Error transients go
	 * either way. Order notes are WooCommerce's and are never touched.
	 */
	public static function uninstall_site(): void {
		global $wpdb;
		self::delete_error_transients();
		if ( Settings::keep_data() ) {
			return;
		}
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		self::delete_meta( $wpdb->postmeta, 'meta_id', 'post_id', self::POST_META );
		$orders_meta = $wpdb->prefix . 'wc_orders_meta';
		if ( self::table_exists( $orders_meta ) ) {
			self::delete_meta( $orders_meta, 'id', 'order_id', self::ORDER_META );
		}
		$item_meta = $wpdb->prefix . 'woocommerce_order_itemmeta';
		if ( self::table_exists( $item_meta ) ) {
			self::delete_meta( $item_meta, 'meta_id', 'order_item_id', self::ITEM_META );
		}
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFMTO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFMTO_FILE, true );
		}
	}

	/**
	 * Add the settings option, or only the keys missing from it.
	 */
	private static function ensure_settings(): void {
		$stored = get_option( Settings::OPTION, null );
		if ( ! is_array( $stored ) ) {
			if ( null === $stored || false === $stored ) {
				add_option( Settings::OPTION, Settings::defaults(), '', true );
			}
			return;
		}
		$missing = array_diff_key( Settings::defaults(), $stored );
		if ( array() !== $missing ) {
			update_option( Settings::OPTION, array_merge( $stored, $missing ) );
		}
	}

	/**
	 * Delete rows by meta key, 1,000 per query until none remain, then clear the cache of the objects they
	 * belonged to.
	 *
	 * @param string            $table  The meta table.
	 * @param string            $id     Its row id column.
	 * @param string            $owner  Its object id column.
	 * @param array<int,string> $keys   The meta keys.
	 */
	private static function delete_meta( string $table, string $id, string $owner, array $keys ): void {
		global $wpdb;
		$in = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $in is placeholders only.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT %i AS row_id, %i AS object_id FROM %i WHERE meta_key IN ( {$in} ) ORDER BY %i LIMIT %d", array_merge( array( $id, $owner, $table ), $keys, array( $id, self::BATCH ) ) ), ARRAY_A );
			if ( array() === $rows ) {
				return;
			}
			$row_ids = array_map( 'intval', array_column( $rows, 'row_id' ) );
			$ids_in  = implode( ', ', array_fill( 0, count( $row_ids ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $ids_in is placeholders only.
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE %i IN ( {$ids_in} )", array_merge( array( $table, $id ), $row_ids ) ) );
			self::clean_cache( $table, array_unique( array_map( 'intval', array_column( $rows, 'object_id' ) ) ) );
			$full = count( $rows ) === self::BATCH;
		} while ( $full );
	}

	/**
	 * Clear the object cache of the posts or order lines whose meta was deleted.
	 *
	 * @param string         $table      The meta table.
	 * @param array<int,int> $object_ids The objects.
	 */
	private static function clean_cache( string $table, array $object_ids ): void {
		global $wpdb;
		foreach ( $object_ids as $object_id ) {
			if ( $wpdb->postmeta === $table ) {
				clean_post_cache( $object_id );
			} elseif ( str_ends_with( $table, 'woocommerce_order_itemmeta' ) ) {
				wp_cache_delete( $object_id, 'order_item_meta' );
			}
		}
	}

	/**
	 * Delete the `perfmto_err_*` transients, 1,000 per query.
	 */
	private static function delete_error_transients(): void {
		global $wpdb;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$names = (array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s ORDER BY option_id LIMIT %d",
					$wpdb->esc_like( '_transient_perfmto_err_' ) . '%',
					$wpdb->esc_like( '_transient_timeout_perfmto_err_' ) . '%',
					self::BATCH
				)
			);
			if ( array() === $names ) {
				return;
			}
			$in = implode( ', ', array_fill( 0, count( $names ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- $in is placeholders only.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name IN ( {$in} )", $names ) );
			foreach ( $names as $name ) {
				wp_cache_delete( (string) $name, 'options' );
			}
			$full = count( $names ) === self::BATCH;
		} while ( $full );
	}

	/**
	 * Whether a table exists on this site.
	 *
	 * @param string $table The full table name.
	 */
	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
