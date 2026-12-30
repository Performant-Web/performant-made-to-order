<?php
/**
 * Making times on product tags, global attribute terms and brands (SPEC §8 F9, §9).
 *
 * Shipping classes have no term screen in WooCommerce (show_ui is false), so their form is not built;
 * the `shipping_class:` kind is still stored and counted (SPEC §15 question 10).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

use WC_Product;
use WP_Error;

/**
 * The term form fields; entries live in `perfmto_category_rules` under `tag:`, `shipping_class:` and `attribute:` keys.
 */
class TermRules {

	const MAX   = 500;
	const TYPES = array( 'tag', 'shipping_class', 'attribute', 'brand' );

	/**
	 * Hook once every taxonomy exists (the pa_ ones register on init).
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'hook' ), 20 );
	}

	/**
	 * Hook the add and edit forms (admin only) and the delete cleanup for each taxonomy.
	 */
	public static function hook(): void {
		foreach ( TermLookup::taxonomies() as $taxonomy ) {
			add_action(
				"delete_{$taxonomy}",
				static function ( $term_id ) use ( $taxonomy ) {
					self::delete( (int) $term_id, $taxonomy );
				}
			);
			if ( ! is_admin() ) {
				continue;
			}
			add_action( "{$taxonomy}_add_form_fields", array( self::class, 'render_add' ) );
			add_action(
				"{$taxonomy}_edit_form_fields",
				static function ( $term ) {
					self::render_edit( $term );
				}
			);
			$save = static function ( $term_id ) use ( $taxonomy ) {
				self::save( (int) $term_id, $taxonomy );
			};
			add_action( "created_{$taxonomy}", $save );
			add_action( "edited_{$taxonomy}", $save );
		}
	}

	/**
	 * The storage key for a term, or '' for a taxonomy we do not handle.
	 *
	 * @param int    $term_id  Term id.
	 * @param string $taxonomy Taxonomy name.
	 */
	public static function key( int $term_id, string $taxonomy ): string {
		if ( 'product_tag' === $taxonomy ) {
			return "tag:{$term_id}";
		}
		if ( 'product_shipping_class' === $taxonomy ) {
			return "shipping_class:{$term_id}";
		}
		if ( 'product_brand' === $taxonomy ) {
			return "brand:{$term_id}";
		}
		return str_starts_with( $taxonomy, 'pa_' ) ? "attribute:{$term_id}" : '';
	}

	/**
	 * The rule from the tag, shipping class or attribute term that applies to a product, or null (SPEC §8 F9, 5a).
	 *
	 * Nothing is read unless the option holds a prefixed entry. The product's terms are read in one query
	 * of ours (none when a cart priming already did).
	 *
	 * @param WC_Product $level The product (a variation's parent).
	 * @return array{from:int,to:int,when:string,source:string}|null
	 */
	public static function rule_for( WC_Product $level ): ?array {
		if ( empty( Settings::get()['has_category_rules'] ) || 0 === self::count( CategoryRules::map() ) ) {
			return null;
		}
		$id = $level->get_id();

		$map   = CategoryRules::map();
		$best  = null;
		$ranks = self::taxonomies( $level );
		foreach ( TermLookup::rows( array( $id ) )[ $id ] as $row ) {
			if ( ! isset( $ranks[ $row[0] ] ) ) {
				continue;
			}
			$term_id = $row[1];
			$key     = self::key( $term_id, $row[0] );
			$entry   = '' === $key ? null : CategoryRules::valid( $map[ $key ] ?? null );
			if ( null === $entry ) {
				continue;
			}
			$entry += array(
				'key'  => $key,
				'rank' => $ranks[ $row[0] ],
				'id'   => $term_id,
			);
			if ( null === $best || self::beats( $entry, $best ) ) {
				$best = $entry;
			}
		}
		if ( null === $best ) {
			return null;
		}
		return array(
			'from'   => $best['from'],
			'to'     => $best['to'],
			'when'   => $best['when'],
			'source' => $best['key'],
		);
	}

