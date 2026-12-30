// Popup of the event pages (issue #118), the event for trackers (#198), the print button and the subtitle (#276).
const { test, expect, visit } = require( '../helpers' );

const E1001 = '/veranstaltung/2026-11-12-offener-kreis-1001/';
const ROUTE = '/wp-json/evangtermine/v1/event/';
const LINK = '.et_content_row a.et_link_title, .pan1 a.detailbutton';
const NARROW = { width: 390, height: 800 };

async function start( site, values = {} ) {
	await site.reset( { options: { evangtermine_mode: 'json', vid: '', region: '', evangtermine_scope: [ { region: '407' } ], ...values } } );
	await site.call( 'event-page' );
}

// Records the page view events and calls of common trackers.
async function record( page ) {
	await page.addInitScript( () => {
		window.views = [];
		window.trackerCalls = 0;
		window._paq = { push: () => window.trackerCalls++ };
		window.gtag = () => window.trackerCalls++;
		document.addEventListener( 'evangtermine:pageview', ( event ) => window.views.push( { ...event.detail, address: window.location.href } ) );
	} );
}

const pathOf = ( page ) => new URL( page.url() ).pathname;

test( 'click, Esc, back and forward: dialog, address, title, focus and one page view each', async ( { page, site } ) => {
	await start( site );
	await record( page );
	await visit( page, '/et-veranstalter/' );
	const listTitle = await page.title();
	const link = page.locator( LINK ).first();
	const dialog = page.locator( 'dialog.et_popup' );

	await link.click();
	await expect( dialog ).toBeVisible();
	await expect( dialog ).toHaveAccessibleName( 'Offener Kreis' );
	await expect( dialog.locator( 'article.et_event' ) ).toBeVisible();
	await expect( dialog.locator( '.et_ical' ) ).toHaveAttribute( 'href', new RegExp( `${ E1001 }ical/$` ) );
	// The web form of the event (#308).
	await expect( dialog.getByRole( 'link', { name: 'Zur Rückmeldung' } ) ).toHaveAttribute( 'href', 'https://www.evangelische-termine.de/webformular/input/liste/0c296637-8d83-4cc6-81a2-d43208855002' );
	// The link to Google Maps loads nothing (#129).
	await expect( dialog.getByRole( 'link', { name: 'Open in Google Maps' } ) ).toBeVisible();
	expect( page.externalRequests.filter( ( url ) => /google|gstatic/.test( url ) ) ).toEqual( [] );
	await expect( dialog.locator( '.et_popup_external' ) ).toHaveAttribute( 'href', new RegExp( `${ E1001 }$` ) );
	await expect( dialog.locator( '.et_popup_external' ) ).not.toHaveAttribute( 'target', /.*/ );
	await expect( dialog.locator( 'iframe' ) ).toBeHidden();
	expect( await dialog.evaluate( ( element ) => element.contains( document.activeElement ) ) ).toBe( true );
	expect( pathOf( page ) ).toBe( E1001 );
	expect( await page.title() ).toBe( 'Offener Kreis' );

	await page.keyboard.press( 'Escape' );
	await expect( dialog ).toBeHidden();
	await expect.poll( () => pathOf( page ) ).toBe( '/et-veranstalter/' );
	await expect( link ).toBeFocused();
	expect( await page.title() ).toBe( listTitle );

	// A second event after the first, closed with the back button, opened again with the forward button.
	const second = page.locator( LINK ).nth( 1 );
	await second.click();
	await expect( dialog.locator( 'article.et_event' ) ).toBeVisible();
	const secondPath = pathOf( page );
	expect( secondPath ).toMatch( /-1002\/$/ );
	await page.evaluate( () => window.history.back() );
	await expect( dialog ).toBeHidden();
	await expect.poll( () => pathOf( page ) ).toBe( '/et-veranstalter/' );
	await page.evaluate( () => window.history.forward() );
	await expect( dialog.locator( 'article.et_event' ) ).toBeVisible();
	expect( pathOf( page ) ).toBe( secondPath );
	// Forward directly after back: the "close" event of the dialog comes later and must not close it again.
	await page.evaluate( () => {
		window.addEventListener( 'popstate', () => window.history.forward(), { once: true } );
		window.history.back();
	} );
	await expect.poll( () => page.evaluate( () => window.views.length ) ).toBe( 7 );
	await expect( dialog.locator( 'article.et_event' ) ).toBeVisible();
	await dialog.locator( '.et_popup_close' ).click();
	await expect.poll( () => page.evaluate( () => window.views.length ) ).toBe( 8 );

	const views = await page.evaluate( () => window.views );
	expect( views.map( ( view ) => `${ view.type } ${ view.id }` ) ).toEqual( [ 'open 1001', 'close 1001', 'open 1002', 'close 1002', 'open 1002', 'close 1002', 'open 1002', 'close 1002' ] );
	for ( const view of views ) {
		expect( view.url ).toBe( view.address );
		expect( view.title ).not.toBe( '' );
	}
	expect( await page.evaluate( () => window.trackerCalls ) ).toBe( 0 );
} );

