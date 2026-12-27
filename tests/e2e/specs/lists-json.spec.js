// JSON mode (issue #116): et_veranstalter, et_teaser and the widget render from the JSON interface with the own
// templates. The click target is the one of 3.x (D29), the images are never downloaded while a list is rendered.
const { test, expect, visit, isAvatar } = require( '../helpers' );

// Without event pages: the links are those of 3.x. The links to the event pages are tested in scope.spec.js.
test.use( { setup: { event_pages: false, options: { evangtermine_mode: 'json' } } } );

const LIST = '/et-veranstalter/';
const SCOPE = 'vid="all" region="407" itemsperpage="5"';

// Number of results and previous/next (issues #231, #232).
test.describe( 'result count and pager', () => {
	const COUNT = '.et_veranstalter p[role="status"]';

	test( 'the count is the same on every page, follows the filter and has a singular and a zero form', async ( { page } ) => {
		for ( const [ query, text ] of [ [ '', '8 events' ], [ '?et_page=2', '8 events' ], [ '?et_month=12.26', '4 events' ], [ '?et_q=Offener', '1 event' ], [ '?et_q=nichtsgefunden', 'No events found.' ] ] ) {
			await visit( page, LIST + query );
			await expect( page.locator( COUNT ), query ).toHaveText( text );
			await expect( page.locator( COUNT ) ).toHaveCount( 1 );
		}
		// Hiding the count with its class keeps the message for an empty list.
		await expect( page.locator( '.et_veranstalter .et_count' ) ).toHaveCount( 0 );
		await visit( page, '/et-teaser/' );
		await expect( page.locator( '.et_count' ) ).toHaveCount( 0 );
	} );

	test( 'the count is written once more after a filter, so that it is announced once; paging announces nothing', async ( { page, site } ) => {
		await page.addInitScript( () => {
			window.etAnnounced = [];
			new MutationObserver( ( records ) => records.forEach( ( record ) => {
				if ( window.etLoaded && record.target.nodeType === 1 && record.target.matches( 'p[role="status"]' ) && record.addedNodes.length ) {
					window.etAnnounced.push( record.target.textContent );
				}
			} ) ).observe( document, { childList: true, subtree: true } );
			document.addEventListener( 'DOMContentLoaded', () => {
				window.etLoaded = true;
			} );
		} );
		await visit( page, LIST + '?et_q=Offener' );
		await expect.poll( () => page.evaluate( () => window.etAnnounced ) ).toEqual( [ '1 event' ] );
		await expect( page.locator( COUNT ) ).toHaveText( '1 event' );
		// Page 2 of a filtered list.
		await visit( page, `${ await site.page( 'et-pager', '[et_veranstalter vid="all" region="407" itemsperpage="2"]' ) }?et_month=12.26&et_page=2` );
		await page.waitForTimeout( 600 );
		await expect( page.locator( COUNT ) ).toHaveText( '4 events' );
		expect( await page.evaluate( () => window.etAnnounced ) ).toEqual( [] );
	} );

	test( 'one pager below the list with previous and next, which keep the filter', async ( { page } ) => {
		await visit( page, LIST );
		const nav = page.locator( '.et_veranstalter nav' );
		await expect( nav ).toHaveCount( 1 );
		await expect( nav ).toHaveAttribute( 'aria-label', 'Pages' );
		expect( await nav.evaluate( ( el ) => Boolean( el.compareDocumentPosition( document.querySelector( '#et_content_container' ) ) & Node.DOCUMENT_POSITION_PRECEDING ) ) ).toBe( true );
		await expect( nav.getByRole( 'link', { name: 'Previous' } ) ).toHaveCount( 0 );
		await nav.getByRole( 'link', { name: 'Next' } ).click();
		await expect( page ).toHaveURL( /et_page=2/ );
		await expect( nav.getByRole( 'link', { name: 'Next' } ) ).toHaveCount( 0 );
		await expect( nav.getByRole( 'link', { name: 'Previous' } ) ).toHaveAttribute( 'href', /\/et-veranstalter\/#et_calendar$/ );
	} );

	test( 'previous and next keep an active filter; a single page has no pager', async ( { page, site } ) => {
		const path = await site.page( 'et-pager', '[et_veranstalter vid="all" region="407" itemsperpage="2"]' );
		await visit( page, `${ path }?et_month=12.26` );
		const nav = page.locator( '.et_veranstalter nav' );
		await nav.getByRole( 'link', { name: 'Next' } ).click();
		await expect( page ).toHaveURL( /et_month=12\.26.*et_page=2/ );
		await expect( page.locator( COUNT ) ).toHaveText( '4 events' );
		await expect( nav.getByRole( 'link', { name: 'Previous' } ) ).toHaveAttribute( 'href', /\?et_month=12\.26#et_calendar$/ );
		await visit( page, `${ path }?et_q=Offener` );
		await expect( nav ).toHaveCount( 0 );
	} );
} );

// Organiser, city and contact person (issue #230).
test.describe( 'optional fields of an entry', () => {
	const FIELDS = '.et_content_user, .et_city, .et_personname';

	test( 'auto leaves organiser and city out if they are the same on the whole page', async ( { page } ) => {
		await visit( page, '/et-all/' );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 5 );
		await expect( page.locator( '.et_teaser .et_content_row' ) ).toHaveCount( 5 );
		await expect( page.locator( '.et_sidebar .et_content_row' ) ).toHaveCount( 3 );
		await expect( page.locator( FIELDS ) ).toHaveCount( 0 );
	} );

	test( 'auto shows them on every entry if there are two organisers or cities', async ( { page, site } ) => {
		await site.config( { organisers: true } );
		await visit( page, '/et-all/' );
		for ( const [ list, count ] of [ [ '.et_veranstalter', 5 ], [ '.et_teaser', 5 ], [ '.et_sidebar', 3 ] ] ) {
			await expect( page.locator( `${ list } .et_content_user` ) ).toHaveCount( count );
			await expect( page.locator( `${ list } .et_city` ) ).toHaveCount( count );
			await expect( page.locator( `${ list } .et_city` ).first() ).toBeVisible();
			await expect( page.locator( `${ list } .et_content_user` ).nth( 1 ) ).toHaveText( 'Dekanat Nebenstadt' );
			await expect( page.locator( `${ list } .et_placeline` ).nth( 1 ) ).toHaveText( /^\s*Nebenstadt:\s+Friedenskirche\s*$/ );
		}
		await expect( page.locator( '.et_personname' ) ).toHaveCount( 0 );
	} );

	test( 'show and hide override auto, and nothing of it reaches the calendar', async ( { page, site } ) => {
		await site.config( { organisers: true } );
		await visit( page, await site.page( 'et-show', `[et_teaser ${ SCOPE } show_organiser="hide" show_city="hide" show_person="show"]` ) );
		await expect( page.locator( '.et_teaser .et_content_user, .et_teaser .et_city' ) ).toHaveCount( 0 );
		await expect( page.locator( '.et_teaser .et_personname' ) ).toHaveText( 'Erika Beispiel' );

		await site.config( { organisers: false } );
		await visit( page, await site.page( 'et-show-all', `[et_veranstalter ${ SCOPE } show_organiser="show" show_city="show"]` ) );
		await expect( page.locator( '.et_veranstalter .et_content_user' ) ).toHaveCount( 5 );
		await expect( page.locator( '.et_veranstalter .et_city' ).first() ).toBeVisible();
		for ( const request of await site.requests( page, {} ) ) {
			expect( Object.keys( request.query ).filter( ( key ) => key.startsWith( 'show_' ) ) ).toEqual( [] );
		}
	} );
} );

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

	test( 'shows date, time, month bars and place in the notation of the calendar', async ( { page } ) => {
		await visit( page, LIST );
		const rows = page.locator( '.et_veranstalter .et_content_row' );
		await expect( rows.nth( 0 ).locator( '.et_tag' ) ).toHaveText( 'Do, 12.11.' );
		await expect( rows.nth( 0 ).locator( '.et_uhrzeit' ) ).toHaveText( '14:30-16:30 Uhr' );
		await expect( rows.nth( 0 ).locator( '.et_placeline' ) ).toHaveText( 'Gemeindehaus Musterstadt' );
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
		await expect( row.locator( '.et_description br' ) ).toHaveCount( 1 ); // Only the line break of the text.
		await expect( row.locator( '.et_description' ) ).toContainText( 'Zweite <b>Zeile</b>' );
		await expect( row.locator( '.et_description b' ) ).toHaveCount( 0 );
	} );

	test( 'one line per field, without blank lines and without anything for empty fields', async ( { page, site } ) => {
		await visit( page, LIST );
		const list = page.locator( '.et_veranstalter' );
		await expect( list.locator( '.et_content_title br' ) ).toHaveCount( 1 ); // Only the line break inside one description.

		// Subtitle and description follow each other with the small CSS margin only (6 px since #276).
		const row = list.locator( '.et_content_row' ).nth( 2 );
		const subtitle = await row.locator( '.et_content_subtitle' ).boundingBox();
		const description = await row.locator( '.et_description' ).boundingBox();
		const gap = description.y - ( subtitle.y + subtitle.height );
		expect( gap ).toBeGreaterThanOrEqual( 0 );
		expect( gap ).toBeLessThan( 8 );

		// Event 1007 has neither description nor place.
		await visit( page, `${ await site.page( 'et-show-organiser', `[et_veranstalter ${ SCOPE } show_organiser="show"]` ) }?et_page=2` );
		const bare = list.locator( '.et_content_row' ).filter( { hasText: 'Taizé-Andacht' } );
		await expect( bare.locator( '.et_description, .et_placeline, .et_city, .et_placename, br:not(.et_content_date br)' ) ).toHaveCount( 0 );
		const title = await bare.locator( '.et_link_title' ).boundingBox();
		const organiser = await bare.locator( '.et_content_user' ).boundingBox();
		expect( organiser.y - ( title.y + title.height ) ).toBeLessThan( 5 );
	} );

	test( 'site CSS can still hide single fields', async ( { page, site } ) => {
		await visit( page, await site.page( 'et-show', `[et_veranstalter ${ SCOPE } show_organiser="show" show_city="show" show_person="show"]` ) );
		const fields = page.locator( '.et_veranstalter' ).locator( '.et_content_subtitle, .et_description, .et_placeline, .et_personname, .et_content_user' );
		expect( await fields.filter( { visible: true } ).count() ).toBeGreaterThan( 0 );
		await expect( page.locator( '.et_veranstalter .et_city' ).first() ).toBeVisible();
		await page.addStyleTag( { content: '.et_veranstalter .et_city { display: none; }' } );
		await expect( page.locator( '.et_veranstalter .et_city' ).filter( { visible: true } ) ).toHaveCount( 0 );
		await expect( page.locator( '.et_veranstalter .et_placename' ).first() ).toBeVisible();
		await page.addStyleTag( { content: '.et_content_subtitle, .et_description, .et_placeline, .et_personname, .et_content_user { display: none; }' } );
		await expect( fields.filter( { visible: true } ) ).toHaveCount( 0 );
	} );

	test( 'every event is a real link to the detail view on the same page, as in 3.x', async ( { page, site } ) => {
		await visit( page, LIST );
		const links = page.locator( '.et_veranstalter a.et_link_title' );
		await expect( links ).toHaveCount( 5 );
		await expect( links.first() ).toHaveAttribute( 'href', /\/et-veranstalter\/\?etID=1001#et_calendar$/ );

		await links.first().click();
		await expect( page ).toHaveURL( /[?&]etID=1001(&|#|$)/ );
		// The detail view is still the remote output (3.7.0), in both modes.
		await expect( page.locator( '#et_detail_title' ) ).toBeVisible();
		expect( await site.requests( page, { module: 'detail-php' } ) ).toHaveLength( 1 );
	} );

	test( 'numbered paging with plain links', async ( { page, site } ) => {
		await visit( page, LIST );
		const pager = page.locator( '.et_veranstalter nav.et_pager_container' );
		await expect( pager ).toHaveCount( 1 );
		await expect( pager.first().locator( '.current' ) ).toHaveText( '1' );

		await pager.first().getByRole( 'link', { name: '2', exact: true } ).click();
		await expect( page ).toHaveURL( /[?&]et_page=2(&|#|$)/ );
		await expect( page.locator( '.et_veranstalter .et_link_title' ) ).toHaveText( [ 'Seniorennachmittag', 'Taizé-Andacht', 'Gottesdienst zum 2. Advent' ] );
		await expect( page.locator( '.et_veranstalter .et_content_date .et_sunday' ) ).toHaveText( [ '2. Advent' ] );
		await expect( pager.first().locator( '.current' ) ).toHaveText( '2' );
		const requests = await site.requests( page, { module: 'json', pageID: '2' } );
		expect( requests.length ).toBeGreaterThan( 0 );
	} );

	test( 'a search term from the URL is sent and kept in the links', async ( { page, site } ) => {
		await visit( page, `${ LIST }?et_q=Chor` );
		const requests = await site.requests( page, { module: 'json', q: 'Chor' } );
		expect( requests.length ).toBeGreaterThan( 0 );
		await expect( page.locator( '.et_veranstalter a.et_link_title' ).first() ).toHaveAttribute( 'href', /[?&]et_q=Chor/ );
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

	test( 'a plain left click opens the event in a popup dialog, the link stays for a new window', async ( { page } ) => {
		await visit( page, '/et-teaser/' );
		const link = page.locator( '.et_teaser a.et_link_title' ).first();
		await expect( link ).toHaveAttribute( 'data-et-popup', /\/minical\/detail\?et_v=[^&]+&ID=1001&sig=[0-9a-f]{16}$/ );
		// With the script the hint "(opens in a new window)" is hidden: the link opens the dialog.
		await expect( link.locator( '.et_newwindow' ) ).toBeHidden();

		await link.click();
		const dialog = page.locator( 'dialog.et_popup' );
		await expect( dialog ).toBeVisible();
		await expect( dialog.locator( 'h2' ) ).toHaveText( /Offener Kreis/ );
		await expect( dialog.locator( '.et_popup_external' ) ).toHaveAttribute( 'href', /\/veranstaltung_im_detail1001\.html$/ );
		await expect( dialog.locator( '.et_popup_close' ) ).toBeFocused();
		const frame = page.frameLocator( 'dialog.et_popup iframe' );
		await expect( frame.locator( 'body' ) ).not.toBeEmpty();
		// The place has no street: the host sends ",  Musterstadt", the popup shows no stray comma (#243).
		await expect( frame.locator( '[data-cy="place_name"] + p' ) ).toHaveText( 'Musterstadt' );
		expect( page.url() ).toMatch( /\/et-teaser\/$/ );

		await page.keyboard.press( 'Escape' );
		await expect( dialog ).toBeHidden();
		await expect( link ).toBeFocused();
	} );

	test( 'the links of the popup have decorative icons in the colour of the text (#244)', async ( { page } ) => {
		await visit( page, '/et-teaser/' );
		await page.locator( '.et_teaser a.et_link_title' ).first().click();
		const external = page.locator( 'dialog.et_popup .et_popup_external' );
		const frame = page.frameLocator( 'dialog.et_popup iframe' );
		const copy = page.locator( 'dialog.et_popup .et_popup_copy' );
		const ical = frame.locator( '#etfunc_ical' );
		const email = frame.locator( '#etfunc_email' );
		const before = { pseudo: 'before' };

		await page.setViewportSize( { width: 320, height: 568 } );
		for ( const link of [ external, copy, ical, email ] ) {
			await expect( link ).toBeVisible();
			await expect( link ).toHaveCSS( 'mask-image', /^url\("data:image\/svg\+xml,/, before );
			// Icon and text stay side by side, the text wraps next to the icon.
			await expect( link ).toHaveCSS( 'display', /^(inline-)?flex$/ );
			await expect( link ).toHaveCSS( 'flex-wrap', 'nowrap' );
			const color = await link.evaluate( ( element ) => window.getComputedStyle( element ).color );
			await expect( link ).toHaveCSS( 'background-color', color, before );
		}
		// The icons do not change the names of the links.
		await expect( ical ).toHaveAccessibleName( 'in eigenen Kalender übernehmen (iCal-Export)' );
		await expect( email ).toHaveAccessibleName( 'per E-Mail einladen' );
		await expect( external ).toHaveAccessibleName( ( await external.textContent() ).trim() );
		await expect( frame.locator( '#etfunc_copy' ) ).toBeHidden();
		await expect( frame.locator( '#etfunc_print' ) ).toBeHidden();

		// Forced colours (high contrast): the icon has the forced colour of the link, not of the background.
		await page.emulateMedia( { forcedColors: 'active' } );
		for ( const link of [ external, copy, ical, email ] ) {
			await expect( link ).toHaveCSS( 'forced-color-adjust', 'none', before );
			const color = await link.evaluate( ( element ) => window.getComputedStyle( element ).color );
			await expect( link ).toHaveCSS( 'background-color', color, before );
		}
	} );

	// The address bar of a phone cannot be emulated: the rule for it (100dvh) needs a check on a real device (#241).
	test( 'the popup bar shows title, link and close button on narrow screens', async ( { page } ) => {
		await visit( page, '/et-teaser/' );
		await page.locator( '.et_teaser a.et_link_title' ).first().click();
		const dialog = page.locator( 'dialog.et_popup' );
		await expect( dialog ).toBeVisible();
		await dialog.evaluate( ( element ) => {
			element.querySelector( '.et_popup_title' ).textContent = 'Stammtisch der Glaubenden und Zweifelnden im Kirchengemeindeverwaltungsverbandsgebäude';
			element.querySelector( '.et_popup_external' ).textContent = 'In neuem Fenster öffnen';
			element.querySelector( '.et_popup_copy' ).textContent = 'Link kopieren';
			element.querySelector( '.et_popup_status' ).textContent = 'Der Link konnte nicht kopiert werden.';
		} );

		for ( const [ width, height ] of [ [ 320, 568 ], [ 360, 640 ], [ 412, 780 ], [ 453, 800 ], [ 480, 800 ], [ 780, 360 ], [ 1280, 720 ] ] ) {
			await page.setViewportSize( { width, height } );
			const box = await dialog.evaluate( ( element ) => {
				const rect = ( selector ) => {
					const { top, right, bottom, left } = ( selector ? element.querySelector( selector ) : element ).getBoundingClientRect();
					return { top, right, bottom, left };
				};
				const title = element.querySelector( '.et_popup_title' );
				return {
					dialog: rect(),
					bar: rect( '.et_popup_bar' ),
					title: rect( '.et_popup_title' ),
					link: rect( '.et_popup_external' ),
					copy: rect( '.et_popup_copy' ),
					status: rect( '.et_popup_status' ),
					close: rect( '.et_popup_close' ),
					titleOverflow: title.scrollWidth - title.clientWidth,
				};
			} );
			const at = `at ${ width } x ${ height }`;
			// The whole popup is visible, with a margin at the top and bottom.
			expect( box.dialog.top, at ).toBeGreaterThan( 8 );
			expect( box.dialog.bottom, at ).toBeLessThan( height - 8 );
			// The close button is at the top right and large enough.
			expect( box.bar.right - box.close.right, at ).toBeLessThan( 10 );
			expect( box.close.top - box.bar.top, at ).toBeLessThan( 10 );
			expect( box.close.right - box.close.left, at ).toBeGreaterThanOrEqual( 44 );
			expect( box.close.bottom - box.close.top, at ).toBeGreaterThanOrEqual( 44 );
			expect( box.link.bottom - box.link.top, at ).toBeGreaterThanOrEqual( 24 );
			expect( box.copy.bottom - box.copy.top, at ).toBeGreaterThanOrEqual( 24 );
			// On a wide screen title and link share one row, as before.
			if ( width >= 1280 ) {
				expect( box.link.top, at ).toBeLessThan( box.title.bottom );
				expect( box.link.left, at ).toBeGreaterThanOrEqual( box.title.right );
			}
			// Title and link are inside the bar and do not run into the button.
			expect( box.titleOverflow, at ).toBeLessThanOrEqual( 0 );
			for ( const part of [ box.title, box.link, box.copy, box.status ] ) {
				expect( part.top, at ).toBeGreaterThanOrEqual( box.bar.top );
				expect( part.bottom, at ).toBeLessThanOrEqual( box.bar.bottom );
				expect( part.right, at ).toBeLessThanOrEqual( box.close.left );
			}
		}
	} );

	test( 'copy link: the address of the event page, with a confirmation, also without the clipboard API (#245)', async ( { page, context, baseURL } ) => {
		await context.grantPermissions( [ 'clipboard-read', 'clipboard-write' ], { origin: new URL( baseURL ).origin } );
		await visit( page, '/et-teaser/' );
		const dialog = page.locator( 'dialog.et_popup' );
		const copy = dialog.getByRole( 'button', { name: 'Copy link' } );
		const status = dialog.locator( '.et_popup_status' );
		const clipboard = () => page.evaluate( () => navigator.clipboard.readText() );
		await page.locator( '.et_teaser a.et_link_title' ).first().click();
		await expect( status ).toHaveText( '' );
		await copy.focus();
		await page.keyboard.press( 'Enter' );
		await expect( status ).toHaveText( 'Link copied' );
		// Looks like the link next to it, also with the button colours of the theme and with focus.
		await expect( copy ).toHaveCSS( 'background-color', 'rgba(0, 0, 0, 0)' );
		await expect( copy ).toHaveCSS( 'color', 'rgb(89, 89, 89)' );
		expect( await clipboard() ).toMatch( /^https:\/\/.+\/veranstaltung_im_detail1001\.html$/ );
		await page.keyboard.press( 'Escape' );

		// The API refuses, the old command copies. The focus stays on the button; the old message is gone.
		await page.evaluate( () => {
			navigator.clipboard.writeText = () => Promise.reject( new Error( 'refused' ) );
		} );
		await page.locator( '.et_teaser a.et_link_title' ).nth( 1 ).click();
		await expect( status ).toHaveText( '' );
		await copy.click();
		await expect( status ).toHaveText( 'Link copied' );
		await expect( copy ).toBeFocused();
		expect( await clipboard() ).toMatch( /\/veranstaltung_im_detail1002\.html$/ );

		// HTTP page: there is no API at all.
		await page.evaluate( () => {
			window.etClipboard = navigator.clipboard;
			Object.defineProperty( navigator, 'clipboard', { value: undefined, configurable: true } );
		} );
		await page.keyboard.press( 'Escape' );
		await page.locator( '.et_teaser a.et_link_title' ).first().click();
		await copy.click();
		await expect( status ).toHaveText( 'Link copied' );
		expect( await page.evaluate( () => window.etClipboard.readText() ) ).toMatch( /\/veranstaltung_im_detail1001\.html$/ );

		// Refused completely: the visitor is told.
		await page.evaluate( () => {
			document.execCommand = () => false;
		} );
		await copy.click();
		await expect( status ).toHaveText( 'The link could not be copied.' );
	} );

	test( 'copy link: no button if the browser cannot copy (#245)', async ( { page } ) => {
		await page.addInitScript( () => {
			Object.defineProperty( navigator, 'clipboard', { value: undefined } );
			document.queryCommandSupported = () => false;
		} );
		await visit( page, '/et-teaser/' );
		await page.locator( '.et_teaser a.et_link_title' ).first().click();
		await expect( page.locator( 'dialog.et_popup' ) ).toBeVisible();
		await expect( page.locator( 'dialog.et_popup .et_popup_copy' ) ).toHaveCount( 0 );
	} );

	test( 'the popup never loads an address from the markup (post content can carry any data-* value)', async ( { page } ) => {
		await visit( page, '/et-teaser/' );
		const sig = ( await page.locator( '.et_teaser a.et_link_title' ).first().getAttribute( 'data-et-popup' ) ).match( /sig=([0-9a-f]{16})/ )[ 1 ];
		await page.evaluate( ( signature ) => {
			const add = ( id, href, popup ) => {
				const link = document.createElement( 'a' );
				link.id = id;
				link.href = href;
				link.textContent = id;
				link.setAttribute( 'data-et-popup', popup );
				document.querySelector( '.et_teaser' ).prepend( link );
			};
			add( 'et-hostile-js', 'https://example.org/', 'javascript:alert(1)' );
			add( 'et-hostile-smuggled', 'https://example.org/', 'javascript:alert(1)//?ID=1001&sig=' + signature );
		}, sig );

		// Without a numeric ID and a signature the click is left alone: no dialog.
		await page.locator( '#et-hostile-js' ).evaluate( ( link ) => link.addEventListener( 'click', ( event ) => event.preventDefault() ) );
		await page.locator( '#et-hostile-js' ).click();
		await expect( page.locator( 'dialog.et_popup[open]' ) ).toHaveCount( 0 );

		// ID and signature are taken, the address is always the plugin's own route.
		await page.locator( '#et-hostile-smuggled' ).click();
		const src = await page.locator( 'dialog.et_popup iframe' ).getAttribute( 'src' );
		expect( new URL( src ).origin ).toBe( new URL( page.url() ).origin );
		expect( src ).toMatch( /minical\/detail/ );
		expect( src ).not.toContain( 'javascript' );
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
		expect( page.externalRequests.filter( ( href ) => ! isAvatar( href ) ) ).toEqual( [] );
	} );

	test( 'the bundled stylesheet of 3.x is loaded, unless the site has its own', async ( { page, site } ) => {
		await visit( page, LIST );
		await expect( page.locator( 'link[href*="/assets/styles/publicintegration.css"]' ) ).toHaveCount( 1 );

		await site.reset( { options: { evangtermine_mode: 'json', css: 'https://example.test/own.css' } } );
		await visit( page, LIST );
		await expect( page.locator( 'link[href*="publicintegration.css"]' ) ).toHaveCount( 0 );
		await expect( page.locator( 'link[href="https://example.test/own.css"]' ) ).toHaveCount( 1 );
	} );
} );

test.describe( 'visitor filters (#117)', () => {
	test( 'the form has the default filters with labels, in a native details element', async ( { page } ) => {
		await visit( page, LIST );
		const form = page.locator( 'details.et_filter_toggle form.et_filter_form' );
		await expect( form ).toHaveAttribute( 'method', 'get' );
		for ( const [ label, name ] of [ [ 'Month', 'et_month' ], [ 'Search', 'et_q' ], [ 'Category', 'et_type' ], [ 'Target group', 'et_people' ] ] ) {
			await expect( form.getByLabel( label ) ).toHaveAttribute( 'name', name );
		}
		await expect( form.getByLabel( 'Highlights' ) ).toHaveAttribute( 'name', 'et_highlight' );
		// Filters that are off by default are not in the form.
		await expect( form.locator( '[name="et_place"], [name="et_bf[]"], [name="et_zip"]' ) ).toHaveCount( 0 );
		await expect( form.getByRole( 'option', { name: 'Konzerte / Theater / Musik' } ) ).toHaveCount( 1 );
		await expect( form.getByRole( 'option', { name: 'Dezember 2026' } ) ).toHaveCount( 1 );
	} );

	test( 'submitting the form filters the list and gives a shareable URL', async ( { page, site } ) => {
		await visit( page, LIST );
		const form = page.locator( 'form.et_filter_form' );
		await form.getByLabel( 'Category' ).selectOption( '4' );
		await form.getByRole( 'button', { name: 'Show events' } ).click();
		await expect( page ).toHaveURL( /[?&]et_type=4(&|$)/ );
		await expect( page.locator( '.et_veranstalter .et_link_title' ) ).toHaveText( [ 'Orgelkonzert <script>window.etInjected=1</script>' ] );
		await expect( form.getByLabel( 'Category' ) ).toHaveValue( '4' );
		await expect( page.locator( '.et_veranstalter nav.et_pager_container' ) ).toHaveCount( 0 );
		const requests = await site.requests( page, { module: 'json', eventtype: '4' } );
		expect( requests.length ).toBeGreaterThan( 0 );
		// Reset goes back to the plain page.
		await page.getByRole( 'link', { name: 'Reset filters' } ).click();
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 5 );
	} );

	test( 'month and highlight filters send the remote parameters of the calendar', async ( { page, site } ) => {
		await visit( page, `${ LIST }?et_month=12.26` );
		await expect( page.locator( '.et_veranstalter .et_link_title' ) ).toHaveText( [ 'Eltern-Kind-Gruppe', 'Seniorennachmittag', 'Taizé-Andacht', 'Gottesdienst zum 2. Advent' ] );
		await expect( page.locator( '.et_veranstalter .monthbar' ) ).toHaveText( [ 'Dezember 2026' ] );
		expect( ( await site.requests( page, { module: 'json', d: '0', month: '12.26' } ) ).length ).toBeGreaterThan( 0 );

		// Regional highlights are filtered by the calendar.
		await visit( page, `${ LIST }?et_highlight=high` );
		await expect( page.locator( '.et_veranstalter .et_link_title' ) ).toHaveText( [ 'Freizeit am Meer' ] );
		expect( ( await site.requests( page, { module: 'json', highlight: 'high' } ) ).length ).toBeGreaterThan( 0 );
	} );

	test( 'organizer highlights include the regional ones and are cut from the whole list (the calendar ignores rhigh)', async ( { page, site } ) => {
		await visit( page, `${ LIST }?et_highlight=rhigh` );
		await expect( page.locator( '.et_veranstalter .et_link_title' ) ).toHaveText( [ 'Freizeit am Meer', 'Seniorennachmittag' ] );
		await expect( page.locator( 'form.et_filter_form' ).getByLabel( 'Highlights' ) ).toHaveValue( 'rhigh' );
		await expect( page.locator( '.et_veranstalter nav.et_pager_container' ) ).toHaveCount( 0 );
		expect( ( await site.requests( page, { module: 'json', highlight: 'all', itemsPerPage: '3000' } ) ).length ).toBeGreaterThan( 0 );
		// The old checkbox value is not a valid choice any more.
		await visit( page, `${ LIST }?et_highlight=1` );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 5 );
	} );

	test( 'the paging keeps the filters in its links and uses numbered pages', async ( { page } ) => {
		await visit( page, `${ LIST }?et_people=30&et_month=12.26` );
		const link = page.locator( '.et_veranstalter a.et_link_title' ).first();
		await expect( link ).toHaveAttribute( 'href', /et_month=12\.26/ );
		await expect( link ).toHaveAttribute( 'href', /et_people=30/ );
	} );

	test( 'visitors cannot change the scope or the pre-filters', async ( { page, site } ) => {
		await visit( page, `${ LIST }?vid=9999&region=101&kk=3&own=own&dest=intern&auswahl=eb&itemsPerPage=3000&aid=1&ipm=7&cha=2&tags=x&past=3&unknown=1` );
		const requests = await site.requests( page, { module: 'json' } );
		const request = requests.find( ( entry ) => '5' === entry.query.itemsPerPage );
		expect( request.query ).toMatchObject( { vid: 'all', region: '407', highlight: 'all', itemsPerPage: '5' } );
		for ( const key of [ 'kk', 'own', 'auswahl', 'aid', 'eventtype', 'tags', 'past', 'unknown' ] ) {
			expect( Object.keys( request.query ) ).not.toContain( key );
		}
		// These have defaults of the plugin; the values of the request never arrive.
		expect( [ request.query.dest, request.query.ipm, request.query.cha ] ).not.toContain( 'intern' );
		expect( [ request.query.ipm, request.query.cha ] ).not.toContain( '7' );
		expect( request.query.cha ).not.toBe( '2' );
	} );

	test( 'invalid values of a filter are dropped, not passed on or reflected', async ( { page, site } ) => {
		await visit( page, `${ LIST }?et_month=1%26vid%3D5&et_type=4%20OR%201&et_people=abc&et_past=9&et_start=2026-02-31&et_zip=1%272&et_q=%3Cscript%3Ewindow.etInjected=1%3C/script%3E` );
		expect( await page.evaluate( () => window.etInjected ) ).toBeUndefined();
		const requests = await site.requests( page, { module: 'json' } );
		const request = requests.find( ( entry ) => '5' === entry.query.itemsPerPage );
		for ( const key of [ 'month', 'd', 'eventtype', 'past', 'start', 'zip' ] ) {
			expect( Object.keys( request.query ) ).not.toContain( key );
		}
		// The default of the plugin for the target group is "all" (0); "abc" is never sent.
		expect( [ undefined, '0' ] ).toContain( request.query.people );
		expect( request.query.vid ).toBe( 'all' );
		// sanitize_text_field() removes the whole script element; nothing is searched for.
		await expect( page.locator( 'input[name="et_q"]' ) ).toHaveValue( '' );
		expect( Object.keys( request.query ) ).not.toContain( 'q' );
	} );

	test( 'a filter that the shortcode does not enable is ignored', async ( { page, site } ) => {
		await visit( page, '/et-filters-q/?et_type=4&et_q=Chor' );
		await expect( page.locator( 'form.et_filter_form select, form.et_filter_form input[type="checkbox"]' ) ).toHaveCount( 0 );
		const requests = await site.requests( page, { module: 'json', q: 'Chor' } );
		expect( requests.length ).toBeGreaterThan( 0 );
		expect( requests.every( ( entry ) => undefined === entry.query.eventtype ) ).toBe( true );
	} );

	test( 'filters= sets the order, unknown names are ignored (#234)', async ( { page, site } ) => {
		const path = await site.page( 'et-filters-order', '[et_veranstalter vid="all" region="407" itemsperpage="5" filters="highlight,bogus,q,type,month"]' );
		await visit( page, path );
		const names = await page.locator( 'form.et_filter_form' ).locator( 'select, input[type="search"]' ).evaluateAll( ( fields ) => fields.map( ( field ) => field.name ) );
		expect( names ).toEqual( [ 'et_highlight', 'et_q', 'et_type', 'et_month' ] );
	} );

	test( 'fields without a choice are hidden, a filter in use keeps its field, no field means no form (#234)', async ( { page, site } ) => {
		await site.config( { plain: true } );
		const form = page.locator( 'form.et_filter_form' );
		await visit( page, LIST );
		await expect( form.locator( '[name="et_month"], [name="et_q"]' ) ).toHaveCount( 2 );
		await expect( form.locator( '[name="et_type"], [name="et_people"], [name="et_highlight"], [name="et_organiser"]' ) ).toHaveCount( 0 );
		await visit( page, `${ LIST }?et_type=4` );
		await expect( form.getByLabel( 'Category' ) ).toHaveValue( '4' );
		const path = await site.page( 'et-filters-empty', '[et_veranstalter vid="all" region="407" itemsperpage="5" filters="type,people"]' );
		await visit( page, path );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 5 );
		await expect( form ).toHaveCount( 0 );
	} );

	test( 'organiser field: with two organisers, narrows the list, never leaves the scope (#234)', async ( { page, site } ) => {
		const form = page.locator( 'form.et_filter_form' );
		// The default data has one organiser: no field, see the test of the hidden fields.
		await site.config( { organisers: true } );
		await visit( page, LIST );
		await expect( form.getByLabel( 'Organizer', { exact: true } ).locator( 'option' ) ).toHaveText( [ 'All organizers', 'Dekanat Nebenstadt', 'Evang.-Luth. Kirchengemeinde Musterstadt' ] );
		await form.getByLabel( 'Organizer', { exact: true } ).selectOption( '988' );
		await form.getByRole( 'button', { name: 'Show events' } ).click();
		await expect( page ).toHaveURL( /[?&]et_organiser=988(&|#|$)/ );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 1 );
		await expect( form.getByLabel( 'Organizer', { exact: true } ) ).toHaveValue( '988' );
		// The region of the shortcode stays.
		expect( ( await site.requests( page, { module: 'json', vid: '988', region: '407' } ) ).length ).toBeGreaterThan( 0 );
		// An organiser outside the scope is dropped before a request is made.
		await visit( page, `${ LIST }?et_organiser=1474` );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 5 );
		expect( await site.requests( page, { vid: '1474' } ) ).toHaveLength( 0 );
	} );

	test( 'filters="none" has no form', async ( { page } ) => {
		await visit( page, '/et-filters-none/?et_q=Chor' );
		await expect( page.locator( 'form.et_filter_form' ) ).toHaveCount( 0 );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 5 );
	} );

	test( 'optional filters: accessibility, language, ZIP, date range, today, past events', async ( { page, site } ) => {
		await visit( page, '/et-filters-all/?et_bf[]=p1&et_bf[]=v3&et_lang=eng&et_zip=80331&et_start=2026-11-01&et_end=2026-11-30&et_today=1&et_past=2' );
		const form = page.locator( 'form.et_filter_form' );
		await expect( form.getByLabel( 'Wheelchair accessible venue' ) ).toBeChecked();
		await expect( form.getByLabel( 'Easy language' ) ).toBeChecked();
		await expect( form.getByLabel( 'Language', { exact: true } ) ).toHaveValue( 'eng' );
		await expect( form.getByLabel( 'ZIP code' ) ).toHaveValue( '80331' );
		await expect( form.getByLabel( 'From' ) ).toHaveValue( '2026-11-01' );
		await expect( form.getByLabel( 'Today only' ) ).toBeChecked();
		const requests = await site.requests( page, { module: 'json', bf: 'p1,v3', lang: 'eng', zip: '80331', start: '2026-11-01', end: '2026-11-30', today: 'true', past: '2' } );
		expect( requests.length ).toBeGreaterThan( 0 );
	} );

	test( 'place filter: options come from the scope list, the choice is sent as `place`', async ( { page, site } ) => {
		await visit( page, '/et-filters-more/?et_place=502' );
		const place = page.locator( 'form.et_filter_form' ).getByLabel( 'Place', { exact: true } );
		await expect( place ).toHaveValue( '502' );
		await expect( place.locator( 'option' ) ).toHaveText( [ 'All places', 'Friedenskirche, Musterstadt', 'Gemeindehaus Musterstadt, Musterstadt' ] );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 1 );
		expect( ( await site.requests( page, { module: 'json', place: '502' } ) ).length ).toBeGreaterThan( 0 );
	} );

	test( 'continuing education and channel filters are fixed lists and the channels of the organiser', async ( { page, site } ) => {
		await visit( page, '/et-filters-more/?et_prof=120&et_topic=5&et_ctype=40&et_channel=9' );
		const form = page.locator( 'form.et_filter_form' );
		await expect( form.getByLabel( 'Profession', { exact: true } ) ).toHaveValue( '120' );
		await expect( form.getByLabel( 'Topic', { exact: true } ) ).toHaveValue( '5' );
		await expect( form.getByLabel( 'Form', { exact: true } ) ).toHaveValue( '40' );
		await expect( form.getByLabel( 'Channel', { exact: true } ).locator( 'option' ) ).toHaveText( [ 'All channels', 'Gemeindebrief', 'Jugendarbeit' ] );
		await expect( form.getByLabel( 'Channel', { exact: true } ) ).toHaveValue( '9' );
		expect( ( await site.requests( page, { module: 'json', prof: '120', topic: '5', ctype: '40', cha: '9' } ) ).length ).toBeGreaterThan( 0 );
		// Values outside the fixed list are dropped, not passed on.
		await visit( page, '/et-filters-more/?et_prof=7&et_channel=abc' );
		await expect( page.locator( 'form.et_filter_form' ).getByLabel( 'Profession', { exact: true } ) ).toHaveValue( '' );
		const requests = await site.requests( page, { module: 'json' } );
		expect( requests.filter( ( entry ) => '7' === entry.query.prof || 'abc' === entry.query.cha ) ).toHaveLength( 0 );
	} );

	test( 'the old 3.x parameters get a 301 to the new names, the scope parameters are dropped', async ( { page } ) => {
		const response = await page.request.get( `${ LIST }?date=12.26&eventtype=4&people=30&highlight=high&q=Chor&pageID=2&vid=9999&region=101`, { maxRedirects: 0 } );
		expect( response.status() ).toBe( 301 );
		const target = new URL( response.headers().location );
		expect( Object.fromEntries( target.searchParams ) ).toEqual( { et_month: '12.26', et_type: '4', et_people: '30', et_highlight: 'high', et_q: 'Chor', et_page: '2' } );
	} );

	test( 'a page with an active filter is noindex, follow; plain paging stays indexable', async ( { page } ) => {
		await visit( page, `${ LIST }?et_q=Chor` );
		await expect( page.locator( 'meta[name="robots"]' ) ).toHaveAttribute( 'content', /noindex/ );
		await expect( page.locator( 'meta[name="robots"]' ) ).toHaveAttribute( 'content', /follow/ );
		await visit( page, `${ LIST }?et_page=2` );
		await expect( page.locator( 'meta[name="robots"][content*="noindex"]' ) ).toHaveCount( 0 );
	} );

	test( 'the compatibility mode keeps the remote filter form and the 3.x parameters', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'compat' } } );
		await visit( page, `${ LIST }?pageID=2` );
		expect( ( await site.requests( page, { module: 'veranstaltungen-php', pageID: '2' } ) ).length ).toBeGreaterThan( 0 );
		await expect( page.locator( 'form.et_filter_form' ) ).toHaveCount( 0 );
	} );
} );
