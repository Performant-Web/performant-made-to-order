<?php
/**
 * QuickEdit: save and the script's size.
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests\Admin;

use Performant\MadeToOrder\Admin\QuickEdit;
use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\Tests\OverdueTest;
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

	/**
	 * HPOS settings to run under.
	 *
	 * @return array<int,array<int,string>>
	 */
	public static function stores(): array {
		return array( array( 'no' ), array( 'yes' ) );
	}

	/**
	 * Test bulk own keeps stored applies and to.
	 *
	 * @dataProvider stores
	 *
	 * @param string $hpos HPOS setting.
	 */
	public function test_bulk_own_keeps_stored_applies_and_to( string $hpos ): void {
		OverdueTest::use_store( $hpos );
		$p = $this->simple(
			'Oak',
			array(
				'_perfmto_mode' => 'own',
				'_perfmto_from' => '2',
				'_perfmto_to'   => '9',
				'_perfmto_when' => 'backorder',
			)
		);
		$this->post(
			array(
				'mode' => 'own',
				'from' => '4',
				'to'   => '',
				'when' => '',
			)
		);
		QuickEdit::save_bulk( wc_get_product( $p->get_id() ) );
		$this->assertSame( array( 'own', '4', '9', 'backorder' ), $this->meta( $p->get_id() ) );
	}

	/**
	 * Test bulk own on a fresh product gives four to four always.
	 *
	 * @dataProvider stores
	 *
	 * @param string $hpos HPOS setting.
	 */
	public function test_bulk_own_on_a_fresh_product_gives_four_to_four_always( string $hpos ): void {
		OverdueTest::use_store( $hpos );
		$p = $this->simple( 'Fresh' );
		$this->post(
			array(
				'mode' => 'own',
				'from' => '4',
				'to'   => '',
				'when' => '',
			)
		);
		QuickEdit::save_bulk( wc_get_product( $p->get_id() ) );
		$this->assertSame( array( 'own', '4', '4', 'always' ), $this->meta( $p->get_id() ) );
	}

	/**
	 * Test quick edit blank from keeps the stored value.
	 *
	 * @dataProvider stores
	 *
	 * @param string $hpos HPOS setting.
	 */
	public function test_quick_edit_blank_from_keeps_the_stored_value( string $hpos ): void {
		OverdueTest::use_store( $hpos );
		$p = $this->own( 'Oak', '5', '7' );
		$this->post(
			array(
				'mode' => 'own',
				'from' => '',
				'to'   => '9',
				'when' => 'always',
			)
		);
		QuickEdit::save_quick( wc_get_product( $p->get_id() ) );
		$this->assertSame( array( 'own', '5', '9', 'always' ), $this->meta( $p->get_id() ) );
		$this->assertSame( array(), Settings::take_flash( 'post', $p->get_id() ) );
	}

	/**
	 * Test quick edit blank from on an inherit product flashes.
	 *
	 * @dataProvider stores
	 *
	 * @param string $hpos HPOS setting.
	 */
	public function test_quick_edit_blank_from_on_an_inherit_product_flashes( string $hpos ): void {
		OverdueTest::use_store( $hpos );
		$p = $this->simple( 'Plain', array( '_perfmto_mode' => 'inherit' ) );
		$this->post(
			array(
				'mode' => 'own',
				'from' => '',
				'to'   => '9',
				'when' => 'always',
			)
		);
		QuickEdit::save_quick( wc_get_product( $p->get_id() ) );
		$this->assertSame( array( 'inherit', '', '', '' ), $this->meta( $p->get_id() ) );
		$flash = Settings::take_flash( 'post', $p->get_id() );
		$this->assertSame( 'Enter a making time in working days.', $flash['perfmto_from'] );
	}

	/**
	 * Test a bulk edit of 200 products sets each one, saved through its own product object (SPEC §12).
	 *
	 * @dataProvider stores
	 *
	 * @param string $hpos HPOS setting.
	 */
	public function test_bulk_edit_of_200_products_sets_each_one( string $hpos ): void {
		OverdueTest::use_store( $hpos );
		$ids = array();
		for ( $i = 0; $i < 200; $i++ ) {
			$ids[] = $this->simple( 'Item ' . $i )->get_id();
		}
		$this->post(
			array(
				'mode' => 'own',
				'from' => '4',
				'to'   => '',
				'when' => '',
			)
		);
		// WordPress's bulk save calls the hook once per product on the page, each with its own product object.
		foreach ( $ids as $id ) {
			QuickEdit::save_bulk( wc_get_product( $id ) );
		}
		foreach ( $ids as $id ) {
			$this->assertSame( array( 'own', '4', '4', 'always' ), $this->meta( $id ), "product {$id}" );
		}
	}

	/**
	 * Test the list adds no queries for twenty products.
	 *
	 * @dataProvider stores
	 *
	 * @param string $hpos HPOS setting.
	 */
	public function test_the_list_adds_no_queries_for_twenty_products( string $hpos ): void {
		OverdueTest::use_store( $hpos );
		$ids = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$ids[] = $this->own( 'P' . $i )->get_id();
		}
		$count  = function () use ( $ids ): int {
			global $wpdb;
			_prime_post_caches( $ids, true, true );
			$before = $wpdb->num_queries;
			foreach ( $ids as $id ) {
				ob_start();
				do_action( 'manage_product_posts_custom_column', 'name', $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WooCommerce's hook.
				ob_end_clean();
			}
			return $wpdb->num_queries - $before;
		};
		$hooked = $count();
		remove_action( 'manage_product_posts_custom_column', array( QuickEdit::class, 'render_row' ), 10 );
		$unhooked = $count();
		add_action( 'manage_product_posts_custom_column', array( QuickEdit::class, 'render_row' ), 10, 2 );
		$this->assertSame( $unhooked, $hooked );
	}

	/**
	 * Test the row shows a flashed error once.
	 *
	 * @dataProvider stores
	 *
	 * @param string $hpos HPOS setting.
	 */
	public function test_the_row_shows_a_flashed_error_once( string $hpos ): void {
		OverdueTest::use_store( $hpos );
		$p = $this->simple( 'Oak table' );
		Settings::flash( 'post', $p->get_id(), array( 'perfmto_from' => 'Enter a making time in working days.' ) );
		$_GET['bulk_edit'] = '1';
		$render            = function () use ( $p ): string {
			ob_start();
			QuickEdit::render_row( 'name', $p->get_id() );
			return (string) ob_get_clean();
		};
		$this->assertStringContainsString( '<p class="perfmto-error">Oak table: Enter a making time in working days.</p>', $render() );
		$this->assertStringNotContainsString( 'perfmto-error', $render() );
		unset( $_GET['bulk_edit'] );
	}

	public function test_script_is_under_2kb_gzipped(): void {
		$js = file_get_contents( dirname( __DIR__, 3 ) . '/assets/quick-edit/index.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThan( 2048, strlen( (string) gzencode( (string) $js ) ) );
	}
}
