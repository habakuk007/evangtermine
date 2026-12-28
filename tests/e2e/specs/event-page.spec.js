// Event pages (issue #110): base page, URL, redirects, status codes, scope and the theme template (issue #198).
//
// The event pages need the JSON mode; the helper switches them on although the plugin is below 4.0.0 (see
// Evangtermine_Eventpage::is_enabled()). The mock answers `json?ID=` and the day lists of the scope check like the
// calendar host: events 1001 to 1008 are in the scope (organiser 952, region 407), 2001 is locked, 30010 belongs to
// another organiser, 4001 and 40020 have titles for the slug rules, any other ID does not exist.
const { test, expect, expectNoPhpMessages, openExperts } = require( '../helpers' );

test.use( { setup: { options: { evangtermine_mode: 'json', vid: '952', region: '407' } } } );

const E1001 = '2026-11-12-offener-kreis-1001';

/** A request that does not follow redirects. */
function noFollow( request, url ) {
	return request.get( url, { maxRedirects: 0 } );
}

test.beforeEach( async ( { site } ) => {
	await site.call( 'event-page' );
} );

test.describe( 'base page', () => {
	test( 'is created on activation with the placeholder and a notice names its URL', async ( { site } ) => {
		const info = await site.call( 'event-page-fresh' );
		expect( info.id ).toBeGreaterThan( 0 );
		expect( info.path ).toBe( 'veranstaltung' );
		expect( info.content ).toContain( '[et_detail]' );
		expect( info.notice ).toBe( 'created' );
		expect( info.state ).toBe( 'ok' );
	} );

	test( 'a taken slug gets WordPress\' unique slug', async ( { site } ) => {
		const info = await site.call( 'event-page-fresh', { slug: 'veranstaltung' } );
		expect( info.path ).toBe( 'veranstaltung-2' );
		expect( info.notice ).toBe( 'created' );
		await site.call( 'event-page-fresh' );
	} );

	test( 'a published page that already has the placeholder is adopted, no second page is created', async ( { site } ) => {
		const info = await site.call( 'event-page-fresh', { adopt: 'mein-termin' } );
		expect( info.path ).toBe( 'mein-termin' );
		expect( info.notice ).toBe( 'adopted' );
		expect( info.content ).toContain( 'Intro' );
		await site.call( 'event-page-fresh' );
	} );

	test( 'a missing, trashed or unpublished page is announced in the admin', async ( { page, site } ) => {
		await site.call( 'event-page', { status: 'draft' } );
		await page.goto( '/wp-admin/' );
		await expect( page.locator( '.notice-warning' ).filter( { hasText: 'not published' } ) ).toBeVisible();

		await site.call( 'event-page', { status: 'publish' } );
		await site.call( 'event-page', { trash: true } );
		await page.goto( '/wp-admin/' );
		await expect( page.locator( '.notice-warning' ).filter( { hasText: 'in the trash' } ) ).toBeVisible();

		await site.call( 'event-page', { trash: false, status: 'publish' } );
		await page.goto( '/wp-admin/' );
		await expect( page.locator( '.notice-warning' ).filter( { hasText: 'event' } ) ).toHaveCount( 0 );
	} );

	test( 'with no base page ("None") other pages are untouched', async ( { page, request, site } ) => {
		await site.call( 'event-page', { none: true } );
		const response = await page.goto( '/et-veranstalter/?et_event=2026-11-12-x-1001' );
		expect( response.status() ).toBe( 200 );
		await expect( page.locator( 'meta[name="robots"]' ) ).not.toHaveAttribute( 'content', /noindex/ );
		expect( ( await request.get( '/et-veranstalter/' ) ).status() ).toBe( 200 );
		await site.call( 'event-page' );
	} );

	test( 'the page can be chosen in the settings', async ( { page } ) => {
		await openExperts( page );
		await page.goto( '/wp-admin/options-general.php?page=options.php' );
		await expect( page.locator( '#et_option_page' ) ).toBeVisible();
	} );

	test( 'without an event the page lists the next events, links to the calendar page, and is not indexed', async ( { page } ) => {
		const response = await page.goto( '/veranstaltung/' );
		expect( response.status() ).toBe( 200 );
		const links = page.locator( '.et_teaser .et_content_row a.et_link_title' );
		await expect( links.first() ).toHaveAttribute( 'href', new RegExp( `/veranstaltung/${ E1001 }/$` ) );
		expect( await links.count() ).toBeGreaterThan( 1 );
		await expect( page.locator( '.et_event_notice' ) ).toHaveCount( 0 );
		await expect( page.locator( '.et_event_calendar_link a' ) ).toHaveAttribute( 'href', /\/et-[a-z-]+\/$/ );
		await expect( page.locator( 'meta[name="robots"]' ) ).toHaveAttribute( 'content', /noindex/ );
		await expectNoPhpMessages( page );
	} );
} );

