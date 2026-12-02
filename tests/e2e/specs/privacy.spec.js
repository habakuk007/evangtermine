// Suggested privacy policy text (issue #144): Settings > Privacy > Policy Guide.
const { test, expect, visit } = require( '../helpers' );

const GUIDE = '/wp-admin/options-privacy.php?tab=policyguide';

async function policyText( page ) {
	await visit( page, GUIDE );
	// The plugin's section of the guide: the heading carries the plugin name.
	const section = page.locator( '.privacy-settings-accordion-panel, .privacy-text-section' ).filter( { hasText: 'Suggested text:' } ).filter( { hasText: 'Evangelische Termine' } ).first();
	await expect( section ).toHaveCount( 1 );
	return section;
}

test.describe( 'privacy policy guide', () => {
	test( 'shows the suggested text with the default host and the link to the operator', async ( { page } ) => {
		const section = await policyText( page );
		await expect( section ).toContainText( 'Your IP address is not passed on' );
		await expect( section ).toContainText( 'sets no cookies' );
		await expect( section.locator( 'code', { hasText: 'www.evangelische-termine.de' } ).first() ).toBeAttached();
		await expect( section.locator( 'a[href="https://www.evangelische-termine.de/datenschutz"]' ) ).toHaveCount( 1 );
	} );

	test.describe( 'with another host', () => {
		test.use( { setup: { options: { ethost: 'calendar.example.org' } } } );

		test( 'names the configured host', async ( { page } ) => {
			const section = await policyText( page );
			await expect( section.locator( 'code', { hasText: 'calendar.example.org' } ).first() ).toBeAttached();
			await expect( section.locator( 'code', { hasText: 'www.evangelische-termine.de' } ) ).toHaveCount( 0 );
			await expect( section.locator( 'a[href="https://calendar.example.org/datenschutz"]' ) ).toHaveCount( 1 );
			await expect( section ).not.toContainText( 'spacenet' );
		} );
	} );
} );
