// Event pages with a real page cache plugin, Cache Enabler (issue #124). Run with: npm run test:e2e:seo
//
// A page cache only serves visitors who are not logged in. A cached event page keeps its content until the cache of that
// plugin ends or "Clear cache" is used: this is documented behaviour, the plugin does not learn of a change in the calendar.
const { test, expect, openExperts } = require( '../helpers' );

const PATH = '/veranstaltung/2026-11-12-offener-kreis-1001/';
const GONE = '/veranstaltung/2026-12-09-x-30010/';
const FILE = 'cache-enabler/cache-enabler.php';

test.use( { setup: { options: { evangtermine_mode: 'json', vid: '', region: '407' } } } );

test.afterAll( async ( { request } ) => {
	await request.post( '/?et_e2e=plugins', { data: { active: [] } } );
} );

let visitor;

test.beforeEach( async ( { playwright, baseURL, site } ) => {
	await site.call( 'event-page' );
	expect( ( await site.call( 'plugins', { active: [ FILE ] } ) ).active ).toEqual( [ FILE ] );
	// The cookie tells Playground not to log the visitor in; it is not one of WordPress, so the page cache works.
	visitor = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] }, extraHTTPHeaders: { Accept: 'text/html', Cookie: 'playground_auto_login_already_happened=1' } } );
} );

test.afterEach( async () => {
	await visitor.dispose();
} );

async function get( path ) {
	const response = await visitor.get( path, { maxRedirects: 0 } );
	return { status: response.status(), text: await response.text(), location: response.headers().location || '' };
}

// The page is in the page cache: the second answer has the signature of Cache Enabler.
async function store( path ) {
	expect( ( await get( path ) ).status ).toBe( 200 );
	const second = await get( path );
	expect( second.status ).toBe( 200 );
	expect( second.text ).toContain( 'Cache Enabler' );
	return second;
}

// Issue #292: without this, visitors keep the old links after a change.
test( 'a changed setting empties the page cache, saving without a change does not', async ( { page } ) => {
	await openExperts( page );
	await page.goto( '/wp-admin/options-general.php?page=options.php' );
	// The first time it stores the options that did not exist yet, which is a change.
	await page.locator( '#submit' ).click();
	await expect( page.locator( '#setting-error-settings_updated' ) ).toBeVisible();
	await store( PATH );
	await page.goto( '/wp-admin/options-general.php?page=options.php' );
	await page.locator( '#submit' ).click();
	await expect( page.locator( '#setting-error-settings_updated' ) ).toBeVisible();
	expect( ( await get( PATH ) ).text ).toContain( 'Cache Enabler' );

	await page.locator( '#et_option_popup' ).selectOption( 'never' );
	await page.locator( '#submit' ).click();
	await expect( page.locator( '#setting-error-settings_updated' ) ).toBeVisible();
	expect( ( await get( PATH ) ).text ).not.toContain( 'Cache Enabler' );
} );

// An empty value: the version before did not store it (update from 3.x). The last one: another ZIP of the same version (#305).
for ( const version of [ '3.8.0', '', 'same version, other build' ] ) {
	test( `the first request after an update of the plugin (${ version || 'none stored' }) empties the page cache`, async ( { page, site } ) => {
		await store( PATH );
		// The version of the plugin at run time: with a fixed number the next release would silently make this an older version.
		const stored = version.startsWith( 'same' ) ? `${ ( await site.call( 'info' ) ).plugin }|0123456789ab` : version;
		await site.reset( { options: { evangtermine_mode: 'json', vid: '', region: '407', evangtermine_version: stored } } );
		await page.goto( '/wp-admin/' );
		expect( ( await get( PATH ) ).text ).not.toContain( 'Cache Enabler' );
		// Only once.
		await store( PATH );
		await page.goto( '/wp-admin/' );
		expect( ( await get( PATH ) ).text ).toContain( 'Cache Enabler' );
	} );
}

