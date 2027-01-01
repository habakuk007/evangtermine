// RSS feed and calendar with all events (issues #300 and #301), calendar with the internal events (#370).
const { test, expect, visit } = require( '../helpers' );

test.use( { setup: { options: { evangtermine_mode: 'json', vid: '952' } } } );

const RSS = '/veranstaltung/rss/';
const ICAL = '/veranstaltung/ical/';
const INTERNAL = '/veranstaltung/ical/interne-termine-evangelische-termine-test.ics';
// UUID version 5 of `https://www.evangelische-termine.de/d-<ID>`; must never change.
const UID = {
	5000: '6a7879f3-9483-536e-8f16-8cd370ac5be8',
	5001: 'b93b6faa-3572-54f1-8738-d47d6ecd91d9',
	5002: 'f5415673-605b-52d3-980e-5915286083d5',
};
const feedRequests = async ( site ) => ( await site.call( 'state' ) ).requests.filter( ( entry ) => entry.query.end && '300' === entry.query.itemsPerPage );

test.beforeEach( async ( { site } ) => {
	await site.call( 'event-page' );
} );

test( 'both feeds use the same requests, have stable IDs and are not indexed', async ( { page, request, site } ) => {
	const rss = await request.get( RSS );
	expect( rss.status() ).toBe( 200 );
	expect( rss.headers()[ 'content-type' ] ).toContain( 'application/rss+xml' );
	expect( rss.headers()[ 'x-robots-tag' ] ).toBe( 'noindex' );
	const xml = await rss.text();
	const parsed = await page.evaluate( ( text ) => {
		const doc = new DOMParser().parseFromString( text, 'application/xml' );
		return { error: doc.querySelectorAll( 'parsererror' ).length, guids: [ ...doc.querySelectorAll( 'item > guid' ) ].map( ( node ) => node.textContent ), links: [ ...doc.querySelectorAll( 'item > link' ) ].map( ( node ) => node.textContent ), categories: [ ...doc.querySelectorAll( 'item > category' ) ].map( ( node ) => node.textContent ), images: [ ...doc.querySelectorAll( 'item > enclosure' ) ].map( ( node ) => ( { url: node.getAttribute( 'url' ), type: node.getAttribute( 'type' ), length: Number( node.getAttribute( 'length' ) ) } ) ) };
	}, xml );
	expect( parsed.error ).toBe( 0 );
	expect( parsed.guids ).toEqual( [ UID[ 5001 ], UID[ 5002 ] ] );
	expect( parsed.links[ 0 ] ).toMatch( /\/veranstaltung\/\d{4}-\d{2}-\d{2}-sitemap-5001-5001\/$/ );
	expect( parsed.categories ).toEqual( [ 'Gottesdienste', 'Gottesdienste' ] );
	// The image comes from the own domain, never from the calendar.
	expect( parsed.images ).toHaveLength( 2 );
	expect( parsed.images[ 0 ].url ).toMatch( /^http:\/\/127\.0\.0\.1.*\/uploads\/evangtermine\/[a-f0-9]{40}\.png$/ );
	const image = await request.get( parsed.images[ 0 ].url );
	expect( image.headers()[ 'content-type' ] ).toBe( parsed.images[ 0 ].type );
	expect( ( await image.body() ).length ).toBe( parsed.images[ 0 ].length );

	const ical = await request.get( ICAL );
	expect( ical.status() ).toBe( 200 );
	expect( ical.headers()[ 'content-type' ] ).toContain( 'text/calendar' );
	const text = await ical.text();
	expect( text.match( /^UID:.*$/gm ).map( ( line ) => line.trim() ) ).toEqual( [ 5000, 5001, 5002 ].map( ( id ) => 'UID:' + UID[ id ] ) );
	expect( text ).toContain( 'X-WR-CALNAME:' );

	// Unchanged: no second transfer. And never a further request to the calendar.
	expect( ( await request.get( RSS, { headers: { 'If-None-Match': rss.headers().etag } } ) ).status() ).toBe( 304 );
	expect( await feedRequests( site ) ).toHaveLength( 3 );
} );

