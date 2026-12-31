// [et_minical] and its same-origin proxy (issue #33, finding 2): the browser of a visitor only talks to the own site.
// The server fetches "json" and "detail-bt" from the calendar host (host and protocol from the settings).
// The routes only answer requests the shortcode created (issue #147): a signed parameter set, d=0, a month near today,
// and event IDs signed by the events route.
const { test, expect, visit, isAvatar } = require( '../helpers' );

const HOST = 'www.evangelische-termine.de';
// WordPress core, not the plugin: the admin bar of the logged-in test user shows a Gravatar.
const isCore = ( href ) => isAvatar( href );
const ROUTE = '/?rest_route=/evangtermine/v1/minical/';

// Month as "M.YY", relative to the current month (the routes accept 12 months back and 24 ahead).
function month( offset = 0 ) {
	const now = new Date();
	const date = new Date( Date.UTC( now.getUTCFullYear(), now.getUTCMonth() + offset, 1 ) );
	return `${ date.getUTCMonth() + 1 }.${ String( date.getUTCFullYear() ).substring( 2 ) }`;
}
const MONTH = month();
// Range that the proxy asks for instead of the month.
const NOW = new Date();
const FIRST_DAY = new Date( Date.UTC( NOW.getUTCFullYear(), NOW.getUTCMonth(), 1 ) ).toISOString().substring( 0, 10 );
const LAST_DAY = new Date( Date.UTC( NOW.getUTCFullYear(), NOW.getUTCMonth() + 1, 0 ) ).toISOString().substring( 0, 10 );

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

test.describe( 'et_minical with event pages (#119)', () => {
	const PAGE = /\/veranstaltung\/\d{4}-\d{2}-05-mock-event-1001-1001\/$/;

	async function openDay( page ) {
		await visit( page, '/et-minical/' );
		const days = page.locator( '#et_minicalendar .ui-datepicker-calendar td a' );
		await expect( days ).toHaveCount( 2, { timeout: 60000 } );
		await days.first().click();
		return page.locator( '.et_minical_list .et_minical_link' ).first();
	}

	test( 'events in the scope link to their page and open in the popup, without the calendar host', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'json', vid: '', region: '', evangtermine_scope: [ { region: '407' } ] } } );
		await site.call( 'event-page' );
		const link = await openDay( page );
		expect( await link.getAttribute( 'href' ) ).toMatch( PAGE );
		await expect( link ).not.toHaveAttribute( 'target', /.*/ );
		await expect( link ).not.toHaveAttribute( 'data-et-popup', /.*/ );
		await link.click();
		const dialog = page.locator( 'dialog.et_popup' );
		await expect( dialog.locator( 'article.et_event' ) ).toBeVisible();
		// The list and the single event of the mock have different titles: the address follows the answer.
		expect( page.url() ).toMatch( /\/veranstaltung\/[a-z0-9-]*-1001\/$/ );
		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await expect( link ).toBeFocused();
		await expect.poll( () => new URL( page.url() ).pathname ).toBe( '/et-minical/' );
		expect( page.externalRequests.filter( ( href ) => ! isCore( href ) ) ).toEqual( [] );
	} );

	test( 'events outside the scope keep the page of the calendar', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'json', vid: '', region: '', evangtermine_scope: [ { vid: '777' } ] } } );
		await site.call( 'event-page' );
		const link = await openDay( page );
		await expect( link ).toHaveAttribute( 'href', `https://${ HOST }/veranstaltung_im_detail1001.html` );
		await expect( link ).toHaveAttribute( 'data-et-popup', /ID=1001/ );
		// Also on a narrow screen: without the popup the browser would contact the calendar (D42).
		await page.setViewportSize( { width: 375, height: 667 } );
		await link.click();
		await expect( page.locator( 'dialog.et_popup iframe' ) ).toBeVisible();
		expect( page.externalRequests.filter( ( href ) => ! isCore( href ) ) ).toEqual( [] );
	} );
} );

