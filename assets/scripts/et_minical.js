/*
 * Mini-Kalender der Evangelischen Termine (Shortcode [et_minical]).
 *
 * Verwendet jQuery, jQuery UI (Datepicker, Tooltip) und moment aus WordPress. Die Links der Termine öffnen das Popup der
 * Listen (assets/scripts/et_popup.js, Attribut data-et-popup, #255); ohne <dialog> die Seite des Kalenders. Die Daten des Shortcodes stehen in etMinicalData:
 * parameters = Abfrageparameter, sig = Signatur der Parameter, eventsUrl / detailUrl = Routen des Proxys der eigenen
 * Website. Jede Veranstaltung bringt die Signatur ihrer ID für die Detailansicht mit (Issue #147). Der Browser ruft die
 * Evangelischen Termine nicht direkt ab; der Server holt die Daten (Host aus den Einstellungen).
 */
( function ( $ ) {
	'use strict';

	if ( typeof window.etMinicalData === 'undefined' || ! window.etMinicalData.eventsUrl || ! window.etMinicalData.detailUrl ) {
		return;
	}

	var parameters = window.etMinicalData.parameters || {};
	var signature = window.etMinicalData.sig || '';
	// Monate, die der Proxy beantwortet (vor und nach dem aktuellen Monat).
	var monthsBack = parseInt( window.etMinicalData.monthsBack, 10 ) || 12;
	var monthsAhead = parseInt( window.etMinicalData.monthsAhead, 10 ) || 24;
	var eventsUrl = window.etMinicalData.eventsUrl;
	// Adresse des Kalenders für die Links, nur http(s).
	var remote = /^https?:\/\//.test( String( window.etMinicalData.remote ) ) ? window.etMinicalData.remote : '';
	var eventdata = {};

	/*
	 * Tooltip, der geöffnet bleibt, solange der Mauszeiger auf dem Tag oder auf dem Tooltip steht
	 * (sonst wären die Links im Tooltip nicht erreichbar). Eigenes Widget, damit der Tooltip von
	 * jQuery UI für andere Skripte der Website unverändert bleibt.
	 */
	$.widget( 'evangtermine.etMinicalTooltip', $.ui.tooltip, {
		options: {
			hoverTimeout: 200,
		},
		_stillHovered: function ( target ) {
			var tooltipData = this._find( target );
			return target.is( ':hover' ) || ( tooltipData && $( tooltipData.tooltip ).is( ':hover' ) );
		},
		close: function ( event ) {
			var that = this;
			// this._super ist nur während dieses Aufrufs gesetzt, deshalb für den verzögerten Aufruf merken.
			var superClose = this._super;
			var target = $( event ? event.currentTarget : this.element );
			var delayedEvent;

			if ( event && event.type === 'mouseleave' ) {
				// Erst schließen, wenn weder der Tag noch der Tooltip unter dem Mauszeiger liegt.
				// jQuery leert event.currentTarget nach der Verarbeitung, deshalb ein eigenes Ereignis mit dem Ziel.
				delayedEvent = $.Event( 'mouseleave', { currentTarget: target[ 0 ], target: target[ 0 ] } );
				( function wait() {
					setTimeout( function () {
						if ( that._stillHovered( target ) ) {
							wait();
						} else {
							superClose.call( that, delayedEvent );
						}
					}, that.options.hoverTimeout );
				} )();
				return;
			}
			this._super.apply( this, arguments );
		},
	} );

	// Text aus den Daten der Evangelischen Termine für die Ausgabe als HTML maskieren.
	function esc( value ) {
		return $( '<div>' )
			.text( value === null || value === undefined ? '' : String( value ) )
			.html()
			.replace( /"/g, '&quot;' );
	}

	// Hängt Parameter an die Adresse einer Route (bei einfachen Permalinks enthält sie schon ein '?').
	function withQuery( url, query ) {
		return url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + query;
	}

	// Setzt den Fokus auf einen Tag (YYYY-MM-DD) des angezeigten Monats; false, wenn er nicht anklickbar ist.
	function focusDay( day ) {
		var date = window.moment( day, 'YYYY-MM-DD' );
		var link = $( '#et_minicalendar td[data-year="' + date.year() + '"][data-month="' + date.month() + '"] a' )
			.filter( function () {
				return parseInt( $( this ).text(), 10 ) === date.date();
			} );
		link.trigger( 'focus' );
		return link.length > 0;
	}

	function beforeShowDay( day ) {
		var key = window.moment( day ).format( 'YYYY-MM-DD' );
		if ( Object.prototype.hasOwnProperty.call( eventdata, key ) ) {
			return [ true, '' ];
		}
		return [ false, 'et_daydisabled' ];
	}

	function loadMonthData( year, month ) {
		var shortYear = String( year ).substring( 2, 4 );
		var url = withQuery( eventsUrl, $.param( $.extend( {}, parameters, { sig: signature, d: 0, month: month + '.' + shortYear } ) ) );

		eventdata = {};

		$.getJSON( url, function ( data ) {
			$.each( data, function ( i, item ) {
				var event = item && item.Veranstaltung;
				if ( ! event || ! event.START ) {
					return;
				}
				var key = String( event.START ).substring( 0, 10 );
				var id = parseInt( event.ID, 10 ) || 0;
				// Signatur der ID für die Detailansicht: nur Hex-Zeichen.
				var sig = /^[0-9a-f]{16}$/.test( String( event.sig ) ) ? event.sig : '';
				var text =
					'<a class="et_minical_link" target="_blank" rel="noopener" href="' + esc( remote + '/veranstaltung_im_detail' + id + '.html' ) + '"' +
					' data-day="' + esc( key ) + '" data-et-popup="?ID=' + id + '&amp;sig=' + sig + '" data-et-popup-title="' + esc( event._event_TITLE ) + '">' +
					'<span class="et_minical_time">' + esc( event.START_UHRZEIT ) + ' Uhr</span> : ' +
					'<span class="et_minical_title">' + esc( event._event_TITLE ) + '</span>' +
					'<br /><span class="et_minical_placename">' + esc( event._place_NAME ) + '</span></a>';

				if ( Object.prototype.hasOwnProperty.call( eventdata, key ) ) {
					eventdata[ key ] += '<hr class="et_minical_hr" />' + text;
				} else {
					eventdata[ key ] = text;
				}
			} );
			$( '#et_minicalendar' ).datepicker( 'refresh' );
		} );
	}

	$( function () {
		var calendar = $( '#et_minicalendar' );
		if ( ! calendar.length ) {
			return;
		}

		var now = window.moment();
		loadMonthData( now.format( 'YYYY' ), now.format( 'M' ) );

		calendar.datepicker( {
			beforeShowDay: beforeShowDay,
			dayNamesMin: [ 'So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa' ],
			firstDay: 1,
			monthNames: [ 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' ],
			dateFormat: 'yy-mm-dd',
			minDate: now.clone().startOf( 'month' ).subtract( monthsBack, 'months' ).toDate(),
			maxDate: now.clone().add( monthsAhead, 'months' ).endOf( 'month' ).toDate(),
			onChangeMonthYear: loadMonthData,
		} );

		$( document ).etMinicalTooltip( {
			items: 'div.ui-datepicker tbody a',
			position: { my: 'left top', at: 'left bottom' },
			content: function () {
				var cell = $( this ).parent();
				var day = window.moment( {
					y: cell.attr( 'data-year' ),
					M: cell.attr( 'data-month' ),
					d: $( this ).text(),
				} );
				return eventdata[ day.format( 'YYYY-MM-DD' ) ];
			},
		} );

		// Nach dem Schließen des Popups verschwindet der Tooltip mit dem Link: der Fokus kehrt immer zum Tag zurück.
		document.addEventListener( 'et_popup_closed', function ( e ) {
			var day = e.detail && e.detail.opener ? e.detail.opener.getAttribute( 'data-day' ) : '';
			if ( day && focusDay( day ) ) {
				e.preventDefault();
			}
		} );
	} );
} )( jQuery );
