/*
 * Map of the place on the event page and in the popup (#128).
 *
 * The button of the placeholder loads the bundled Leaflet and then the tiles; before the click nothing is requested. The
 * listener is on the document, because the popup gets its events later. The addresses come from etMapL10n (PHP), the
 * markup only has the coordinates and the label.
 */
( function () {
	'use strict';

	var l10n = window.etMapL10n;
	var library = null;
	// Maps on the page: { map, canvas }.
	var maps = [];

	if ( ! l10n || ! window.Promise || ! Element.prototype.closest ) {
		return;
	}

	// Shows the placeholders, also in events that are loaded later.
	document.documentElement.classList.add( 'et_js_map' );

	function loadFile( element ) {
		return new Promise( function ( resolve, reject ) {
			element.onload = resolve;
			element.onerror = function () {
				element.parentNode.removeChild( element );
				reject( new Error( 'et_map' ) );
			};
			document.head.appendChild( element );
		} );
	}

	function loadLibrary() {
		if ( ! library ) {
			var style = document.createElement( 'link' );
			var script = document.createElement( 'script' );
			style.rel = 'stylesheet';
			style.href = l10n.library + 'leaflet.css';
			script.src = l10n.library + 'leaflet.js';
			library = Promise.all( [
				loadFile( script ).then( function () {
					// At once, also if the stylesheet fails: gives the global name back to a Leaflet of another plugin.
					return window.L.noConflict();
				} ),
				loadFile( style )
			] ).then( function ( results ) {
				return results[ 0 ];
			} );
			// The next click tries again.
			library.catch( function () {
				library = null;
			} );
		}
		return library;
	}

	// Removes the maps that are gone with the popup, with their listeners on the window.
	function tidy( closed ) {
		maps = maps.filter( function ( entry ) {
			if ( document.contains( entry.canvas ) && ! ( closed && closed.contains( entry.canvas ) ) ) {
				return true;
			}
			entry.map.remove();
			return false;
		} );
	}

	function fail( box ) {
		box.querySelector( '.et_map_ask' ).hidden = false;
		box.querySelector( '.et_map_status' ).textContent = l10n.failed;
	}

	function draw( L, box, point ) {
		var ask = box.querySelector( '.et_map_ask' );
		var active = document.activeElement;
		// Safari does not focus a clicked button: then the focus is on an element around it. A visitor who moved on keeps the focus.
		var takesFocus = ! active || box.contains( active ) || active.contains( box );
		var still = window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;
		var canvas = document.createElement( 'div' );
		canvas.className = 'et_map_canvas';
		canvas.setAttribute( 'role', 'region' );
		canvas.setAttribute( 'aria-label', box.getAttribute( 'data-et-map-label' ) || '' );
		ask.hidden = true;
		box.appendChild( canvas );

		var map = L.map( canvas, {
			// The wheel scrolls the page or the popup; the map has buttons.
			scrollWheelZoom: false,
			zoomControl: false,
			zoomAnimation: ! still,
			fadeAnimation: ! still,
			markerZoomAnimation: ! still,
			inertia: ! still
		} );
		var entry = { map: map, canvas: canvas };
		maps.push( entry );
		if ( still ) {
			// The arrow keys.
			map.panBy = function ( offset, options ) {
				return L.Map.prototype.panBy.call( this, offset, L.extend( {}, options, { animate: false } ) );
			};
		}
		map.attributionControl.setPrefix( false );
		L.control.zoom( { zoomInTitle: l10n.zoomIn, zoomOutTitle: l10n.zoomOut } ).addTo( map );
		map.setView( point, Math.min( 16, l10n.maxZoom ) );

		var loaded = false;
		var tiles = L.tileLayer( l10n.tiles, {
			maxZoom: l10n.maxZoom,
			attribution: l10n.attribution,
			// OpenStreetMap refuses requests without a referrer: this wins over a stricter policy of the site and sends only its origin.
			referrerPolicy: 'strict-origin-when-cross-origin'
		} );
		tiles.on( 'tileload', function () {
			loaded = true;
		} );
		tiles.on( 'load', function () {
			if ( loaded ) {
				return;
			}
			// Not a single tile. Later, because Leaflet still works with the map after this event.
			setTimeout( function () {
				if ( maps.indexOf( entry ) === -1 ) {
					return;
				}
				var hadFocus = canvas.contains( document.activeElement );
				box.removeChild( canvas );
				tidy();
				fail( box );
				if ( hadFocus ) {
					box.querySelector( '.et_map_button' ).focus();
				}
			}, 0 );
		} );
		tiles.addTo( map );

		var images = l10n.library + 'images/marker-';
		L.marker( point, {
			icon: L.icon( {
				iconUrl: images + 'icon.png',
				iconRetinaUrl: images + 'icon-2x.png',
				shadowUrl: images + 'shadow.png',
				iconSize: [ 25, 41 ],
				iconAnchor: [ 12, 41 ],
				shadowSize: [ 41, 41 ]
			} ),
			// The label of the map names the place; the marker does nothing.
			alt: '',
			interactive: false,
			keyboard: false
		} ).addTo( map );

		if ( takesFocus ) {
			canvas.focus( { preventScroll: true } );
		}
	}

	function show( box ) {
		var point = /^(-?[0-9]+(?:\.[0-9]+)?),(-?[0-9]+(?:\.[0-9]+)?)$/.exec( box.getAttribute( 'data-et-map' ) || '' );
		var status = box.querySelector( '.et_map_status' );
		if ( ! point || ! status || box.etMapBusy ) {
			return;
		}
		box.etMapBusy = true;
		status.textContent = l10n.loading;
		tidy();
		loadLibrary().then( function ( L ) {
			// The popup may be closed by now.
			if ( document.contains( box ) ) {
				status.textContent = '';
				draw( L, box, [ Number( point[ 1 ] ), Number( point[ 2 ] ) ] );
			}
		} ).catch( function () {
			var canvas = box.querySelector( '.et_map_canvas' );
			if ( canvas ) {
				box.removeChild( canvas );
				tidy();
			}
			fail( box );
		} ).then( function () {
			box.etMapBusy = false;
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.et_event .et_map_button' ) : null;
		if ( button && button.closest( '.et_map' ) ) {
			show( button.closest( '.et_map' ) );
		}
	} );

	// The event "close" of a dialog does not bubble.
	document.addEventListener( 'close', function ( event ) {
		tidy( event.target );
	}, true );
}() );