test.describe( 'event page (200)', () => {
	test( 'renders inside the theme template, runs the tracking hooks and has the event title', async ( { page, site } ) => {
		const response = await page.goto( `/veranstaltung/${ E1001 }/` );
		expect( response.status() ).toBe( 200 );

		// The normal theme page: no 404 flag, the hooks of the theme ran once each (issue #198).
		await expect( page.locator( 'body.error404' ) ).toHaveCount( 0 );
		await expect( page.locator( 'body.page' ) ).toHaveCount( 1 );
		await expect( page.locator( '#et-e2e-tracker-head' ) ).toHaveCount( 1 );
		await expect( page.locator( '#et-e2e-tracker-footer' ) ).toHaveCount( 1 );
		expect( await page.evaluate( () => window.__tracked ) ).toEqual( [ 'head', 'footer' ] );

		// Title: heading, document title and canonical belong to the event, the detail template is inside the page.
		await expect( page.locator( 'h1' ) ).toHaveText( 'Offener Kreis' );
		await expect( page.locator( 'h1' ) ).toHaveCount( 1 );
		expect( await page.title() ).toContain( 'Offener Kreis' );
		await expect( page.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', /\/veranstaltung\/2026-11-12-offener-kreis-1001\/$/ );
		await expect( page.locator( 'article.et_event' ) ).toHaveCount( 1 );
		await expect( page.locator( 'article.et_event' ) ).toContainText( 'Gemeindehaus Musterstadt' );
		await expect( page.locator( '.et_event_past' ) ).toBeVisible();
		// Both links to all events lead to a page with a list, not to the home page (issue #296).
		await expect( page.locator( '.et_event_past a' ) ).toHaveAttribute( 'href', /\/et-[a-z-]+\/$/ );
		await expect( page.locator( '.et_event_back a' ) ).toHaveAttribute( 'href', /\/et-[a-z-]+\/$/ );

		// The data comes from json?ID= and the day list of the scope check, with the scope of the settings.
		const requests = await site.requests( page, { module: 'json' } );
		expect( requests.some( ( entry ) => '1001' === entry.query.ID ) ).toBe( true );
		const day = requests.find( ( entry ) => '12.11.2026' === entry.query.date );
		expect( day.query ).toMatchObject( { vid: '952', region: '407', own: 'all', highlight: 'all' } );
	} );

	test( 'a child page of the base page is not taken for an event', async ( { page, site } ) => {
		const base = await site.call( 'event-page' );
		const child = await site.call( 'make-page', { slug: 'hinweise', parent: base.id, content: 'Hinweise zu Terminen' } );
		expect( child.id ).toBeGreaterThan( 0 );
		const response = await page.goto( '/veranstaltung/hinweise/' );
		expect( response.status() ).toBe( 200 );
		await expect( page.locator( 'body' ) ).toContainText( 'Hinweise zu Terminen' );
	} );

	test( 'every request of the visitor stays out of the scope, and the page does not follow the URL parameters', async ( { page, site } ) => {
		const response = await page.goto( `/veranstaltung/${ E1001 }/?vid=777&region=999&kk=1&own=all&dest=x&auswahl=y` );
		expect( response.status() ).toBe( 200 );
		const requests = await site.requests( page, { module: 'json' } );
		expect( requests.length ).toBeGreaterThan( 0 );
		for ( const entry of requests ) {
			if ( entry.query.date ) {
				expect( entry.query.vid, entry.url ).toBe( '952' );
				expect( entry.query.region, entry.url ).toBe( '407' );
				expect( entry.query.kk, entry.url ).toBeUndefined();
				// Always public and internal events (D49), not the value of the visitor.
				expect( entry.query.dest, entry.url ).toBe( 'all' );
			}
		}
	} );

	test( 'an event of another organiser stays a 404, whatever the URL parameters say', async ( { request, page, site } ) => {
		for ( const query of [ '', '?vid=all&region=all&own=all', '?vid=30010&region=000' ] ) {
			const response = await noFollow( request, `/veranstaltung/2026-12-09-veranstaltung-eines-anderen-veranstalters-30010/${ query }` );
			expect( response.status(), query ).toBe( 404 );
		}
		await page.goto( '/veranstaltung/2026-12-09-x-30010/?vid=all' );
		const requests = await site.requests( page, { module: 'json' } );
		for ( const entry of requests.filter( ( item ) => item.query.date ) ) {
			expect( entry.query.vid ).toBe( '952' );
			expect( entry.query.region ).toBe( '407' );
		}
	} );

	test( 'an empty scope allows nothing', async ( { request, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'json', vid: '', region: '' } } );
		await site.call( 'event-page' );
		const response = await noFollow( request, `/veranstaltung/${ E1001 }/` );
		expect( response.status() ).toBe( 404 );
	} );

	test( 'the iCal file is generated locally', async ( { page, request, site } ) => {
		await page.goto( `/veranstaltung/${ E1001 }/` );
		const link = page.locator( 'a[href$="/ical/"]' );
		await expect( link ).toHaveCount( 1 );
		const response = await request.get( `/veranstaltung/${ E1001 }/ical/` );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain( 'text/calendar' );
		const body = await response.text();
		expect( body ).toContain( 'BEGIN:VEVENT' );
		expect( body ).toContain( 'SUMMARY:Offener Kreis' );
		// A wrong date goes to the canonical iCal URL, a foreign event gives no file.
		const moved = await noFollow( request, '/veranstaltung/2026-11-13-offener-kreis-1001/ical/' );
		expect( moved.status() ).toBe( 301 );
		expect( moved.headers().location ).toMatch( new RegExp( `/veranstaltung/${ E1001 }/ical/$` ) );
		const foreign = await request.get( '/veranstaltung/2026-12-09-x-30010/ical/' );
		expect( foreign.status() ).toBe( 404 );
		expect( await foreign.text() ).not.toContain( 'BEGIN:VCALENDAR' );
		expect( ( await site.info() ).plugin ).toBeTruthy();
	} );
} );

