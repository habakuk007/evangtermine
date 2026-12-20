/*
 * "Load more" of [et_panels] in the JSON mode (issue #206).
 *
 * Without this script the button is a link to the next page. With it, the click loads the next tiles from the own site
 * (REST route of the plugin, no request to the calendar host), appends them, announces the number of new tiles and moves the
 * focus to the first new tile. The button disappears when there is no further page. If the request fails the link works as
 * before.
 */
( function () {
	'use strict';

	if ( ! window.fetch || ! window.URL ) {
		return;
	}

	function init( button ) {
		var container = button.closest( '.et_panel' ) || document;
		var list = container.querySelector( '#panels1' );
		var status = container.querySelector( '.et_loadstatus' );
		if ( ! list || ! button.getAttribute( 'data-et-url' ) ) {
			return;
		}
		var busy = false;

		button.addEventListener( 'click', function ( event ) {
			if ( event.defaultPrevented || event.button > 0 || event.ctrlKey || event.shiftKey || event.metaKey || event.altKey ) {
				return;
			}
			event.preventDefault();
			if ( busy ) {
				return;
			}
			busy = true;
			button.setAttribute( 'aria-disabled', 'true' );

			var url = new URL( button.getAttribute( 'data-et-url' ), window.location.href );
			url.searchParams.set( 'page', button.getAttribute( 'data-et-page' ) );

			fetch( url.toString(), { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
				.then( function ( response ) {
					if ( ! response.ok ) {
						throw new Error( 'HTTP ' + response.status );
					}
					return response.json();
				} )
				.then( function ( data ) {
					var template = document.createElement( 'template' );
					template.innerHTML = data.html;
					var tiles = Array.prototype.slice.call( template.content.children );
					tiles.forEach( function ( tile ) {
						tile.setAttribute( 'tabindex', '-1' );
						list.appendChild( tile );
					} );
					if ( status ) {
						status.textContent = data.message || '';
					}
					if ( tiles.length ) {
						tiles[ 0 ].focus();
					}
					if ( data.has_next ) {
						button.setAttribute( 'data-et-page', String( parseInt( data.page, 10 ) + 1 ) );
						button.removeAttribute( 'aria-disabled' );
					} else {
						// Last page: the button goes away; the focus is on the first new tile already.
						button.parentNode.removeChild( button );
					}
					busy = false;
				} )
				.catch( function () {
					// Fall back to the link: the next page opens as a normal page.
					window.location.href = button.href;
				} );
		} );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '.et_loadbutton[data-et-url]' ), init );
}() );
