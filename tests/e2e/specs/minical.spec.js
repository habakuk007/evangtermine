// [et_minical] and its same-origin proxy (issue #33, finding 2): the browser of a visitor only talks to the own site.
// The server fetches "json" and "detail-bt" from the calendar host (host and protocol from the settings).
// The routes only answer requests the shortcode created (issue #147): a signed parameter set, d=0, a month near today,
// and event IDs signed by the events route.
const { test, expect, visit } = require( '../helpers' );

const HOST = 'www.evangelische-termine.de';
// WordPress core, not the plugin: the admin bar of the logged-in test user shows a Gravatar.
const isCore = ( href ) => 'secure.gravatar.com' === new URL( href ).hostname;
const ROUTE = '/?rest_route=/evangtermine/v1/minical/';

// Month as "M.YY", relative to the current month (the routes accept 12 months back and 24 ahead).
function month( offset = 0 ) {
	const now = new Date();
	const date = new Date( Date.UTC( now.getUTCFullYear(), now.getUTCMonth() + offset, 1 ) );
	return `${ date.getUTCMonth() + 1 }.${ String( date.getUTCFullYear() ).substring( 2 ) }`;
}
const MONTH = month();

function url( route, params ) {
	return ROUTE + route + '&' + new URLSearchParams( params ).toString();
}

// Signature of a parameter set as the shortcode writes it into the page.
async function sign( site, parameters ) {
	return ( await site.call( 'minical-sign', { parameters } ) ).sig;
}

// Signature of an event ID as the events route returns it.
async function signId( site, id ) {
	return ( await site.call( 'minical-sign', { ids: [ id ] } ) ).ids[ String( id ) ];
}

// Address of the events route with signed parameters (d=0 and the current month unless given).
async function eventsUrl( site, parameters = {}, extra = {} ) {
	const sig = await sign( site, parameters );
	return url( 'events', { ...parameters, sig, d: '0', month: MONTH, ...extra } );
}

async function detailUrl( site, id ) {
	return url( 'detail', { ID: String( id ), sig: await signId( site, id ) } );
}

async function remoteRequests( site, module ) {
	const state = await site.call( 'state' );
	return state.requests.filter( ( entry ) => entry.module === module );
}

async function allRemoteRequests( site ) {
	return ( await site.call( 'state' ) ).requests;
}

