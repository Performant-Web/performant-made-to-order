<?php
/**
 * PHPUnit bootstrap: loads the WordPress test suite (wp-env tests-cli sets WP_TESTS_DIR) and the plugin.
 *
 * @package Performant\MadeToOrder
 */

$perfmto_tests_dir = getenv( 'WP_TESTS_DIR' );
if ( ! $perfmto_tests_dir ) {
	$perfmto_tests_dir = '/wordpress-phpunit';
}

if ( ! file_exists( $perfmto_tests_dir . '/includes/functions.php' ) ) {
	fwrite( STDERR, "WordPress test suite not found in {$perfmto_tests_dir}. Run the tests inside wp-env (see CLAUDE.md).\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

// The WordPress test suite reads this exact name.
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound

require_once $perfmto_tests_dir . '/includes/functions.php';

// WooCommerce, when the site has it (bin/dev up with WOOCOMMERCE=on); its tests skip without it.
$perfmto_woocommerce = dirname( __DIR__, 3 ) . '/woocommerce/woocommerce.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $perfmto_woocommerce ) {
		if ( file_exists( $perfmto_woocommerce ) ) {
			require $perfmto_woocommerce;
		}
		require dirname( __DIR__, 2 ) . '/performant-made-to-order-for-woocommerce.php';
	}
);

// WooCommerce's tables in the test database, as its own test suite creates them.
tests_add_filter(
	'setup_theme',
	static function () {
		if ( class_exists( 'WC_Install' ) ) {
			WC_Install::install();
			// The HPOS tables must be real before any test starts: a table a test creates is made temporary, and MySQL
			// can't query a temporary table twice in one statement (the overdue list's join) or rename it.
			$perfmto_orders = wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class );
			if ( ! $perfmto_orders->check_orders_table_exists() ) {
				$perfmto_orders->create_database_tables();
			}
			// Headers are already sent in a test run: no session cookie at logout.
			add_filter( 'woocommerce_set_cookie_enabled', '__return_false' );
		}
	}
);

require $perfmto_tests_dir . '/includes/bootstrap.php';

// get_plugin_data() for the header tests.
require_once ABSPATH . 'wp-admin/includes/plugin.php';

// The lab's product fixture, read by every test that needs products.
require_once dirname( __DIR__ ) . '/fixtures/made-to-order/Fixture.php';
require_once dirname( __DIR__ ) . '/fixtures/made-to-order/LargeFixture.php';
