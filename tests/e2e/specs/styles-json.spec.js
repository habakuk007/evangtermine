// Mobile-first stylesheet of the JSON mode (issue #122): only loaded in the right mode, and the key computed styles at a
// phone and a desktop viewport. The event page and the popup have their own stylesheet (et_event.css, #118).
const { test, expect, visit, wpBefore } = require( '../helpers' );

test.use( { setup: { options: { evangtermine_mode: 'json' } } } );

const LIST = '/et-veranstalter/';
const SHEET = 'link[href*="/assets/styles/et_json.css"]';
const PHONE = { width: 375, height: 812 };
const NARROW = { width: 320, height: 640 };
const DESKTOP = { width: 1280, height: 900 };

/** Nothing of the plugin's output reaches beyond the viewport (the theme and the admin bar of the test user are not ours). */
async function noHorizontalScroll( page, selector = '#et_container, #et_container *, .et_event, .et_event *' ) {
	return page.evaluate( ( query ) => {
		const width = document.documentElement.clientWidth;
		const parts = document.querySelectorAll( query );
		return Array.from( parts ).every( ( el ) => el.getBoundingClientRect().right <= width + 0.5 );
	}, selector );
}

test.describe( 'which pages load the stylesheet', () => {
	test( 'the JSON mode loads it after the 3.x list stylesheet, and no Bootstrap or Font Awesome', async ( { page } ) => {
		await visit( page, LIST );
		await expect( page.locator( SHEET ) ).toHaveCount( 1 );
		const hrefs = await page.locator( 'link[rel="stylesheet"]' ).evaluateAll( ( links ) => links.map( ( link ) => link.href ) );
		const own = hrefs.findIndex( ( href ) => /et_json\.css/.test( href ) );
		const legacy = hrefs.findIndex( ( href ) => /publicintegration\.css/.test( href ) );
		expect( legacy ).toBeGreaterThanOrEqual( 0 );
		expect( own ).toBeGreaterThan( legacy );
		expect( hrefs.filter( ( href ) => /bootstrap|font-awesome/i.test( href ) ) ).toEqual( [] );
	} );

	test( 'a site with its own stylesheet (option css) does not get it', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'json', css: 'https://example.test/own.css' } } );
		await visit( page, LIST );
		await expect( page.locator( SHEET ) ).toHaveCount( 0 );
	} );

	test( 'the compatibility mode does not get it, it keeps the remote HTML with the bundled Bootstrap', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'compat' } } );
		await visit( page, LIST );
		await expect( page.locator( SHEET ) ).toHaveCount( 0 );
	} );

	test( 'the event page loads its own stylesheet instead', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'json', vid: '952', region: '407' } } );
		await site.call( 'event-page' );
		const response = await page.goto( '/veranstaltung/2026-11-12-offener-kreis-1001/' );
		expect( response.status() ).toBe( 200 );
		await expect( page.locator( 'link[href*="/assets/styles/et_event.css"]' ) ).toHaveCount( 1 );
		await expect( page.locator( SHEET ) ).toHaveCount( 0 );
	} );
} );

