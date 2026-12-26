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
		wp_cache_add_non_persistent_groups( 'perfmto_request' );

		Lifecycle::register();

		// SPEC §11: the block and shortcode stay registered without WooCommerce and print nothing.
		Front\Embed::register();

		// SPEC §8 F8: registered before the requirement check, so every subcommand can say WooCommerce is missing.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-mto', Cli::class );
		}

		$unmet = Requirements::woocommerce_unmet( defined( 'WC_VERSION' ) ? WC_VERSION : null );
		if ( null !== $unmet ) {
			// SPEC §11: say so on the Plugins screen and register nothing else.
			add_action( 'admin_notices', array( Requirements::class, 'render_woocommerce_notice' ) );
			return;
		}

		if ( is_admin() ) {
			Admin\ProductFields::register();
			Admin\Screen::register();
			Admin\QuickEdit::register();
		}

		// Site Health builds its Info tab in the admin and over REST, where is_admin() is not a reliable test.
		add_filter( 'debug_information', array( Status::class, 'site_health' ) );
		CategoryRules::register();
		TermRules::register();
		Cart\ItemData::register();
		Cart\OrderLine::register();
		Order\Recorder::register();
		Order\Display::register();

		if ( ! is_admin() ) {
			Front\ProductLine::register();
			Front\ArchiveLine::register();
		}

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
}
