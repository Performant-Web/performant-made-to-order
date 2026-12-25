<?php
/**
 * The "Made to order" fields on a product's Inventory panel and on each variation (SPEC §8 F1).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Admin;

use Performant\MadeToOrder\Settings;
use WC_Product;

/**
 * Renders and saves the four product-level meta keys inside WooCommerce's own forms, after its capability and
 * nonce checks. Changes only our meta; never stock, backorders, price or status.
 */
final class ProductFields {

	const META = array(
		'mode' => '_perfmto_mode',
		'from' => '_perfmto_from',
		'to'   => '_perfmto_to',
		'when' => '_perfmto_when',
	);

	/**
	 * Hook into WooCommerce's product and variation forms.
	 */
	public static function register(): void {
		add_action( 'woocommerce_product_options_inventory_product_data', array( self::class, 'render_product' ) );
		add_action( 'woocommerce_process_product_meta', array( self::class, 'save_product' ) );
		// Not woocommerce_variation_options_inventory: WooCommerce hides that inside "Manage stock?".
		add_action( 'woocommerce_product_after_variable_attributes', array( self::class, 'render_variation' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( self::class, 'save_variation' ), 10, 2 );
	}

	/**
	 * Print the product's fields.
	 */
	public static function render_product(): void {
		global $post;
		$id = $post instanceof \WP_Post ? (int) $post->ID : 0;
		echo '<div class="options_group">';
		self::fields( $id, '', '', false );
		echo '</div>';
	}

	/**
	 * Print a variation's fields.
	 *
	 * @param int          $loop           Position in the list.
	 * @param array<mixed> $variation_data Unused.
	 * @param \WP_Post     $variation      The variation post.
	 */
	public static function render_variation( $loop, $variation_data, $variation ): void {
		unset( $variation_data );
		self::fields( (int) $variation->ID, '[' . (int) $loop . ']', '_' . (int) $loop, true );
	}

	/**
	 * Save from the product form.
	 *
	 * @param int $post_id The product id.
	 */
	public static function save_product( $post_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified its nonce and capability.
		self::save( (int) $post_id, $_POST, null );
	}

	/**
	 * Save from a variation's form.
	 *
	 * @param int $variation_id The variation id.
	 * @param int $i            Position in the posted list.
	 */
	public static function save_variation( $variation_id, $i ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified its nonce and capability.
		self::save( (int) $variation_id, $_POST, (int) $i );
	}

	/**
	 * Check and store the posted values.
	 *
	 * @param int                 $id    Product or variation id.
	 * @param array<string,mixed> $post  The request body.
	 * @param int|null            $index Variation position, null for a product.
	 */
	private static function save( int $id, array $post, ?int $index ): void {
		$product = wc_get_product( $id );
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$in   = array();
		$mode = self::posted( $post, 'perfmto_mode', $index );
		if ( ! in_array( $mode, array( 'inherit', 'own', 'off' ), true ) ) {
			return;
		}
		foreach ( array( 'from', 'to', 'when' ) as $key ) {
			$in[ $key ] = self::posted( $post, 'perfmto_' . $key, $index );
		}

		$error = self::apply( $product, $mode, $in );
		if ( '' !== $error ) {
			Settings::flash( 'post', $id, array( 'perfmto_from' => $error ) );
			return;
		}
		$product->save();
	}

	/**
	 * Set the four meta keys on a product object, without saving it. Shared with Admin\QuickEdit.
	 *
	 * @param WC_Product           $product The product.
	 * @param string               $mode    inherit, own or off.
	 * @param array<string,string> $in      from, to and when, as typed.
	 * @return string The error text, or '' when the values were applied.
	 */
	public static function apply( WC_Product $product, string $mode, array $in ): string {
		if ( 'own' === $mode ) {
			$rule = Settings::check_rule( $in['from'] ?? '', $in['to'] ?? '', true );
			if ( ! is_array( $rule ) ) {
				return is_wp_error( $rule ) ? $rule->get_error_message() : '';
			}
			$product->update_meta_data( self::META['mode'], 'own' );
			$product->update_meta_data( self::META['from'], $rule['from'] );
			$product->update_meta_data( self::META['to'], $rule['to'] );
			$product->update_meta_data( self::META['when'], isset( $in['when'] ) && 'backorder' === $in['when'] ? 'backorder' : 'always' );
			return '';
		}
		foreach ( self::META as $meta ) {
			$product->delete_meta_data( $meta );
		}
		if ( 'off' === $mode ) {
			$product->update_meta_data( self::META['mode'], 'off' );
		}
		return '';
	}

	/**
	 * One posted value, unslashed and sanitised.
	 *
	 * @param array<string,mixed> $post  The request body.
	 * @param string              $key   The field name.
	 * @param int|null            $index Variation position, or null.
	 */
	private static function posted( array $post, string $key, ?int $index ): string {
		$value = $post[ $key ] ?? '';
		if ( null !== $index ) {
			$value = is_array( $value ) ? ( $value[ $index ] ?? '' ) : '';
		}
		return is_string( $value ) ? trim( sanitize_text_field( wp_unslash( $value ) ) ) : '';
	}

	/**
	 * Print the four fields and any error, once.
	 *
	 * @param int    $id        Product or variation id.
	 * @param string $name_sfx  Name suffix, like "[0]".
	 * @param string $id_sfx    Id suffix, like "_0".
	 * @param bool   $variation Whether this is a variation.
	 */
	private static function fields( int $id, string $name_sfx, string $id_sfx, bool $variation ): void {
		$product = $id ? wc_get_product( $id ) : null;
		$meta    = static fn( string $key ) => $product instanceof WC_Product ? (string) $product->get_meta( self::META[ $key ] ) : '';
		$mode    = in_array( $meta( 'mode' ), array( 'own', 'off' ), true ) ? $meta( 'mode' ) : 'inherit';
		$errors  = $id ? Settings::take_flash( 'post', $id ) : array();
		$first   = $variation ? 'form-row form-row-first' : '';
		$last    = $variation ? 'form-row form-row-last' : '';
		$number  = array(
			'min'  => '1',
			'max'  => '250',
			'step' => '1',
		);

		woocommerce_wp_select(
			array(
				'id'            => 'perfmto_mode' . $id_sfx,
				'name'          => 'perfmto_mode' . $name_sfx,
				'label'         => __( 'Made to order', 'performant-made-to-order-for-woocommerce' ),
				'value'         => $mode,
				'wrapper_class' => $first,
				'options'       => array(
					'inherit' => $variation ? __( 'Same as the product', 'performant-made-to-order-for-woocommerce' ) : __( 'Use the category or store setting', 'performant-made-to-order-for-woocommerce' ),
					'own'     => __( 'Set a making time', 'performant-made-to-order-for-woocommerce' ),
					'off'     => __( 'Not made to order', 'performant-made-to-order-for-woocommerce' ),
				),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => 'perfmto_from' . $id_sfx,
				'name'              => 'perfmto_from' . $name_sfx,
				'label'             => __( 'Making time from (working days)', 'performant-made-to-order-for-woocommerce' ),
				'type'              => 'number',
				'value'             => $meta( 'from' ),
				'wrapper_class'     => $last,
				'custom_attributes' => $number,
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'                => 'perfmto_to' . $id_sfx,
				'name'              => 'perfmto_to' . $name_sfx,
				'label'             => __( 'Making time to (working days)', 'performant-made-to-order-for-woocommerce' ),
				'type'              => 'number',
				'value'             => $meta( 'to' ),
				'description'       => __( 'Leave blank for one number.', 'performant-made-to-order-for-woocommerce' ),
				'wrapper_class'     => $first,
				'custom_attributes' => $number,
			)
		);
		if ( ! empty( $errors['perfmto_from'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $errors['perfmto_from'] ) . '</p></div>';
		}
		woocommerce_wp_select(
			array(
				'id'            => 'perfmto_when' . $id_sfx,
				'name'          => 'perfmto_when' . $name_sfx,
				'label'         => __( 'Applies', 'performant-made-to-order-for-woocommerce' ),
				'value'         => 'backorder' === $meta( 'when' ) ? 'backorder' : 'always',
				'wrapper_class' => $last,
				'options'       => array(
					'always'    => __( 'Always', 'performant-made-to-order-for-woocommerce' ),
					'backorder' => __( 'Only when on backorder', 'performant-made-to-order-for-woocommerce' ),
				),
			)
		);
	}
}
