import type { Locator, Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';
import { LAB_HEADER, labClock } from './utils/lab';
import { OUR_SCREEN, PLUGIN, setPluginStatus } from './utils/main-flow';

// SPEC §12 P2: the free basics (working days, cut-off, closed dates, variation rules, order display) work
// on a fresh install and nothing asks for an account, a key or a card. The lab clock is W1's moment,
// Wed 2027-01-13 10:00 in store time. The build's readiness check is CI's (wporg-readiness), not this spec's.
test.use( { extraHTTPHeaders: { [ LAB_HEADER ]: '2027-01-13 10:00' } } );

const OURS = [ 'perfmto_settings', 'perfmto_closed', 'perfmto_category_rules', 'perfmto_events', 'perfmto_db_version', 'perfmto_keep_data' ];
const OTHERS = [ 'timezone_string', 'date_format' ];
const ASKS = /licen[cs]e key|api key|activate your|sign up|credit card|upgrade to pro/i;

test.describe( 'Fresh install', () => {
	test.describe.configure( { timeout: 180_000 } );

	let product = '';
	let order = '';
	const saved: Record< string, string | null > = {};

	test.beforeAll( () => {
		labClock( 'on' );
		for ( const option of [ ...OURS, ...OTHERS, 'woocommerce_cod_settings' ] ) {
			const value = testsCli( `wp option get ${ option } --format=json 2>/dev/null || true` ).trim();
			saved[ option ] = value || null;
		}
		testsCli( 'wp option update timezone_string America/Toronto && wp option update date_format "F j, Y"' );
		testsCli( `wp option update woocommerce_cod_settings '{"enabled":"yes","title":"Cash on delivery","enable_for_virtual":"yes"}' --format=json` );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		if ( order ) {
			testsCli( `wp wc shop_order delete ${ order } --force=true --user=1 || true` );
		}
		if ( product ) {
			testsCli( `wp post delete ${ product } --force || true` );
		}
		await setPluginStatus( requestUtils, 'active' );
		for ( const [ option, value ] of Object.entries( saved ) ) {
			testsCli( null === value ? `wp option delete ${ option } || true` : `wp option update ${ option } '${ value }' --format=json` );
		}
		labClock( 'off' );
	} );

	const fill_if_shown = async ( field: Locator, value: string ): Promise< void > => {
		if ( await field.isVisible() ) {
			await field.fill( value );
		}
	};

	const place_order = async ( page: Page ): Promise< void > => {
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
	};

	test( 'the basics work after a fresh activation and nothing asks for a key', async ( { page, requestUtils } ) => {
		// A fresh install: inactive, our options gone, then activated from the Plugins screen.
		await setPluginStatus( requestUtils, 'inactive' );
		for ( const option of OURS ) {
			testsCli( `wp option delete ${ option } || true` );
		}
		await page.goto( '/wp-admin/plugins.php' );
		await page.locator( `tr[data-plugin="${ PLUGIN }.php"] .activate a` ).click();
		await expect( page.locator( `tr[data-plugin="${ PLUGIN }.php"] .deactivate a` ) ).toBeVisible();

		// 1. Nothing asks for an account, licence key, email address or card.
		await page.goto( OUR_SCREEN ?? '' );
		await expect( page.locator( 'form' ).first() ).toBeVisible();
		expect( await page.content() ).not.toMatch( ASKS );

		// 2. Working days, cut-off and a closed range save and show again.
		for ( const day of [ 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday' ] ) {
			await page.getByLabel( day ).check();
		}
		await page.getByLabel( 'Cut-off time' ).selectOption( '14:00' );
		await page.locator( 'input[name="perfmto[closed][0][from]"]' ).fill( '2027-01-18' );
		await page.locator( 'input[name="perfmto[closed][0][to]"]' ).fill( '2027-01-19' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( page.getByLabel( 'Friday' ) ).toBeChecked();
		await expect( page.getByLabel( 'Cut-off time' ) ).toHaveValue( '14:00' );
		await expect( page.locator( 'input[name="perfmto[closed][0][from]"]' ) ).toHaveValue( '2027-01-18' );
		await expect( page.locator( 'input[name="perfmto[closed][0][to]"]' ) ).toHaveValue( '2027-01-19' );

		// 3. A variable product whose variation has its own making time of 3 working days.
		product = testsCli( `wp wc product create --name="Fresh chair" --type=variable --user=1 --porcelain --attributes='[{"name":"Size","options":["S","M"],"visible":true,"variation":true}]'` ).trim();
		const variation = testsCli( `wp wc product_variation create ${ product } --regular_price=10 --user=1 --porcelain --attributes='[{"name":"Size","option":"S"}]'` ).trim();
		await page.goto( `/wp-admin/post.php?post=${ product }&action=edit` );
		await page.locator( '.variations_tab a' ).click();
		await page.locator( '.woocommerce_variation' ).first().locator( 'h3' ).click();
		await page.locator( 'select[name^="perfmto_mode["]' ).first().selectOption( 'own' );
		await page.locator( 'input[name^="perfmto_from["]' ).first().fill( '3' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ) ).toContainText( /Product (updated|published)/ );
		expect( testsCli( `wp post meta get ${ variation } _perfmto_mode` ).trim() ).toBe( 'own' );

		// 4. The block cart shows the estimate: Thu 14, Fri 15, Wed 20, the 18th and 19th being closed.
		await page.goto( `/?add-to-cart=${ product }&variation_id=${ variation }&attribute_size=S` );
		await page.goto( '/cart/' );
		const cart = page.locator( '.wp-block-woocommerce-cart' );
		await expect( cart ).toContainText( 'Estimated ready to ship' );
		await expect( cart ).toContainText( 'January 20, 2027' );

		// 5. The block checkout places the order and the admin order screen shows the line.
		await place_order( page );
		order = testsCli( 'wp wc shop_order list --user=1 --field=id --per_page=1 --orderby=id --order=desc' ).trim();
		await page.goto( `/wp-admin/post.php?post=${ order }&action=edit` );
		if ( ! ( await page.locator( '.perfmto-estimate' ).count() ) ) {
			await page.goto( `/wp-admin/admin.php?page=wc-orders&action=edit&id=${ order }` );
		}
		await expect( page.locator( '.perfmto-estimate' ) ).toHaveText( 'Estimated ready to ship (at checkout): January 20, 2027' );
	} );
} );
