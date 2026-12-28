// Scope of the event pages (issue #111): the setting, the links of the lists and the notices.
//
// The mock knows organiser 952 / region 407 (events 1001 to 1008) and organiser 777 (event 30010).
const { test, expect, visit, openExperts } = require( '../helpers' );

const OPTIONS_PAGE = '/wp-admin/options-general.php?page=options.php';

test.beforeEach( ( { page } ) => openExperts( page ) );
const E1001 = '/veranstaltung/2026-11-12-offener-kreis-1001/';
const E30010 = '/veranstaltung/2026-12-09-veranstaltung-eines-anderen-veranstalters-30010/';
const REMOTE = /^https:\/\/www\.evangelische-termine\.de\/veranstaltung_im_detail\d+\.html$/;

function options( values ) {
	return { options: { evangtermine_mode: 'json', vid: '', region: '', ...values } };
}

async function start( site, values ) {
	await site.reset( options( values ) );
	await site.call( 'event-page' );
}

function status( request, url ) {
	return request.get( url, { maxRedirects: 0 } ).then( ( response ) => response.status() );
}

test.describe( 'alternatives', () => {
	test( 'events of every row get a page, an event of no row answers 404', async ( { request, site } ) => {
		await start( site, { evangtermine_scope: [ { vid: '777' }, { region: '407' } ] } );
		expect( await status( request, E1001 ) ).toBe( 200 );
		expect( await status( request, E30010 ) ).toBe( 200 );

		await start( site, { evangtermine_scope: [ { region: '407' } ] } );
		expect( await status( request, E1001 ) ).toBe( 200 );
		expect( await status( request, E30010 ) ).toBe( 404 );
	} );
} );

test.describe( 'links of the lists', () => {
	const pages = { '/et-veranstalter/': '.et_link_title', '/et-teaser/': '.et_link_title', '/et-panels/': '.detailbutton' };

	test( 'inside the scope they go to the event pages, in the same window', async ( { page, site } ) => {
		await start( site, { evangtermine_scope: [ { vid: '777' }, { region: '407' } ] } );
		for ( const [ url, selector ] of Object.entries( pages ) ) {
			await visit( page, url );
			const link = page.locator( `.et_content_row a${ selector }, .pan1 a${ selector }` ).first();
			expect( new URL( await link.getAttribute( 'href' ) ).pathname, url ).toBe( E1001 );
			await expect( link ).not.toHaveAttribute( 'target', '_blank' );
			await expect( link ).not.toHaveAttribute( 'data-et-popup', /.*/ );
			await expect( link ).toHaveAttribute( 'data-et-event', '1001:2026-11-12' );
		}
		// The widget in the footer shows region 407 too.
		await expect( page.locator( '.widget a.et_link_title' ).first() ).toHaveAttribute( 'href', new RegExp( `${ E1001 }$` ) );
	} );

	test( 'outside the scope they go to the calendar in a new window', async ( { page, site } ) => {
		await start( site, { evangtermine_scope: [ { vid: '777' } ] } );
		for ( const [ url, selector ] of Object.entries( pages ) ) {
			await visit( page, url );
			const link = page.locator( `.et_content_row a${ selector }, .pan1 a${ selector }` ).first();
			expect( await link.getAttribute( 'href' ), url ).toMatch( REMOTE );
			await expect( link ).toHaveAttribute( 'target', '_blank' );
		}
	} );

	test( 'request parameters do not change the links', async ( { page, site } ) => {
		await start( site, { evangtermine_scope: [ { vid: '777' } ] } );
		await visit( page, '/et-veranstalter/?et_organiser=777&kk=1' );
		const hrefs = await page.locator( '.et_content_row a.et_link_title' ).evaluateAll( ( links ) => links.map( ( link ) => link.href ) );
		expect( hrefs.length ).toBeGreaterThan( 0 );
		for ( const href of hrefs ) {
			expect( href ).toMatch( REMOTE );
		}
	} );
} );

