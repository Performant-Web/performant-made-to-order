import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from '../utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from '../utils/main-flow';

// Org pain suite, accessibility (QUALITY §3, SPEC §12 F3, CORE C3): axe-core on our screen, failing on
// any violation of impact serious or critical. Moderate and minor ones are attached to the test's
// report, not failed on.
//
// axe-core is injected from node_modules (the dev image's copy, which CI's dev-check uses too),
// not through @axe-core/playwright: the image doesn't have that wrapper, and calling axe.run()
// ourselves is all the wrapper would do here.
//
// Only our part of the page is checked: #wpbody-content, without WordPress core's chrome around it
// (admin bar, admin menu, footer), which isn't ours to fix. Nothing inside #wpbody-content is
// excluded today; a core or WooCommerce violation there would be excluded here by selector, with its ticket.
const SCREEN = 'admin.php?page=performant-made-to-order';
const AXE = require.resolve( 'axe-core/axe.min.js' );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const FAIL_ON = [ 'serious', 'critical' ];
const WRAPPER = [ '#wpbody-content' ];
// An order with a ready-by date long past, so the overdue list has a row whatever today's date is.
const SEED_OVERDUE = `eval '$o = wc_create_order(); $o->set_status( "processing" ); $o->update_meta_data( "_perfmto_ready_by", "2020-01-01" ); $o->save(); echo $o->get_id();'`;
// A Monday in the future, with a making time of 5 to 7 working days: the walk has a result to show.
const CHECK = `${ SCREEN }&perfmto_check_date=2027-01-11&perfmto_check_time=10:00&perfmto_check_from=5&perfmto_check_to=7`;

type Violation = { id: string; impact: string | null; help: string; nodes: string[] };

async function axeViolations( page: Page, include: string[] ): Promise< Violation[] > {
	await page.addScriptTag( { path: AXE } );
	return page.evaluate( async ( { tags, selectors } ) => {
		// @ts-expect-error axe is the global the injected script defines.
		const results = await window.axe.run( { include: selectors.map( ( s: string ) => [ s ] ) }, { runOnly: { type: 'tag', values: tags } } );
		return results.violations.map( ( v: { id: string; impact: string | null; help: string; nodes: { target: string[] }[] } ) => ( {
			id: v.id,
			impact: v.impact,
			help: v.help,
			nodes: v.nodes.map( ( node ) => node.target.join( ' ' ) ),
		} ) );
	}, { tags: TAGS, selectors: include } );
}

async function expectAccessible( page: Page, name: string, include: string[] = WRAPPER ): Promise< void > {
	const violations = await axeViolations( page, include );
	await test.info().attach( `axe-${ name }`, { body: JSON.stringify( violations, null, '\t' ), contentType: 'application/json' } );
	const blocking = violations.filter( ( v ) => FAIL_ON.includes( v.impact ?? '' ) );
	expect( blocking, `serious or critical axe violations on ${ name }` ).toEqual( [] );
}

test.describe( 'Org pain suite: accessibility', () => {
	let seededOrder = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
	} );

	test.afterEach( () => {
		if ( seededOrder ) {
			wpCli( `eval '$o = wc_get_order( ${ seededOrder } ); if ( $o ) { $o->delete( true ); }'` );
			seededOrder = '';
		}
	} );

	test( 'the settings form', async ( { admin, page } ) => {
		await admin.visitAdminPage( SCREEN );
		await expect( page.getByRole( 'heading', { level: 1, name: 'Made to Order' } ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Save changes' } ) ).toBeVisible();

		await expectAccessible( page, 'settings-form' );
	} );

	test( 'Check a date, with a result shown', async ( { admin, page } ) => {
		await admin.visitAdminPage( CHECK );
		await expect( page.getByText( /^Earliest:/ ) ).toBeVisible();

		await expectAccessible( page, 'check-a-date' );
	} );

	test( 'the overdue list, with one row', async ( { admin, page } ) => {
		seededOrder = wpCli( SEED_OVERDUE ).trim();
		expect( seededOrder, 'the overdue order is created' ).toMatch( /^\d+$/ );

		await admin.visitAdminPage( SCREEN );
		await expect( page.getByRole( 'heading', { level: 2, name: 'Overdue orders' } ) ).toBeVisible();
		await expect( page.locator( '.perfmto-overdue tbody tr' ) ).not.toHaveCount( 0 );

		await expectAccessible( page, 'overdue' );
	} );
} );
