<?php
/**
 * TermRules: tag, shipping class and attribute term rules in the shared map.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\CategoryRules;
use Performant\MadeToOrder\Lifecycle;
use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\TermRules;

/**
 * Covers TermRules.
 */
class TermRulesTest extends \WP_UnitTestCase {

	/**
	 * Fixture ids.
	 *
	 * @var array<string,int>
	 */
	private $ids = array();

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->ids = Fixture::create();
		$user      = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'manage_product_terms' );
		$user->add_cap( 'edit_product_terms' );
		wp_set_current_user( $user->ID );
		TermRules::hook();
	}

	public function tear_down() {
		$_POST = array();
		set_current_screen( 'front' );
		CategoryRules::reset_cache();
		parent::tear_down();
	}

	private function post( int $id, string $taxonomy, string $from, string $to ): void {
		$_POST = array(
			'perfmto_from' => $from,
			'perfmto_to'   => $to,
			'perfmto_when' => 'always',
		);
		TermRules::save( $id, $taxonomy );
		$_POST = array();
	}

	private function map(): array {
		return get_option( 'perfmto_category_rules' );
	}

	public function test_each_kind_is_stored_under_its_key() {
		$this->post( $this->ids['handmade'], 'product_tag', '3', '4' );
		$this->post( $this->ids['bulky'], 'product_shipping_class', '5', '6' );
		$this->post( $this->ids['lacquer'], 'pa_finish', '1', '2' );
		$map = $this->map();
		$this->assertSame( 3, $map[ 'tag:' . $this->ids['handmade'] ]['from'] );
		$this->assertSame( 6, $map[ 'shipping_class:' . $this->ids['bulky'] ]['to'] );
		$this->assertSame( 'always', $map[ 'attribute:' . $this->ids['lacquer'] ]['when'] );
		$this->assertEqualsCanonicalizing( array( $this->ids['furniture'], $this->ids['sale'] ), array_keys( CategoryRules::entries() ) );
	}

	public function test_invalid_order_stores_nothing_and_flashes_once() {
		$this->post( $this->ids['handmade'], 'product_tag', '7', '5' );
		$this->assertArrayNotHasKey( 'tag:' . $this->ids['handmade'], $this->map() );
		$flash = Settings::take_flash( 'term', $this->ids['handmade'] );
		$this->assertSame( 'The second number must be the same as the first or larger.', $flash['perfmto_from'] );
		$this->assertEmpty( Settings::take_flash( 'term', $this->ids['handmade'] ) );
	}

	public function test_add_form_creates_the_term_without_a_rule_on_error() {
		// The add-form hooks are registered only in the admin, so this test runs as the admin screen would.
		set_current_screen( 'edit-product_tag' );
		TermRules::hook();
		$new   = self::factory()->term->create(
			array(
				'taxonomy' => 'product_tag',
				'name'     => 'Fresh tag',
			)
		);
		$_POST = array(
			'perfmto_from' => '7',
			'perfmto_to'   => '5',
			'perfmto_when' => 'always',
		);
		do_action( 'created_product_tag', $new );
		$this->assertArrayNotHasKey( 'tag:' . $new, $this->map() );
		$flash = Settings::take_flash( 'term', $new );
		$this->assertSame( 'The second number must be the same as the first or larger.', $flash['perfmto_from'] );

		$_POST = array(
			'perfmto_from' => '6',
			'perfmto_to'   => '',
			'perfmto_when' => 'always',
		);
		do_action( 'created_product_tag', $new );
		$_POST  = array();
		$stored = $this->map()[ 'tag:' . $new ];
		$this->assertSame( 6, $stored['from'] );
		$this->assertSame( 6, $stored['to'] );
		$this->assertSame( 'always', $stored['when'] );
	}

	public function test_limit_of_500_term_rules() {
		$map = $this->map();
		for ( $i = 1; $i < 500; $i++ ) {
			$map[ 'tag:' . ( 900000 + $i ) ] = array(
				'from' => 1,
				'to'   => 1,
				'when' => 'always',
			);
		}
		$handmade         = 'tag:' . $this->ids['handmade'];
		$map[ $handmade ] = $map['tag:900001'];
		update_option( 'perfmto_category_rules', $map, false );
		CategoryRules::reset_cache();
		$this->assertSame( 500, TermRules::count( $this->map() ) );
		// Editing an entry that is already there is not a 501st.
		$this->post( $this->ids['handmade'], 'product_tag', '4', '4' );
		$this->assertSame( 4, $this->map()[ 'tag:' . $this->ids['handmade'] ]['from'] );
		$this->post( $this->ids['lacquer'], 'pa_finish', '3', '3' );
		$this->assertArrayNotHasKey( 'attribute:' . $this->ids['lacquer'], $this->map() );
		$flash = Settings::take_flash( 'term', $this->ids['lacquer'] );
		$this->assertSame( 'Up to 500 tags, shipping classes, attributes and brands can have a making time.', $flash['perfmto_from'] );
	}

	public function test_500_category_rules_still_allow_a_tag_rule() {
		$map     = $this->map();
		$missing = 500 - CategoryRules::count( $map );
		for ( $i = 1; $i <= $missing; $i++ ) {
			$map[ 900000 + $i ] = array(
				'from' => 1,
				'to'   => 1,
				'when' => 'always',
			);
		}
		update_option( 'perfmto_category_rules', $map, false );
		CategoryRules::reset_cache();
		$this->post( $this->ids['handmade'], 'product_tag', '3', '3' );
		$this->assertArrayHasKey( 'tag:' . $this->ids['handmade'], $this->map() );
	}

	public function test_cached_terms_follow_a_tag_change_without_clearing_the_post_cache() {
		$tag = $this->ids['handmade'];
		$this->post( $tag, 'product_tag', '6', '6' );
		$product = wc_get_product( $this->ids['gift_card'] );

		wp_set_object_terms( $product->get_id(), array( $tag ), 'product_tag' );
		$this->assertSame( 'tag:' . $tag, TermRules::rule_for( $product )['source'] );
		// Drop WordPress's own copy so the next read has to use ours, as a later request would.
		wp_cache_delete( $product->get_id(), 'product_tag_relationships' );
		$this->assertSame( 'tag:' . $tag, TermRules::rule_for( $product )['source'] );

		wp_set_object_terms( $product->get_id(), array(), 'product_tag' );
		$this->assertNull( TermRules::rule_for( $product ) );
		wp_set_object_terms( $product->get_id(), array( $tag ), 'product_tag' );
		$this->assertSame( 'tag:' . $tag, TermRules::rule_for( $product )['source'] );
	}

	public function test_delete_drops_the_key() {
		$this->post( $this->ids['handmade'], 'product_tag', '3', '4' );
		wp_delete_term( $this->ids['handmade'], 'product_tag' );
		$this->assertArrayNotHasKey( 'tag:' . $this->ids['handmade'], $this->map() );
	}

	public function test_flag_follows_the_option() {
		update_option( 'perfmto_category_rules', array(), false );
		CategoryRules::reset_cache();
		$this->post( $this->ids['handmade'], 'product_tag', '3', '4' );
		$this->assertTrue( Settings::get()['has_category_rules'] );
		$this->post( $this->ids['handmade'], 'product_tag', '', '' );
		$this->assertFalse( Settings::get()['has_category_rules'] );
	}

	public function test_uninstall_removes_term_entries_unless_data_is_kept() {
		$this->post( $this->ids['handmade'], 'product_tag', '3', '4' );
		Settings::set_keep_data( true );
		Lifecycle::uninstall_site();
		$this->assertArrayHasKey( 'tag:' . $this->ids['handmade'], $this->map() );
		Settings::set_keep_data( false );
		Lifecycle::uninstall_site();
		$this->assertFalse( get_option( 'perfmto_category_rules' ) );
	}

	private function brand( string $name = 'Acme' ): int {
		$term = wp_insert_term( $name, 'product_brand' );
		return (int) $term['term_id'];
	}

	public function test_brand_is_stored_under_its_key() {
		$brand = $this->brand();
		$this->post( $brand, 'product_brand', '4', '6' );
		$this->assertSame( 6, $this->map()[ 'brand:' . $brand ]['to'] );
	}

	public function test_brand_with_invalid_order_stores_nothing_and_flashes_once() {
		$brand = $this->brand();
		$this->post( $brand, 'product_brand', '7', '5' );
		$this->assertArrayNotHasKey( 'brand:' . $brand, $this->map() );
		$flash = Settings::take_flash( 'term', $brand );
		$this->assertSame( 'The second number must be the same as the first or larger.', $flash['perfmto_from'] );
		$this->assertEmpty( Settings::take_flash( 'term', $brand ) );
	}

	public function test_a_brand_rule_is_refused_past_500_term_entries() {
		$map = $this->map();
		for ( $i = 1; $i <= 500; $i++ ) {
			$map[ ( 0 === $i % 2 ? 'tag:' : 'attribute:' ) . ( 900000 + $i ) ] = array(
				'from' => 1,
				'to'   => 1,
				'when' => 'always',
			);
		}
		update_option( 'perfmto_category_rules', $map, false );
		CategoryRules::reset_cache();
		$brand = $this->brand();
		$this->post( $brand, 'product_brand', '3', '3' );
		$this->assertArrayNotHasKey( 'brand:' . $brand, $this->map() );
		$flash = Settings::take_flash( 'term', $brand );
		$this->assertSame( 'Up to 500 tags, shipping classes, attributes and brands can have a making time.', $flash['perfmto_from'] );
	}

	public function test_deleting_a_brand_removes_its_key() {
		$brand = $this->brand();
		$this->post( $brand, 'product_brand', '3', '4' );
		wp_delete_term( $brand, 'product_brand' );
		$this->assertArrayNotHasKey( 'brand:' . $brand, $this->map() );
	}

	public function test_uninstall_leaves_no_brand_entry_unless_data_is_kept() {
		$brand = $this->brand();
		$this->post( $brand, 'product_brand', '3', '4' );
		Settings::set_keep_data( true );
		Lifecycle::uninstall_site();
		$this->assertArrayHasKey( 'brand:' . $brand, $this->map() );
		Settings::set_keep_data( false );
		Lifecycle::uninstall_site();
		$this->assertFalse( get_option( 'perfmto_category_rules' ) );
	}

	public function test_without_the_brand_taxonomy_nothing_is_hooked_or_read() {
		$saved = $GLOBALS['wp_taxonomies']['product_brand'] ?? null;
		unregister_taxonomy( 'product_brand' );
		remove_all_actions( 'product_brand_add_form_fields' );
		remove_all_actions( 'delete_product_brand' );
		TermRules::hook();
		$this->assertNotContains( 'product_brand', \Performant\MadeToOrder\TermLookup::taxonomies() );
		$this->assertFalse( has_action( 'product_brand_add_form_fields' ) );
		$this->assertFalse( has_action( 'delete_product_brand' ) );
		if ( $saved ) {
			$GLOBALS['wp_taxonomies']['product_brand'] = $saved;
		}
	}

	public function test_entries_list_brands_after_attributes_by_term_id() {
		$b1 = $this->brand( 'One' );
		$b2 = $this->brand( 'Two' );
		$this->post( $b2, 'product_brand', '2', '2' );
		$this->post( $b1, 'product_brand', '1', '1' );
		$this->post( $this->ids['lacquer'], 'pa_finish', '1', '2' );
		$this->post( $this->ids['handmade'], 'product_tag', '3', '4' );
		$entries = TermRules::entries();
		$this->assertSame( array( 'tag', 'attribute', 'brand', 'brand' ), array_column( $entries, 'type' ) );
		$this->assertSame( array( $b1, $b2 ), array_slice( array_column( $entries, 'id' ), 2 ) );
	}
}
