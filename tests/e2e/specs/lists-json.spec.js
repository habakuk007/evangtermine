// JSON mode (issue #116): et_veranstalter, et_teaser and the widget render from the JSON interface with the own
// templates. The click target is the one of 3.x (D29), the images are never downloaded while a list is rendered.
const { test, expect, visit } = require( '../helpers' );

test.use( { setup: { options: { evangtermine_mode: 'json' } } } );

const LIST = '/et-veranstalter/';

test.describe( 'et_veranstalter', () => {
	test( 'renders the list from JSON, not from the remote HTML', async ( { page, site } ) => {
		await visit( page, LIST );
		const list = page.locator( '.et_veranstalter' );
		await expect( list.locator( '.et_content_row' ) ).toHaveCount( 5 );
		await expect( list.locator( '.et_link_title' ).first() ).toHaveText( 'Offener Kreis' );

		expect( await site.requests( page, { module: 'veranstaltungen-php' } ) ).toHaveLength( 0 );
		const requests = await site.requests( page, { module: 'json' } );
		// The list of the page (the widget in the footer sends its own request).
		const request = requests.find( ( entry ) => '5' === entry.query.itemsPerPage );
		expect( request.query ).toMatchObject( { vid: 'all', region: '407', highlight: 'all', itemsPerPage: '5' } );
		for ( const key of [ 'mode', 'tpl', 'css', 'encoding', 'title' ] ) {
			expect( Object.keys( request.query ) ).not.toContain( key );
		}
	} );

	test( 'shows date, time, month bars, place and organiser in the notation of the calendar', async ( { page } ) => {
		await visit( page, LIST );
		const rows = page.locator( '.et_veranstalter .et_content_row' );
		await expect( rows.nth( 0 ).locator( '.et_tag' ) ).toHaveText( 'Do, 12.11.' );
		await expect( rows.nth( 0 ).locator( '.et_uhrzeit' ) ).toHaveText( '14:30-16:30 Uhr' );
		await expect( rows.nth( 0 ).locator( '.et_personname' ) ).toHaveText( 'Erika Beispiel' );
		await expect( rows.nth( 0 ).locator( '.et_city' ) ).toHaveText( 'Musterstadt: ' );
		await expect( rows.nth( 0 ).locator( '.et_content_user' ) ).toHaveText( 'Evang.-Luth. Kirchengemeinde Musterstadt' );
		// A raw END of 0000-00-00 is no end.
		await expect( rows.nth( 1 ).locator( '.et_uhrzeit' ) ).toHaveText( '19:30 Uhr' );
		await expect( rows.nth( 2 ).locator( '.et_uhrzeit' ) ).toHaveText( '18 Uhr' );
		// Several days: the text of the calendar.
		await expect( rows.nth( 3 ).locator( '.et_tag' ) ).toHaveText( 'Sonntag, 15.11. 10 Uhr - Dienstag, 17.11. 12 Uhr' );
		await expect( rows.nth( 4 ).locator( '.et_uhrzeit' ) ).toHaveText( '9:30-11 Uhr' );
		await expect( page.locator( '.et_veranstalter .monthbar' ) ).toHaveText( [ 'November 2026', 'Dezember 2026' ] );
	} );

	test( 'escapes everything from the calendar and keeps line breaks of the descriptions', async ( { page } ) => {
		await visit( page, LIST );
		const row = page.locator( '.et_veranstalter .et_content_row' ).nth( 2 );
		await expect( row.locator( '.et_link_title' ) ).toHaveText( 'Orgelkonzert <script>window.etInjected=1</script>' );
		expect( await page.evaluate( () => window.etInjected ) ).toBeUndefined();
		await expect( row.locator( '.et_content_subtitle' ) ).toHaveText( 'Bach & Buxtehude' );
		await expect( row.locator( '.et_description br' ) ).toHaveCount( 2 ); // One after the title, one from the line break.
		await expect( row.locator( '.et_description' ) ).toContainText( 'Zweite <b>Zeile</b>' );
		await expect( row.locator( '.et_description b' ) ).toHaveCount( 0 );
	} );

	test( 'every event is a real link to the detail view on the same page, as in 3.x', async ( { page, site } ) => {
		await visit( page, LIST );
		const links = page.locator( '.et_veranstalter a.et_link_title' );
		await expect( links ).toHaveCount( 5 );
		await expect( links.first() ).toHaveAttribute( 'href', /\/et-veranstalter\/\?etID=1001$/ );

		await links.first().click();
		await expect( page ).toHaveURL( /[?&]etID=1001(&|$)/ );
		// The detail view is still the remote output (3.7.0), in both modes.
		await expect( page.locator( '#et_detail_title' ) ).toBeVisible();
		expect( await site.requests( page, { module: 'detail-php' } ) ).toHaveLength( 1 );
	} );

	test( 'numbered paging with plain links', async ( { page, site } ) => {
		await visit( page, LIST );
		const pager = page.locator( '.et_veranstalter nav.et_pager_container' );
		await expect( pager ).toHaveCount( 2 );
		await expect( pager.first().locator( '.current' ) ).toHaveText( '1' );

		await pager.first().getByRole( 'link', { name: '2' } ).click();
		await expect( page ).toHaveURL( /[?&]pageID=2(&|$)/ );
		await expect( page.locator( '.et_veranstalter .et_link_title' ) ).toHaveText( [ 'Seniorennachmittag', 'Taizé-Andacht', 'Gottesdienst zum 2. Advent' ] );
		await expect( pager.first().locator( '.current' ) ).toHaveText( '2' );
		const requests = await site.requests( page, { module: 'json', pageID: '2' } );
		expect( requests.length ).toBeGreaterThan( 0 );
	} );

	test( 'a search term from the URL is sent and kept in the links', async ( { page, site } ) => {
		await visit( page, `${ LIST }?et_q=Chor` );
		const requests = await site.requests( page, { module: 'json', q: 'Chor' } );
		expect( requests.length ).toBeGreaterThan( 0 );
		await expect( page.locator( '.et_veranstalter a.et_link_title' ).first() ).toHaveAttribute( 'href', /[?&]q=Chor/ );
	} );

	test( 'an empty result shows a friendly message', async ( { page } ) => {
		await visit( page, '/et-veranstalter-1474/' );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 0 );
		await expect( page.locator( '.et_veranstalter .et_empty' ) ).toHaveText( /No events found|Keine Veranstaltungen/ );
	} );

	test( 'without stale copy a failing calendar shows "currently unavailable"', async ( { page, site } ) => {
		await site.config( { fail: 'error' } );
		await visit( page, LIST );
		await expect( page.locator( '.et_veranstalter .et_unavailable' ) ).toHaveText( /currently unavailable|derzeit nicht verfügbar/ );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 0 );
	} );

	test( 'the list is cached: a second visit sends no request', async ( { page, site } ) => {
		await visit( page, LIST );
		const first = ( await site.requests( page, { module: 'json' } ) ).length;
		await visit( page, LIST );
		expect( ( await site.requests( page, { module: 'json' } ) ).length ).toBe( first );
	} );
} );