test.describe( 'et_minical in the browser', () => {
	for ( const { path, query, absent } of [
		{ path: '/et-minical/', query: { vid: 'all', region: '407', d: '0' }, absent: [] },
		// Without attributes: the organiser from the settings (vid=1474 in the tests), no region.
		{ path: '/et-minical-default/', query: { vid: '1474', d: '0' }, absent: [ 'region' ] },
	] ) {
		test( `${ path }: the calendar and the detail popup only use the own site`, async ( { page, site, baseURL } ) => {
			const own = new URL( baseURL ).origin;
			const errors = [];
			page.on( 'pageerror', ( error ) => errors.push( error.message ) );
			const proxyRequests = [];
			page.on( 'request', ( request ) => {
				if ( request.url().startsWith( own ) && /minical/.test( request.url() ) ) {
					proxyRequests.push( request.url() );
				}
			} );
			const proxyStatus = [];
			page.on( 'response', ( response ) => {
				if ( /minical/.test( response.url() ) ) {
					proxyStatus.push( response.status() );
				}
			} );

			await visit( page, path );
			const data = await page.evaluate( () => window.etMinicalData );
			expect( data.sig ).toMatch( /^[0-9a-f]{64}$/ );
			const days = page.locator( '#et_minicalendar .ui-datepicker-calendar td a' );
			// The first (uncached) request through the proxy can be slow in Playground.
			await expect( days ).toHaveCount( 2, { timeout: 60000 } );

			// The data came through the proxy, signed; the browser never tried to reach the calendar host.
			const events = proxyRequests.filter( ( href ) => href.includes( 'minical/events' ) );
			expect( events.length ).toBeGreaterThan( 0 );
			expect( new URL( events[ 0 ] ).searchParams.get( 'sig' ) ).toBe( data.sig );
			expect( page.externalRequests.filter( ( href ) => ! isCore( href ) ) ).toEqual( [] );
			const requests = await remoteRequests( site, 'json' );
			expect( requests ).toHaveLength( 1 );
			expect( requests[ 0 ].host ).toBe( HOST );
			expect( requests[ 0 ].query ).toMatchObject( query );
			for ( const key of absent ) {
				expect( requests[ 0 ].query ).not.toHaveProperty( key );
			}
			// The signature is not passed on to the calendar host.
			expect( requests[ 0 ].query ).not.toHaveProperty( 'sig' );

			// The tooltip shows the events of the day; a click opens the detail view in the popup.
			await days.first().hover();
			const link = page.locator( '.ui-tooltip .et_minical_link' ).first();
			await expect( link ).toContainText( 'Mock-Event 1001' );
			await link.click();

			const dialog = page.locator( 'dialog.et_popup' );
			await expect( dialog ).toBeVisible();
			await expect( dialog.locator( '.et_popup_title' ) ).toHaveText( 'Mock-Event 1001' );
			await expect( dialog.locator( '.et_popup_external' ) ).toHaveAttribute( 'href', `https://${ HOST }/veranstaltung_im_detail1001.html` );
			const iframe = dialog.locator( 'iframe' );
			await expect( iframe ).toHaveAttribute( 'sandbox', 'allow-popups allow-popups-to-escape-sandbox' );
			await expect( iframe ).toHaveCount( 1 );
			const src = new URL( await iframe.getAttribute( 'src' ), own );
			expect( src.origin ).toBe( own );
			expect( src.href ).toContain( 'minical/detail' );
			expect( src.searchParams.get( 'ID' ) ).toBe( '1001' );
			expect( src.searchParams.get( 'sig' ) ).toBe( await signId( site, 1001 ) );
			const popup = page.frameLocator( 'dialog.et_popup iframe' );
			await expect( popup.locator( '#et_detail_bt' ) ).toContainText( 'Mock-Detail' );
			// The place has no street: the host sends ",  Musterstadt", the popup shows no stray comma (#243).
			await expect( popup.locator( '[data-cy="place_name"] + p' ) ).toHaveText( 'Musterstadt' );

			// The popup is styled by the bundled stylesheet (#143): the share links show an icon (#244) and
			// their title as text; copy and print need JavaScript and are hidden.
			await expect( popup.locator( '.hero-info-box' ) ).toHaveCSS( 'border-left-style', 'solid' );
			for ( const id of [ '#etfunc_ical', '#etfunc_email' ] ) {
				await expect( popup.locator( id ) ).toBeVisible();
				await expect( popup.locator( id ) ).toHaveCSS( 'mask-image', /^url\("data:image\/svg\+xml,/, { pseudo: 'before' } );
			}
			await expect( popup.locator( '#etfunc_copy' ) ).toBeHidden();
			await expect( popup.locator( '#etfunc_print' ) ).toBeHidden();

			// The detail page itself was fetched by the server; the popup loaded nothing from the calendar host (#143).
			expect( ( await remoteRequests( site, 'detail-bt' ) ).map( ( entry ) => entry.query ) ).toEqual( [ { ID: '1001' } ] );
			expect( page.externalRequests.filter( ( href ) => ! isCore( href ) ) ).toEqual( [] );
			expect( proxyStatus.filter( ( status ) => 200 !== status ) ).toEqual( [] );
			expect( errors ).toEqual( [] );
		} );
	}

	for ( const mode of [ 'json', 'compat' ] ) {
		test( `keyboard and phone: the popup of the lists, focus in and back to the day (${ mode }, #255)`, async ( { page, site } ) => {
			await site.reset( { options: { evangtermine_mode: mode } } );
			await page.setViewportSize( { width: 375, height: 667 } );
			await visit( page, '/et-minical/' );
			const day = page.locator( '#et_minicalendar .ui-datepicker-calendar td a' ).first();
			await day.focus();
			const link = page.locator( '.ui-tooltip .et_minical_link' ).first();
			await expect( link ).toBeVisible();
			await link.focus();
			await page.keyboard.press( 'Enter' );
			const close = page.locator( 'dialog.et_popup .et_popup_close' );
			await expect( close ).toBeFocused();
			const box = await close.boundingBox();
			expect( box.x + box.width ).toBeLessThanOrEqual( 375 );
			expect( box.y ).toBeGreaterThanOrEqual( 0 );
			expect( box.y + box.height ).toBeLessThanOrEqual( 667 );
			await page.keyboard.press( 'Escape' );
			await expect( page.locator( 'dialog.et_popup' ) ).toBeHidden();
			// The list of the day may fade out; the focus is on the day and stays there.
			await expect( day ).toBeFocused();
			await page.waitForTimeout( 1000 );
			await expect( day ).toBeFocused();
		} );
	}
} );

test.describe( 'minical proxy', () => {
	test( 'events: only allowlisted parameters are passed on, values are cleaned', async ( { request, site } ) => {
		const parameters = {
			vid: '952',
			q: '<b>Konzert</b>\nabend',
			place: "St. Mary's",
			evil: '1',
			url: 'https://evil.example/x',
			ID: '5',
			itemsPerPage: 'y'.repeat( 500 ),
		};
		const params = new URLSearchParams( { ...parameters, sig: await sign( site, parameters ), month: MONTH, d: '0' } );
		params.append( 'region[]', '1' );
		const response = await request.get( ROUTE + 'events&' + params.toString() );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain( 'application/json' );
		const data = await response.json();
		expect( data ).toHaveLength( 2 );
		expect( data[ 0 ].Veranstaltung._event_TITLE ).toBe( 'Mock-Event 1001' );

		const [ sent ] = await remoteRequests( site, 'json' );
		expect( sent.host ).toBe( HOST );
		expect( sent.query ).toEqual( {
			itemsPerPage: 'y'.repeat( 200 ),
			place: "St. Mary's",
			q: 'Konzert abend',
			vid: '952',
			d: '0',
			month: MONTH,
		} );
		expect( sent.url ).not.toContain( 'evil' );
	} );

	test( 'events: every event carries the signature of its ID for the detail route', async ( { request, site } ) => {
		const data = await ( await request.get( await eventsUrl( site, { vid: '952' } ) ) ).json();
		const { ids } = await site.call( 'minical-sign', { ids: [ 1001, 1002 ] } );
		expect( data.map( ( item ) => [ item.Veranstaltung.ID, item.Veranstaltung.sig ] ) ).toEqual( [
			[ '1001', ids[ '1001' ] ],
			[ '1002', ids[ '1002' ] ],
		] );
		expect( ids[ '1001' ] ).toMatch( /^[0-9a-f]{16}$/ );
	} );

	test( 'events: a missing or invalid signature is refused without a request to the calendar host', async ( { request, site } ) => {
		test.slow();
		const parameters = { vid: 'all', region: '407' };
		const sig = await sign( site, parameters );
		const cases = {
			'no signature': { ...parameters, d: '0', month: MONTH },
			'changed q': { ...parameters, q: 'Konzert', sig, d: '0', month: MONTH },
			'changed vid': { ...parameters, vid: '952', sig, d: '0', month: MONTH },
			'removed region': { vid: 'all', sig, d: '0', month: MONTH },
			'event signature': { ...parameters, sig: await signId( site, 1001 ), d: '0', month: MONTH },
		};
		for ( const [ name, query ] of Object.entries( cases ) ) {
			const response = await request.get( url( 'events', query ) );
			expect( response.status(), name ).toBe( 403 );
		}
		expect( await allRemoteRequests( site ) ).toEqual( [] );
	} );

	test( 'events: an invalid month or day is rejected without a request to the calendar host', async ( { request, site } ) => {
		test.slow();
		const signed = await eventsUrl( site );
		// More formats in tests/unit/MinicalSignatureTest.php.
		for ( const query of [ 'month=13.26', 'month=11.2026', 'd=5', 'month[]=' + MONTH, 'month=' + MONTH + '%0d%0aX:1', 'month=' + month( -13 ), 'month=' + month( 25 ) ] ) {
			const response = await request.get( signed + '&' + query );
			expect( response.status(), query ).toBe( 400 );
		}
		// The window: 12 months back, 24 months ahead.
		for ( const offset of [ -12, 24 ] ) {
			expect( ( await request.get( await eventsUrl( site, {}, { month: month( offset ) } ) ) ).status(), String( offset ) ).toBe( 200 );
		}
		expect( await remoteRequests( site, 'json' ) ).toHaveLength( 2 );
	} );

	test( 'detail: returns the HTML of the event with a base address, in a sandbox', async ( { request, site } ) => {
		const response = await request.get( await detailUrl( site, 1001 ) );
		expect( response.status() ).toBe( 200 );
		const headers = response.headers();
		expect( headers[ 'content-type' ] ).toContain( 'text/html' );
		// Sandbox without scripts, only inside a frame of the own site (#143).
		const csp = headers[ 'content-security-policy' ];
		expect( csp ).toContain( 'sandbox allow-popups' );
		expect( csp ).not.toContain( 'allow-scripts' );
		expect( csp ).not.toContain( 'allow-same-origin' );
		expect( csp ).toContain( "frame-ancestors 'self'" );
		expect( headers[ 'x-frame-options' ] ).toBe( 'SAMEORIGIN' );
		expect( headers[ 'x-content-type-options' ] ).toBe( 'nosniff' );
		const body = await response.text();
		expect( body ).toContain( 'Mock-Detail der Veranstaltung' );
		expect( body ).toContain( `<base href="https://${ HOST }/">` );

		const [ sent ] = await remoteRequests( site, 'detail-bt' );
		expect( sent.query ).toEqual( { ID: '1001' } );
	} );

	test( 'detail: no script or stylesheet of another host, the bundled stylesheet instead (#143)', async ( { request, site, baseURL } ) => {
		const own = new URL( baseURL ).origin;
		const body = await ( await request.get( await detailUrl( site, 1001 ) ) ).text();

		// The fixture has remote <link>, <script src> and inline scripts in head and body; none of them is left.
		expect( body ).not.toMatch( /<script\b/i );
		expect( body ).not.toMatch( /<style\b/i );
		expect( body ).not.toContain( '/bundles/vket/' );
		const links = [ ...body.matchAll( /<link\b[^>]*>/gi ) ].map( ( match ) => match[ 0 ] );
		expect( links ).toHaveLength( 1 );
		const href = links[ 0 ].match( /\bhref="([^"]+)"/ )[ 1 ].replace( /&#0?38;|&amp;/g, '&' );
		const stylesheet = new URL( href, `https://${ HOST }/` );
		expect( stylesheet.origin ).toBe( own );
		expect( stylesheet.pathname ).toMatch( /\/assets\/styles\/et_minical_detail\.css$/ );
		expect( ( await request.get( stylesheet.href ) ).status() ).toBe( 200 );

		// The content is still there.
		expect( body ).toContain( 'Gemeindehaus Musterstadt' );
		expect( body ).toContain( 'Beschreibung der Veranstaltung.' );
		expect( body ).toContain( 'id="etfunc_ical"' );
	} );

	test( 'detail: only a numeric ID is accepted', async ( { request, site } ) => {
		const sig = await signId( site, 1001 );
		for ( const id of [ '', '0', 'abc', '12abc', '-1', '1e3', '1001/../x' ] ) {
			const response = await request.get( ROUTE + 'detail&ID=' + encodeURIComponent( id ) + '&sig=' + sig );
			expect( response.status(), id ).toBe( 400 );
		}
		expect( await allRemoteRequests( site ) ).toEqual( [] );
	} );

	test( 'detail: a missing or invalid signature is refused without a request to the calendar host', async ( { request, site } ) => {
		const cases = {
			'no signature': { ID: '1001' },
			'signature of another ID': { ID: '1002', sig: await signId( site, 1001 ) },
			'wrong signature': { ID: '1001', sig: '0'.repeat( 16 ) },
			'parameter signature': { ID: '1001', sig: await sign( site, {} ) },
		};
		for ( const [ name, query ] of Object.entries( cases ) ) {
			expect( ( await request.get( url( 'detail', query ) ) ).status(), name ).toBe( 403 );
		}
		expect( await allRemoteRequests( site ) ).toEqual( [] );
	} );

	test( 'the answers are cached for a short time', async ( { request, site } ) => {
		const events = await eventsUrl( site, { vid: '952' } );
		const detail = await detailUrl( site, 1001 );
		for ( let i = 0; i < 3; i++ ) {
			expect( ( await request.get( events ) ).status() ).toBe( 200 );
			expect( ( await request.get( detail ) ).status() ).toBe( 200 );
		}
		expect( await remoteRequests( site, 'json' ) ).toHaveLength( 1 );
		expect( await remoteRequests( site, 'detail-bt' ) ).toHaveLength( 1 );

		// Other parameters are another cache entry.
		await request.get( await eventsUrl( site, { vid: '952' }, { month: month( 1 ) } ) );
		expect( await remoteRequests( site, 'json' ) ).toHaveLength( 2 );
	} );

	test.describe( 'without cache', () => {
		test.use( { setup: { ttl: 0 } } );

		test( 'every call asks the calendar host', async ( { request, site } ) => {
			const events = await eventsUrl( site );
			await request.get( events );
			await request.get( events );
			expect( await remoteRequests( site, 'json' ) ).toHaveLength( 2 );
		} );
	} );

	test.describe( 'host from the settings', () => {
		test.use( { setup: { options: { ethost: 'calendar.example.org', etprotocol: 'http://' } } } );

		test( 'host and protocol of the settings are used', async ( { request, site } ) => {
			expect( ( await request.get( await eventsUrl( site ) ) ).status() ).toBe( 200 );
			expect( ( await request.get( await detailUrl( site, 1001 ) ) ).status() ).toBe( 200 );
			const requests = await allRemoteRequests( site );
			expect( requests.map( ( entry ) => [ entry.scheme, entry.host, entry.module ] ) ).toEqual( [
				[ 'http', 'calendar.example.org', 'json' ],
				[ 'http', 'calendar.example.org', 'detail-bt' ],
			] );
			for ( const entry of requests ) {
				expect( entry.reject_unsafe_urls ).toBe( true );
				expect( entry.timeout ).toBeGreaterThan( 0 );
				expect( entry.timeout ).toBeLessThanOrEqual( 30 );
				expect( entry.user_agent ).toMatch( /^evangtermine\/[\d.]+ / );
				expect( entry.cookies ).toBe( 0 );
			}
		} );
	} );

	for ( const host of [ 'localhost', '169.254.169.254', '10.0.0.1', 'intern.localhost:8080' ] ) {
		test.describe( `unsafe host ${ host }`, () => {
			test.use( { setup: { options: { ethost: host } } } );

			test( 'is not requested', async ( { request, site } ) => {
				expect( ( await request.get( await eventsUrl( site ) ) ).status() ).toBe( 503 );
				expect( ( await request.get( await detailUrl( site, 1001 ) ) ).status() ).toBe( 503 );
				expect( await allRemoteRequests( site ) ).toEqual( [] );
			} );
		} );
	}

	test.describe( 'errors of the calendar host', () => {
		test.use( { setup: { fail: 'http500' } } );

		test( 'are answered with 502 and not cached', async ( { request, site } ) => {
			const events = await eventsUrl( site );
			expect( ( await request.get( events ) ).status() ).toBe( 502 );
			await site.config( { fail: '' } );
			expect( ( await request.get( events ) ).status() ).toBe( 200 );
		} );
	} );
} );