test.describe( 'list layout', () => {
	test( 'phone: date above title, filter collapsed, no horizontal scrolling at 320 px, tap targets', async ( { page } ) => {
		await page.setViewportSize( NARROW );
		await visit( page, LIST );
		expect( await noHorizontalScroll( page ) ).toBe( true );

		const row = page.locator( '.et_content_row' ).first();
		const date = await row.locator( '.et_content_date' ).boundingBox();
		const title = await row.locator( '.et_content_title' ).boundingBox();
		expect( title.y ).toBeGreaterThan( date.y + date.height - 1 );
		expect( Math.abs( title.x - date.x ) ).toBeLessThan( 2 );

		const details = page.locator( 'details.et_filter_toggle' );
		expect( await details.evaluate( ( el ) => el.open ) ).toBe( false );
		await expect( details.locator( 'form' ) ).toBeHidden();
		const summary = await details.locator( 'summary' ).boundingBox();
		expect( summary.height ).toBeGreaterThanOrEqual( 44 );

		// Touch targets: pager links and the title link are at least 24 x 24 px (WCAG 2.2), the pager 44 px.
		for ( const box of await page.locator( '.et_pager_container a, .et_pager_container .current' ).evaluateAll( ( els ) => els.map( ( el ) => el.getBoundingClientRect().toJSON() ) ) ) {
			expect( box.width ).toBeGreaterThanOrEqual( 44 );
			expect( box.height ).toBeGreaterThanOrEqual( 44 );
		}
		const link = await row.locator( 'a.et_link_title' ).boundingBox();
		expect( link.height ).toBeGreaterThanOrEqual( 24 );
	} );

	test( 'phone: opening the toggle shows the form with full-width fields', async ( { page } ) => {
		await page.setViewportSize( PHONE );
		await visit( page, LIST );
		await page.locator( 'details.et_filter_toggle summary' ).click();
		const form = page.locator( 'details.et_filter_toggle form' );
		await expect( form ).toBeVisible();
		const field = await form.getByLabel( 'Search' ).boundingBox();
		const formBox = await form.boundingBox();
		expect( field.width ).toBeGreaterThan( formBox.width - 40 );
		expect( field.height ).toBeGreaterThanOrEqual( 44 );
		expect( await noHorizontalScroll( page ) ).toBe( true );
	} );

	test( 'desktop: date left of the title, filter open without JavaScript', async ( { page } ) => {
		await page.setViewportSize( DESKTOP );
		await visit( page, LIST );
		const row = page.locator( '.et_content_row' ).first();
		const date = await row.locator( '.et_content_date' ).boundingBox();
		const title = await row.locator( '.et_content_title' ).boundingBox();
		expect( title.x ).toBeGreaterThan( date.x + date.width - 1 );
		expect( Math.abs( title.y - date.y ) ).toBeLessThan( 12 );

		// Closed in the HTML (no active filter), open on a wide screen by the stylesheet alone.
		expect( await page.locator( 'details.et_filter_toggle' ).evaluate( ( el ) => el.open ) ).toBe( false );
		await expect( page.locator( 'details.et_filter_toggle form' ) ).toBeVisible();
	} );

	test( 'an active filter keeps the toggle open on a phone', async ( { page } ) => {
		await page.setViewportSize( PHONE );
		await visit( page, LIST + '?et_q=Chor' );
		expect( await page.locator( 'details.et_filter_toggle' ).evaluate( ( el ) => el.open ) ).toBe( true );
		await expect( page.locator( 'details.et_filter_toggle form' ) ).toBeVisible();
	} );

	test( 'the arrows of the pager have no box and the same distance to the word (#337)', async ( { page } ) => {
		const arrow = ( name ) => page.locator( `.et_pager_${ name }` ).evaluate( ( link ) => {
			const span = link.querySelector( 'span' );
			const css = getComputedStyle( span );
			const range = document.createRange();
			range.selectNodeContents( [ ...link.childNodes ].find( ( node ) => node.nodeType === Node.TEXT_NODE && node.data.trim() ) );
			const word = range.getBoundingClientRect();
			const box = span.getBoundingClientRect();
			return {
				border: css.borderTopWidth,
				image: css.backgroundImage,
				shadow: css.boxShadow,
				size: css.fontSize === getComputedStyle( link ).fontSize,
				gap: Math.round( box.left < word.left ? word.left - box.right : box.left - word.right ),
			};
		} );
		const plain = { border: '0px', image: 'none', shadow: 'none', size: true, gap: 0 };
		// The list of the mock has two pages.
		await visit( page, LIST );
		expect( await arrow( 'next' ) ).toEqual( plain );
		await visit( page, `${ LIST }?et_page=2` );
		expect( await arrow( 'prev' ) ).toEqual( plain );
	} );

	test( 'keyboard focus is visible and motion and contrast preferences are respected', async ( { page } ) => {
		await page.setViewportSize( PHONE );
		await visit( page, LIST );
		// A key press first, so that :focus-visible matches the programmatic focus.
		await page.keyboard.press( 'Shift' );
		await page.locator( 'details.et_filter_toggle summary' ).focus();
		const ring = await page.locator( 'details.et_filter_toggle summary' ).evaluate( ( el ) => {
			const style = getComputedStyle( el );
			return { style: style.outlineStyle, width: parseFloat( style.outlineWidth ) };
		} );
		expect( ring.style ).not.toBe( 'none' );
		expect( ring.width ).toBeGreaterThanOrEqual( 2 );
		await page.emulateMedia( { reducedMotion: 'reduce', contrast: 'more' } );
		const border = await page.locator( '.et_filter_toggle' ).evaluate( ( el ) => getComputedStyle( el ).borderTopColor );
		const text = await page.locator( '.et_filter_toggle' ).evaluate( ( el ) => getComputedStyle( el ).color );
		expect( border ).toBe( text );
	} );
} );

