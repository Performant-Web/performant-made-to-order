<?php
/**
 * Editor script dependencies, written by hand: there is no build step.
 *
 * @package Performant\MadeToOrder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-block-editor' ),
	'version'      => '0.1.0',
);
