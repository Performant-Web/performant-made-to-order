<?php
/**
 * Test-only classic theme: WooCommerce renders its own templates and the main product loop.
 *
 * @package Performant\MadeToOrder
 */

add_action(
	'after_setup_theme',
	static function () {
		add_theme_support( 'woocommerce' );
	}
);