test.describe( 'administration', () => {
	test( 'an empty scope shows a notice, and the lists link to the calendar', async ( { page, site } ) => {
		await start( site, {} );
		await page.goto( '/wp-admin/' );
		await expect( page.locator( '#et_scope_empty' ) ).toBeVisible();
		await visit( page, '/et-teaser/' );
		await expect( page.locator( '.et_content_row a.et_link_title' ).first() ).toHaveAttribute( 'href', REMOTE );

		await start( site, { region: '407' } );
		await page.goto( '/wp-admin/' );
		await expect( page.locator( '#et_scope_empty' ) ).toHaveCount( 0 );
	} );

	test( 'the table is saved, cleaned and shown again; wrong values are named', async ( { page, site } ) => {
		await start( site, { region: '407' } );
		await page.goto( OPTIONS_PAGE );
		await expect( page.locator( '#et_option_scope tbody tr' ) ).toHaveCount( 3 );
		await expect( page.locator( '#et_scope_current' ) ).toContainText( 'Deanery 407' );
		await expect( page.locator( '#et_option_scope' ) ).toBeHidden();
		await expect( page.locator( '#et_scope_description' ) ).toContainText( 'you do not have to enter anything' );
		await page.locator( '#et_scope_details summary' ).click();
		await page.getByLabel( 'Organizer IDs, row 1' ).fill( '777, 952' );
		await page.getByLabel( 'Deanery IDs, row 2' ).fill( '407,<b>x' );
		await page.getByLabel( 'Church districts (1 to 6), row 3' ).fill( '9' );
		await page.locator( '#submit' ).click();
		await expect( page.locator( '.notice-warning', { hasText: 'not valid IDs' } ) ).toHaveCount( 1 );
		await expect( page.getByLabel( 'Organizer IDs, row 1' ) ).toHaveValue( '777,952' );
		await expect( page.getByLabel( 'Deanery IDs, row 2' ) ).toHaveValue( '407' );
		await expect( page.getByLabel( 'Church districts (1 to 6), row 3' ) ).toHaveValue( '' );
		// Open, because a value was left out.
		await expect( page.locator( '#et_option_scope' ) ).toBeVisible();
	} );

	test( 'the button includes the events of the other places and keeps the existing ones', async ( { page, request, site } ) => {
		await start( site, { vid: '777' } );
		expect( await status( request, E1001 ) ).toBe( 404 );
		await page.goto( OPTIONS_PAGE );
		await expect( page.locator( '#et_scope_add_values' ) ).toContainText( 'Organizer 952' );
		await page.locator( '#et_scope_add' ).click();
		await expect( page.locator( '.notice-success', { hasText: 'The events were included' } ) ).toHaveCount( 1 );
		await expect( page.locator( '#et_scope_current' ) ).toContainText( 'Organizer 777, 952' );
		await expect( page.locator( '#et_scope_outside li', { hasText: 'et-teaser-other' } ) ).toHaveCount( 0 );
		await expect( page.locator( '#et_scope_add' ) ).toHaveCount( 0 );
		await expect( page.locator( '#et_scope_description' ) ).toContainText( 'The table below applies' );
		expect( await status( request, E1001 ) ).toBe( 200 );
		expect( await status( request, E30010 ) ).toBe( 200 );
	} );

	test( 'the button needs the nonce', async ( { page, request, site } ) => {
		await start( site, { vid: '777' } );
		await page.goto( OPTIONS_PAGE );
		const response = await page.request.post( '/wp-admin/admin-post.php', { form: { action: 'evangtermine_scope_add' } } );
		expect( response.status() ).toBe( 403 );
		expect( await status( request, E1001 ) ).toBe( 404 );
	} );

	test( 'places outside the scope are named with a link', async ( { page, site } ) => {
		await start( site, { evangtermine_scope: [ { region: '407' } ] } );
		await page.goto( OPTIONS_PAGE );
		const list = page.locator( '#et_scope_outside li' );
		await expect( list.filter( { hasText: 'et-teaser-other' } ) ).toHaveCount( 1 );
		await expect( list.filter( { hasText: 'et-teaser-other' } ).locator( 'a' ) ).toHaveAttribute( 'href', /post\.php\?post=\d+&action=edit/ );
		await expect( list.filter( { hasText: /^et-teaser \(/ } ) ).toHaveCount( 0 );
		// A place in the compatibility mode has no links to event pages.
		await expect( list.filter( { hasText: 'et-mode-compat' } ) ).toHaveCount( 0 );
	} );

	test( 'the setting is not shown in the compatibility mode', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'compat', vid: '952' } } );
		await page.goto( OPTIONS_PAGE );
		await expect( page.locator( '#et_option_scope' ) ).toHaveCount( 0 );
	} );
} );