test.describe( 'redirects (301)', () => {
	const cases = {
		'wrong date': [ '/veranstaltung/2026-11-13-offener-kreis-1001/', E1001 ],
		'wrong title': [ '/veranstaltung/2026-11-12-ganz-anderer-titel-1001/', E1001 ],
		'made-up URL with only the ID': [ '/veranstaltung/2000-01-01-egal-1001/', E1001 ],
		'no title part': [ '/veranstaltung/2026-11-12-1001/', E1001 ],
		'short address': [ '/veranstaltung/40020/', '2026-12-11-40020' ],
		'short address without a slash': [ '/veranstaltung/40020', '2026-12-11-40020' ],
		'upper case': [ '/veranstaltung/2026-11-12-OFFENER-KREIS-1001/', E1001 ],
		'no trailing slash': [ `/veranstaltung/${ E1001 }`, E1001 ],
	};
	for ( const [ name, [ from, to ] ] of Object.entries( cases ) ) {
		test( name, async ( { request } ) => {
			const response = await noFollow( request, from );
			expect( response.status() ).toBe( 301 );
			expect( new URL( response.headers().location ).pathname ).toBe( `/veranstaltung/${ to }/` );
		} );
	}

	test( 'campaign parameters are kept, the internal ones are not', async ( { request } ) => {
		const response = await noFollow( request, '/veranstaltung/2026-11-13-x-1001/?utm_source=news' );
		expect( response.status() ).toBe( 301 );
		const location = new URL( response.headers().location );
		expect( location.pathname ).toBe( `/veranstaltung/${ E1001 }/` );
		expect( location.searchParams.get( 'utm_source' ) ).toBe( 'news' );
		expect( location.searchParams.has( 'et_event' ) ).toBe( false );
		// A visitor-supplied et_event never picks another event for the URL: the redirect goes to that event's own URL.
		const other = await noFollow( request, '/veranstaltung/2026-11-12-offener-kreis-1001/?et_event=2026-11-12-chorprobe-der-kantorei-1002' );
		expect( other.status() ).toBe( 301 );
		expect( new URL( other.headers().location ).pathname ).toBe( '/veranstaltung/2026-11-12-chorprobe-der-kantorei-1002/' );
	} );

	test( 'a redirect never reveals an event that is out of the scope or locked', async ( { request } ) => {
		expect( ( await noFollow( request, '/veranstaltung/2026-01-01-x-30010/' ) ).status() ).toBe( 404 );
		expect( ( await noFollow( request, '/veranstaltung/2026-01-01-x-2001/' ) ).status() ).toBe( 410 );
		expect( ( await noFollow( request, '/veranstaltung/30010/' ) ).status() ).toBe( 404 );
		expect( ( await noFollow( request, '/veranstaltung/99999/' ) ).status() ).toBe( 410 );
	} );

	test( 'the short link of an event page is its short address, in the page and in the header (#316)', async ( { request } ) => {
		const response = await request.get( '/veranstaltung/2026-12-11-40020/' );
		expect( await response.text() ).toMatch( /<link rel='shortlink' href='[^']*\/veranstaltung\/40020\/'/ );
		expect( response.headers().link ).toMatch( /\/veranstaltung\/40020\/>; rel=shortlink/ );
	} );

	test( 'slugs: umlauts are spelled out, at most 60 characters, no ASCII at all gives no title part', async ( { request } ) => {
		const long = await noFollow( request, '/veranstaltung/2026-12-10-x-4001/' );
		expect( long.status() ).toBe( 301 );
		const slug = new URL( long.headers().location ).pathname.replace( /^\/veranstaltung\/2026-12-10-|-4001\/$/g, '' );
		expect( slug.startsWith( 'groesse-aepfel-oel' ) ).toBe( true );
		expect( slug.length ).toBeLessThanOrEqual( 60 );
		expect( slug ).toMatch( /^[a-z0-9]+(-[a-z0-9]+)*$/ );
		const bare = await noFollow( request, '/veranstaltung/2026-12-11-x-40020/' );
		expect( new URL( bare.headers().location ).pathname ).toBe( '/veranstaltung/2026-12-11-40020/' );
		expect( ( await request.get( '/veranstaltung/2026-12-11-40020/' ) ).status() ).toBe( 200 );
	} );

	test( '3.x links (?etID=) go to the event page, but only for events with a page', async ( { request } ) => {
		const moved = await noFollow( request, '/et-veranstalter/?etID=1001' );
		expect( moved.status() ).toBe( 301 );
		expect( new URL( moved.headers().location ).pathname ).toBe( `/veranstaltung/${ E1001 }/` );
		// Another organiser: no redirect, the list page answers as in 3.x.
		const foreign = await noFollow( request, '/et-veranstalter/?etID=30010' );
		expect( foreign.status() ).toBe( 200 );
		// Not an ID: nothing happens.
		expect( ( await noFollow( request, '/et-veranstalter/?etID=abc' ) ).status() ).toBe( 200 );
	} );

	test( '?etID= keeps working as in 3.x in the compatibility mode, and the event pages are off', async ( { request, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'compat', vid: '952', region: '407' } } );
		expect( ( await noFollow( request, '/et-veranstalter/?etID=1001' ) ).status() ).toBe( 200 );
		expect( ( await noFollow( request, `/veranstaltung/${ E1001 }/` ) ).status() ).toBe( 404 );
	} );
} );

