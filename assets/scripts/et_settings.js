/*
 * Settings page in the administration (issue #342): opens the collapsed part for a link to one of its fields or for an
 * input the browser does not accept, and copies the shortcodes. The page works without this script.
 */
( function () {
	'use strict';

	var l10n = window.etSettingsL10n || {};

	function reveal( element ) {
		for ( var parent = element; parent; parent = parent.parentElement ) {
			if ( 'DETAILS' === parent.tagName ) {
				parent.open = true;
			}
		}
	}

	function openTarget() {
		var id = window.location.hash.slice( 1 );
		var target = id ? document.getElementById( id ) : null;
		if ( target && target.closest( '#et_expert' ) ) {
			reveal( target );
			target.scrollIntoView();
		}
	}

	// A field in the collapsed part cannot show the message of the browser.
	document.addEventListener( 'invalid', function ( event ) {
		reveal( event.target );
	}, true );

	window.addEventListener( 'hashchange', openTarget );
	openTarget();

	var status = document.getElementById( 'et_copy_status' );
	if ( ! navigator.clipboard || ! status ) {
		return;
	}
	Array.prototype.forEach.call( document.querySelectorAll( '[data-et-copy]' ), function ( button ) {
		var text = button.getAttribute( 'data-et-copy' );
		button.hidden = false;
		button.setAttribute( 'aria-label', l10n.label.replace( '%s', text ) );
		button.addEventListener( 'click', function () {
			navigator.clipboard.writeText( text ).then( function () {
				button.textContent = l10n.copied;
				status.textContent = l10n.copied;
				window.setTimeout( function () {
					button.textContent = l10n.copy;
					status.textContent = '';
				}, 2000 );
			}, function () {
				// Not allowed: the text next to the button can be selected.
				status.textContent = l10n.failed;
				status.classList.remove( 'screen-reader-text' );
			} );
		} );
	} );
}() );
