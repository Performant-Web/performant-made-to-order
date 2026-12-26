<?php
/**
 * Test-only page-cache stand-in (SPEC §12): stores the first logged-out response for a product, shop or product-category page and serves
 * that copy to later logged-out requests, as a page cache would. Nothing goes in the database.
 *
 * tests/e2e/utils/lab.ts copies this file into the tests site's wp-content/mu-plugins and removes it, with the
 * stored copies, afterwards. The header X-Lab-Cache says `hit` when a stored copy was served, `miss` when the
 * response was stored.
 *
 * @package Performant\MadeToOrder
 */

add_action(
	'template_redirect',
	static function () {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- test fixture; compared, not used.
		if ( 'GET' !== $method || is_user_logged_in() || ! ( is_singular( 'product' ) || is_post_type_archive( 'product' ) || is_tax( get_object_taxonomies( 'product' ) ) ) ) {
			return;
		}

		$dir  = sys_get_temp_dir() . '/perfmto-lab-page-cache/';
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- test fixture; only hashed.
		$file = $dir . md5( $uri ) . '.html';

		if ( is_readable( $file ) ) {
			header( 'X-Lab-Cache: hit' );
			header( 'Content-Type: text/html; charset=UTF-8' );
			readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- streams the stored copy.
			exit;
		}

		header( 'X-Lab-Cache: miss' );
		ob_start(
			static function ( $html ) use ( $dir, $file ) {
				if ( 200 !== http_response_code() || '' === $html ) {
					return $html;
				}
				if ( ! is_dir( $dir ) ) {
					mkdir( $dir, 0777, true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				}
				file_put_contents( $file, $html ); // phpcs:ignore WordPress.WP.AlternativeFunctions
				return $html;
			}
		);
	},
	0
);
