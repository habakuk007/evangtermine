// Cache settings, diagnostics and the "Clear cache" button on the options page (issue #109).
const { test, expect, visit, openExperts } = require( '../helpers' );

const OPTIONS_PAGE = '/wp-admin/options-general.php?page=options.php';

test.beforeEach( async ( { page } ) => {
	await openExperts( page );
	// The page asks for the name of the organizer afterwards (#341), which adds entries to the cache that is counted here.
	await page.route( /action=evangtermine_names/, ( route ) => route.abort() );
} );

function row( page, label ) {
	return page.locator( '#et_cache_diagnostics ~ table tr' ).filter( { has: page.locator( 'th', { hasText: label } ) } );
}

test.describe( 'cache settings and diagnostics', () => {
	test( 'the cache durations have labels, descriptions and defaults', async ( { page } ) => {
		await visit( page, OPTIONS_PAGE );

		const list = page.getByLabel( 'Cache duration of event lists' );
		const event = page.getByLabel( 'Cache duration of single events' );
		await expect( list ).toHaveValue( '15' );
		await expect( event ).toHaveValue( '60' );
		await expect( list ).toHaveAttribute( 'type', 'number' );
		await expect( list ).toHaveAttribute( 'aria-describedby', 'et_option_ttl_list_description' );
		await expect( page.locator( '#et_option_ttl_list_description' ) ).toContainText( '1 to 1440 minutes' );
		await expect( page.getByRole( 'heading', { level: 3, name: 'Cache diagnostics' } ) ).toBeVisible();
		await expect( page.getByRole( 'button', { name: 'Clear cache' } ) ).toBeVisible();
	} );

	test( 'the cache durations are saved and validated', async ( { page } ) => {
		await visit( page, OPTIONS_PAGE );
		await page.getByLabel( 'Cache duration of event lists' ).fill( '30' );
		await page.getByLabel( 'Cache duration of single events' ).fill( '120' );
		await page.locator( '#submit' ).click();
		await expect( page.locator( '#setting-error-settings_updated' ) ).toBeVisible();
		await expect( page.getByLabel( 'Cache duration of event lists' ) ).toHaveValue( '30' );
		await expect( page.getByLabel( 'Cache duration of single events' ) ).toHaveValue( '120' );

		// The browser limits the input, the server does too (the value is sent without the checks of the browser).
		await page.getByLabel( 'Cache duration of event lists' ).evaluate( ( input ) => {
			input.removeAttribute( 'max' );
			input.value = '5000';
		} );
		await page.locator( '#submit' ).click();
		await expect( page.locator( '.notice-warning, .settings-error' ).filter( { hasText: 'between 1 and 1440 minutes' } ).first() ).toBeVisible();
		await expect( page.getByLabel( 'Cache duration of event lists' ) ).toHaveValue( '1440' );
	} );

	test( 'shows entries, size, hits and misses, and the last error', async ( { page, site } ) => {
		await visit( page, OPTIONS_PAGE );
		await expect( row( page, 'Total' ) ).toContainText( '0 entries' );
		await expect( row( page, 'Persistent object cache' ) ).toContainText( 'no' );
		await expect( row( page, 'Last cleared' ) ).toContainText( 'never' );
		await expect( row( page, 'Last error' ) ).toContainText( 'none' );

		await site.call( 'cache-seed', { error: 503 } );
		await visit( page, OPTIONS_PAGE );
		await expect( row( page, 'Event lists' ) ).toContainText( '1 entry' );
		await expect( row( page, 'Single events' ) ).toContainText( '2 entries' );
		await expect( row( page, 'Total' ) ).toContainText( '3 entries' );
		await expect( row( page, 'Newest entry' ) ).toContainText( 'ago' );
		await expect( row( page, 'Hits and misses' ) ).toContainText( '1 hits, 1 misses' );
		await expect( row( page, 'Last successful fetch' ) ).toContainText( 'ago' );
		await expect( row( page, 'Last error' ) ).toContainText( 'HTTP status 503' );
	} );

	test( 'the button clears the data and fires the action', async ( { page, site } ) => {
		await site.call( 'cache-seed' );
		const before = await site.call( 'cache-state' );
		expect( before.entries ).toBeGreaterThan( 0 );

		await visit( page, OPTIONS_PAGE );
		await page.getByRole( 'button', { name: 'Clear cache' } ).click();

		await expect( page.locator( '.notice-success' ).filter( { hasText: 'The cache was cleared.' } ) ).toBeVisible();
		// WordPress removes the parameter of the notice from the address after load.
		await expect( page ).not.toHaveURL( /et_cache_cleared/ );
		const state = await site.call( 'cache-state' );
		expect( state.entries ).toBe( 0 );
		expect( state.fired ).toBe( 1 );
		// The generation is part of every cache key: a clear makes older entries unreachable.
		expect( state.gen ).toBeGreaterThan( before.gen );
		await expect( row( page, 'Total' ) ).toContainText( '0 entries' );
		await expect( row( page, 'Hits and misses' ) ).toContainText( '0 hits, 0 misses' );
		await expect( row( page, 'Last cleared' ) ).toContainText( 'no page cache purged' );
		await expect( row( page, 'External flush detected' ) ).toHaveCount( 0 );
	} );

	test( 'the notice does not show again after a reload or after saving', async ( { page } ) => {
		const notice = page.locator( '.notice-success' ).filter( { hasText: 'The cache was cleared.' } );
		await visit( page, OPTIONS_PAGE );

		await page.getByRole( 'button', { name: 'Clear cache' } ).click();
		await expect( notice ).toBeVisible();
		await expect( page ).not.toHaveURL( /et_cache_cleared/ );
		await page.reload();
		await expect( page.getByRole( 'button', { name: 'Clear cache' } ) ).toBeVisible();
		await expect( notice ).toHaveCount( 0 );

		// Save right after clearing: the referer of the form must not carry the parameter.
		await page.getByRole( 'button', { name: 'Clear cache' } ).click();
		await expect( notice ).toBeVisible();
		await page.locator( '#submit' ).click();
		await expect( page.locator( '#setting-error-settings_updated' ) ).toBeVisible();
		await expect( page ).not.toHaveURL( /et_cache_cleared/ );
		await expect( notice ).toHaveCount( 0 );
	} );

	test( 'the button works with the keyboard', async ( { page, site } ) => {
		await site.call( 'cache-seed' );
		await visit( page, OPTIONS_PAGE );
		await page.locator( '#et_clear_cache' ).focus();
		await page.keyboard.press( 'Enter' );
		await expect( page.locator( '.notice-success' ).filter( { hasText: 'The cache was cleared.' } ) ).toBeVisible();
		expect( ( await site.call( 'cache-state' ) ).entries ).toBe( 0 );
	} );

	test( 'a request without the nonce does not clear the cache', async ( { page, site, request } ) => {
		await site.call( 'cache-seed' );
		await visit( page, OPTIONS_PAGE );
		const cookies = await page.context().cookies();
		const response = await request.post( '/wp-admin/admin-post.php', {
			form: { action: 'evangtermine_clear_cache', evangtermine_clear_cache_nonce: 'wrong' },
			headers: { Cookie: cookies.map( ( cookie ) => `${ cookie.name }=${ cookie.value }` ).join( '; ' ) },
			failOnStatusCode: false,
		} );
		expect( response.status() ).toBe( 403 );
		expect( ( await site.call( 'cache-state' ) ).entries ).toBeGreaterThan( 0 );
	} );

	test( 'a flush by another plugin is shown', async ( { page, site } ) => {
		await site.call( 'cache-seed' );
		await visit( page, OPTIONS_PAGE );
		await expect( row( page, 'Total' ) ).toContainText( '3 entries' );

		await site.call( 'cache-flush-external' );
		await visit( page, OPTIONS_PAGE );
		await expect( row( page, 'External flush detected' ) ).toBeVisible();
		await expect( row( page, 'Total' ) ).toContainText( '0 entries' );
	} );
} );
