<?php
/**
 * One ready-to-ship date for the whole order in the cart and checkout (SPEC §8 F10, §9).
 *
 * @package Performant\MadeToOrder
 */

namespace Performant\MadeToOrder\Cart;

use Automattic\WooCommerce\Blocks\Integrations\IntegrationInterface;
use Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\Wording;

/**
 * Prints the row in the classic totals tables and gives the Store API cart response the same label and value.
 * The date is the latest of the items' "to" dates, from the estimates ItemData already worked out.
 * As a block integration it hands the Cart and Checkout blocks the small script that shows that data.
 */
class OrderLine implements IntegrationInterface {

	/**
	 * The Store API extension namespace the block script reads.
	 */
	const STORE_API_NAMESPACE = 'performant-mto';

	/**
	 * The block script's handle.
	 */
	const SCRIPT_HANDLE = 'perfmto-cart-order-line';

	/**
	 * Hook the classic rows and the Store API data.
	 */
	public static function register(): void {
		// Just before the Total row, so the date reads as part of the order summary (§15 question 11).
		add_action( 'woocommerce_cart_totals_before_order_total', array( self::class, 'render' ) );
		add_action( 'woocommerce_review_order_before_order_total', array( self::class, 'render' ) );

		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_store_api();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( self::class, 'register_store_api' ) );
		}

		// Each block's registry is built with its block type; the script loads only where the block renders.
		add_action( 'woocommerce_blocks_cart_block_registration', array( self::class, 'register_integration' ) );
		add_action( 'woocommerce_blocks_checkout_block_registration', array( self::class, 'register_integration' ) );
	}

	/**
	 * Give a Cart or Checkout block the script, only while the setting is on (§10: no script while off).
	 *
	 * @param IntegrationRegistry $registry The block's integration registry.
	 */
	public static function register_integration( IntegrationRegistry $registry ): void {
		if ( empty( Settings::get()['show_order_line'] ) ) {
			return;
		}
		if ( ! $registry->is_registered( self::STORE_API_NAMESPACE ) ) {
			$registry->register( new self() );
		}
	}

	/**
	 * The integration's name (IntegrationInterface).
	 */
	public function get_name(): string {
		return self::STORE_API_NAMESPACE;
	}

	/**
	 * Register the script; the block's own script lists it as a dependency, so it loads with the block only.
	 */
	public function initialize(): void {
		if ( wp_script_is( self::SCRIPT_HANDLE, 'registered' ) ) {
			return;
		}
		$asset = include PERFMTO_DIR . '/assets/cart-order-line/index.asset.php';
		/**
		 * The plugin's own URL for the script, never empty.
		 *
		 * @var non-empty-string $src
		 */
		$src = plugins_url( 'assets/cart-order-line/index.js', PERFMTO_FILE );
		wp_register_script( self::SCRIPT_HANDLE, $src, $asset['dependencies'], $asset['version'], true );
	}

	/**
	 * The front-end script handles (IntegrationInterface).
	 *
	 * @return string[]
	 */
	public function get_script_handles(): array {
		return array( self::SCRIPT_HANDLE );
	}

	/**
	 * No editor script: the editor's preview cart has no estimates (IntegrationInterface).
	 *
	 * @return string[]
	 */
	public function get_editor_script_handles(): array {
		return array();
	}

	/**
	 * No script data: the script reads only the Store API answer the blocks already hold (IntegrationInterface).
	 *
	 * @return array<string,mixed>
	 */
	public function get_script_data(): array {
		return array();
	}

	/**
	 * Add our data to the Store API's cart response.
	 */
	public static function register_store_api(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) || ! class_exists( CartSchema::class ) ) {
			return;
		}
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => self::STORE_API_NAMESPACE,
				'data_callback'   => array( self::class, 'store_api_data' ),
				'schema_callback' => array( self::class, 'store_api_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * The row's label and value, or null when no row shows: the setting off, outside the cart and checkout,
	 * or fewer than two items with an estimate.
	 *
	 * @return array{label:string,value:string}|null
	 */
	public static function row(): ?array {
		if ( empty( Settings::get()['show_order_line'] ) || ! ItemData::in_context() ) {
			return null;
		}
		$estimates = ItemData::estimates_for_cart();
		if ( count( $estimates ) < 2 ) {
			return null;
		}
		return array(
			/* translators: %s: the cart label, such as "Estimated ready to ship". */
			'label' => sprintf( __( '%s (all made-to-order items)', 'performant-made-to-order-for-woocommerce' ), Wording::cart_label() ),
			'value' => Wording::date( max( array_column( $estimates, 'latest' ) ) ),
		);
	}

	/**
	 * Print the classic totals row.
	 */
	public static function render(): void {
		$row = self::row();
		if ( null === $row ) {
			return;
		}
		printf(
			'<tr class="perfmto-order-line"><th>%1$s</th><td data-title="%2$s">%3$s</td></tr>',
			esc_html( $row['label'] ),
			esc_attr( $row['label'] ),
			esc_html( $row['value'] )
		);
	}

	/**
	 * The Store API cart response's extension data: the row, or an empty array when no row shows.
	 *
	 * @return array<string,string>
	 */
	public static function store_api_data(): array {
		return self::row() ?? array();
	}

	/**
	 * The extension data's schema: two read-only strings.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function store_api_schema(): array {
		$field = array(
			'type'     => 'string',
			'context'  => array( 'view', 'edit' ),
			'readonly' => true,
		);
		return array(
			'label' => array( 'description' => __( 'The whole-order label.', 'performant-made-to-order-for-woocommerce' ) ) + $field,
			'value' => array( 'description' => __( 'The whole order\'s estimated ready-to-ship date.', 'performant-made-to-order-for-woocommerce' ) ) + $field,
		);
	}
}
