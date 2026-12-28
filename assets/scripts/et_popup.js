/*
 * Popup of the event pages (#118), print button of the event, and popup with the remote detail view.
 *
 * 1. Links to the event pages of the site (`data-et-event`, "<ID>:<date>"): a plain left click opens a native modal <dialog>
 * with the event from the REST route of the plugin. The address bar shows the event page while it is open; the back
 * button closes it. After each change of the address the document gets the event `evangtermine:pageview` with
 * `detail: { url, title, id, type: 'open' | 'close' }` (#198). With the setting "auto" narrow screens open the page.
 *
 * 2. Links to the calendar (`data-et-popup`):
 * popup of the event detail for [et_teaser], the widget and [et_panels] in the JSON mode and for [et_minical] in both modes.
 *
 * The links stay real links to the calendar's page in a new window: right click, middle click, modifier keys and
 * visitors without JavaScript (or without <dialog>) get that. A plain left click opens a native modal <dialog> instead,
 * with the detail view from the own site (route of the mini calendar, `data-et-popup`, signed ID) in an iframe.
 * The iframe address is built from the route of the plugin (etPopupL10n.detailUrl) plus the numeric ID and the hex
 * signature read from `data-et-popup`; the attribute itself is never used as an address. Post content may contain
 * `data-*` attributes that WordPress does not filter, so a `javascript:` value there must not reach the iframe.
 * Esc and the close button close it; the focus returns to the link. A script can take over
 * the focus: it cancels the event `et_popup_closed` on the document (`detail.opener`), as the mini calendar does, whose link
 * is gone with the list of the day. One listener on the document, so tiles that
 * "load more" appends later work as well.
 */
