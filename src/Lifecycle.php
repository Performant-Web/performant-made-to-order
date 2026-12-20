<?php
/**
 * Activation, upgrade and the WooCommerce feature declarations.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

/**
 * Sets up what the plugin needs on one site, idempotently (SPEC §14, CORE C12). Creates no table, schedules
 * nothing, makes no request and shows no notice.
 */
final class Lifecycle {

	const DB_VERSION        = 1;
	const DB_VERSION_OPTION = 'perfmto_db_version';

	/**
	 * Hook the declarations. The action fires only when WooCommerce is active, after plugins_loaded.
	 */
	public static function register(): void {
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );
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
	 * Steps from an older database version. v0.1 is the first version, so there are none yet.
	 *
	 * @param int $from The stored version.
	 */
	public static function migrate( int $from ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- No steps yet.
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
}
