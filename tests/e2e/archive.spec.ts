import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// SPEC §8 F11: the sentence on shop and category pages, and the block inside a product loop.
test.use( { storageState: { cookies: [], origins: [] } } );

const FIXTURE = 'wp-content/plugins/performant-made-to-order-for-woocommerce/tests/fixtures/made-to-order/Fixture.php';
const OPTIONS = [ 'timezone_string', 'date_format', 'perfmto_settings', 'perfmto_closed', 'perfmto_category_rules', 'woocommerce_coming_soon' ];
const KEYS = [ 'oak_table', 'walnut_shelf', 'sofa', 'mug', 'gift_card', 'linen_cushion', 'table_set' ];

test.describe( 'Archive pages', () => {
	let ids: Record< string, number > = {};
	const saved: Record< string, string > = {};
	let theme = '';
	let pageId = '';

	const card = ( page: import( '@playwright/test' ).Page, name: string ) => page.locator( 'li.product', { hasText: name } ).locator( 'p.perfmto-making-time' );

	test.beforeAll( () => {
		for ( const option of OPTIONS ) {
			saved[ option ] = testsCli( `wp option get ${ option } --format=json 2>/dev/null || echo null` ).trim();
		}
		testsCli( 'wp option update woocommerce_coming_soon no' );
		theme = testsCli( 'wp theme list --status=active --field=name' ).trim();
		ids = JSON.parse( testsCli( `wp eval 'require "${ FIXTURE }"; echo json_encode( Performant\\MadeToOrder\\Tests\\Fixture::create() );'` ) );
		testsCli( `wp eval '$s = get_option( "perfmto_settings", array() ); $s["auto_place_archive"] = true; update_option( "perfmto_settings", $s );'` );
		testsCli( `wp eval '$m = wc_get_product( ${ ids.mug } ); $m->set_stock_quantity( 0 ); $m->save();'` );
	} );

	test.afterAll( () => {
		testsCli( `wp theme activate ${ theme }` );
		testsCli( 'rm -rf wp-content/themes/perfmto-classic && wp option delete theme_mods_perfmto-classic || true' );
		if ( pageId ) {
			testsCli( `wp post delete ${ pageId } --force` );
		}
		for ( const key of KEYS ) {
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

	test( 'shop and category pages on a classic theme', async ( { page } ) => {
		testsCli( 'mkdir -p wp-content/themes/perfmto-classic && cd wp-content/themes/perfmto-classic && printf "/*\\nTheme Name: PerfMTO Classic\\n*/\\n" > style.css && printf "<?php wp_head(); ?><body>" > header.php && printf "<?php wp_footer(); ?></body>" > footer.php && printf "<?php get_header(); while ( have_posts() ) { the_post(); the_content(); } get_footer();" > index.php' );
		testsCli( 'wp theme activate perfmto-classic' );

		await page.goto( '/?post_type=product' );
		await expect( card( page, 'Oak table' ) ).toHaveText( 'Usually ready to ship in 5–7 working days.' );
		await expect( card( page, 'Walnut shelf' ) ).toHaveText( 'Usually ready to ship in 10–15 working days.' );
		await expect( card( page, 'Sofa' ) ).toHaveText( 'Usually ready to ship in 10–15 working days.' );
		await expect( card( page, 'Mug' ) ).toHaveText( 'Usually ready to ship in 10 working days.' );
		await expect( card( page, 'Gift card' ) ).toHaveCount( 0 );
		await expect( card( page, 'Linen cushion' ) ).toHaveCount( 0 );
		await expect( card( page, 'Table set' ) ).toHaveCount( 0 );

		await page.goto( `/?product_cat=furniture` );
		await expect( card( page, 'Walnut shelf' ) ).toHaveCount( 1 );
		await expect( card( page, 'Sofa' ) ).toHaveCount( 1 );

		await page.goto( `/?post_type=product&p=${ ids.walnut_shelf }` );
		await expect( page.locator( 'p.perfmto-making-time' ) ).toHaveCount( 1 );
		await expect( page.locator( '.related p.perfmto-making-time' ) ).toHaveCount( 0 );
	} );

	test( 'the block in a product loop on a block theme', async ( { page } ) => {
		testsCli( 'wp theme activate twentytwentyfive' );
		const content = '<!-- wp:query {"query":{"perPage":24,"postType":"product","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- wp:performant/made-to-order /--><!-- /wp:post-template --></div><!-- /wp:query -->';
		pageId = testsCli( `wp post create --post_type=page --post_title="Loop" --post_name=perfmto-loop --post_status=publish --post_content='${ content }' --porcelain` ).trim();
		await page.goto( '/perfmto-loop/' );
		for ( const name of [ 'Oak table', 'Walnut shelf', 'Sofa', 'Mug' ] ) {
			await expect( page.locator( '.wp-block-post', { hasText: name } ).locator( 'p.perfmto-making-time' ), name ).toHaveCount( 1 );
		}
		await expect( page.locator( '.wp-block-post', { hasText: 'Linen cushion' } ).locator( 'p.perfmto-making-time' ) ).toHaveCount( 0 );
		await expect( page.locator( '.wp-block-post', { hasText: 'Gift card' } ).locator( 'p.perfmto-making-time' ) ).toHaveCount( 0 );
	} );
} );
