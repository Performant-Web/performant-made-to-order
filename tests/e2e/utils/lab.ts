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
