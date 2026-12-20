<?php
/**
 * Plugin Name:       Performant Made to Order for WooCommerce
 * Description:       Show how long made-to-order products take: working days on the product page, an estimated ready-to-ship date in the cart and on the order.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Requires Plugins:  woocommerce
 * WC requires at least: 11.2
 * WC tested up to:     11.3
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-made-to-order-for-woocommerce
 *
 * @package Performant\MadeToOrder
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFMTO_VERSION', '0.1.0' );
define( 'PERFMTO_FILE', __FILE__ );
define( 'PERFMTO_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\MadeToOrder\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\MadeToOrder\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\MadeToOrder\Autoloader::register( __DIR__ . '/src' );

register_activation_hook( PERFMTO_FILE, array( Performant\MadeToOrder\Lifecycle::class, 'activate' ) );
add_action( 'plugins_loaded', array( Performant\MadeToOrder\Plugin::class, 'boot' ) );
