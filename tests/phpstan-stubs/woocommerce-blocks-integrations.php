<?php
/**
 * The two WooCommerce Blocks types Cart\OrderLine uses, for PHPStan only: WooCommerce isn't installed where it
 * runs, and a class implementing an unknown interface is an error PHPStan can't ignore. Signatures as in
 * WooCommerce 11.4.1, src/Blocks/Integrations/.
 *
 * @package Performant\MadeToOrder
 */

namespace Automattic\WooCommerce\Blocks\Integrations;

interface IntegrationInterface {
	/**
	 * The name of the integration.
	 *
	 * @return string
	 */
	public function get_name();

	/**
	 * Setup for the integration.
	 *
	 * @return void
	 */
	public function initialize();

	/**
	 * Front-end script handles.
	 *
	 * @return string[]
	 */
	public function get_script_handles();

	/**
	 * Editor script handles.
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles();

	/**
	 * Data for the block's script.
	 *
	 * @return array<string,mixed>
	 */
	public function get_script_data();
}

class IntegrationRegistry {
	/**
	 * Registers an integration.
	 *
	 * @param IntegrationInterface $integration The integration.
	 * @return bool
	 */
	public function register( IntegrationInterface $integration ) {
		return true;
	}

	/**
	 * Whether an integration is registered.
	 *
	 * @param string $name Integration name.
	 * @return bool
	 */
	public function is_registered( $name ) {
		return true;
	}
}
