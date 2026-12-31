/*
 * Mini-Kalender der Evangelischen Termine (Shortcode [et_minical]).
 *
 * Verwendet jQuery, jQuery UI (Datepicker) und moment aus WordPress. Die Links der Termine öffnen das Popup der Listen
 * (assets/scripts/et_popup.js, Attribut data-et-popup, #255); ohne <dialog> die Seite des Kalenders. Die Daten des
 * Shortcodes stehen in etMinicalData: parameters = Abfrageparameter, sig = Signatur der Parameter, eventsUrl / detailUrl =
 * Routen des Proxys der eigenen Website, texts = Texte. Jede Veranstaltung bringt die Signatur ihrer ID für die
 * Detailansicht mit (Issue #147). Der Browser ruft die Evangelischen Termine nicht direkt ab; der Server holt die Daten
 * (Host aus den Einstellungen).
 *
 * Mit Veranstaltungsseiten (#119, settings.pages) nennt die Route je Termin die Adresse der Seite ('url'): Der Link führt
 * dorthin, das Popup zeigt den Inhalt der eigenen Website (Attribut data-et-event).
 *
 * Tage (#256): Jeder Tag eines Termins ist markiert, auch die eines mehrtägigen (Band) und in den Folgemonaten. Tage vor
 * heute sind blass, ab heute kräftig. Maus: Die Terminliste erscheint beim Überfahren. Klick, Tippen oder Enter öffnet sie
 * dauerhaft und setzt den Fokus hinein; Esc schließt sie, der Fokus kehrt zum Tag zurück.
 *
 * Laden (#299): Fehlen die Daten des Monats noch, erscheint ein Ladekreis über den Tagen. Ein Monat wird je Seitenaufruf nur
 * einmal abgerufen.
 */
