// Version bar of the documentation site (overrides/main.html): its link leads to the start page of the other version.
// If the other version has the page that is open, the link leads there, to the same heading.
( function () {
	var script = document.currentScript;
	var link = document.querySelector( '.et-version a' );
	if ( ! script || ! link || ! window.fetch ) {
		return;
	}
	// This file is in <root of the version>/assets/.
	var root = new URL( '../', script.src ).href;
	var page = location.origin + location.pathname;
	if ( 0 !== page.indexOf( root ) ) {
		return;
	}
	// "./": an address in the path ("/evangtermine/https://example.org/") must not lead to another site.
	var same = new URL( './' + page.slice( root.length ), link.href );
	fetch( same, { method: 'HEAD' } )
		.then( function ( response ) {
			if ( response.ok ) {
				link.href = same;
				link.addEventListener( 'click', function () {
					link.hash = location.hash;
				} );
			}
		} )
		.catch( function () {} );
}() );
