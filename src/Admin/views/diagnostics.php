<?php
/**
 * "Copy diagnostics", the foot of the screen (SPEC §8 F8, CORE C8). A textarea to select all; no script.
 *
 * @package Performant\MadeToOrder
 *
 * @var string $diagnostics The text from Status::diagnostics_text().
 */

defined( 'ABSPATH' ) || exit;
?>
<h2><?php esc_html_e( 'Copy diagnostics', 'performant-made-to-order-for-woocommerce' ); ?></h2>
<p>
	<label for="perfmto-diagnostics"><?php esc_html_e( 'Diagnostics for support requests', 'performant-made-to-order-for-woocommerce' ); ?></label>
</p>
<textarea id="perfmto-diagnostics" class="large-text code" rows="20" readonly><?php echo esc_textarea( $diagnostics ); ?></textarea>
<p><?php esc_html_e( 'Select all the text in the box, copy it, and paste it into your support request.', 'performant-made-to-order-for-woocommerce' ); ?></p>
