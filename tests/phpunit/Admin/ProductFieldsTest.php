<?php
/**
 * ProductFields: render and save.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests\Admin;

use Performant\MadeToOrder\Admin\ProductFields;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_UnitTestCase;

/**
 * Covers Admin\ProductFields.
 */
class ProductFieldsTest extends WP_UnitTestCase {

	private const ERR_ORDER = 'The second number must be the same as the first or larger.';

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';
	}

	public function tear_down() {
		$_POST = array();
		parent::tear_down();
	}

	private function simple( string $name, array $meta = array() ): WC_Product_Simple {
		$p = new WC_Product_Simple();
		$p->set_name( $name );
		$p->set_manage_stock( true );
		$p->set_stock_quantity( 4 );
		$p->set_backorders( 'notify' );
		foreach ( $meta as $k => $v ) {
			$p->update_meta_data( $k, $v );
		}
		$p->save();
		return $p;
	}

	private function post( int $id, array $fields ): void {
		$_POST = $fields;
		ProductFields::save_product( $id );
	}

	private function meta( int $id ): array {
		$p = wc_get_product( $id );
		return array(
			'mode' => $p->get_meta( '_perfmto_mode' ),
			'from' => $p->get_meta( '_perfmto_from' ),
			'to'   => $p->get_meta( '_perfmto_to' ),
			'when' => $p->get_meta( '_perfmto_when' ),
		);
	}

	private function render( int $id ): string {
		global $post;
		$post = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		ob_start();
		ProductFields::render_product();
		return (string) ob_get_clean();
	}

	public function test_own_inherit_and_off() {
		$p = $this->simple( 'Gift card' );
		$this->post(
			$p->get_id(),
			array(
				'perfmto_mode' => 'own',
				'perfmto_from' => '3',
				'perfmto_to'   => '',
			)
		);
		$this->assertSame(
			array(
				'mode' => 'own',
				'from' => '3',
				'to'   => '3',
				'when' => 'always',
			),
			$this->meta( $p->get_id() )
		);
		$this->post( $p->get_id(), array( 'perfmto_mode' => 'off' ) );
		$this->assertSame( 'off', get_post_meta( $p->get_id(), '_perfmto_mode', true ) );
		$this->assertSame( '', get_post_meta( $p->get_id(), '_perfmto_from', true ) );
		$this->post( $p->get_id(), array( 'perfmto_mode' => 'inherit' ) );
		$this->assertSame( array( '', '', '', '' ), array_values( $this->meta( $p->get_id() ) ) );
		$q = wc_get_product( $p->get_id() );
		$this->assertSame( 4, $q->get_stock_quantity() );
		$this->assertSame( 'notify', $q->get_backorders() );
	}

	public function test_errors_keep_values_and_flash_once() {
		$p  = $this->simple(
			'Oak table',
			array(
				'_perfmto_mode' => 'own',
				'_perfmto_from' => 5,
				'_perfmto_to'   => 7,
				'_perfmto_when' => 'always',
			)
		);
		$id = $p->get_id();
		$this->post(
			$id,
			array(
				'perfmto_mode' => 'own',
				'perfmto_from' => '7',
				'perfmto_to'   => '5',
			)
		);
		$this->assertSame( '5', (string) $this->meta( $id )['from'] );
		$this->assertSame( '7', (string) $this->meta( $id )['to'] );
		$html = $this->render( $id );
		$this->assertSame( 1, substr_count( $html, self::ERR_ORDER ) );
		$this->assertStringNotContainsString( self::ERR_ORDER, $this->render( $id ) );

		foreach ( array( '0', 'abc' ) as $bad ) {
			$this->post(
				$id,
				array(
					'perfmto_mode' => 'own',
					'perfmto_from' => $bad,
					'perfmto_to'   => '',
				)
			);
			$this->assertStringContainsString( 'Enter whole working days from 1 to 250.', $this->render( $id ) );
		}
		$this->post(
			$id,
			array(
				'perfmto_mode' => 'own',
				'perfmto_from' => '',
				'perfmto_to'   => '',
			)
		);
		$this->assertStringContainsString( 'Enter a making time in working days.', $this->render( $id ) );
		$this->assertSame( 'own', $this->meta( $id )['mode'] );
	}

	public function test_variation_inherit_leaves_parent() {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Linen cushion' );
		$parent->update_meta_data( '_perfmto_mode', 'own' );
		$parent->update_meta_data( '_perfmto_from', 3 );
		$parent->save();
		$v = new WC_Product_Variation();
		$v->set_parent_id( $parent->get_id() );
		$v->update_meta_data( '_perfmto_mode', 'own' );
		$v->update_meta_data( '_perfmto_from', 8 );
		$v->update_meta_data( '_perfmto_to', 8 );
		$v->save();

		$_POST = array( 'perfmto_mode' => array( 'inherit' ) );
		ProductFields::save_variation( $v->get_id(), 0 );
		$this->assertSame( array( '', '', '', '' ), array_values( $this->meta( $v->get_id() ) ) );
		$this->assertSame( '3', (string) $this->meta( $parent->get_id() )['from'] );
	}

	public function test_crafted_mode_changes_nothing() {
		$p = $this->simple( 'Oak table', array( '_perfmto_mode' => 'off' ) );
		$this->post( $p->get_id(), array( 'perfmto_mode' => 'banana' ) );
		$this->assertSame( 'off', $this->meta( $p->get_id() )['mode'] );
	}

	public function test_render_attributes_and_no_script() {
		$html = $this->render( $this->simple( 'Oak table' )->get_id() );
		$this->assertSame( 2, substr_count( $html, 'min="1"' ) );
		$this->assertSame( 2, substr_count( $html, 'max="250"' ) );
		$this->assertSame( 2, substr_count( $html, 'step="1"' ) );
		$this->assertStringNotContainsString( '<script', $html );
	}
}