test.describe( 'et_teaser and widget', () => {
	test( 'the teaser renders from JSON with real links to the remote detail page', async ( { page, site } ) => {
		await visit( page, '/et-teaser/' );
		const rows = page.locator( '.et_teaser .et_content_row' );
		await expect( rows ).toHaveCount( 5 );
		await expect( rows.first().locator( '.et_link_title' ) ).toHaveText( /Offener Kreis/ );
		expect( await site.requests( page, { module: 'teaser' } ) ).toHaveLength( 0 );

		// The target of 3.x: the remote detail page, now a real <a href> (no javascript: link, no onclick).
		const link = rows.first().locator( 'a.et_link_title' );
		await expect( link ).toHaveAttribute( 'href', 'https://www.evangelische-termine.de/veranstaltung_im_detail1001.html' );
		await expect( link ).toHaveAttribute( 'target', '_blank' );
		await expect( link ).toHaveAttribute( 'rel', /noopener/ );
		await expect( page.locator( '.et_teaser [onclick], .et_teaser a[href^="javascript:"]' ) ).toHaveCount( 0 );
		// No month bars and no pager in the teaser.
		await expect( page.locator( '.et_teaser .monthbar, .et_teaser .et_pager_container' ) ).toHaveCount( 0 );
	} );

	test( 'the widget renders from JSON with the same links', async ( { page, site } ) => {
		await visit( page, '/et-teaser/' );
		const rows = page.locator( '.et_sidebar .et_content_row' );
		await expect( rows ).toHaveCount( 3 );
		await expect( rows.first().locator( 'a.et_link_title' ) ).toHaveAttribute( 'href', /\/veranstaltung_im_detail1001\.html$/ );
		expect( await site.requests( page, { module: 'teaser', tpl: '2' } ) ).toHaveLength( 0 );
		const requests = await site.requests( page, { module: 'json' } );
		expect( requests.some( ( entry ) => '3' === entry.query.itemsPerPage ) ).toBe( true );
	} );

	test( 'the compatibility mode of a shortcode still gets the remote HTML', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'json' } } );
		await visit( page, '/et-mode-compat/' );
		expect( ( await site.requests( page, { module: 'teaser', tpl: '1' } ) ).length ).toBeGreaterThan( 0 );
		await expect( page.locator( '.et_teaser a[onclick*="ET_openWindow"]' ).first() ).toBeVisible();
	} );
} );

test.describe( 'images and stylesheet', () => {
	test( 'a first visit downloads no image and shows none, even if the data has image URLs', async ( { page, site } ) => {
		await visit( page, LIST );
		await expect( page.locator( '.et_veranstalter img, .et_sidebar img' ) ).toHaveCount( 0 );
		expect( await site.requests( page, { module: 'image' } ) ).toHaveLength( 0 );
		// Only WordPress core's own avatar requests (admin bar of the logged-in test user) are allowed.
		expect( page.externalRequests.filter( ( href ) => 'secure.gravatar.com' !== new URL( href ).hostname ) ).toEqual( [] );
	} );

	test( 'the bundled stylesheet of 3.x is loaded, unless the site has its own', async ( { page, site } ) => {
		await visit( page, LIST );
		await expect( page.locator( 'link[href*="evangtermine/assets/styles/publicintegration.css"]' ) ).toHaveCount( 1 );

		await site.reset( { options: { evangtermine_mode: 'json', css: 'https://example.test/own.css' } } );
		await visit( page, LIST );
		await expect( page.locator( 'link[href*="publicintegration.css"]' ) ).toHaveCount( 0 );
		await expect( page.locator( 'link[href="https://example.test/own.css"]' ) ).toHaveCount( 1 );
	} );
} );
