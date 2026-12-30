// Runs the E2E tests with the real SEO plugins (ET_E2E_SEO=1): installs them in the test site and runs the project "seo".
// A small wrapper, so the same command works in bash, PowerShell and CI. See tests/e2e/README.md.
const { spawnSync } = require( 'child_process' );

const args = [ 'playwright', 'test', '--config=tests/e2e/playwright.config.js', '--project=seo', ...process.argv.slice( 2 ) ];
const result = spawnSync( 'npx', args, {
	stdio: 'inherit',
	shell: true,
	env: { ...process.env, ET_E2E_SEO: '1' },
} );
process.exit( null === result.status ? 1 : result.status );
