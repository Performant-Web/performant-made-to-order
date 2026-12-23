import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';

// Org pain suite, no-email (SPEC §6 Must never 5, §12): with the setting off, the emails WooCommerce
// sends for a fixture order are byte-identical with the plugin active and inactive, and the plugin
// itself never calls wp_mail(). The test-only mu-plugin tests/e2e/fixtures/mail-capture.php sends
// nothing and notes each wp_mail() call. The order is built with WP-CLI: checkout.spec already
// proves the recording, this one is about the emails.
const SLUG = 'performant-made-to-order-for-woocommerce';
const OURS = `plugins/${ SLUG }/`;
const EMAILS = [ 'WC_Email_Customer_Processing_Order', 'WC_Email_New_Order' ];

type Mail = { to: unknown; subject: string; message: string; caller: string };

const captureOn = (): void => {
	testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/${ SLUG }/tests/e2e/fixtures/mail-capture.php wp-content/mu-plugins/perfmto-mail-capture.php && rm -f wp-content/perfmto-mail.jsonl` );
};
const captureOff = (): void => {
	testsCli( 'rm -f wp-content/mu-plugins/perfmto-mail-capture.php wp-content/perfmto-mail.jsonl' );
};
const readCapture = (): Mail[] => {
	const lines = testsCli( 'cat wp-content/perfmto-mail.jsonl 2>/dev/null || true; rm -f wp-content/perfmto-mail.jsonl' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as Mail );
};

test.describe( 'Org pain suite: no email', () => {
	test.describe.configure( { timeout: 300_000 } );

	let product = '';
	let order = '';
	const allMail: Mail[] = [];
	let savedSettings = '';
	let savedFormat = '';

	/** Trigger one WooCommerce email for the order and return what it tried to send. */
	const send = ( email: string ): Mail => {
		testsCli( `wp eval 'add_filter( "woocommerce_new_order_email_allows_resend", "__return_true" ); $o = wc_get_order( ${ order } ); $e = WC()->mailer()->get_emails(); $e["${ email }"]->trigger( ${ order } );'` );
		const mails = readCapture();
		allMail.push( ...mails );
		expect( mails.length, `${ email } sent a mail` ).toBeGreaterThan( 0 );
		return mails[ 0 ];
	};

	const setShowOnOrders = ( on: boolean ): void => {
		testsCli( `wp eval '$s = get_option( "perfmto_settings", array() ); $s = is_array( $s ) ? $s : array(); $s["show_on_orders"] = ${ on ? 'true' : 'false' }; update_option( "perfmto_settings", $s );'` );
	};

	test.beforeAll( () => {
		captureOn();
		savedSettings = testsCli( 'wp option get perfmto_settings --format=json || true' ).trim();
		savedFormat = testsCli( 'wp option get date_format || true' ).trim();
		testsCli( 'wp plugin activate ' + SLUG );
		testsCli( 'wp option update date_format "F j, Y"' );
		product = testsCli( 'wp wc product create --name="Oak table" --type=simple --regular_price=10 --user=1 --porcelain' ).trim();
		testsCli( `wp post meta update ${ product } _perfmto_mode own && wp post meta update ${ product } _perfmto_from 5 && wp post meta update ${ product } _perfmto_to 7 && wp post meta update ${ product } _perfmto_when always` );
		order = testsCli(
			`wp eval '$o = wc_create_order(); $o->add_product( wc_get_product( ${ product } ), 1 ); $o->set_billing_email( "shopper@example.com" ); $o->set_billing_first_name( "Pat" ); $o->set_billing_last_name( "Shopper" ); $o->calculate_totals(); $o->set_status( "pending" ); $o->update_meta_data( "_perfmto_ready_by", "2027-01-22" ); $o->update_meta_data( "_perfmto_computed_at", "2027-01-22" ); foreach ( $o->get_items() as $i ) { $i->update_meta_data( "_perfmto_from_date", "2027-01-20" ); $i->update_meta_data( "_perfmto_to_date", "2027-01-22" ); $i->update_meta_data( "_perfmto_days", "5-7" ); $i->update_meta_data( "_perfmto_source", "product" ); $i->save(); } $o->save(); echo $o->get_id();'`
		).trim();
	} );

	test.afterAll( () => {
		testsCli( 'wp plugin activate ' + SLUG );
		if ( order ) {
			testsCli( `wp post delete ${ order } --force; wp wc shop_order delete ${ order } --force=true --user=1` );
		}
		if ( product ) {
			testsCli( `wp post delete ${ product } --force` );
		}
		testsCli( savedSettings ? `wp option update perfmto_settings '${ savedSettings }' --format=json` : 'wp option delete perfmto_settings' );
		testsCli( `wp option update date_format "${ savedFormat }"` );
		captureOff();
	} );

	test( 'with the setting off, the order emails are byte-identical with the plugin active and inactive', () => {
		setShowOnOrders( false );
		const active = EMAILS.map( send );
		testsCli( 'wp plugin deactivate ' + SLUG );
		const inactive = EMAILS.map( send );
		testsCli( 'wp plugin activate ' + SLUG );
		EMAILS.forEach( ( email, i ) => {
			expect( active[ i ].message, `${ email } body` ).not.toBe( '' );
			expect( inactive[ i ].subject, `${ email } subject` ).toBe( active[ i ].subject );
			expect( inactive[ i ].message, `${ email } body` ).toBe( active[ i ].message );
		} );
	} );

	test( 'with the setting on, the customer processing email carries the estimate line', () => {
		setShowOnOrders( true );
		const mail = send( EMAILS[ 0 ] );
		expect( mail.message ).toMatch( /Estimated ready to ship:\s*January 20, 2027\s*(–|&ndash;|&#8211;)\s*January 22, 2027/ );
	} );

	test( 'no captured mail comes from our files', () => {
		expect( allMail.length ).toBeGreaterThan( 0 );
		expect( allMail.filter( ( mail ) => mail.caller.startsWith( OURS ) ) ).toEqual( [] );
	} );
} );
