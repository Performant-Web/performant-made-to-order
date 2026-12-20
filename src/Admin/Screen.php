<?php
/**
 * WooCommerce → Made to Order: the settings form and its save action (SPEC §8 F8, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Admin;

use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Settings;

/**
 * One server-rendered screen that works without JavaScript. Prints no script and no style sheet.
 */
final class Screen {

	const SLUG   = 'performant-made-to-order';
	const ACTION = 'perfmto_save';

	/**
	 * Hook the menu and the save action.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ), 60 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'save' ) );
	}

	/**
	 * The capability for the screen and the action.
	 */
	public static function capability(): string {
		$cap = apply_filters( 'perfmto_capability', 'manage_woocommerce' );
		return is_string( $cap ) && '' !== $cap ? $cap : 'manage_woocommerce';
	}

	/**
	 * The screen's address.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Add the submenu under WooCommerce.
	 */
	public static function add_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'Made to Order', 'performant-made-to-order-for-woocommerce' ),
			__( 'Made to Order', 'performant-made-to-order-for-woocommerce' ),
			self::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Print the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-made-to-order-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$flash = Settings::take_flash( 'screen', 0 );
		$view  = array(
			'settings' => Settings::get(),
			'errors'   => isset( $flash['errors'] ) && is_array( $flash['errors'] ) ? $flash['errors'] : array(),
			'failed'   => isset( $flash['closed'] ) && is_array( $flash['closed'] ) ? $flash['closed'] : array(),
			'stored'   => ClosedDates::stored(),
			'saved'    => isset( $_GET['perfmto_saved'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a notice.
		);
		include __DIR__ . '/views/settings-form.php';
	}

	/**
	 * Handle the form post.
	 */
	public static function save(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'performant-made-to-order-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked above; Settings::check() and ClosedDates::check_row() validate every field.
		$input = isset( $_POST['perfmto'] ) && is_array( $_POST['perfmto'] ) ? wp_unslash( $_POST['perfmto'] ) : array();

		$checked = Settings::check( $input, Settings::get() );
		Settings::save( $checked['values'] );
		Settings::set_keep_data( ! empty( $input['keep_data'] ) );

		$closed = self::save_closed( $input );
		$state  = array();
		if ( $checked['errors'] ) {
			$state['errors'] = $checked['errors'];
		}
		if ( $closed ) {
			$state['closed'] = $closed;
		}
		if ( $state ) {
			Settings::flash( 'screen', 0, $state );
		}

		wp_safe_redirect( self::url() . '&perfmto_saved=1' );
		exit;
	}

	/**
	 * Save the closed dates, leaving out rows marked Remove.
	 *
	 * @param array<string,mixed> $input The form.
	 * @return array<int,array{row:array<string,mixed>,error:string}> Rows that failed.
	 */
	private static function save_closed( array $input ): array {
		$rows = array();
		if ( isset( $input['closed'] ) && is_array( $input['closed'] ) ) {
			foreach ( array_slice( $input['closed'], 0, 300 ) as $row ) {
				if ( is_array( $row ) && empty( $row['remove'] ) ) {
					$rows[] = $row;
				}
			}
		}
		$result = ClosedDates::save( $rows );
		$failed = array();
		foreach ( $result['failed'] as $item ) {
			$failed[] = array(
				'row'   => array(
					'from'   => isset( $item['row']['from'] ) && is_scalar( $item['row']['from'] ) ? (string) $item['row']['from'] : '',
					'to'     => isset( $item['row']['to'] ) && is_scalar( $item['row']['to'] ) ? (string) $item['row']['to'] : '',
					'yearly' => ! empty( $item['row']['yearly'] ),
				),
				'error' => $item['error'],
			);
		}
		return $failed;
	}
}
