// Event pages, lists and popup with a block theme (issue #124). Run with: npm run test:e2e:seo
const { test, expect, visit, expectNoPhpMessages } = require( '../helpers' );

const PATH = '/veranstaltung/2026-11-12-offener-kreis-1001/';

test.use( { setup: { options: { evangtermine_mode: 'json', vid: '', region: '407' } } } );

test.beforeEach( async ( { site } ) => {
	expect( ( await site.call( 'theme', { slug: 'twentytwentyfive' } ) ).block ).toBe( true );
	await site.call( 'event-page' );
} );

test.afterAll( async ( { request } ) => {
	await request.post( '/?et_e2e=theme', { data: { slug: 'twentytwentyone' } } );
} );

test( 'event page: heading, title, canonical, content and stylesheet', async ( { page } ) => {
	const response = await visit( page, PATH );
	expect( response.status() ).toBe( 200 );
	await expect( page.locator( 'h1' ) ).toHaveCount( 1 );
	await expect( page.locator( 'h1' ) ).toHaveText( 'Offener Kreis' );
	expect( await page.title() ).toContain( 'Offener Kreis' );
	await expect( page.locator( 'link[rel="canonical"]' ) ).toHaveCount( 1 );
	await expect( page.locator( 'link[rel="canonical"]' ) ).toHaveAttribute( 'href', new RegExp( `${ PATH }$` ) );
	await expect( page.locator( 'main article.et_event' ) ).toHaveCount( 1 );
	await expect( page.locator( 'link#evangtermine-event-css' ) ).toHaveCount( 1 );
	await expect( page.locator( 'body.error404' ) ).toHaveCount( 0 );
} );

test( 'status codes: event outside the scope 404 with the 404 template, locked event 410 with a note', async ( { page } ) => {
	const missing = await page.goto( '/veranstaltung/2026-12-09-x-30010/' );
	expect( missing.status() ).toBe( 404 );
	await expect( page.locator( 'body.error404' ) ).toHaveCount( 1 );
	await expect( page.locator( 'article.et_event' ) ).toHaveCount( 0 );
	await expectNoPhpMessages( page );

	const gone = await page.goto( '/veranstaltung/2026-12-08-x-2001/' );
	expect( gone.status() ).toBe( 410 );
	await expect( page.locator( 'body.error404' ) ).toHaveCount( 0 );
	await expect( page.locator( 'main .et_event_notice' ) ).toBeVisible();
	await expectNoPhpMessages( page );
} );

test( 'list and popup', async ( { page } ) => {
	await visit( page, '/et-veranstalter/' );
	const subtitle = page.locator( '#et_container .et_content_subtitle' ).first();
	await expect( subtitle ).toHaveCSS( 'font-weight', '600' );
	await page.locator( '.et_content_row a.et_link_title' ).first().click();
	await expect( page.locator( 'dialog.et_popup article.et_event' ) ).toBeVisible();
	expect( new URL( page.url() ).pathname ).toBe( PATH );
} );