test.describe( 'settings (issues #296, #297)', () => {
	const INTERNAL = '/veranstaltung/2026-12-12-interne-besprechung-4003/';

	test( 'an internal event has a page, noindex by default', async ( { page, site } ) => {
		const response = await page.goto( INTERNAL );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'x-robots-tag' ] ).toContain( 'noindex' );
		await expect( page.locator( 'meta[name="robots"]' ) ).toHaveAttribute( 'content', /noindex/ );
		await expect( page.locator( 'h1' ) ).toHaveText( 'Interne Besprechung' );
		await expect( page.locator( '.et_event_summary .et_event_internal' ) ).toHaveText( 'Internal event' );

		await openExperts( page );
		await page.goto( '/wp-admin/options-general.php?page=options.php' );
		await page.locator( '#et_option_internal' ).selectOption( 'index' );
		await page.locator( '#et_option_calendar_page' ).selectOption( { label: 'et-panels' } );
		await page.locator( '#submit' ).click();
		await expect( page.locator( '#et_option_internal' ) ).toHaveValue( 'index' );
		await expect( page.locator( '#et_option_calendar_page_description' ) ).toContainText( '/et-panels/' );

		const allowed = await page.goto( INTERNAL );
		expect( allowed.headers()[ 'x-robots-tag' ] ).toBeUndefined();
		await expect( page.locator( 'meta[name="robots"]' ) ).not.toHaveAttribute( 'content', /noindex/ );
		await expect( page.locator( '.et_event_back a' ) ).toHaveAttribute( 'href', /\/et-panels\/$/ );
	} );
} );

