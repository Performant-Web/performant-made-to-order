<?php
/**
 * The settings option, its schema and checks (SPEC §8 F2, F8; §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use InvalidArgumentException;
use WP_Error;

/**
 * Reads, checks and saves `perfmto_settings`. Registers no hooks and checks no capability: callers do.
 */
class Settings {

	const OPTION      = 'perfmto_settings';
	const KEEP_OPTION = 'perfmto_keep_data';

	/**
	 * Default values for every key.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'weekdays'           => array(
				1 => true,
				2 => true,
				3 => true,
				4 => true,
				5 => true,
				6 => false,
				7 => false,
			),
			'cutoff'             => '',
			'default_from'       => null,
			'default_to'         => null,
			'default_when'       => 'always',
			'product_text'       => '',
			'cart_label'         => '',
			'auto_place'         => true,
			'show_on_orders'     => false,
			'auto_place_archive' => false,
			'show_order_line'    => false,
			'has_category_rules' => false,
			'saved_at'           => '',
			'last_failure_date'  => '',
		);
	}

	/**
	 * The stored settings with missing keys filled from the defaults. Never writes.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$defaults = self::defaults();
		$stored   = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}
		$result = array_merge( $defaults, array_intersect_key( $stored, $defaults ) );
		if ( ! is_array( $result['weekdays'] ) ) {
			$result['weekdays'] = $defaults['weekdays'];
		}
		return $result;
	}

	/**
	 * The shared check for a making time (SPEC F1).
	 *
	 * @param string $from     Trimmed first number as posted.
	 * @param string $to       Trimmed second number as posted.
	 * @param bool   $required Whether a blank pair is an error.
	 * @return array{from:int,to:int}|WP_Error|null Null when blank and not required.
	 */
	public static function check_rule( string $from, string $to, bool $required ) {
		$from = trim( $from );
		$to   = trim( $to );
		if ( '' === $from && '' === $to && ! $required ) {
			return null;
		}
		if ( '' === $from ) {
			return new WP_Error( 'perfmto_rule_missing', __( 'Enter a making time in working days.', 'performant-made-to-order-for-woocommerce' ) );
		}
		if ( '' === $to ) {
			$to = $from;
		}
		foreach ( array( $from, $to ) as $value ) {
			if ( ! ctype_digit( $value ) || (int) $value < 1 || (int) $value > 250 || strlen( $value ) > 3 ) {
				return new WP_Error( 'perfmto_rule_range', __( 'Enter whole working days from 1 to 250.', 'performant-made-to-order-for-woocommerce' ) );
			}
		}
		if ( (int) $to < (int) $from ) {
			return new WP_Error( 'perfmto_rule_order', __( 'The second number must be the same as the first or larger.', 'performant-made-to-order-for-woocommerce' ) );
		}
		return array(
			'from' => (int) $from,
			'to'   => (int) $to,
		);
	}

	/**
	 * Check a submitted form field by field. A failing field keeps its earlier value.
	 *
	 * @param array<string,mixed> $input   Unslashed `$_POST['perfmto']`.
	 * @param array<string,mixed> $current The settings now.
	 * @return array{values:array<string,mixed>,errors:array<string,string>}
	 */
	public static function check( array $input, array $current ): array {
		$values = $current;
		$errors = array();

		self::check_weekdays( $input, $values, $errors );

		$cutoff = isset( $input['cutoff'] ) && is_string( $input['cutoff'] ) ? $input['cutoff'] : null;
		if ( null !== $cutoff && ( '' === $cutoff || in_array( $cutoff, self::cutoff_choices(), true ) ) ) {
			$values['cutoff'] = $cutoff;
		}

		$when = isset( $input['default_when'] ) ? $input['default_when'] : null;
		if ( 'always' === $when || 'backorder' === $when ) {
			$values['default_when'] = $when;
		}

		$rule = self::check_rule( self::text( $input, 'default_from' ), self::text( $input, 'default_to' ), false );
		if ( is_wp_error( $rule ) ) {
			$errors['default_from'] = $rule->get_error_message();
		} else {
			$values['default_from'] = $rule ? $rule['from'] : null;
			$values['default_to']   = $rule ? $rule['to'] : null;
		}

		self::check_texts( $input, $values, $errors );

		$values['auto_place']         = ! empty( $input['auto_place'] );
		$values['show_on_orders']     = ! empty( $input['show_on_orders'] );
		$values['auto_place_archive'] = ! empty( $input['auto_place_archive'] );
		$values['show_order_line']    = ! empty( $input['show_order_line'] );

		return array(
			'values' => $values,
			'errors' => $errors,
		);
	}

	/**
	 * Save the settings from our form: sets `saved_at`, clears `last_failure_date`.
	 *
	 * @param array<string,mixed> $values Checked values.
	 */
	public static function save( array $values ): void {
		$values['saved_at']          = gmdate( 'Y-m-d\TH:i:s\Z' );
		$values['last_failure_date'] = '';
		update_option( self::OPTION, $values, true );
	}

