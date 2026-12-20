<?php
/**
 * Uninstall: deletes SPEC §14's list on each site that did not tick "Keep data" (Lifecycle::uninstall()).
 *
 * @package Performant\MadeToOrder
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The plugin never ran on older PHP, so it stored nothing.
if ( version_compare( PHP_VERSION, '8.0', '<' ) ) {
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\MadeToOrder\Autoloader::register( __DIR__ . '/src' );
Performant\MadeToOrder\Lifecycle::uninstall();
