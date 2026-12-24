/*
 * Announces the number of results after a filter was submitted (issue #231).
 *
 * The page is reloaded, and screen readers do not announce a live region that is already in the page. So the text of the
 * one status line is written again after the page has loaded: one announcement, no second (hidden) copy of the text.
 * Paging alone (et_page) announces nothing. Without this script the line is normal text above the list.
 */
( function () {
	'use strict';

	function announce() {
		var status = document.querySelector( '#et_container .et_count' );
		if ( ! status || ! /[?&]et_(?!page=)[a-z]+(%5B|\[|=)/i.test( window.location.search ) ) {
			return;
		}
		var text = status.textContent;
		status.style.minHeight = status.offsetHeight + 'px'; // The list below must not jump.
		status.textContent = '';
		window.setTimeout( function () {
			status.textContent = text;
			status.style.minHeight = '';
		}, 300 );
	}

	if ( 'complete' === document.readyState ) {
		announce();
	} else {
		window.addEventListener( 'load', announce );
	}
}() );
