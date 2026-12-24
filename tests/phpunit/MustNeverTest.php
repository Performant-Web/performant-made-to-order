<?php
/**
 * Must never 2 and 5: the plugin never changes an order's status, stock, backorders or price, and never calls wp_mail() (SPEC §6, §12).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_UnitTestCase;

/**
 * Scans the plugin's PHP tokens for the calls SPEC §6 forbids; comments and strings are ignored.
 */
class MustNeverTest extends WP_UnitTestCase {

	const FORBIDDEN = array( 'set_status', 'update_status', 'wc_update_product_stock', 'set_stock_quantity', 'set_stock_status', 'set_backorders', 'set_price', 'set_regular_price', 'set_sale_price', 'wp_mail' );

	public function test_source_calls_no_forbidden_function() {
		$this->assertSame( array(), $this->calls_in_plugin() );
	}

	public function test_every_source_directory_was_scanned() {
		// A directory with no file read would hide calls in it: the guard that the scan reached every folder. A src/ folder holding only sub-folders has no file of its own, so it is reported here too.
		$root    = dirname( __DIR__, 2 ) . '/src';
		$scanned = array_unique( array_map( 'dirname', $this->plugin_files() ) );
		$dirs    = array( $root );
		$walk    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $walk as $entry ) {
			if ( $entry->isDir() ) {
				$dirs[] = $entry->getPathname();
			}
		}
		$missed = array_values( array_diff( $dirs, $scanned ) );
		$this->assertSame( array(), $missed );
	}

	public function test_scanner_catches_a_call() {
		// PHP 8 reads \wp_mail( and Foo\set_price( as single name tokens, not T_STRING: they must still be caught.
		$code  = "<?php\n\$order->set_status( 'completed' );\nwp_mail( 'a', 'b', 'c' );\n\\wp_mail( 'a' );\nFoo\\set_price( 1 );\n";
		$found = $this->forbidden_calls( $code, 'inline' );
		$this->assertSame( array( 'inline:2 set_status', 'inline:3 wp_mail', 'inline:4 wp_mail', 'inline:5 set_price' ), $found );
	}

	public function test_scanner_ignores_comments_and_strings() {
		$code = "<?php\n// set_status( 'x' )\n\$s = 'wp_mail(';\n";
		$this->assertSame( array(), $this->forbidden_calls( $code, 'inline' ) );
	}

	/**
	 * Every forbidden call found in the plugin's files.
	 *
	 * @return string[] Each as "file:line name", for the failure message.
	 */
	private function calls_in_plugin(): array {
		$root  = dirname( __DIR__, 2 ) . '/';
		$found = array();
		foreach ( $this->plugin_files() as $file ) {
			// A file in this repo, read by a test: not a remote URL.
			$code  = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$found = array_merge( $found, $this->forbidden_calls( $code, str_replace( $root, '', $file ) ) );
		}
		return $found;
	}

	/**
	 * The PHP files this rule covers: everything under src/, uninstall.php and the main plugin file.
	 *
	 * @return string[]
	 */
	private function plugin_files(): array {
		$root     = dirname( __DIR__, 2 );
		$files    = array( $root . '/uninstall.php', $root . '/performant-made-to-order-for-woocommerce.php' );
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/src', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}
		return $files;
	}

	/**
	 * Forbidden calls in one file's source: a T_STRING token with a forbidden name, then "(".
	 *
	 * @param string $code PHP source.
	 * @param string $file Name used in the result.
	 * @return string[] Each as "file:line name".
	 */
	private function forbidden_calls( string $code, string $file ): array {
		$tokens = token_get_all( $code );
		$found  = array();
		foreach ( array_keys( $tokens ) as $i ) {
			if ( $this->is_forbidden_call( $tokens, $i ) ) {
				$found[] = sprintf( '%s:%d %s', $file, $tokens[ $i ][2], $this->called_name( $tokens[ $i ] ) );
			}
		}
		return $found;
	}

	/**
	 * The lower-case function name a name token calls, without any namespace; null for any other token.
	 *
	 * PHP 8 tokenizes \wp_mail and Foo\set_price as one name token each, so the last segment is compared.
	 *
	 * @param array $token One token from token_get_all().
	 * @return string|null
	 */
	private function called_name( array $token ): ?string {
		// The constants exist from PHP 8.0; the defined() check keeps this file loadable on an older PHP.
		$name_types = array( T_STRING );
		foreach ( array( 'T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED' ) as $constant ) {
			if ( defined( $constant ) ) {
				$name_types[] = constant( $constant );
			}
		}
		if ( ! in_array( $token[0], $name_types, true ) ) {
			return null;
		}
		$segments = explode( '\\', $token[1] );
		return strtolower( end( $segments ) );
	}

	/**
	 * Whether token $i is a forbidden function name followed by an opening parenthesis.
	 *
	 * @param array $tokens Output of token_get_all().
	 * @param int   $i      Index of the token to test.
	 * @return bool
	 */
	private function is_forbidden_call( array $tokens, int $i ): bool {
		if ( ! is_array( $tokens[ $i ] ) ) {
			return false;
		}
		$name = $this->called_name( $tokens[ $i ] );
		if ( null === $name || ! in_array( $name, self::FORBIDDEN, true ) ) {
			return false;
		}
		$count = count( $tokens );
		for ( $j = $i + 1; $j < $count; $j++ ) {
			if ( is_array( $tokens[ $j ] ) && T_WHITESPACE === $tokens[ $j ][0] ) {
				continue;
			}
			return '(' === $tokens[ $j ];
		}
		return false;
	}
}
