// Structure of the settings page (issue #342): status, required, optional and expert settings.
const { test, expect, visit, openExperts } = require( '../helpers' );

const OPTIONS_PAGE = '/wp-admin/options-general.php?page=options.php';

async function start( site, values = {} ) {
	await site.reset( { options: { evangtermine_mode: 'json', vid: '952', ...values } } );
	await site.call( 'event-page' );
}

async function save( page ) {
	await page.locator( '#submit' ).click();
	await expect( page.locator( '#setting-error-settings_updated' ) ).toBeVisible();
}

test( 'required and optional settings are visible, those for experts collapsed', async ( { page, site } ) => {
	await start( site );
	await visit( page, OPTIONS_PAGE );
	await expect( page.locator( '.et_settings h2' ) ).toHaveText( [ /^1\. Your events/, /^2\. Add the events/, /^3\. Adjust the display/, /^Is a change/, /^For experts/ ] );
	for ( const name of [ 'vid', 'region', 'until', 'evangtermine_calendar_page' ] ) {
		await expect( page.locator( `[name="${ name }"]` ), name ).toBeVisible();
	}
	const experts = [ 'evangtermine_popup', 'evangtermine_internal_robots', 'evangtermine_page_id', 'evangtermine_base_view', 'css', 'evangtermine_ttl_list', 'evangtermine_ttl_event', 'evangtermine_mode', 'ethost', 'etprotocol' ];
	for ( const name of experts ) {
		await expect( page.locator( `#et_expert [name="${ name }"]` ), name ).toBeHidden();
	}
	await expect( page.locator( '#et_expert_changed' ) ).toHaveCount( 0 );

	// With the keyboard.
	await page.locator( '#et_expert > summary' ).focus();
	await page.keyboard.press( 'Enter' );
	for ( const name of experts ) {
		await expect( page.locator( `#et_expert [name="${ name }"]` ), name ).toBeVisible();
	}
	await expect( page.getByLabel( 'Report views in the pop-up to Matomo' ) ).not.toBeChecked();
} );

test( 'the status line says what is missing', async ( { page, site } ) => {
	const status = page.locator( '#et_status' );
	await start( site, { vid: '' } );
	await visit( page, OPTIONS_PAGE );
	await expect( status ).toHaveClass( /notice-warning/ );
	await expect( status ).toContainText( 'enter your organizer ID' );

	await page.locator( '#et_option_region' ).fill( '407' );
	await save( page );
	await expect( status ).toContainText( 'enter the word all as organizer ID' );

	await page.locator( '#et_option_vid' ).fill( '952' );
	await page.locator( '#et_option_region' ).fill( '' );
	await save( page );
	await expect( status ).toHaveClass( /notice-success/ );
	await expect( status ).toContainText( 'Organizer 952' );
	await expect( status.getByRole( 'link', { name: 'View the page with the events' } ) ).toHaveCount( 1 );

	// A typing error.
	await page.locator( '#et_option_vid' ).fill( '952, abc' );
	await save( page );
	await expect( status ).toHaveClass( /notice-warning/ );
	await expect( status ).toContainText( '“abc” is not a valid number' );
} );

test( 'the names of the organizers and deaneries stand next to their numbers', async ( { page, site } ) => {
	const vid = page.locator( '#et_option_vid_names span' );
	const region = page.locator( '#et_option_region_names span' );
	const status = page.locator( '#et_status' );
	await start( site, { vid: '952,1474', region: '407,123' } );

	// The calendar does not answer: the page works without the names.
	await site.config( { fail: 'error' } );
	const answer = page.waitForResponse( /action=evangtermine_names/ );
	await visit( page, OPTIONS_PAGE );
	expect( ( await answer ).ok() ).toBe( true );
	await expect( vid ).toHaveCount( 0 );
	await expect( status ).toContainText( 'Organizer 1474, 952' );

	// Without the nonce of the page there is no answer.
	expect( ( await page.request.get( '/wp-admin/admin-ajax.php?action=evangtermine_names&_ajax_nonce=wrong' ) ).status() ).toBe( 403 );

	// The calendar answers again (the reset also ends the pause after the attempt).
	await start( site, { vid: '952,1474', region: '407,123' } );
	await visit( page, OPTIONS_PAGE );
	await expect( vid ).toHaveText( [ '952 – Evang.-Luth. Kirchengemeinde Musterstadt', '1474 – No events found for this number. Please check it.' ] );
	await expect( region ).toHaveText( [ '407 – Weilheim', '123 – The calendar does not know this number. Please check it.' ] );
	await expect( status ).toContainText( 'Organizer 1474, 952 (Evang.-Luth. Kirchengemeinde Musterstadt) + Deanery 123, 407 (Weilheim)' );

	// Stored now: in the page itself, without a further request, also after saving.
	const requests = [];
	page.on( 'request', ( request ) => request.url().includes( 'evangtermine_names' ) && requests.push( request.url() ) );
	await save( page );
	await expect( vid ).toHaveCount( 2 );
	await expect( page.locator( '#et_option_vid' ) ).toHaveAccessibleDescription( /952 – Evang/ );
	expect( requests ).toEqual( [] );
} );

