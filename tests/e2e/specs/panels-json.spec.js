// JSON mode (issue #120): et_panels renders from the JSON interface with the own template. No remote script, no request of
// the browser to the calendar host, images from the image proxy, the click target is the one of 3.x (D29).
const { test, expect, visit, isAvatar } = require( '../helpers' );

// Without event pages: the links are those of 3.x. The links to the event pages are tested in scope.spec.js.
test.use( { setup: { event_pages: false, options: { evangtermine_mode: 'json' } } } );

const PANELS = '/et-panels/';
const HOST = 'www.evangelische-termine.de';

test.describe( 'et_panels in the JSON mode', () => {
	test( 'renders the tiles from JSON, not from the remote panel module', async ( { page, site } ) => {
		await visit( page, PANELS );
		await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 6 );
		expect( await site.requests( page, { module: 'panels' } ) ).toHaveLength( 0 );
		const requests = await site.requests( page, { module: 'json' } );
		// The list of the page (the widget in the footer sends its own request).
		const request = requests.find( ( entry ) => '6' === entry.query.itemsPerPage );
		expect( request.query ).toMatchObject( { vid: 'all', region: '407', itemsPerPage: '6' } );
		expect( Object.keys( request.query ) ).not.toContain( 'mode' );
	} );

	test( 'shows date, title, place and a details link per tile', async ( { page } ) => {
		await visit( page, PANELS );
		const tiles = page.locator( '.et_panel .thumbnail' );
		await expect( tiles.nth( 0 ).locator( '.et-datum' ) ).toHaveText( 'Do, 12.11.2026 14:30-16:30 Uhr' );
		await expect( tiles.nth( 0 ).locator( 'h5' ) ).toHaveText( 'Offener Kreis' );
		// Browsers tell screen readers this level; getByRole() of Playwright only knows the one of the tag.
		await expect( tiles.nth( 0 ).locator( 'h5' ) ).toHaveAttribute( 'aria-level', '2' );
		// The time stays on one line in a narrow tile (#345).
		const lines = await tiles.nth( 0 ).evaluate( ( tile ) => {
			tile.style.width = '9rem';
			const count = tile.querySelector( '.et_time' ).getClientRects().length;
			tile.style.width = '';
			return count;
		} );
		expect( lines ).toBe( 1 );
		await expect( tiles.nth( 0 ).locator( '.caption p' ).first() ).toHaveText( 'Gemeindehaus Musterstadt' );
		await expect( tiles.nth( 1 ).locator( '.et-datum' ) ).toHaveText( 'Do, 12.11.2026 19:30 Uhr' );
		// Several days: the text of the calendar.
		await expect( tiles.nth( 3 ).locator( '.et-datum' ) ).toHaveText( 'Sonntag, 15.11. 10 Uhr - Dienstag, 17.11. 12 Uhr' );
		await expect( tiles.nth( 2 ).locator( '.et_subtitle' ) ).toHaveText( 'Bach & Buxtehude' );
		// Only highlights (regional and of the organiser) have the golden edge (#343).
		await expect( page.locator( '.et_panel .et_tile_highlight h5' ) ).toHaveText( [ 'Freizeit am Meer', 'Seniorennachmittag' ] );
		await expect( tiles.nth( 3 ) ).toHaveCSS( 'border-top-color', 'rgb(173, 123, 0)' );
		await expect( tiles.nth( 0 ) ).toHaveCSS( 'border-top-color', 'rgb(221, 221, 221)' );
	} );

	test( 'every tile links to the event on the calendar host in a new window, as in 3.x', async ( { page } ) => {
		await visit( page, PANELS );
		const links = page.locator( '.et_panel a.detailbutton' );
		await expect( links ).toHaveCount( 6 );
		await expect( links.first() ).toHaveAttribute( 'href', `https://${ HOST }/veranstaltung_im_detail1001.html` );
		await expect( links.first() ).toHaveAttribute( 'target', '_blank' );
		await expect( links.first() ).toHaveAttribute( 'rel', 'noopener' );
		await expect( links.first() ).toContainText( 'Offener Kreis' ); // For screen readers.
	} );

	test( 'escapes everything from the calendar', async ( { page } ) => {
		await visit( page, PANELS );
		await expect( page.locator( '.et_panel .thumbnail' ).nth( 2 ).locator( 'h5' ) ).toContainText( 'Orgelkonzert <script>window.etInjected=1</script>' );
		expect( await page.evaluate( () => window.etInjected ) ).toBeUndefined();
	} );

	test( 'no remote script and no Bootstrap or Font Awesome of the calendar, only the own stylesheet', async ( { page } ) => {
		await visit( page, PANELS );
		await expect( page.locator( '.et_panel script' ) ).toHaveCount( 0 );
		await expect( page.locator( '.et_panel [onclick], .et_panel a[href^="javascript:"]' ) ).toHaveCount( 0 );
		await expect( page.locator( '#et_detailcontainer, .et_more' ) ).toHaveCount( 0 );
		await expect( page.locator( 'link[href*="/assets/styles/et_panels.css"]' ) ).toHaveCount( 1 );
		await expect( page.locator( 'link[href*="bootstrap3.3.7"], link[href*="font-awesome"]' ) ).toHaveCount( 0 );
	} );

	test( 'images come from the own domain, each remote image is downloaded once', async ( { page, site, baseURL } ) => {
		await visit( page, PANELS );
		const images = page.locator( '.et_panel img' );
		await expect( images.first() ).toBeVisible();
		const sources = await images.evaluateAll( ( nodes ) => nodes.map( ( node ) => node.src ) );
		expect( sources.length ).toBeGreaterThan( 0 );
		for ( const src of sources ) {
			expect( new URL( src ).origin ).toBe( new URL( baseURL ).origin );
			expect( src ).toContain( '/uploads/evangtermine/' );
		}
		// The credits are on the event page and in the popup; the alt text falls back to the title.
		await expect( page.locator( '.et_panel .et_caption' ) ).toHaveCount( 0 );
		await expect( images.first() ).toHaveAttribute( 'alt', 'Offener Kreis' );
		// All events of the mock share one image URL: one download, and the page never needs the calendar host in the browser.
		expect( await site.requests( page, { module: 'image' } ) ).toHaveLength( 1 );
		// Only WordPress core's own avatar requests (admin bar of the logged-in test user) are allowed.
		expect( page.externalRequests.filter( ( href ) => ! isAvatar( href ) ) ).toEqual( [] );
	} );

	test( 'tiles without a usable image show the date and no broken image', async ( { page, site } ) => {
		await site.config( { fail: 'image' } );
		await visit( page, PANELS );
		await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 6 );
		await expect( page.locator( '.et_panel img' ) ).toHaveCount( 0 );
		await expect( page.locator( '.et_panel .et_placeholder' ) ).toHaveCount( 6 );
		await expect( page.locator( '.et_panel .et-datum' ).first() ).toBeVisible();
	} );

	test( 'without an event image: the image of the place, else a placeholder (#311)', async ( { page } ) => {
		await visit( page, PANELS );
		const place = page.locator( '.et_panel .pan1', { hasText: 'Eltern-Kind-Gruppe' } );
		await expect( place.locator( 'img' ) ).toHaveAttribute( 'alt', 'Gemeindehaus von außen' );

		const none = page.locator( '.et_panel .pan1', { hasText: 'Seniorennachmittag' } );
		await expect( none.locator( 'img' ) ).toHaveCount( 0 );
		await expect( none.locator( '.et_placeholder' ) ).toBeVisible();
		await expect( none.locator( '.et_placeholder' ) ).toHaveAttribute( 'aria-hidden', 'true' );
	} );

	test( 'a failing calendar host shows a message', async ( { page, site } ) => {
		await site.config( { fail: 'http500' } );
		await visit( page, PANELS );
		await expect( page.locator( '.et_panel .et_unavailable' ) ).toBeVisible();
		await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 0 );
	} );

	test( 'the compatibility mode keeps the remote output', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'compat' } } );
		await visit( page, PANELS );
		expect( await site.requests( page, { module: 'panels' } ) ).toHaveLength( 1 );
		await expect( page.locator( '.et_panel #et_detailcontainer' ) ).toHaveCount( 1 );
	} );
} );

