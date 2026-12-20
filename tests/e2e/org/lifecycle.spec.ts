import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

const SIX = [ 'perfmto_settings', 'perfmto_closed', 'perfmto_category_rules', 'perfmto_events', 'perfmto_db_version', 'perfmto_keep_data' ];

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. The second run ticks "Keep data" on
// our screen: uninstall then keeps the six options and the meta, and deletes only the error transients.
function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-made-to-order-for-woocommerce/tests/e2e/fixtures/leftovers.php' ) );
}

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-made-to-order-for-woocommerce --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );

	test( 'with Keep data ticked, uninstall keeps the options and the meta and deletes the error transients', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await page.goto( OUR_SCREEN as string );
		await page.getByLabel( 'Keep data when the plugin is deleted' ).check();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByLabel( 'Keep data when the plugin is deleted' ) ).toBeChecked();

		for ( const option of [ 'perfmto_closed', 'perfmto_category_rules', 'perfmto_events' ] ) {
			wpCli( `option add ${ option } '[]' --format=json` );
		}
		const product = wpCli( 'post create --post_type=product --post_status=draft --post_title=Kept --porcelain' ).trim();
		expect( product ).toMatch( /^\d+$/ );
		wpCli( `post meta add ${ product } _perfmto_mode own` );
		wpCli( 'transient set perfmto_err_1_post_1 x 60' );

		await setPluginStatus( requestUtils, 'inactive' );
		const before = leftovers();
		expect( before.some( ( name ) => name.includes( 'perfmto_err_' ) ), 'the error transient is there before' ).toBe( true );
		expect( wpCli( 'plugin uninstall performant-made-to-order-for-woocommerce --skip-delete' ) ).toContain( 'Success' );

		const after = leftovers();
		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( after, 'everything but the error transients is kept' ).toEqual( before.filter( ( name ) => ! name.includes( 'perfmto_err_' ) ) );
		for ( const option of SIX ) {
			expect( after ).toContain( `option:${ option }` );
		}
		expect( after ).toContain( 'postmeta:_perfmto_mode' );

		// Leave the site clean for the specs after this one.
		wpCli( 'option update perfmto_keep_data 0' );
		expect( wpCli( 'plugin uninstall performant-made-to-order-for-woocommerce --skip-delete' ) ).toContain( 'Success' );
		wpCli( `post delete ${ product } --force` );
		expect( leftovers() ).toEqual( [] );
	} );
} );