test( 'an event page that is not published stays chosen and is named in the status line', async ( { page, site } ) => {
	await start( site );
	await visit( page, OPTIONS_PAGE );
	const id = await page.locator( '#et_option_page' ).inputValue();
	expect( Number( id ) ).toBeGreaterThan( 0 );
	await site.call( 'event-page', { status: 'draft' } );
	try {
		await visit( page, OPTIONS_PAGE );
		await expect( page.locator( '#et_status' ) ).toHaveClass( /notice-warning/ );
		await expect( page.locator( '#et_status' ) ).toContainText( 'choose a published page' );
		await save( page );
		await expect( page.locator( '#et_option_page' ) ).toHaveValue( id );
	} finally {
		// The following specs use the same site.
		await site.call( 'event-page', { status: 'publish' } );
	}
} );

test( 'saving with the collapsed part keeps its values and names them', async ( { page, site } ) => {
	const values = { evangtermine_popup: 'never', evangtermine_internal_robots: 'index', evangtermine_matomo: '1', css: 'nocss', evangtermine_base_view: 'redirect', evangtermine_scope: [ { vid: '777' } ] };
	await start( site, values );
	await visit( page, OPTIONS_PAGE );
	const changed = page.locator( '#et_expert_changed' );
	const names = 'Click on an event, Internal events, Statistics, Event page without an event, Events with their own page, CSS file';
	await expect( changed ).toHaveText( `Changed on this website: ${ names }` );
	await page.locator( '#et_option_until' ).selectOption( 'no' );
	await save( page );
	await expect( changed ).toHaveText( `Changed on this website: ${ names }` );
	for ( const name of [ 'evangtermine_popup', 'evangtermine_internal_robots', 'css', 'evangtermine_base_view' ] ) {
		await expect( page.locator( `[name="${ name }"]` ), name ).toHaveValue( values[ name ] );
	}
	await expect( page.locator( '#et_option_matomo' ) ).toBeChecked();
	await expect( page.getByLabel( 'Organizer IDs, row 1' ) ).toHaveValue( '777' );
} );

test( 'the link to Google Maps is on by default and can be switched off', async ( { page, site } ) => {
	await start( site );
	const link = page.locator( '.et_place_google a' );
	await visit( page, '/veranstaltung/2026-11-12-offener-kreis-1001/' );
	await expect( link ).toHaveAttribute( 'href', 'https://www.google.com/maps/search/?api=1&query=48.1%2C11.5' );
	await expect( link ).toHaveAccessibleName( 'Open in Google Maps (Gemeindehaus Musterstadt) (external link)' );
	expect( page.externalRequests.filter( ( url ) => /google|gstatic/.test( url ) ), 'requests to Google without a click' ).toEqual( [] );
	await visit( page, OPTIONS_PAGE );
	const box = page.locator( '#et_option_google_maps' );
	await expect( box ).toBeChecked();
	await box.uncheck();
	await save( page );
	await expect( box ).not.toBeChecked();
	await visit( page, '/veranstaltung/2026-11-12-offener-kreis-1001/' );
	await expect( page.locator( '.et_event_place' ) ).toBeVisible();
	await expect( link ).toHaveCount( 0 );
} );

test( 'the checkbox for Matomo is switched on and off, also with the second button', async ( { page, site } ) => {
	await start( site );
	await openExperts( page );
	await visit( page, OPTIONS_PAGE );
	const box = page.locator( '#et_option_matomo' );
	for ( const checked of [ true, false ] ) {
		await box.setChecked( checked );
		await page.locator( '#submit_expert' ).click();
		await expect( page.locator( '#setting-error-settings_updated' ) ).toBeVisible();
		await expect( box ).toBeChecked( { checked } );
	}
} );

test( 'the part for experts opens for a link to a field and for a wrong input', async ( { page, site } ) => {
	await start( site );
	await visit( page, `${ OPTIONS_PAGE }#et_option_mode` );
	await expect( page.locator( '#et_option_mode' ) ).toBeInViewport();

	// The browser does not accept the number; without the script its message would have no visible field.
	await page.locator( '#et_option_ttl_list' ).fill( '0' );
	await page.locator( '#et_expert' ).evaluate( ( element ) => {
		element.open = false;
	} );
	await page.locator( '#submit' ).click();
	await expect( page.locator( '#et_option_ttl_list' ) ).toBeVisible();

	await page.locator( '#et_option_ttl_list' ).fill( '15' );
	await page.locator( '#et_option_ethost' ).fill( 'localhost' );
	await page.locator( '#submit' ).click();
	await expect( page.locator( '.settings-error' ).first() ).toContainText( 'The previous value was kept' );
	await expect( page.locator( '#et_option_ethost' ) ).toBeVisible();
} );

test( 'a shortcode is copied', async ( { page, site, context } ) => {
	await context.grantPermissions( [ 'clipboard-read', 'clipboard-write' ] );
	await start( site );
	await visit( page, OPTIONS_PAGE );
	await page.getByRole( 'button', { name: 'Copy [et_panels]' } ).click();
	await expect( page.locator( '#et_copy_status' ) ).toHaveText( 'Copied' );
	expect( await page.evaluate( () => navigator.clipboard.readText() ) ).toBe( '[et_panels]' );
} );

test( 'on a phone nothing reaches beyond the screen', async ( { page, site } ) => {
	await start( site );
	await openExperts( page );
	await page.setViewportSize( { width: 375, height: 812 } );
	await visit( page, OPTIONS_PAGE );
	const wide = await page.locator( '.et_settings_box, .et_settings_box select, .et_settings_box input, .et_settings_box code' ).evaluateAll( ( elements ) => elements.filter( ( element ) => element.getBoundingClientRect().right > window.innerWidth ).map( ( element ) => element.outerHTML.slice( 0, 80 ) ) );
	expect( wide ).toEqual( [] );
} );