// Equal tiles, fonts and the whole tile as click area (issue #253).
test.describe( 'et_panels in the JSON mode: tiles', () => {
	/** Heights of tiles, image areas and text parts, rounded. */
	function sizes( page ) {
		return page.evaluate( () => {
			const heights = ( selector ) => Array.from( new Set( Array.from( document.querySelectorAll( `.et_panel ${ selector }` ) ).map( ( el ) => Math.round( el.getBoundingClientRect().height ) ) ) );
			const clipped = Array.from( document.querySelectorAll( '.et_panel .thumbnail' ) ).filter( ( tile ) => {
				const link = tile.querySelector( '.detailbutton' ).getBoundingClientRect();
				const above = tile.querySelector( '.et_details' ).previousElementSibling.getBoundingClientRect();
				const date = tile.querySelector( '.et-datum' ).getBoundingClientRect();
				// The date does not cover the image (#312).
				if ( date.top < tile.querySelector( '.imagecontainer' ).getBoundingClientRect().bottom - 0.5 ) {
					return true;
				}
				return link.bottom > tile.getBoundingClientRect().bottom + 0.5 || above.bottom > link.top + 0.5;
			} ).length;
			return { tiles: heights( '.thumbnail' ), images: heights( '.imagecontainer' ), texts: heights( '.caption' ), clipped };
		} );
	}

	test( 'all tiles are equally high, also with a portrait image, long texts, more tiles and 200 % text size', async ( { page } ) => {
		await visit( page, PANELS );
		await page.evaluate( async () => {
			const canvas = document.createElement( 'canvas' );
			canvas.width = 200;
			canvas.height = 500;
			const image = new Image();
			image.src = canvas.toDataURL();
			const area = document.querySelector( '.et_panel .imagecontainer' );
			area.querySelectorAll( 'img' ).forEach( ( old ) => old.remove() );
			area.append( image );
			await image.decode();
			document.querySelectorAll( '.et_panel h5' )[ 4 ].textContent = 'Ein sehr langer Titel, der niemals in drei Zeilen passt '.repeat( 6 );
			document.querySelector( '.et_panel .et_subtitle' ).textContent = 'Ein langer Untertitel '.repeat( 12 );
			document.querySelectorAll( '.et_panel .caption p' )[ 0 ].textContent = 'Ein langer Ort '.repeat( 12 );
		} );
		await page.locator( '.et_panel a.et_loadbutton' ).click();
		await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 8 );
		for ( const [ width, text ] of [ [ 599, '100%' ], [ 1280, '100%' ], [ 320, '100%' ], [ 599, '200%' ] ] ) {
			await page.setViewportSize( { width, height: 900 } );
			await page.evaluate( ( size ) => {
				document.documentElement.style.fontSize = size;
			}, text );
			const found = await sizes( page );
			expect( found.tiles, `tiles at ${ width }px, ${ text }` ).toHaveLength( 1 );
			expect( found.images ).toHaveLength( 1 );
			expect( found.texts ).toHaveLength( 1 );
			expect( found.clipped ).toBe( 0 );
		}
		// The image is shown whole and the long title is cut only visually.
		await expect( page.locator( '.et_panel img' ).first() ).toHaveCSS( 'object-fit', 'contain' );
		const title = page.locator( '.et_panel h5' ).nth( 4 );
		for ( const text of [ title, page.locator( '.et_panel .et_subtitle' ).first(), page.locator( '.et_panel .caption p' ).first() ] ) {
			expect( await text.evaluate( ( el ) => el.scrollHeight > el.clientHeight ) ).toBe( true );
		}
		expect( ( await title.textContent() ).length ).toBeGreaterThan( 300 );
	} );

	test( 'only the title uses the heading font', async ( { page } ) => {
		await visit( page, PANELS );
		await page.addStyleTag( { content: '.et_panel h5 { font-family: monospace; font-weight: 900; }' } );
		const tile = page.locator( '.et_panel .thumbnail' ).nth( 2 );
		const font = ( selector ) => tile.locator( selector ).first().evaluate( ( el ) => getComputedStyle( el ).fontFamily );
		expect( await font( 'h5' ) ).toBe( 'monospace' );
		const text = await font( '.et-datum' );
		expect( text ).not.toBe( 'monospace' );
		for ( const selector of [ '.et_subtitle', '.caption p', '.detailbutton' ] ) {
			expect( await font( selector ), selector ).toBe( text );
		}
		await expect( tile.locator( '.et_subtitle' ) ).toHaveCSS( 'font-weight', '400' );
		await expect( tile.locator( 'h5 .et_subtitle' ) ).toHaveCount( 0 );
	} );

	test( 'a click on the image, date or title opens the popup, with one link per tile, also on loaded tiles', async ( { page } ) => {
		await visit( page, PANELS );
		await page.locator( '.et_panel a.et_loadbutton' ).click();
		await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 8 );
		for ( const [ index, selector ] of [ [ 0, '.imagecontainer' ], [ 1, '.et-datum' ], [ 7, 'h5' ] ] ) {
			const tile = page.locator( '.et_panel .thumbnail' ).nth( index );
			await expect( tile.locator( 'a' ) ).toHaveCount( 1 );
			await tile.scrollIntoViewIfNeeded();
			const box = await tile.locator( selector ).boundingBox();
			await page.mouse.click( box.x + box.width / 2, box.y + box.height / 2 );
			await expect( page.locator( 'dialog.et_popup' ) ).toBeVisible();
			await page.keyboard.press( 'Escape' );
			await expect( tile.locator( 'a' ) ).toBeFocused();
		}
	} );
} );