test.describe( 'et_minical in the browser', () => {
	for ( const { path, query, absent } of [
		{ path: '/et-minical/', query: { vid: 'all', region: '407', past: '2', itemsPerPage: '1000' }, absent: [] },
		// Without attributes: the organiser from the settings (vid=1474 in the tests), no region.
		{ path: '/et-minical-default/', query: { vid: '1474', past: '2' }, absent: [ 'region' ] },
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

			// The list shows the events of the day; a click opens the detail view in the popup.
			await days.first().hover();
			const link = page.locator( '.et_minical_list .et_minical_link' ).first();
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
		test.describe( `day list (${ mode })`, () => {
			test.use( { hasTouch: true, viewport: { width: 375, height: 667 }, setup: { options: { evangtermine_mode: mode } } } );

			test( 'keyboard and touch: the list stays open, popup and list give the focus back (#255, #256)', async ( { page } ) => {
				await visit( page, '/et-minical/' );
				const day = page.locator( '#et_minicalendar td.et_day a' ).first();
				const list = page.locator( '.et_minical_list' );
				const link = list.locator( '.et_minical_link' ).first();
				const dialog = page.locator( 'dialog.et_popup' );
				await day.focus();
				await expect( list ).toBeHidden();
				await page.keyboard.press( 'Enter' );
				await expect( list ).toBeFocused();
				await expect( day ).toHaveAttribute( 'aria-expanded', 'true' );
				await page.keyboard.press( 'Tab' );
				await page.keyboard.press( 'Tab' );
				await expect( link ).toBeFocused();
				await page.keyboard.press( 'Enter' );
				const close = dialog.locator( '.et_popup_close' );
				await expect( close ).toBeFocused();
				const box = await close.boundingBox();
				expect( box.x + box.width ).toBeLessThanOrEqual( 375 );
				expect( box.y ).toBeGreaterThanOrEqual( 0 );
				expect( box.y + box.height ).toBeLessThanOrEqual( 667 );
				// Esc closes the popup only, a second Esc the list.
				await page.keyboard.press( 'Escape' );
				await expect( dialog ).toBeHidden();
				await expect( link ).toBeFocused();
				await page.keyboard.press( 'Escape' );
				await expect( list ).toBeHidden();
				await expect( day ).toBeFocused();

				// Touch: a tap opens the list, it stays open and inside the screen; a tap elsewhere closes it.
				await day.tap();
				await expect( list ).toBeVisible();
				await page.waitForTimeout( 600 );
				await expect( list ).toBeVisible();
				const area = await list.boundingBox();
				expect( area.x ).toBeGreaterThanOrEqual( 0 );
				expect( area.x + area.width ).toBeLessThanOrEqual( 375 );
				await list.getByRole( 'button', { name: 'Close' } ).tap();
				await expect( list ).toBeHidden();
				await expect( day ).toBeFocused();
			} );
		} );
	}

	test( 'a month that is loading says so, a loaded one appears at once (#299)', async ( { page } ) => {
		let release;
		let requests = 0;
		await page.route( /minical(\/|%2F)events/, async ( route ) => {
			requests++;
			await new Promise( ( resolve ) => {
				release = resolve;
			} );
			await route.continue();
		} );
		await visit( page, '/et-minical/' );
		const calendar = page.locator( '#et_minicalendar' );
		const spinner = page.locator( '.et_minical_spinner' );
		const status = page.locator( '.et_minical' ).getByRole( 'status' );
		await expect( spinner ).toBeVisible();
		await expect( calendar ).toHaveAttribute( 'aria-busy', 'true' );
		await expect( status ).toHaveText( 'Loading the events …' );
		release();
		await expect( spinner ).toBeHidden();
		await expect( calendar ).toHaveAttribute( 'aria-busy', 'false' );
		await expect( status ).toHaveText( '' );

		// Another month, and back: the first month is not requested again.
		await page.locator( '#et_minicalendar .ui-datepicker-next' ).click();
		await expect( spinner ).toBeVisible();
		expect( requests ).toBe( 2 );
		await page.locator( '#et_minicalendar .ui-datepicker-prev' ).click();
		await expect( spinner ).toBeHidden();
		await expect( calendar ).toHaveAttribute( 'aria-busy', 'false' );
		// Forward again: the request of that month is still running, its answer is enough.
		await page.locator( '#et_minicalendar .ui-datepicker-next' ).click();
		await expect( spinner ).toBeVisible();
		release();
		await expect( spinner ).toBeHidden();
		await expect( status ).toHaveText( '' );
		expect( requests ).toBe( 2 );
	} );

	test( 'a failed request says so instead of showing an empty month (#256)', async ( { page, site } ) => {
		await site.config( { fail: 'http500' } );
		await visit( page, '/et-minical/' );
		await expect( page.locator( '.et_minical' ).getByRole( 'status' ) ).toHaveText( 'The events could not be loaded.' );
		await expect( page.locator( '.et_minical_spinner' ) ).toBeHidden();
	} );

	test( 'the list of a Sunday names it, that of a weekday does not', async ( { page } ) => {
		await page.clock.setFixedTime( new Date( '2027-02-01T12:00:00Z' ) );
		await page.route( /minical(\/|%2F)events/, ( route ) => route.fulfill( { json: [ 7, 10 ].map( ( day ) => ( { Veranstaltung: {
			ID: String( day ), START: `2027-02-${ String( day ).padStart( 2, '0' ) } 10:00:00`, START_UHRZEIT: '10:00', LITURG_BEZ: 7 === day ? 'Estomihi <b>' : 'Aschermittwoch', _event_TITLE: 'Andacht',
		} } ) ) } ) );
		await visit( page, '/et-minical/' );
		const heading = page.locator( '.et_minical_list .et_minical_day' );
		await page.locator( '#et_minicalendar td a', { hasText: /^7$/ } ).click();
		await expect( heading ).toHaveText( '7. Februar 2027 Estomihi <b>' );
		await page.locator( '#et_minicalendar td a', { hasText: /^10$/ } ).click();
		await expect( heading ).toHaveText( '10. Februar 2027' );
	} );

	test.describe( 'in German time', () => {
		// Without a known end the day of the browser decides.
		test.use( { timezoneId: 'Europe/Berlin' } );

		test( 'a daily event until after midnight is over after its last night (#301)', async ( { page } ) => {
			const night = ( id, start, end, title ) => ( { Veranstaltung: {
				ID: String( id ), MODE: 'jeweils', START: `2027-02-08 ${ start }:00`, START_UHRZEIT: start, END: `2027-02-09 ${ end }:00`, END_RFC: `2027-02-09T${ end }:00.000+01:00`, END_UHRZEIT: end, _event_TITLE: title,
			} } );
			await page.clock.setFixedTime( new Date( '2027-02-09T22:30:00+01:00' ) );
			await page.route( /minical(\/|%2F)events/, ( route ) => route.fulfill( { json: [
				night( 1, '16:00', '18:00', 'Basar' ), night( 2, '18:15', '16:45', 'Tippfehler' ), night( 3, '22:00', '01:00', 'Nachtwache' ),
				{ Veranstaltung: { ...night( 4, '20:00', '01:00', 'Tippfehler eintägig' ).Veranstaltung, MODE: 'vonbis', START: '2027-02-09 20:00:00', END: '0000-00-00 01:00:00' } },
			] } ) );
			await visit( page, '/et-minical/' );
			const over = 'This event has already taken place.';
			const links = page.locator( '.et_minical_list .et_minical_link' );
			for ( const [ time, expected ] of [
				// In the evening of the last day: the event of the day is over; more than 12 hours are a typing mistake, the day decides.
				[ '2027-02-09T22:30:00+01:00', [ over, '', '', '' ] ],
				[ '2027-02-10T00:59:00+01:00', [ over, over, '', over ] ],
				[ '2027-02-10T01:01:00+01:00', [ over, over, over, over ] ],
			] ) {
				await page.clock.setFixedTime( new Date( time ) );
				await page.locator( '#et_minicalendar td a', { hasText: /^9$/ } ).click();
				await expect( page.locator( '.et_minical_list .et_minical_title' ) ).toHaveText( [ 'Basar', 'Tippfehler', 'Nachtwache', 'Tippfehler eintägig' ] );
				for ( const [ index, note ] of expected.entries() ) {
					await expect( links.nth( index ) ).toHaveAttribute( 'data-et-popup-note', note );
				}
				await page.keyboard.press( 'Escape' );
				await expect( page.locator( '.et_minical_list' ) ).toBeHidden();
			}
		} );
	} );

	test.describe( 'marked days (#256)', () => {
		// The mock has events around the 15th of the current month.
		const at = ( day, offset = 0 ) => new Date( Date.UTC( NOW.getUTCFullYear(), NOW.getUTCMonth() + offset, day, 12 ) );
		const cell = ( page, day ) => page.locator( '#et_minicalendar .ui-datepicker-calendar td' ).filter( { hasText: new RegExp( `^${ day }$` ) } );
		const marked = ( page, name = 'et_day' ) => page.locator( `#et_minicalendar td.${ name }` ).allTextContents();
		// The list is filled just after the click; until then it holds the entries of the day before.
		const openDay = async ( page, day ) => {
			await cell( page, day ).locator( 'a' ).click();
			await expect( page.locator( '.et_minical_list .et_minical_day' ) ).toHaveText( new RegExp( `^${ day }\\. ` ) );
			await expect( page.locator( '.et_minical_list' ) ).toBeVisible();
		};
		const range = ( from, to ) => Array.from( { length: to - from + 1 }, ( x, index ) => String( from + index ) );

		test( 'every day of an event, past and upcoming, band, today, following month', async ( { page, site } ) => {
			await site.config( { minical: true } );
			await page.clock.setFixedTime( at( 15 ) );
			await visit( page, '/et-minical/' );
			await expect( cell( page, 22 ) ).toHaveClass( /et_day_upcoming/ );
			const last = Number( LAST_DAY.substring( 8 ) );
			expect( await marked( page ) ).toEqual( [ ...range( 1, 5 ), ...range( 10, 20 ), '22', ...range( 25, last ) ] );
			expect( await marked( page, 'et_day_past' ) ).toEqual( [ ...range( 1, 5 ), ...range( 10, 14 ) ] );
			expect( await marked( page, 'et_day_single' ) ).toEqual( [ '3', '18', '22' ] );
			expect( await marked( page, 'et_day_multi_start' ) ).toEqual( [ '10', '25' ] );
			expect( await marked( page, 'et_day_multi_end' ) ).toEqual( [ '5', '20' ] );

			// Not only a colour: bold and normal weight; the state is in the name for screen readers.
			await expect( cell( page, 22 ).locator( 'a' ) ).toHaveCSS( 'font-weight', '700' );
			await expect( cell( page, 22 ).locator( 'a' ) ).toHaveCSS( 'background-color', 'rgb(11, 92, 173)' );
			await expect( cell( page, 12 ).locator( 'a' ) ).toHaveCSS( 'font-weight', '400' );
			await expect( cell( page, 3 ).locator( 'a' ) ).toHaveAttribute( 'aria-label', /: 2 events, already over$/ );
			await expect( cell( page, 22 ).locator( 'a' ) ).toHaveAttribute( 'aria-label', /: 1 event$/ );
			await expect( cell( page, 15 ).locator( 'a' ) ).toHaveAttribute( 'aria-current', 'date' );

			// The list: the multi-day event first, with its dates instead of a time.
			await openDay( page, 18 );
			const list = page.locator( '.et_minical_list' );
			const month = at( 15 ).getUTCMonth() + 1;
			await expect( list.locator( '.et_minical_time' ) ).toHaveText( [ `10.${ month }. to 20.${ month }., 17.00 Uhr`, '19.30 Uhr' ] );
			await expect( list.locator( '.et_minical_title' ) ).toHaveText( [ 'Lebendiger Adventskalender', 'Konzert' ] );
			await page.keyboard.press( 'Escape' );

			// An event without an end time is not over an hour after it began, only after its last day.
			await page.clock.setFixedTime( new Date( at( 22 ).getTime() + 9.5 * 3600 * 1000 ) );
			await openDay( page, 22 );
			await expect( list.locator( '.et_minical_link' ) ).toHaveAttribute( 'data-et-popup-note', '' );
			await page.keyboard.press( 'Escape' );
			await page.clock.setFixedTime( at( 15 ) );

			// The popup of a past event says so; that of an upcoming event does not.
			const note = page.locator( 'dialog.et_popup .et_popup_note' );
			await openDay( page, 3 );
			await list.locator( '.et_minical_link' ).last().click();
			await expect( note ).toHaveText( 'This event has already taken place.' );
			await page.keyboard.press( 'Escape' );
			await openDay( page, 22 );
			await list.locator( '.et_minical_link' ).click();
			await expect( page.locator( 'dialog.et_popup' ) ).toBeVisible();
			await expect( note ).toBeHidden();
			await page.keyboard.press( 'Escape' );
			// The popup gives the focus back just after it closed; before that the arrow would lose it again.
			await expect( list.locator( '.et_minical_link' ) ).toBeFocused();

			// The following month has the days of the event that started before; the arrow works with the keyboard.
			const next = page.locator( '#et_minicalendar .ui-datepicker-next' );
			await next.focus();
			await page.keyboard.press( 'Enter' );
			await expect( cell( page, 4 ) ).toHaveClass( /et_day_multi_end/ );
			expect( await marked( page ) ).toEqual( range( 1, 4 ) );
			await expect( next ).toBeFocused();
		} );

		test( 'past="no": nothing before today, also not of a running event', async ( { page, site } ) => {
			await site.config( { minical: true } );
			await page.clock.setFixedTime( at( 15 ) );
			await visit( page, await site.page( 'et-minical-past', '[et_minical vid="all" region="407" past="no"]' ) );
			await expect( cell( page, 22 ) ).toHaveClass( /et_day_upcoming/ );
			expect( await marked( page ) ).toEqual( [ ...range( 15, 20 ), '22', ...range( 25, Number( LAST_DAY.substring( 8 ) ) ) ] );
			await expect( page.locator( '#et_minicalendar .ui-datepicker-prev' ) ).toHaveClass( /ui-state-disabled/ );
			const [ sent ] = await remoteRequests( site, 'json' );
			expect( sent.query ).not.toHaveProperty( 'past' );

			// Back at the first month the arrow is locked: the focus goes to the other one instead of getting lost.
			const next = page.locator( '#et_minicalendar .ui-datepicker-next' );
			await next.focus();
			await page.keyboard.press( 'Enter' );
			await expect( cell( page, 4 ) ).toHaveClass( /et_day_multi_end/ );
			await page.locator( '#et_minicalendar .ui-datepicker-prev' ).focus();
			await page.keyboard.press( 'Enter' );
			await expect( cell( page, 22 ) ).toHaveClass( /et_day_upcoming/ );
			await expect( next ).toBeFocused();
		} );
	} );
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
			itemsPerPage: 'many',
			people: 'y'.repeat( 500 ),
		};
		const params = new URLSearchParams( { ...parameters, sig: await sign( site, parameters ), month: MONTH, d: '0' } );
		params.append( 'region[]', '1' );
		const response = await request.get( ROUTE + 'events&' + params.toString() );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'content-type' ] ).toContain( 'application/json' );
		const data = await response.json();
		expect( data ).toHaveLength( 2 );
		expect( data[ 0 ].Veranstaltung._event_TITLE ).toBe( 'Mock-Event 1001' );
		// Only what the script needs leaves the server: no contact data, no description (#256).
		expect( JSON.stringify( data ) ).not.toContain( 'person@example.org' );

		const [ sent ] = await remoteRequests( site, 'json' );
		expect( sent.host ).toBe( HOST );
		expect( sent.query ).toEqual( {
			itemsPerPage: '1000',
			people: 'y'.repeat( 200 ),
			place: "St. Mary's",
			q: 'Konzert abend',
			vid: '952',
			start: FIRST_DAY,
			end: LAST_DAY,
		} );
		expect( sent.url ).not.toContain( 'evil' );
	} );

	test( 'events: every event carries the signature of its ID for the detail route', async ( { request, site } ) => {
		const response = await request.get( await eventsUrl( site, { vid: '952' } ) );
		// Browsers keep a month as long as `max-age` says; without `Expires` mod_expires adds 30 days (#309).
		const seconds = Number( response.headers()[ 'cache-control' ].match( /^public, max-age=(\d+)$/ )[ 1 ] );
		expect( Math.abs( Date.parse( response.headers().expires ) - Date.now() - seconds * 1000 ) ).toBeLessThan( 60000 );
		const data = await response.json();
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

		test( 'are answered with 502 and remembered for a short time (#270)', async ( { request, site } ) => {
			const events = await eventsUrl( site );
			const response = await request.get( events );
			expect( response.status() ).toBe( 502 );
			expect( response.headers()[ 'cache-control' ] ).toContain( 'no-store' );
			await site.config( { fail: '' } );
			// The calendar works again, but it is not asked before the time is over (unit test).
			expect( ( await request.get( events ) ).status() ).toBe( 502 );
			expect( await remoteRequests( site, 'json' ) ).toHaveLength( 1 );
			// Another month is another entry.
			expect( ( await request.get( await eventsUrl( site, {}, { month: month( 1 ) } ) ) ).status() ).toBe( 200 );
		} );
	} );
} );
