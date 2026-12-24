<?php
/**
 * The lab fixture at its caps (SPEC §10, §12): 500 category rules, 100 closed dates, a 50-item cart.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\CategoryRules;
use Performant\MadeToOrder\ClosedDates;

/**
 * Fills the lab fixture up to the caps. The 2,000-product store is not built here.
 */
class LargeFixture extends Fixture {

	/**
	 * Create the lab fixture, then fill the caps.
	 *
	 * @return array<string,int> The lab ids, plus walnut_shelf put in 20 of the new categories.
	 */
	public static function create(): array {
		$ids = parent::create();

		$rules = get_option( 'perfmto_category_rules', array() );
		$terms = array();
		for ( $i = 1; count( $rules ) < 500; $i++ ) {
			$term = wp_insert_term( 'Large category ' . $i, 'product_cat' );
			if ( is_array( $term ) ) {
				$terms[]                       = (int) $term['term_id'];
				$rules[ (int) $term['term_id'] ] = array(
					'from' => 1 + ( $i % 20 ),
					'to'   => 21 + ( $i % 20 ),
					'when' => 'always',
				);
			}
		}
		update_option( 'perfmto_category_rules', $rules, false );
		CategoryRules::reset_cache();

		// The shelf sits in 20 of them, so its rule is chosen among many.
		$shelf = wc_get_product( $ids['walnut_shelf'] );
		$shelf->set_category_ids( array_merge( $shelf->get_category_ids(), array_slice( $terms, 0, 20 ) ) );
		$shelf->save();

		// 100 closed dates: the two lab rows and 98 single days well after the lab's "today".
		$closed = get_option( 'perfmto_closed', array() );
		for ( $i = 0; count( $closed ) < 100; $i++ ) {
			$closed[] = array(
				'from'   => gmdate( 'Y-m-d', strtotime( '2028-01-01' ) + $i * DAY_IN_SECONDS ),
				'to'     => '',
				'yearly' => false,
			);
		}
		update_option( 'perfmto_closed', $closed, false );
		ClosedDates::flush();

		return $ids;
	}

	/**
	 * The lines of a 50-item cart, in the shape woocommerce_get_item_data takes.
	 *
	 * @param array<string,int> $ids The ids create() returned.
	 * @return array<int,array{data:\WC_Product,quantity:int}>
	 */
	public static function cart_lines( array $ids ): array {
		$keys  = array( 'oak_table', 'walnut_shelf', 'sofa', 'mug', 'gift_card' );
		$lines = array();
		for ( $i = 0; $i < 50; $i++ ) {
			$lines[] = array(
				'data'     => wc_get_product( $ids[ $keys[ $i % count( $keys ) ] ] ),
				'quantity' => 1 + ( $i % 3 ),
			);
		}
		return $lines;
	}
}