// "Load more" (issue #206): the mock has eight events, the page shows six tiles, so there is a second page with two.
test.describe( 'et_panels in the JSON mode: load more', () => {
	test( 'the first page ends with a button that is a real link to the next page', async ( { page } ) => {
		await visit( page, PANELS );
		await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 6 );
		const button = page.locator( '.et_panel a.et_loadbutton' );
		await expect( button ).toHaveText( 'Load more events' );
		await expect( button ).toHaveAttribute( 'href', /\/et-panels\/\?et_page=2$/ );
		await expect( page.locator( '.et_panel .et_loadprev' ) ).toHaveCount( 0 );
		await expect( page.locator( 'script[src*="et_panels_more.js"]' ) ).toHaveCount( 1 );
	} );

	test( 'the button adds the tiles from the own site, moves the focus and goes away at the end', async ( { page } ) => {
		await visit( page, PANELS );
		const routeRequests = [];
		page.on( 'request', ( request ) => {
			if ( request.url().includes( 'evangtermine/v1/panels' ) ) {
				routeRequests.push( request.url() );
			}
		} );
		await page.locator( '.et_panel a.et_loadbutton' ).click();
		await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 8 );
		await expect( page.locator( '.et_panel a.et_loadbutton' ) ).toHaveCount( 0 );
		// The focus is on the first new tile, the number of new tiles is announced.
		await expect( page.locator( '.et_panel #panels1 > li' ).nth( 6 ) ).toBeFocused();
		await expect( page.locator( '.et_panel .et_loadstatus' ) ).toHaveText( '2 more events loaded.' );
		await expect( page.locator( '.et_panel .et_loadstatus' ) ).toHaveAttribute( 'role', 'status' );
		expect( routeRequests ).toHaveLength( 1 );
		expect( routeRequests[ 0 ] ).toContain( 'page=2' );
		// Only the own site: no request of the browser to the calendar host, the page of the browser is the same.
		expect( page.externalRequests.filter( ( href ) => ! isAvatar( href ) ) ).toEqual( [] );
		expect( page.url() ).toMatch( /\/et-panels\/$/ );
		// The new tiles are the same as the others (class names, links to the event).
		await expect( page.locator( '.et_panel a.detailbutton' ).nth( 7 ) ).toHaveAttribute( 'href', /veranstaltung_im_detail\d+\.html$/ );
	} );

	test( 'the second page is the last one: no load button, a link back', async ( { page } ) => {
		await visit( page, `${ PANELS }?et_page=2` );
		await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 2 );
		await expect( page.locator( '.et_panel a.et_loadbutton' ) ).toHaveCount( 0 );
		await expect( page.locator( 'script[src*="et_panels_more.js"]' ) ).toHaveCount( 0 );
		await expect( page.locator( '.et_panel a.et_loadprev' ) ).toHaveAttribute( 'href', /\/et-panels\/$/ );
	} );

	test( 'browsers do not keep an answer without the number of events (#336)', async ( { page, request, site } ) => {
		await visit( page, PANELS );
		const url = await page.locator( '.et_panel a.et_loadbutton' ).getAttribute( 'data-et-url' );
		expect( ( await request.get( `${ url }&page=2` ) ).headers()[ 'cache-control' ] ).toMatch( /^public, max-age=\d+$/ );
		await site.call( 'clear-all' );
		await site.config( { fail: 'count' } );
		const incomplete = await request.get( `${ url }&page=2` );
		expect( incomplete.status() ).toBe( 200 );
		expect( incomplete.headers()[ 'cache-control' ] ).toContain( 'no-store' );
	} );

	test( 'the route answers only signed requests and valid pages', async ( { page, request } ) => {
		await visit( page, PANELS );
		const url = await page.locator( '.et_panel a.et_loadbutton' ).getAttribute( 'data-et-url' );
		expect( url ).toContain( 'sig=' );
		expect( ( await request.get( `${ url }&page=2` ) ).status() ).toBe( 200 );
		const body = await ( await request.get( `${ url }&page=2` ) ).json();
		expect( body ).toMatchObject( { page: 2, count: 2, has_next: false } );
		expect( body.html ).toContain( 'class="pan1"' );
		expect( ( await request.get( `${ url }&page=1` ) ).status() ).toBe( 400 );
		expect( ( await request.get( `${ url }&page=abc` ) ).status() ).toBe( 400 );
		// Behind the last page: 404, no empty page that could be cached.
		expect( ( await request.get( `${ url }&page=3` ) ).status() ).toBe( 404 );
		// Another scope with the signature of this one, and a request without signature.
		const tampered = url.replace( 'region%3D407', 'region%3D999' );
		expect( tampered ).not.toBe( url );
		expect( ( await request.get( `${ tampered }&page=2` ) ).status() ).toBe( 403 );
		expect( ( await request.get( url.replace( /sig=[0-9a-f]+/, 'sig=' ) + '&page=2' ) ).status() ).toBe( 403 );
	} );

	test.describe( 'without JavaScript', () => {
		test.use( { javaScriptEnabled: false } );

		test( 'the link opens the next page of tiles and the link back returns to the first', async ( { page } ) => {
			await visit( page, PANELS );
			await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 6 );
			await page.locator( '.et_panel a.et_loadbutton' ).click();
			await expect( page ).toHaveURL( /et_page=2/ );
			await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 2 );
			await expect( page.locator( '.et_panel a.et_loadbutton' ) ).toHaveCount( 0 );
			await page.locator( '.et_panel a.et_loadprev' ).click();
			await expect( page.locator( '.et_panel .thumbnail' ) ).toHaveCount( 6 );
		} );
	} );

	test( 'the compatibility mode keeps the remote tile "Mehr laden" and no button of the plugin', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'compat' } } );
		await visit( page, PANELS );
		await expect( page.locator( '.et_loadbutton, script[src*="et_panels_more.js"]' ) ).toHaveCount( 0 );
	} );
} );
