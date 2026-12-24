<?php
/**
 * A class from another plugin whose name contains Structured_Data. The shortcode must still print for it (SPEC §8 F3).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

/**
 * Runs the shortcode the way a schema plugin might, from one of its own methods.
 */
class Other_Structured_Data {

	/**
	 * Run the shortcode for a product.
	 *
	 * @param int $id Product id.
	 */
	public function run( int $id ): string {
		return do_shortcode( '[performant_made_to_order id="' . $id . '"]' );
	}
}
