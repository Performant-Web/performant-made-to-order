import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// SPEC §12 product.spec: the product page sentence, the screen's main flow.
// SPEC §8 F3 / Must never 4: no date of ours anywhere on the page, not only in our paragraph.
const MONTHS = 'January|February|March|April|May|June|July|August|September|October|November|December';
const DATE_PATTERNS = [
	new RegExp( `\\b(${ MONTHS }) \\d{1,2}, \\d{4}\\b` ), // the fixture's "F j, Y"
	/\b\d{4}-\d{2}-\d{2}\b/, // Y-m-d
];

test.describe( 'Product page', () => {
	const products: Record< string, { id: string; url: string } > = {};

	const create = ( key: string, name: string, from: number, to: number ) => {
		const id = testsCli( `wp wc product create --name="${ name }" --type=simple --regular_price=10 --user=1 --porcelain` ).trim();
		testsCli( `wp post meta update ${ id } _perfmto_mode own && wp post meta update ${ id } _perfmto_from ${ from } && wp post meta update ${ id } _perfmto_to ${ to } && wp post meta update ${ id } _perfmto_when always` );
		const url = testsCli( `wp post list --post_type=product --p=${ id } --field=url --post_status=publish` ).trim();
		products[ key ] = { id, url: url || `/?p=${ id }&post_type=product` };
	};

	test.beforeAll( () => {
		create( 'oak', 'Oak table', 5, 7 );
		create( 'walnut', 'Walnut shelf', 10, 15 );
	} );

	test.afterAll( () => {
		for ( const { id } of Object.values( products ) ) {
			if ( id ) {
				testsCli( `wp post delete ${ id } --force` );
			}
		}
	} );

	test( 'shows working days once and no date', async ( { page } ) => {
		await page.goto( products.oak.url );
		const line = page.locator( 'p.perfmto-making-time' );
		await expect( line ).toHaveCount( 1 );
		await expect( line ).toHaveText( 'Usually ready to ship in 5–7 working days.' );
	} );

	test( 'prints no date anywhere on the page', async ( { page } ) => {
		for ( const key of Object.keys( products ) ) {
			await page.goto( products[ key ].url );
			const text = await page.locator( 'body' ).innerText();
			for ( const pattern of DATE_PATTERNS ) {
				expect( text, `${ key } page` ).not.toMatch( pattern );
			}
		}
	} );
} );
