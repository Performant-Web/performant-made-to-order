<?php
/**
 * Plugin entry point.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfmto_loaded' );
	}

	/**
	 * The one clock: the moment for this request, in store time (SPEC §8 F2 step 1, §9). Each entry point calls
	 * it once and passes the result on, so one request never sees two moments. The lab sets it with the filter.
	 */
	public static function now(): \DateTimeImmutable {
		$zone = wp_timezone();
		$now  = apply_filters( 'perfmto_now', new \DateTimeImmutable( 'now', $zone ) );

		// A filter that returns anything else is ignored, so a bad callback cannot break the clock.
		if ( ! $now instanceof \DateTimeImmutable ) {
			$now = new \DateTimeImmutable( 'now', $zone );
		}

		return $now->setTimezone( $zone );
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
}
