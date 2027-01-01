// Pages of the event series (issue #321). The dates of the mock (`series: 'dates'`) are described at et_e2e_series_events().
const { test, expect, expectNoPhpMessages } = require( '../helpers' );

const OPTIONS = { evangtermine_mode: 'json', vid: '952', region: '407' };
const PATH = '/veranstaltung/reihe/kirchenkaffee-952-3001/';

test.use( { setup: { options: OPTIONS, series: 'dates' } } );

test.beforeEach( async ( { site } ) => {
	await site.call( 'event-page' );
} );

/** Address and status of a request without following the redirect. */
async function target( request, url ) {
	const response = await request.get( url, { maxRedirects: 0 } );
	const location = response.headers().location;
	return [ response.status(), location ? location.replace( /^https?:\/\/[^/]+/, '' ) : '' ];
}

/** Path of the page of a date, from the list of the series. */
async function pathOf( page, id ) {
	await page.goto( PATH );
	return new URL( await page.locator( `.et_event a[href$="-${ id }/"]` ).first().getAttribute( 'href' ) ).pathname;
}

// Without the list of the widget that the test site has in its footer on every page.
const calendarRequests = async ( page, site ) => ( await site.requests( page, { module: 'json' } ) ).filter( ( entry ) => '3' !== entry.query.itemsPerPage );

