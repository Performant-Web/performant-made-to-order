<?php
/**
 * The settings form, included by Admin\Screen::render().
 *
 * @package Performant\MadeToOrder
 *
 * @var array<string,mixed> $view settings, errors, failed, stored, saved.
 * @var array{colour:string,text:string,link:string,label:string} $header From Status::header(), for views/status-header.php.
 * @var array{orders: WC_Order[], total: int} $overdue From Overdue::find(), for views/overdue.php.
 */

use Performant\MadeToOrder\Admin\Screen;
use Performant\MadeToOrder\ClosedDates;
use Performant\MadeToOrder\Settings;
use Performant\MadeToOrder\Wording;

defined( 'ABSPATH' ) || exit;

global $wp_locale;
$perfmto_s      = $view['settings'];
$perfmto_errors = $view['errors'];
$perfmto_failed = $view['failed'];
$perfmto_stored = $view['stored'];
$perfmto_domain = 'performant-made-to-order-for-woocommerce';

/**
 * Print a field's error, if any.
 *
 * @param array<string,string> $errors Errors by field.
 * @param string               $key    Field key.
 */
$perfmto_error = static function ( array $errors, string $key ): void {
	if ( isset( $errors[ $key ] ) ) {
		printf( '<p class="description perfmto-error" id="perfmto-error-%s" role="alert">%s</p>', esc_attr( $key ), esc_html( $errors[ $key ] ) );
	}
};
$perfmto_aria  = static function ( array $errors, string $key ): string {
	return isset( $errors[ $key ] ) ? ' aria-describedby="perfmto-error-' . esc_attr( $key ) . '"' : '';
};