	/**
	 * Read the terms of a cart's products together, in one query, so rule_for() adds no query per item.
	 *
	 * @param int[] $product_ids Parent or simple product ids.
	 */
	public static function prime( array $product_ids ): void {
		if ( ! empty( Settings::get()['has_category_rules'] ) && self::count( CategoryRules::map() ) > 0 && $product_ids ) {
			TermLookup::rows( $product_ids );
		}
	}

	/**
	 * The taxonomies to look in with their kind rank: tags, shipping classes, the product's global attributes, brands.
	 *
	 * @param WC_Product $level The product.
	 * @return array<string,int> Taxonomy => kind rank (0 tag, 1 shipping class, 2 attribute, 3 brand).
	 */
	private static function taxonomies( WC_Product $level ): array {
		$out = array(
			'product_tag'            => 0,
			'product_shipping_class' => 1,
		);
		foreach ( array_keys( $level->get_attributes() ) as $name ) {
			if ( is_string( $name ) && str_starts_with( $name, 'pa_' ) ) {
				$out[ $name ] = 2;
			}
		}
		if ( taxonomy_exists( 'product_brand' ) ) {
			$out['product_brand'] = 3;
		}
		return $out;
	}

	/**
	 * Whether a candidate beats the best so far: larger to, larger from, kind order, lower id.
	 *
	 * @param array<string,mixed> $a    Candidate.
	 * @param array<string,mixed> $best Best so far.
	 */
	private static function beats( array $a, array $best ): bool {
		foreach ( array( 'to', 'from' ) as $field ) {
			if ( $a[ $field ] !== $best[ $field ] ) {
				return $a[ $field ] > $best[ $field ];
			}
		}
		return $a['rank'] !== $best['rank'] ? $a['rank'] < $best['rank'] : $a['id'] < $best['id'];
	}

	/**
	 * Print the fields on the add form.
	 */
	public static function render_add(): void {
		echo '<div class="form-field"><label for="perfmto_from">' . esc_html__( 'Making time (working days)', 'performant-made-to-order-for-woocommerce' ) . '</label>';
		CategoryRules::numbers( '', '', '' );
		echo '</div><div class="form-field"><label for="perfmto_when">' . esc_html__( 'Applies', 'performant-made-to-order-for-woocommerce' ) . '</label>';
		CategoryRules::when_select( 'always' );
		echo '<p>' . esc_html( self::help() ) . '</p></div>';
	}

	/**
	 * Print the fields on the edit form.
	 *
	 * @param \WP_Term $term The term.
	 */
	public static function render_edit( $term ): void {
		$id    = (int) $term->term_id;
		$entry = CategoryRules::valid( CategoryRules::map()[ self::key( $id, (string) $term->taxonomy ) ] ?? null );
		$flash = Settings::take_flash( 'term', $id );
		$error = isset( $flash['perfmto_from'] ) && is_string( $flash['perfmto_from'] ) ? $flash['perfmto_from'] : '';

		echo '<tr class="form-field"><th scope="row"><label for="perfmto_from">' . esc_html__( 'Making time (working days)', 'performant-made-to-order-for-woocommerce' ) . '</label></th><td>';
		CategoryRules::numbers( $entry ? (string) $entry['from'] : '', $entry ? (string) $entry['to'] : '', $error );
		echo '</td></tr><tr class="form-field"><th scope="row"><label for="perfmto_when">' . esc_html__( 'Applies', 'performant-made-to-order-for-woocommerce' ) . '</label></th><td>';
		CategoryRules::when_select( $entry ? $entry['when'] : 'always' );
		echo '<p class="description">' . esc_html( self::help() ) . '</p></td></tr>';
	}