test( 'other spellings lead to the address, and without event pages there are no feeds', async ( { request, site } ) => {
	const response = await request.get( '/veranstaltung/RSS', { maxRedirects: 0 } );
	expect( response.status() ).toBe( 301 );
	expect( response.headers().location ).toMatch( /\/veranstaltung\/rss\/$/ );
	// The feed of WordPress itself is another one.
	expect( await ( await request.get( '/feed/' ) ).text() ).not.toContain( 'Sitemap 5001' );

	await site.reset( { options: { evangtermine_mode: 'compat', vid: '952' } } );
	// `/rss/` below a page is the comment feed of WordPress then.
	expect( await ( await request.get( RSS ) ).text() ).not.toContain( 'Sitemap 5001' );
	expect( ( await request.get( ICAL ) ).status() ).toBe( 404 );

	// Without an organizer there are no feeds, and WordPress does not lead to another page.
	await site.reset( { options: { evangtermine_mode: 'json', vid: '' } } );
	await site.call( 'event-page' );
	expect( ( await request.get( ICAL, { maxRedirects: 0 } ) ).status() ).toBe( 404 );
} );

test( 'the calendar does not answer: 503 without stored events', async ( { request, site } ) => {
	await site.config( { fail: 'error' } );
	const response = await request.get( ICAL );
	expect( response.status() ).toBe( 503 );
	expect( response.headers()[ 'retry-after' ] ).toBeTruthy();
} );

test( 'the page with all events announces the feed; links below the lists only with the setting', async ( { page } ) => {
	await visit( page, '/wp-admin/options-general.php?page=options.php' );
	const box = page.locator( '#et_option_feed_links' );
	await expect( box ).not.toBeChecked();
	await expect( page.locator( '.et_feed_address code' ) ).toHaveText( [ /\/veranstaltung\/rss\/$/, /\/veranstaltung\/ical\/$/ ] );
	const list = await page.locator( '#et_status a' ).first().getAttribute( 'href' );

	await visit( page, list );
	await expect( page.locator( 'head link[type="application/rss+xml"][href$="/veranstaltung/rss/"]' ) ).toHaveCount( 1 );
	await expect( page.locator( '.et_feeds' ) ).toHaveCount( 0 );
	await visit( page, '/et-panels/' );
	await expect( page.locator( 'head link[href$="/veranstaltung/rss/"]' ) ).toHaveCount( 0 );

	await visit( page, '/wp-admin/options-general.php?page=options.php' );
	await box.check();
	await page.locator( '#submit' ).click();
	await expect( box ).toBeChecked();
	for ( const path of [ '/et-veranstalter/', '/et-panels/' ] ) {
		await visit( page, path );
		await expect( page.locator( '.et_feeds a' ), path ).toHaveText( [ 'RSS feed', 'Subscribe to the calendar', 'Download the calendar file' ] );
		await expect( page.getByRole( 'link', { name: 'Subscribe to the calendar' } ) ).toHaveAttribute( 'href', /^webcal:\/\/.*\/veranstaltung\/ical\/$/ );
	}
	await visit( page, '/et-teaser/' );
	await expect( page.locator( '.et_feeds' ) ).toHaveCount( 0 );
} );

