// Version picker of the documentation site. Reads versions.json from the root of the site, written by build.sh.
// Root = released version, /next/ = develop. The site has only these two, so no tool like "mike" is needed.
( function () {
	var script = document.currentScript;
	var title = document.querySelector( '.md-header__title' );
	if ( ! script || ! title || ! window.fetch ) {
		return;
	}
	// This file is in <root of the version>/assets/.
	var versionRoot = new URL( '../', script.src );
	var isNext = /\/next\/$/.test( versionRoot.pathname );
	var siteRoot = isNext ? new URL( '../', versionRoot ) : versionRoot;

	function show( versions ) {
		var picker = document.createElement( 'nav' );
		picker.className = 'et-version';
		picker.setAttribute( 'aria-label', 'Version der Dokumentation' );
		// "./": an address in the path ("/evangtermine/https://example.org/") must not lead to another site.
		var page = './' + location.href.slice( versionRoot.href.length ).replace( /#.*/, '' );
		versions.forEach( function ( version ) {
			var start = new URL( version.path, siteRoot );
			var link = document.createElement( 'a' );
			link.href = new URL( page, start );
			link.textContent = version.title;
			if ( isNext === ( 'next/' === version.path ) ) {
				link.setAttribute( 'aria-current', 'true' );
			} else {
				// The page can be missing in the other version: then the link leads to its start page.
				fetch( link.href, { method: 'HEAD' } )
					.then( function ( response ) {
						if ( ! response.ok ) {
							link.href = start;
						}
					} )
					.catch( function () {} );
			}
			picker.appendChild( link );
		} );
		title.after( picker );
	}

	fetch( new URL( 'versions.json', siteRoot ) )
		.then( function ( response ) {
			return response.ok ? response.json() : [];
		} )
		.then( function ( versions ) {
			if ( versions.length > 1 ) {
				show( versions );
			}
		} )
		.catch( function () {} );
}() );
