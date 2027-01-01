// Sitemap of the event pages in WordPress core (issue #115). Yoast SEO and Rank Math: seo-plugins.spec.js.
const { test, expect, wpBefore } = require( '../helpers' );

test.use( { setup: { options: { evangtermine_mode: 'json', vid: '952', region: '407' } } } );

const FILE = '/wp-sitemap-evangtermine-events-1.xml';

test( 'the background job fills the sitemap; the request itself never asks the calendar', async ( { page, request, site } ) => {
	await site.call( 'event-page' );

	// Nothing stored yet: no waiting for the calendar, the job is planned.
	expect( ( await request.get( FILE ) ).status() ).toBe( 404 );
	expect( ( await site.call( 'sitemap' ) ).planned ).toBe( true );

	expect( ( await site.call( 'sitemap', { build: true } ) ).built ).toBe( true );
	const response = await request.get( FILE );
	expect( response.status() ).toBe( 200 );
	const xml = await response.text();
	// Upcoming events of the year and the later highlight, not the later event without a highlight.
	expect( xml.match( /-(500\d)\//g ) ).toEqual( [ '-5001/', '-5002/', '-5003/' ] );
	expect( xml ).toContain( '/veranstaltung/' );
	expect( xml ).toContain( '<lastmod>2026-07-16' );
	expect( await ( await request.get( '/wp-sitemap.xml' ) ).text() ).toContain( FILE );

	// "Clear cache" keeps the set.
	await site.call( 'clear-all' );
	expect( ( await request.get( FILE ) ).status() ).toBe( 200 );

	// The base page alone is noindex, so the page sitemap leaves it out.
	const pages = await ( await request.get( '/wp-sitemap-posts-page-1.xml' ) ).text();
	expect( pages ).toContain( '/et-veranstalter/' );
	expect( pages ).not.toContain( '/veranstaltung/<' );

	// Three requests per alternative of the scope (two for the events, one for the past dates of the series), only from the job. Only the job asks with `pageID`: a mini calendar of the
	// test before can still be waiting for its month.
	await page.goto( '/veranstaltung/' );
	expect( ( await site.requests( page, { module: 'json' } ) ).filter( ( entry ) => entry.query.end && entry.query.pageID ) ).toHaveLength( 3 );
} );

test( 'without event pages there is no event sitemap', async ( { request, site } ) => {
	await site.reset( { options: { evangtermine_mode: 'compat', vid: '952' } } );
	const response = await request.get( FILE );
	// WordPress 5.8 answers an unknown sitemap with the start page.
	expect( response.status() ).toBe( wpBefore( 5, 9 ) ? 200 : 404 );
	expect( await response.text() ).not.toContain( '<urlset' );
	expect( await ( await request.get( '/wp-sitemap.xml' ) ).text() ).not.toContain( 'evangtermine' );
} );
