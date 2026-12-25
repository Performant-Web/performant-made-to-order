<?php
/**
 * Making times on product categories (SPEC §8 F1, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use WC_Product;
use WP_Error;

/**
 * The category form fields and the map option `perfmto_category_rules`: term id => from, to, when.
 */
class CategoryRules {

	const OPTION = 'perfmto_category_rules';
	const MAX    = 500;

	/**
	 * The map as read this request, or null before the first read.
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private static ?array $cache = null;

	/**
	 * Hook the category screens (admin only) and the delete cleanup; the read path needs no hook.
	 */
	public static function register(): void {
		// Deleting a category by any route (REST, WP-CLI) must drop its rule, so this hook is not admin-only.
		add_action( 'delete_product_cat', array( self::class, 'delete' ) );
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'product_cat_add_form_fields', array( self::class, 'render_add' ) );
		add_action( 'product_cat_edit_form_fields', array( self::class, 'render_edit' ) );
		add_action( 'created_product_cat', array( self::class, 'save' ) );
		add_action( 'edited_product_cat', array( self::class, 'save' ) );
	}

	/**
	 * The rule from the category that applies to a product, or null.
	 *
	 * @param WC_Product $product The product (a variation's parent).
	 * @return array{from:int,to:int,when:string,source:string}|null
	 */
	public static function rule_for( WC_Product $product ): ?array {
		if ( empty( Settings::get()['has_category_rules'] ) ) {
			return null;
		}
		$map  = self::map();
		$best = null;
		foreach ( $product->get_category_ids() as $term_id ) {
			$term_id = (int) $term_id;
			$entry   = self::valid( $map[ $term_id ] ?? null );
			if ( null === $entry ) {
				continue;
			}
			if ( null === $best || self::beats( $entry, $term_id, $best ) ) {
				$best = $entry + array( 'id' => $term_id );
			}
		}
		if ( null === $best ) {
			return null;
		}
		return array(
			'from'   => $best['from'],
			'to'     => $best['to'],
			'when'   => $best['when'],
			'source' => 'category:' . $best['id'],
		);
	}

	/**
	 * Every category with a valid rule, by term id ascending, for WP-CLI.
	 *
	 * @return array<int,array{from:int,to:int,when:string}>
	 */
	public static function entries(): array {
		$out = array();
		foreach ( array_keys( self::map() ) as $term_id ) {
			if ( ! is_int( $term_id ) ) {
				continue; // A tag:, shipping_class: or attribute: entry (TermRules).
			}
			$entry = self::valid( self::map()[ $term_id ] );
			if ( null !== $entry ) {
				$out[ (int) $term_id ] = $entry;
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * Print the fields on the add form.
	 */
	public static function render_add(): void {
		echo '<div class="form-field"><label for="perfmto_from">' . esc_html__( 'Making time (working days)', 'performant-made-to-order-for-woocommerce' ) . '</label>';
		self::numbers( '', '', '' );
		echo '</div><div class="form-field"><label for="perfmto_when">' . esc_html__( 'Applies', 'performant-made-to-order-for-woocommerce' ) . '</label>';
		self::when_select( 'always' );
		echo '<p>' . esc_html( self::help() ) . '</p></div>';
	}

	/**
	 * Print the fields on the edit form.
	 *
	 * @param \WP_Term $term The category.
	 */
	public static function render_edit( $term ): void {
		$id    = (int) $term->term_id;
		$entry = self::valid( self::map()[ $id ] ?? null );
		$flash = Settings::take_flash( 'term', $id );
		$error = isset( $flash['perfmto_from'] ) && is_string( $flash['perfmto_from'] ) ? $flash['perfmto_from'] : '';

		echo '<tr class="form-field"><th scope="row"><label for="perfmto_from">' . esc_html__( 'Making time (working days)', 'performant-made-to-order-for-woocommerce' ) . '</label></th><td>';
		self::numbers( $entry ? (string) $entry['from'] : '', $entry ? (string) $entry['to'] : '', $error );
		echo '</td></tr><tr class="form-field"><th scope="row"><label for="perfmto_when">' . esc_html__( 'Applies', 'performant-made-to-order-for-woocommerce' ) . '</label></th><td>';
		self::when_select( $entry ? $entry['when'] : 'always' );
		echo '<p class="description">' . esc_html( self::help() ) . '</p></td></tr>';
	}

	/**
	 * Save the posted fields for a category.
	 *
	 * @param int $term_id The category id.
	 */
	public static function save( $term_id ): void {
		$term_id = (int) $term_id;
		// WordPress has checked the nonce and capability; a request without our fields changes nothing.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( ! current_user_can( 'edit_term', $term_id ) || ! isset( $_POST['perfmto_from'], $_POST['perfmto_to'], $_POST['perfmto_when'] ) ) {
			return;
		}
		$from = self::posted( 'perfmto_from' );
		$to   = self::posted( 'perfmto_to' );
		$when = 'backorder' === self::posted( 'perfmto_when' ) ? 'backorder' : 'always';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$rule = Settings::check_rule( $from, $to, false );
		if ( $rule instanceof WP_Error ) {
			Settings::flash( 'term', $term_id, array( 'perfmto_from' => $rule->get_error_message() ) );
			return;
		}

		$map = self::map();
		if ( null === $rule ) {
			unset( $map[ $term_id ] );
		} elseif ( ! isset( $map[ $term_id ] ) && self::count( $map ) >= self::MAX ) {
			Settings::flash( 'term', $term_id, array( 'perfmto_from' => __( 'Up to 500 categories can have a making time.', 'performant-made-to-order-for-woocommerce' ) ) );
			return;
		} else {
			$map[ $term_id ] = $rule + array( 'when' => $when );
		}
		self::write( $map );
	}

	/**
	 * Remove a deleted category's rule.
	 *
	 * @param int $term_id The category id.
	 */
	public static function delete( $term_id ): void {
		$map = self::map();
		if ( isset( $map[ (int) $term_id ] ) ) {
			unset( $map[ (int) $term_id ] );
			self::write( $map );
		}
	}

	/**
	 * How many category entries a map holds (the keys that are plain term ids).
	 *
	 * @param array<int|string,mixed>|null $map The map, or null for the stored one.
	 */
	public static function count( ?array $map = null ): int {
		if ( null === $map ) {
			// Read the option, not the per-request copy: callers such as Status may run after it was deleted.
			$stored = get_option( self::OPTION, array() );
			$map    = is_array( $stored ) ? $stored : array();
		}
		return count( array_filter( array_keys( $map ), 'is_int' ) );
	}

	/**
	 * Forget the per-request copy (after a write, and for tests).
	 */
	public static function reset_cache(): void {
		self::$cache = null;
	}

	/**
	 * Whether an entry beats the best so far: larger to, then larger from, then lower id.
	 *
	 * @param array<string,mixed> $entry   Candidate.
	 * @param int                 $term_id Its id.
	 * @param array<string,mixed> $best    Best so far, with its id.
	 */
	private static function beats( array $entry, int $term_id, array $best ): bool {
		if ( $entry['to'] !== $best['to'] ) {
			return $entry['to'] > $best['to'];
		}
		if ( $entry['from'] !== $best['from'] ) {
			return $entry['from'] > $best['from'];
		}
		return $term_id < $best['id'];
	}

	/**
	 * A stored entry as a clean rule, or null when it is not valid.
	 *
	 * @param mixed $entry One stored value.
	 * @return array{from:int,to:int,when:string}|null
	 */
	public static function valid( $entry ): ?array {
		if ( ! is_array( $entry ) || ! isset( $entry['from'], $entry['to'], $entry['when'] ) || ! is_scalar( $entry['from'] ) || ! is_scalar( $entry['to'] ) ) {
			return null;
		}
		if ( ! in_array( $entry['when'], array( 'always', 'backorder' ), true ) ) {
			return null;
		}
		$numbers = Settings::check_rule( (string) $entry['from'], (string) $entry['to'], true );
		if ( ! is_array( $numbers ) ) {
			return null;
		}
		return $numbers + array( 'when' => $entry['when'] );
	}

	/**
	 * The stored map, read once per request.
	 *
	 * @return array<int|string,mixed>
	 */
	public static function map(): array {
		if ( null === self::$cache ) {
			$stored      = get_option( self::OPTION, array() );
			self::$cache = is_array( $stored ) ? $stored : array();
		}
		return self::$cache;
	}

	/**
	 * Store the map and update the flag.
	 *
	 * @param array<int|string,mixed> $map The new map.
	 */
	public static function write( array $map ): void {
		if ( false === get_option( self::OPTION ) ) {
			add_option( self::OPTION, '', '', false );
		}
		update_option( self::OPTION, $map, false );
		self::$cache = null;
		Settings::set( 'has_category_rules', array() !== $map );
	}

	/**
	 * One posted value, unslashed and sanitised.
	 *
	 * @param string $key Field name.
	 */
	public static function posted( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		$value = isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : '';
		return is_string( $value ) ? trim( sanitize_text_field( $value ) ) : '';
	}

	/**
	 * The help line under the fields.
	 */
	private static function help(): string {
		return __( 'Leave both blank for no making time on this category.', 'performant-made-to-order-for-woocommerce' );
	}

	/**
	 * The from and to inputs, and an error.
	 *
	 * @param string $from  Stored from.
	 * @param string $to    Stored to.
	 * @param string $error Message to show, or ''.
	 */
	public static function numbers( string $from, string $to, string $error ): void {
		$attrs = ' type="number" min="1" max="250" step="1"' . ( '' !== $error ? ' aria-describedby="perfmto_from_error"' : '' );
		echo '<input name="perfmto_from" id="perfmto_from" value="' . esc_attr( $from ) . '"' . $attrs . ' /> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo esc_html__( 'to', 'performant-made-to-order-for-woocommerce' );
		echo ' <input name="perfmto_to" id="perfmto_to" aria-label="' . esc_attr__( 'Making time to (working days)', 'performant-made-to-order-for-woocommerce' ) . '" value="' . esc_attr( $to ) . '"' . $attrs . ' />'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( '' !== $error ) {
			echo '<p class="description" id="perfmto_from_error" role="alert">' . esc_html( $error ) . '</p>';
		}
	}

	/**
	 * The "Applies" select.
	 *
	 * @param string $current always or backorder.
	 */
	public static function when_select( string $current ): void {
		echo '<select name="perfmto_when" id="perfmto_when">';
		echo '<option value="always"' . selected( $current, 'always', false ) . '>' . esc_html__( 'Always', 'performant-made-to-order-for-woocommerce' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<option value="backorder"' . selected( $current, 'backorder', false ) . '>' . esc_html__( 'Only when on backorder', 'performant-made-to-order-for-woocommerce' ) . '</option>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</select>';
	}
}
