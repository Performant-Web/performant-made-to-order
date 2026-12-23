import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from './utils/debug-log';

// SPEC §8 F3: the block on a block theme and the shortcode on a classic theme, each once.
test.describe( 'Embed', () => {
	let id = '';
	let original = '';

	test.beforeAll( () => {
		original = testsCli( 'wp theme list --status=active --field=name' ).trim();
		id = testsCli( 'wp wc product create --name="Oak table" --type=simple --regular_price=10 --user=1 --porcelain' ).trim();
		testsCli( `wp post meta update ${ id } _perfmto_mode own && wp post meta update ${ id } _perfmto_from 5 && wp post meta update ${ id } _perfmto_to 7 && wp post meta update ${ id } _perfmto_when always` );
	} );

	test.afterAll( () => {
		testsCli( `wp theme activate ${ original }` );
		testsCli( `wp eval '$s = get_option( "perfmto_settings", array() ); $s["auto_place"] = true; update_option( "perfmto_settings", $s );'` );
		testsCli( 'rm -rf wp-content/themes/perfmto-classic && wp option delete theme_mods_perfmto-classic || true' );
		testsCli( 'wp post delete $(wp post list --post_type=wp_template --name=single-product --format=ids) --force || true' );
		if ( id ) {
			testsCli( `wp post delete ${ id } --force` );
		}
	} );

	test( 'block in the Single Product template, once', async ( { page } ) => {
		testsCli( 'wp theme activate twentytwentyfive' );
		const content = '<!-- wp:post-title /--><!-- wp:performant/made-to-order /--><!-- wp:post-content /-->';
		testsCli( `wp post create --post_type=wp_template --post_name=single-product --post_title="Single Product" --post_status=publish --post_content='${ content }' --porcelain && wp term create wp_theme twentytwentyfive >/dev/null 2>&1; true` );
		const tid = testsCli( 'wp post list --post_type=wp_template --name=single-product --field=ID' ).trim();
		testsCli( `wp post term set ${ tid } wp_theme twentytwentyfive` );
		await page.goto( `/?post_type=product&p=${ id }` );
		await expect( page.locator( 'p.perfmto-making-time' ) ).toHaveCount( 1 );
	} );

	test( 'shortcode on a classic theme with automatic placement off, once', async ( { page } ) => {
		// The dev stack ships only block themes, so make a bare classic one for this test.
		testsCli( 'mkdir -p wp-content/themes/perfmto-classic && cd wp-content/themes/perfmto-classic && printf "/*\\nTheme Name: PerfMTO Classic\\n*/\\n" > style.css && printf "<?php wp_head(); ?><body>" > header.php && printf "<?php wp_footer(); ?></body>" > footer.php && printf "<?php get_header(); while ( have_posts() ) { the_post(); the_content(); } get_footer();" > index.php' );
		testsCli( 'wp theme activate perfmto-classic' );
		testsCli( `wp eval '$s = get_option( "perfmto_settings", array() ); $s["auto_place"] = false; update_option( "perfmto_settings", $s );'` );
		testsCli( `wp post update ${ id } --post_content='[performant_made_to_order]'` );
		await page.goto( `/?post_type=product&p=${ id }` );
		await expect( page.locator( 'p.perfmto-making-time' ) ).toHaveCount( 1 );
	} );
} );
