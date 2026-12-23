<?php
/**
 * Test-only mail capture (SPEC §12 "the made-to-order lab captures every wp_mail() call").
 * tests/ never ships (.distignore).
 *
 * tests/e2e/org/no-email.spec.ts copies this file into the tests site's wp-content/mu-plugins and
 * removes it, and its log, afterwards. On `pre_wp_mail` it sends nothing (returns true) and notes
 * the recipient, subject, body as passed, and the caller: the first file on the call stack
 * (relative to wp-content) outside wp-includes/pluggable.php and this file. One JSON object per
 * line in wp-content/perfmto-mail.jsonl.
 *
 * @package Performant\MadeToOrder
 */

add_filter(
	'pre_wp_mail',
	static function ( $short_circuit, $atts ) {
		$content = wp_normalize_path( WP_CONTENT_DIR ) . '/';
		$caller  = '';
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- naming the caller is this capture's job.
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) {
			$file = wp_normalize_path( (string) ( $frame['file'] ?? '' ) );
			if ( '' === $file || wp_normalize_path( __FILE__ ) === $file || str_ends_with( $file, 'wp-includes/pluggable.php' ) ) {
				continue;
			}
			$caller = str_starts_with( $file, $content ) ? substr( $file, strlen( $content ) ) : $file;
			break;
		}
		$line = array(
			'to'      => $atts['to'] ?? '',
			'subject' => (string) ( $atts['subject'] ?? '' ),
			'message' => (string) ( $atts['message'] ?? '' ),
			'caller'  => $caller,
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a test-only log.
		file_put_contents( WP_CONTENT_DIR . '/perfmto-mail.jsonl', wp_json_encode( $line ) . "\n", FILE_APPEND | LOCK_EX );
		return true;
	},
	PHP_INT_MAX,
	2
);
