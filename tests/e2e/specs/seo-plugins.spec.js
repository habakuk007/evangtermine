// Event pages with the real SEO and sitemap plugins from WordPress.org (issues #113, #114, #210). Run with: npm run test:e2e:seo
const { test, expect, expectNoPhpMessages } = require( '../helpers' );

test.use( { setup: { options: { evangtermine_mode: 'json', vid: '952', region: '407' } } } );

const PATH = '/veranstaltung/2026-11-12-offener-kreis-1001/';
const FILES = {
	yoast: 'wordpress-seo/wp-seo.php',
	rankMath: 'seo-by-rank-math/rank-math.php',
	schema: 'schema-and-structured-data-for-wp/structured-data-for-wp.php',
	aioseo: 'all-in-one-seo-pack/all_in_one_seo_pack.php',
	generator: 'google-sitemap-generator/sitemap.php',
	googleNews: 'xml-sitemap-feed/xml-sitemap.php',
};

// Marks the test in which the setup of Rank Math was not done.
const NO_SETUP = '';

async function activate( site, ...files ) {
	const result = await site.call( 'plugins', { active: files.filter( Boolean ), rank_math_setup: ! files.includes( NO_SETUP ) } );
	expect( result.errors ).toEqual( [] );
	expect( result.active.sort() ).toEqual( files.filter( Boolean ).sort() );
}

/** All nodes of all JSON-LD blocks; broken JSON fails the test. */
async function nodes( page ) {
	const texts = await page.locator( 'script[type="application/ld+json"]' ).allTextContents();
	return texts.flatMap( ( text ) => {
		const data = JSON.parse( text );
		return data[ '@graph' ] || [ data ];
	} );
}

function ofType( list, type ) {
	return list.filter( ( node ) => [].concat( node[ '@type' ] ).includes( type ) );
}

test.beforeEach( async ( { site } ) => {
	await site.call( 'event-page' );
} );

test.afterAll( async ( { request } ) => {
	await request.post( '/?et_e2e=plugins', { data: { active: [] } } );
} );

for ( const [ name, files ] of Object.entries( { core: [], 'Yoast SEO': [ FILES.yoast ], 'Rank Math': [ FILES.rankMath ], 'Rank Math without setup': [ FILES.rankMath, NO_SETUP ], 'Schema & Structured Data for WP': [ FILES.schema ], 'Yoast SEO with Schema & Structured Data for WP (#303)': [ FILES.yoast, FILES.schema ], 'Rank Math with Schema & Structured Data for WP (#303)': [ FILES.rankMath, FILES.schema ] } ) ) {
	test( `${ name }: every tag exists once and belongs to the event`, async ( { page, site } ) => {
		await activate( site, ...files );
		const response = await page.goto( PATH );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'x-robots-tag' ] || '' ).not.toContain( 'noindex' );

		const single = {
			'link[rel="canonical"]': [ 'href', new RegExp( `${ PATH }$` ) ],
			'meta[property="og:url"]': [ 'content', new RegExp( `${ PATH }$` ) ],
			'meta[property="og:title"]': [ 'content', 'Offener Kreis' ],
			'meta[property="og:type"]': [ 'content', 'article' ],
		};
		for ( const [ selector, [ attribute, value ] ] of Object.entries( single ) ) {
			await expect( page.locator( selector ), selector ).toHaveCount( 1 );
			await expect( page.locator( selector ), selector ).toHaveAttribute( attribute, value );
		}
		expect( await page.title() ).toContain( 'Offener Kreis' );
		expect( await page.locator( 'title' ).count() ).toBeGreaterThan( 0 );
		await expect( page.locator( 'meta[name="robots"][content*="noindex"]' ) ).toHaveCount( 0 );
		await expect( page.locator( 'meta[property^="article:"]' ) ).toHaveCount( 0 );

		const graph = await nodes( page );
		expect( ofType( graph, 'Event' ) ).toHaveLength( 1 );
		expect( ofType( graph, 'BreadcrumbList' ) ).toHaveLength( 1 );
		expect( ofType( graph, 'Article' ) ).toHaveLength( 0 );
		expect( ofType( graph, 'Event' )[ 0 ].name ).toBe( 'Offener Kreis' );
		const crumbs = ofType( graph, 'BreadcrumbList' )[ 0 ].itemListElement;
		expect( JSON.stringify( crumbs[ crumbs.length - 1 ] ) ).toContain( 'Offener Kreis' );
		await expectNoPhpMessages( page );
	} );

	test( `${ name }: the empty base page and a filtered list are noindex, other pages are not`, async ( { page, site } ) => {
		await activate( site, ...files );
		for ( const url of [ '/veranstaltung/', '/et-veranstalter/?et_q=Chor' ] ) {
			const response = await page.goto( url );
			expect( response.headers()[ 'x-robots-tag' ], url ).toContain( 'noindex' );
			await expect( page.locator( 'meta[name="robots"]' ), url ).toHaveCount( 1 );
			await expect( page.locator( 'meta[name="robots"]' ), url ).toHaveAttribute( 'content', /noindex/ );
		}
		const response = await page.goto( '/et-veranstalter/' );
		expect( response.headers()[ 'x-robots-tag' ] || '' ).not.toContain( 'noindex' );
		await expect( page.locator( 'meta[name="robots"][content*="noindex"]' ) ).toHaveCount( 0 );
	} );
}

