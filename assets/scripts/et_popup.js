/*
 * Popup of the event detail for [et_teaser], the widget and [et_panels] in the JSON mode.
 *
 * The links stay real links to the calendar's page in a new window: right click, middle click, modifier keys and
 * visitors without JavaScript (or without <dialog>) get that. A plain left click opens a native modal <dialog> instead,
 * with the detail view from the own site (route of the mini calendar, `data-et-popup`, signed ID) in an iframe.
 * Esc and the close button close it; the focus returns to the link. One listener on the document, so tiles that
 * "load more" appends later work as well.
 */
( function () {
	'use strict';

	if ( typeof window.HTMLDialogElement !== 'function' || ! document.addEventListener ) {
		return;
	}

	var l10n = window.etPopupL10n || {};
	var dialog = null;
	var frame = null;
	var heading = null;
	var external = null;
	var closeButton = null;
	var opener = null;

	// With the script the links open the dialog, not a new window: hide the screen reader hint "(opens in a new window)".
	document.documentElement.classList.add( 'et_js_popup' );

	function build() {
		dialog = document.createElement( 'dialog' );
		dialog.className = 'et_popup';
		dialog.setAttribute( 'aria-labelledby', 'et_popup_title' );

		var bar = document.createElement( 'div' );
		bar.className = 'et_popup_bar';

		heading = document.createElement( 'h2' );
		heading.className = 'et_popup_title';
		heading.id = 'et_popup_title';

		external = document.createElement( 'a' );
		external.className = 'et_popup_external';
		external.target = '_blank';
		external.rel = 'noopener';
		external.textContent = l10n.newWindow || 'Open in a new window';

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

		bar.appendChild( heading );
		bar.appendChild( external );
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
			if ( opener && document.contains( opener ) ) {
				opener.focus();
			}
			opener = null;
		} );

		document.body.appendChild( dialog );
	}

	function titleOf( link ) {
		var clone = link.cloneNode( true );
		Array.prototype.forEach.call( clone.querySelectorAll( '.et_newwindow' ), function ( hint ) {
			hint.parentNode.removeChild( hint );
		} );
		var text = clone.textContent.replace( /\s+/g, ' ' ).trim();
		// The panels button reads "Details: <title>"; the title is the part after the colon.
		var colon = text.indexOf( ': ' );
		return clone.classList.contains( 'detailbutton' ) && colon > -1 ? text.slice( colon + 2 ) : text;
	}

	document.addEventListener( 'click', function ( event ) {
		if ( event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.shiftKey || event.metaKey || event.altKey ) {
			return;
		}
		var link = event.target.closest ? event.target.closest( 'a[data-et-popup]' ) : null;
		if ( ! link ) {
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
		external.href = link.href;
		frame.src = link.getAttribute( 'data-et-popup' );
		dialog.showModal();
		closeButton.focus();
	} );
}() );
