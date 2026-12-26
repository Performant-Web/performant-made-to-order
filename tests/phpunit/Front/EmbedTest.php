<?php
/**
 * Embed: the block and the shortcode.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Front\Embed;
use Performant\MadeToOrder\Front\ProductLine;

require_once dirname( __DIR__, 2 ) . '/fixtures/made-to-order/Other_Structured_Data.php';

/**
 * Covers Embed.
 */
class EmbedTest extends \WP_UnitTestCase {

	private const SENTENCE = '<p class="perfmto-making-time">Usually ready to ship in 5–7 working days.</p>';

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
		ProductLine::reset();
	}

	public function tear_down() {
		ProductLine::reset();
		parent::tear_down();
	}

	public function test_registered() {
		$this->assertTrue( shortcode_exists( 'performant_made_to_order' ) );
		$this->assertTrue( \WP_Block_Type_Registry::get_instance()->is_registered( 'performant/made-to-order' ) );
	}

	public function test_block_has_no_front_end_assets() {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( 'performant/made-to-order' );
		$this->assertSame( array(), $type->view_script_handles );
		$this->assertSame( array(), $type->style_handles );
	}

	public function test_shortcode_with_id() {
		$this->assertSame( self::SENTENCE, do_shortcode( '[performant_made_to_order id="' . $this->ids['oak_table'] . '"]' ) );
	}

	public function test_shortcode_with_bad_ids() {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->assertSame( '', do_shortcode( '[performant_made_to_order id="' . $page . '"]' ) );
		$this->assertSame( '', do_shortcode( '[performant_made_to_order id="999999"]' ) );
	}

	public function test_shortcode_outside_a_product() {
		$this->assertSame( '', do_shortcode( '[performant_made_to_order]' ) );
	}

	public function test_block_with_context() {
		$html = render_block( array( 'blockName' => 'performant/made-to-order' ) );
		$this->assertSame( '', $html );

		$block = new \WP_Block(
			array( 'blockName' => 'performant/made-to-order' ),
			array(
				'postId'   => $this->ids['oak_table'],
				'postType' => 'product',
			)
		);
		$this->assertSame( self::SENTENCE, $block->render() );
	}

	public function test_once_per_product() {
		$id = $this->ids['oak_table'];
		$this->assertSame( self::SENTENCE, do_shortcode( '[performant_made_to_order id="' . $id . '"]' ) );
		$block = new \WP_Block(
			array( 'blockName' => 'performant/made-to-order' ),
			array(
				'postId'   => $id,
				'postType' => 'product',
			)
		);
		$this->assertSame( '', $block->render() );
	}

	public function test_shortcode_inside_structured_data() {
		$id  = $this->ids['oak_table'];
		$oak = wc_get_product( $id );
		$oak->set_description( '[performant_made_to_order id="' . $id . '"]' );
		$oak->save();
		( new \WC_Structured_Data() )->generate_product_data( wc_get_product( $id ) );
		$this->assertSame( self::SENTENCE, Embed::render_shortcode( array( 'id' => (string) $id ) ) );
	}

	public function test_other_structured_data_class_is_not_skipped() {
		$this->assertSame( self::SENTENCE, ( new Other_Structured_Data() )->run( $this->ids['oak_table'] ) );
	}

	/**
	 * A block with a product's loop context.
	 *
	 * @param int $id Product id.
	 */
	private function loop_block( int $id ): string {
		$block = new \WP_Block(
			array( 'blockName' => 'performant/made-to-order' ),
			array(
				'postId'   => $id,
				'postType' => 'product',
			)
		);
		return $block->render();
	}

	public function test_block_in_a_loop_follows_archive_rules() {
		$this->go_to( home_url( '/?post_type=product' ) );
		$this->assertSame( '', $this->loop_block( $this->ids['linen_cushion'] ) );
		$this->assertSame( self::SENTENCE, $this->loop_block( $this->ids['oak_table'] ) );
		$this->assertSame( '', $this->loop_block( $this->ids['oak_table'] ) );
	}

	public function test_block_on_the_variable_products_own_page_is_unchanged() {
		$this->go_to( get_permalink( $this->ids['linen_cushion'] ) );
		$this->assertNotSame( '', $this->loop_block( $this->ids['linen_cushion'] ) );
	}
}
