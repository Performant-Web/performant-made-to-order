import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';
import { classicTheme } from './utils/lab';

// SPEC §8 F6: the estimate under the line on the admin order screen, and on the customer's order when switched on.
test.describe( 'The estimate on an order', () => {
	let order = '';
	let user = '';
	const saved: Record< string, string > = {};

	test.beforeAll( () => {
		for ( const option of [ 'timezone_string', 'date_format', 'perfmto_settings' ] ) {
			saved[ option ] = testsCli( `wp option get ${ option }${ 'perfmto_settings' === option ? ' --format=json' : '' } || true` ).trim();
		}
		testsCli( `wp option update timezone_string America/Toronto && wp option update date_format 'F j, Y' && wp eval 'update_option( "perfmto_settings", array_merge( (array) get_option( "perfmto_settings", array() ), array( "show_on_orders" => false ) ) );'` );
		user = testsCli( 'wp user create orders-shopper orders-shopper@example.com --role=customer --user_pass=shopper-pass-123 --porcelain' ).trim();
		const product = testsCli( 'wp wc product create --name="Oak table" --type=simple --regular_price=10 --user=1 --porcelain' ).trim();
		order = testsCli(
			`wp eval '$o = wc_create_order( array( "customer_id" => ${ user }, "status" => "processing" ) ); $o->add_product( wc_get_product( ${ product } ), 1 ); $o->calculate_totals(); foreach ( $o->get_items() as $i ) { $i->update_meta_data( "_perfmto_from_date", "2027-01-20" ); $i->update_meta_data( "_perfmto_to_date", "2027-01-22" ); $i->update_meta_data( "_perfmto_days", "5-7" ); $i->update_meta_data( "_perfmto_source", "product" ); $i->save(); } $o->save(); echo $o->get_id();'`
		).trim();
	} );

	test.afterAll( () => {
		testsCli( `wp post delete ${ order } --force || true; wp user delete ${ user } --yes || true` );
		testsCli( 'wp post list --post_type=product --name=oak-table --field=ID | xargs -r wp post delete --force' );
		for ( const [ option, value ] of Object.entries( saved ) ) {
			if ( 'perfmto_settings' === option ) {
				testsCli( value ? `wp option update ${ option } '${ value }' --format=json` : `wp option delete ${ option }` );
			} else {
				testsCli( `wp option update ${ option } '${ value }'` );
			}
		}
	} );

	test( 'the order screen shows the line, and My Account shows it only when switched on', async ( { page, admin } ) => {
		await page.goto( `/wp-admin/post.php?post=${ order }&action=edit` );
		if ( ! ( await page.locator( '.perfmto-estimate' ).count() ) ) {
			await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ order }` );
		}
		await expect( page.locator( '.perfmto-estimate' ) ).toHaveText( 'Estimated ready to ship (at checkout): January 20, 2027 – January 22, 2027' );
		await expect( page.locator( '#order_line_items' ) ).not.toContainText( '_perfmto' );

		await page.context().clearCookies();
		await submitLoginForm( page, 'orders-shopper', 'shopper-pass-123' );
		await page.goto( `/my-account/view-order/${ order }/` );
		await expect( page.getByText( 'Estimated ready to ship:' ) ).toHaveCount( 0 );

		testsCli( `wp eval 'update_option( "perfmto_settings", array_merge( (array) get_option( "perfmto_settings", array() ), array( "show_on_orders" => true ) ) );'` );
		await page.goto( `/my-account/view-order/${ order }/` );
		await expect( page.getByText( 'Estimated ready to ship: January 20, 2027 – January 22, 2027' ) ).toBeVisible();
		void admin;
	} );
	test( 'the order-received page shows the line once, in the block theme and the classic theme, only when switched on', async ( { page } ) => {
		const setting = ( on: boolean ) => testsCli( `wp eval 'update_option( "perfmto_settings", array_merge( (array) get_option( "perfmto_settings", array() ), array( "show_on_orders" => ${ on ? 'true' : 'false' } ) ) );'` );
		const line = 'Estimated ready to ship: January 20, 2027 – January 22, 2027';
		// Give the order to the administrator, so WooCommerce shows its details without the guest email check.
		const key = testsCli( `wp eval '$o = wc_get_order( ${ order } ); $o->set_customer_id( 1 ); $o->save(); echo $o->get_order_key();'` ).trim();
		const url = `/checkout/order-received/${ order }/?key=${ key }`;
		const ours = () => page.getByText( 'Estimated ready to ship:' );

		setting( true );
		await page.goto( url );
		await expect( page.getByText( line ) ).toHaveCount( 1 );

		setting( false );
		await page.goto( url );
		await expect( ours() ).toHaveCount( 0 );

		setting( true );
		const previous = classicTheme( 'on' );
		try {
			await page.goto( url );
			await expect( page.getByText( line ) ).toHaveCount( 1 );
		} finally {
			classicTheme( 'off', previous );
		}
	} );
} );