test.describe( 'base page without an event: own content or a redirect (#324)', () => {
	const BLOCK = ( tag ) => `<!-- wp:shortcode -->\n${ tag }\n<!-- /wp:shortcode -->`;
	const PARAGRAPH = '<!-- wp:paragraph -->\n<p class="et-own">Das ist bei uns los</p>\n<!-- /wp:paragraph -->';

	test.afterEach( async ( { site } ) => {
		await site.call( 'event-page', { content: BLOCK( '[et_detail]' ) } );
	} );

	test( 'blocks between the placeholders show without an event only', async ( { page, site } ) => {
		const content = [ '<!-- wp:paragraph -->\n<p class="et-always">Immer</p>\n<!-- /wp:paragraph -->', BLOCK( '[et_detail]' ), PARAGRAPH, BLOCK( '[et_teaser itemsperpage="2"]' ), BLOCK( '[/et_detail]' ) ].join( '\n\n' );
		await site.call( 'event-page', { content } );
		await page.goto( '/veranstaltung/' );
		const own = page.locator( '.et_base_content' );
		await expect( own.locator( '.et-own' ) ).toHaveText( 'Das ist bei uns los' );
		await expect( own.locator( '.et_teaser .et_content_row' ) ).toHaveCount( 2 );
		await expect( page.locator( '.et-always' ) ).toHaveCount( 1 );
		await expect( page.locator( '.et_upcoming_title' ) ).toHaveCount( 0 );
		// No halves of paragraphs: neither empty ones nor the placeholder as text.
		expect( await own.locator( 'p' ).evaluateAll( ( nodes ) => nodes.filter( ( node ) => ! node.textContent.trim() ).length ) ).toBe( 0 );
		await expect( page.locator( 'body' ) ).not.toContainText( 'et_detail]' );
		await expect( page.locator( 'meta[name="robots"]' ) ).toHaveAttribute( 'content', /noindex/ );
		await expectNoPhpMessages( page );

		await page.goto( `/veranstaltung/${ E1001 }/` );
		await expect( page.locator( 'article.et_event' ) ).toHaveCount( 1 );
		await expect( page.locator( '.et-always' ) ).toHaveCount( 1 );
		await expect( page.locator( '.et-own, .et_base_content' ) ).toHaveCount( 0 );
		await expect( page.locator( 'body' ) ).not.toContainText( 'et_detail]' );
		await expectNoPhpMessages( page );
	} );

	test( 'text of the classic editor; nothing in between keeps the list', async ( { page, site } ) => {
		await site.call( 'event-page', { content: '[et_detail]\nErste Zeile\n\nZweiter Absatz\n[/et_detail]\n\nDanach' } );
		await page.goto( '/veranstaltung/' );
		const own = page.locator( '.et_base_content' );
		await expect( own.locator( 'p' ) ).toHaveText( [ 'Erste Zeile', 'Zweiter Absatz' ] );
		await expect( own ).not.toContainText( 'Danach' );
		await expect( page.locator( 'body' ) ).toContainText( 'Danach' );

		await site.call( 'event-page', { content: '[et_detail]\n\n[/et_detail]' } );
		await page.goto( '/veranstaltung/' );
		await expect( page.locator( '.et_upcoming_title' ) ).toHaveCount( 1 );
	} );

	test( 'the setting redirects to the page with all events, the pages of the events stay', async ( { page, request, playwright, baseURL } ) => {
		await openExperts( page );
		await page.goto( '/wp-admin/options-general.php?page=options.php' );
		await expect( page.locator( '#et_option_base_view' ) ).toHaveValue( 'page' );
		const basePage = await page.locator( '#et_option_page' ).inputValue();
		await page.locator( '#et_option_base_view' ).selectOption( 'redirect' );
		await page.locator( '#et_option_calendar_page' ).selectOption( { label: 'et-panels' } );
		await page.locator( '#submit' ).click();
		await expect( page.locator( '#et_option_base_view' ) ).toHaveValue( 'redirect' );

		const moved = await noFollow( request, '/veranstaltung/?utm_source=flyer' );
		expect( moved.status() ).toBe( 302 );
		// Without it some servers let browsers keep the redirect for 30 days (#345). Logged-in users get the header of WordPress.
		// The cookie tells Playground not to log the visitor in, which would be another redirect.
		const visitor = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] }, extraHTTPHeaders: { Cookie: 'playground_auto_login_already_happened=1' } } );
		for ( const [ path, status ] of [ [ '/veranstaltung/', 302 ], [ '/veranstaltung/2026-11-13-x-1001/', 301 ] ] ) {
			const response = await noFollow( visitor, path );
			expect( response.status(), path ).toBe( status );
			expect( response.headers()[ 'x-redirect-by' ], path ).toBe( 'Evangelische Termine' );
			expect( response.headers()[ 'cache-control' ], path ).toBe( 'max-age=0, must-revalidate' );
		}
		await visitor.dispose();
		const target = new URL( moved.headers().location );
		expect( target.pathname + target.search ).toBe( '/et-panels/?utm_source=flyer' );
		// The plain address of the page: its number does not go along.
		const plain = await noFollow( request, `/?page_id=${ basePage }&utm_source=flyer` );
		expect( plain.status() ).toBe( 302 );
		expect( new URL( plain.headers().location ).search ).toBe( '?utm_source=flyer' );
		expect( ( await noFollow( request, `/veranstaltung/${ E1001 }/` ) ).status() ).toBe( 200 );
		expect( ( await noFollow( request, '/veranstaltung/embed/' ) ).status() ).toBe( 200 );
		await page.goto( '/veranstaltung/?preview=true' );
		await expect( page.locator( '.et_upcoming_title' ) ).toHaveCount( 1 );
	} );
} );

