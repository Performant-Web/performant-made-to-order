import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { OUR_SCREEN } from './utils/main-flow';

test.use( { javaScriptEnabled: false } );

// SPEC §12 screen.spec: the settings form's main flow, with JavaScript off.
test.describe( 'Settings screen', () => {
	test( 'saves, then refuses a bad closed row and keeps the earlier values', async ( { page } ) => {
		await page.goto( OUR_SCREEN ?? '' );
		await page.getByLabel( 'Saturday' ).check();
		await page.getByLabel( 'Cut-off time' ).selectOption( '14:00' );
		await page.locator( 'input[name="perfmto[closed][0][from]"]' ).fill( '2027-07-01' );
		await page.locator( 'input[name="perfmto[closed][0][yearly]"]' ).check();
		await page.getByLabel( 'Store default' ).fill( '4' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();
		await expect( page.getByLabel( 'Saturday' ) ).toBeChecked();
		await expect( page.getByLabel( 'Cut-off time' ) ).toHaveValue( '14:00' );
		await expect( page.locator( 'input[name="perfmto[closed][0][from]"]' ) ).toHaveValue( '2027-07-01' );
		await expect( page.getByLabel( 'Store default' ) ).toHaveValue( '4' );

		await page.locator( 'input[name="perfmto[closed][1][from]"]' ).fill( '2027-01-01' );
		await page.locator( 'input[name="perfmto[closed][1][to]"]' ).fill( '2026-12-31' );
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'The end date must be on or after the start date.' ) ).toBeVisible();
		await expect( page.locator( 'input[name="perfmto[closed][1][from]"]' ) ).toHaveValue( '2027-01-01' );
		await expect( page.locator( 'input[name="perfmto[closed][1][to]"]' ) ).toHaveValue( '2026-12-31' );
		await expect( page.getByLabel( 'Cut-off time' ) ).toHaveValue( '14:00' );
	} );

	test( 'Check a date shows the earliest and latest dates and the days between', async ( { page } ) => {
		await page.goto( OUR_SCREEN ?? '' );
		await page.getByLabel( 'Saturday' ).uncheck();
		await page.getByRole( 'button', { name: 'Save changes' } ).click();
		await expect( page.getByText( 'Settings saved.' ) ).toBeVisible();

		await page.getByLabel( 'Date', { exact: true } ).fill( '2027-01-13' );
		await page.getByLabel( 'Time', { exact: true } ).fill( '10:00' );
		await page.getByLabel( 'Making time, working days' ).fill( '5' );
		await page.locator( '#perfmto-check-to' ).fill( '7' );
		await page.getByRole( 'button', { name: 'Check', exact: true } ).click();
		await expect( page.getByText( 'Earliest: Wed Jan 20, 2027' ) ).toBeVisible();
		await expect( page.getByText( 'Latest: Fri Jan 22, 2027' ) ).toBeVisible();
		await expect( page.getByText( 'Thu Jan 14, 2027: working day 1' ) ).toBeVisible();
	} );
} );

test.describe( 'Settings screen at 390 px', () => {
	test( 'each closed-date input shows its own label and the page does not scroll sideways', async ( { page } ) => {
		await page.setViewportSize( { width: 390, height: 800 } );
		await page.goto( OUR_SCREEN ?? '' );
		const row = page.locator( '.perfmto-closed-table tbody tr' ).first();
		for ( const label of [ 'From', 'To (optional)', 'Every year', 'Remove' ] ) {
			const cell = row.locator( `td[data-label="${ label }"]` );
			await expect( cell ).toBeVisible();
			const text = await cell.evaluate( ( el ) => getComputedStyle( el, '::before' ).content );
			expect( text ).toContain( label );
		}
		const overflow = await page.evaluate( () => document.documentElement.scrollWidth > window.innerWidth );
		expect( overflow ).toBe( false );
	} );
} );