	/**
	 * Update one key without touching `saved_at`.
	 *
	 * @param string $key   A key of defaults().
	 * @param mixed  $value The value.
	 * @throws InvalidArgumentException For an unknown key.
	 */
	public static function set( string $key, $value ): void {
		if ( ! array_key_exists( $key, self::defaults() ) ) {
			throw new InvalidArgumentException( 'Unknown setting.' );
		}
		$settings         = self::get();
		$settings[ $key ] = $value;
		update_option( self::OPTION, $settings, true );
	}

	/**
	 * Whether to keep data on uninstall.
	 */
	public static function keep_data(): bool {
		return '1' === (string) get_option( self::KEEP_OPTION, '0' );
	}

	/**
	 * Set whether to keep data on uninstall (not autoloaded).
	 *
	 * @param bool $keep Keep it.
	 */
	public static function set_keep_data( bool $keep ): void {
		update_option( self::KEEP_OPTION, $keep ? '1' : '0', false );
	}

	/**
	 * Keep form state across the redirect for 60 seconds.
	 *
	 * @param string              $kind  post, term or screen.
	 * @param int                 $id    The object id.
	 * @param array<string,mixed> $state Whatever the screen needs.
	 */
	public static function flash( string $kind, int $id, array $state ): void {
		set_transient( self::flash_key( $kind, $id ), $state, 60 );
	}

	/**
	 * Read and delete the form state.
	 *
	 * @param string $kind post, term or screen.
	 * @param int    $id   The object id.
	 * @return array<string,mixed>
	 */
	public static function take_flash( string $kind, int $id ): array {
		$key   = self::flash_key( $kind, $id );
		$state = get_transient( $key );
		delete_transient( $key );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * The transient name.
	 *
	 * @param string $kind post, term or screen.
	 * @param int    $id   The object id.
	 * @throws InvalidArgumentException For another kind.
	 */
	private static function flash_key( string $kind, int $id ): string {
		if ( ! in_array( $kind, array( 'post', 'term', 'screen' ), true ) ) {
			throw new InvalidArgumentException( 'Unknown kind.' );
		}
		return 'perfmto_err_' . get_current_user_id() . '_' . $kind . '_' . $id;
	}

	/**
	 * The 96 cut-off times, 00:00 to 23:45.
	 *
	 * @return string[]
	 */
	public static function cutoff_choices(): array {
		$times = array();
		for ( $minutes = 0; $minutes < 1440; $minutes += 15 ) {
			$times[] = sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
		}
		return $times;
	}

	/**
	 * A trimmed posted string, '' when absent or not a string.
	 *
	 * @param array<string,mixed> $input The form.
	 * @param string              $key   The field.
	 */
	private static function text( array $input, string $key ): string {
		return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? trim( $input[ $key ] ) : '';
	}

	/**
	 * Working days: at least one.
	 *
	 * @param array<string,mixed>  $input  The form.
	 * @param array<string,mixed>  $values Values so far (changed).
	 * @param array<string,string> $errors Errors so far (changed).
	 */
	private static function check_weekdays( array $input, array &$values, array &$errors ): void {
		$posted = isset( $input['weekdays'] ) && is_array( $input['weekdays'] ) ? $input['weekdays'] : array();
		$days   = array();
		for ( $day = 1; $day <= 7; $day++ ) {
			$days[ $day ] = ! empty( $posted[ $day ] );
		}
		if ( ! in_array( true, $days, true ) ) {
			$errors['weekdays'] = __( 'Tick at least one working day.', 'performant-made-to-order-for-woocommerce' );
			return;
		}
		$values['weekdays'] = $days;
	}

	/**
	 * The product text and the cart label.
	 *
	 * @param array<string,mixed>  $input  The form.
	 * @param array<string,mixed>  $values Values so far (changed).
	 * @param array<string,string> $errors Errors so far (changed).
	 */
	private static function check_texts( array $input, array &$values, array &$errors ): void {
		if ( isset( $input['product_text'] ) && is_string( $input['product_text'] ) ) {
			$text    = trim( wp_check_invalid_utf8( $input['product_text'] ) );
			$default = __( 'Usually ready to ship in {days}.', 'performant-made-to-order-for-woocommerce' );
			if ( '' === $text || $text === $default ) {
				$values['product_text'] = '';
			} elseif ( false === strpos( $text, '{days}' ) || mb_strlen( $text ) > 150 ) {
				$errors['product_text'] = __( 'The text must contain {days} and be 150 characters or fewer.', 'performant-made-to-order-for-woocommerce' );
			} else {
				$values['product_text'] = $text;
			}
		}
		if ( isset( $input['cart_label'] ) && is_string( $input['cart_label'] ) ) {
			$label = trim( wp_check_invalid_utf8( $input['cart_label'] ) );
			if ( '' === $label || mb_strlen( $label ) > 60 ) {
				$errors['cart_label'] = __( 'The label must be 1 to 60 characters.', 'performant-made-to-order-for-woocommerce' );
			} else {
				$values['cart_label'] = $label;
			}
		}
	}
}
