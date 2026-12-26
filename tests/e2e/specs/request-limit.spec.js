// One limit per site for requests that visitors can trigger at will (issue #271): searches and filters of the lists.
// The limit of the event pages is tested in event-page.spec.js.
const { test, expect, visit } = require( '../helpers' );

test.use( { setup: { event_pages: false, options: { evangtermine_mode: 'json' } } } );

const LIST = '/et-veranstalter/';
const MESSAGE = '.et_veranstalter .et_limited';

function searches( requests ) {
	return requests.filter( ( entry ) => entry.query.q ).length;
}

test( 'above the limit a new search shows a message and sends no request; cached results and the plain list stay', async ( { page, site } ) => {
	await visit( page, `${ LIST }?et_q=Chor` );
	await expect( page.locator( MESSAGE ) ).toHaveCount( 0 );
	const before = searches( await site.requests( page ) );
	expect( before ).toBeGreaterThan( 0 );

	await site.config( { cold_limit: 0 } );
	await visit( page, `${ LIST }?et_q=Orgel` );
	await expect( page.locator( MESSAGE ) ).toHaveText( /Too many requests|Zu viele Anfragen/ );
	await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 0 );
	expect( searches( await site.requests( page ) ) ).toBe( before );

	// The filter form stays and keeps the search.
	await visit( page, '/et-filters-q/?et_q=Orgel' );
	await expect( page.locator( MESSAGE ) ).toHaveCount( 1 );
	await expect( page.locator( '.et_veranstalter [name="et_q"]' ) ).toHaveValue( 'Orgel' );
	await visit( page, `${ LIST }?et_q=Orgel` );

	// The link leads to the list without the search, which is never limited.
	await page.locator( '.et_veranstalter .et_all_events a' ).click();
	await expect( page ).not.toHaveURL( /et_q/ );
	await expect( page.locator( '.et_veranstalter .et_content_row' ) ).toHaveCount( 5 );

	await visit( page, `${ LIST }?et_q=Chor` );
	await expect( page.locator( MESSAGE ) ).toHaveCount( 0 );
} );

for ( const [ name, url, size ] of [ [ 'et_veranstalter', LIST, '5' ], [ 'et_panels', '/et-panels/', '6' ] ] ) {
	test( `${ name }: a page behind the last one sends no request for the list`, async ( { page, site } ) => {
		await visit( page, `${ url }?et_page=99` );
		expect( await site.requests( page, { module: 'json', pageID: '99' } ) ).toHaveLength( 0 );
		await visit( page, `${ url }?et_page=2` );
		expect( ( await site.requests( page, { module: 'json', pageID: '2', itemsPerPage: size } ) ).length ).toBe( 1 );
	} );
}
