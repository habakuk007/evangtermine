// Map of the place on the event page and in the popup (issue #128): nothing from OpenStreetMap before the click.
const { test, expect, visit } = require( '../helpers' );

const E1001 = '/veranstaltung/2026-11-12-offener-kreis-1001/';
const LINK = '.et_content_row a.et_link_title';
const TILE = /^https:\/\/tile\.openstreetmap\.org\/\d+\/\d+\/\d+\.png$/;
// Grey, 1 x 1 pixel.
const PNG = Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mM8c+bMfwAGgALdVfoVKwAAAABJRU5ErkJggg==', 'base64' );

async function start( site, values = {} ) {
	await site.reset( { options: { evangtermine_mode: 'json', vid: '', region: '', evangtermine_scope: [ { region: '407' } ], ...values } } );
	await site.call( 'event-page' );
}

// Answers the requests for tiles and records them; all other hosts stay blocked (helpers.js).
async function mockTiles( page, status = 200 ) {
	const tiles = [];
	await page.route( /^https:\/\/tile\.openstreetmap\.org\//, ( route ) => {
		tiles.push( { url: route.request().url(), referer: route.request().headers().referer } );
		return 200 === status ? route.fulfill( { contentType: 'image/png', body: PNG } ) : route.fulfill( { status, body: '' } );
	} );
	return tiles;
}

const openStreetMap = ( page ) => page.externalRequests.filter( ( url ) => /openstreetmap|leaflet|unpkg/.test( url ) );

// Files of the bundled library that the page has loaded.
const libraryFiles = ( page ) => page.evaluate( () => performance.getEntriesByType( 'resource' ).filter( ( entry ) => /\/assets\/leaflet-/.test( entry.name ) ).length );

test( 'event page: placeholder first, the map only after the click', async ( { page, site, baseURL } ) => {
	await start( site );
	const tiles = await mockTiles( page );
	await visit( page, E1001 );
	const button = page.getByRole( 'button', { name: 'Show map' } );
	await expect( button ).toBeVisible();
	await expect( button ).toHaveAccessibleDescription( /loaded from OpenStreetMap.*IP address/ );
	await page.waitForLoadState( 'networkidle' );
	expect( tiles, 'tiles before the click' ).toEqual( [] );
	expect( openStreetMap( page ), 'requests before the click' ).toEqual( [] );
	expect( await libraryFiles( page ), 'Leaflet before the click' ).toBe( 0 );

	await button.focus();
	await page.keyboard.press( 'Enter' );
	const map = page.getByRole( 'region', { name: 'Map: Gemeindehaus Musterstadt' } );
	await expect( map ).toBeVisible();
	await expect( map ).toBeFocused();
	await expect( button ).toBeHidden();
	await expect( map.locator( '.leaflet-tile-loaded' ).first() ).toBeVisible();
	await expect( map.locator( '.leaflet-marker-icon' ) ).toBeVisible();
	expect( tiles.length ).toBeGreaterThan( 0 );
	expect( tiles.filter( ( tile ) => ! TILE.test( tile.url ) ), 'other addresses' ).toEqual( [] );
	expect( openStreetMap( page ), 'other requests to OpenStreetMap or a CDN' ).toEqual( [] );
	// OpenStreetMap needs the referrer; it is only the origin, whatever the policy of the site is.
	await expect( map.locator( '.leaflet-tile' ).first() ).toHaveAttribute( 'referrerpolicy', 'strict-origin-when-cross-origin' );
	expect( new Set( tiles.map( ( tile ) => tile.referer ) ) ).toEqual( new Set( [ `${ new URL( baseURL ).origin }/` ] ) );
	await expect( map.getByRole( 'link', { name: 'OpenStreetMap' } ) ).toHaveAttribute( 'href', 'https://www.openstreetmap.org/copyright' );
	// The tiles keep their size: the stylesheet of the event and of the theme limit images.
	await expect( map.locator( '.leaflet-tile' ).first() ).toHaveCSS( 'width', '256px' );
	// The links stay.
	await expect( page.locator( '.et_place_map a' ).first() ).toBeVisible();

	// Keyboard: zoom buttons with labels, then the attribution, then out of the map.
	await page.keyboard.press( 'Tab' );
	await expect( map.getByRole( 'button', { name: 'Zoom in' } ) ).toBeFocused();
	const zoom = () => Math.max( ...tiles.map( ( tile ) => Number( tile.url.split( '/' )[ 3 ] ) ) );
	const before = zoom();
	await page.keyboard.press( 'Enter' );
	await expect.poll( zoom ).toBe( before + 1 );
	await page.keyboard.press( 'Tab' );
	await expect( map.getByRole( 'button', { name: 'Zoom out' } ) ).toBeFocused();
	await page.keyboard.press( 'Tab' );
	await page.keyboard.press( 'Tab' );
	expect( await map.evaluate( ( element ) => element.contains( document.activeElement ) ), 'focus is still in the map' ).toBe( false );

	// The click is not remembered.
	await page.reload();
	await expect( button ).toBeVisible();
	await expect( page.locator( '.et_map_canvas' ) ).toHaveCount( 0 );
} );

