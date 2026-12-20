<?php
/**
 * Shipped strings: no shopper-facing string the plugin ships promises a date (SPEC §6.1, §12 P7).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use FilesystemIterator;
use Performant\MadeToOrder\Wording;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_UnitTestCase;

/**
 * Reads the literal strings of the gettext calls in src/, as a translation template would hold them.
 */
class ShippedStringsTest extends WP_UnitTestCase {

	const FORBIDDEN = '/guarantee|will ship|delivered by|countdown|hours? left|ends in/i';

	const FUNCTIONS = array( '__', '_e', '_x', '_n', 'esc_html__', 'esc_html_e', 'esc_attr__', 'esc_attr_e' );

	public function test_no_shipped_string_promises_a_date() {
		$this->assertSame( array(), $this->forbidden( $this->shipped_strings() ) );
	}

	public function test_scan_catches_a_forbidden_string() {
		$strings   = $this->shipped_strings();
		$strings[] = 'Guaranteed by {date}';
		$this->assertSame( array( 'Guaranteed by {date}' ), $this->forbidden( $strings ) );
	}

	public function test_shipped_defaults_say_usually_or_estimated() {
		$this->assertMatchesRegularExpression( '/usually/i', Wording::default_product_text() );
		$this->assertMatchesRegularExpression( '/estimated/i', Wording::default_cart_label() );
	}

	/**
	 * The strings that break the rule.
	 *
	 * @param string[] $strings Strings to check.
	 * @return string[] The ones that match FORBIDDEN.
	 */
	private function forbidden( array $strings ): array {
		return array_values( array_filter( $strings, static fn( string $s ): bool => 1 === preg_match( self::FORBIDDEN, $s ) ) );
	}

	/**
	 * Every literal argument of the gettext calls in src/.
	 *
	 * @return string[]
	 */
	private function shipped_strings(): array {
		$strings  = array();
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__, 2 ) . '/src', FilesystemIterator::SKIP_DOTS ) );
		foreach ( $iterator as $file ) {
			if ( 'php' === $file->getExtension() ) {
				// A file in this repo, read by a test: not a remote URL.
				$code    = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$strings = array_merge( $strings, $this->literals( $code ) );
			}
		}
		return $strings;
	}

	/**
	 * The first two string literals of each gettext call in one file: the text, and `_n`'s plural.
	 *
	 * @param string $code PHP source.
	 * @return string[]
	 */
	private function literals( string $code ): array {
		$tokens = token_get_all( $code );
		$found  = array();
		$count  = count( $tokens );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( ! is_array( $tokens[ $i ] ) || T_STRING !== $tokens[ $i ][0] || ! in_array( $tokens[ $i ][1], self::FUNCTIONS, true ) ) {
				continue;
			}
			$args  = $this->call_literals( $tokens, $i + 1 );
			$found = array_merge( $found, array_slice( $args, 0, 2 ) );
		}
		return $found;
	}

	/**
	 * The string literals directly inside the call whose `(` is at or after $start.
	 *
	 * @param array<int,mixed> $tokens Tokens.
	 * @param int              $start  Index after the function name.
	 * @return string[]
	 */
	private function call_literals( array $tokens, int $start ): array {
		$count = count( $tokens );
		$depth = 0;
		$args  = array();
		for ( $i = $start; $i < $count; $i++ ) {
			$token = $tokens[ $i ];
			if ( '(' === $token ) {
				++$depth;
			} elseif ( ')' === $token ) {
				if ( --$depth <= 0 ) {
					break;
				}
			} elseif ( 1 === $depth && is_array( $token ) && T_CONSTANT_ENCAPSED_STRING === $token[0] ) {
				$args[] = substr( $token[1], 1, -1 );
			}
		}
		return $args;
	}
}
