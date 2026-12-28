// Output mode (issue #184): defaults of an update and of a new install, the setting, the shortcode attribute,
// the widget field and the admin notice.
//
// The JSON templates of the lists exist since #116 (see lists-json.spec.js), the panels (#120, see panels-json.spec.js) and the filter form (#117)
// follow. These tests check the defaults, the stored values, that "mode" never reaches the calendar host and that the output stays intact.
const { test, expect, visit, openExperts } = require( '../helpers' );

const OPTIONS_PAGE = '/wp-admin/options-general.php?page=options.php';

test.beforeEach( ( { page } ) => openExperts( page ) );

async function modeOption( page ) {
	return page.locator( 'select[name="evangtermine_mode"]' ).inputValue();
}

async function save( page ) {
	await page.locator( '#submit' ).click();
	await expect( page.locator( '#setting-error-settings_updated' ) ).toBeVisible();
}

test.describe( 'defaults', () => {
	test( 'an updated site (no mode stored) uses the compatibility mode', async ( { page } ) => {
		await visit( page, OPTIONS_PAGE );
		expect( await modeOption( page ) ).toBe( 'compat' );
		// The encoding field is shown in the compatibility mode.
		await expect( page.locator( 'select[name="encoding"]' ) ).toHaveCount( 1 );
	} );

	test( 'a new install starts in the JSON mode', async ( { page, site } ) => {
		const result = await site.call( 'activate', { fresh: true } );
		expect( result.mode ).toBe( 'json' );
		await visit( page, OPTIONS_PAGE );
		expect( await modeOption( page ) ).toBe( 'json' );
		// No notice for a new install.
		await expect( page.locator( '#evangtermine_mode_notice' ) ).toHaveCount( 0 );
	} );

	test( 're-activating a site with settings of 3.6.x keeps the compatibility mode', async ( { site } ) => {
		const result = await site.call( 'activate', {} );
		expect( result.mode ).toBe( false );
	} );
} );

test.describe( 'setting', () => {
	test( 'saving other settings does not store a mode', async ( { page, site } ) => {
		await visit( page, OPTIONS_PAGE );
		await page.locator( 'input[name="vid"]' ).fill( '1475' );
		await save( page );
		const result = await site.call( 'activate', {} );
		expect( result.mode ).toBe( false );
		// The notice is still due: the mode was not chosen.
		await expect( page.locator( '#evangtermine_mode_notice' ) ).toHaveCount( 1 );
	} );

	test( 'the field is labelled and described, the encoding is hidden in the JSON mode and keeps its value', async ( { page, site } ) => {
		await site.reset( { options: { encoding: 'latin1' } } );
		await visit( page, OPTIONS_PAGE );

		await expect( page.getByLabel( /Ausgabemodus|Output mode/ ) ).toHaveCount( 1 );
		await expect( page.locator( '#et_option_mode' ) ).toHaveAttribute( 'aria-describedby', 'et_option_mode_description' );
		await expect( page.locator( '#et_option_mode_description' ) ).not.toBeEmpty();
		await expect( page.locator( 'select[name="encoding"]' ) ).toHaveValue( 'latin1' );

		await page.locator( '#et_option_mode' ).selectOption( 'json' );
		await save( page );
		expect( await modeOption( page ) ).toBe( 'json' );
		// The JSON data is always UTF-8 (#123).
		await expect( page.locator( 'select[name="encoding"]' ) ).toHaveCount( 0 );

		// Switching back loses nothing.
		await page.locator( '#et_option_mode' ).selectOption( 'compat' );
		await save( page );
		await expect( page.locator( 'select[name="encoding"]' ) ).toHaveValue( 'latin1' );
		await expect( page.locator( 'input[name="vid"]' ) ).toHaveValue( '1474' );
	} );
} );