// Colours of the theme (issue #233).
test.describe( 'accent colour, button and month headings', () => {
	const accent = ( page ) => page.locator( '.et_veranstalter .simple-pagination .current' ).first().evaluate( ( el ) => getComputedStyle( el ).backgroundColor );

	test( 'blue without a theme colour, the primary colour of a block theme if there is one, the value of the site wins', async ( { page } ) => {
		await visit( page, LIST );
		expect( await accent( page ) ).toBe( 'rgb(11, 92, 173)' );
		// What a block theme with a "primary" preset prints.
		await page.evaluate( () => document.head.insertAdjacentHTML( 'afterbegin', '<style>:root { --wp--preset--color--primary: rgb(90, 20, 120); }</style>' ) );
		expect( await accent( page ) ).toBe( 'rgb(90, 20, 120)' );
		await expect( page.locator( '.et_veranstalter .simple-pagination .current' ) ).toHaveCSS( 'background-color', 'rgb(90, 20, 120)' );
		// The site CSS stands before the stylesheet of the plugin and wins all the same.
		await page.evaluate( () => document.head.insertAdjacentHTML( 'afterbegin', '<style>#et_container { --et-accent: rgb(1, 2, 3); }</style>' ) );
		expect( await accent( page ) ).toBe( 'rgb(1, 2, 3)' );
		// Highlights are golden, whatever the accent colour is.
		await expect( page.locator( '.et_veranstalter .et_highlight' ).first() ).toHaveCSS( 'border-left-color', 'rgb(173, 123, 0)' );
		// More contrast: accent and its text change as a pair, also if the site has set only one of them.
		await page.evaluate( () => document.head.insertAdjacentHTML( 'afterbegin', '<style>#et_container { --et-accent-text: rgb(0, 0, 0); }</style>' ) );
		await page.emulateMedia( { contrast: 'more' } );
		await expect( page.locator( '.et_veranstalter .simple-pagination .current' ) ).toHaveCSS( 'background-color', 'rgb(0, 61, 128)' );
		await expect( page.locator( '.et_veranstalter .simple-pagination .current' ) ).toHaveCSS( 'color', 'rgb(255, 255, 255)' );
	} );

	// Block themes need WordPress 5.9, Twenty Twenty-Five needs 6.7.
	for ( const theme of [ 'twentytwentyone', ...( wpBefore( 6, 7 ) ? [] : [ 'twentytwentyfive' ] ) ] ) {
		test( `only highlights have the golden bar, and the button looks like a button of the theme (${ theme })`, async ( { page, site } ) => {
			await site.config( { theme } );
			await page.setViewportSize( DESKTOP );
			await visit( page, LIST );
			// The page really has this theme.
			expect( await page.content() ).toContain( `/themes/${ theme }/` );
			await expect( page.locator( '.et_veranstalter .monthbar' ).first() ).toHaveCSS( 'border-left-width', '0px' );
			const button = page.locator( '.et_veranstalter .et_filter_submit' );
			await expect( button ).toHaveClass( /wp-element-button/ );
			const look = ( el ) => {
				const style = getComputedStyle( el );
				return [ style.color, style.backgroundColor, style.borderTopColor, style.borderTopWidth, style.borderTopLeftRadius, style.fontFamily, style.fontSize, style.fontWeight ];
			};
			const reference = await page.evaluateHandle( () => {
				const other = document.createElement( 'button' );
				other.type = 'submit';
				other.className = 'wp-element-button';
				other.textContent = 'Other button';
				document.querySelector( '.et_veranstalter' ).after( other );
				return other;
			} );
			expect( await button.evaluate( look ) ).toEqual( await reference.evaluate( look ) );
			expect( ( await button.boundingBox() ).height ).toBeGreaterThanOrEqual( 44 );
		} );
	}
} );

