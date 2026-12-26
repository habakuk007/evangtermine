// Event pages with a real page cache plugin, Cache Enabler (issue #124). Run with: npm run test:e2e:seo
//
// A page cache only serves visitors who are not logged in. A cached event page keeps its content until the cache of that
// plugin ends or "Clear cache" is used: this is documented behaviour, the plugin does not learn of a change in the calendar.
const { test, expect } = require( '../helpers' );

const PATH = '/veranstaltung/2026-11-12-offener-kreis-1001/';
const GONE = '/veranstaltung/2026-12-09-x-3001/';
const FILE = 'cache-enabler/cache-enabler.php';

test.use( { setup: { options: { evangtermine_mode: 'json', vid: '', region: '407' } } } );

test.afterAll( async ( { request } ) => {
	await request.post( '/?et_e2e=plugins', { data: { active: [] } } );
} );

test( 'a locked event disappears after "Clear cache"; errors are not cached', async ( { playwright, baseURL, site } ) => {
	await site.call( 'event-page' );
	expect( ( await site.call( 'plugins', { active: [ FILE ] } ) ).active ).toEqual( [ FILE ] );
	// The cookie tells Playground not to log the visitor in; it is not one of WordPress, so the page cache works.
	const visitor = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] }, extraHTTPHeaders: { Accept: 'text/html', Cookie: 'playground_auto_login_already_happened=1' } } );
	const cached = async ( path ) => {
		const response = await visitor.get( path, { maxRedirects: 0 } );
		return { status: response.status(), text: await response.text() };
	};

	expect( ( await cached( PATH ) ).status ).toBe( 200 );
	const second = await cached( PATH );
	expect( second.text ).toContain( 'Cache Enabler' );
	expect( second.text ).toContain( 'Offener Kreis' );

	// 503 while the calendar is down: not stored, the page works again at once.
	await site.config( { fail: 'http500' } );
	const other = '/veranstaltung/2026-11-13-veranstaltung-1002/';
	expect( ( await cached( other ) ).status ).toBe( 503 );
	await site.config( { fail: '' } );
	expect( ( await cached( other ) ).status ).not.toBe( 503 );
	expect( ( await cached( GONE ) ).status ).toBe( 404 );

	// The organiser locks the event: the page cache still has the old page, "Clear cache" removes it.
	await site.config( { locked: [ '1001' ] } );
	expect( ( await cached( PATH ) ).status ).toBe( 200 );
	await site.call( 'clear-all' );
	expect( ( await cached( PATH ) ).status ).toBe( 410 );
	await visitor.dispose();
} );
