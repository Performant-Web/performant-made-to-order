import type { Locator, Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { LAB_HEADER, labClock } from './utils/lab';

// SPEC §8 F5: a block checkout of the Oak table records the estimate on the line and the order.
// The lab clock is W1's moment, Wed 2027-01-13 10:00 in store time.
test.use( { extraHTTPHeaders: { [ LAB_HEADER ]: '2027-01-13 10:00' } } );

test.describe( 'Recording the estimate at checkout', () => {
	let product = '';
	const saved: Record< string, string > = {};

	test.beforeAll( () => {
		labClock( 'on' );
		for ( const option of [ 'timezone_string', 'date_format', 'woocommerce_cod_settings' ] ) {
			saved[ option ] = testsCli( `wp option get ${ option }${ 'woocommerce_cod_settings' === option ? ' --format=json' : '' } || true` ).trim();
		}
		testsCli( 'wp option update timezone_string America/Toronto && wp option update date_format "F j, Y"' );
		testsCli( `wp option update woocommerce_cod_settings '{"enabled":"yes","title":"Cash on delivery","enable_for_virtual":"yes"}' --format=json` );
		product = testsCli( 'wp wc product create --name="Oak table" --type=simple --regular_price=10 --user=1 --porcelain' ).trim();
		testsCli( `wp post meta update ${ product } _perfmto_mode own && wp post meta update ${ product } _perfmto_from 5 && wp post meta update ${ product } _perfmto_to 7 && wp post meta update ${ product } _perfmto_when always` );
	} );

	test.afterAll( () => {
		if ( product ) {
			testsCli( `wp post delete ${ product } --force` );
		}
		for ( const [ option, value ] of Object.entries( saved ) ) {
			if ( 'woocommerce_cod_settings' === option ) {
				testsCli( value ? `wp option update ${ option } '${ value }' --format=json` : `wp option delete ${ option }` );
			} else {
				testsCli( `wp option update ${ option } "${ value }"` );
			}
		}
		labClock( 'off' );
	} );

	// A shopper's saved address collapses the form after the first order, so fill only what is shown.
	const fill_if_shown = async ( field: Locator, value: string ): Promise< void > => {
		if ( await field.isVisible() ) {
			await field.fill( value );
		}
	};

	const place_order = async ( page: Page, id: string ): Promise< string > => {
		await page.goto( `/?add-to-cart=${ id }` );
		await page.goto( '/checkout/' );
		await page.getByLabel( 'Email address' ).fill( 'shopper@example.com' );
		const country = page.getByLabel( 'Country/Region' );
		if ( await country.isVisible() ) {
			await country.selectOption( 'CA' );
		}
		await fill_if_shown( page.getByLabel( 'First name' ), 'Pat' );
		await fill_if_shown( page.getByLabel( 'Last name' ), 'Shopper' );
		await fill_if_shown( page.getByRole( 'textbox', { name: 'Address', exact: true } ), '1 Main Street' );
		await fill_if_shown( page.getByLabel( 'City' ), 'Toronto' );
		const province = page.getByLabel( 'Province' );
		if ( await province.isVisible() ) {
			await province.selectOption( 'ON' );
		}
		await fill_if_shown( page.getByLabel( /Postal code|ZIP/i ), 'M5V 2T6' );
		await fill_if_shown( page.getByLabel( 'Phone', { exact: false } ), '4165550100' );
		await page.getByRole( 'button', { name: 'Place Order' } ).click();
		await expect( page ).toHaveURL( /order-received/ );
		return testsCli( 'wp wc shop_order list --user=1 --field=id --per_page=1 --orderby=id --order=desc' ).trim();
	};

	const meta = ( id: string, key: string ): string => testsCli( `wp eval 'echo wc_get_order( ${ id } )->get_meta( "${ key }" );'` ).trim();

	test( 'stock is not yet reduced when the hook fires (SPEC §15 question 2)', async ( { page } ) => {
		// One in stock, estimate only on backorder: a line of 1 is not on backorder unless stock was already taken.
		const single = testsCli( 'wp wc product create --name="Last mug" --type=simple --regular_price=5 --manage_stock=true --stock_quantity=1 --backorders=notify --user=1 --porcelain' ).trim();
		testsCli( `wp post meta update ${ single } _perfmto_mode own && wp post meta update ${ single } _perfmto_from 5 && wp post meta update ${ single } _perfmto_to 7 && wp post meta update ${ single } _perfmto_when backorder` );
		const id = await place_order( page, single );
		expect( meta( id, '_perfmto_ready_by' ) ).toBe( '' );
		testsCli( `wp post delete ${ single } --force` );
	} );

	test( 'a block checkout stores the line and order estimates and one private note', async ( { page } ) => {
		const id = await place_order( page, product );
		expect( meta( id, '_perfmto_ready_by' ) ).toBe( '2027-01-22' );
		const line = testsCli( `wp eval '$o = wc_get_order( ${ id } ); foreach ( $o->get_items() as $i ) { echo $i->get_meta( "_perfmto_from_date" ), "|", $i->get_meta( "_perfmto_to_date" ), "|", $i->get_meta( "_perfmto_days" ), "|", $i->get_meta( "_perfmto_source" ); }'` ).trim();
		expect( line ).toBe( '2027-01-20|2027-01-22|5-7|product' );
		const notes = testsCli( `wp eval 'foreach ( wc_get_order_notes( array( "order_id" => ${ id } ) ) as $n ) { echo $n->customer_note ? "CUSTOMER " : "", $n->content, "\\n"; }'` );
		expect( notes.match( /Made to order estimates shown at checkout/g ) ).toHaveLength( 1 );
		expect( notes ).not.toContain( 'CUSTOMER Made to order' );
	} );
} );