test( 'the page has the content once and all dates; a cold page needs three requests, the next one none', async ( { page, site } ) => {
	const response = await page.goto( PATH );
	expect( response.status() ).toBe( 200 );
	const json = await calendarRequests( page, site );
	expect( json.map( ( entry ) => ( entry.query.ID ? 'event' : ( entry.query.past ? 'past' : 'coming' ) ) ).sort() ).toEqual( [ 'coming', 'event', 'past' ] );
	for ( const entry of json.filter( ( item ) => ! item.query.ID ) ) {
		expect( entry.query ).toMatchObject( { vid: '952', region: '407', own: 'all', dest: 'all' } );
	}

	await expect( page.locator( 'h1' ) ).toHaveText( 'Kirchenkaffee' );
	await expect( page.locator( 'h1' ) ).toHaveCount( 1 );
	expect( await page.title() ).toContain( 'Kirchenkaffee: all dates' );
	await expect( page.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', new RegExp( `${ PATH }$` ) );
	const event = page.locator( 'article.et_event' );
	await expect( event.getByText( 'Kaffee und Gespräche nach dem Gottesdienst.' ) ).toHaveCount( 1 );
	await expect( event.locator( '.et_series_next' ) ).toContainText( 'Gemeindehaus Musterstadt' );

	// In order, the detached date with its place, the cancelled one with its title. Not those of organiser 988.
	const ids = async ( selector ) => ( await event.locator( selector ).evaluateAll( ( links ) => links.map( ( link ) => link.getAttribute( 'href' ).match( /-(\d+)\/$/ )[ 1 ] ) ) );
	expect( await ids( '.et_series .et_series_dates a' ) ).toEqual( [ '6001', '6002', '6003', '6004' ] );
	await expect( event.locator( '.et_series li' ).nth( 2 ) ).toContainText( 'Friedenskirche' );
	await expect( event.locator( '.et_series li' ).nth( 3 ) ).toContainText( 'entfällt: Kirchenkaffee' );
	// The past dates are collapsed and open with the keyboard.
	expect( await ids( '.et_series_past a' ) ).toEqual( [ '6005', '6006' ] );
	await expect( event.locator( '.et_series_past a' ).first() ).toBeHidden();
	await event.locator( '.et_series_past summary' ).focus();
	await page.keyboard.press( 'Enter' );
	await expect( event.locator( '.et_series_past a' ).first() ).toBeVisible();
	await expect( event.getByRole( 'heading', { name: 'Upcoming dates' } ) ).toBeVisible();
	await expect( event.getByRole( 'list' ).first() ).toBeVisible();

	await page.goto( PATH );
	expect( await calendarRequests( page, site ) ).toHaveLength( 3 );
} );

test( 'the page fits on a phone and an AMP page needs no script', async ( { page } ) => {
	await page.setViewportSize( { width: 320, height: 700 } );
	await page.goto( `${ PATH }?et_e2e_amp=1` );
	expect( await page.locator( '.et_event, .et_event *' ).evaluateAll( ( all ) => all.filter( ( element ) => element.getClientRects().length && element.getBoundingClientRect().right > window.innerWidth + 1 ).length ) ).toBe( 0 );
	for ( const link of await page.locator( '.et_series_dates a:visible, .et_series_past summary' ).all() ) {
		expect( ( await link.boundingBox() ).height ).toBeGreaterThanOrEqual( 44 );
	}
	await expect( page.locator( '.et_event script, .et_event button' ) ).toHaveCount( 0 );
} );

test( 'there is one address for a series, other ones redirect', async ( { page, request, site } ) => {
	for ( const other of [ 'alter-titel-952-3001', '952-3001', 'KIRCHENKAFFEE-952-3002', 'kirchenkaffee-952-3003', 'kirchenkaffee-5-3001' ] ) {
		expect( await target( request, `/veranstaltung/reihe/${ other }/` ), other ).toEqual( [ 301, PATH ] );
	}
	expect( await target( request, '/veranstaltung/reihe/x-952-3001/?utm_source=brief' ) ).toEqual( [ 301, `${ PATH }?utm_source=brief` ] );
	// Only one date: its own page.
	const [ status, location ] = await target( request, '/veranstaltung/reihe/gemeindefest-952-3030/' );
	expect( status ).toBe( 301 );
	expect( location ).toMatch( /^\/veranstaltung\/\d{4}-\d{2}-\d{2}-gemeindefest-6011\/$/ );

	// The address of a base page that was renamed.
	await site.call( 'event-page', { slug: 'termin' } );
	try {
		await page.goto( '/termin/' );
		expect( await target( request, PATH ) ).toEqual( [ 301, PATH.replace( 'veranstaltung', 'termin' ) ] );
	} finally {
		await site.call( 'event-page', { slug: 'veranstaltung', parent: 0 } );
	}
} );

test( 'unknown series and those of other organisers are a 404, whatever the address says', async ( { page, request, site } ) => {
	for ( const path of [ 'kirchenkaffee-952-9999', 'kirchenkaffee-988-3010', 'x-0-3001' ] ) {
		expect( ( await request.get( `/veranstaltung/reihe/${ path }/?vid=988` ) ).status(), path ).toBe( 404 );
	}
	await page.goto( PATH );
	for ( const entry of await calendarRequests( page, site ) ) {
		expect( entry.query.vid || '952', entry.url ).toBe( '952' );
	}
} );

test( 'two organisers with the same title have two series', async ( { page, site } ) => {
	await site.reset( { options: { ...OPTIONS, vid: '952,988' }, series: 'dates' } );
	await site.call( 'event-page' );
	await page.goto( '/veranstaltung/reihe/kirchenkaffee-988-3010/' );
	await expect( page.locator( '.et_series_dates a' ) ).toHaveCount( 2 );
	await expect( page.locator( '.et_event' ) ).toContainText( 'Dekanat Nebenstadt' );
	await page.goto( PATH );
	await expect( page.locator( '.et_series .et_series_dates a' ) ).toHaveCount( 4 );
} );

test( 'a series of internal dates follows the setting for internal events', async ( { page, site } ) => {
	const path = '/veranstaltung/reihe/teamsitzung-952-3020/';
	expect( ( await page.goto( path ) ).headers()[ 'x-robots-tag' ] ).toContain( 'noindex' );
	await expect( page.locator( '.et_event_internal' ) ).toBeVisible();
	await site.reset( { options: { ...OPTIONS, evangtermine_internal_robots: 'index' }, series: 'dates' } );
	await site.call( 'event-page' );
	expect( ( await page.goto( path ) ).headers()[ 'x-robots-tag' ] || '' ).not.toContain( 'noindex' );
} );

test( 'without an answer of the calendar: 503, later the known dates', async ( { page, request, site } ) => {
	await site.config( { fail: 'error' } );
	expect( ( await request.get( PATH ) ).status() ).toBe( 503 );
	await site.config( { fail: '', ttl: 1 } );
	expect( ( await request.get( PATH ) ).status() ).toBe( 200 );
	await page.waitForTimeout( 2500 );
	await site.config( { fail: 'error' } );
	expect( ( await page.goto( PATH ) ).status() ).toBe( 200 );
	await expect( page.locator( '.et_series .et_series_dates a' ) ).toHaveCount( 4 );
	await expectNoPhpMessages( page );
} );

test( 'the event page links to the series with four requests, the popup too', async ( { page, site } ) => {
	const path = await pathOf( page, '6003' );
	await site.reset( { options: OPTIONS, series: 'dates' } );
	await site.call( 'event-page' );
	await page.goto( path );
	// The event, its day, the coming and the past dates.
	expect( await calendarRequests( page, site ) ).toHaveLength( 4 );
	await expect( page.locator( '.et_event_series a' ) ).toHaveAttribute( 'href', new RegExp( `${ PATH }$` ) );
	// The further dates are those of the whole series, not only of the detached date.
	await expect( page.locator( '.et_event_dates a' ) ).toHaveCount( 3 );
	await expect( page.locator( '.et_event_dates a' ).last() ).toContainText( 'entfällt: Kirchenkaffee' );
	await page.locator( '.et_event_series a' ).click();
	await expect( page.locator( '.et_series' ) ).toBeVisible();
	expect( await calendarRequests( page, site ), 'only the event 6001 for the content' ).toHaveLength( 5 );

	// A list with the organiser of the settings: the dates of the mock have no answer for `vid=all`.
	await page.goto( '/et-veranstalter-1474/' );
	await page.locator( '.et_content_row a.et_link_title[href$="-6001/"]' ).click();
	const dialog = page.locator( 'dialog.et_popup' );
	await expect( dialog.locator( '.et_event_series a' ) ).toHaveAttribute( 'href', new RegExp( `${ PATH }$` ) );
} );

test( 'switched off: no link, no sitemap, 404, and one request less', async ( { page, request, site } ) => {
	const path = await pathOf( page, '6001' );
	await site.reset( { options: { ...OPTIONS, evangtermine_series: '0' }, series: 'dates' } );
	await site.call( 'event-page' );
	expect( ( await request.get( PATH ) ).status() ).toBe( 404 );
	await page.goto( path );
	await expect( page.locator( '.et_event_dates a' ) ).toHaveCount( 3 );
	await expect( page.locator( '.et_event_series' ) ).toHaveCount( 0 );
	expect( await calendarRequests( page, site ) ).toHaveLength( 3 );
	expect( ( await site.call( 'sitemap', { build: true } ) ).built ).toBe( true );
	expect( await ( await request.get( '/wp-sitemap.xml' ) ).text() ).not.toContain( 'evangtermine-series' );
} );

test( 'the sitemap has the series with an upcoming date, but not the internal ones', async ( { request, site } ) => {
	expect( ( await site.call( 'sitemap', { build: true } ) ).built ).toBe( true );
	expect( await ( await request.get( '/wp-sitemap.xml' ) ).text() ).toContain( '/wp-sitemap-evangtermine-series-1.xml' );
	const xml = await ( await request.get( '/wp-sitemap-evangtermine-series-1.xml' ) ).text();
	expect( xml.match( /<loc>[^<]*<\/loc>/g ) ).toEqual( [ expect.stringContaining( PATH ) ] );
	expect( xml ).toContain( '<lastmod>2026-07-16' );
} );
