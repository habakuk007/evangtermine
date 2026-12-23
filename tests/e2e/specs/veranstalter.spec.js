// et_veranstalter: list, pagination, search, filters, reset and detail view.
//
// The tests check only what a visitor sees and what the plugin asks the calendar host. They run two times:
// without a PHP session (WordPress does not start one) and with an active PHP session (another plugin may start one).
const { test, expect, visit } = require( '../helpers' );

const PAGE = '/et-veranstalter/';

/** The last request for the event list that the plugin sent to the calendar host. */
async function lastListRequest( site, page ) {
	const requests = await site.requests( page, { module: 'veranstaltungen-php' } );
	expect( requests.length ).toBeGreaterThan( 0 );
	return requests[ requests.length - 1 ];
}

for ( const session of [ false, true ] ) {
	test.describe( `et_veranstalter ${ session ? 'with' : 'without' } a PHP session`, () => {
		test.use( { setup: { session } } );

		test( 'the PHP session is ' + ( session ? 'active' : 'not active' ), async ( { site } ) => {
			expect( ( await site.info() ).session ).toBe( session );
		} );

		test( 'pagination: page 2 and back', async ( { page, site } ) => {
			await visit( page, PAGE );
			const list = page.locator( '.et_veranstalter' );
			await expect( list.locator( '.et_link_title' ).first() ).toHaveText( 'Offener Kreis' );

			await list.locator( 'a[title="page 2"]' ).first().click();
			await expect( list.locator( '.et_link_title' ).first() ).toHaveText( 'Seniorennachmittag' );
			await expect( list.locator( '.et_content_row' ) ).toHaveCount( 3 );
			expect( new URL( page.url() ).pathname ).toBe( PAGE );
			expect( ( await lastListRequest( site, page ) ).query ).toMatchObject( { pageID: '2', vid: 'all', region: '407', itemsPerPage: '5' } );

			await list.locator( 'a[title="page 1"]' ).first().click();
			await expect( list.locator( '.et_link_title' ).first() ).toHaveText( 'Offener Kreis' );
			expect( ( await lastListRequest( site, page ) ).query.pageID ).toBe( '1' );
		} );

		test( 'search sends the term to the calendar host', async ( { page, site } ) => {
			await visit( page, PAGE );
			const list = page.locator( '.et_veranstalter' );

			await list.locator( '#et_q' ).fill( 'Offener Kreis' );
			await list.locator( '#Suche' ).click();

			await expect( list.locator( '.et_link_title' ).nth( 1 ) ).toHaveText( 'Offener Familientreff' );
			await expect( list.locator( '#et_totalItems' ) ).toHaveText( '7' );
			const request = await lastListRequest( site, page );
			expect( request.query.q ).toBe( 'Offener Kreis' );
			// Spaces are sent as "+", the way the calendar host expects it.
			expect( request.url ).toContain( 'q=Offener+Kreis' );
		} );

		test( 'search without a result', async ( { page } ) => {
			await visit( page, `${ PAGE }?et_q=nichts&action=search` );
			await expect( page.locator( '.et_veranstalter .monthbar' ) ).toHaveText( 'Ihre Suche ergab leider keine Ergebnisse.' );
		} );

		test( 'a filter is sent to the calendar host and kept on page 2', async ( { page, site } ) => {
			await visit( page, PAGE );
			const list = page.locator( '.et_veranstalter' );

			await list.locator( '#eventtype' ).selectOption( '1' );
			await list.locator( '#Suche' ).click();
			await expect( list.locator( '.et_content_row' ) ).toHaveCount( 5 );
			expect( ( await lastListRequest( site, page ) ).query.eventtype ).toBe( '1' );

			await list.locator( 'a[title="page 2"]' ).first().click();
			await expect( list.locator( '.et_link_title' ).first() ).toHaveText( 'Seniorennachmittag' );
			expect( ( await lastListRequest( site, page ) ).query ).toMatchObject( { eventtype: '1', pageID: '2' } );
		} );

		test( 'reset goes back to the values of the shortcode', async ( { page, site } ) => {
			await visit( page, `${ PAGE }?et_q=Offener&eventtype=1&vid=9002&pageID=2&action=search` );
			const list = page.locator( '.et_veranstalter' );
			expect( ( await lastListRequest( site, page ) ).query ).toMatchObject( { q: 'Offener', eventtype: '1', vid: '9002' } );

			await list.locator( '#reset' ).click();

			await expect( list.locator( '.et_link_title' ).first() ).toHaveText( 'Offener Kreis' );
			await expect( list.locator( '#et_totalItems' ) ).toHaveText( '8' );
			const request = await lastListRequest( site, page );
			expect( request.query ).toMatchObject( { vid: 'all', region: '407', eventtype: '', q: '', itemsPerPage: '5' } );
			expect( request.query.pageID ).toBeUndefined();

			// After the reset a plain visit of the page still shows the unfiltered list.
			await visit( page, PAGE );
			await expect( list.locator( '#et_totalItems' ) ).toHaveText( '8' );
			expect( ( await lastListRequest( site, page ) ).query ).toMatchObject( { vid: 'all', eventtype: '', q: '' } );
		} );

		test( 'reset keeps the q attribute of the shortcode and drops the searched term', async ( { page, site } ) => {
			// Page with [et_veranstalter ... q="Offener"]: the page author's default.
			await visit( page, '/et-veranstalter-q/?et_q=Konzert&action=search' );
			const list = page.locator( '.et_veranstalter' );
			expect( ( await lastListRequest( site, page ) ).query.q ).toBe( 'Konzert' );

			await list.locator( '#reset' ).click();
			await expect( page ).toHaveURL( /reset=1/ );
			await expect( list.locator( '.et_content_row' ).first() ).toBeVisible();
			expect( ( await lastListRequest( site, page ) ).query.q ).toBe( 'Offener' );
		} );

		test( 'detail view of an event', async ( { page, site } ) => {
			await visit( page, PAGE );
			const list = page.locator( '.et_veranstalter' );

			await list.locator( '.et_link_title' ).first().click();
			await expect( page ).toHaveURL( /[?&]etID=1001(&|#|$)/ );
			expect( new URL( page.url() ).pathname ).toBe( PAGE );

			await expect( list.locator( '#et_detail_title' ) ).toHaveText( 'Offener Kreis' );
			await expect( list.locator( '#et_detail_date' ) ).toContainText( '12.11.2026' );
			// Images of the calendar get the address of the calendar host.
			await expect( list.locator( '#et_place_image img' ) ).toHaveAttribute( 'src', 'https://www.evangelische-termine.de/Upload/place/e2e-fixture.png' );

			const requests = await site.requests( page, { module: 'detail-php' } );
			expect( requests ).toHaveLength( 1 );
			expect( requests[ 0 ].query.ID ).toBe( '1001' );
			expect( requests[ 0 ].query.vid ).toBe( 'all' );
		} );

		test( 'detail view with an unknown event ID shows the message of the calendar host', async ( { page } ) => {
			await visit( page, `${ PAGE }?etID=999999` );
			await expect( page.locator( '.et_veranstalter .warning' ) ).toContainText( 'Termin-ID fehlerhaft' );
		} );
	} );
}

// Known bugs in the plugin. They are not fixed here: each test is marked with test.fail() and passes as long as
// the bug exists. When a bug is fixed, the test "passes unexpectedly": then remove test.fail().
test.describe( 'et_veranstalter: known bugs', () => {
	test( 'the search term is kept on page 2', async ( { page, site } ) => {
		await visit( page, `${ PAGE }?et_q=Offener&action=search` );
		const list = page.locator( '.et_veranstalter' );
		await expect( list.locator( '#et_totalItems' ) ).toHaveText( '7' );

		await list.locator( 'a[title="page 2"]' ).first().click();
		await expect( page ).toHaveURL( /pageID=2/ );
		await expect( list.locator( '.et_content_row' ).first() ).toBeVisible();
		expect( ( await lastListRequest( site, page ) ).query ).toMatchObject( { q: 'Offener', pageID: '2' } );
	} );

	test( 'reset also clears a search term that is still in the search field', async ( { page, site } ) => {
		await visit( page, PAGE );
		const list = page.locator( '.et_veranstalter' );
		await list.locator( '#et_q' ).fill( 'Offener' );
		await list.locator( '#reset' ).click();
		await expect( page ).toHaveURL( /reset=1/ );
		await expect( list.locator( '.et_content_row' ).first() ).toBeVisible();
		expect( ( await lastListRequest( site, page ) ).query.q ).toBe( '' );
	} );

	test( 'the <h1> of the detail view becomes an <h2>', async ( { page } ) => {
		// The calendar host sends <h1 id="et_detail_title">; filterStream() must keep the id and match the closing tag.
		await visit( page, `${ PAGE }?etID=1001` );
		await expect( page.locator( '.et_veranstalter #et_detail_title' ) ).toHaveText( 'Offener Kreis' );
		await expect( page.locator( '.et_veranstalter h2#et_detail_title' ) ).toHaveCount( 1, { timeout: 2000 } );
	} );
} );

/** Is the top of the calendar at the top of the window (and not the top of the page)? */
async function expectAtCalendar( page ) {
	await expect( page ).toHaveURL( /#et_calendar$/ );
	await expect.poll( () => page.locator( '#et_calendar' ).evaluate( ( el ) => {
		const top = el.getBoundingClientRect().top;
		const end = window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2;
		return window.scrollY > 0 && ( Math.abs( top ) < 90 || end );
	} ) ).toBe( true );
}

/** Pairs of texts in the detail view that lie on top of each other. */
function overlaps( page ) {
	return page.evaluate( () => {
		const cells = Array.from( document.querySelectorAll( '.et_remote_detail .et_content_detaillabel, .et_remote_detail .et_content_detailvalue, .et_detail_backlink, .et_sharefunctions' ) )
			// The links next to "Zurück" are icons without text.
			.map( ( el ) => ( { text: el.textContent.trim().slice( 0, 30 ) || ( el.querySelector( 'a' ) ? el.className : '' ), box: el.getBoundingClientRect() } ) )
			.filter( ( cell ) => cell.text && cell.box.height > 0 );
		const found = [];
		cells.forEach( ( a, i ) => cells.slice( i + 1 ).forEach( ( b ) => {
			if ( a.box.left < b.box.right - 1 && b.box.left < a.box.right - 1 && a.box.top < b.box.bottom - 1 && b.box.top < a.box.bottom - 1 ) {
				found.push( `${ a.text } / ${ b.text }` );
			}
		} ) );
		return found;
	} );
}

for ( const mode of [ 'compat', 'json' ] ) {
	test.describe( `detail view layout and anchors (#254), mode ${ mode }`, () => {
		test.use( { setup: { options: { evangtermine_mode: mode } } } );

		test( 'no overlap from 320 px on, also with a JSON teaser on the same page; readable header, labels and sizes', async ( { page } ) => {
			// /et-all/ also has a teaser: in the JSON mode it loads et_json.css.
			await visit( page, '/et-all/?etID=1001' );
			await expect( page.locator( 'link[href*="et_json.css"]' ) ).toHaveCount( 'json' === mode ? 1 : 0 );
			const detail = page.locator( '.et_veranstalter .et_remote_detail' );
			await expect( detail ).toHaveCount( 1 );
			expect( await detail.textContent() ).not.toMatch( /&(amp;)?nbsp/ );
			// The links next to "Zurück" have an icon and are large enough to tap.
			for ( const id of [ 'etfunc_ical', 'etfunc_email', 'etfunc_print' ] ) {
				const box = await detail.locator( `#${ id }` ).boundingBox();
				expect( Math.min( box.width, box.height ) ).toBeGreaterThanOrEqual( 24 );
				expect( await detail.locator( `#${ id }` ).evaluate( ( el ) => getComputedStyle( el, '::before' ).maskImage ) ).toContain( 'data:image/svg' );
			}

			for ( const width of [ 320, 539, 650, 800, 1280 ] ) {
				await page.setViewportSize( { width, height: 800 } );
				expect( await overlaps( page ), `overlap at ${ width }px` ).toEqual( [] );
				const layout = await detail.evaluate( ( el ) => {
					const row = el.querySelector( '#et_field_LONG_DESCRIPTION' );
					const label = row.querySelector( '.et_content_detaillabel' ).getBoundingClientRect();
					const value = row.querySelector( '.et_content_detailvalue' ).getBoundingClientRect();
					const back = el.querySelector( '.et_detail_backlink a' );
					const size = ( node ) => parseFloat( getComputedStyle( node ).fontSize );
					return {
						width: el.clientWidth, label: label.width, value: value.width, stacked: value.top >= label.bottom - 1,
						backLines: back.getClientRects().length, right: Math.max( label.right, value.right ), window: document.documentElement.clientWidth,
						title: size( el.querySelector( '#et_detail_title' ) ), date: size( el.querySelector( '#et_detail_date' ) ), text: size( row ),
					};
				} );
				expect( layout.backLines ).toBe( 1 );
				expect( layout.right ).toBeLessThanOrEqual( layout.window );
				expect( layout.title ).toBeGreaterThan( layout.text );
				expect( layout.title ).toBeGreaterThan( layout.date );
				expect( layout.date ).toBeGreaterThanOrEqual( layout.text );
				if ( layout.stacked ) {
					expect( layout.value ).toBeGreaterThan( layout.width - 40 );
				} else {
					expect( layout.label ).toBeGreaterThan( 140 );
					expect( layout.label + layout.value ).toBeGreaterThan( layout.width - 60 );
				}
			}
		} );

		test( 'the event image is as wide as the column, and never larger than the original', async ( { page } ) => {
			await visit( page, '/et-veranstalter/?etID=1001' );
			const sizes = await page.evaluate( async () => {
				const cell = document.querySelector( '#et_detail_header + .et_content_row .et_content_detaillabel' );
				const result = {};
				for ( const width of [ 100, 3000 ] ) {
					const canvas = document.createElement( 'canvas' );
					canvas.width = width;
					canvas.height = width / 2;
					const image = new Image();
					image.src = canvas.toDataURL();
					cell.replaceChildren( image );
					await image.decode();
					result[ width ] = image.getBoundingClientRect().width;
				}
				result.column = cell.closest( '.et_content_row' ).clientWidth;
				return result;
			} );
			expect( sizes[ 100 ] ).toBe( 100 );
			expect( sizes[ 3000 ] ).toBeGreaterThan( sizes.column - 30 );
			expect( sizes[ 3000 ] ).toBeLessThanOrEqual( sizes.column );
		} );
	} );
}

test.describe( 'links jump to the calendar (#254)', () => {
	test.use( { viewport: { width: 1000, height: 400 } } );

	test( 'compatibility mode: paging, detail view, back with filter and page, search', async ( { page } ) => {
		await visit( page, `${ PAGE }?eventtype=1` );
		const list = page.locator( '.et_veranstalter' );
		await list.locator( 'a[title="page 2"]' ).first().click();
		await expectAtCalendar( page );
		await list.locator( '.et_link_title' ).first().evaluate( ( link ) => link.setAttribute( 'href', link.getAttribute( 'href' ).replace( /etID=\d+/, 'etID=1001' ) ) );
		await list.locator( '.et_link_title' ).first().click();
		await expect( page.locator( '#et_detail_title' ) ).toBeVisible();
		await expectAtCalendar( page );
		await list.locator( '.et_detail_backlink a' ).click();
		await expectAtCalendar( page );
		await expect( list.locator( '.et_link_title' ).first() ).toHaveText( 'Seniorennachmittag' );
		expect( Object.fromEntries( new URL( page.url() ).searchParams ) ).toMatchObject( { eventtype: '1', pageID: '2' } );

		await list.locator( '#et_q' ).fill( 'Offener' );
		await list.locator( '#Suche' ).click();
		await expect( page ).toHaveURL( /et_q=Offener.*#et_calendar$/ );
	} );

	test.describe( 'JSON mode without JavaScript', () => {
		test.use( { javaScriptEnabled: false, setup: { options: { evangtermine_mode: 'json' } } } );

		test( 'search with special characters, detail view and back', async ( { page } ) => {
			await page.goto( '/et-veranstalter/?et_q=Kaffee+%26+Tee&et_page=1' );
			const link = page.locator( '.et_veranstalter .et_filter_reset' );
			await expect( link ).toHaveAttribute( 'href', /\/et-veranstalter\/#et_calendar$/ );
			await page.getByRole( 'button', { name: 'Show events' } ).click();
			await expect( page ).toHaveURL( /et_q=Kaffee(\+|%20)%26(\+|%20)Tee.*#et_calendar$/ );
			await page.goto( '/et-veranstalter/?et_q=Kaffee+%26+Tee&et_page=2&etID=1001' );
			await page.locator( '.et_detail_backlink a' ).click();
			await expect( page ).toHaveURL( /#et_calendar$/ );
			expect( Object.fromEntries( new URL( page.url() ).searchParams ) ).toEqual( { et_q: 'Kaffee & Tee', et_page: '2' } );
		} );
	} );
} );