( function () {
	'use strict';

	var l10n = window.etPopupL10n || {};

	// Before the check below: the print button needs no <dialog>.
	document.addEventListener( 'click', function ( event ) {
		if ( event.target.closest && event.target.closest( '[data-et-print]' ) ) {
			window.print();
		}
	} );

	// Share menu of the phone or tablet (#312): no address of a third party, the visitor picks the app. Desktop browsers have
	// "copy link" and their own menu. The class shows the button, also in events that are loaded later.
	if ( navigator.share && window.matchMedia && window.matchMedia( '(pointer: coarse)' ).matches ) {
		document.documentElement.classList.add( 'et_js_share' );
		document.addEventListener( 'click', function ( event ) {
			var button = event.target.closest ? event.target.closest( '.et_event [data-et-share]' ) : null;
			if ( ! button ) {
				return;
			}
			var address = new URL( button.getAttribute( 'data-et-share' ), window.location.href );
			if ( address.origin !== window.location.origin ) {
				// The site is open under another name (with and without www): the address bar shows the event as well.
				address = window.location;
			}
			var title = document.getElementById( 'et_popup_title' );
			title = title && title.parentNode && button.closest( '.et_popup' ) ? title.textContent : button.closest( '.et_event' ).getAttribute( 'aria-label' ) || document.title;
			// Closing the menu without a choice is an error for the browser, not for the visitor.
			navigator.share( { title: title, url: address.href } ).catch( function () {} );
		} );
	}

	// The event page was reloaded while the popup had set its address: the browser keeps the list as an entry of this same
	// document, so "back" would only change the address. Load the list instead.
	var loadedOnEvent = !! ( window.history.state && window.history.state.etEvent );

	if ( typeof window.HTMLDialogElement !== 'function' || ! window.URL ) {
		return;
	}
	var dialog = null;
	var frame = null;
	var heading = null;
	var note = null;
	var external = null;
	var copyButton = null;
	var copyStatus = null;
	var closeButton = null;
	var opener = null;
	var content = null;
	var live = null;
	// The event shown from the REST route: { id, date, url, title, listUrl, listTitle }.
	var current = null;

	// Setting "on wide screens only": narrow screens follow the links to the event pages. Links to the calendar keep the
	// popup there: without it the browser would contact the calendar server (D42).
	var wide = l10n.wideOnly ? window.matchMedia( '(min-width: 48em)' ) : { matches: true };

	// With the script the links open the dialog, not a new window: hide the screen reader hint "(opens in a new window)".
	document.documentElement.classList.add( 'et_js_popup' );

	// Copying needs the clipboard API (only on HTTPS pages) or the old command; without both there is no button (#245).
	function canCopy() {
		return !! ( navigator.clipboard && navigator.clipboard.writeText ) || !! ( document.queryCommandSupported && document.queryCommandSupported( 'copy' ) );
	}

	// Old way for pages without HTTPS. The field has to be inside the dialog, everything outside is inert.
	function copyWithCommand( value ) {
		var field = document.createElement( 'textarea' );
		var done = false;
		field.value = value;
		field.readOnly = true;
		field.className = 'et_popup_copyfield';
		field.tabIndex = -1;
		dialog.appendChild( field );
		field.select();
		// iOS needs an explicit range.
		field.setSelectionRange( 0, value.length );
		try {
			done = document.execCommand( 'copy' );
		} catch ( error ) {
			done = false;
		}
		dialog.removeChild( field );
		copyButton.focus();
		return done;
	}

	function copyLink() {
		var address = external.href;
		// The popup may be closed or show another event by now.
		function isCurrent() {
			return dialog.open && address === external.href;
		}
		// Later than the empty text: otherwise screen readers do not notice the change when the text is the same as before.
		function report( done ) {
			setTimeout( function () {
				if ( isCurrent() ) {
					copyStatus.textContent = done ? l10n.copied || 'Link copied' : l10n.copyFailed || 'The link could not be copied.';
				}
			}, 50 );
		}
		// Empty first: screen readers announce the same text again.
		copyStatus.textContent = '';
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( address ).then( function () {
				report( true );
			}, function () {
				if ( isCurrent() ) {
					report( copyWithCommand( address ) );
				}
			} );
		} else {
			report( copyWithCommand( address ) );
		}
	}

	function build() {
		dialog = document.createElement( 'dialog' );
		dialog.className = 'et_popup';
		dialog.setAttribute( 'aria-labelledby', 'et_popup_title' );

		var bar = document.createElement( 'div' );
		bar.className = 'et_popup_bar';

		// Title and link share one column, so the close button stays at the top right when the link wraps (#241).
		var head = document.createElement( 'div' );
		head.className = 'et_popup_head';

		heading = document.createElement( 'h2' );
		heading.className = 'et_popup_title';
		heading.id = 'et_popup_title';

		// Optional line below the title, `data-et-popup-note`: the event has already taken place (#256).
		note = document.createElement( 'p' );
		note.className = 'et_popup_note';
		note.id = 'et_popup_note';

		external = document.createElement( 'a' );
		external.className = 'et_popup_external';
		external.target = '_blank';
		external.rel = 'noopener';
		external.textContent = l10n.newWindow || 'Open in a new window';

		// Copies the address of the link before it (#245). Outside the iframe, so its sandbox stays as it is.
		copyButton = document.createElement( 'button' );
		copyButton.type = 'button';
		copyButton.className = 'et_popup_copy';
		copyButton.textContent = l10n.copy || 'Copy link';
		copyButton.addEventListener( 'click', copyLink );
		copyStatus = document.createElement( 'span' );
		copyStatus.className = 'et_popup_status';
		copyStatus.setAttribute( 'role', 'status' );

		closeButton = document.createElement( 'button' );
		closeButton.type = 'button';
		closeButton.className = 'et_popup_close';
		closeButton.setAttribute( 'aria-label', l10n.close || 'Close' );
		closeButton.innerHTML = '<span aria-hidden="true">&times;</span>';
		closeButton.addEventListener( 'click', function () {
			dialog.close();
		} );

		content = document.createElement( 'div' );
		content.className = 'et_popup_content';
		// Long texts scroll with the keyboard.
		content.tabIndex = 0;
		content.setAttribute( 'role', 'region' );
		content.setAttribute( 'aria-labelledby', 'et_popup_title' );

		frame = document.createElement( 'iframe' );
		frame.className = 'et_popup_frame';
		// Same flags as the Content-Security-Policy of the route, in case a proxy or cache plugin drops the header.
		frame.setAttribute( 'sandbox', 'allow-popups allow-popups-to-escape-sandbox' );

		head.appendChild( heading );
		head.appendChild( note );
		head.appendChild( external );
		if ( canCopy() ) {
			head.appendChild( copyButton );
			head.appendChild( copyStatus );
		}
		bar.appendChild( head );
		bar.appendChild( closeButton );
		// Always there: screen readers only announce changes inside an existing status element.
		live = document.createElement( 'div' );
		live.className = 'et_popup_live';
		live.setAttribute( 'role', 'status' );

		dialog.appendChild( bar );
		dialog.appendChild( live );
		dialog.appendChild( content );
		dialog.appendChild( frame );

		// A click on the backdrop (outside the box) closes the dialog.
		dialog.addEventListener( 'click', function ( event ) {
			if ( event.target === dialog ) {
				dialog.close();
			}
		} );
		dialog.addEventListener( 'close', function () {
			// This event comes with the next frame: "forward" may have opened the dialog again by then.
			if ( dialog.open ) {
				return;
			}
			// Only if the frame was used: loading it again is a step in the history and would remove the one of "forward".
			if ( frame.getAttribute( 'src' ) && 'about:blank' !== frame.getAttribute( 'src' ) ) {
				frame.src = 'about:blank';
			}
			content.textContent = '';
			live.textContent = '';
			document.documentElement.classList.remove( 'et_popup_event' );
			if ( current ) {
				// Closed with Esc or the button, not with "back": the address of the list comes back, then leave() runs.
				window.history.back();
			}
			if ( opener && document.dispatchEvent( new CustomEvent( 'et_popup_closed', { cancelable: true, detail: { opener: opener } } ) ) && document.contains( opener ) ) {
				opener.focus();
			}
			opener = null;
		} );

		document.body.appendChild( dialog );
	}

	// Title for the bar: `data-et-popup-title`, else the text of the link. Only used as text.
	function titleOf( link ) {
		if ( link.getAttribute( 'data-et-popup-title' ) ) {
			return link.getAttribute( 'data-et-popup-title' );
		}
		var clone = link.cloneNode( true );
		Array.prototype.forEach.call( clone.querySelectorAll( '.et_newwindow' ), function ( hint ) {
			hint.parentNode.removeChild( hint );
		} );
		var text = clone.textContent.replace( /\s+/g, ' ' ).trim();
		// The panels button reads "Details: <title>"; the title is the part after the colon.
		var colon = text.indexOf( ': ' );
		return clone.classList.contains( 'detailbutton' ) && colon > -1 ? text.slice( colon + 2 ) : text;
	}

	// Address of the detail route for the ID and signature in `data-et-popup`, or '' if the attribute does not carry both.
	function popupUrl( link ) {
		var value = String( link.getAttribute( 'data-et-popup' ) || '' );
		var id = /[?&]ID=([0-9]{1,10})(?:&|$)/.exec( value );
		var sig = /[?&]sig=([0-9a-f]{16})(?:&|$)/.exec( value );
		if ( ! id || ! sig ) {
			return '';
		}
		var url = new URL( l10n.detailUrl, window.location.href );
		if ( url.origin !== window.location.origin ) {
			return '';
		}
		url.searchParams.set( 'ID', id[ 1 ] );
		url.searchParams.set( 'sig', sig[ 1 ] );
		return url.href;
	}

	// The calendar's page for "open in a new window": only an http(s) address.
	function externalUrl( link ) {
		return /^https?:$/.test( link.protocol ) ? link.href : '';
	}

	// Heading, links and body for the next event. `own`: the event page of this site instead of the calendar.
	function prepare( title, href, own ) {
		if ( ! dialog ) {
			build();
		}
		heading.textContent = title;
		note.textContent = '';
		note.hidden = true;
		dialog.removeAttribute( 'aria-describedby' );
		external.href = href;
		external.textContent = own ? l10n.ownPage || 'Open as its own page' : l10n.newWindow || 'Open in a new window';
		if ( own ) {
			external.removeAttribute( 'target' );
		} else {
			external.target = '_blank';
		}
		copyStatus.textContent = '';
		content.hidden = ! own;
		frame.hidden = own;
	}

	function announce( type, shown, url, title ) {
		document.dispatchEvent( new CustomEvent( 'evangtermine:pageview', { detail: { url: url, title: title, id: shown.id, type: type } } ) );
		countInMatomo( type, url, title );
	}

	// Setting "Statistics" (#340). Without Matomo on the page nothing happens; its consent settings stay in force.
	function countInMatomo( type, url, title ) {
		var tracker = window._paq;
		if ( ! l10n.matomo || ! tracker || typeof tracker.push !== 'function' ) {
			return;
		}
		// Also on closing, so that later clicks belong to the list again. Soft hyphens would make a second title.
		tracker.push( [ 'setCustomUrl', url ] );
		tracker.push( [ 'setDocumentTitle', title.replace( /\u00AD/g, '' ) ] );
		if ( 'open' === type ) {
			tracker.push( [ 'trackPageView' ] );
		}
	}

	function showMessage( text ) {
		var line = document.createElement( 'p' );
		line.className = 'et_event_notice';
		line.textContent = text;
		content.textContent = '';
		content.appendChild( line );
		live.textContent = text;
	}

	// The list can be older than the event: title and address come from the answer.
	function update( shown, data ) {
		if ( typeof data.title === 'string' && data.title && data.title !== shown.title ) {
			shown.title = data.title;
			heading.textContent = data.title;
			document.title = data.title;
		}
		if ( typeof data.url === 'string' && data.url !== shown.url && new URL( data.url, window.location.href ).origin === window.location.origin ) {
			shown.url = data.url;
			external.href = data.url;
			window.history.replaceState( window.history.state, '', data.url );
		}
	}

	function load( shown ) {
		var url = new URL( l10n.eventUrl, window.location.href );
		// Plain permalinks have the route in `rest_route`.
		if ( url.searchParams.has( 'rest_route' ) ) {
			url.searchParams.set( 'rest_route', url.searchParams.get( 'rest_route' ) + shown.id );
		} else {
			url.pathname += shown.id;
		}
		url.searchParams.set( 'date', shown.date );
		showMessage( l10n.loading || 'Loading …' );
		content.setAttribute( 'aria-busy', 'true' );
		window.fetch( url.href, { credentials: 'same-origin' } ).then( function ( response ) {
			return response.json().then( function ( data ) {
				if ( ! response.ok || ! data || typeof data.html !== 'string' ) {
					throw new Error( data && data.message ? data.message : '' );
				}
				return data;
			} );
		} ).then( function ( data ) {
			if ( current === shown ) {
				// HTML of the plugin's own template, filtered on the server exactly like the event page.
				content.innerHTML = data.html;
				content.scrollTop = 0;
				live.textContent = l10n.loaded || 'The event has been loaded.';
				update( shown, data );
			}
		} ).catch( function ( error ) {
			if ( current === shown ) {
				// Only the texts of the route; a parse or network error has an English text of the browser.
				showMessage( error && error.constructor === Error && error.message ? error.message : l10n.failed || 'The event could not be loaded.' );
			}
		} ).then( function () {
			if ( current === shown ) {
				content.removeAttribute( 'aria-busy' );
			}
		} );
	}

	// `push`: a new entry in the history; not for the forward button, which has it already.
	function showEvent( shown, push ) {
		prepare( shown.title, shown.url, true );
		shown.listTitle = document.title;
		if ( push ) {
			shown.listUrl = window.location.href;
			window.history.pushState( { etEvent: { id: shown.id, date: shown.date, title: shown.title, listUrl: shown.listUrl } }, '', shown.url );
		}
		current = shown;
		document.title = shown.title;
		document.documentElement.classList.add( 'et_popup_event' );
		dialog.showModal();
		closeButton.focus();
		load( shown );
		announce( 'open', shown, shown.url, shown.title );
	}

	// The address of the list is back.
	function leave() {
		var shown = current;
		current = null;
		document.title = shown.listTitle;
		if ( dialog.open ) {
			dialog.close();
		}
		announce( 'close', shown, window.location.href, shown.listTitle );
	}

	window.addEventListener( 'popstate', function ( event ) {
		var state = event.state && event.state.etEvent;
		if ( loadedOnEvent ) {
			if ( ! state ) {
				window.location.reload();
			}
			return;
		}
		if ( current && ! state ) {
			leave();
		} else if ( ! current && state && l10n.eventUrl ) {
			showEvent( { id: String( state.id ), date: String( state.date ), title: String( state.title ), url: window.location.href, listUrl: state.listUrl }, false );
		}
	} );

	// "Back" from another page to the list in the page cache of the browser: the popup was still open when the visitor left.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted && current && ! ( window.history.state && window.history.state.etEvent ) ) {
			leave();
		}
	} );

	// ID and date in `data-et-event`, null if the click has to follow the link.
	function eventOf( link ) {
		var parts = /^([0-9]{1,12}):([0-9]{4}-[0-9]{2}-[0-9]{2})$/.exec( link.getAttribute( 'data-et-event' ) || '' );
		if ( ! parts || loadedOnEvent || ! l10n.eventUrl || ! window.fetch || link.origin !== window.location.origin || ! wide.matches ) {
			return null;
		}
		return { id: parts[ 1 ], date: parts[ 2 ], url: link.href, title: titleOf( link ) };
	}

	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest ? event.target.closest( 'a[data-et-event]' ) : null;
		if ( ! link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.shiftKey || event.metaKey || event.altKey ) {
			return;
		}
		var shown = eventOf( link );
		// Still closing the last one (the address changes a moment later): follow the link.
		if ( ! shown || current ) {
			return;
		}
		event.preventDefault();
		opener = link;
		showEvent( shown, true );
	} );

	document.addEventListener( 'click', function ( event ) {
		if ( event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.shiftKey || event.metaKey || event.altKey ) {
			return;
		}
		var link = event.target.closest ? event.target.closest( 'a[data-et-popup]' ) : null;
		if ( ! link || ! l10n.detailUrl ) {
			return;
		}
		var src = popupUrl( link );
		var href = externalUrl( link );
		if ( '' === src || '' === href ) {
			// Not one of the plugin's links: leave the click alone.
			return;
		}
		event.preventDefault();
		opener = link;
		var title = titleOf( link );
		prepare( title, href, false );
		frame.title = title;
		note.textContent = link.getAttribute( 'data-et-popup-note' ) || '';
		note.hidden = ! note.textContent;
		if ( ! note.hidden ) {
			dialog.setAttribute( 'aria-describedby', 'et_popup_note' );
		}
		frame.src = src;
		dialog.showModal();
		closeButton.focus();
	} );
}() );