test( 'popup: the map loads after the click, also when it is opened again, and is removed with the popup', async ( { page, site } ) => {
	await start( site );
	const tiles = await mockTiles( page );
	// Leaflet of another plugin.
	await page.addInitScript( () => {
		window.L = 'other';
	} );
	await visit( page, '/et-veranstalter/' );
	const dialog = page.locator( 'dialog.et_popup' );
	const button = dialog.getByRole( 'button', { name: 'Show map' } );
	const map = dialog.locator( '.et_map_canvas' );
	await expect( page.locator( '.et_map' ) ).toHaveCount( 0 );
	for ( const round of [ 1, 2 ] ) {
		tiles.length = 0;
		await page.locator( LINK ).first().click();
		await expect( button ).toBeVisible();
		expect( tiles, `tiles before the click, round ${ round }` ).toEqual( [] );
		expect( openStreetMap( page ) ).toEqual( [] );
		await button.click();
		await expect( map.locator( '.leaflet-tile-loaded' ).first() ).toBeVisible();
		if ( 1 === round ) {
			// Later the browser takes the same tiles from its cache.
			expect( tiles.length ).toBeGreaterThan( 0 );
		}
		// The tiles fill the whole map: Leaflet knew its size.
		const covered = await map.evaluate( ( element ) => {
			const box = element.getBoundingClientRect();
			const parts = [ ...element.querySelectorAll( '.leaflet-tile' ) ].map( ( tile ) => tile.getBoundingClientRect() );
			return Math.min( ...parts.map( ( part ) => part.left ) ) <= box.left && Math.max( ...parts.map( ( part ) => part.right ) ) >= box.right
				&& Math.min( ...parts.map( ( part ) => part.top ) ) <= box.top && Math.max( ...parts.map( ( part ) => part.bottom ) ) >= box.bottom;
		} );
		expect( covered, `round ${ round }` ).toBe( true );
		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await expect.poll( () => new URL( page.url() ).pathname ).toBe( '/et-veranstalter/' );
		await expect( page.locator( '.et_map_canvas' ) ).toHaveCount( 0 );
	}
	expect( await page.evaluate( () => window.L ) ).toBe( 'other' );
} );

test( 'the tiles cannot be loaded: a message, and the button is back', async ( { page, site } ) => {
	await start( site );
	const tiles = await mockTiles( page, 403 );
	await visit( page, E1001 );
	const button = page.getByRole( 'button', { name: 'Show map' } );
	await button.click();
	await expect( page.locator( '.et_map_status' ) ).toHaveText( 'The map could not be loaded.' );
	expect( tiles.length ).toBeGreaterThan( 0 );
	await expect( button ).toBeFocused();
	await expect( page.locator( '.et_map_canvas' ) ).toHaveCount( 0 );
} );

test( 'narrow screen: the map fits', async ( { page, site } ) => {
	await start( site );
	await mockTiles( page );
	await page.setViewportSize( { width: 320, height: 640 } );
	await page.emulateMedia( { reducedMotion: 'reduce' } );
	await visit( page, E1001 );
	await page.getByRole( 'button', { name: 'Show map' } ).click();
	const map = page.locator( '.et_map_canvas' );
	await expect( map.locator( '.leaflet-tile-loaded' ).first() ).toBeVisible();
	await expect( map ).not.toHaveClass( /leaflet-(fade|zoom)-anim/ );
	const box = await map.boundingBox();
	expect( box.x ).toBeGreaterThanOrEqual( 0 );
	expect( box.x + box.width ).toBeLessThanOrEqual( 320 );
	// Part of the page stays free, so that a finger can scroll it.
	expect( box.height ).toBeLessThanOrEqual( 640 * 0.7 );
} );

test( 'no placeholder without coordinates, without JavaScript and with the setting off', async ( { page, site, browser, baseURL } ) => {
	await start( site );
	// Event 1003 has no coordinates (see the mock).
	await visit( page, '/veranstaltung/2026-11-14-orgelkonzert-1003/' );
	await expect( page.locator( '.et_event_place' ) ).toBeVisible();
	await expect( page.locator( '.et_map' ) ).toHaveCount( 0 );

	const context = await browser.newContext( { baseURL, javaScriptEnabled: false } );
	const plain = await context.newPage();
	await plain.goto( E1001 );
	await expect( plain.locator( '.et_place_map a' ).first() ).toBeVisible();
	await expect( plain.locator( '.et_map' ) ).toHaveCount( 1 );
	await expect( plain.locator( '.et_map' ) ).toBeHidden();
	await context.close();

	await visit( page, '/wp-admin/options-general.php?page=options.php' );
	const box = page.getByRole( 'group', { name: 'Map of the place' } ).locator( '#et_option_map' );
	await expect( box ).toBeChecked();
	await box.uncheck();
	await page.locator( '#submit' ).click();
	await expect( page.locator( '#setting-error-settings_updated' ) ).toBeVisible();
	await expect( box ).not.toBeChecked();
	await visit( page, E1001 );
	await expect( page.locator( '.et_place_map a' ).first() ).toBeVisible();
	await expect( page.locator( '.et_map' ) ).toHaveCount( 0 );
	await expect( page.locator( 'script[src*="et_map.js"]' ) ).toHaveCount( 0 );
	expect( openStreetMap( page ) ).toEqual( [] );
} );