// Density and the compact list (issue #236).
test.describe( 'dense and compact lists', () => {
	const SCOPE = 'vid="all" region="407" itemsperpage="5"';

	test( 'default rows keep the font size of the theme and have little padding', async ( { page } ) => {
		await page.setViewportSize( DESKTOP );
		await visit( page, '/et-teaser/' );
		const style = await page.locator( '.et_teaser .et_content_row' ).first().evaluate( ( el ) => ( {
			size: getComputedStyle( el ).fontSize,
			theme: getComputedStyle( el.closest( '.et_teaser' ).parentElement ).fontSize,
			padding: getComputedStyle( el ).paddingTop,
		} ) );
		expect( style.size ).toBe( style.theme );
		expect( style.padding ).toBe( '4px' );
		await expect( page.locator( '.et_teaser .et_description' ) ).toHaveCount( 2 );
		await expect( page.locator( '.et_compact' ) ).toHaveCount( 0 );
	} );

	test( 'compact: one line per event, no description, at least 0.875rem, readable at 320 px and 200 %', async ( { page, site } ) => {
		await page.setViewportSize( DESKTOP );
		await visit( page, await site.page( 'et-compact', `[et_teaser ${ SCOPE } compact="1"]` ) );
		const list = page.locator( '.et_teaser .et_compact' );
		await expect( list.locator( '.et_content_row' ) ).toHaveCount( 5 );
		await expect( list.locator( '.et_description' ) ).toHaveCount( 0 );
		const row = list.locator( '.et_content_row' ).first();
		await expect( row ).toContainText( /Do, 12\.11\.\s*14:30-16:30\sUhr\s*Offener Kreis[\s\S]*Gemeindehaus Musterstadt/ );
		expect( ( await row.boundingBox() ).height ).toBeLessThan( 36 );
		const sizes = () => list.locator( '.et_content_row, .et_content_row *' ).evaluateAll( ( els ) => Math.min( ...els.map( ( el ) => parseFloat( getComputedStyle( el ).fontSize ) ) ) );
		expect( await sizes() ).toBeGreaterThanOrEqual( 14 );
		expect( ( await row.locator( 'a.et_link_title' ).boundingBox() ).height ).toBeGreaterThanOrEqual( 24 );

		await page.setViewportSize( NARROW );
		expect( await noHorizontalScroll( page ) ).toBe( true );
		await page.evaluate( () => {
			document.documentElement.style.fontSize = '200%';
		} );
		expect( await noHorizontalScroll( page ) ).toBe( true );
		expect( await sizes() ).toBeGreaterThanOrEqual( 28 );
		for ( const request of await site.requests( page, {} ) ) {
			expect( Object.keys( request.query ) ).not.toContain( 'compact' );
		}
	} );
} );

test( 'compact widget on a page without another list: it brings its own stylesheet', async ( { page, site } ) => {
	await site.call( 'widget-field', { name: 'compact', value: '1' } );
	await page.setViewportSize( DESKTOP );
	await visit( page, '/et-minical/' );
	await expect( page.locator( SHEET ) ).toHaveCount( 0 );
	const row = page.locator( '.et_sidebar .et_compact .et_content_row' ).first();
	await expect( row ).toHaveCSS( 'font-size', '14px' );
	// A time stays on one line without a stylesheet of the lists too (#345).
	expect( await row.locator( '.et_time' ).evaluate( ( time ) => {
		time.parentNode.style.cssText = 'display: block; width: 2rem';
		const lines = time.getClientRects().length;
		time.parentNode.style.cssText = '';
		return lines;
	} ) ).toBe( 1 );
	await expect( row ).toHaveCSS( 'display', 'flex' );
	await expect( page.locator( '.et_sidebar .et_description' ) ).toHaveCount( 0 );
	expect( ( await row.locator( 'a.et_link_title' ).boundingBox() ).height ).toBeGreaterThanOrEqual( 24 );
} );

