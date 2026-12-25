<?php
/**
 * QuickEdit: save and the script's size.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests\Admin;

use Performant\MadeToOrder\Admin\QuickEdit;
use Performant\MadeToOrder\Settings;
use WC_Product_Simple;
use WP_UnitTestCase;

/**
 * Covers Admin\QuickEdit.
 */
class QuickEditTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		// The test database may lack WooCommerce's product capabilities: give this user them.
		foreach ( (array) get_post_type_object( 'product' )->cap as $cap ) {
			wp_get_current_user()->add_cap( $cap );
		}
	}

	public function tear_down() {
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	private function simple( string $name, array $meta = array() ): WC_Product_Simple {
		$p = new WC_Product_Simple();
		$p->set_name( $name );
		foreach ( $meta as $k => $v ) {
			$p->update_meta_data( $k, $v );
		}
		$p->save();
		return $p;
	}

	private function own( string $name, string $from = '5', string $to = '7' ): WC_Product_Simple {
		return $this->simple(
			$name,
			array(
				'_perfmto_mode' => 'own',
				'_perfmto_from' => $from,
				'_perfmto_to'   => $to,
				'_perfmto_when' => 'always',
			)
		);
	}

	private function meta( int $id ): array {
		$p = wc_get_product( $id );
		return array(
			(string) $p->get_meta( '_perfmto_mode' ),
			(string) $p->get_meta( '_perfmto_from' ),
			(string) $p->get_meta( '_perfmto_to' ),
			(string) $p->get_meta( '_perfmto_when' ),
		);
	}

	private function post( array $f ): void {
		$_POST    = array();
		$_REQUEST = array();
		foreach ( $f as $k => $v ) {
			$_POST[ 'perfmto_' . $k ]    = $v;
			$_REQUEST[ 'perfmto_' . $k ] = $v;
		}
	}

	public function test_quick_edit_changes_the_range(): void {
		$p = $this->own( 'Oak table' );
		$this->post(
			array(
				'mode' => 'own',
				'from' => '5',
				'to'   => '9',
				'when' => 'always',
			)
		);
		QuickEdit::save_quick( wc_get_product( $p->get_id() ) );
		$this->assertSame( array( 'own', '5', '9', 'always' ), $this->meta( $p->get_id() ) );
	}

	public function test_quick_edit_with_nothing_posted_changes_nothing(): void {
		$p = $this->own( 'Oak table' );
		$this->post(
			array(
				'mode' => '',
				'from' => '',
				'to'   => '',
				'when' => 'always',
			)
		);
		QuickEdit::save_quick( wc_get_product( $p->get_id() ) );
		$this->assertSame( array( 'own', '5', '7', 'always' ), $this->meta( $p->get_id() ) );
	}

	public function test_bulk_set_a_making_time_on_three(): void {
		$ids = array();
		foreach ( array( 'A', 'B', 'C' ) as $n ) {
			$ids[] = $this->simple( $n )->get_id();
		}
		$this->post(
			array(
				'mode' => 'own',
				'from' => '4',
				'to'   => '',
				'when' => '',
			)
		);
		foreach ( $ids as $id ) {
			QuickEdit::save_bulk( wc_get_product( $id ) );
			$this->assertSame( array( 'own', '4', '4', 'always' ), $this->meta( $id ) );
		}
	}

	public function test_bulk_set_with_from_blank_changes_none_and_flashes(): void {
		$ids = array();
		foreach ( array( 'A', 'B', 'C' ) as $n ) {
			$ids[] = $this->simple( $n )->get_id();
		}
		$this->post(
			array(
				'mode' => 'own',
				'from' => '',
				'to'   => '',
				'when' => '',
			)
		);
		foreach ( $ids as $id ) {
			QuickEdit::save_bulk( wc_get_product( $id ) );
			$this->assertSame( array( '', '', '', '' ), $this->meta( $id ) );
			$flash = Settings::take_flash( 'post', $id );
			$this->assertSame( 'Enter a making time in working days.', $flash['perfmto_from'] );
		}
	}

	public function test_bulk_all_no_change(): void {
		$p = $this->own( 'Oak table' );
		$this->post(
			array(
				'mode' => '',
				'from' => '',
				'to'   => '',
				'when' => '',
			)
		);
		QuickEdit::save_bulk( wc_get_product( $p->get_id() ) );
		$this->assertSame( array( 'own', '5', '7', 'always' ), $this->meta( $p->get_id() ) );
	}

	public function test_bulk_not_made_to_order(): void {
		$gift = $this->simple( 'Gift card' );
		$oak  = $this->own( 'Oak table' );
		$this->post(
			array(
				'mode' => 'off',
				'from' => '',
				'to'   => '',
				'when' => '',
			)
		);
		QuickEdit::save_bulk( wc_get_product( $gift->get_id() ) );
		QuickEdit::save_bulk( wc_get_product( $oak->get_id() ) );
		$this->assertSame( array( 'off', '', '', '' ), $this->meta( $gift->get_id() ) );
		$this->assertSame( array( 'off', '', '', '' ), $this->meta( $oak->get_id() ) );
	}

	public function test_bulk_numbers_only_change_own_products(): void {
		$inherit = $this->simple( 'Plain' );
		$own     = $this->own( 'Oak table' );
		$this->post(
			array(
				'mode' => '',
				'from' => '6',
				'to'   => '8',
				'when' => '',
			)
		);
		QuickEdit::save_bulk( wc_get_product( $inherit->get_id() ) );
		QuickEdit::save_bulk( wc_get_product( $own->get_id() ) );
		$this->assertSame( array( '', '', '', '' ), $this->meta( $inherit->get_id() ) );
		$this->assertSame( array( 'own', '6', '8', 'always' ), $this->meta( $own->get_id() ) );
	}

	public function test_a_user_who_cannot_edit_changes_nothing(): void {
		$p = $this->own( 'Oak table' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->post(
			array(
				'mode' => 'off',
				'from' => '',
				'to'   => '',
				'when' => '',
			)
		);
		QuickEdit::save_bulk( wc_get_product( $p->get_id() ) );
		$this->assertSame( array( 'own', '5', '7', 'always' ), $this->meta( $p->get_id() ) );
	}

	public function test_row_data_is_printed(): void {
		$p = $this->own( 'Oak table' );
		ob_start();
		QuickEdit::render_row( 'name', $p->get_id() );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'id="perfmto_inline_' . $p->get_id() . '"', $html );
		$this->assertStringContainsString( 'data-to="7"', $html );
	}

	public function test_script_is_under_2kb_gzipped(): void {
		$js = file_get_contents( dirname( __DIR__, 3 ) . '/assets/quick-edit/index.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThan( 2048, strlen( (string) gzencode( (string) $js ) ) );
	}
}
