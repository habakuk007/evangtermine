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

test( 'screenshots of a highlight and an internal event', async ( { page, site } ) => {
	test.skip( ! process.env.ET_SHOTS, 'Only by hand' );
	await start( site, { vid: '', evangtermine_scope: [ { region: '407' } ] } );
	await site.config( { locale: 'de_DE_formal' } );
	await visit( page, '/et-veranstalter/' );
	await page.screenshot( { path: `${ process.env.ET_SHOTS }/hl-list.png` } );
	await page.locator( '.et_highlight' ).first().scrollIntoViewIfNeeded();
	await page.screenshot( { path: `${ process.env.ET_SHOTS }/hl-list.png` } );
	await visit( page, '/et-panels/' );
	await page.locator( '.et_tile_highlight' ).first().scrollIntoViewIfNeeded();
	await page.screenshot( { path: `${ process.env.ET_SHOTS }/hl-tiles.png` } );
	await visit( page, '/et-veranstalter/' );
	await page.locator( '.et_highlight a.et_link_title' ).first().click();
	await expect( page.locator( 'dialog.et_popup .et_leaf_highlight' ) ).toBeVisible();
	await page.screenshot( { path: `${ process.env.ET_SHOTS }/hl-popup.png` } );
	await page.reload();
	await page.screenshot( { path: `${ process.env.ET_SHOTS }/hl-page.png` } );
	await visit( page, '/veranstaltung/2026-12-12-interne-besprechung-4003/' );
	await page.screenshot( { path: `${ process.env.ET_SHOTS }/internal.png` } );
} );

test( 'screenshots for the review', async ( { page, site } ) => {
	test.skip( ! process.env.ET_SHOTS, 'Only by hand' );
	await start( site, { evangtermine_popup: 'always' } );
	await site.config( { locale: 'de_DE_formal' } );
	await page.setViewportSize( { width: 1280, height: 900 } );
	await visit( page, OPTIONS_PAGE );
	await page.screenshot( { path: `${ process.env.ET_SHOTS }/closed.png`, fullPage: true } );
	await page.locator( '#et_expert > summary' ).click();
	await page.screenshot( { path: `${ process.env.ET_SHOTS }/open.png`, fullPage: true } );
	await page.setViewportSize( { width: 375, height: 812 } );
	await page.screenshot( { path: `${ process.env.ET_SHOTS }/phone.png`, fullPage: true } );
} );
