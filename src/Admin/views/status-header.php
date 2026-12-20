<?php
/**
 * The status header (SPEC §8 F7), included by the settings form above everything else.
 *
 * @package Performant\MadeToOrder
 *
 * @var array{colour:string,text:string,link:string,label:string} $header From Status::header().
 */

defined( 'ABSPATH' ) || exit;

$perfmto_classes = array(
	'red'   => 'notice-error',
	'amber' => 'notice-warning',
	'green' => 'notice-success',
	'grey'  => 'notice-info',
);
?>
<div class="notice <?php echo esc_attr( $perfmto_classes[ $header['colour'] ] ?? 'notice-info' ); ?> inline perfmto-status" data-perfmto-notice>
	<p>
		<?php echo esc_html( $header['text'] ); ?>
		<?php if ( '' !== $header['link'] ) : ?>
			<a href="<?php echo esc_url( $header['link'] ); ?>"><?php echo esc_html( $header['label'] ); ?></a>
		<?php endif; ?>
	</p>
</div>