	/**
	 * Save the posted fields for a term.
	 *
	 * @param int    $term_id  The term id.
	 * @param string $taxonomy Its taxonomy.
	 */
	public static function save( int $term_id, string $taxonomy ): void {
		$key = self::key( $term_id, $taxonomy );
		// WordPress has checked the nonce and capability; a request without our fields changes nothing.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		if ( '' === $key || ! current_user_can( 'edit_term', $term_id ) || ! isset( $_POST['perfmto_from'], $_POST['perfmto_to'], $_POST['perfmto_when'] ) ) {
			return;
		}
		$from = CategoryRules::posted( 'perfmto_from' );
		$to   = CategoryRules::posted( 'perfmto_to' );
		$when = 'backorder' === CategoryRules::posted( 'perfmto_when' ) ? 'backorder' : 'always';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$rule = Settings::check_rule( $from, $to, false );
		if ( $rule instanceof WP_Error ) {
			Settings::flash( 'term', $term_id, array( 'perfmto_from' => $rule->get_error_message() ) );
			return;
		}

		$map = CategoryRules::map();
		if ( null === $rule ) {
			unset( $map[ $key ] );
		} elseif ( ! isset( $map[ $key ] ) && self::count( $map ) >= self::MAX ) {
			Settings::flash( 'term', $term_id, array( 'perfmto_from' => __( 'Up to 500 tags, shipping classes, attributes and brands can have a making time.', 'performant-made-to-order-for-woocommerce' ) ) );
			return;
		} else {
			$map[ $key ] = $rule + array( 'when' => $when );
		}
		CategoryRules::write( $map );
	}

	/**
	 * Remove a deleted term's rule.
	 *
	 * @param int    $term_id  The term id.
	 * @param string $taxonomy Its taxonomy.
	 */
	public static function delete( int $term_id, string $taxonomy ): void {
		$key = self::key( $term_id, $taxonomy );
		$map = CategoryRules::map();
		if ( '' !== $key && isset( $map[ $key ] ) ) {
			unset( $map[ $key ] );
			CategoryRules::write( $map );
		}
	}

	/**
	 * How many tag, shipping class, attribute and brand entries a map holds.
	 *
	 * @param array<int|string,mixed> $map The map.
	 */
	public static function count( array $map ): int {
		return count( array_filter( array_keys( $map ), 'is_string' ) );
	}

	/**
	 * How many term entries are stored, read from the option (Status runs after the map may have changed).
	 */
	public static function stored_count(): int {
		$stored = get_option( CategoryRules::OPTION, array() );
		return self::count( is_array( $stored ) ? $stored : array() );
	}

	/**
	 * Every valid term rule, tags, shipping classes, attributes, then brands, each by term id ascending, for WP-CLI.
	 *
	 * @return array<int,array{type:string,id:int,name:string,from:int,to:int,when:string}>
	 */
	public static function entries(): array {
		$map = CategoryRules::map();
		$out = array();
		foreach ( array_keys( $map ) as $key ) {
			if ( ! is_string( $key ) || ! preg_match( '/^(tag|shipping_class|attribute|brand):(\d+)$/', $key, $parts ) ) {
				continue;
			}
			$entry = CategoryRules::valid( $map[ $key ] );
			if ( null === $entry ) {
				continue;
			}
			$term  = get_term( (int) $parts[2] );
			$out[] = array(
				'type' => $parts[1],
				'id'   => (int) $parts[2],
				'name' => $term instanceof \WP_Term ? $term->name : '',
			) + $entry;
		}
		usort( $out, static fn( array $a, array $b ): int => array( array_search( $a['type'], self::TYPES, true ), $a['id'] ) <=> array( array_search( $b['type'], self::TYPES, true ), $b['id'] ) );
		return $out;
	}

	/**
	 * The help line under the fields.
	 */
	private static function help(): string {
		return __( 'Leave both blank for no making time on this term.', 'performant-made-to-order-for-woocommerce' );
	}
}
