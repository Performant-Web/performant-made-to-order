<?php
/**
 * The making-time fields in the Products list's Quick Edit and Bulk Edit panels (SPEC §8 F12).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Admin;

use Performant\MadeToOrder\Settings;
use WC_Product;

/**
 * Prints the four fields in each panel and saves them on WooCommerce's own quick-edit and bulk-edit actions, after
 * its nonce and edit_post checks. Writes only F1's four meta keys, through the product object.
 */
final class QuickEdit {

	/**
	 * Hook into the Products list and WooCommerce's inline-edit actions.
	 */
	public static function register(): void {
		add_action( 'woocommerce_product_quick_edit_end', array( self::class, 'render_quick' ) );
		add_action( 'woocommerce_product_bulk_edit_end', array( self::class, 'render_bulk' ) );
		add_action( 'woocommerce_product_quick_edit_save', array( self::class, 'save_quick' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( self::class, 'save_bulk' ) );
		add_action( 'manage_product_posts_custom_column', array( self::class, 'render_row' ), 10, 2 );
		add_action( 'current_screen', array( self::class, 'maybe_enqueue' ) );
	}

	/**
	 * Load the script on the Products list only.
	 *
	 * @param \WP_Screen $screen The current screen.
	 */
	public static function maybe_enqueue( \WP_Screen $screen ): void {
		if ( 'edit-product' !== $screen->id ) {
			return;
		}
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Enqueue the list script.
	 */
	public static function enqueue(): void {
		$asset = include PERFMTO_DIR . '/assets/quick-edit/index.asset.php';
		wp_enqueue_script( 'perfmto-quick-edit', plugins_url( 'assets/quick-edit/index.js', PERFMTO_FILE ), $asset['dependencies'], $asset['version'], true );
	}

	/**
	 * Print a row's values for the script, and any saved error, under the product's name.
	 *
	 * @param string $column  The column.
	 * @param int    $post_id The product id.
	 */
	public static function render_row( $column, $post_id ): void {
		if ( 'name' !== $column ) {
			return;
		}
		$product = wc_get_product( (int) $post_id );
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$meta = static fn( string $key ): string => (string) $product->get_meta( ProductFields::META[ $key ] );
		$mode = in_array( $meta( 'mode' ), array( 'own', 'off' ), true ) ? $meta( 'mode' ) : 'inherit';
		printf(
			'<div class="hidden perfmto-inline" id="perfmto_inline_%1$d" data-mode="%2$s" data-from="%3$s" data-to="%4$s" data-when="%5$s"></div>',
			(int) $post_id,
			esc_attr( $mode ),
			esc_attr( $meta( 'from' ) ),
			esc_attr( $meta( 'to' ) ),
			esc_attr( 'backorder' === $meta( 'when' ) ? 'backorder' : 'always' )
		);
		// Read the transient only after a save, so a plain list load adds no queries.
		if ( self::just_saved() ) {
			$errors = Settings::take_flash( 'post', (int) $post_id );
			if ( ! empty( $errors['perfmto_from'] ) ) {
				echo '<p class="perfmto-error">' . esc_html( $product->get_name() . ': ' . $errors['perfmto_from'] ) . '</p>';
			}
		}
	}

	/**
	 * Whether this request follows a bulk edit or is a Quick Edit row refresh.
	 */
	private static function just_saved(): bool {
		// phpcs:disable WordPress.Security.NonceVerification -- Only decides whether to show a message.
		return isset( $_GET['bulk_edit'] ) || isset( $_GET['updated'] )
			|| ( wp_doing_ajax() && isset( $_POST['action'] ) && 'inline-save' === $_POST['action'] );
		// phpcs:enable
	}

	/**
	 * Print Quick Edit's fields; the script fills them.
	 */
	public static function render_quick(): void {
		self::panel( false );
	}

	/**
	 * Print Bulk Edit's fields, all on "No change".
	 */
	public static function render_bulk(): void {
		self::panel( true );
	}

	/**
	 * Quick Edit save: the posted values replace the product's. Nothing posted (no script) changes nothing.
	 *
	 * @param WC_Product $product The product WooCommerce just saved.
	 */
	public static function save_quick( $product ): void {
		$in = self::posted();
		if ( self::editable( $product ) && in_array( $in['mode'], array( 'inherit', 'own', 'off' ), true ) ) {
			self::store( $product, $in['mode'], 'own' === $in['mode'] ? self::keep_stored( $product, $in ) : $in );
		}
	}

	/**
	 * Bulk Edit save: only fields not on "No change".
	 *
	 * @param WC_Product $product The product WooCommerce just saved.
	 */
	public static function save_bulk( $product ): void {
		if ( ! self::editable( $product ) ) {
			return;
		}
		$in   = self::posted();
		$mode = $in['mode'];
		if ( '' === $mode ) {
			// A rule is read only with mode own (F1), so numbers and "applies" elsewhere are ignored.
			if ( 'own' !== $product->get_meta( ProductFields::META['mode'] ) ) {
				return;
			}
			$mode = 'own';
		}
		if ( 'own' === $mode ) {
			$in = self::keep_stored( $product, $in );
		}
		if ( in_array( $mode, array( 'inherit', 'own', 'off' ), true ) ) {
			self::store( $product, $mode, $in );
		}
	}

	/**
	 * A blank field means no change: take the stored value when the product's stored mode is own. A blank "to" is kept
	 * only if it is not below the new "from"; otherwise F1's blank-to rule (to = from) applies.
	 *
	 * @param WC_Product           $product The product.
	 * @param array<string,string> $in      The posted values.
	 * @return array<string,string>
	 */
	private static function keep_stored( WC_Product $product, array $in ): array {
		if ( 'own' !== $product->get_meta( ProductFields::META['mode'] ) ) {
			return $in;
		}
		$stored = static fn( string $key ): string => (string) $product->get_meta( ProductFields::META[ $key ] );
		foreach ( array( 'from', 'when' ) as $key ) {
			if ( '' === $in[ $key ] ) {
				$in[ $key ] = $stored( $key );
			}
		}
		if ( '' === $in['to'] && is_numeric( $in['from'] ) && (int) $stored( 'to' ) >= (int) $in['from'] ) {
			$in['to'] = $stored( 'to' );
		}
		return $in;
	}

	/**
	 * Apply through F1's path and save; a failing rule is flashed and not saved.
	 *
	 * @param WC_Product           $product The product.
	 * @param string               $mode    inherit, own or off.
	 * @param array<string,string> $in      The values.
	 */
	private static function store( WC_Product $product, string $mode, array $in ): void {
		$error = ProductFields::apply( $product, $mode, $in );
		if ( '' !== $error ) {
			Settings::flash( 'post', $product->get_id(), array( 'perfmto_from' => $error ) );
			return;
		}
		$product->save();
	}

	/**
	 * Whether this is a product the user may edit (never a variation).
	 *
	 * @param mixed $product The object from the action.
	 * @phpstan-assert-if-true WC_Product $product
	 */
	private static function editable( $product ): bool {
		return $product instanceof WC_Product
			&& ! $product->is_type( 'variation' )
			&& current_user_can( 'edit_post', $product->get_id() );
	}

	/**
	 * The posted values, unslashed and sanitised.
	 *
	 * @return array<string,string>
	 */
	private static function posted(): array {
		$out = array();
		foreach ( array( 'mode', 'from', 'to', 'when' ) as $key ) {
			$name = 'perfmto_' . $key;
			// The Products list form uses GET for Bulk Edit, so read the request. WooCommerce verified its nonce; sanitised below.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$value       = isset( $_REQUEST[ $name ] ) && is_string( $_REQUEST[ $name ] ) ? wp_unslash( $_REQUEST[ $name ] ) : '';
			$out[ $key ] = trim( sanitize_text_field( $value ) );
		}
		return $out;
	}

	/**
	 * One panel's group of four fields.
	 *
	 * @param bool $bulk Whether this is Bulk Edit.
	 */
	private static function panel( bool $bulk ): void {
		$none = __( '— No change —', 'performant-made-to-order-for-woocommerce' );
		$when = array(
			'always'    => __( 'Always', 'performant-made-to-order-for-woocommerce' ),
			'backorder' => __( 'Only when on backorder', 'performant-made-to-order-for-woocommerce' ),
		);

		echo '<div class="inline-edit-group perfmto-inline-fields"><strong>' . esc_html__( 'Made to order', 'performant-made-to-order-for-woocommerce' ) . '</strong>';
		self::select(
			__( 'Made to order', 'performant-made-to-order-for-woocommerce' ),
			'perfmto_mode',
			array(
				''        => $none,
				'inherit' => __( 'Use the category or store setting', 'performant-made-to-order-for-woocommerce' ),
				'own'     => __( 'Set a making time', 'performant-made-to-order-for-woocommerce' ),
				'off'     => __( 'Not made to order', 'performant-made-to-order-for-woocommerce' ),
			)
		);
		self::number( __( 'From (working days)', 'performant-made-to-order-for-woocommerce' ), 'perfmto_from' );
		self::number( __( 'To (working days)', 'performant-made-to-order-for-woocommerce' ), 'perfmto_to' );
		self::select( __( 'Applies', 'performant-made-to-order-for-woocommerce' ), 'perfmto_when', $bulk ? array( '' => $none ) + $when : $when );
		echo '</div>';
	}

	/**
	 * One labelled number input.
	 *
	 * @param string $label The label.
	 * @param string $name  The field name.
	 */
	private static function number( string $label, string $name ): void {
		echo '<label><span class="title">' . esc_html( $label ) . '</span><span class="input-text-wrap"><input type="number" min="1" max="250" step="1" name="' . esc_attr( $name ) . '" value="" /></span></label>';
	}

	/**
	 * One labelled select.
	 *
	 * @param string               $label   The label.
	 * @param string               $name    The field name.
	 * @param array<string,string> $options Value to text.
	 */
	private static function select( string $label, string $name, array $options ): void {
		echo '<label><span class="title">' . esc_html( $label ) . '</span><span class="input-text-wrap"><select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '">' . esc_html( $text ) . '</option>';
		}
		echo '</select></span></label>';
	}
}