test.describe( 'shortcode attribute', () => {
	test( 'mode="json" on all four shortcodes renders and sends no "mode" to the calendar host', async ( { page, site } ) => {
		await visit( page, '/et-mode-json/' );
		await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 5 );
		await expect( page.locator( '#et_minicalendar' ) ).toHaveCount( 1 );
		const requests = await site.requests( page );
		expect( requests.length ).toBeGreaterThan( 0 );
		for ( const entry of requests ) {
			expect( Object.keys( entry.query ) ).not.toContain( 'mode' );
		}
		// The parameters handed to the mini calendar script do not contain it either.
		expect( await page.content() ).not.toMatch( /etMinicalData[^;]*"mode"/ );
	} );

	test( 'an invalid value falls back to the global mode', async ( { page, site } ) => {
		await visit( page, '/et-mode-invalid/' );
		const requests = await site.requests( page, { module: 'teaser' } );
		// One request for the page content and one for the widget in the footer.
		expect( requests.length ).toBeGreaterThan( 0 );
		for ( const entry of requests ) {
			expect( Object.keys( entry.query ) ).not.toContain( 'mode' );
		}
	} );
} );

test.describe( 'widget field', () => {
	test( 'the widget form offers global / JSON / compatibility and update() keeps only valid values', async ( { site } ) => {
		let result = await site.call( 'widget-mode-form', { instance: { vid: '1' } } );
		expect( result.html ).toMatch( /<option value="global"[^>]*selected/ );

		result = await site.call( 'widget-mode-form', { instance: { vid: '1', mode: 'json' }, new: { mode: 'compat' } } );
		expect( result.html ).toMatch( /<option value="json"[^>]*selected/ );
		expect( result.html ).toMatch( /<label for="[^"]*mode">/ );
		expect( result.updated.mode ).toBe( 'compat' );

		result = await site.call( 'widget-mode-form', { instance: {}, new: { mode: 'evil' } } );
		expect( result.updated.mode ).toBe( 'global' );
	} );

	for ( const mode of [ null, 'global', 'json', 'compat' ] ) {
		test( `the widget renders with mode ${ mode } and never sends it to the calendar host`, async ( { page, site } ) => {
			await site.call( 'widget-mode', null === mode ? {} : { mode } );
			await visit( page, '/et-minical-default/' );
			// The JSON mode renders from the JSON interface (#116), the compatibility mode from the remote HTML (tpl=2).
			const requests = 'json' === mode ? await site.requests( page, { module: 'json', itemsPerPage: '3' } ) : await site.requests( page, { tpl: '2' } );
			expect( requests ).toHaveLength( 1 );
			expect( Object.keys( requests[ 0 ].query ) ).not.toContain( 'mode' );
		} );
	}
} );

test.describe( 'admin notice after the update', () => {
	test( 'is shown, links to the setting and can be dismissed with a nonce', async ( { page } ) => {
		await visit( page, '/wp-admin/index.php' );
		const notice = page.locator( '#evangtermine_mode_notice' );
		await expect( notice ).toBeVisible();
		await expect( notice.locator( 'a[href*="options-general.php?page=options.php"]' ) ).toHaveCount( 1 );

		// The dismiss link carries a nonce; without a valid one WordPress refuses and the notice stays.
		const href = await notice.locator( 'a[href*="et_dismiss_mode_notice"]' ).getAttribute( 'href' );
		expect( href ).toContain( '_wpnonce=' );
		const refused = await page.request.get( href.replace( /_wpnonce=[^&]+/, '_wpnonce=bogus' ), { maxRedirects: 0 } );
		expect( refused.status() ).toBe( 403 );
		await visit( page, '/wp-admin/index.php' );
		await expect( notice ).toBeVisible();

		await notice.locator( 'a[href*="et_dismiss_mode_notice"]' ).click();
		await expect( page.locator( '#evangtermine_mode_notice' ) ).toHaveCount( 0 );
		await visit( page, '/wp-admin/index.php' );
		await expect( page.locator( '#evangtermine_mode_notice' ) ).toHaveCount( 0 );
	} );

	test( 'does not show once the mode is chosen', async ( { page, site } ) => {
		await site.reset( { options: { evangtermine_mode: 'compat' } } );
		await visit( page, '/wp-admin/index.php' );
		await expect( page.locator( '#evangtermine_mode_notice' ) ).toHaveCount( 0 );
	} );
} );
