// End-to-end tests against the site of tests/env/setup.sh. One worker, and one run at a time:
// the site is shared. Another site: COMPOSE_PROJECT_NAME and OPF_PORT, as for setup.sh.
const { defineConfig, devices } = require( '@playwright/test' );

const project = process.env.COMPOSE_PROJECT_NAME || 'openforms-test';
const url = process.env.OPF_URL || process.env.OPF_BASE || `http://localhost:${ process.env.OPF_PORT || 8150 }`;
// The helpers of the panel's tests read these.
process.env.OPF_URL = url;
process.env.OPF_BASE = url;

module.exports = defineConfig( {
	testDir: 'tests/e2e',
	testMatch: '**/*.spec.js',
	// A folder for each site, so that runs on two sites do not clear each other's.
	outputDir: `dist/test-results/${ project }`,
	globalSetup: require.resolve( './tests/e2e/lock.js' ),
	workers: 1,
	timeout: 60000,
	reporter: [ [ 'list' ] ],
	use: {
		...devices[ 'Desktop Chrome' ],
		baseURL: url,
		screenshot: 'only-on-failure',
	},
} );
