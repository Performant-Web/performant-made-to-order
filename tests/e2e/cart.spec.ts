import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { LAB_HEADER, labClock } from './utils/lab';

// SPEC §8 F4: the estimate beside each cart and checkout item; nothing in the header's mini-cart.
// The lab clock is W1's moment, Wed 2027-01-13 10:00 in store time.
test.use( { extraHTTPHeaders: { [ LAB_HEADER ]: '2027-01-13 10:00' } } );

const LABEL = 'Estimated ready to ship';
const VALUE = 'January 20, 2027 – January 22, 2027';

test.describe( 'Cart and checkout item data', () => {
	let product = '';
	const pages: string[] = [];
	const saved: Record< string, string > = {};

	const page_with = ( title: string, content: string ): string => {
		const id = testsCli( `wp post create --post_type=page --post_status=publish --post_title="${ title }" --post_content='${ content }' --porcelain` ).trim();
		pages.push( id );
		return id;
	};

	test.beforeAll( () => {
		labClock( 'on' );
		for ( const option of [ 'timezone_string', 'date_format' ] ) {
			saved[ option ] = testsCli( `wp option get ${ option }` ).trim();
		}
		testsCli( 'wp option update timezone_string America/Toronto && wp option update date_format "F j, Y"' );
		product = testsCli( 'wp wc product create --name="Oak table" --type=simple --regular_price=10 --user=1 --porcelain' ).trim();
		testsCli( `wp post meta update ${ product } _perfmto_mode own && wp post meta update ${ product } _perfmto_from 5 && wp post meta update ${ product } _perfmto_to 7 && wp post meta update ${ product } _perfmto_when always` );
	} );

	test.afterAll( () => {
		for ( const id of pages ) {
			testsCli( `wp post delete ${ id } --force` );
		}
		if ( product ) {
			testsCli( `wp post delete ${ product } --force` );
		}
		for ( const [ option, value ] of Object.entries( saved ) ) {
			testsCli( `wp option update ${ option } "${ value }"` );
		}
		labClock( 'off' );
	} );

	test( 'the classic cart, the Cart and Checkout blocks, and no mini-cart entry', async ( { page } ) => {
		const classic = page_with( 'Classic cart', '[woocommerce_cart]' );
		// WooCommerce's own Cart and Checkout pages hold the blocks on a fresh install.

		await page.goto( `/?add-to-cart=${ product }` );

		await page.goto( `/?page_id=${ classic }` );
		await expect( page.locator( 'dl.variation' ) ).toContainText( `${ LABEL }: ${ VALUE }` );

		await page.goto( '/cart/' );
		await expect( page.locator( '.wp-block-woocommerce-cart' ) ).toContainText( LABEL );
		await expect( page.locator( '.wp-block-woocommerce-cart' ) ).toContainText( VALUE );

		await page.goto( '/checkout/' );
		await expect( page.locator( '.wp-block-woocommerce-checkout' ) ).toContainText( LABEL );
		await expect( page.locator( '.wp-block-woocommerce-checkout' ) ).toContainText( VALUE );

		// The classic mini-cart is WooCommerce's refreshed fragment: it lists the item but not the estimate.
		const fragments = await page.request.post( '/?wc-ajax=get_refreshed_fragments' );
		const html = JSON.stringify( await fragments.json() );
		expect( html ).toContain( 'Oak table' );
		expect( html ).not.toContain( LABEL );
	} );

	test( 'the Mini-Cart block drawer shows the estimate and the front page holds none', async ( { page } ) => {
		const theme = testsCli( 'wp theme list --status=active --field=name' ).trim();
		for ( const option of [ 'show_on_front', 'page_on_front' ] ) {
			saved[ option ] = testsCli( `wp option get ${ option }` ).trim();
		}
		try {
			testsCli( 'wp theme activate twentytwentyfive' );
			const front = page_with( 'Mini-cart front', '<!-- wp:woocommerce/mini-cart /-->' );
			testsCli( `wp option update show_on_front page && wp option update page_on_front ${ front }` );

			await page.goto( `/?add-to-cart=${ product }` );
			const response = await page.goto( '/' );

			// What a page cache would keep is the server's response, not the DOM after scripts ran.
			const html = await response!.text();
			expect( html ).not.toMatch( /(class|id)="[^"]*perfmto/ );
			expect( html ).not.toContain( LABEL );

			await page.locator( '.wc-block-mini-cart__button' ).first().click();
			const drawer = page.locator( '.wc-block-mini-cart__drawer' );
			await expect( drawer ).toContainText( LABEL );
			await expect( drawer ).toContainText( VALUE );
		} finally {
			testsCli( `wp theme activate ${ theme }` );
		}
	} );
} );
