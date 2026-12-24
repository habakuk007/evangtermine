/*
 * Popup of the event detail for [et_teaser], the widget and [et_panels] in the JSON mode and for [et_minical] in both modes.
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

	if ( typeof window.HTMLDialogElement !== 'function' || ! document.addEventListener || ! window.URL || ! l10n.detailUrl ) {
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
		dialog.appendChild( bar );
		dialog.appendChild( frame );

		// A click on the backdrop (outside the box) closes the dialog.
		dialog.addEventListener( 'click', function ( event ) {
			if ( event.target === dialog ) {
				dialog.close();
			}
		} );
		dialog.addEventListener( 'close', function () {
			frame.src = 'about:blank';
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

	document.addEventListener( 'click', function ( event ) {
		if ( event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.shiftKey || event.metaKey || event.altKey ) {
			return;
		}
		var link = event.target.closest ? event.target.closest( 'a[data-et-popup]' ) : null;
		if ( ! link ) {
			return;
		}
		var src = popupUrl( link );
		var href = externalUrl( link );
		if ( '' === src || '' === href ) {
			// Not one of the plugin's links: leave the click alone.
			return;
		}
		event.preventDefault();
		if ( ! dialog ) {
			build();
		}
		opener = link;
		var title = titleOf( link );
		heading.textContent = title;
		frame.title = title;
		note.textContent = link.getAttribute( 'data-et-popup-note' ) || '';
		note.hidden = ! note.textContent;
		if ( note.hidden ) {
			dialog.removeAttribute( 'aria-describedby' );
		} else {
			dialog.setAttribute( 'aria-describedby', 'et_popup_note' );
		}
		external.href = href;
		copyStatus.textContent = '';
		frame.src = src;
		dialog.showModal();
		closeButton.focus();
	} );
}() );
