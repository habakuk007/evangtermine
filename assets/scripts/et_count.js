/*
 * Announces the number of results after a filter was submitted (issue #231).
 *
 * The page is reloaded, and screen readers do not announce a live region that is already in the page. So the text of the
 * one status line is written again after the page has loaded: one announcement, no second (hidden) copy of the text.
 * Paging (et_page), also in a filtered list, announces nothing. Without this script the line is normal text above the list.
 */
( function () {
	'use strict';

	function announce() {
		var status = document.querySelector( '#et_container p[role="status"]' );
		var query = window.location.search;
		if ( ! status || /[?&]et_page=/.test( query ) || ! /[?&]et_[a-z]+(%5B|\[|=)/i.test( query ) ) {
			return;
		}
		var text = status.textContent;
		status.style.boxSizing = 'border-box';
		status.style.minHeight = status.offsetHeight + 'px'; // The list below must not jump.
		status.textContent = '';
		window.setTimeout( function () {
			status.textContent = text;
			status.style.minHeight = '';
			status.style.boxSizing = '';
		}, 300 );
	}

	if ( 'complete' === document.readyState ) {
		announce();
	} else {
		window.addEventListener( 'load', announce );
	}
}() );