test.describe( 'event page layout', () => {
	test.beforeEach( async ( { site } ) => {
		await site.reset( { options: { evangtermine_mode: 'json', vid: '952', region: '407' } } );
		await site.call( 'event-page' );
	} );

	test( 'phone: no horizontal scrolling at 320 px, large tap targets for the links', async ( { page } ) => {
		await page.setViewportSize( NARROW );
		await page.goto( '/veranstaltung/2026-11-12-offener-kreis-1001/' );
		// Only the event: the sidebar widget has no stylesheet by design, and a long title of the fixtures is 4 px too wide there with the fonts of Windows.
		expect( await page.locator( '.et_event' ).count() ).toBe( 1 );
		await expect( page.locator( '.et_event .et_form_link' ) ).toHaveCount( 1 );
		expect( await noHorizontalScroll( page, '.et_event, .et_event *' ) ).toBe( true );
		for ( const selector of [ '.et_form_link', '.et_ical', '.et_place_map a', '.et_contact_email a', '.et_event_link a' ] ) {
			const items = page.locator( `.et_event ${ selector }` );
			for ( let index = 0; index < await items.count(); index++ ) {
				const box = await items.nth( index ).boundingBox();
				expect( box.height, selector ).toBeGreaterThanOrEqual( 44 );
			}
		}
	} );

	test( 'design: decorative icons, text beside the image, iCal and print small at the end (#312)', async ( { page } ) => {
		await page.setViewportSize( DESKTOP );
		await page.goto( '/veranstaltung/2026-11-12-offener-kreis-1001/' );
		const event = page.locator( 'article.et_event' );
		for ( const selector of [ '.et_event_when', '.et_event_where', '.et_ical', '.et_print' ] ) {
			await expect( event.locator( selector ), selector ).toHaveCSS( 'mask-image', /^url\("data:image\/svg\+xml,/, { pseudo: 'before' } );
		}
		// The words stay for screen readers.
		await expect( event.locator( '.et_event_when .et_label' ) ).toHaveCSS( 'clip-path', 'inset(50%)' );
		await expect( event.locator( '.et_event_when .et_label' ) ).not.toBeEmpty();
		const top = async ( selector ) => ( await event.locator( selector ).first().boundingBox() ).y;
		expect( await top( '.et_event_actions' ) ).toBeGreaterThan( await top( '.et_event_columns' ) );
		await expect( event.locator( '.et_ical' ) ).toHaveCSS( 'font-size', '14px' );
		for ( const selector of [ '.et_ical', '.et_print' ] ) {
			expect( ( await event.locator( selector ).boundingBox() ).height, selector ).toBeGreaterThanOrEqual( 44 );
		}
		// Forced colours replace background colours, the icons keep one that is visible.
		await page.emulateMedia( { forcedColors: 'active' } );
		await expect( event.locator( '.et_event_when' ) ).toHaveCSS( 'forced-color-adjust', 'none', { pseudo: 'before' } );
		await page.emulateMedia( { forcedColors: 'none' } );

		// The layout follows the width of the event, not of the window.
		const place = () => event.evaluate( ( element ) => {
			const rect = ( selector ) => element.querySelector( selector ).getBoundingClientRect();
			const image = rect( '.et_event_image' );
			// Lines of a long text: the first beside the image, the last below it over the whole width.
			const range = document.createRange();
			range.selectNodeContents( element.querySelector( '.et_event_text p:last-child' ) );
			const lines = Array.from( range.getClientRects() );
			return {
				beside: image.left >= lines[ 0 ].right && rect( '.et_event_when' ).top < image.bottom && rect( '.et_event_when time' ).right <= image.left,
				below: lines.some( ( line ) => line.top >= image.bottom && line.right > image.left ),
				above: image.top >= rect( '.et_event_summary' ).bottom && image.bottom <= rect( '.et_event_body' ).top,
			};
		} );
		await event.evaluate( ( element ) => {
			const text = document.createElement( 'div' );
			text.className = 'et_event_text';
			text.innerHTML = `<p>${ 'Ein langer Text, der um das Bild fließt. '.repeat( 60 ) }</p>`;
			element.querySelectorAll( '.et_event_text' ).forEach( ( node ) => node.remove() );
			// The image of the mock has one pixel: the credit still has room for words.
			const credit = element.querySelector( '.et_event_image figcaption' );
			if ( credit.getBoundingClientRect().width < 150 ) {
				throw new Error( 'The credit is too narrow.' );
			}
			element.querySelector( '.et_event_image img' ).style.cssText = 'width:240px;height:400px;max-height:none';
			element.querySelector( '.et_event_body' ).prepend( text );
			element.parentElement.style.cssText = 'display:block;width:800px;max-width:none';
			element.style.cssText = 'max-width:none;width:800px';
		} );
		expect( await place() ).toEqual( { beside: true, below: true, above: false } );
		await event.evaluate( ( element ) => {
			element.style.width = '500px';
		} );
		expect( await place() ).toMatchObject( { beside: false, above: true } );
	} );

	test( 'the short description stands out: one line bold, a longer text in normal weight (D63)', async ( { page } ) => {
		const style = () => page.locator( 'article.et_event .et_event_lead' ).evaluate( ( lead ) => {
			const size = ( node ) => parseFloat( getComputedStyle( node ).fontSize );
			// The events of the mock have no long description here.
			const text = document.createElement( 'div' );
			text.className = 'et_event_text';
			text.innerHTML = '<p>Text</p>';
			lead.after( text );
			return {
				larger: Math.round( 100 * size( lead ) / size( lead.parentElement ) ) / 100,
				weight: getComputedStyle( lead ).fontWeight,
				gap: Math.round( text.querySelector( 'p' ).getBoundingClientRect().top - lead.getBoundingClientRect().bottom ),
			};
		} );
		await page.goto( '/veranstaltung/2026-11-12-offener-kreis-1001/' );
		const line = await style();
		expect( line ).toMatchObject( { larger: 1.25, weight: '600' } );
		expect( line.gap ).toBe( 12 );
		await page.goto( '/veranstaltung/2026-11-14-orgelkonzert-1003/' );
		expect( await style() ).toMatchObject( { larger: 1.25, weight: '400' } );
		await page.addStyleTag( { content: '.et_event_lead { font-size: 1em; } .et_event { --et-lead-gap: 30px; }' } );
		expect( await style() ).toMatchObject( { larger: 1, gap: 30 } );
	} );

	for ( const [ name, size ] of [ [ 'phone', { width: 320, height: 800 } ], [ 'desktop', { width: 1280, height: 900 } ] ] ) {
		test( `fields of the input mask, sorted for visitors: ${ name } (D59)`, async ( { page } ) => {
			await page.setViewportSize( size );
			await page.goto( '/veranstaltung/2026-12-13-waldweihnacht-4004/' );
			const event = page.locator( 'article.et_event' );
			const facts = event.locator( '.et_event_facts' );
			await expect( facts.locator( '.et_fact' ) ).toHaveCount( 3 );
			await expect( facts.locator( '.et_fact_yes dt' ) ).toHaveText( 'Familienfreundlich' );
			await expect( event.locator( '.et_event_place' ) ).toContainText( 'Parkplatz am Waldrand' );
			await expect( event.locator( '.et_event_contact' ) ).toContainText( 'Anna Muster' );
			await expect( event.locator( '.et_event_more' ) ).toContainText( 'Bitte selbst mitbringen' );
			await expect( event ).not.toContainText( 'Bergbahn' );

			// The name of the Sunday stands below the date, in line with its text and beside the leaf.
			const sunday = event.locator( '.et_event_sunday' );
			await expect( sunday ).toHaveText( '3. Advent' );
			const box = async ( selector ) => event.locator( selector ).boundingBox();
			expect( Math.abs( ( await sunday.evaluate( ( node ) => node.getBoundingClientRect().left + parseFloat( getComputedStyle( node ).paddingLeft ) ) ) - ( await box( '.et_event_when time' ) ).x ) ).toBeLessThan( 3 );
			expect( ( await box( '.et_event_sunday' ) ).y ).toBeGreaterThan( ( await box( '.et_event_when' ) ).y );
			expect( ( await box( '.et_event_text' ) ).y ).toBeLessThan( ( await box( '.et_event_facts' ) ).y );

			for ( const link of [ '.et_field_phone a', '.et_field_email a' ] ) {
				expect( ( await box( link ) ).height, link ).toBeGreaterThanOrEqual( 44 );
			}
			await expect( event.locator( '.et_field_phone a' ) ).toHaveAttribute( 'href', 'tel:09111234560' );
			expect( await noHorizontalScroll( page, '.et_event, .et_event *' ) ).toBe( true );
		} );
	}

	test( 'calendar leaf, further dates and the share menu of a phone (#312)', async ( { page, site } ) => {
		await page.addInitScript( () => {
			const query = window.matchMedia.bind( window );
			window.matchMedia = ( text ) => ( '(pointer: coarse)' === text ? { matches: true } : query( text ) );
			navigator.share = ( data ) => {
				window.etShared = data;
				return Promise.reject( new Error( 'closed' ) );
			};
		} );
		await site.reset( { options: { evangtermine_mode: 'json', vid: '952', region: '407' }, series: true } );
		await site.call( 'event-page' );
		const path = '/veranstaltung/2026-11-12-offener-kreis-1001/';
		await page.setViewportSize( NARROW );
		await page.goto( path );
		const event = page.locator( 'article.et_event' );
		await expect( event.locator( '.et_event_leaf .et_leaf_day' ) ).toHaveText( '12' );
		await expect( event.locator( '.et_event_leaf' ) ).toHaveAttribute( 'aria-hidden', 'true' );
		// Date and place stay beside the leaf.
		const leaf = await event.locator( '.et_event_leaf' ).boundingBox();
		for ( const selector of [ '.et_event_when', '.et_event_where' ] ) {
			expect( ( await event.locator( selector ).boundingBox() ).x, selector ).toBeGreaterThan( leaf.x + leaf.width );
		}
		// Neither the event itself nor the past date 1006.
		const dates = event.locator( '.et_event_dates a' );
		await expect( dates ).toHaveCount( 1 );
		await expect( dates ).toHaveAttribute( 'href', /\/veranstaltung\/2036-12-06-gottesdienst-zum-2-advent-1008\/$/ );
		expect( ( await dates.boundingBox() ).height ).toBeGreaterThanOrEqual( 44 );
		expect( await noHorizontalScroll( page, '.et_event, .et_event *' ) ).toBe( true );

		await event.locator( '.et_share' ).click();
		expect( await page.evaluate( () => window.etShared ) ).toEqual( { title: 'Offener Kreis', url: new URL( path, page.url() ).href } );
	} );

	test( 'no share button without a share menu', async ( { page } ) => {
		await page.goto( '/veranstaltung/2026-11-12-offener-kreis-1001/' );
		await expect( page.locator( '.et_event .et_share' ) ).toBeHidden();
	} );

	test( 'the print button is hidden below 48em and shown above', async ( { page } ) => {
		await page.goto( '/veranstaltung/2026-11-12-offener-kreis-1001/' );
		await page.evaluate( () => {
			const button = document.createElement( 'button' );
			button.className = 'et_print et_hide_mobile';
			button.id = 'et-test-print';
			button.textContent = 'Print';
			document.querySelector( '.et_event' ).appendChild( button );
		} );
		await page.setViewportSize( PHONE );
		await expect( page.locator( '#et-test-print' ) ).toBeHidden();
		await page.setViewportSize( DESKTOP );
		await expect( page.locator( '#et-test-print' ) ).toBeVisible();
	} );
} );