test.describe( 'calendar with the internal events (#370)', () => {
	const summaries = ( text ) => text.match( /^SUMMARY:.*$/gm ).map( ( line ) => line.trim() );

	test( 'off by default: 404, and no request for internal events', async ( { page, request, site } ) => {
		// Never the public calendar instead.
		for ( const path of [ INTERNAL, '/veranstaltung/ical/interne-termine', '/?et_feed=internal' ] ) {
			const response = await request.get( path, { maxRedirects: 0 } );
			expect( response.status(), path ).toBe( 404 );
			expect( await response.text(), path ).not.toContain( 'BEGIN:VCALENDAR' );
		}
		await request.get( ICAL );
		expect( ( await feedRequests( site ) ).map( ( entry ) => entry.query.dest ) ).toEqual( [ 'extern', 'extern', 'extern' ] );

		// The setting shows the address only while it works.
		await visit( page, '/wp-admin/options-general.php?page=options.php' );
		const box = page.locator( '#et_option_internal_ical' );
		const address = page.locator( '.et_feed_address code', { hasText: 'interne-termine' } );
		await expect( box ).not.toBeChecked();
		await expect( address ).toHaveCount( 0 );
		await box.check();
		await page.locator( '#submit' ).click();
		await expect( box ).toBeChecked();
		await expect( address ).toHaveText( /\/veranstaltung\/ical\/interne-termine-evangelische-termine-test\.ics$/ );
		expect( ( await request.get( INTERNAL ) ).status() ).toBe( 200 );

		await box.uncheck();
		await page.locator( '#submit' ).click();
		await expect( box ).not.toBeChecked();
		expect( ( await request.get( INTERNAL ) ).status(), 'Also with stored events.' ).toBe( 404 );
	} );

	test.describe( 'switched on', () => {
		test.use( { setup: { options: { evangtermine_mode: 'json', vid: '952', evangtermine_internal_ical: '1', evangtermine_feed_links: '1' } } } );

		test( 'only internal events, with its own name, and the public feeds stay public', async ( { page, request, site } ) => {
			const response = await request.get( INTERNAL );
			expect( response.status() ).toBe( 200 );
			expect( response.headers()[ 'content-type' ] ).toContain( 'text/calendar' );
			expect( response.headers()[ 'x-robots-tag' ] ).toBe( 'noindex' );
			expect( response.headers()[ 'content-disposition' ] ).toContain( '"interne-termine-evangelische-termine-test.ics"' );
			const text = await response.text();
			expect( summaries( text ) ).toEqual( [ 'SUMMARY:Intern 6001', 'SUMMARY:Intern 6002' ] );
			expect( text ).toContain( 'X-WR-CALNAME:Internal events – ' );
			expect( ( await feedRequests( site ) ).map( ( entry ) => entry.query.dest ) ).toEqual( [ 'intern', 'intern', 'intern' ] );
			expect( ( await request.get( INTERNAL, { headers: { 'If-None-Match': response.headers().etag } } ) ).status() ).toBe( 304 );

			const ical = await request.get( ICAL );
			expect( ical.headers()[ 'content-disposition' ] ).toContain( '"termine.ics"' );
			const open = await ical.text();
			expect( summaries( open ) ).toEqual( [ 'SUMMARY:Sitemap 5000', 'SUMMARY:Sitemap 5001', 'SUMMARY:Sitemap 5002' ] );
			expect( open ).toContain( 'X-WR-CALNAME:Events – ' );
			expect( await ( await request.get( RSS ) ).text() ).not.toContain( 'Intern 600' );
			expect( await feedRequests( site ) ).toHaveLength( 6 );

			// The address is in the settings only.
			await visit( page, '/et-veranstalter/' );
			await expect( page.locator( '.et_feeds a' ) ).toHaveCount( 3 );
			expect( await page.content() ).not.toContain( 'interne-termine' );
		} );

		test( 'every name that starts with interne-termine is the calendar, without a redirect', async ( { request } ) => {
			for ( const name of [ 'interne-termine-alter-name.ics', 'interne-termine.ics', 'interne-termine-alter-name', 'Interne-Termine-X.ics' ] ) {
				const response = await request.get( `/veranstaltung/ical/${ name }`, { maxRedirects: 0 } );
				expect( response.status(), name ).toBe( 200 );
				expect( summaries( await response.text() ), name ).toEqual( [ 'SUMMARY:Intern 6001', 'SUMMARY:Intern 6002' ] );
			}
			const other = await request.get( '/?et_feed=internal', { maxRedirects: 0 } );
			expect( other.status() ).toBe( 301 );
			expect( new URL( other.headers().location ).pathname ).toBe( INTERNAL );
		} );

		test( 'the previous address of the event page leads to the new one', async ( { request, site } ) => {
			try {
				await site.call( 'event-page', { slug: 'termin' } );
				const response = await request.get( INTERNAL, { maxRedirects: 0 } );
				expect( response.status() ).toBe( 301 );
				const moved = INTERNAL.replace( 'veranstaltung', 'termin' );
				expect( new URL( response.headers().location ).pathname ).toBe( moved );
				expect( ( await request.get( moved ) ).status() ).toBe( 200 );
				// Without `.ics` it stays without: such a web server does not pass `.ics` to WordPress.
				const plain = await request.get( '/veranstaltung/ical/interne-termine-alter-name', { maxRedirects: 0 } );
				expect( plain.status() ).toBe( 301 );
				expect( new URL( plain.headers().location ).pathname ).toBe( moved.replace( '.ics', '' ) );
			} finally {
				await site.call( 'event-page', { slug: 'veranstaltung' } );
			}
		} );

		test( 'the calendar does not answer: 503 without stored events', async ( { request, site } ) => {
			// The stored public events are no replacement.
			await request.get( ICAL );
			await site.config( { fail: 'error' } );
			expect( ( await request.get( INTERNAL ) ).status() ).toBe( 503 );
			expect( ( await request.get( ICAL ) ).status() ).toBe( 200 );
		} );
	} );
} );
