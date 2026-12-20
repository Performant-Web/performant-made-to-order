<?php
/**
 * "Check a date", included by Admin\Screen::render() (SPEC §8 F8). A GET form; it changes nothing.
 *
 * @package Performant\MadeToOrder
 *
 * @var array<string,mixed> $check From Screen::check_result().
 */

use Performant\MadeToOrder\Admin\Screen;

defined( 'ABSPATH' ) || exit;

$perfmto_v = $check['values'];
$perfmto_e = $check['errors'];
?>
<div class="wrap">
	<h2><?php esc_html_e( 'Check a date', 'performant-made-to-order-for-woocommerce' ); ?></h2>
	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="<?php echo esc_attr( Screen::SLUG ); ?>">
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="perfmto-check-date"><?php esc_html_e( 'Date', 'performant-made-to-order-for-woocommerce' ); ?></label></th>
				<td>
					<input type="date" id="perfmto-check-date" name="perfmto_check_date" value="<?php echo esc_attr( $perfmto_v['date'] ); ?>"<?php echo isset( $perfmto_e['date'] ) ? ' aria-describedby="perfmto-check-error-date"' : ''; ?>>
					<?php if ( isset( $perfmto_e['date'] ) ) : ?>
						<p class="description perfmto-error" id="perfmto-check-error-date" role="alert"><?php echo esc_html( $perfmto_e['date'] ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="perfmto-check-time"><?php esc_html_e( 'Time', 'performant-made-to-order-for-woocommerce' ); ?></label></th>
				<td>
					<input type="time" step="60" id="perfmto-check-time" name="perfmto_check_time" value="<?php echo esc_attr( $perfmto_v['time'] ); ?>"<?php echo isset( $perfmto_e['time'] ) ? ' aria-describedby="perfmto-check-error-time"' : ''; ?>>
					<?php if ( isset( $perfmto_e['time'] ) ) : ?>
						<p class="description perfmto-error" id="perfmto-check-error-time" role="alert"><?php echo esc_html( $perfmto_e['time'] ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="perfmto-check-from"><?php esc_html_e( 'Making time, working days', 'performant-made-to-order-for-woocommerce' ); ?></label></th>
				<td>
					<input type="number" min="1" max="250" step="1" id="perfmto-check-from" name="perfmto_check_from" value="<?php echo esc_attr( $perfmto_v['from'] ); ?>"<?php echo isset( $perfmto_e['rule'] ) ? ' aria-describedby="perfmto-check-error-rule"' : ''; ?>>
					<label for="perfmto-check-to"><?php esc_html_e( 'to', 'performant-made-to-order-for-woocommerce' ); ?></label>
					<input type="number" min="1" max="250" step="1" id="perfmto-check-to" name="perfmto_check_to" value="<?php echo esc_attr( $perfmto_v['to'] ); ?>">
					<?php if ( isset( $perfmto_e['rule'] ) ) : ?>
						<p class="description perfmto-error" id="perfmto-check-error-rule" role="alert"><?php echo esc_html( $perfmto_e['rule'] ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php submit_button( __( 'Check', 'performant-made-to-order-for-woocommerce' ), 'secondary' ); ?>
	</form>
	<?php if ( '' !== $check['failure'] ) : ?>
		<p role="alert"><?php echo esc_html( $check['failure'] ); ?></p>
	<?php elseif ( $check['lines'] ) : ?>
		<?php /* translators: %s: a date. */ ?>
		<p><?php echo esc_html( sprintf( __( 'Earliest: %s', 'performant-made-to-order-for-woocommerce' ), $check['earliest'] ) ); ?></p>
		<?php /* translators: %s: a date. */ ?>
		<p><?php echo esc_html( sprintf( __( 'Latest: %s', 'performant-made-to-order-for-woocommerce' ), $check['latest'] ) ); ?></p>
		<?php /* translators: %s: a making time such as "5 to 7 working days". */ ?>
		<p><?php echo esc_html( sprintf( __( 'Count: %s', 'performant-made-to-order-for-woocommerce' ), $check['count'] ) ); ?></p>
		<ul>
			<?php foreach ( $check['lines'] as $perfmto_line ) : ?>
				<li><?php echo esc_html( $perfmto_line ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
