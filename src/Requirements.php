<?php
/**
 * Minimum PHP and WordPress versions.
 *
 * Loaded before the version check, so it must parse on old PHP: no PHP 8 syntax.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

/**
 * Checks the running PHP and WordPress against the minimums (80% rule, factory DECISIONS.md row 29).
 */
final class Requirements {

	const MIN_PHP = '8.0';
	const MIN_WP  = '6.8';
	const MIN_WC  = '11.2';

	/**
	 * Whether the running versions meet the minimums. No translation calls, so it is safe while plugins load.
	 *
	 * @param string $php_version Running PHP version.
	 * @param string $wp_version  Running WordPress version (pre-release suffixes allowed).
	 * @return bool
	 */
	public static function are_met( $php_version, $wp_version ) {
		return version_compare( $php_version, self::MIN_PHP, '>=' )
			&& version_compare( self::release( $wp_version ), self::MIN_WP, '>=' );
	}

	/**
	 * Unmet requirements as human-readable messages; empty when all are met.
	 *
	 * @param string $php_version Running PHP version.
	 * @param string $wp_version  Running WordPress version (pre-release suffixes allowed).
	 * @return string[]
	 */
	public static function unmet( $php_version, $wp_version ) {
		$unmet = array();
		if ( version_compare( $php_version, self::MIN_PHP, '<' ) ) {
			/* translators: 1: required PHP version, 2: running PHP version. */
			$unmet[] = sprintf( __( 'Performant Made to Order for WooCommerce needs PHP %1$s or newer; this site runs %2$s.', 'performant-made-to-order-for-woocommerce' ), self::MIN_PHP, $php_version );
		}
		if ( version_compare( self::release( $wp_version ), self::MIN_WP, '<' ) ) {
			/* translators: 1: required WordPress version, 2: running WordPress version. */
			$unmet[] = sprintf( __( 'Performant Made to Order for WooCommerce needs WordPress %1$s or newer; this site runs %2$s.', 'performant-made-to-order-for-woocommerce' ), self::MIN_WP, $wp_version );
		}
		return $unmet;
	}

	/**
	 * Why WooCommerce does not meet the minimum, or null when it does (CORE C1).
	 *
	 * @param string|null $wc_version Running WooCommerce version; null when it is not active.
	 * @return string|null
	 */
	public static function woocommerce_unmet( ?string $wc_version ): ?string {
		if ( null === $wc_version ) {
			return __( 'Performant Made to Order for WooCommerce needs WooCommerce to be active.', 'performant-made-to-order-for-woocommerce' );
		}
		if ( version_compare( self::release( $wc_version ), self::MIN_WC, '<' ) ) {
			/* translators: 1: required WooCommerce version, 2: running WooCommerce version. */
			return sprintf( __( 'Performant Made to Order for WooCommerce needs WooCommerce %1$s or newer; this site runs %2$s.', 'performant-made-to-order-for-woocommerce' ), self::MIN_WC, $wc_version );
		}
		return null;
	}

	/**
	 * Show the WooCommerce message on the Plugins screen only.
	 *
	 * @return void
	 */
	public static function render_woocommerce_notice() {
		self::print_woocommerce_notice( defined( 'WC_VERSION' ) ? WC_VERSION : null );
	}

	/**
	 * Print the WooCommerce message for a version, on the Plugins screen only.
	 *
	 * @param string|null $wc_version Running WooCommerce version; null when it is not active.
	 * @return void
	 */
	public static function print_woocommerce_notice( ?string $wc_version ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		$message = self::woocommerce_unmet( $wc_version );
		if ( null !== $message ) {
			printf( '<div class="notice notice-error" data-perfmto-notice><p>%s</p></div>', esc_html( $message ) );
		}
	}

	/**
	 * Show the unmet requirements on the Plugins screen only.
	 *
	 * @return void
	 */
	public static function render_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		foreach ( self::unmet( PHP_VERSION, get_bloginfo( 'version' ) ) as $message ) {
			printf( '<div class="notice notice-error" data-perfmto-notice><p>%s</p></div>', esc_html( $message ) );
		}
	}

	/**
	 * The release number without a pre-release suffix, so 6.8-RC1 counts as 6.8.
	 *
	 * @param string $wp_version WordPress version.
	 * @return string
	 */
	private static function release( $wp_version ) {
		return (string) preg_replace( '/-.*$/', '', $wp_version );
	}
}
