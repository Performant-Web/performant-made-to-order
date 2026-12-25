<?php
/**
 * Activation defaults and declarations (SPEC §14).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Tests;

use Performant\MadeToOrder\Lifecycle;
use Performant\MadeToOrder\Plugin;
use Performant\MadeToOrder\Settings;
use WP_UnitTestCase;

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfmto_settings' );
		delete_option( 'perfmto_db_version' );
		delete_option( 'perfmto_category_rules' );
	}

	private function autoloads( string $option ): bool {
		global $wpdb;
		wp_cache_flush();
		return in_array( $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) ), array( 'yes', 'on', 'auto-on' ), true ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public function test_activate_adds_defaults_and_version_autoloaded() {
		Lifecycle::activate();
		$this->assertSame( Settings::defaults(), get_option( 'perfmto_settings' ) );
		$this->assertSame( '', get_option( 'perfmto_settings' )['product_text'] );
		$this->assertSame( '', get_option( 'perfmto_settings' )['cart_label'] );
		$this->assertSame( '2', get_option( 'perfmto_db_version' ) );
		$this->assertTrue( $this->autoloads( 'perfmto_settings' ) );
		$this->assertTrue( $this->autoloads( 'perfmto_db_version' ) );
		$this->assertFalse( get_option( 'perfmto_keep_data' ) );
	}

	public function test_activate_keeps_saved_values_and_adds_missing_keys() {
		$saved = array_merge(
			Settings::defaults(),
			array(
				'cutoff'     => '14:00',
				'cart_label' => 'Ready by',
				'saved_at'   => '2026-01-01T00:00:00Z',
			)
		);
		unset( $saved['auto_place'] );
		update_option( 'perfmto_settings', $saved );

		Lifecycle::activate();
		$once = get_option( 'perfmto_settings' );
		Lifecycle::activate();

		$this->assertSame( '14:00', $once['cutoff'] );
		$this->assertSame( 'Ready by', $once['cart_label'] );
		$this->assertTrue( $once['auto_place'] );
		$this->assertSame( '2026-01-01T00:00:00Z', $once['saved_at'] );
		$this->assertSame( $once, get_option( 'perfmto_settings' ) );
	}

	public function test_has_category_rules_follows_the_rules_option() {
		update_option( 'perfmto_category_rules', array( array( 'term' => 5 ) ) );
		Lifecycle::activate();
		$this->assertTrue( get_option( 'perfmto_settings' )['has_category_rules'] );

		update_option( 'perfmto_category_rules', array() );
		Lifecycle::activate();
		$this->assertFalse( get_option( 'perfmto_settings' )['has_category_rules'] );

		delete_option( 'perfmto_category_rules' );
		Lifecycle::activate();
		$this->assertFalse( get_option( 'perfmto_settings' )['has_category_rules'] );
	}

	public function test_newer_stored_version_is_left_alone() {
		update_option( 'perfmto_db_version', '3' );
		Lifecycle::ensure();
		$this->assertSame( '3', get_option( 'perfmto_db_version' ) );
	}

	public function test_old_stored_version_is_brought_up_to_date() {
		update_option( 'perfmto_db_version', '0' );
		Lifecycle::ensure();
		$this->assertSame( '2', get_option( 'perfmto_db_version' ) );
	}

	/**
	 * A v0.1 install: db version 1, settings without the two v0.2 keys, every other value set.
	 */
	private function store_v01_install(): array {
		$v01 = array_merge(
			Settings::defaults(),
			array(
				'cutoff'     => '14:00',
				'cart_label' => 'Ready by',
				'saved_at'   => '2026-01-01T00:00:00Z',
			)
		);
		unset( $v01['auto_place_archive'], $v01['show_order_line'] );
		update_option( 'perfmto_settings', $v01 );
		update_option( 'perfmto_db_version', '1' );
		return $v01;
	}

	public function test_v01_install_upgrades_with_both_switches_off_and_nothing_else_changed() {
		$v01 = $this->store_v01_install();

		Lifecycle::ensure();

		$after = get_option( 'perfmto_settings' );
		$this->assertFalse( $after['auto_place_archive'] );
		$this->assertFalse( $after['show_order_line'] );
		$this->assertSame( '2', get_option( 'perfmto_db_version' ) );
		unset( $after['auto_place_archive'], $after['show_order_line'] );
		$this->assertSame( serialize( $v01 ), serialize( $after ) );
	}

	public function test_v01_upgrade_run_twice_changes_nothing() {
		$this->store_v01_install();
		Lifecycle::ensure();
		$once = get_option( 'perfmto_settings' );

		Lifecycle::ensure();

		$this->assertSame( $once, get_option( 'perfmto_settings' ) );
		$this->assertSame( '2', get_option( 'perfmto_db_version' ) );
	}

	public function test_deactivate_and_activate_change_no_v02_setting() {
		$this->store_v01_install();
		Lifecycle::ensure();
		Settings::set( 'auto_place_archive', true );
		Settings::set( 'show_order_line', true );
		$before = get_option( 'perfmto_settings' );

		Lifecycle::activate();

		$this->assertSame( $before, get_option( 'perfmto_settings' ) );
		$this->assertTrue( get_option( 'perfmto_settings' )['auto_place_archive'] );
		$this->assertTrue( get_option( 'perfmto_settings' )['show_order_line'] );
	}

	public function test_declarations_are_hooked_after_boot() {
		Plugin::boot();
		$this->assertNotFalse( has_action( 'before_woocommerce_init', array( Lifecycle::class, 'declare_woocommerce_compatibility' ) ) );
	}

	public function test_privacy_policy_text() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'options-privacy' ); // wp_add_privacy_policy_content() runs in the admin only.
		remove_all_actions( 'admin_init' ); // Core's update checks would call WordPress.org; hooks are restored after the test.
		Lifecycle::register();

		do_action( 'admin_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.

		$ours = array_values(
			array_filter(
				\WP_Privacy_Policy_Content::get_suggested_policy_text(),
				static fn( $entry ) => 'Performant Made to Order for WooCommerce' === $entry['plugin_name']
			)
		);
		$this->assertCount( 1, $ours );
		$this->assertStringContainsString( 'estimated ready-to-ship dates', $ours[0]['policy_text'] );
		$this->assertStringContainsString( 'sets no cookies', $ours[0]['policy_text'] );
	}
}
