import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { LAB_HEADER, classicTheme, labClock, labPageCache } from './utils/lab';

// SPEC §6 Must never 4: no date on a page a page cache may keep, and a cached copy stays true a day later.
// Logged out, with the page-cache stand-in and the lab clock on.
test.use( { storageState: { cookies: [], origins: [] } } );

const FIXTURE = 'wp-content/plugins/performant-made-to-order-for-woocommerce/tests/fixtures/made-to-order/Fixture.php';
const OPTIONS = [ 'timezone_string', 'date_format', 'perfmto_settings', 'perfmto_closed', 'perfmto_category_rules', 'woocommerce_coming_soon' ];
const PRODUCTS: Record< string, string > = { oak_table: 'Oak table', walnut_shelf: 'Walnut shelf', sofa: 'Sofa', mug: 'Mug', gift_card: 'Gift card', linen_cushion: 'Linen cushion', table_set: 'Table set' };
const SENTENCE = 'Usually ready to ship in 5–7 working days.';
const LONG_DATE = /\b(January|February|March|April|May|June|July|August|September|October|November|December) \d{1,2}, \d{4}\b/;
const ISO_DATE = /\b\d{4}-\d{2}-\d{2}\b/;

test.describe( 'Page cache', () => {
	let ids: Record< string, number > = {};
	const paths: Record< string, string > = {};
	const saved: Record< string, string > = {};
	let theme = '';

	test.beforeAll( () => {
		for ( const option of OPTIONS ) {
			saved[ option ] = testsCli( `wp option get ${ option } --format=json 2>/dev/null || echo null` ).trim();
		}
		labClock( 'on' );
		// A fresh WooCommerce shows logged-out visitors a "coming soon" page; the saved value is restored afterwards.
		testsCli( 'wp option update woocommerce_coming_soon no' );
		// The dev stack ships block themes: print the sentence with the block, in the Single Product template.
		theme = testsCli( 'wp theme list --status=active --field=name' ).trim();
		testsCli( 'wp theme activate twentytwentyfive' );
		const content = '<!-- wp:post-title /--><!-- wp:performant/made-to-order /--><!-- wp:post-content /-->';
		const template = testsCli( `wp post create --post_type=wp_template --post_name=single-product --post_title="Single Product" --post_status=publish --post_content='${ content }' --porcelain` ).trim();
		testsCli( `wp term create wp_theme twentytwentyfive >/dev/null 2>&1; wp post term set ${ template } wp_theme twentytwentyfive` );
		ids = JSON.parse( testsCli( `wp eval 'require "${ FIXTURE }"; echo json_encode( Performant\\MadeToOrder\\Tests\\Fixture::create() );'` ) );
		for ( const key of Object.keys( PRODUCTS ) ) {
			const url = testsCli( `wp eval 'echo get_permalink( ${ ids[ key ] } );'` ).trim();
			paths[ key ] = new URL( url ).pathname;
		}
		labPageCache( 'on' );
	} );

	test.afterAll( () => {
		labPageCache( 'off' );
		labClock( 'off' );
		testsCli( 'wp post delete $(wp post list --post_type=wp_template --name=single-product --format=ids) --force || true' );
		if ( theme ) {
			testsCli( `wp theme activate ${ theme }` );
		}
		for ( const key of Object.keys( PRODUCTS ) ) {
			if ( ids[ key ] ) {
				testsCli( `wp post delete ${ ids[ key ] } --force` );
			}
		}
		for ( const key of [ 'furniture', 'sale' ] ) {
			if ( ids[ key ] ) {
				testsCli( `wp term delete product_cat ${ ids[ key ] }` );
			}
		}
		for ( const [ option, json ] of Object.entries( saved ) ) {
			testsCli( json === 'null' ? `wp option delete ${ option }` : `wp option update ${ option } '${ json }' --format=json` );
		}
	} );

	const at = ( moment: string ) => ( { [ LAB_HEADER ]: moment } );

	test( 'no fixture product page holds a date', async ( { page } ) => {
		// Control: the regex must catch a date the store prints in its own format. If the format and the regex drift apart, this fails.
		const printed = testsCli( "wp eval 'echo date_i18n( get_option( \"date_format\" ), strtotime( \"2027-01-20\" ) );'" ).trim();
		expect( printed ).toMatch( LONG_DATE );

		await page.setExtraHTTPHeaders( at( '2027-01-13 10:00' ) );
		for ( const [ key, name ] of Object.entries( PRODUCTS ) ) {
			await page.goto( paths[ key ] );
			const text = await page.locator( 'body' ).innerText();
			expect( text, key ).toContain( name );
			expect( text, key ).not.toMatch( LONG_DATE );
			expect( text, key ).not.toMatch( ISO_DATE );
		}
	} );

	test( 'a cached copy served a day later is still true', async ( { page } ) => {
		const path = paths.oak_table;
		const line = page.locator( 'p.perfmto-making-time' );

		await page.setExtraHTTPHeaders( at( '2027-01-13 10:00' ) );
		const first = await page.goto( path );
		expect( [ 'hit', 'miss' ] ).toContain( first?.headers()[ 'x-lab-cache' ] );
		await expect( line ).toHaveText( SENTENCE );

		await page.setExtraHTTPHeaders( at( '2027-01-14 10:00' ) );
		const cached = await page.goto( path );
		expect( cached?.headers()[ 'x-lab-cache' ] ).toBe( 'hit' );
		await expect( line ).toHaveText( SENTENCE );

		labPageCache( 'off' );
		const fresh = await page.goto( path );
		expect( fresh?.headers()[ 'x-lab-cache' ] ).toBeUndefined();
		await expect( line ).toHaveText( SENTENCE );
		labPageCache( 'on' );
	} );

	test( 'the shop page cached a day later holds no date and is still true', async ( { page } ) => {
		// F11 on a classic theme: the sentence in each product of the main loop, working days only.
		classicTheme( 'on' );
		testsCli( `wp eval '$s = get_option( "perfmto_settings", array() ); $s["auto_place_archive"] = true; update_option( "perfmto_settings", $s );'` );
		const oak = page.locator( 'li.product', { hasText: 'Oak table' } ).locator( 'p.perfmto-making-time' );
		try {
			await page.setExtraHTTPHeaders( at( '2027-01-13 10:00' ) );
			const first = await page.goto( '/?post_type=product' );
			expect( [ 'hit', 'miss' ] ).toContain( first?.headers()[ 'x-lab-cache' ] );
			await expect( oak ).toHaveText( SENTENCE );

			await page.setExtraHTTPHeaders( at( '2027-01-14 10:00' ) );
			const cached = await page.goto( '/?post_type=product' );
			expect( cached?.headers()[ 'x-lab-cache' ] ).toBe( 'hit' );
			await expect( oak ).toHaveText( SENTENCE );
			const text = await page.locator( 'body' ).innerText();
			expect( text ).not.toMatch( LONG_DATE );
			expect( text ).not.toMatch( ISO_DATE );
		} finally {
			classicTheme( 'off', 'twentytwentyfive' );
		}
	} );
} );