$perfmto_rows = array();
foreach ( $perfmto_stored as $perfmto_entry ) {
	$perfmto_rows[] = array(
		'from'   => (string) ( $perfmto_entry['from'] ?? '' ),
		'to'     => (string) ( $perfmto_entry['to'] ?? '' ),
		'yearly' => ! empty( $perfmto_entry['yearly'] ),
		'error'  => '',
	);
}
foreach ( $perfmto_failed as $perfmto_item ) {
	$perfmto_rows[] = array_merge(
		array(
			'from'   => '',
			'to'     => '',
			'yearly' => false,
		),
		(array) ( $perfmto_item['row'] ?? array() ),
		array( 'error' => (string) ( $perfmto_item['error'] ?? '' ) )
	);
}
$perfmto_empty = max( 0, min( 3, ClosedDates::MAX - count( $perfmto_rows ) ) );
for ( $perfmto_i = 0; $perfmto_i < $perfmto_empty; $perfmto_i++ ) {
	$perfmto_rows[] = array(
		'from'   => '',
		'to'     => '',
		'yearly' => false,
		'error'  => '',
	);
}
$perfmto_text = '' === (string) $perfmto_s['product_text'] ? Wording::default_product_text() : (string) $perfmto_s['product_text'];
$perfmto_cart = '' === (string) $perfmto_s['cart_label'] ? Wording::default_cart_label() : (string) $perfmto_s['cart_label'];
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Made to Order', 'performant-made-to-order-for-woocommerce' ); ?></h1>

	<?php require __DIR__ . '/status-header.php'; ?>

	<?php if ( $view['saved'] ) : ?>
		<?php if ( $perfmto_errors || $perfmto_failed ) : ?>
			<div class="notice notice-error" data-perfmto-notice><p><?php esc_html_e( 'Some settings were not saved. See the messages below.', 'performant-made-to-order-for-woocommerce' ); ?></p></div>
		<?php else : ?>
			<div class="notice notice-success" data-perfmto-notice><p><?php esc_html_e( 'Settings saved.', 'performant-made-to-order-for-woocommerce' ); ?></p></div>
		<?php endif; ?>
	<?php endif; ?>

	<?php require __DIR__ . '/overdue.php'; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( Screen::ACTION ); ?>">
		<?php wp_nonce_field( Screen::ACTION ); ?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Working days', 'performant-made-to-order-for-woocommerce' ); ?></th>
				<td>
					<fieldset<?php echo $perfmto_aria( $perfmto_errors, 'weekdays' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
						<?php foreach ( array( 1, 2, 3, 4, 5, 6, 7 ) as $perfmto_day ) : ?>
							<label><input type="checkbox" name="perfmto[weekdays][<?php echo (int) $perfmto_day; ?>]" value="1" <?php checked( ! empty( $perfmto_s['weekdays'][ $perfmto_day ] ) ); ?>> <?php echo esc_html( $wp_locale->get_weekday( $perfmto_day % 7 ) ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
					<?php $perfmto_error( $perfmto_errors, 'weekdays' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="perfmto-cutoff"><?php esc_html_e( 'Cut-off time', 'performant-made-to-order-for-woocommerce' ); ?></label></th>
				<td>
					<select id="perfmto-cutoff" name="perfmto[cutoff]">
						<option value="" <?php selected( (string) $perfmto_s['cutoff'], '' ); ?>><?php esc_html_e( 'None', 'performant-made-to-order-for-woocommerce' ); ?></option>
						<?php foreach ( Settings::cutoff_choices() as $perfmto_time ) : ?>
							<option value="<?php echo esc_attr( $perfmto_time ); ?>" <?php selected( (string) $perfmto_s['cutoff'], $perfmto_time ); ?>><?php echo esc_html( $perfmto_time ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Closed dates', 'performant-made-to-order-for-woocommerce' ); ?></th>
				<td>
					<style>
						@media screen and (max-width: 782px) {
							.perfmto-closed-table thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
							.perfmto-closed-table, .perfmto-closed-table tbody, .perfmto-closed-table tr, .perfmto-closed-table td { display: block; box-sizing: border-box; max-width: 100%; }
							.perfmto-closed-table td[data-label]::before { content: attr(data-label); display: block; font-weight: 600; margin-bottom: 2px; }
							.perfmto-closed-table td[data-label] { padding: 4px 0; }
							.perfmto-closed-table tr { margin-bottom: 12px; }
						}
					</style>
					<table class="perfmto-closed-table">
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'From', 'performant-made-to-order-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'To (optional)', 'performant-made-to-order-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Every year', 'performant-made-to-order-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Remove', 'performant-made-to-order-for-woocommerce' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $perfmto_rows as $perfmto_n => $perfmto_row ) : ?>
							<tr>
								<td data-label="<?php esc_attr_e( 'From', 'performant-made-to-order-for-woocommerce' ); ?>"><input type="date" name="perfmto[closed][<?php echo (int) $perfmto_n; ?>][from]" value="<?php echo esc_attr( $perfmto_row['from'] ); ?>" aria-label="<?php esc_attr_e( 'From', 'performant-made-to-order-for-woocommerce' ); ?>"<?php echo $perfmto_row['error'] ? ' aria-describedby="perfmto-closed-error-' . (int) $perfmto_n . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput ?>></td>
								<td data-label="<?php esc_attr_e( 'To (optional)', 'performant-made-to-order-for-woocommerce' ); ?>"><input type="date" name="perfmto[closed][<?php echo (int) $perfmto_n; ?>][to]" value="<?php echo esc_attr( $perfmto_row['to'] ); ?>" aria-label="<?php esc_attr_e( 'To (optional)', 'performant-made-to-order-for-woocommerce' ); ?>"></td>
								<td data-label="<?php esc_attr_e( 'Every year', 'performant-made-to-order-for-woocommerce' ); ?>"><input type="checkbox" name="perfmto[closed][<?php echo (int) $perfmto_n; ?>][yearly]" value="1" <?php checked( ! empty( $perfmto_row['yearly'] ) ); ?> aria-label="<?php esc_attr_e( 'Every year', 'performant-made-to-order-for-woocommerce' ); ?>"></td>
								<td data-label="<?php esc_attr_e( 'Remove', 'performant-made-to-order-for-woocommerce' ); ?>"><input type="checkbox" name="perfmto[closed][<?php echo (int) $perfmto_n; ?>][remove]" value="1" aria-label="<?php esc_attr_e( 'Remove', 'performant-made-to-order-for-woocommerce' ); ?>"></td>
							</tr>
							<?php if ( $perfmto_row['error'] ) : ?>
								<tr><td colspan="4"><p class="description perfmto-error" id="perfmto-closed-error-<?php echo (int) $perfmto_n; ?>" role="alert"><?php echo esc_html( $perfmto_row['error'] ); ?></p></td></tr>
							<?php endif; ?>
						<?php endforeach; ?>
						</tbody>
					</table>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="perfmto-default-from"><?php esc_html_e( 'Store default', 'performant-made-to-order-for-woocommerce' ); ?></label></th>
				<td>
					<input type="number" id="perfmto-default-from" name="perfmto[default_from]" min="1" max="250" step="1" value="<?php echo esc_attr( (string) $perfmto_s['default_from'] ); ?>"<?php echo $perfmto_aria( $perfmto_errors, 'default_from' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
					<label for="perfmto-default-to"><?php esc_html_e( 'to', 'performant-made-to-order-for-woocommerce' ); ?></label>
					<input type="number" id="perfmto-default-to" name="perfmto[default_to]" min="1" max="250" step="1" value="<?php echo esc_attr( (string) $perfmto_s['default_to'] ); ?>">
					<?php esc_html_e( 'working days', 'performant-made-to-order-for-woocommerce' ); ?>
					<select name="perfmto[default_when]" aria-label="<?php esc_attr_e( 'When it applies', 'performant-made-to-order-for-woocommerce' ); ?>">
						<option value="always" <?php selected( $perfmto_s['default_when'], 'always' ); ?>><?php esc_html_e( 'Always', 'performant-made-to-order-for-woocommerce' ); ?></option>
						<option value="backorder" <?php selected( $perfmto_s['default_when'], 'backorder' ); ?>><?php esc_html_e( 'Only when on backorder', 'performant-made-to-order-for-woocommerce' ); ?></option>
					</select>
					<?php $perfmto_error( $perfmto_errors, 'default_from' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="perfmto-product-text"><?php esc_html_e( 'Product page text', 'performant-made-to-order-for-woocommerce' ); ?></label></th>
				<td>
					<input type="text" class="large-text" id="perfmto-product-text" name="perfmto[product_text]" value="<?php echo esc_attr( $perfmto_text ); ?>"<?php echo $perfmto_aria( $perfmto_errors, 'product_text' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
					<?php $perfmto_error( $perfmto_errors, 'product_text' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="perfmto-cart-label"><?php esc_html_e( 'Cart label', 'performant-made-to-order-for-woocommerce' ); ?></label></th>
				<td>
					<input type="text" id="perfmto-cart-label" name="perfmto[cart_label]" maxlength="60" value="<?php echo esc_attr( $perfmto_cart ); ?>"<?php echo $perfmto_aria( $perfmto_errors, 'cart_label' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
					<?php $perfmto_error( $perfmto_errors, 'cart_label' ); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Options', 'performant-made-to-order-for-woocommerce' ); ?></th>
				<td>
					<label><input type="checkbox" name="perfmto[auto_place]" value="1" <?php checked( ! empty( $perfmto_s['auto_place'] ) ); ?>> <?php esc_html_e( 'Show on product pages automatically', 'performant-made-to-order-for-woocommerce' ); ?></label><br>
					<label><input type="checkbox" name="perfmto[auto_place_archive]" value="1" <?php checked( ! empty( $perfmto_s['auto_place_archive'] ) ); ?>> <?php esc_html_e( 'Show on shop and category pages', 'performant-made-to-order-for-woocommerce' ); ?></label><br>
					<label><input type="checkbox" name="perfmto[show_on_orders]" value="1" <?php checked( ! empty( $perfmto_s['show_on_orders'] ) ); ?>> <?php esc_html_e( "Show the estimate on the customer's order and in WooCommerce's order emails", 'performant-made-to-order-for-woocommerce' ); ?></label><br>
					<label><input type="checkbox" name="perfmto[show_order_line]" value="1" <?php checked( ! empty( $perfmto_s['show_order_line'] ) ); ?>> <?php esc_html_e( 'Show one date for the whole order in the cart and checkout', 'performant-made-to-order-for-woocommerce' ); ?></label><br>
					<label><input type="checkbox" name="perfmto[keep_data]" value="1" <?php checked( Settings::keep_data() ); ?>> <?php esc_html_e( 'Keep data when the plugin is deleted', 'performant-made-to-order-for-woocommerce' ); ?></label>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Save changes', 'performant-made-to-order-for-woocommerce' ) ); ?>
	</form>
</div>
