// Upgrade of a 3.x site to 4.0 (issue #123). A site of 3.4 has no stored mode; 3.8 has one only if an admin chose it.
//
// Test site: pages with shortcodes for region 407 and others, a widget for region 407.
const { test, expect, visit, openExperts } = require( '../helpers' );

const NOTICE = '#evangtermine_upgrade_notice';
const LINK = '.et_content_row a.et_link_title';

async function upgrade( page, site, options ) {
	await site.reset( { options, upgrade: true } );
	await visit( page, '/wp-admin/' );
	return site.call( 'upgrade-state' );
}

test( 'a site without a chosen mode is switched; the notice leads back to the 3.x output', async ( { page, site } ) => {
	// Before the upgrade: output of 3.x.
	await site.reset( { options: { vid: '', region: '407' } } );
	await visit( page, '/et-veranstalter/' );
	const before = await page.locator( '#et_container' ).innerHTML();

	const state = await upgrade( page, site, { vid: '', region: '407' } );
	expect( state ).toMatchObject( { mode: 'json', page: 'ok' } );
	// The global settings are the scope, nothing is stored.
	expect( state.scope ).toBeFalsy();
	await expect( page.locator( NOTICE ) ).toHaveCount( 1 );
	await expect( page.locator( '#evangtermine_mode_notice' ) ).toHaveCount( 0 );

	await visit( page, '/et-veranstalter/' );
	const href = await page.locator( LINK ).first().getAttribute( 'href' );
	expect( new URL( href ).pathname ).toMatch( /^\/veranstaltung\/\d{4}-\d{2}-\d{2}-.*\/$/ );
	expect( ( await page.request.get( href ) ).status() ).toBe( 200 );

	await visit( page, '/wp-admin/' );
	await page.locator( `${ NOTICE } a[href*="et_upgrade_back"]` ).click();
	await expect( page.locator( NOTICE ) ).toHaveCount( 0 );
	expect( ( await site.call( 'upgrade-state' ) ).mode ).toBe( 'compat' );
	await visit( page, '/et-veranstalter/' );
	expect( await page.locator( '#et_container' ).innerHTML() ).toBe( before );
} );

test( 'the upgrade in a cron job keeps the addresses of the events when the rules are rebuilt in the same request', async ( { page, site } ) => {
	await site.reset( { options: { vid: '', region: '407' }, upgrade: true } );
	await page.request.get( '/wp-cron.php?doing_wp_cron' );
	expect( await site.call( 'upgrade-state' ) ).toMatchObject( { mode: 'json', page: 'ok' } );
	await visit( page, '/et-veranstalter/' );
	const href = await page.locator( LINK ).first().getAttribute( 'href' );
	expect( new URL( href ).pathname ).toMatch( /^\/veranstaltung\// );
	expect( ( await page.request.get( href ) ).status() ).toBe( 200 );
} );

for ( const [ name, options ] of Object.entries( {
	'the compatibility mode was stored': { evangtermine_mode: 'compat', vid: '952' },
	'the notice about the mode was dismissed': { evangtermine_mode_notice_dismissed: '1', vid: '952' },
} ) ) {
	test( `the compatibility mode stays: ${ name }`, async ( { page, site } ) => {
		const state = await upgrade( page, site, options );
		expect( state.mode ).toBe( 'compat' );
		await expect( page.locator( `${ NOTICE } a[href*="#et_option_mode"]` ) ).toHaveCount( 1 );
		await page.locator( `${ NOTICE } a[href*="et_upgrade_dismiss"]` ).click();
		await expect( page.locator( NOTICE ) ).toHaveCount( 0 );
	} );
}

test( 'an empty scope is filled in from shortcodes and widgets, and the notice names the values', async ( { page, site } ) => {
	await site.call( 'page', { slug: 'et-upgrade-vid', content: '[et_teaser vid="777"]' } );
	const state = await upgrade( page, site, { vid: '', region: '' } );
	expect( state.mode ).toBe( 'json' );
	const rows = Object.values( state.scope );
	expect( rows.length ).toBeGreaterThan( 0 );
	expect( rows.some( ( row ) => '777' === row.vid || String( row.vid ).split( ',' ).includes( '777' ) ) ).toBe( true );
	expect( rows.some( ( row ) => String( row.region ).split( ',' ).includes( '407' ) ) ).toBe( true );
	expect( JSON.stringify( rows ) ).not.toContain( 'all' );
	await expect( page.locator( NOTICE ) ).toContainText( '777' );
	await expect( page.locator( NOTICE ) ).toContainText( '407' );

	// Both lists link to event pages.
	for ( const url of [ '/et-upgrade-vid/', '/et-veranstalter/' ] ) {
		await visit( page, url );
		await expect( page.locator( LINK ).first(), url ).toHaveAttribute( 'href', /\/veranstaltung\/\d{4}-/ );
	}
	await site.call( 'page', { slug: 'et-upgrade-vid', content: 'empty' } );
} );

test( 'the upgrade runs once', async ( { page, site } ) => {
	await upgrade( page, site, { vid: '952' } );
	await page.locator( `${ NOTICE } a[href*="et_upgrade_back"]` ).click();
	await visit( page, '/wp-admin/' );
	await expect( page.locator( NOTICE ) ).toHaveCount( 0 );
	expect( ( await site.call( 'upgrade-state' ) ).mode ).toBe( 'compat' );
} );

test( 'the character encoding is hidden in the JSON mode and keeps its value', async ( { page, site } ) => {
	await site.reset( { options: { evangtermine_mode: 'json', vid: '952', encoding: 'latin1' } } );
	await openExperts( page );
	await visit( page, '/wp-admin/options-general.php?page=options.php' );
	await expect( page.locator( '[name="encoding"]' ) ).toHaveCount( 0 );
	await page.locator( '[name="evangtermine_mode"]' ).selectOption( 'compat' );
	await page.locator( '#submit' ).click();
	await expect( page.locator( '[name="encoding"]' ) ).toHaveValue( 'latin1' );
} );
