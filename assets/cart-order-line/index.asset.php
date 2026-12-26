<?php
/**
 * Cart and Checkout block script dependencies, written by hand: there is no build step.
 *
 * @package Performant\MadeToOrder
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wc-blocks-checkout', 'wc-blocks-components', 'wp-element', 'wp-plugins' ),
	'version'      => '0.2.0',
);