test.describe( 'status codes', () => {
	test( 'a locked event answers 410 with the page and a link to the calendar', async ( { page } ) => {
		const response = await page.goto( '/veranstaltung/2026-12-08-gesperrte-veranstaltung-2001/' );
		expect( response.status() ).toBe( 410 );
		await expect( page.locator( '.et_event_notice' ) ).toBeVisible();
		await expect( page.locator( '.et_event_calendar_link a' ) ).toHaveCount( 1 );
		await expect( page.locator( 'body.error404' ) ).toHaveCount( 0 );
		await expect( page.locator( 'article.et_event' ) ).toHaveCount( 0 );
	} );

	test( 'an event that was deleted at the source answers 410', async ( { request } ) => {
		expect( ( await request.get( '/veranstaltung/2026-12-01-geloescht-9999/' ) ).status() ).toBe( 410 );
	} );

	test( 'out of scope and made-up IDs answer 404 with the theme\'s 404 page', async ( { page } ) => {
		const response = await page.goto( '/veranstaltung/2026-12-09-veranstaltung-eines-anderen-veranstalters-30010/' );
		expect( response.status() ).toBe( 404 );
		await expect( page.locator( 'body.error404' ) ).toHaveCount( 1 );
		expect( ( await page.request.get( '/veranstaltung/not-an-event/' ) ).status() ).toBe( 404 );
		expect( ( await page.request.get( '/veranstaltung/?et_event=junk' ) ).status() ).toBe( 404 );
	} );

	test( 'the remote host is down: 503 with Retry-After without a copy, 200 from the stale copy with one', async ( { request, page, site } ) => {
		await site.config( { fail: 'error' } );
		const down = await request.get( `/veranstaltung/${ E1001 }/` );
		expect( down.status() ).toBe( 503 );
		expect( down.headers()[ 'retry-after' ] ).toBeTruthy();

		await site.config( { fail: '', ttl: 1 } );
		expect( ( await request.get( `/veranstaltung/${ E1001 }/` ) ).status() ).toBe( 200 );
		await page.waitForTimeout( 2500 );
		await site.config( { fail: 'error' } );
		expect( ( await request.get( `/veranstaltung/${ E1001 }/` ) ).status() ).toBe( 200 );
	} );

	test( 'above the cold-miss limit the answer is 429 without a request to the calendar host', async ( { request, site, page } ) => {
		await site.config( { cold_limit: 2 } );
		const statuses = [];
		for ( const id of [ 9001, 9002, 9003, 9004 ] ) {
			statuses.push( ( await request.get( `/veranstaltung/2026-12-01-x-${ id }/` ) ).status() );
		}
		expect( statuses ).toContain( 429 );
		const limited = await request.get( '/veranstaltung/2026-12-01-x-9005/' );
		expect( limited.status() ).toBe( 429 );
		expect( limited.headers()[ 'retry-after' ] ).toBeTruthy();
		await page.goto( '/veranstaltung/' );
		const requests = await site.requests( page, { module: 'json' } );
		expect( requests.filter( ( entry ) => '9005' === entry.query.ID ) ).toHaveLength( 0 );
	} );
} );

