// Translations on a German site (issue #227): the language pack of WordPress.org can be older than the plugin. The
// bundled languages/*.mo fills the gaps, the pack wins for the strings it has.
const { test, expect, visit, wpBefore } = require( '../helpers' );

const LIST = '/et-filters-all/';
const UNAVAILABLE = 'The events are currently not available. Please try again later.';

// An outdated pack: it knows "Search" only, the strings of the filter form of 3.7 are missing.
const OUTDATED = { Search: 'Suche (Sprachpaket)' };

async function expectGermanForm( page, searchLabel ) {
	const form = page.locator( 'form.et_filter_form' );
	await expect( form.locator( 'legend' ).first() ).toHaveText( 'Veranstaltungen filtern' );
	await expect( form.locator( 'label[for="et_f_et_month"]' ) ).toHaveText( 'Monat' );
	await expect( form.locator( 'label[for="et_f_et_q"]' ) ).toHaveText( searchLabel );
	await expect( form.locator( 'label[for="et_f_et_type"]' ) ).toHaveText( 'Kategorie' );
	await expect( form.locator( 'label[for="et_f_et_people"]' ) ).toHaveText( 'Zielgruppe' );
	await expect( form.locator( 'button.et_filter_submit' ) ).toHaveText( 'Veranstaltungen anzeigen' );
}

for ( const { locale, format, unavailable } of [
	{ locale: 'de_DE', format: 'mo', unavailable: 'Bitte versuche es später erneut.' },
	// Language packs as .php files exist since WordPress 6.5.
	{ locale: 'de_DE_formal', format: wpBefore( 6, 5 ) ? 'mo' : 'php', unavailable: 'Bitte versuchen Sie es später erneut.' },
] ) {
	test.describe( locale, () => {
		test.use( { setup: { locale, options: { evangtermine_mode: 'json' } } } );

		test( 'without strings in a language pack the bundled translations are used', async ( { page } ) => {
			await visit( page, LIST );
			await expectGermanForm( page, 'Suche' );
		} );

		test( `an outdated language pack (.${ format }) wins for its strings, the rest is German`, async ( { page, site } ) => {
			await site.call( 'language-pack', { locale, format, messages: OUTDATED } );
			await visit( page, LIST );
			await expectGermanForm( page, 'Suche (Sprachpaket)' );
		} );

		test( 'a current language pack wins over the bundled translations', async ( { page, site } ) => {
			const messages = {
				'Show events': 'Termine zeigen (Sprachpaket)',
				'Filter events': 'Termine filtern (Sprachpaket)',
			};
			await site.call( 'language-pack', { locale, format, messages } );
			await visit( page, LIST );
			const form = page.locator( 'form.et_filter_form' );
			await expect( form.locator( 'button.et_filter_submit' ) ).toHaveText( messages[ 'Show events' ] );
			await expect( form.locator( 'legend' ).first() ).toHaveText( messages[ 'Filter events' ] );
		} );

		test( 'the pack keeps priority after switching the locale and back', async ( { site } ) => {
			await site.call( 'language-pack', { locale, format, messages: OUTDATED } );
			const results = await site.call( 'translate', {
				originals: [ 'Search', 'Month', UNAVAILABLE ],
				switch: [ 'en_US', null ],
			} );
			expect( results[ 0 ].Search ).toBe( 'Suche (Sprachpaket)' );
			expect( results[ 0 ].Month ).toBe( 'Monat' );
			expect( results[ 0 ][ UNAVAILABLE ] ).toContain( unavailable );
			expect( results[ 1 ].Month ).toBe( 'Month' );
			expect( results[ 2 ] ).toEqual( results[ 0 ] );
			expect( await site.phpMessages() ).toEqual( [] );
		} );
	} );
}

test.describe( 'English site', () => {
	test.use( { setup: { options: { evangtermine_mode: 'json' } } } );

	test( 'stays English; switching to German uses the bundled translations behind the pack', async ( { page, site } ) => {
		await visit( page, LIST );
		await expect( page.locator( 'form.et_filter_form button.et_filter_submit' ) ).toHaveText( 'Show events' );

		await site.call( 'language-pack', { locale: 'de_DE', format: 'mo', messages: OUTDATED } );
		const results = await site.call( 'translate', { originals: [ 'Search', 'Month' ], switch: [ 'de_DE', null ] } );
		expect( results ).toEqual( [
			{ Search: 'Search', Month: 'Month' },
			{ Search: 'Suche (Sprachpaket)', Month: 'Monat' },
			{ Search: 'Search', Month: 'Month' },
		] );
		expect( await site.phpMessages() ).toEqual( [] );
	} );
} );
