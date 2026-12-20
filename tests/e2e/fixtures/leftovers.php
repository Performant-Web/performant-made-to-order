<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\MadeToOrder
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfmto_like  = '%' . $wpdb->esc_like( 'perfmto' ) . '%';
$perfmto_found = array();
$perfmto_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfmto_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfmto_found[] = $where . ':' . $name;
	}
};

$perfmto_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfmto_sites as $perfmto_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfmto_site );
	}
	$perfmto_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfmto_like ) );
	$perfmto_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfmto_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfmto_hooks ) {
		foreach ( array_keys( (array) $perfmto_hooks ) as $perfmto_hook ) {
			if ( false !== strpos( (string) $perfmto_hook, 'perfmto' ) ) {
				$perfmto_found[] = 'cron:' . $perfmto_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfmto_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfmto' ) . '%' ) );
	$perfmto_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfmto_groups ) ) ) ) {
		$perfmto_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfmto_groups} WHERE slug LIKE %s", $perfmto_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfmto_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfmto_like ) );
}
$perfmto_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfmto_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfmto*' ) as $perfmto_path ) {
	$perfmto_found[] = 'uploads:' . basename( (string) $perfmto_path );
}

$perfmto_found = array_values( array_unique( $perfmto_found ) );
sort( $perfmto_found );
echo wp_json_encode( $perfmto_found );
