import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// SPEC §12 quickedit.spec: Quick Edit and Bulk Edit on the Products list.
test.describe( 'Quick edit and bulk edit', () => {
	const ids: string[] = [];

	const make = ( name: string ) => {
		const id = testsCli(
			`wp wc product create --name="${ name }" --type=simple --user=1 --porcelain`
		).trim();
		ids.push( id );
		return id;
	};

	test.afterAll( () => {
		ids.forEach( ( id ) => testsCli( `wp post delete ${ id } --force` ) );
	} );

	test( 'Quick Edit shows the making time and saves a change', async ( { admin, page } ) => {
		const id = make( 'Oak table qe' );
		testsCli( `wp post meta update ${ id } _perfmto_mode own && wp post meta update ${ id } _perfmto_from 5 && wp post meta update ${ id } _perfmto_to 7 && wp post meta update ${ id } _perfmto_when always` );
		await admin.visitAdminPage( 'edit.php', 'post_type=product&s=Oak+table+qe' );
		const row = page.locator( `#post-${ id }` );
		await row.hover();
		await row.locator( '.editinline' ).click();
		const edit = page.locator( `#edit-${ id }` );
		await expect( edit.locator( '[name=perfmto_mode]' ) ).toHaveValue( 'own' );
		await expect( edit.locator( '[name=perfmto_from]' ) ).toHaveValue( '5' );
		await expect( edit.locator( '[name=perfmto_to]' ) ).toHaveValue( '7' );
		await expect( edit.locator( '[name=perfmto_when]' ) ).toHaveValue( 'always' );
		await edit.locator( '[name=perfmto_to]' ).fill( '9' );
		await edit.locator( '.save' ).click();
		await expect( page.locator( `#post-${ id }` ) ).toBeVisible();
		expect( testsCli( `wp post meta get ${ id } _perfmto_to` ).trim() ).toBe( '9' );
	} );

	test( 'Bulk Edit sets a making time on three products', async ( { admin, page } ) => {
		const three = [ make( 'Bulk qe A' ), make( 'Bulk qe B' ), make( 'Bulk qe C' ) ];
		await admin.visitAdminPage( 'edit.php', 'post_type=product&s=Bulk+qe' );
		for ( const id of three ) {
			await page.locator( `#cb-select-${ id }` ).check();
		}
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'edit' );
		await page.locator( '#doaction' ).click();
		const bulk = page.locator( '#bulk-edit' );
		await bulk.locator( '[name=perfmto_mode]' ).selectOption( 'own' );
		await bulk.locator( '[name=perfmto_from]' ).fill( '4' );
		await bulk.locator( '#bulk_edit' ).click();
		await expect( page.locator( '#message' ) ).toBeVisible();
		for ( const id of three ) {
			expect( testsCli( `wp post meta get ${ id } _perfmto_from` ).trim() ).toBe( '4' );
		}
	} );

	test( 'Bulk Edit works without our script', async ( { admin, page } ) => {
		await page.route( '**/quick-edit/index.js*', ( route ) => route.abort() );
		const three = [ make( 'Bulk ns A' ), make( 'Bulk ns B' ), make( 'Bulk ns C' ) ];
		await admin.visitAdminPage( 'edit.php', 'post_type=product&s=Bulk+ns' );
		for ( const id of three ) {
			await page.locator( `#cb-select-${ id }` ).check();
		}
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'edit' );
		await page.locator( '#doaction' ).click();
		const bulk = page.locator( '#bulk-edit' );
		await bulk.locator( '[name=perfmto_mode]' ).selectOption( 'own' );
		await bulk.locator( '[name=perfmto_from]' ).fill( '4' );
		await bulk.locator( '#bulk_edit' ).click();
		await expect( page.locator( '#message' ) ).toBeVisible();
		for ( const id of three ) {
			expect( testsCli( `wp post meta get ${ id } _perfmto_from` ).trim() ).toBe( '4' );
		}
	} );

	test( 'the script loads on the Products list only', async ( { admin, page } ) => {
		make( 'Script probe' ); // WooCommerce sends an empty list to its setup screen.
		await admin.visitAdminPage( 'edit.php', 'post_type=product' );
		await expect( page.locator( 'script[src*="quick-edit/index.js"]' ) ).toHaveCount( 1 );
		await admin.visitAdminPage( 'edit.php', 'post_type=page' );
		await expect( page.locator( 'script[src*="quick-edit/index.js"]' ) ).toHaveCount( 0 );
	} );
} );