test( 'errors are not cached', async ( { site } ) => {
	// 503 while the calendar is down: the page works again at once.
	await site.config( { fail: 'http500' } );
	expect( ( await get( PATH ) ).status ).toBe( 503 );
	await site.config( { fail: '' } );
	await site.call( 'clear-all' );
	expect( ( await get( PATH ) ).status ).toBe( 200 );

	expect( ( await get( GONE ) ).status ).toBe( 404 );
	const again = await get( GONE );
	expect( again.status ).toBe( 404 );
	expect( again.text ).not.toContain( 'Cache Enabler' );
} );

// Issue #336: after a short outage visitors saw the message until the page cache ended.
for ( const mode of [ 'json', 'compat' ] ) {
	for ( const path of [ '/et-veranstalter/', '/et-panels/', '/et-teaser/' ] ) {
		test( `the message "currently unavailable" is not cached (${ mode }, ${ path })`, async ( { site } ) => {
			await site.reset( { options: { evangtermine_mode: mode, vid: '', region: '407' } } );
			await site.call( 'clear-all' );
			await site.config( { fail: 'http500' } );
			for ( let visit = 0; visit < 2; visit++ ) {
				const failed = ( await get( path ) ).text;
				expect( failed ).toMatch( /currently unavailable|derzeit nicht verfügbar/ );
				expect( failed ).not.toContain( 'Cache Enabler' );
			}
			// Without "Clear cache": the events are back with the next visit, and now the page is cached.
			await site.config( { fail: '' } );
			const works = await store( path );
			expect( works.text ).not.toMatch( /currently unavailable|derzeit nicht verfügbar/ );
			expect( works.text ).toContain( 'Offener Kreis' );
		} );
	}
}

test( 'a list without its number of events is not cached', async ( { site } ) => {
	await site.call( 'clear-all' );
	await site.config( { fail: 'count' } );
	for ( let visit = 0; visit < 2; visit++ ) {
		const incomplete = ( await get( '/et-veranstalter/' ) ).text;
		expect( incomplete ).toContain( 'Offener Kreis' );
		expect( incomplete ).not.toContain( 'et_pager_next' );
		expect( incomplete ).not.toContain( 'Cache Enabler' );
	}
	await site.config( { fail: '' } );
	expect( ( await store( '/et-veranstalter/' ) ).text ).toContain( 'et_pager_next' );
} );

// Issue #338: some servers let browsers keep a page for 30 days if it says nothing itself.
test( 'browsers ask the server each time for pages with events, page caches store them', async ( { site } ) => {
	for ( const path of [ PATH, '/veranstaltung/', '/et-veranstalter/', '/et-teaser/' ] ) {
		await site.call( 'clear-all' );
		const headers = ( await visitor.get( path ) ).headers();
		expect( headers[ 'cache-control' ], path ).toBe( 'max-age=0, must-revalidate' );
		expect( Date.parse( headers.expires ), path ).toBeLessThanOrEqual( Date.now() + 5000 );
		await store( path );
	}
	expect( ( await visitor.get( '/et-veranstalter/?et_page=2' ) ).headers()[ 'cache-control' ] ).toBe( 'max-age=0, must-revalidate' );
	// A page without events is not our business.
	expect( ( await visitor.get( '/sample-page/' ) ).headers()[ 'cache-control' ] || '' ).not.toContain( 'max-age=0, must-revalidate' );
} );

const CHANGES = [
	{ name: 'locked', config: { locked: [ '1001' ] }, status: 410 },
	{ name: 'deleted', config: { deleted: [ '1001' ] }, status: 410 },
	{ name: 'moved', config: { titles: { 1001: 'Neuer Kreis' } }, status: 301, location: /\/veranstaltung\/2026-11-12-neuer-kreis-1001\/$/ },
];
for ( const change of CHANGES ) {
	test( `a ${ change.name } event: the page cache keeps the old page until "Clear cache"`, async ( { site } ) => {
		expect( ( await store( PATH ) ).text ).toContain( 'Offener Kreis' );
		await site.config( change.config );
		expect( ( await get( PATH ) ).status ).toBe( 200 );
		await site.call( 'clear-all' );
		const after = await get( PATH );
		expect( after.status ).toBe( change.status );
		expect( after.location ).toMatch( change.location || /^$/ );
	} );
}
