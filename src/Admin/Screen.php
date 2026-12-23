<?php
/**
 * WooCommerce → Made to Order: the settings form and its save action (SPEC §8 F8, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Admin;

use Performant\MadeToOrder\Calendar;
use Performant\MadeToOrder\CategoryRules;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Lifecycle;
use Performant\MadeToOrder\Overdue;
use Performant\MadeToOrder\Plugin;
use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\Status;
use Performant\MadeToOrder\Wording;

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
		self::prime_caches();
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-made-to-order-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		self::set_up_if_needed();
		$now     = Plugin::now();
		$overdue = Overdue::find( $now->format( 'Y-m-d' ) );
		$header  = Status::header( $now );
		$flash   = Settings::take_flash( 'screen', 0 );
		$view    = array(
			'settings' => Settings::get(),
			'errors'   => isset( $flash['errors'] ) && is_array( $flash['errors'] ) ? $flash['errors'] : array(),
			'failed'   => isset( $flash['closed'] ) && is_array( $flash['closed'] ) ? $flash['closed'] : array(),
			'stored'   => ClosedDates::stored(),
			'saved'    => isset( $_GET['perfmto_saved'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a notice.
		);
		include __DIR__ . '/views/settings-form.php';
		$check = self::check_result( $_GET, $now ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only; every value is checked in check_result().
		include __DIR__ . '/views/check-a-date.php';
		$diagnostics = Status::diagnostics_text( Status::diagnostics( $now ) );
		include __DIR__ . '/views/diagnostics.php';
	}

	/**
	 * Read our options, and on a network the two site options the screen needs, one query each instead of one per
	 * option (SPEC §10: 8 queries of ours at most).
	 */
	private static function prime_caches(): void {
		if ( function_exists( 'wp_prime_option_caches' ) ) {
			wp_prime_option_caches( array( Status::OPTION, ClosedDates::OPTION, CategoryRules::OPTION, Settings::KEEP_OPTION ) );
		}
		if ( is_multisite() && function_exists( 'wp_prime_site_option_caches' ) ) {
			wp_prime_site_option_caches( array( 'site_admins', 'active_sitewide_plugins' ) );
		}
	}

	/**
	 * Work out "Check a date" (SPEC §8 F8). Read-only: nothing is saved, recorded or logged.
	 *
	 * @param array<string,mixed> $query The query string (unslashed or not).
	 * @param \DateTimeImmutable  $now   The store's moment, for the form's defaults.
	 * @return array{submitted:bool,values:array<string,string>,errors:array<string,string>,earliest:string,latest:string,count:string,lines:string[],failure:string}
	 */
	public static function check_result( array $query, \DateTimeImmutable $now ): array {
		$settings = Settings::get();
		$out      = array(
			'submitted' => isset( $query['perfmto_check_date'] ),
			'values'    => array(
				'date' => $now->format( 'Y-m-d' ),
				'time' => $now->format( 'H:i' ),
				'from' => (string) ( ! empty( $settings['default_from'] ) ? $settings['default_from'] : 5 ),
				'to'   => ! empty( $settings['default_from'] ) && ! empty( $settings['default_to'] ) ? (string) $settings['default_to'] : '',
			),
			'errors'    => array(),
			'earliest'  => '',
			'latest'    => '',
			'count'     => '',
			'lines'     => array(),
			'failure'   => '',
		);
		if ( ! $out['submitted'] ) {
			return $out;
		}
		foreach ( array(
			'date' => 'perfmto_check_date',
			'time' => 'perfmto_check_time',
			'from' => 'perfmto_check_from',
			'to'   => 'perfmto_check_to',
		) as $key => $name ) {
			$value                 = isset( $query[ $name ] ) && is_string( $query[ $name ] ) ? $query[ $name ] : '';
			$out['values'][ $key ] = trim( sanitize_text_field( wp_unslash( $value ) ) );
		}
		$zone   = wp_timezone();
		$values = $out['values'];
		$date   = \DateTimeImmutable::createFromFormat( '!Y-m-d', $values['date'], $zone );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $values['date'] ) {
			$out['errors']['date'] = __( 'Enter a date as YYYY-MM-DD.', 'performant-made-to-order-for-woocommerce' );
		}
		if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $values['time'] ) ) {
			$out['errors']['time'] = __( 'Enter a time as HH:MM.', 'performant-made-to-order-for-woocommerce' );
		}
		$rule = Settings::check_rule( $values['from'], $values['to'], true );
		if ( is_wp_error( $rule ) ) {
			$out['errors']['rule'] = $rule->get_error_message();
		}
		if ( $out['errors'] || ! is_array( $rule ) ) {
			return $out;
		}

		$moment = new \DateTimeImmutable( $values['date'] . ' ' . $values['time'], $zone );
		$walk   = Calendar::days( $moment, $zone, $rule['from'], $rule['to'], $settings['weekdays'], (string) $settings['cutoff'], ClosedDates::matcher( ClosedDates::entries() ), 60 );
		if ( empty( $walk['result']['ok'] ) ) {
			$out['failure'] = __( 'An estimate could not be worked out: no working day within five years. Check Working days and Closed dates.', 'performant-made-to-order-for-woocommerce' );
			return $out;
		}
		$out['earliest'] = self::format_day( (string) $walk['result']['earliest'] );
		$out['latest']   = self::format_day( (string) $walk['result']['latest'] );
		$out['count']    = Wording::days( $rule['from'], $rule['to'] );
		$labels          = array(
			'zero'   => __( 'day zero (not counted)', 'performant-made-to-order-for-woocommerce' ),
			'off'    => __( 'not a working day', 'performant-made-to-order-for-woocommerce' ),
			'closed' => __( 'closed', 'performant-made-to-order-for-woocommerce' ),
		);
		$last            = '';
		foreach ( $walk['days'] as $day ) {
			$last = $day['date'];
			/* translators: %d: the number of the working day. */
			$text           = $labels[ $day['kind'] ] ?? sprintf( __( 'working day %d', 'performant-made-to-order-for-woocommerce' ), $day['count'] );
			$out['lines'][] = self::format_day( $day['date'] ) . ': ' . $text;
		}
		if ( $last < $walk['result']['latest'] ) {
			$out['lines'][] = '…';
		}
		return $out;
	}

	/**
	 * A Y-m-d date as "Thu Jan 14, 2027".
	 *
	 * @param string $ymd The date.
	 */
	private static function format_day( string $ymd ): string {
		$noon = new \DateTimeImmutable( $ymd . ' 12:00', wp_timezone() );
		return (string) wp_date( 'D M j, Y', $noon->getTimestamp(), wp_timezone() );
	}

	/**
	 * Set up a site that was never activated, such as a new multisite site (SPEC §11). The version option is
	 * autoloaded, so a site already set up pays no extra query and nothing is written.
	 */
	private static function set_up_if_needed(): void {
		if ( false === get_option( Lifecycle::DB_VERSION_OPTION ) ) {
			Lifecycle::ensure();
		}
	}

	/**
	 * Handle the form post.
	 */
	public static function save(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'performant-made-to-order-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION );
		self::set_up_if_needed();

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