test.describe( 'renaming and moving the base page', () => {
	test.afterEach( async ( { site } ) => {
		await site.call( 'event-page', { slug: 'veranstaltung', parent: 0 } );
	} );

	test( 'the old address forwards to the same event below the new one, the rules are flushed once', async ( { request, site } ) => {
		const changed = await site.call( 'event-page', { slug: 'termin' } );
		expect( changed.path ).toBe( 'termin' );
		expect( changed.old ).toContain( 'veranstaltung' );
		expect( changed.flag ).toBe( '1' );

		// The first request flushes (the flag is asked for), the later ones do not.
		const moved = await noFollow( request, `/veranstaltung/${ E1001 }/` );
		expect( moved.status() ).toBe( 301 );
		expect( new URL( moved.headers().location ).pathname ).toBe( `/termin/${ E1001 }/` );
		const short = await noFollow( request, '/veranstaltung/40020/' );
		expect( short.status() ).toBe( 301 );
		expect( new URL( short.headers().location ).pathname ).toBe( '/termin/2026-12-11-40020/' );
		const after = await site.call( 'rewrite-state' );
		expect( after.flag ).toBe( '' );
		expect( ( await request.get( `/termin/${ E1001 }/` ) ).status() ).toBe( 200 );
		await request.get( '/' );
		await request.get( `/termin/${ E1001 }/` );
		expect( ( await site.call( 'rewrite-state' ) ).count ).toBe( after.count );
	} );

	test( 'works below a parent page (sub-path)', async ( { request, site } ) => {
		const parent = await site.call( 'make-page', { slug: 'kalender', content: 'Kalender' } );
		const info = await site.call( 'event-page', { parent: parent.id } );
		expect( info.path ).toBe( 'kalender/veranstaltung' );
		expect( ( await request.get( `/kalender/veranstaltung/${ E1001 }/` ) ).status() ).toBe( 200 );
		const old = await noFollow( request, `/veranstaltung/${ E1001 }/` );
		expect( old.status() ).toBe( 301 );
		expect( new URL( old.headers().location ).pathname ).toBe( `/kalender/veranstaltung/${ E1001 }/` );
	} );
} );
