/**
 * The whole-order row in the Cart and Checkout blocks (SPEC §8 F10, §15 question 11).
 *
 * Fills WooCommerce's order-meta slot under the totals with the label and value the Store API cart answer
 * already carries as `extensions[ 'performant-mto' ]`. Text only; nothing when the data is absent.
 */
( function ( wp, wc ) {
	if ( ! wp || ! wp.plugins || ! wc || ! wc.blocksCheckout || ! wc.blocksComponents ) {
		return;
	}
	var el = wp.element.createElement;
	var components = wc.blocksComponents;
	var OrderMeta = wc.blocksCheckout.ExperimentalOrderMeta;

	function text( value ) {
		return typeof value === 'string' && value !== '' ? value : null;
	}

	function Row( props ) {
		var data = ( props.extensions && props.extensions[ 'performant-mto' ] ) || {};
		var label = text( data.label );
		var value = text( data.value );
		if ( ! label || ! value ) {
			return null;
		}
		// TotalsItem shows a value only when it is an element (numbers become prices), so wrap the date.
		return el(
			components.TotalsWrapper,
			{ className: 'perfmto-order-line' },
			el( components.TotalsItem, { label: label, value: el( 'span', null, value ) } )
		);
	}

	wp.plugins.registerPlugin( 'performant-mto-order-line', {
		scope: 'woocommerce-checkout',
		render: function () {
			return el( OrderMeta, null, el( Row ) );
		},
	} );
} )( window.wp, window.wc );
