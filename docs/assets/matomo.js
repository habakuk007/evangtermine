/* Cookieless statistics with the self-hosted Matomo at statistik.trumpkin.de (Site ID 30).
   Explained in docs/de/datenschutz.md. disableCookies must come before trackPageView. */
var _paq = window._paq = window._paq || [];
_paq.push( [ 'disableCookies' ] );
_paq.push( [ 'trackPageView' ] );
_paq.push( [ 'enableLinkTracking' ] );
( function () {
	var u = 'https://statistik.trumpkin.de/';
	_paq.push( [ 'setTrackerUrl', u + 'matomo.php' ] );
	_paq.push( [ 'setSiteId', '30' ] );
	var d = document, g = d.createElement( 'script' ), s = d.getElementsByTagName( 'script' )[ 0 ];
	g.async = true;
	g.src = u + 'matomo.js';
	s.parentNode.insertBefore( g, s );
}() );
