<?php
/**
 * Test-only lab clock (SPEC §12): sets Plugin::now() from a request header, or from the PERFMTO_LAB_NOW
 * environment variable in WP-CLI. tests/ never ships (.distignore), so the header does nothing on a real site.
 *
 * tests/e2e/utils/lab.ts copies this file into the tests site's wp-content/mu-plugins and removes it afterwards.
 * A value with an offset (2027-01-13T03:30:00Z) keeps it; without one, it is read in store time.
 *
 * @package Performant\MadeToOrder
 */

add_filter(
	'perfmto_now',
	static function ( $now ) {
		$value = null;
		if ( isset( $_SERVER['HTTP_X_PERFMTO_LAB_NOW'] ) ) {
			$value = (string) $_SERVER['HTTP_X_PERFMTO_LAB_NOW']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- test fixture; the value is only parsed as a date.
		} elseif ( defined( 'WP_CLI' ) && WP_CLI && false !== getenv( 'PERFMTO_LAB_NOW' ) ) {
			$value = (string) getenv( 'PERFMTO_LAB_NOW' );
		}

		if ( null === $value || '' === $value ) {
			return $now;
		}

		try {
			return new DateTimeImmutable( $value, wp_timezone() );
		} catch ( Exception $e ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- the lab's only trace of a bad value.
			error_log( 'perfmto lab clock: cannot read ' . $value );
			return $now;
		}
	},
	10,
	1
);
