// Playwright configuration for the end-to-end tests. See tests/e2e/README.md.
const fs = require( 'fs' );
const path = require( 'path' );
const { defineConfig, devices } = require( '@playwright/test' );

// Port 9400 (the default of Playground) is inside a reserved range on some Windows machines.
const multisiteRun = '1' === process.env.ET_E2E_MULTISITE;
const port = process.env.ET_E2E_PORT || ( multisiteRun ? '80' : '8881' );
const php = process.env.ET_E2E_PHP || '8.3';
const wp = process.env.ET_E2E_WP || 'latest';
const baseURL = '80' === port ? 'http://127.0.0.1' : `http://127.0.0.1:${ port }`;

// Folder for files that the tests create (not in Git).
// A run with its own port in ET_E2E_RUN (see run-parallel.js) gets its own folders, so several runs do not disturb each other.
const run = ( process.env.ET_E2E_RUN || '' ).replace( /[^a-z0-9-]/gi, '' );
const tmpName = run ? `.tmp/${ run }` : '.tmp';
const tmpDir = path.join( __dirname, tmpName );

// Playground CLI 3.1 ignores --php and --wp when the blueprint is a file: only "preferredVersions" in the
// blueprint counts. So the tests start Playground with a copy of blueprint.json that has the wanted versions.
const blueprint = JSON.parse( fs.readFileSync( path.join( __dirname, 'blueprint.json' ), 'utf8' ) );
blueprint.preferredVersions = { php, wp };
// Multisite run (npm run test:e2e:multisite): the same site, converted to a network by Playground.
if ( multisiteRun ) {
	blueprint.steps.push( { step: 'enableMultisite' } );
}
// Plugin Check needs a current WordPress; the tests do not use it.
const [ major, minor ] = wp.split( '.' ).map( Number );
if ( 'latest' !== wp && ( major < 6 || ( 6 === major && minor < 3 ) ) ) {
	blueprint.plugins = blueprint.plugins.filter( ( slug ) => 'plugin-check' !== slug );
}
// Twenty Twenty-One is the default theme of WordPress 5.8. Activating it again fails in Playground, because this version
// prints a PHP notice without a web server.
if ( '5.8' === wp ) {
	blueprint.steps.filter( ( step ) => 'installTheme' === step.step ).forEach( ( step ) => ( step.options.activate = false ) );
}
// SEO run (npm run test:e2e:seo): the real SEO, sitemap and page cache plugins and a block theme from WordPress.org, not active.
if ( '1' === process.env.ET_E2E_SEO ) {
	for ( const slug of [ 'wordpress-seo', 'seo-by-rank-math', 'all-in-one-seo-pack', 'schema-and-structured-data-for-wp', 'google-sitemap-generator', 'xml-sitemap-feed', 'cache-enabler' ] ) {
		blueprint.steps.push( { step: 'installPlugin', pluginData: { resource: 'wordpress.org/plugins', slug }, options: { activate: false } } );
	}
	blueprint.steps.push( { step: 'installTheme', themeData: { resource: 'wordpress.org/themes', slug: 'twentytwentyfive' }, options: { activate: false } } );
}
fs.mkdirSync( tmpDir, { recursive: true } );
fs.writeFileSync( path.join( tmpDir, 'blueprint.json' ), JSON.stringify( blueprint, null, '	' ) );

module.exports = defineConfig( {
	testDir: path.join( __dirname, 'specs' ),
	globalSetup: path.join( __dirname, 'global-setup.js' ),
	outputDir: path.join( __dirname, 'test-results', run ),
	// All tests use the same WordPress site and change its settings, so they must run one after another.
	workers: 1,
	fullyParallel: false,
	forbidOnly: !! process.env.CI,
	retries: process.env.CI ? 1 : 0,
	// A request to Playground takes 2 to 3 seconds on a busy machine, some tests need several page loads.
	timeout: 180000,
	expect: { timeout: 20000 },
	reporter: [
		[ 'list' ],
		[ 'html', { outputFolder: path.join( __dirname, 'playwright-report', run ), open: 'never' } ],
	],
	use: {
		baseURL,
		// Login cookies of the administrator, written by global-setup.js.
		storageState: path.join( tmpDir, 'state.json' ),
		trace: 'retain-on-failure',
		screenshot: 'only-on-failure',
	},
	projects: [
		{
			// Default: the calendar host is replaced by the fixtures in tests/e2e/fixtures.
			name: 'mock',
			testIgnore: /(live|multisite|seo-plugins|page-cache|block-theme)\.spec\.js$/,
			use: { ...devices[ 'Desktop Chrome' ] },
		},
		{
			// Optional: uninstall in a multisite (npm run test:e2e:multisite starts the site as a network).
			name: 'multisite',
			testMatch: /multisite\.spec\.js$/,
			use: { ...devices[ 'Desktop Chrome' ] },
		},
		{
			// The real SEO, sitemap and page cache plugins, block theme (npm run test:e2e:seo).
			name: 'seo',
			testMatch: /(seo-plugins|page-cache|block-theme)\.spec\.js$/,
			use: { ...devices[ 'Desktop Chrome' ] },
		},
		{
			// Optional: a few checks against the real www.evangelische-termine.de (npm run test:e2e:live).
			name: 'live',
			testMatch: /live\.spec\.js$/,
			use: { ...devices[ 'Desktop Chrome' ] },
		},
	],
	webServer: {
		// One PHP process for the page cache plugin: each process keeps its own list of files and still sees deleted cache files.
		command: `npx wp-playground-cli server --auto-mount --login --port=${ port }${ '1' === process.env.ET_E2E_SEO ? ' --workers=1' : '' }${ multisiteRun ? " --site-url=http://127.0.0.1" : "" } --php=${ php } --wp=${ wp } --blueprint=tests/e2e/${ tmpName }/blueprint.json`,
		cwd: path.join( __dirname, '..', '..' ),
		// A static file: pages of WordPress redirect to the automatic login, which the check of Playwright cannot follow.
		url: `${ baseURL }/wp-includes/images/blank.gif`,
		reuseExistingServer: ! process.env.CI,
		// The first start downloads WordPress and can take a few minutes.
		timeout: 300000,
		stdout: 'pipe',
		stderr: 'pipe',
	},
} );