test.describe( 'setting "Statistics" (#340)', () => {
	const calls = ( page ) => page.evaluate( () => window.matomo );

	async function openAndClose( page ) {
		await visit( page, '/et-veranstalter/' );
		// Some plugins put soft hyphens into the titles.
		await page.locator( LINK ).first().evaluate( ( link ) => {
			link.textContent = 'Offe\u00ADner Kreis';
		} );
		await page.locator( LINK ).first().click();
		await expect( page.locator( 'dialog.et_popup article.et_event' ) ).toBeVisible();
		await page.keyboard.press( 'Escape' );
		await expect.poll( () => pathOf( page ) ).toBe( '/et-veranstalter/' );
	}

	test( 'on: one page view with address and title of the event, none for the list', async ( { page, site, baseURL } ) => {
		await start( site, { evangtermine_matomo: '1' } );
		await page.addInitScript( () => {
			window.matomo = [];
			window._paq = { push: ( call ) => window.matomo.push( call ) };
		} );
		await openAndClose( page );
		await expect.poll( async () => ( await calls( page ) ).length ).toBe( 5 );
		const list = await calls( page );
		expect( list.slice( 0, 3 ) ).toEqual( [ [ 'setCustomUrl', new URL( E1001, baseURL ).href ], [ 'setDocumentTitle', 'Offener Kreis' ], [ 'trackPageView' ] ] );
		expect( list[ 3 ] ).toEqual( [ 'setCustomUrl', new URL( '/et-veranstalter/', baseURL ).href ] );
		expect( list[ 4 ][ 0 ] ).toBe( 'setDocumentTitle' );
	} );

	test( 'on, but no Matomo on the page: nothing happens', async ( { page, site } ) => {
		await start( site, { evangtermine_matomo: '1' } );
		await openAndClose( page );
		expect( await page.evaluate( () => typeof window._paq ) ).toBe( 'undefined' );
	} );
} );

test( 'reload with an open popup shows the event page, back shows the list', async ( { page, site } ) => {
	await start( site );
	await visit( page, '/et-veranstalter/' );
	await page.locator( LINK ).first().click();
	await expect( page.locator( 'dialog.et_popup article.et_event' ) ).toBeVisible();
	await page.reload();
	await expect( page.locator( 'article.et_event' ) ).toBeVisible();
	await expect( page.locator( 'dialog.et_popup' ) ).toHaveCount( 0 );
	await page.evaluate( () => window.history.back() );
	await expect( page.locator( '.et_content_row' ).first() ).toBeVisible();
	expect( pathOf( page ) ).toBe( '/et-veranstalter/' );
} );

test( 'all outputs use the popup', async ( { page, site } ) => {
	await start( site );
	for ( const [ url, selector ] of [ [ '/et-teaser/', LINK ], [ '/et-panels/', LINK ], [ '/et-teaser/', '.widget a.et_link_title' ] ] ) {
		await visit( page, url );
		await page.locator( selector ).first().click();
		await expect( page.locator( 'dialog.et_popup article.et_event' ), `${ url } ${ selector }` ).toBeVisible();
		expect( pathOf( page ), url ).toBe( E1001 );
		// The styles of the event are there, whatever the list loads.
		await expect( page.locator( 'dialog.et_popup .et_ical' ), url ).toHaveCSS( 'min-height', '44px' );
		await expect( page.locator( 'dialog.et_popup .et_popup_live' ) ).not.toBeEmpty();
	}
} );