( function ( $ ) {
	'use strict';

	var settings = window.etMinicalData;
	if ( typeof settings === 'undefined' || ! settings.eventsUrl || ! settings.detailUrl ) {
		return;
	}

	var DAY = 'YYYY-MM-DD';
	var MONTHS = [ 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' ];
	var parameters = settings.parameters || {};
	var texts = settings.texts || {};
	var signature = settings.sig || '';
	var showPast = 'no' !== parameters.past;
	// Monate, die der Proxy beantwortet (vor und nach dem aktuellen Monat). Ohne vergangene Termine beginnt der Kalender heute.
	var monthsBack = showPast ? parseInt( settings.monthsBack, 10 ) || 12 : 0;
	var monthsAhead = parseInt( settings.monthsAhead, 10 ) || 24;
	// Adresse des Kalenders für die Links, nur http(s).
	var remote = /^https?:\/\//.test( String( settings.remote ) ) ? settings.remote : '';
	// Tag (YYYY-MM-DD) => Termine des Tages, Mehrtägige zuerst.
	var days = {};
	var calendar, list, message, spinner;
	// Antworten der schon geladenen Monate ("M.YY").
	var loaded = {};
	// Monate, deren Abfrage noch läuft, und der angezeigte Monat.
	var pending = {};
	var shownMonth = '';
	var busyTimer = null;
	// Geöffnete Terminliste: Tag, und ob sie geöffnet bleibt (Klick) oder nur beim Überfahren erscheint.
	var openDay = '';
	var pinned = false;
	var timer = null;

	function text( name, value ) {
		return String( texts[ name ] || '' ).replace( '%s', value === undefined ? '' : value );
	}

	function today() {
		return window.moment().format( DAY );
	}

	function eventsOf( day ) {
		return Object.prototype.hasOwnProperty.call( days, day ) ? days[ day ] : [];
	}

	// Hängt Parameter an die Adresse einer Route (bei einfachen Permalinks enthält sie schon ein '?').
	function withQuery( url, query ) {
		return url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + query;
	}

	// Datum als "24.12.", mit Jahr, wenn es nicht das des angezeigten Tages ist.
	function shortDate( date, shown ) {
		return window.moment( date, DAY ).format( date.substring( 0, 4 ) === shown.substring( 0, 4 ) ? 'D.M.' : 'D.M.YYYY' );
	}

	function longDate( day ) {
		var date = window.moment( day, DAY );
		return date.date() + '. ' + MONTHS[ date.month() ] + ' ' + date.year();
	}

	// Ende als Zeitstempel, NaN = unbekannt: Dann entscheidet der letzte Tag. Ohne END_UHRZEIT steht in END_RFC nur Beginn + 1 Stunde.
	function readEndTime( raw, multi ) {
		var time = raw.END_UHRZEIT ? Date.parse( raw.END_RFC || '' ) : NaN;
		if ( ! multi || 'jeweils' !== raw.MODE ) {
			// Ein Ende, das nicht nach dem Beginn liegt, ist ein Tippfehler.
			return String( raw.END_RFC ).substring( 0, 16 ) <= String( raw.START ).substring( 0, 16 ).replace( ' ', 'T' ) ? NaN : time;
		}
		var from = minutes( raw.START );
		var until = minutes( raw.END_RFC );
		if ( ! ( until <= from ) ) {
			return time;
		}
		// Die letzte Nacht endet am Tag nach dem Zeitraum; mehr als 12 Stunden sind ein Tippfehler (wie in Evangtermine_Eventmodel).
		return until + 1440 - from > 720 ? NaN : time + 1440 * 60000;
	}

	// Uhrzeit aus "2026-12-14 22:00:00" oder "2026-12-14T22:00:00.000+01:00" in Minuten.
	function minutes( value ) {
		var parts = /^\S{10}[ T](\d\d):(\d\d)/.exec( String( value ) );
		return parts ? 60 * parts[ 1 ] + Number( parts[ 2 ] ) : NaN;
	}

	// Übernimmt nur die benötigten Angaben. END ist bei eintägigen Terminen "0000-00-00 HH:MM:SS".
	function readEvent( raw ) {
		var start = String( raw.START ).substring( 0, 10 );
		var end = String( raw.END || '' ).substring( 0, 10 );
		var allDay = !! raw.allDay && '0' !== String( raw.allDay );
		if ( ! window.moment( start, DAY, true ).isValid() ) {
			return null;
		}
		if ( ! window.moment( end, DAY, true ).isValid() || end < start ) {
			end = start;
		}
		return {
			id: parseInt( raw.ID, 10 ) || 0,
			// Signatur der ID für die Detailansicht: nur Hex-Zeichen.
			sig: /^[0-9a-f]{16}$/.test( String( raw.sig ) ) ? raw.sig : '',
			// Veranstaltungsseite, nur http(s).
			url: settings.pages && /^https?:\/\//.test( String( raw.url ) ) ? raw.url : '',
			start: start,
			end: end,
			endTime: allDay ? NaN : readEndTime( raw, end > start ),
			multi: end > start,
			daily: 'jeweils' === raw.MODE,
			time: allDay ? '' : String( raw.START_UHRZEIT || '' ),
			title: String( raw._event_TITLE || '' ),
			// Name des Sonntags im Kirchenjahr; der Kalender benennt auch einige Feste an Wochentagen.
			sunday: end === start && 0 === window.moment( start, DAY ).day() ? String( raw.LITURG_BEZ || '' ) : '',
			place: String( raw._place_NAME || '' ),
		};
	}

	// Hat der Termin schon stattgefunden? Ohne Endzeit entscheidet der letzte Tag.
	function isOver( event ) {
		return isNaN( event.endTime ) ? event.end < today() : event.endTime < Date.now();
	}

	// Name des Sonntags aus den Terminen dieses Tages.
	function sundayName( events ) {
		for ( var i = 0; i < events.length; i++ ) {
			if ( events[ i ].sunday ) {
				return events[ i ].sunday;
			}
		}
		return '';
	}

	// Verteilt die Termine auf die Tage des Monats.
	function fillDays( data, first ) {
		var last = first.clone().endOf( 'month' ).format( DAY );
		var from = first.format( DAY );
		days = {};
		if ( ! showPast && today() > from ) {
			from = today();
		}
		$.each( data, function ( i, item ) {
			var event = item && item.Veranstaltung && item.Veranstaltung.START ? readEvent( item.Veranstaltung ) : null;
			if ( ! event ) {
				return;
			}
			var end = event.end < last ? event.end : last;
			var date = window.moment( event.start > from ? event.start : from, DAY );
			for ( var day = date.format( DAY ); day <= end; day = date.add( 1, 'day' ).format( DAY ) ) {
				( days[ day ] = days[ day ] || [] ).push( event );
			}
		} );
		$.each( days, function ( day, events ) {
			events.sort( function ( a, b ) {
				if ( a.multi !== b.multi ) {
					return a.multi ? -1 : 1;
				}
				var keyA = ( a.multi ? a.start : '' ) + a.time;
				var keyB = ( b.multi ? b.start : '' ) + b.time;
				return keyA < keyB ? -1 : keyA > keyB ? 1 : 0;
			} );
		} );
	}

	// Klassen eines Tages: Zustand, Band eines mehrtägigen Termins (mit Anfang und Ende) und einzelne Termine.
	function beforeShowDay( date ) {
		var day = window.moment( date ).format( DAY );
		var events = eventsOf( day );
		var multi = events.filter( function ( event ) {
			return event.multi;
		} );
		var classes = [ 'et_day', day < today() ? 'et_day_past' : 'et_day_upcoming' ];
		if ( ! events.length ) {
			return [ false, 'et_daydisabled' ];
		}
		if ( multi.length < events.length ) {
			classes.push( 'et_day_single' );
		}
		if ( multi.length ) {
			classes.push( 'et_day_multi' );
			if ( multi.every( function ( event ) {
				return event.start === day;
			} ) ) {
				classes.push( 'et_day_multi_start' );
			}
			if ( multi.every( function ( event ) {
				return event.end === day;
			} ) ) {
				classes.push( 'et_day_multi_end' );
			}
		}
		return [ true, classes.join( ' ' ) ];
	}

	function cellDay( cell ) {
		return window.moment( [ cell.attr( 'data-year' ), cell.attr( 'data-month' ), parseInt( cell.text(), 10 ) ] ).format( DAY );
	}

	// Link eines Tages (YYYY-MM-DD), falls der Tag angezeigt wird und Termine hat.
	function dayLink( day ) {
		return calendar.find( 'td.et_day' ).filter( function () {
			return cellDay( $( this ) ) === day;
		} ).children( 'a' );
	}

	// Ergänzt, was der Datepicker nicht ausgibt: Zustand der Tage und bedienbare Pfeile. Nach jedem Neuaufbau nötig.
	function decorate() {
		calendar.find( 'td.et_day' ).each( function () {
			var cell = $( this );
			var day = cellDay( cell );
			var count = eventsOf( day ).length;
			cell.children( 'a' ).attr( {
				'aria-label': longDate( day ) + ': ' + ( 1 === count ? text( 'oneEvent' ) : text( 'events', count ) ) + ( day < today() ? ', ' + text( 'pastDay' ) : '' ),
				'aria-haspopup': 'dialog',
				'aria-expanded': String( pinned && day === openDay ),
			} );
		} );
		calendar.find( '.ui-datepicker-today' ).children( 'a, span' ).attr( 'aria-current', 'date' );
		calendar.find( '.ui-datepicker-prev, .ui-datepicker-next' ).not( '.ui-state-disabled' ).attr( { role: 'button', tabindex: '0' } );
	}

	// Der Datepicker baut sich neu auf: der Fokus auf einem Pfeil bleibt dort.
	function keepArrowFocus() {
		var arrow = $( document.activeElement ).closest( '.ui-datepicker-prev, .ui-datepicker-next' );
		var selector = arrow.hasClass( 'ui-datepicker-prev' ) ? '.ui-datepicker-prev' : '.ui-datepicker-next';
		return function () {
			decorate();
			if ( arrow.length ) {
				// Am Rand des Zeitraums ist der Pfeil gesperrt: der andere bekommt den Fokus.
				var target = calendar.find( selector ).not( '.ui-state-disabled' );
				( target.length ? target : calendar.find( '.ui-datepicker-prev, .ui-datepicker-next' ).not( '.ui-state-disabled' ) ).first().trigger( 'focus' );
			}
		};
	}

	// Ladekreis über den Tagen; für Screenreader steht der Zustand als Text in der Statuszeile.
	function setBusy( busy ) {
		clearTimeout( busyTimer );
		calendar.attr( 'aria-busy', String( busy ) ).parent().toggleClass( 'et_minical_busy', busy );
		if ( busy ) {
			spinner.css( 'height', calendar.outerHeight() );
		}
		message.text( busy ? text( 'loading' ) : '' );
	}

	function loadMonthData( year, month ) {
		var first = window.moment( [ year, month - 1, 1 ] );
		var name = month + '.' + String( year ).substring( 2, 4 );
		var url = withQuery( settings.eventsUrl, $.param( $.extend( {}, parameters, { sig: signature, d: 0, month: name } ) ) );
		shownMonth = name;
		days = {};
		closeList( false );
		setBusy( false );
		if ( Object.prototype.hasOwnProperty.call( loaded, name ) ) {
			// Der Datepicker baut sich nach diesem Aufruf mit diesen Tagen auf.
			fillDays( loaded[ name ], first );
			return;
		}
		// Erst nach einem Moment: Kommt die Antwort sofort, flackert nichts.
		busyTimer = setTimeout( function () {
			setBusy( true );
		}, 150 );
		// Zurück zu einem Monat, dessen Abfrage noch läuft: Ihre Antwort genügt.
		if ( pending[ name ] ) {
			return;
		}
		pending[ name ] = true;
		// Ohne Zeitlimit bliebe der Ladekreis bei einer hängenden Verbindung stehen.
		$.ajax( { url: url, dataType: 'json', timeout: 30000 } ).always( function () {
			delete pending[ name ];
		} ).done( function ( data ) {
			loaded[ name ] = data;
			// Antwort eines Monats, der nicht mehr angezeigt wird.
			if ( name !== shownMonth ) {
				return;
			}
			setBusy( false );
			fillDays( data, first );
			var restore = keepArrowFocus();
			calendar.datepicker( 'refresh' );
			restore();
		} ).fail( function () {
			if ( name === shownMonth ) {
				setBusy( false );
				message.text( text( 'failed' ) );
			}
		} );
	}

	// Eintrag der Liste. Alle Texte des Kalenders werden als Text gesetzt, nicht als HTML.
	function buildEntry( event, day ) {
		var when = [];
		var clock = '';
		if ( event.multi ) {
			when.push( text( 'range' ).replace( '%1$s', shortDate( event.start, day ) ).replace( '%2$s', shortDate( event.end, day ) ) );
		}
		if ( event.time && ( ! event.multi || event.daily ) ) {
			clock = event.time + '\u00A0Uhr';
		}
		if ( ! when.length && ! clock ) {
			when.push( text( 'allDay' ) );
		}
		var link = $( '<a class="et_minical_link"></a>' ).attr( { 'data-day': day, 'data-et-popup-title': event.title } );
		// Pages from a cache of before 4.0 do not have the value: the popup is on.
		var popup = false !== settings.popup;
		if ( event.url ) {
			link.attr( 'href', event.url );
			if ( popup ) {
				link.attr( 'data-et-event', event.id + ':' + event.start );
			}
		} else {
			link.attr( { href: remote + '/veranstaltung_im_detail' + event.id + '.html', target: '_blank', rel: 'noopener' } );
			if ( popup ) {
				link.attr( { 'data-et-popup': '?ID=' + event.id + '&sig=' + event.sig, 'data-et-popup-note': isOver( event ) ? text( 'over' ) : '' } );
			}
		}
		var time = $( '<span class="et_minical_time"></span>' ).text( when.join( ', ' ) );
		if ( clock ) {
			time.append( when.length ? ', ' : '', $( '<span class="et_time"></span>' ).text( clock ) );
		}
		link.append( time, ' ', $( '<span class="et_minical_title"></span>' ).text( event.title ) );
		if ( event.place ) {
			link.append( ' ', $( '<span class="et_minical_placename"></span>' ).text( event.place ) );
		}
		// Ohne <dialog> öffnet der Link ein neues Fenster; mit dem Popup blendet et_popup.css den Hinweis aus.
		if ( ! event.url ) {
			link.append( ' ', $( '<span class="et_newwindow"></span>' ).text( text( 'newWindow' ) ) );
		}
		return $( '<li></li>' ).append( link );
	}

	function buildList() {
		list = $( '<div class="et_minical_list" role="dialog" tabindex="-1" aria-labelledby="et_minical_day" hidden></div>' );
		$( '<p class="et_minical_day" id="et_minical_day"></p>' ).appendTo( list );
		$( '<button type="button" class="et_minical_close"><span aria-hidden="true">&times;</span></button>' )
			.attr( 'aria-label', text( 'close' ) )
			.on( 'click', function () {
				closeList( true );
			} )
			.appendTo( list );
		$( '<ul class="et_minical_events"></ul>' ).appendTo( list );
		message = $( '<p class="et_minical_message" role="status"></p>' );
		spinner = $( '<div class="et_minical_spinner" aria-hidden="true"></div>' );
		calendar.after( spinner, list, message );
	}

	// Setzt die Liste unter den Tag, ganz im sichtbaren Bereich der Breite.
	function placeList( link ) {
		var box = list.parent()[ 0 ].getBoundingClientRect();
		var cell = link[ 0 ].getBoundingClientRect();
		list.css( { left: 0, top: cell.bottom - box.top + 4 } );
		var width = list.outerWidth();
		var left = Math.max( 8, Math.min( cell.left, document.documentElement.clientWidth - width - 8 ) );
		list.css( 'left', left - box.left );
	}

	function openList( day, keep ) {
		var link = dayLink( day );
		var events = eventsOf( day );
		clearTimeout( timer );
		if ( ! link.length || ! events.length ) {
			return;
		}
		if ( openDay !== day ) {
			var sunday = sundayName( events );
			var heading = list.find( '.et_minical_day' ).text( longDate( day ) );
			if ( sunday ) {
				heading.append( ' ', $( '<span class="et_minical_sunday"></span>' ).text( sunday ) );
			}
			list.find( '.et_minical_events' ).empty().append(
				events.map( function ( event ) {
					return buildEntry( event, day );
				} )
			);
		}
		openDay = day;
		pinned = keep;
		list.prop( 'hidden', false );
		placeList( link );
		decorate();
		if ( keep ) {
			list.trigger( 'focus' );
		}
	}

	function closeList( focusBack ) {
		var day = openDay;
		clearTimeout( timer );
		if ( ! list || ! day ) {
			return;
		}
		openDay = '';
		pinned = false;
		list.prop( 'hidden', true );
		decorate();
		if ( focusBack ) {
			dayLink( day ).trigger( 'focus' );
		}
	}

	function popupIsOpen() {
		return !! document.querySelector( 'dialog.et_popup[open]' );
	}

	function bindList() {
		// Nur Maus (Tippen löst dieselben Ereignisse aus): öffnen beim Überfahren, schließen, wenn der Zeiger weder auf dem
		// Tag noch auf der Liste steht.
		function isMouse( e ) {
			return 'mouse' === ( e.originalEvent || e ).pointerType;
		}
		calendar.on( 'pointerenter', 'td.et_day', function ( e ) {
			if ( ! isMouse( e ) ) {
				return;
			}
			var day = cellDay( $( this ) );
			clearTimeout( timer );
			if ( ! pinned ) {
				timer = setTimeout( function () {
					openList( day, false );
				}, 100 );
			}
		} );
		function leave( e ) {
			if ( ! isMouse( e ) ) {
				return;
			}
			clearTimeout( timer );
			if ( ! pinned ) {
				timer = setTimeout( function () {
					closeList( false );
				}, 300 );
			}
		}
		calendar.on( 'pointerleave', 'td.et_day', leave );
		list.on( 'pointerleave', leave ).on( 'pointerenter', function () {
			clearTimeout( timer );
		} );
		// Ein Termin wird geöffnet: die Liste bleibt stehen, der Fokus kehrt aus dem Popup auf den Link zurück.
		list.on( 'click', '.et_minical_link', function () {
			pinned = true;
			decorate();
		} );
		calendar.on( 'keydown', '.ui-datepicker-prev, .ui-datepicker-next', function ( e ) {
			if ( 'Enter' === e.key || ' ' === e.key ) {
				e.preventDefault();
				$( this ).trigger( 'click' );
			}
		} );
		$( document ).on( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && openDay && ! popupIsOpen() ) {
				closeList( pinned );
			}
		} );
		// Klick oder Fokus außerhalb schließt die Liste.
		$( document ).on( 'mousedown focusin', function ( e ) {
			if ( pinned && ! popupIsOpen() && ! $( e.target ).closest( '.et_minical .ui-datepicker, .et_minical_list, dialog.et_popup' ).length ) {
				closeList( false );
			}
		} );
		// Der Fokus kehrt aus dem Popup auf den Link zurück; ist die Liste geschlossen, auf den Tag.
		document.addEventListener( 'et_popup_closed', function ( e ) {
			var day = e.detail && e.detail.opener ? e.detail.opener.getAttribute( 'data-day' ) : '';
			if ( day && ! openDay ) {
				e.preventDefault();
				dayLink( day ).trigger( 'focus' );
			}
		} );
	}

	$( function () {
		calendar = $( '#et_minicalendar' );
		if ( ! calendar.length ) {
			return;
		}
		buildList();

		var now = window.moment();
		calendar.datepicker( {
			beforeShowDay: beforeShowDay,
			dayNamesMin: [ 'So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa' ],
			firstDay: 1,
			monthNames: MONTHS,
			prevText: text( 'prev' ),
			nextText: text( 'next' ),
			dateFormat: 'yy-mm-dd',
			minDate: now.clone().startOf( 'month' ).subtract( monthsBack, 'months' ).toDate(),
			maxDate: now.clone().add( monthsAhead, 'months' ).endOf( 'month' ).toDate(),
			onChangeMonthYear: function ( year, month ) {
				loadMonthData( year, month );
				// Der Datepicker baut sich nach diesem Aufruf neu auf.
				setTimeout( keepArrowFocus(), 0 );
			},
			onSelect: function ( day ) {
				// Wie oben: erst nach dem Neuaufbau öffnen.
				setTimeout( function () {
					decorate();
					openList( day, true );
				}, 0 );
			},
		} );
		bindList();
		decorate();
		loadMonthData( now.year(), now.month() + 1 );
	} );
} )( jQuery );
