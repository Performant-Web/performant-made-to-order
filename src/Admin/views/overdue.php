<?php
/**
 * "Overdue orders", included by the settings form under the screen's title, above the form (SPEC §8 F7). Read only.
 *
 * @package Performant\MadeToOrder
 *
 * @var array{orders: WC_Order[], total: int} $overdue From Overdue::find().
 */

use Performant\MadeToOrder\Overdue;
use Performant\MadeToOrder\Wording;

defined( 'ABSPATH' ) || exit;

if ( ! $overdue['orders'] ) {
	return;
}
$perfmto_more = $overdue['total'] - Overdue::LIMIT;
?>
<div class="perfmto-overdue">
	<h2><?php esc_html_e( 'Overdue orders', 'performant-made-to-order-for-woocommerce' ); ?></h2>
	<table class="widefat striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Order', 'performant-made-to-order-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Placed', 'performant-made-to-order-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Ready to ship (est.)', 'performant-made-to-order-for-woocommerce' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Customer', 'performant-made-to-order-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $overdue['orders'] as $perfmto_order ) : ?>
				<?php $perfmto_placed = $perfmto_order->get_date_created(); ?>
				<tr>
					<td><a href="<?php echo esc_url( $perfmto_order->get_edit_order_url() ); ?>"><?php echo esc_html( '#' . $perfmto_order->get_order_number() ); ?></a></td>
					<td><?php echo esc_html( $perfmto_placed ? Wording::date( (string) wp_date( 'Y-m-d', $perfmto_placed->getTimestamp() ) ) : '' ); ?></td>
					<td><?php echo esc_html( Wording::date( (string) $perfmto_order->get_meta( '_perfmto_ready_by' ) ) ); ?></td>
					<td><?php echo esc_html( Overdue::customer( $perfmto_order ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
	<?php if ( $perfmto_more > 0 ) : ?>
		<p>
			<?php
			/* translators: %s: how many more overdue orders there are than the 20 listed. */
			echo esc_html( sprintf( _n( '%s more', '%s more', $perfmto_more, 'performant-made-to-order-for-woocommerce' ), number_format_i18n( $perfmto_more ) ) );
			?>
		</p>
	<?php endif; ?>
</div>