test( 'setting: auto opens the page on narrow screens, always the popup, never the page', async ( { page, site } ) => {
	await start( site );
	await page.setViewportSize( NARROW );
	await visit( page, '/et-veranstalter/' );
	await page.locator( LINK ).first().click();
	await page.waitForURL( `**${ E1001 }` );
	await expect( page.locator( 'main article.et_event, #content article.et_event' ).first() ).toBeVisible();
	await expect( page.locator( 'dialog.et_popup' ) ).toHaveCount( 0 );

	await start( site, { evangtermine_popup: 'always' } );
	await visit( page, '/et-veranstalter/' );
	await page.locator( LINK ).first().click();
	await expect( page.locator( 'dialog.et_popup article.et_event' ) ).toBeVisible();

	await start( site, { evangtermine_popup: 'never' } );
	await page.setViewportSize( { width: 1280, height: 900 } );
	await visit( page, '/et-veranstalter/' );
	await expect( page.locator( '[data-et-event]' ) ).toHaveCount( 0 );
	await page.locator( LINK ).first().click();
	await page.waitForURL( `**${ E1001 }` );
	await expect( page.locator( 'dialog.et_popup' ) ).toHaveCount( 0 );
} );

test( 'the route answers like the event page', async ( { request, page, site } ) => {
	await start( site );
	const ok = await request.get( `${ ROUTE }1001?date=2026-11-12` );
	expect( ok.status() ).toBe( 200 );
	expect( ok.headers()[ 'cache-control' ] ).toMatch( /^public, max-age=\d+$/ );
	// Without it mod_expires adds 30 days (#309).
	expect( Date.parse( ok.headers().expires ) ).toBeGreaterThan( Date.now() );
	const data = await ok.json();
	expect( data.url ).toMatch( new RegExp( `${ E1001 }$` ) );
	expect( data.html ).toContain( 'class="et_event"' );
	expect( data.html ).not.toMatch( /<script|onerror=/i );
	expect( ( await request.get( `${ ROUTE }1001` ) ).status() ).toBe( 200 );

	const outside = await request.get( `${ ROUTE }30010?date=2026-12-09` );
	expect( outside.status() ).toBe( 404 );
	expect( outside.headers()[ 'cache-control' ] ).toContain( 'no-store' );
	expect( await outside.json() ).not.toHaveProperty( 'html' );

	// The popup shows the text of a failure and keeps the link to the page.
	await page.route( `**${ ROUTE }**`, ( route ) => route.fulfill( { status: 503, contentType: 'application/json', body: '{"message":"Not now"}' } ) );
	await visit( page, '/et-veranstalter/' );
	await page.locator( LINK ).first().click();
	await expect( page.locator( 'dialog.et_popup .et_event_notice' ) ).toHaveText( 'Not now' );
	await expect( page.locator( 'dialog.et_popup .et_popup_external' ) ).toBeVisible();
} );

test( 'print button on the event page and in the popup; printing the popup hides the list', async ( { page, site } ) => {
	await start( site );
	await page.addInitScript( () => {
		window.prints = 0;
		window.print = () => window.prints++;
	} );
	await visit( page, E1001 );
	await page.locator( '[data-et-print]' ).click();
	expect( await page.evaluate( () => window.prints ) ).toBe( 1 );

	await visit( page, '/et-veranstalter/' );
	await page.locator( LINK ).first().click();
	await page.locator( 'dialog.et_popup [data-et-print]' ).click();
	expect( await page.evaluate( () => window.prints ) ).toBe( 1 );
	await page.emulateMedia( { media: 'print' } );
	await expect( page.locator( '#et_container' ).first() ).toBeHidden();
	await expect( page.locator( 'dialog.et_popup article.et_event' ) ).toBeVisible();
	await expect( page.locator( '.et_popup_close' ) ).toBeHidden();
} );

test( 'the subtitle stands out from the description, and a rule of the site wins', async ( { page, site } ) => {
	await start( site );
	for ( const [ url, scope ] of [ [ '/et-veranstalter/', '#et_container' ], [ '/et-teaser/', '#et_container' ], [ '/et-teaser/', '.widget' ] ] ) {
		await visit( page, url );
		const style = await page.locator( `${ scope } .et_content_subtitle` ).first().evaluate( ( element ) => {
			const own = window.getComputedStyle( element );
			const parent = window.getComputedStyle( element.parentElement );
			return { weight: Number( own.fontWeight ), larger: parseFloat( own.fontSize ) > parseFloat( parent.fontSize ), sameColour: own.color === parent.color };
		} );
		expect( style, `${ url } ${ scope }` ).toEqual( { weight: 600, larger: true, sameColour: true } );
	}
	await page.addStyleTag( { content: '.et_content_subtitle { font-weight: 300; }' } );
	await expect( page.locator( '.et_content_subtitle' ).first() ).toHaveCSS( 'font-weight', '300' );
} );
