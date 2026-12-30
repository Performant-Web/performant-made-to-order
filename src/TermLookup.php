<?php
/**
 * The tag, shipping class and attribute terms of products, read in one query and cached (SPEC §9, §10).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder;

/**
 * Reads [taxonomy, term id] pairs for a page's products; TermRules chooses the rule from them.
 */
class TermLookup {

	/**
	 * The taxonomies whose terms can carry a rule: tags, shipping classes, the global attributes and brands (when the store has them).
	 *
	 * @return string[]
	 */
	public static function taxonomies(): array {
		$out = array_merge( array( 'product_tag', 'product_shipping_class' ), array_filter( get_object_taxonomies( 'product' ), static fn( $name ) => str_starts_with( $name, 'pa_' ) ) );
		if ( taxonomy_exists( 'product_brand' ) ) {
			$out[] = 'product_brand';
		}
		return $out;
	}

	/**
	 * The pairs of products, in one query for the products not yet read. Kept in the object cache under the
	 * terms' last-changed stamp, so a term change makes the next read fresh. Two queries would be WordPress's
	 * own way (relations, then term rows); the rule needs only the ids, so one is enough (SPEC §10).
	 *
	 * @param int[] $product_ids Product ids (parents or simple products).
	 * @return array<int,array<int,array{0:string,1:int}>> By product id.
	 */
	public static function rows( array $product_ids ): array {
		$stamp = wp_cache_get_last_changed( 'terms' );
		$out   = array();
		$miss  = array();
		foreach ( array_unique( array_map( 'intval', $product_ids ) ) as $id ) {
			$hit = wp_cache_get( 'v2:' . $id . ':' . $stamp, 'perfmto_terms' );
			if ( is_array( $hit ) ) {
				$out[ $id ] = $hit;
			} else {
				$miss[]     = $id;
				$out[ $id ] = array();
			}
		}
		$taxonomies = self::taxonomies();
		// A page's main query has usually loaded the terms already: use what WordPress holds, no query.
		foreach ( $miss as $i => $id ) {
			$known = self::from_core_cache( $id, $taxonomies );
			if ( null !== $known ) {
				$out[ $id ] = $known;
				unset( $miss[ $i ] );
			}
		}
		if ( $miss ) {
			$miss = array_values( $miss );
			foreach ( self::query( $miss, $taxonomies ) as $id => $pairs ) {
				$out[ $id ] = $pairs;
			}
			foreach ( $miss as $id ) {
				wp_cache_set( 'v2:' . $id . ':' . $stamp, $out[ $id ], 'perfmto_terms' );
			}
		}
		return $out;
	}

	/**
	 * One query for the pairs of products.
	 *
	 * @param int[]    $ids        Product ids (not empty).
	 * @param string[] $taxonomies Taxonomies to read.
	 * @return array<int,array<int,array{0:string,1:int}>> By product id, an empty list when none.
	 */
	private static function query( array $ids, array $taxonomies ): array {
		global $wpdb;
		$out   = array_fill_keys( $ids, array() );
		$found = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One query for the page's products; cached by the caller.
			$wpdb->prepare(
				"SELECT tr.object_id, tt.taxonomy, tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id WHERE tr.object_id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') AND tt.taxonomy IN (' . implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- placeholders built above.
				array_merge( $ids, $taxonomies )
			)
		);
		foreach ( (array) $found as $row ) {
			$out[ (int) $row->object_id ][] = array( (string) $row->taxonomy, (int) $row->term_id );
		}
		return $out;
	}

	/**
	 * A product's pairs from the term relationships WordPress has cached, or null when any taxonomy is missing.
	 *
	 * @param int      $id         Product id.
	 * @param string[] $taxonomies Taxonomies to read.
	 * @return array<int,array{0:string,1:int}>|null
	 */
	private static function from_core_cache( int $id, array $taxonomies ): ?array {
		$pairs = array();
		foreach ( $taxonomies as $taxonomy ) {
			$ids = wp_cache_get( $id, "{$taxonomy}_relationships" );
			if ( ! is_array( $ids ) ) {
				return null;
			}
			foreach ( $ids as $term_id ) {
				$pairs[] = array( $taxonomy, (int) $term_id );
			}
		}
		return $pairs;
	}
}
