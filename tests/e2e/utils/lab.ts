import { testsCli } from './debug-log';

/** The request header that sets the lab clock (tests/e2e/fixtures/lab-clock.php). */
export const LAB_HEADER = 'X-Perfmto-Lab-Now';

/**
 * Test-only lab clock (SPEC §12): `on` copies tests/e2e/fixtures/lab-clock.php into the tests site's
 * mu-plugins, `off` removes it. A spec that uses it sends LAB_HEADER with each request.
 */
export function labClock( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-made-to-order-for-woocommerce/tests/e2e/fixtures/lab-clock.php wp-content/mu-plugins/perfmto-lab-clock.php'
			: 'rm -f wp-content/mu-plugins/perfmto-lab-clock.php'
	);
}

/**
 * Test-only page-cache stand-in (SPEC §12, tests/e2e/fixtures/page-cache.php): `on` copies it into the tests
 * site's mu-plugins with no stored copies, `off` removes it and the stored copies.
 */
export function labPageCache( action: 'on' | 'off' ): void {
	const folder = '"$(php -r \'echo sys_get_temp_dir();\')/perfmto-lab-page-cache"';
	testsCli(
		action === 'on'
			? `rm -rf ${ folder } && mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-made-to-order-for-woocommerce/tests/e2e/fixtures/page-cache.php wp-content/mu-plugins/perfmto-lab-page-cache.php`
			: `rm -f wp-content/mu-plugins/perfmto-lab-page-cache.php && rm -rf ${ folder }`
	);
}
