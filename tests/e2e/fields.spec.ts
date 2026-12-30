import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

const ERROR = 'The second number must be the same as the first or larger.';

// SPEC §12 fields.spec: the main flow on the product screen.
test.describe( 'Product fields', () => {
	let id = '';

	test.beforeAll( () => {
		id = testsCli(
			'wp wc product create --name="Oak table" --type=simple --user=1 --porcelain && true'
		).trim();
		testsCli( `wp post meta update ${ id } _perfmto_mode own && wp post meta update ${ id } _perfmto_from 5 && wp post meta update ${ id } _perfmto_to 7 && wp post meta update ${ id } _perfmto_when always` );
	} );

	test.afterAll( () => {
		if ( id ) {
			testsCli( `wp post delete ${ id } --force` );
		}
	} );

	test( 'a refused making time keeps the old one and says why', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'post.php', `post=${ id }&action=edit` );
		await page.locator( '#title' ).fill( 'Oak table 2' );
		await page.locator( '.inventory_options a' ).click();
		await page.locator( '#perfmto_from' ).fill( '7' );
		await page.locator( '#perfmto_to' ).fill( '5' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ) ).toContainText( 'Product updated' );
		// The page Update lands on is the next time the form opens: it shows the error once.
		await expect( page.locator( '#title' ) ).toHaveValue( 'Oak table 2' );
		await page.locator( '.inventory_options a' ).click();
		await expect( page.locator( '#perfmto_from' ) ).toHaveValue( '5' );
		await expect( page.locator( '#perfmto_to' ) ).toHaveValue( '7' );
		await expect( page.getByText( ERROR ) ).toHaveCount( 1 );

		await page.locator( '#perfmto_from' ).fill( '4' );
		await page.locator( '#perfmto_to' ).fill( '6' );
		await page.locator( '#publish' ).click();
		await expect( page.locator( '#message.updated' ) ).toContainText( 'Product updated' );
		await page.reload();
		await page.locator( '.inventory_options a' ).click();
		await expect( page.locator( '#perfmto_from' ) ).toHaveValue( '4' );
		await expect( page.locator( '#perfmto_to' ) ).toHaveValue( '6' );
		await expect( page.getByText( ERROR ) ).toHaveCount( 0 );
	} );
} );

test.describe( 'Category fields', () => {
	test( 'a category making time is saved and shown again', async ( { admin, page } ) => {
		const term = testsCli( 'wp term create product_cat "Furniture e2e" --porcelain' ).trim();
		try {
			await admin.visitAdminPage( 'term.php', `taxonomy=product_cat&tag_ID=${ term }&post_type=product` );
			await page.locator( '#perfmto_from' ).fill( '10' );
			await page.locator( '#perfmto_to' ).fill( '15' );
			await page.locator( 'input[type=submit].button-primary' ).click();
			await expect( page.locator( '#perfmto_from' ) ).toHaveValue( '10' );
			await expect( page.locator( '#perfmto_to' ) ).toHaveValue( '15' );
		} finally {
			testsCli( `wp term delete product_cat ${ term }` );
		}
	} );
} );

test.describe( 'Brand term fields', () => {
	test( 'a brand keeps a making time and refuses a reversed one', async ( { admin, page } ) => {
		const brand = testsCli( 'wp term create product_brand "Brand e2e" --porcelain' ).trim();
		try {
			await admin.visitAdminPage( 'term.php', `taxonomy=product_brand&tag_ID=${ brand }&post_type=product` );
			await expect( page.locator( '#perfmto_from' ) ).toBeVisible();
			await expect( page.locator( '#perfmto_to' ) ).toBeVisible();
			await expect( page.locator( 'select[name=perfmto_when]' ) ).toBeVisible();

			await page.locator( '#perfmto_from' ).fill( '3' );
			await page.locator( '#perfmto_to' ).fill( '5' );
			await page.locator( 'input[type=submit].button-primary' ).click();
			await expect( page.locator( '#perfmto_from' ) ).toHaveValue( '3' );
			await expect( page.locator( '#perfmto_to' ) ).toHaveValue( '5' );

			await page.locator( '#perfmto_from' ).fill( '7' );
			await page.locator( '#perfmto_to' ).fill( '5' );
			await page.locator( 'input[type=submit].button-primary' ).click();
			await expect( page.getByText( ERROR ) ).toHaveCount( 1 );
			await expect( page.locator( '#perfmto_from' ) ).toHaveValue( '3' );
			await expect( page.locator( '#perfmto_to' ) ).toHaveValue( '5' );
		} finally {
			testsCli( `wp term delete product_brand ${ brand }` );
		}
	} );
} );

test.describe( 'Tag and attribute term fields', () => {
	test( 'a tag and an attribute term keep a making time', async ( { admin, page } ) => {
		const tag = testsCli( 'wp term create product_tag "Tag e2e" --porcelain' ).trim();
		const attr = testsCli( 'wp wc product_attribute create --name="Finish e2e" --slug=finish-e2e --user=1 --porcelain' ).trim();
		const term = testsCli( 'wp term create pa_finish-e2e "Lacquer e2e" --porcelain' ).trim();
		try {
			for ( const [ taxonomy, id ] of [ [ 'product_tag', tag ], [ 'pa_finish-e2e', term ] ] ) {
				await admin.visitAdminPage( 'term.php', `taxonomy=${ taxonomy }&tag_ID=${ id }&post_type=product` );
				await page.locator( '#perfmto_from' ).fill( '3' );
				await page.locator( '#perfmto_to' ).fill( '5' );
				await page.locator( 'input[type=submit].button-primary' ).click();
				await expect( page.locator( '#perfmto_from' ) ).toHaveValue( '3' );
				await expect( page.locator( '#perfmto_to' ) ).toHaveValue( '5' );
			}
		} finally {
			testsCli( `wp term delete product_tag ${ tag }` );
			testsCli( `wp wc product_attribute delete ${ attr } --force=true --user=1` );
		}
	} );
} );