for ( const [ name, file, index ] of [ [ 'Yoast SEO', FILES.yoast, '/sitemap_index.xml' ], [ 'Rank Math', FILES.rankMath, '/sitemap_index.xml' ] ] ) {
	test( `${ name }: the sitemap index has the event pages, the page sitemap not the base page`, async ( { request, site } ) => {
		await activate( site, file );
		// The rewrite rules of the SEO plugin.
		await site.call( 'permalinks', { structure: '/%postname%/' } );
		expect( ( await site.call( 'sitemap', { build: true } ) ).built ).toBe( true );

		const overview = await request.get( index );
		expect( overview.status() ).toBe( 200 );
		expect( ( await overview.text() ).match( /evangtermine-events-sitemap\d*\.xml/g ) ).toHaveLength( 1 );

		const events = await ( await request.get( '/evangtermine-events-sitemap.xml' ) ).text();
		expect( events.match( /-(500\d)\//g ) ).toEqual( [ '-5001/', '-5002/', '-5003/' ] );
		expect( events ).toContain( '<lastmod>2026-07-16' );
		const pages = await ( await request.get( '/page-sitemap.xml' ) ).text();
		expect( pages ).toContain( '/et-veranstalter/' );
		expect( pages ).not.toContain( '/veranstaltung/<' );
	} );
}

// Pages of the series (#321): the same tags, but no Event, and a sitemap file of their own.
for ( const [ name, file, sitemap ] of [ [ 'core', '', '/wp-sitemap-evangtermine-series-1.xml' ], [ 'Yoast SEO', FILES.yoast, '/evangtermine-series-sitemap.xml' ], [ 'Rank Math', FILES.rankMath, '/evangtermine-series-sitemap.xml' ] ] ) {
	test( `${ name }: the page of a series has every tag once, without an Event, and is in the sitemap (#321)`, async ( { page, request, site } ) => {
		const path = '/veranstaltung/reihe/kirchenkaffee-952-3001/';
		await site.reset( { options: { evangtermine_mode: 'json', vid: '952', region: '407' }, series: 'dates' } );
		await site.call( 'event-page' );
		await activate( site, ...[ file ].filter( Boolean ) );
		await site.call( 'permalinks', { structure: '/%postname%/' } );
		const response = await page.goto( path );
		expect( response.status() ).toBe( 200 );
		expect( response.headers()[ 'x-robots-tag' ] || '' ).not.toContain( 'noindex' );
		for ( const [ selector, attribute, value ] of [
			[ 'link[rel="canonical"]', 'href', new RegExp( `${ path }$` ) ],
			[ 'meta[property="og:url"]', 'content', new RegExp( `${ path }$` ) ],
			[ 'meta[property="og:title"]', 'content', 'Kirchenkaffee: all dates' ],
			[ 'meta[name="description"]', 'content', /^Next date: .*Gemeindehaus Musterstadt/ ],
		] ) {
			await expect( page.locator( selector ), selector ).toHaveCount( 1 );
			await expect( page.locator( selector ), selector ).toHaveAttribute( attribute, value );
		}
		expect( await page.title() ).toContain( 'Kirchenkaffee: all dates' );
		await expect( page.locator( 'meta[name="robots"][content*="noindex"]' ) ).toHaveCount( 0 );
		const graph = await nodes( page );
		expect( ofType( graph, 'Event' ) ).toHaveLength( 0 );
		const crumbs = ofType( graph, 'BreadcrumbList' );
		expect( crumbs ).toHaveLength( 1 );
		expect( JSON.stringify( crumbs[ 0 ].itemListElement.slice( -1 ) ) ).toContain( '"Kirchenkaffee"' );
		await expectNoPhpMessages( page );

		expect( ( await site.call( 'sitemap', { build: true } ) ).built ).toBe( true );
		const xml = await ( await request.get( sitemap ) ).text();
		expect( xml.match( /<loc>[^<]*\/reihe\/[^<]*<\/loc>/g ) ).toEqual( [ expect.stringContaining( path ) ] );
		expect( xml ).toContain( '<lastmod>2026-07-16' );
	} );
}

/** Reads a sitemap with an XML parser: broken XML fails the test. */
async function readSitemap( page, request, url, root = 'urlset' ) {
	const response = await request.get( url );
	expect( response.status(), url ).toBe( 200 );
	const result = await page.evaluate( ( source ) => {
		const doc = new DOMParser().parseFromString( source, 'application/xml' );
		const error = doc.querySelector( 'parsererror' );
		const value = ( entry, name ) => entry.getElementsByTagName( name )[ 0 ]?.textContent || '';
		return {
			error: error ? error.textContent : '',
			root: doc.documentElement.localName,
			entries: [ ...doc.documentElement.children ].map( ( entry ) => ( { loc: value( entry, 'loc' ), lastmod: value( entry, 'lastmod' ), order: [ ...entry.children ].map( ( child ) => child.localName ) } ) ),
		};
	}, await response.text() );
	expect( result.error, url ).toBe( '' );
	expect( result.root, url ).toBe( root );
	return result.entries;
}

const eventIds = ( entries ) => entries.map( ( entry ) => ( entry.loc.match( /\/veranstaltung\/\d{4}-\d{2}-\d{2}-.*-(\d+)\/$/ ) || [] )[ 1 ] );

// Each sitemap plugin of issue #210: its settings, the index, the files of the events and the sitemap of the pages.
// WordPress Playground redirects `/sitemap.xml` to `/wp-sitemap.xml` before any plugin runs. XML Sitemap & Google News serves its
// index there too; the one of XML Sitemap Generator for Google is read at the address behind its rewrite rule.
const SITEMAPS = {
	'XML Sitemap Generator for Google': { file: FILES.generator, index: '/?xml_sitemap=params=index', files: [ '/evangtermine-events-sitemap.xml', '/evangtermine-events-sitemap2.xml' ], pages: '/page-sitemap.xml' },
	'XML Sitemap & Google News with the sitemap of core': { file: FILES.googleNews, index: '/wp-sitemap.xml', files: [ '/wp-sitemap-evangtermine-events-1.xml', '/wp-sitemap-evangtermine-events-2.xml' ], pages: '/wp-sitemap-posts-page-1.xml' },
	'XML Sitemap & Google News with its own sitemap': { file: FILES.googleNews, server: 'plugin', index: '/sitemap.xml', files: [ '/sitemap-custom-evangtermine-events.xml', '/sitemap-custom-evangtermine-events-2.xml' ], pages: '/sitemap-posttype-page.xml' },
};

for ( const [ name, sitemap ] of Object.entries( SITEMAPS ) ) {
	test( `${ name }: every event is in the sitemap exactly once (#210)`, async ( { page, request, site } ) => {
		const events = ( entries ) => entries.map( ( entry ) => new URL( entry.loc ).pathname ).filter( ( path ) => path.includes( 'evangtermine' ) );
		await activate( site, sitemap.file );
		await site.call( 'plugins', { active: [ sitemap.file ], xmlsf_server: sitemap.server } );
		// The rewrite rules of the sitemap plugin.
		await site.call( 'permalinks', { structure: '/%postname%/' } );
		expect( ( await site.call( 'sitemap', { build: true } ) ).built ).toBe( true );

		expect( events( await readSitemap( page, request, sitemap.index, 'sitemapindex' ) ) ).toEqual( [ sitemap.files[ 0 ] ] );
		const entries = await readSitemap( page, request, sitemap.files[ 0 ] );
		expect( eventIds( entries ) ).toEqual( [ '5001', '5002', '5003' ] );
		for ( const entry of entries ) {
			expect( entry.lastmod ).toMatch( /^2026-07-16T13:49:00/ );
			expect( entry.order.slice( 0, 2 ) ).toEqual( [ 'loc', 'lastmod' ] );
		}
		// The base page alone is noindex.
		const pages = ( await readSitemap( page, request, sitemap.pages ) ).map( ( entry ) => new URL( entry.loc ).pathname );
		expect( pages ).toContain( '/et-veranstalter/' );
		expect( pages.filter( ( path ) => path.startsWith( '/veranstaltung/' ) ) ).toEqual( [] );

		// More events than fit into one file.
		await site.call( 'plugins', { active: [ sitemap.file ], xmlsf_server: sitemap.server, sitemap_limit: 2 } );
		expect( events( await readSitemap( page, request, sitemap.index, 'sitemapindex' ) ) ).toEqual( sitemap.files );
		expect( eventIds( await readSitemap( page, request, sitemap.files[ 0 ] ) ) ).toEqual( [ '5001', '5002' ] );
		expect( eventIds( await readSitemap( page, request, sitemap.files[ 1 ] ) ) ).toEqual( [ '5003' ] );
	} );
}

test( 'XML Sitemap & Google News with its own sitemap: the sitemap of core stays off (#210)', async ( { request, site } ) => {
	await activate( site, FILES.googleNews );
	await site.call( 'plugins', { active: [ FILES.googleNews ], xmlsf_server: 'plugin' } );
	await site.call( 'permalinks', { structure: '/%postname%/' } );
	const robots = await ( await request.get( '/?robots=1' ) ).text();
	expect( robots.match( /^Sitemap: .*$/gm ) ).toEqual( [ expect.stringMatching( /\/sitemap\.xml$/ ) ] );
} );

test( 'Schema & Structured Data for WP: its output on other pages stays (#303)', async ( { page, site } ) => {
	await activate( site, FILES.yoast, FILES.schema );
	await page.goto( '/et-veranstalter/' );
	await expect( page.locator( 'script.saswp-schema-markup-output' ) ).toHaveCount( 1 );
	const graph = await nodes( page );
	expect( ofType( graph, 'BreadcrumbList' ) ).toHaveLength( 1 );
	expect( ofType( graph, 'Event' ) ).toHaveLength( 0 );
} );

test( 'All in One SEO (not supported): no second set of tags, noindex and a notice that can be dismissed', async ( { page, site } ) => {
	await activate( site, FILES.aioseo );
	const response = await page.goto( PATH );
	expect( response.status() ).toBe( 200 );
	expect( response.headers()[ 'x-robots-tag' ] ).toContain( 'noindex' );
	await expect( page.locator( 'meta[name="robots"][content*="noindex"]' ) ).toHaveCount( 1 );
	expect( ofType( await nodes( page ), 'Event' ) ).toHaveLength( 0 );

	// The first visit of the administration goes to the setup wizard of All in One SEO.
	await page.goto( '/wp-admin/' );
	await page.goto( '/wp-admin/options-general.php?page=options.php' );
	const notice = page.locator( '#et_seo_notice' );
	await expect( notice ).toContainText( 'All in One SEO' );
	await notice.getByRole( 'link', { name: 'Dismiss this notice' } ).click();
	await expect( page.locator( '#et_seo_notice' ) ).toHaveCount( 0 );
} );
