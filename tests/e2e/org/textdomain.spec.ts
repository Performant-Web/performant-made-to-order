import type { Browser } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, siteLanguage, testsCli, wpCli } from '../utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, textdomain (QUALITY §3, SPEC §11): in German, the admin, our screen, a product page,
// the cart and the front end log no "translation loading … triggered too early" notice for our domain:
// we translate nothing before `init`. WordPress loads a domain just in time only when a translation
// file exists, so the spec brings a test-only one (tests/e2e/fixtures/performant-made-to-order-for-woocommerce-de_DE.l10n.php);
// our screen's heading in German shows it was used. Untranslatable strings are PHPCS's i18n sniffs' job.
const DOMAIN = 'performant-made-to-order-for-woocommerce';
const HEADING_DE = 'Auf Bestellung';

test.describe( 'Org pain suite: text domain', () => {
	let product = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		product = testsCli( 'wp wc product create --name="Textdomain check" --type=simple --regular_price=10 --user=1 --porcelain' ).trim();
		siteLanguage( 'de_DE' );
	} );

	test.afterAll( () => {
		siteLanguage( 'en_US' );
		wpCli( `post delete ${ product } --force` );
	} );

	test( 'no early text-domain loading of ours in a non-English locale', async ( { browser, page } ) => {
		if ( ! OUR_SCREEN ) {
			throw new Error( 'OUR_SCREEN is not set' );
		}
		const productUrl = wpCli( `eval 'echo get_permalink( ${ product } );'` ).trim();
		const cartUrl = wpCli( `eval 'echo wc_get_cart_url();'` ).trim();
		clearDebugLog();

		await page.goto( '/wp-admin/index.php' );
		await page.goto( OUR_SCREEN );
		await expect( page.getByRole( 'heading', { level: 1, name: HEADING_DE } ), 'our strings are translated' ).toBeVisible();
		await page.goto( productUrl );
		await page.goto( cartUrl );

		await visitAsGuest( browser, [ '/', productUrl, cartUrl ] );

		const early = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => line.includes( '_load_textdomain_just_in_time' ) && line.includes( `<code>${ DOMAIN }</code>` ) );
		expect( early, 'translations of ours loaded before init' ).toEqual( [] );
	} );
} );

/** The front end as a visitor who isn't logged in: a fresh context with no cookies, so no admin bar. */
async function visitAsGuest( browser: Browser, paths: string[] ): Promise< void > {
	const visitor = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const guest = await visitor.newPage();
	for ( const path of paths ) {
		await guest.goto( path );
	}
	await visitor.close();
}
