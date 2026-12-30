// Event pages with the real SEO plugins from WordPress.org (issues #113, #114). Run with: npm run test:e2e:seo
const { test, expect, expectNoPhpMessages } = require( '../helpers' );

test.use( { setup: { options: { evangtermine_mode: 'json', vid: '952', region: '407' } } } );

const PATH = '/veranstaltung/2026-11-12-offener-kreis-1001/';
const FILES = {
	yoast: 'wordpress-seo/wp-seo.php',
	rankMath: 'seo-by-rank-math/rank-math.php',
	schema: 'schema-and-structured-data-for-wp/structured-data-for-wp.php',
	aioseo: 'all-in-one-seo-pack/all_in_one_seo_pack.php',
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
		expect( await overview.text() ).toContain( '/evangtermine-events-sitemap.xml' );

		const events = await ( await request.get( '/evangtermine-events-sitemap.xml' ) ).text();
		expect( events.match( /-(500\d)\//g ) ).toEqual( [ '-5001/', '-5002/', '-5003/' ] );
		expect( events ).toContain( '<lastmod>2026-07-16' );
		const pages = await ( await request.get( '/page-sitemap.xml' ) ).text();
		expect( pages ).toContain( '/et-veranstalter/' );
		expect( pages ).not.toContain( '/veranstaltung/<' );
	} );
}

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
