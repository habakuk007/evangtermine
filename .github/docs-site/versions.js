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
		var picker = document.createElement( 'div' );
		picker.className = 'et-version';
		var text = document.createElement( 'span' );
		text.className = 'et-version-label';
		text.textContent = 'Version:';
		text.setAttribute( 'aria-hidden', 'true' ); // The field has a longer name of its own.
		var select = document.createElement( 'select' );
		select.setAttribute( 'aria-label', 'Version der Dokumentation' );
		versions.forEach( function ( version ) {
			var option = document.createElement( 'option' );
			option.value = version.path;
			option.textContent = version.title;
			option.selected = isNext === ( 'next/' === version.path );
			select.appendChild( option );
		} );
		// A button: choosing with the arrow keys must not leave the page (WCAG 3.2.2).
		var open = document.createElement( 'button' );
		open.type = 'button';
		open.textContent = 'Öffnen';
		open.setAttribute( 'aria-label', 'Öffnen: gewählte Version der Dokumentation' );
		open.addEventListener( 'click', function () {
			var start = new URL( select.value, siteRoot );
			// "./": an address in the path ("/evangtermine/https://example.org/") must not lead to another site.
			var page = new URL( './' + location.href.slice( versionRoot.href.length ), start );
			// The page can be missing in the other version.
			fetch( page, { method: 'HEAD' } )
				.then( function ( response ) {
					location.href = response.ok ? page.href : start.href;
				} )
				.catch( function () {
					location.href = start.href;
				} );
		} );
		picker.appendChild( text );
		picker.appendChild( select );
		picker.appendChild( open );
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
