<?php
/**
 * Test-only: the visitor scan of SPEC §12 (Must never 7) for tests/e2e/checkout.spec.ts. Run with
 * `wp eval-file <this file> <value>...`, where each value is something the test's visitor typed.
 * It uses no plugin code.
 *
 * Prints JSON with four lists of names:
 * - `options`: option names containing `perfmto` (transients included) whose value contains a given value.
 * - `usermeta`: user meta keys containing `perfmto`.
 * - `order_meta`: distinct order meta keys starting `_perfmto_`, in the HPOS table and on shop_order posts.
 * - `item_meta`: distinct order item meta keys starting `_perfmto_`.
 *
 * @package Performant\MadeToOrder
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfmto_values = array_map( 'strtolower', array_map( 'strval', (array) ( $args ?? array() ) ) );
$perfmto_name   = '%' . $wpdb->esc_like( 'perfmto' ) . '%';
$perfmto_prefix = $wpdb->esc_like( '_perfmto_' ) . '%';
$perfmto_hpos   = $wpdb->prefix . 'wc_orders_meta';
$perfmto_found  = array(
	'options'    => array(),
	'usermeta'   => array(),
	'order_meta' => array(),
	'item_meta'  => array(),
);

foreach ( $perfmto_values as $perfmto_value ) {
	$perfmto_found['options'] = array_merge(
		$perfmto_found['options'],
		(array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND LOWER(option_value) LIKE %s",
				$perfmto_name,
				'%' . $wpdb->esc_like( $perfmto_value ) . '%'
			)
		)
	);
}

$perfmto_found['usermeta'] = (array) $wpdb->get_col(
	$wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfmto_name )
);

if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfmto_hpos ) ) ) ) {
	$perfmto_found['order_meta'] = array_merge(
		$perfmto_found['order_meta'],
		(array) $wpdb->get_col(
			$wpdb->prepare( "SELECT DISTINCT meta_key FROM {$perfmto_hpos} WHERE meta_key LIKE %s", $perfmto_prefix )
		)
	);
}
$perfmto_found['order_meta'] = array_merge(
	$perfmto_found['order_meta'],
	(array) $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT pm.meta_key FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = 'shop_order' AND pm.meta_key LIKE %s",
			$perfmto_prefix
		)
	)
);

$perfmto_found['item_meta'] = (array) $wpdb->get_col(
	$wpdb->prepare(
		"SELECT DISTINCT meta_key FROM {$wpdb->prefix}woocommerce_order_itemmeta WHERE meta_key LIKE %s",
		$perfmto_prefix
	)
);

foreach ( $perfmto_found as $perfmto_where => $perfmto_names ) {
	$perfmto_found[ $perfmto_where ] = array_values( array_unique( $perfmto_names ) );
	sort( $perfmto_found[ $perfmto_where ] );
}
echo wp_json_encode( $perfmto_found );
