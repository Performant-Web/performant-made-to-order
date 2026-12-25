<?php
/**
 * Multisite: a site that was never activated is set up the first time our screen is opened (SPEC §11).
 *
 * @package Performant\MadeToOrder
 */

// phpcs:disable WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound, WordPress.Security, WordPress.NamingConventions.PrefixAllGlobals -- Test code.

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Admin\Screen;
use Performant\MadeToOrder\Lifecycle;
use Performant\MadeToOrder\Settings;
use WP_UnitTestCase;

/**
 * Covers the first-open setup in Admin\Screen::render() and save().
 */
class MultisiteSetupTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin->ID );
		delete_option( 'perfmto_settings' );
		delete_option( 'perfmto_db_version' );
		delete_option( 'perfmto_category_rules' );
	}

	public function tear_down() {
		$_POST = array();
		$_GET  = array();
		parent::tear_down();
	}

	private function render_screen(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_first_render_sets_up_a_site_never_activated(): void {
		$this->assertFalse( get_option( 'perfmto_db_version' ) );
		$this->assertFalse( get_option( 'perfmto_settings' ) );

		$this->render_screen();

		$this->assertSame( '2', get_option( 'perfmto_db_version' ) );
		$this->assertSame( Settings::defaults(), get_option( 'perfmto_settings' ) );
	}

	public function test_second_render_writes_nothing(): void {
		$this->render_screen();

		$settings_writes = 0;
		$version_writes  = 0;
		$count_settings  = static function () use ( &$settings_writes ) {
			++$settings_writes;
		};
		$count_version   = static function () use ( &$version_writes ) {
			++$version_writes;
		};
		add_action( 'update_option_perfmto_settings', $count_settings );
		add_action( 'update_option_perfmto_db_version', $count_version );
		$before = get_option( 'perfmto_settings' );

		$this->render_screen();

		remove_action( 'update_option_perfmto_settings', $count_settings );
		remove_action( 'update_option_perfmto_db_version', $count_version );
		$this->assertSame( 0, $settings_writes );
		$this->assertSame( 0, $version_writes );
		$this->assertSame( $before, get_option( 'perfmto_settings' ) );
		$this->assertSame( '2', get_option( 'perfmto_db_version' ) );
	}

	public function test_new_site_is_set_up_on_first_render_and_main_site_is_untouched(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Not a multisite run.' );
		}
		Lifecycle::activate();
		$main = get_current_blog_id();
		update_option( 'perfmto_settings', array_merge( Settings::defaults(), array( 'cutoff' => '14:00' ) ) );
		$main_before = get_option( 'perfmto_settings' );

		$admin = get_current_user_id();
		$blog  = self::factory()->blog->create( array( 'user_id' => $admin ) );
		switch_to_blog( $blog );
		try {
			$user = new \WP_User( $admin );
			$user->add_cap( 'manage_woocommerce' );
			// Reload the user: wp_set_current_user() keeps the cached main-site capabilities for the same ID.
			wp_set_current_user( 0 );
			wp_set_current_user( $admin );
			$this->assertFalse( get_option( 'perfmto_db_version' ) );
			$this->render_screen();
			$this->assertSame( '2', get_option( 'perfmto_db_version' ) );
			$this->assertSame( Settings::defaults(), get_option( 'perfmto_settings' ) );
		} finally {
			restore_current_blog();
		}

		$this->assertSame( $main, get_current_blog_id() );
		$this->assertSame( $main_before, get_option( 'perfmto_settings' ) );
	}
}
