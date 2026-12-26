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

// SPEC §8 F10: one date for the whole order in the classic cart and checkout, only while the setting is on.
test.describe( 'The whole-order row in the classic cart and checkout', () => {
	const ORDER_LABEL = `${ LABEL } (all made-to-order items)`;
	const ids: string[] = [];
	const kept: Record< string, string > = {};

	const set_order_line = ( on: boolean ) =>
		testsCli( `wp eval 'update_option( "perfmto_settings", array_merge( (array) get_option( "perfmto_settings", array() ), array( "show_order_line" => ${ on ? 'true' : 'false' } ) ) );'` );

	const create = ( command: string ): string => {
		const id = testsCli( `${ command } --porcelain` ).trim();
		ids.push( id );
		return id;
	};

	test.beforeAll( () => {
		labClock( 'on' );
		for ( const option of [ 'timezone_string', 'date_format' ] ) {
			kept[ option ] = testsCli( `wp option get ${ option }` ).trim();
		}
		kept.perfmto_settings = testsCli( 'wp option get perfmto_settings --format=json || true' ).trim();
		testsCli( 'wp option update timezone_string America/Toronto && wp option update date_format "F j, Y"' );
		for ( const [ name, from, to ] of [ [ 'Oak table', 5, 7 ], [ 'Walnut shelf', 10, 15 ] ] ) {
			const id = create( `wp wc product create --name="${ name }" --type=simple --regular_price=10 --user=1` );
			testsCli( `wp post meta update ${ id } _perfmto_mode own && wp post meta update ${ id } _perfmto_from ${ from } && wp post meta update ${ id } _perfmto_to ${ to } && wp post meta update ${ id } _perfmto_when always` );
		}
		create( 'wp post create --post_type=page --post_status=publish --post_title="Classic cart F10" --post_content="[woocommerce_cart]"' );
		create( 'wp post create --post_type=page --post_status=publish --post_title="Classic checkout F10" --post_content="[woocommerce_checkout]"' );
	} );

	test.afterAll( () => {
		for ( const id of ids ) {
			testsCli( `wp post delete ${ id } --force` );
		}
		for ( const [ option, value ] of Object.entries( kept ) ) {
			if ( 'perfmto_settings' === option ) {
				testsCli( value ? `wp option update ${ option } '${ value }' --format=json` : `wp option delete ${ option }` );
			} else {
				testsCli( `wp option update ${ option } "${ value }"` );
			}
		}
		labClock( 'off' );
	} );

	test( 'the row shows with the setting on and not with it off', async ( { page } ) => {
		const [ oak, walnut, cart, checkout ] = ids;
		await page.goto( `/?add-to-cart=${ oak }` );
		await page.goto( `/?add-to-cart=${ walnut }` );

		set_order_line( true );
		await page.goto( `/?page_id=${ cart }` );
		const row = page.locator( '.cart_totals tr.perfmto-order-line' );
		await expect( row.locator( 'th' ) ).toHaveText( ORDER_LABEL );
		await expect( row.locator( 'td' ) ).toHaveText( 'February 3, 2027' );
		// Just before the Total row.
		await expect( page.locator( '.cart_totals tr.perfmto-order-line + tr.order-total' ) ).toHaveCount( 1 );

		await page.goto( `/?page_id=${ checkout }` );
		// The review table is refreshed by update_order_review once the page loads; the row is in both.
		await expect( page.locator( '.woocommerce-checkout-review-order-table tr.perfmto-order-line td' ) ).toHaveText( 'February 3, 2027' );

		set_order_line( false );
		await page.goto( `/?page_id=${ cart }` );
		await expect( page.locator( '.cart_totals' ) ).toBeVisible();
		await expect( page.locator( 'tr.perfmto-order-line' ) ).toHaveCount( 0 );
		await page.goto( `/?page_id=${ checkout }` );
		await expect( page.locator( '.woocommerce-checkout-review-order-table' ) ).toBeVisible();
		await expect( page.locator( 'tr.perfmto-order-line' ) ).toHaveCount( 0 );
	} );

	// A logged-out shopper: the admin's cart is kept server-side between tests and would hold the items above.
	test.describe( 'in the blocks', () => {
		test.use( { storageState: { cookies: [], origins: [] } } );
		let coming_soon = '';

		// A fresh install shows logged-out visitors a "coming soon" page.
		test.beforeAll( () => {
			coming_soon = testsCli( 'wp option get woocommerce_coming_soon || true' ).trim();
			testsCli( 'wp option update woocommerce_coming_soon no' );
		} );

		test.afterAll( () => {
			testsCli( coming_soon ? `wp option update woocommerce_coming_soon "${ coming_soon }"` : 'wp option delete woocommerce_coming_soon' );
		} );

		test( 'the Cart and Checkout blocks show the row; one item or the setting off, none and no script', async ( { page } ) => {
			const [ oak, walnut ] = ids;
			const SCRIPT = 'assets/cart-order-line/index.js';
			const scripts: string[] = [];
			page.on( 'request', ( request ) => {
				if ( request.url().includes( SCRIPT ) ) {
					scripts.push( request.url() );
				}
			} );

			set_order_line( true );
			await page.goto( `/?add-to-cart=${ oak }` );
			// The Oak table alone: the blocks load, with no row.
			for ( const path of [ '/cart/', '/checkout/' ] ) {
				await page.goto( path );
				await expect( page.locator( '.wc-block-components-totals-footer-item' ).first() ).toBeVisible();
				await expect( page.locator( '.perfmto-order-line' ) ).toHaveCount( 0 );
			}

			await page.goto( `/?add-to-cart=${ walnut }` );
			for ( const path of [ '/cart/', '/checkout/' ] ) {
				await page.goto( path );
				const row = page.locator( '.perfmto-order-line' );
				await expect( row.locator( '.wc-block-components-totals-item__label' ) ).toHaveText( ORDER_LABEL );
				await expect( row.locator( '.wc-block-components-totals-item__value' ) ).toHaveText( 'February 3, 2027' );
				await expect( row ).toHaveCount( 1 );
			}
			expect( scripts.length ).toBeGreaterThan( 0 );

			set_order_line( false );
			scripts.length = 0;
			for ( const path of [ '/cart/', '/checkout/' ] ) {
				const response = await page.goto( path );
				await expect( page.locator( '.wc-block-components-totals-footer-item' ).first() ).toBeVisible();
				expect( await response!.text() ).not.toContain( 'cart-order-line' );
				await expect( page.locator( '.perfmto-order-line' ) ).toHaveCount( 0 );
			}
			expect( scripts ).toEqual( [] );
		} );
	} );
} );
