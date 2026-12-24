import type { Locator, Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { LAB_HEADER, labClock } from './utils/lab';

// SPEC §8 F5: a block checkout of the Oak table records the estimate on the line and the order.
// The lab clock is W1's moment, Wed 2027-01-13 10:00 in store time.
test.use( { extraHTTPHeaders: { [ LAB_HEADER ]: '2027-01-13 10:00' } } );

test.describe( 'Recording the estimate at checkout', () => {
	let product = '';
	let lastMug = '';
	let backorderMug = '';
	// Every order this spec places, deleted in afterAll so later specs see the store as it was.
	const orders: string[] = [];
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
		// One in stock, estimate only on backorder: a line of 1 is not on backorder unless stock was already taken.
		lastMug = testsCli( 'wp wc product create --name="Last mug" --type=simple --regular_price=5 --manage_stock=true --stock_quantity=1 --backorders=notify --user=1 --porcelain' ).trim();
		testsCli( `wp post meta update ${ lastMug } _perfmto_mode own && wp post meta update ${ lastMug } _perfmto_from 5 && wp post meta update ${ lastMug } _perfmto_to 7 && wp post meta update ${ lastMug } _perfmto_when backorder` );
		// Positive control: out of stock, so the rule applies on backorder at the hook. Without it, "Last mug" having no estimate could be any failure.
		backorderMug = testsCli( 'wp wc product create --name="Backorder mug" --type=simple --regular_price=10 --manage_stock=true --stock_quantity=0 --backorders=notify --user=1 --porcelain' ).trim();
		testsCli( `wp post meta update ${ backorderMug } _perfmto_mode own && wp post meta update ${ backorderMug } _perfmto_from 10 && wp post meta update ${ backorderMug } _perfmto_to 10 && wp post meta update ${ backorderMug } _perfmto_when backorder` );
	} );

	test.afterAll( () => {
		testsCli( 'wp option delete perfmto_scan_probe || true' );
		for ( const order of orders ) {
			testsCli( `wp wc shop_order delete ${ order } --force=true --user=1 || true` );
		}
		for ( const id of [ product, lastMug, backorderMug ] ) {
			if ( id ) {
				testsCli( `wp post delete ${ id } --force || true` );
			}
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

	const place_order = async ( page: Page, productId: string ): Promise< string > => {
		await page.goto( `/?add-to-cart=${ productId }` );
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
		const id = testsCli( 'wp wc shop_order list --user=1 --field=id --per_page=1 --orderby=id --order=desc' ).trim();
		orders.push( id );
		return id;
	};

	const meta = ( id: string, key: string ): string => testsCli( `wp eval 'echo wc_get_order( ${ id } )->get_meta( "${ key }" );'` ).trim();

	test( 'stock is not yet reduced when the hook fires (SPEC §15 question 2)', async ( { page } ) => {
		const id = await place_order( page, lastMug );
		expect( meta( id, '_perfmto_ready_by' ) ).toBe( '' );
		// The same checkout of an out-of-stock product on backorder gets its estimate: the rule does apply in this run.
		const controlId = await place_order( page, backorderMug );
		expect( meta( controlId, '_perfmto_ready_by' ) ).toBe( '2027-01-27' );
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

	// SPEC §12 Must never 7: nothing of ours in the database or cookies holds a visitor's value.
	test( 'after a block checkout our options, user meta, order meta and cookies hold nothing about the visitor', async ( { page } ) => {
		const ours = [ '_perfmto_ready_by', '_perfmto_computed_at' ];
		const items = [ '_perfmto_from_date', '_perfmto_to_date', '_perfmto_days', '_perfmto_source' ];
		type Scan = { options: string[]; usermeta: string[]; order_meta: string[]; item_meta: string[] };
		const scan = (): Scan =>
			JSON.parse(
				testsCli(
					'wp eval-file wp-content/plugins/performant-made-to-order-for-woocommerce/tests/e2e/fixtures/visitor-scan.php shopper@example.com "1 Main Street" "M5V 2T6" 4165550100'
				)
			);

		// Positive control: the scan finds a visitor value we planted, so an empty result means something.
		testsCli( 'wp option add perfmto_scan_probe shopper@example.com' );
		expect( scan().options ).toContain( 'perfmto_scan_probe' );
		testsCli( 'wp option delete perfmto_scan_probe' );

		await place_order( page, product );
		const after = scan();
		expect( after.options ).toEqual( [] );
		expect( after.usermeta ).toEqual( [] );
		expect( after.order_meta.filter( ( key ) => ! ours.includes( key ) ) ).toEqual( [] );
		expect( after.item_meta.filter( ( key ) => ! items.includes( key ) ) ).toEqual( [] );

		const cookies = await page.context().cookies();
		expect( cookies.filter( ( cookie ) => cookie.name.includes( 'perfmto' ) ) ).toEqual( [] );
	} );
} );
