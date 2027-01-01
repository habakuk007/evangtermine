<?php
/**
 * Test helper for the end-to-end tests (tests/e2e). It is loaded as a must-use plugin by the Playground blueprint
 * and is never part of a release (the folder "tests" is listed in .distignore).
 *
 * What it does:
 * - It answers the requests of the plugin to the calendar host with the HTML files in tests/e2e/fixtures
 *   (filter "pre_http_request"), so the tests do not need www.evangelische-termine.de.
 * - It records every request to the calendar host (URL, headers, cookies), so the tests can check what was sent.
 * - It offers a small control interface for the tests: /?et_e2e=<action>
 *
 * The mock is switched off by default ("live" mode: requests go to the real host). The tests switch it on.
 * Do not use this file on a real website: the control interface has no access check.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ET_E2E_CONFIG', 'et_e2e_config' );
define( 'ET_E2E_LOG', 'et_e2e_log' );
define( 'ET_E2E_FIXTURES', dirname( __DIR__ ) . '/fixtures/' );

/**
 * Current settings of the mock.
 *
 * - mode:    "live" (real host) or "mock" (fixtures)
 * - fail:    "" (normal answer), "error" (connection error), "http500" (HTTP status 500) or "image" (only the images fail)
 * - ttl:     null (default of the plugin) or a number of seconds for the filter "evangtermine_cache_ttl"
 * - session: true starts a PHP session on every request
 * - locale:  "" (language of the site) or a locale such as "de_DE"
 * - theme:   "" (theme of the blueprint) or the folder of another installed theme
 * - organisers: true gives event 1002 another organiser and city
 * - minical: true gives the mini calendar multi-day and past events (issue #256) instead of two events in every month
 * - plain:   true gives every event the same category and target group and no highlight
 * - cold_limit: null (default of the plugin) or the number of remote fetches per minute for IDs that are not cached
 *
 * @return array
 */
function et_e2e_config() {
	$config = get_option( ET_E2E_CONFIG );
	return array_merge(
		array(
			'mode'    => 'live',
			'fail'    => '',
			'ttl'     => null,
			'locale'  => '',
			'session' => false,
			'cold_limit' => null,
			// false: the event pages stay off in the JSON mode too (links and popup of 3.x).
			'event_pages' => true,
			// IDs of events that the organiser has locked since the start of the test.
			'locked' => array(),
			// IDs of events that were deleted, and new titles by ID, since the start of the test.
			'deleted' => array(),
			'titles'  => array(),
			// true: 1001, 1006 and 1008 are dates of one series; 1008 is in the future (#312). "dates": et_e2e_series_events() (#321).
			'series'  => false,
			// true: the site is updated to 4.0.0 (issue #123).
			'upgrade' => false,
		),
		is_array( $config ) ? $config : array()
	);
}

/**
 * Reads a fixture file.
 *
 * @param string $name File name without the extension.
 * @return string
 */
function et_e2e_fixture( $name ) {
	$file = ET_E2E_FIXTURES . $name . '.html';
	return is_readable( $file ) ? (string) file_get_contents( $file ) : '';
}

/**
 * JSON of the mini calendar for one month, like the endpoint "json" of the calendar host: a list of {"Veranstaltung": {...}}.
 *
 * @param string $start First day of the month (YYYY-MM-DD).
 * @param string $end   Last day of the month.
 * @param bool   $past  Is `past=2` set?
 * @return string
 */
function et_e2e_minical_json( $start, $end, $past ) {
	$config = et_e2e_config();
	if ( ! empty( $config['minical'] ) ) {
		return et_e2e_minical_multi_json( $start, $end, $past );
	}
	list( $year, $mon ) = array_map( 'intval', explode( '-', $start ) );
	$items              = array();
	foreach ( array(
		5  => 1001,
		12 => 1002,
	) as $day => $id ) {
		$items[] = array(
			'Veranstaltung' => array(
				'ID'            => (string) $id,
				'START'         => sprintf( '%04d-%02d-%02d 18:00:00', $year, $mon, $day ),
				'START_UHRZEIT' => '18:00',
				'_event_TITLE'  => 'Mock-Event ' . $id,
				'_place_NAME'   => 'Gemeindehaus Musterstadt',
				'_person_EMAIL' => 'person@example.org',
			),
		);
	}
	return wp_json_encode( $items );
}

/**
 * Events of the mini calendar around the 15th of the current month (issue #256); the tests set the clock of the browser to
 * that day. Like the calendar host: every event that overlaps the range, past ones only with `past=2`.
 *
 * @param string $start First day of the range.
 * @param string $end   Last day of the range.
 * @param bool   $past  Is `past=2` set?
 * @return string
 */
function et_e2e_minical_multi_json( $start, $end, $past ) {
	$day    = static function ( $number, $offset = 0 ) {
		return gmdate( 'Y-m-d', gmmktime( 0, 0, 0, (int) gmdate( 'n' ) + $offset, $number, (int) gmdate( 'Y' ) ) );
	};
	$events = array(
		array( 2002, $day( 27, -1 ), $day( 5 ), '09.00', 'vonbis', 'Freizeit' ),
		array( 2001, $day( 3 ), '', '10.00', 'vonbis', 'Vergangener Gottesdienst' ),
		array( 2003, $day( 10 ), $day( 20 ), '17.00', 'jeweils', 'Lebendiger Adventskalender' ),
		array( 2004, $day( 18 ), '', '19.30', 'vonbis', 'Konzert' ),
		array( 2006, $day( 22 ), '', '18.00', 'vonbis', 'Offener Kreis' ),
		array( 2005, $day( 25 ), $day( 4, 1 ), '00.00', 'vonbis', 'Ausstellung' ),
	);
	$items  = array();
	foreach ( $events as list( $id, $first, $last, $time, $mode, $title ) ) {
		$until = '' === $last ? $first : $last;
		if ( $first > $end || $until < $start || ( ! $past && $until < $day( 15 ) ) ) {
			continue;
		}
		$items[] = array(
			'Veranstaltung' => array(
				'ID'            => (string) $id,
				'START'         => $first . ' ' . str_replace( '.', ':', $time ) . ':00',
				'END'           => '' === $last ? '0000-00-00 21:00:00' : $last . ' 00:00:00',
				'END_RFC'       => 2006 === $id ? $until . 'T19:00:00.000+01:00' : $until . 'T21:00:00.000+01:00',
				'END_UHRZEIT'   => 2006 === $id ? '' : '21.00',
				'MODE'          => $mode,
				'allDay'        => '00.00' === $time ? '1' : '',
				'START_UHRZEIT' => $time,
				'_event_TITLE'  => $title,
				'_place_NAME'   => 'Gemeindehaus Musterstadt',
			),
		);
	}
	return wp_json_encode( $items );
}

/**
 * Events of the JSON list (issue #116): eight events (November and December, one multi-day event, one with markup in the
 * title and a description with line breaks), cut into pages like the calendar does. All of them carry image URLs, to
 * show that the lists never download an image.
 *
 * @param int $page     Page number.
 * @param int $per_page Events per page (`itemsPerPage`).
 * @return string
 */
function et_e2e_list_json( $page, $per_page, $query = array() ) {
	$items = array();
	foreach ( array_slice( et_e2e_filter_events( et_e2e_events(), $query ), ( $page - 1 ) * $per_page, $per_page ) as $fields ) {
		$items[] = array( 'Veranstaltung' => $fields );
	}
	return wp_json_encode( $items );
}

/**
 * The eight events of the lists (IDs 1001 to 1008) with all fields, as the calendar delivers them.
 *
 * @return array List of field arrays.
 */
function et_e2e_events() {
	$base   = array(
		'MODE'                    => 'vonbis',
		'allDay'                  => '',
		'_event_STATUS'           => 'ok',
		'_event_HIGHLIGHT'        => 'low',
		// Events inherit place 501 and its city; event 1002 only overrides ID and name (its label is "Friedenskirche, Musterstadt").
		'_place_ID'               => '501',
		'_place_GLAT'             => '48.1',
		'_place_GLONG'            => '11.5',
		'_place_CITY'             => 'Musterstadt',
		'_place_NAME'             => 'Gemeindehaus Musterstadt',
		'_user_ID'                => '952',
		'_user_REALNAME'          => 'Evang.-Luth. Kirchengemeinde Musterstadt',
		'_event_EVENTTYPE'        => 'Gottesdienste',
		'_event_PEOPLE'           => 'Alle Zielgruppen',
		'_event_IMAGE'            => 'https://www.evangelische-termine.de/Upload/e2e-image.jpg',
		'_event_THUMBNAIL'        => 'https://www.evangelische-termine.de/Upload/e2e-thumb.jpg',
		'_event_IMAGE_COPYRIGHTS' => 'E2E',
	);
	$events = array(
		array(
			'ID'                       => '1001',
			'START'                    => '2026-11-12 14:30:00',
			'START_RFC'                => '2026-11-12T14:30:00.000+01:00',
			'END_RFC'                  => '2026-11-12T16:30:00.000+01:00',
			'DATUM'                    => 'Donnerstag, 12.11. 14:30-16:30 Uhr',
			'_event_TITLE'             => 'Offener Kreis',
			'_event_SHORT_DESCRIPTION' => 'Nachmittag mit Kaffee, Tee und Gespräch',
			'_poll_ID'                 => '0c296637-8d83-4cc6-81a2-d43208855002',
			'_webform_LINKNAME'        => 'Zur Rückmeldung',
			'_person_NAME'             => 'Erika Beispiel',
			'_person_SURNAME'          => 'Beispiel',
		),
		array(
			'ID'           => '1002',
			'START'        => '2026-11-12 19:30:00',
			'START_RFC'    => '2026-11-12T19:30:00.000+01:00',
			'END_RFC'      => '0000-00-00T21:30:00.000+01:00',
			'DATUM'        => 'Donnerstag, 12.11. 19:30 Uhr',
			'_event_TITLE' => 'Chorprobe der Kantorei',
			'_place_ID'    => '502',
			'_place_NAME'  => 'Friedenskirche',
		),
		array(
			'ID'                       => '1003',
			'START'                    => '2026-11-14 18:00:00',
			'START_RFC'                => '2026-11-14T18:00:00.000+01:00',
			'DATUM'                    => 'Samstag, 14.11. 18 Uhr',
			'_event_TITLE'             => 'Orgelkonzert <script>window.etInjected=1</script>',
			'SUBTITLE'                 => 'Bach & Buxtehude',
			// No map without coordinates (#128).
			'_place_GLAT'              => '0',
			'_place_GLONG'             => '0',
			'_event_EVENTTYPE'         => 'Konzerte / Theater / Musik',
			'_event_SHORT_DESCRIPTION' => "Erste Zeile\r\nZweite <b>Zeile</b>",
		),
		array(
			'ID'               => '1004',
			'START'            => '2026-11-15 10:00:00',
			'START_RFC'        => '2026-11-15T10:00:00.000+01:00',
			'END_RFC'          => '2026-11-17T12:00:00.000+01:00',
			'DATUM'            => 'Sonntag, 15.11. 10 Uhr - Dienstag, 17.11. 12 Uhr',
			'_event_TITLE'     => 'Freizeit am Meer',
			'_event_HIGHLIGHT' => 'high',
		),
		array(
			'ID'           => '1005',
			'START'        => '2026-12-02 09:30:00',
			'START_RFC'    => '2026-12-02T09:30:00.000+01:00',
			'END_RFC'      => '2026-12-02T11:00:00.000+01:00',
			'DATUM'        => 'Mittwoch, 2.12. 9:30-11 Uhr',
			'_event_TITLE' => 'Eltern-Kind-Gruppe',
			// No image of the event, but one of the place (#311).
			'_event_IMAGE' => '',
			'_event_THUMBNAIL' => '',
			'_place_IMAGE' => 'https://www.evangelische-termine.de/Upload/e2e-image.jpg',
			'_place_IMAGE_COPYRIGHTS' => 'Ort E2E',
			'_place_IMAGE_ALT_DESCRIPTION' => 'Gemeindehaus von außen',
		),
		array(
			'ID'               => '1006',
			'START'            => '2026-12-03 15:00:00',
			'START_RFC'        => '2026-12-03T15:00:00.000+01:00',
			'DATUM'            => 'Donnerstag, 3.12. 15 Uhr',
			'_event_TITLE'     => 'Seniorennachmittag',
			'_event_PEOPLE'    => 'Senioren',
			'_event_IMAGE'     => '', // Neither the event nor the place has an image (#311).
			'_event_THUMBNAIL' => '',
			'_event_HIGHLIGHT' => 'rhigh',
		),
		array(
			'ID'           => '1007',
			'START'        => '2026-12-04 20:00:00',
			'START_RFC'    => '2026-12-04T20:00:00.000+01:00',
			'DATUM'        => 'Freitag, 4.12. 20 Uhr',
			'_event_TITLE' => 'Taizé-Andacht',
			// No description and no place (issue #229): the list prints nothing for them.
			'_place_NAME'  => '',
			'_place_CITY'  => '',
		),
		array(
			'ID'           => '1008',
			'START'        => '2026-12-06 10:00:00',
			'START_RFC'    => '2026-12-06T10:00:00.000+01:00',
			'DATUM'        => 'Sonntag, 6.12. 10 Uhr',
			'LITURG_BEZ'   => '2. Advent',
			'_event_TITLE' => 'Gottesdienst zum 2. Advent',
		),
	);
	$result = array();
	$config = et_e2e_config();
	foreach ( $events as $fields ) {
		if ( true === $config['series'] && in_array( $fields['ID'], array( '1001', '1006', '1008' ), true ) ) {
			$fields['_event_ID'] = '2001';
			if ( '1008' === $fields['ID'] ) {
				$fields['START']     = '2036-12-06 14:30:00';
				$fields['START_RFC'] = '2036-12-06T14:30:00.000+01:00';
			}
		}
		$result[] = array_merge( $base, $fields );
	}
	// Setting "organisers": the event 1002 belongs to a second organiser in another city (issue #230).
	$config = et_e2e_config();
	if ( ! empty( $config['organisers'] ) ) {
		$result[1]['_user_ID']       = '988';
		$result[1]['_user_REALNAME'] = 'Dekanat Nebenstadt';
		$result[1]['_place_CITY']    = 'Nebenstadt';
	}
	// Setting "plain": one category, one target group and no highlights (issue #234).
	if ( ! empty( $config['plain'] ) ) {
		foreach ( $result as $index => $fields ) {
			$result[ $index ]['_event_EVENTTYPE'] = 'Gottesdienste';
			$result[ $index ]['_event_PEOPLE']    = 0 === $index ? 'Alle' : 'Alle Zielgruppen';
			$result[ $index ]['_event_HIGHLIGHT'] = 'low';
		}
	}
	return $result;
}

/**
 * Setting "theme": another installed theme for the requests of a test (issue #233), without switching it in the database.
 *
 * @param string $theme Active theme.
 * @return string
 */
function et_e2e_theme( $theme ) {
	$config = et_e2e_config();
	return empty( $config['theme'] ) ? $theme : $config['theme'];
}
add_filter( 'pre_option_stylesheet', 'et_e2e_theme' );
add_filter( 'pre_option_template', 'et_e2e_theme' );

/**
 * Events that are not in any list (issue #110): 2001 is locked (`standby`, answers 410), 30010 belongs to another
 * organiser (`ok`, but in no day list of the test scope, answers 404), 4001 has a title with umlauts and more than
 * 60 characters (slug), 40020 a title without any ASCII character.
 *
 * @return array List of field arrays.
 */
function et_e2e_extra_events() {
	$base = array(
		'MODE'           => 'vonbis',
		'allDay'         => '',
		'_event_STATUS'  => 'ok',
		'_place_NAME'    => 'Gemeindehaus Musterstadt',
		'_user_REALNAME' => 'Evang.-Luth. Kirchengemeinde Musterstadt',
	);
	return array(
		array_merge(
			$base,
			array(
				'ID'            => '2001',
				'START'         => '2026-12-08 19:00:00',
				'START_RFC'     => '2026-12-08T19:00:00.000+01:00',
				'DATUM'         => 'Dienstag, 8.12. 19 Uhr',
				'_event_TITLE'  => 'Gesperrte Veranstaltung',
				'_event_STATUS' => 'standby',
			)
		),
		array_merge(
			$base,
			array(
				'ID'           => '30010',
				'START'        => '2026-12-09 19:00:00',
				'START_RFC'    => '2026-12-09T19:00:00.000+01:00',
				'DATUM'        => 'Mittwoch, 9.12. 19 Uhr',
				'_event_TITLE' => 'Veranstaltung eines anderen Veranstalters',
			)
		),
		array_merge(
			$base,
			array(
				'ID'           => '4001',
				'START'        => '2026-12-10 18:30:00',
				'START_RFC'    => '2026-12-10T18:30:00.000+01:00',
				'DATUM'        => 'Donnerstag, 10.12. 18:30 Uhr',
				'_event_TITLE' => 'Größe Äpfel, Öl & Übermut: Ein außergewöhnlich langer Titel für den Gemeindeabend im Advent',
			)
		),
		array_merge(
			$base,
			array(
				'ID'           => '40020',
				'START'        => '2026-12-11 18:30:00',
				'START_RFC'    => '2026-12-11T18:30:00.000+01:00',
				'DATUM'        => 'Freitag, 11.12. 18:30 Uhr',
				'_event_TITLE' => 'Лобзанье',
			)
		),
		// Internal event (issue #297): only in lists with dest=all or dest=intern.
		array_merge(
			$base,
			array(
				'ID'                 => '4003',
				'START'              => '2026-12-12 18:30:00',
				'START_RFC'          => '2026-12-12T18:30:00.000+01:00',
				'DATUM'              => 'Samstag, 12.12. 18:30 Uhr',
				'_event_TITLE'       => 'Interne Besprechung',
				'_event_DESTINATION' => 'intern',
			)
		),
		// Input mask with many fields of its own (D59), on a Sunday; the fields are in et_e2e_event_json().
		array_merge(
			$base,
			array(
				'ID'                      => '4004',
				'START'                   => '2026-12-13 17:00:00',
				'START_RFC'               => '2026-12-13T17:00:00.000+01:00',
				'DATUM'                   => 'Sonntag, 13.12. 17 Uhr',
				'LITURG_BEZ'              => '3. Advent',
				'_event_TITLE'            => 'Waldweihnacht',
				'_event_LONG_DESCRIPTION' => 'Wir gehen mit Laternen durch den Wald.',
				'_event_PEOPLE'           => 'Alle Zielgruppen',
				'_event_EVENTTYPE'        => 'Gottesdienste',
				'_place_STREET_NR'        => 'Am Waldrand 1',
				'_place_CITY'             => 'Musterstadt',
			)
		),
	);
}

/**
 * Answer of `json?ID=<ID>` like the calendar host: the `detail` block and the event, or the plain text for an unknown ID.
 * A locked event is returned too (the calendar does not hide it here).
 *
 * @param string $id Event ID.
 * @return string
 */
function et_e2e_event_json( $id ) {
	$config = et_e2e_config();
	foreach ( array_merge( et_e2e_events(), et_e2e_extra_events(), 'dates' === $config['series'] ? et_e2e_series_events() : array() ) as $fields ) {
		if ( $id === $fields['ID'] ) {
			if ( in_array( $id, array_map( 'strval', (array) $config['deleted'] ), true ) ) {
				break;
			}
			if ( in_array( $id, array_map( 'strval', (array) $config['locked'] ), true ) ) {
				$fields['_event_STATUS'] = 'standby';
			}
			if ( isset( $config['titles'][ $id ] ) ) {
				$fields['_event_TITLE'] = $config['titles'][ $id ];
			}
			$detail = array( 'Zielgruppe' => '<p>Alle Interessierten</p>' );
			if ( '4004' === $id ) {
				$detail = array(
					'Bereich'                      => 'Gottesdienste im Freien',
					'Pfarramt'                     => 'Pfarramt Musterstadt',
					'Telefon des Pfarramtes'       => '0911 123456 0',
					'Emailadresse des Pfarramts'   => 'pfarramt.musterstadt-am-langen-wald@example.org',
					'politische Gemeinde des Gottesdienstortes' => 'Musterstadt',
					'Verantwortlich'               => 'Anna Muster',
					'Mitwirkende'                  => 'Posaunenchor Musterstadt',
					'Treffpunkt / Wegbeschreibung' => 'Parkplatz am Waldrand',
					'Eintritt'                     => 'Eintritt frei',
					'Ausweichtermin und/oder Ort'  => 'Auch bei Schnee (entfällt bei Sturm). Aktuelle Infos auf der Startseite der Gemeinde.',
					'Bergbahn'                     => 'Nein',
					'familienfreundlich'           => 'Ja',
					'Laternen'                     => 'Bitte selbst mitbringen',
				);
			}
			return wp_json_encode(
				array(
					'detail' => $detail,
					'0'      => array( 'Veranstaltung' => $fields ),
				)
			);
		}
	}
	return 'Diese Veranstaltung existiert nicht.';
}

/**
 * Events of a sitemap request. Their dates follow the current day, because a sitemap lists upcoming events only: 5001 and
 * 5002 within the year, and later 5003 (organiser highlight) and 5004 (no highlight, not in the sitemap).
 *
 * @param string $start First day of the request (YYYY-MM-DD).
 * @return string
 */
function et_e2e_sitemap_json( $start ) {
	$near  = strtotime( $start ) < time() + 30 * DAY_IN_SECONDS;
	$items = array();
	foreach ( $near ? array( 5001 => 'low', 5002 => 'low' ) : array( 5003 => 'rhigh', 5004 => 'low' ) as $id => $highlight ) {
		$day     = gmdate( 'Y-m-d', strtotime( $start ) + ( $id - 4990 ) * DAY_IN_SECONDS );
		$items[] = array(
			'Veranstaltung' => array_merge(
				et_e2e_events()[0],
				array(
					'ID'               => (string) $id,
					'_event_TITLE'     => 'Sitemap ' . $id,
					'START'            => $day . ' 10:00:00',
					'START_RFC'        => $day . 'T10:00:00.000+01:00',
					'END_RFC'          => $day . 'T11:00:00.000+01:00',
					'_event_HIGHLIGHT' => $highlight,
					'_event_MODIFIED'  => '16.07.2026 15:49',
				)
			),
		);
	}
	return wp_json_encode( $items );
}

/**
 * Dates of the series for the setting `series: "dates"` (issue #321). They follow the current day.
 *
 * Organiser 952: 6001, 6002 and the past 6005, 6006 (`_event_ID` 3001), the detached 6003 in another place (3002) and the
 * cancelled 6004 (3003), all "Kirchenkaffee"; the internal 6009 and 6010 (3020); 6011, the only date of 3030. Organiser
 * 988: 6007 and 6008 (3010) with the same title.
 *
 * @return array List of field arrays in the order of their start.
 */
function et_e2e_series_events() {
	$place  = array( '_place_NAME' => 'Friedenskirche' );
	$other  = array( '_user_ID' => '988', '_user_REALNAME' => 'Dekanat Nebenstadt' );
	$intern = array( '_event_TITLE' => 'Teamsitzung', '_event_DESTINATION' => 'intern' );
	$dates  = array(
		array( '6006', -14, '3001', array() ),
		array( '6005', -7, '3001', array() ),
		array( '6001', 7, '3001', array() ),
		array( '6007', 8, '3010', $other ),
		array( '6009', 9, '3020', $intern ),
		array( '6011', 10, '3030', array( '_event_TITLE' => 'Gemeindefest' ) ),
		array( '6002', 14, '3001', array() ),
		array( '6008', 15, '3010', $other ),
		array( '6010', 16, '3020', $intern ),
		array( '6003', 21, '3002', $place ),
		array( '6004', 28, '3003', array( '_event_TITLE' => 'entfällt: Kirchenkaffee' ) ),
	);
	$names  = array( 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' );
	$events = array();
	foreach ( $dates as $date ) {
		$start    = ( new DateTimeImmutable( 'today 15:00', new DateTimeZone( 'Europe/Berlin' ) ) )->modify( $date[1] . ' days' );
		$events[] = array_merge(
			array(
				'ID'                      => $date[0],
				'START'                   => $start->format( 'Y-m-d H:i:s' ),
				'START_RFC'               => $start->format( 'Y-m-d\TH:i:s.000P' ),
				'END_RFC'                 => $start->modify( '+2 hours' )->format( 'Y-m-d\TH:i:s.000P' ),
				'DATUM'                   => $names[ (int) $start->format( 'w' ) ] . $start->format( ', j.n. ' ) . '15-17 Uhr',
				'MODE'                    => 'vonbis',
				'allDay'                  => '',
				'_event_ID'               => $date[2],
				'_event_STATUS'           => 'ok',
				'_event_HIGHLIGHT'        => 'low',
				'_event_TITLE'            => 'Kirchenkaffee',
				'_event_LONG_DESCRIPTION' => 'Kaffee und Gespräche nach dem Gottesdienst.',
				'_event_MODIFIED'         => '16.07.2026 15:49',
				'_place_ID'               => '501',
				'_place_NAME'             => 'Gemeindehaus Musterstadt',
				'_place_CITY'             => 'Musterstadt',
				'_user_ID'                => '952',
				'_user_REALNAME'          => 'Evang.-Luth. Kirchengemeinde Musterstadt',
			),
			$date[3]
		);
	}
	return $events;
}

/**
 * Answer to a list request for these dates: organisers, internal dates, one day, a range and pages like the calendar. Without
 * `past=2` only the dates that are not over.
 *
 * @param array $query Query parameters.
 * @return string
 */
function et_e2e_series_json( $query ) {
	$get   = static function ( $key, $default = '' ) use ( $query ) {
		return isset( $query[ $key ] ) && is_scalar( $query[ $key ] ) ? (string) $query[ $key ] : $default;
	};
	$day   = implode( '-', array_reverse( explode( '.', $get( 'date' ) ) ) );
	$items = array();
	foreach ( et_e2e_series_events() as $fields ) {
		$date = substr( $fields['START'], 0, 10 );
		if ( ! in_array( $fields['_user_ID'], explode( ',', $get( 'vid' ) ), true )
			|| ( isset( $fields['_event_DESTINATION'] ) && ! in_array( $get( 'dest' ), array( 'all', 'intern' ), true ) )
			|| ( '' !== $day && $day !== $date )
			|| $date < $get( 'start', '0' ) || $date > $get( 'end', '9999' )
			|| ( '2' !== $get( 'past' ) && $date < gmdate( 'Y-m-d' ) ) ) {
			continue;
		}
		$items[] = array( 'Veranstaltung' => $fields );
	}
	$size = max( 1, (int) $get( 'itemsPerPage', '20' ) );
	return wp_json_encode( array_slice( $items, ( max( 1, (int) $get( 'pageID' ) ) - 1 ) * $size, $size ) );
}

/**
 * Answer of a day list (`json?...&date=DD.MM.YYYY&past=2...`): the events of the lists (never the locked or foreign
 * ones, never the extra ones except 4001 and 40020) that cover the day, and only if the scope of the request is the scope
 * of the test site (organiser 952 or region 407). Organiser 777 has only the event 30010. Any other scope gets an empty list, as a calendar would for an
 * organiser without events.
 *
 * @param array $query Query parameters.
 * @return string
 */
function et_e2e_day_json( $query ) {
	$vid    = isset( $query['vid'] ) && is_scalar( $query['vid'] ) ? (string) $query['vid'] : '';
	$region = isset( $query['region'] ) && is_scalar( $query['region'] ) ? (string) $query['region'] : '';
	$vids  = explode( ',', $vid );
	$own   = in_array( '952', $vids, true ) || in_array( '407', explode( ',', $region ), true );
	$other = in_array( '777', $vids, true );
	if ( ! $own && ! $other ) {
		return '[]';
	}
	$extra  = et_e2e_extra_events();
	$events = array_merge( $own ? array_merge( et_e2e_events(), array_slice( $extra, 2 ) ) : array(), $other ? array( $extra[1] ) : array() );
	$parts = explode( '.', isset( $query['date'] ) && is_scalar( $query['date'] ) ? (string) $query['date'] : '' );
	$day   = 3 === count( $parts ) ? $parts[2] . '-' . $parts[1] . '-' . $parts[0] : '';
	$items = array();
	$dest  = isset( $query['dest'] ) ? $query['dest'] : 'extern';
	foreach ( $events as $fields ) {
		if ( isset( $fields['_event_DESTINATION'] ) && 'intern' === $fields['_event_DESTINATION'] && ! in_array( $dest, array( 'all', 'intern' ), true ) ) {
			continue;
		}
		$first = substr( $fields['START'], 0, 10 );
		$last  = isset( $fields['END_RFC'] ) && preg_match( '/^(\d{4}-\d{2}-\d{2})T/', $fields['END_RFC'], $m ) ? max( $first, $m[1] ) : $first;
		if ( $day >= $first && $day <= $last ) {
			$items[] = array( 'Veranstaltung' => $fields );
		}
	}
	return wp_json_encode( $items );
}

/**
 * Applies the visitor filters that the tests use to the mock events: search (title), month ("M.YY"), regional highlights (like the calendar, `highlight=rhigh` is ignored),
 * category (`eventtype`, only the event 1003 is a concert, type 4).
 *
 * @param array $events Events (fields of `Veranstaltung`).
 * @param array $query  Query parameters of the request.
 * @return array
 */
function et_e2e_filter_events( array $events, array $query ) {
	$get = function ( $key ) use ( $query ) {
		return isset( $query[ $key ] ) && is_scalar( $query[ $key ] ) ? (string) $query[ $key ] : '';
	};
	$out = array();
	foreach ( $events as $fields ) {
		if ( preg_match( '/^[0-9]+$/', $get( 'vid' ) ) && isset( $fields['_user_ID'] ) && $fields['_user_ID'] !== $get( 'vid' ) ) {
			continue;
		}
		if ( '' !== $get( 'q' ) && false === stripos( $fields['_event_TITLE'], $get( 'q' ) ) ) {
			continue;
		}
		if ( '' !== $get( 'month' ) ) {
			$month = ltrim( substr( $fields['START'], 5, 2 ), '0' ) . '.' . substr( $fields['START'], 2, 2 );
			if ( $month !== $get( 'month' ) ) {
				continue;
			}
		}
		if ( 'high' === $get( 'highlight' ) && ( ! isset( $fields['_event_HIGHLIGHT'] ) || 'high' !== $fields['_event_HIGHLIGHT'] ) ) {
			continue;
		}
		if ( '' !== $get( 'eventtype' ) && ( '1003' === $fields['ID'] ? '4' : '1' ) !== $get( 'eventtype' ) ) {
			continue;
		}
		if ( preg_match( '/^[1-9][0-9]*$/', $get( 'place' ) ) && ( isset( $fields['_place_ID'] ) ? $fields['_place_ID'] : '501' ) !== $get( 'place' ) ) {
			continue;
		}
		$out[] = $fields;
	}
	return $out;
}

/**
 * Number of the events of a request (for the XML count).
 *
 * @param array $query Query parameters.
 * @return int
 */
function et_e2e_count_events( array $query ) {
	return count( json_decode( et_e2e_list_json( 1, 1000, $query ), true ) );
}

/**
 * Picks the answer of the calendar host for one request.
 *
 * @param string $module Requested module (veranstaltungen-php, detail-php, teaser, panels, json, detail-bt).
 * @param array  $query  Query parameters of the request.
 * @param bool   $from_data_layer Is the request from the data layer (lists) and not from the mini calendar proxy?
 * @return string
 */
function et_e2e_response_body( $module, $query, $from_data_layer = false ) {
	$get = function ( $key ) use ( $query ) {
		return isset( $query[ $key ] ) && is_scalar( $query[ $key ] ) ? (string) $query[ $key ] : '';
	};

	// Single event (issue #110): `json?ID=<ID>`; the day list of the scope check has a date.
	if ( 'json' === $module && '' !== $get( 'ID' ) ) {
		return et_e2e_event_json( $get( 'ID' ) );
	}
	if ( 'json' === $module && $from_data_layer && 'dates' === et_e2e_config()['series'] ) {
		return et_e2e_series_json( $query );
	}
	if ( 'json' === $module && '' !== $get( 'date' ) ) {
		return et_e2e_day_json( $query );
	}
	// Sitemap and feeds (data layer): the only requests of the plugin with `end`.
	if ( 'json' === $module && '' !== $get( 'end' ) && '2' === $get( 'past' ) && $from_data_layer ) {
		// Past events of the calendar feed (#301): one in the last week.
		return strtotime( $get( 'start' ) ) > time() - 10 * DAY_IN_SECONDS ? str_replace( array( '"5001"', 'Sitemap 5001' ), array( '"5000"', 'Sitemap 5000' ), wp_json_encode( array_slice( json_decode( et_e2e_sitemap_json( gmdate( 'Y-m-d', time() - 13 * DAY_IN_SECONDS ) ), true ), 0, 1 ) ) ) : '[]';
	}
	if ( 'json' === $module && '' !== $get( 'end' ) && $from_data_layer ) {
		return et_e2e_sitemap_json( $get( 'start' ) );
	}
	// Mini calendar (through the proxy of the plugin, not from the data layer): the events between `start` and `end`.
	if ( 'json' === $module && '' !== $get( 'start' ) && ! $from_data_layer ) {
		return et_e2e_minical_json( $get( 'start' ), $get( 'end' ), '2' === $get( 'past' ) );
	}
	// Event list of the JSON mode: the organiser 1474 has no events, a search for "nichts" finds none, page 2 has other events.
	if ( 'json' === $module ) {
		if ( '1474' === $get( 'vid' ) || false !== strpos( $get( 'q' ), 'nichts' ) ) {
			return '[]';
		}
		return et_e2e_list_json( max( 1, (int) $get( 'pageID' ) ), max( 1, (int) $get( 'itemsPerPage' ) ), $query );
	}
	// Total number of the list (data layer, `xml?...&itemsPerPage=1`).
	if ( 'xml' === $module ) {
		$total = ( '1474' === $get( 'vid' ) || false !== strpos( $get( 'q' ), 'nichts' ) ) ? 0 : et_e2e_count_events( $query );
		return '<?xml version="1.0" encoding="UTF-8"?><root><Export><meta><totalItems>' . $total . '</totalItems><months><month key="all">alle Termine</month><month key="11.26">November 2026</month><month key="12.26">Dezember 2026</month></months></meta></Export></root>';
	}
	// Lookup lists of the calendar (filter options).
	if ( 'service/eventtypes.json' === $module ) {
		return '[{"id":"1","name":"Gottesdienste"},{"id":"4","name":"Konzerte / Theater / Musik"}]';
	}
	if ( 'service/people.json' === $module ) {
		return '[{"id":"0","name":"alle"},{"id":"5","name":"Kinder"},{"id":"30","name":"Senioren"}]';
	}
	if ( 'service/subregions.json' === $module ) {
		return '[{"id":407,"name":"Weilheim"}]';
	}
	if ( 'service/channels-952.json' === $module ) {
		return '[{"id":"7","name":"Gemeindebrief"},{"id":"9","name":"Jugendarbeit"}]';
	}
	if ( 'detail-bt' === $module ) {
		return et_e2e_fixture( 'detail-bt' );
	}

	if ( 'detail-php' === $module ) {
		return '1001' === $get( 'ID' ) ? et_e2e_fixture( 'detail' ) : et_e2e_fixture( 'detail-error' );
	}

	if ( 'teaser' === $module ) {
		if ( '2' === $get( 'tpl' ) ) {
			return et_e2e_fixture( 'teaser-tpl2' );
		}
		return 'nocss' === $get( 'css' ) ? et_e2e_fixture( 'teaser-tpl1-nocss' ) : et_e2e_fixture( 'teaser-tpl1-css' );
	}

	if ( 'panels' === $module ) {
		return et_e2e_fixture( 'panels' );
	}

	// veranstaltungen-php: the organiser 1474 has no events, a search has its own result, page 2 has other events.
	$search = $get( 'q' );
	if ( '1474' === $get( 'vid' ) || false !== strpos( $search, 'nichts' ) ) {
		$body = et_e2e_fixture( 'list-empty' );
	} elseif ( '' !== $search ) {
		$body = et_e2e_fixture( 'list-search' );
	} elseif ( (int) $get( 'pageID' ) > 1 ) {
		$body = et_e2e_fixture( 'list-page2' );
	} else {
		$body = et_e2e_fixture( 'list-page1' );
	}

	// Like the real host, the links repeat the search term.
	$suffix = '' !== $search ? '&amp;q=' . esc_attr( $search ) : '';
	return str_replace( '{{LINK_SUFFIX}}', $suffix, $body );
}

/**
 * Records the requests to the calendar host and answers them in "mock" mode.
 *
 * @param false|array|WP_Error $pre  Short-circuit value.
 * @param array                $args Request arguments.
 * @param string               $url  Request URL.
 * @return false|array|WP_Error
 */
function et_e2e_pre_http_request( $pre, $args, $url ) {
	$parts  = wp_parse_url( $url );
	$module = isset( $parts['path'] ) ? ltrim( $parts['path'], '/' ) : '';
	// Images of the calendar are logged (module "image"): the lists must never download one, the panels download each one once.
	if ( 0 === strpos( $module, 'Upload/' ) ) {
		$module = 'image';
	}
	if ( ! in_array( $module, array( 'veranstaltungen-php', 'detail-php', 'teaser', 'panels', 'json', 'xml', 'detail-bt', 'image', 'service/eventtypes.json', 'service/people.json', 'service/subregions.json', 'service/channels-952.json' ), true ) ) {
		return $pre;
	}

	$query = array();
	if ( isset( $parts['query'] ) ) {
		parse_str( $parts['query'], $query );
	}

	$log   = get_option( ET_E2E_LOG );
	$log   = is_array( $log ) ? $log : array();
	$log[] = array(
		'url'                => $url,
		'scheme'             => isset( $parts['scheme'] ) ? $parts['scheme'] : '',
		'host'               => isset( $parts['host'] ) ? $parts['host'] : '',
		'module'             => $module,
		'query'              => $query,
		'headers'            => isset( $args['headers'] ) ? (array) $args['headers'] : array(),
		'cookies'            => isset( $args['cookies'] ) ? count( (array) $args['cookies'] ) : 0,
		'user_agent'         => isset( $args['user-agent'] ) ? (string) $args['user-agent'] : '',
		'timeout'            => isset( $args['timeout'] ) ? $args['timeout'] : null,
		'reject_unsafe_urls' => ! empty( $args['reject_unsafe_urls'] ),
	);
	update_option( ET_E2E_LOG, $log, false );

	$config = et_e2e_config();
	if ( 'mock' !== $config['mode'] ) {
		return $pre;
	}
	if ( 'error' === $config['fail'] ) {
		return new WP_Error( 'http_request_failed', 'E2E mock: simulated connection error' );
	}

	if ( 'image' === $module ) {
		if ( 'image' === $config['fail'] ) {
			return new WP_Error( 'http_request_failed', 'E2E mock: images are not available' );
		}
		// A 1 x 1 pixel PNG, like a real image host answers with the image.
		return array(
			'headers'  => array( 'content-type' => 'image/png' ),
			'body'     => base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Test image.
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	// Which part of the plugin asks: the data layer (lists) or the mini calendar proxy (both send `d=0&month=M.YY`).
	$from_data_layer = false;
	foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- test mock.
		if ( isset( $frame['class'] ) && 'Evangtermine_Datalayer' === $frame['class'] ) {
			$from_data_layer = true;
			break;
		}
	}

	// "count": only the request for the number of events fails.
	$status = 'http500' === $config['fail'] || ( 'count' === $config['fail'] && 'xml' === $module ) ? 500 : 200;
	return array(
		'headers'  => array( 'content-type' => 'text/html; charset=UTF-8' ),
		'body'     => 200 === $status ? et_e2e_response_body( $module, $query, $from_data_layer ) : 'Internal Server Error',
		'response' => array(
			'code'    => $status,
			'message' => 200 === $status ? 'OK' : 'Internal Server Error',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}
add_filter( 'pre_http_request', 'et_e2e_pre_http_request', 10, 3 );

/**
 * Cache lifetime from the settings of the mock.
 *
 * @param int $ttl Lifetime in seconds.
 * @return int
 */
function et_e2e_cache_ttl( $ttl ) {
	$config = et_e2e_config();
	return null === $config['ttl'] ? $ttl : (int) $config['ttl'];
}
add_filter( 'evangtermine_cache_ttl', 'et_e2e_cache_ttl' );

/**
 * Counts how often the action "evangtermine_cache_cleared" fires (the button "Clear cache").
 */
function et_e2e_count_cache_cleared() {
	update_option( 'et_e2e_cleared_fired', (int) get_option( 'et_e2e_cleared_fired', 0 ) + 1, false );
}
add_action( 'evangtermine_cache_cleared', 'et_e2e_count_cache_cleared' );

/**
 * Simulates an AMP page (the AMP plugin is not installed in the tests): ?et_e2e_amp=1 makes the filter "evangtermine_is_amp" true.
 *
 * @param bool $is_amp Whether the plugin thinks the request is an AMP request.
 * @return bool
 */
function et_e2e_is_amp( $is_amp ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- test helper
	return isset( $_GET['et_e2e_amp'] ) ? true : $is_amp;
}
add_filter( 'evangtermine_is_amp', 'et_e2e_is_amp' );

/**
 * Starts a PHP session if the tests ask for it (to check that the plugin works with and without a session).
 */
function et_e2e_maybe_start_session() {
	$config = et_e2e_config();
	if ( $config['session'] && PHP_SESSION_NONE === session_status() && ! headers_sent() ) {
		// The default folder for session files does not exist in WordPress Playground.
		if ( ! is_dir( (string) session_save_path() ) ) {
			session_save_path( get_temp_dir() );
		}
		session_start();
	}
}
add_action( 'init', 'et_e2e_maybe_start_session', 1 );

/**
 * Puts the widget of the plugin into the footer sidebar of Twenty Twenty-One if it is not there.
 *
 * The blueprint does this once. But in some starts of Playground (2 of 7 jobs in the first CI run) the sidebar had
 * the default widgets of WordPress again afterwards. The likely reason: WordPress checks the sidebars after the
 * change of the theme at a moment when the plugin is not active yet, and removes the widget it does not know.
 */
function et_e2e_place_widget() {
	if ( ! class_exists( 'EtWidget' ) || get_option( 'theme_switched' ) ) {
		return;
	}
	$sidebars = get_option( 'sidebars_widgets' );
	$sidebars = is_array( $sidebars ) ? $sidebars : array();
	if ( isset( $sidebars['sidebar-1'] ) && array( 'etwidget-2' ) === $sidebars['sidebar-1'] ) {
		return;
	}

	$instances = get_option( 'widget_etwidget' );
	if ( ! is_array( $instances ) || ! isset( $instances[2] ) ) {
		update_option(
			'widget_etwidget',
			array(
				2              => array(
					'title'        => 'Nächste Veranstaltungen',
					'vid'          => 'all',
					'region'       => '407',
					'itemsPerPage' => '3',
					'tpl'          => '2',
				),
				'_multiwidget' => 1,
			)
		);
	}
	foreach ( $sidebars as $name => $widgets ) {
		if ( is_array( $widgets ) ) {
			$sidebars[ $name ] = array_values( array_diff( $widgets, array( 'etwidget-2' ) ) );
		}
	}
	$sidebars['sidebar-1'] = array( 'etwidget-2' );
	wp_set_sidebars_widgets( $sidebars );
}
add_action( 'init', 'et_e2e_place_widget', 100 );

/**
 * Deletes the cached teaser output of the plugin (transients "et_stream_*").
 */
function et_e2e_clear_cache() {
	global $wpdb;
	// Also the data layer (evangtermine_dl_, evangtermine_ds_, evangtermine_dk_, evangtermine_dc_), the diagnostics (evangtermine_dg_), the cache index and the cache settings.
	$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%transient%et%stream%' OR option_name REGEXP 'transient(_timeout)?_evangtermine_d[lskcg]_'" );
	delete_option( 'evangtermine_cache_index' );
	delete_option( 'evangtermine_ttl_list' );
	delete_option( 'evangtermine_ttl_event' );
	foreach ( $names as $name ) {
		delete_option( $name );
	}
	wp_cache_flush();
}

/**
 * Writes plugin options directly into the database (without the cleaning of the options page).
 *
 * @param array $options Option names and values.
 */
function et_e2e_set_options( $options ) {
	foreach ( $options as $name => $value ) {
		if ( 'evangtermine_version' === $name && '' === $value ) {
			delete_option( $name ); // As before the first request of a version that stores it.
			continue;
		}
		if ( in_array( $name, array( 'vid', 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost', 'evangtermine_mode', 'evangtermine_mode_notice_dismissed', 'evangtermine_scope', 'evangtermine_popup', 'evangtermine_matomo', 'evangtermine_google_maps', 'evangtermine_map', 'evangtermine_series', 'evangtermine_feed_links', 'evangtermine_version', 'evangtermine_calendar_page', 'evangtermine_base_view', 'evangtermine_internal_robots' ), true ) ) {
			update_option( $name, is_array( $value ) ? $value : (string) $value );
		}
	}
}

/**
 * Which options of the plugin exist: names of the options, the widget option and the cached answers (transients).
 *
 * @return array
 */
function et_e2e_uninstall_state() {
	global $wpdb;
	$names = array( 'vid', 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost', 'evangtermine_mode', 'evangtermine_mode_notice_dismissed', 'evangtermine_scope', 'widget_etwidget', 'et_e2e_unrelated');
	$found = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name IN ('" . implode( "','", $names ) . "') ORDER BY option_name" );
	$cache = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%transient%et_stream_%' ORDER BY option_name" );
	$other = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '%transient%et_e2e_unrelated'" );
	return array(
		'options'   => $found,
		'cache'     => $cache,
		'unrelated' => $other,
	);
}

/**
 * What happened since the last reset: the requests to the calendar host and the content of wp-content/debug.log.
 *
 * @return array
 */
function et_e2e_state() {
	$log  = get_option( ET_E2E_LOG );
	$file = WP_CONTENT_DIR . '/debug.log';
	return array(
		'requests' => is_array( $log ) ? $log : array(),
		'debugLog' => file_exists( $file ) ? (string) file_get_contents( $file ) : '',
	);
}

/**
 * Prints the state at the end of every page, so the tests can read it without another request.
 * Only after the tests have called "reset" at least once.
 */
function et_e2e_print_state() {
	if ( false === get_option( ET_E2E_CONFIG ) ) {
		return;
	}
	echo '<script type="application/json" id="et-e2e-state">' . wp_json_encode( et_e2e_state(), JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>';
}
add_action( 'wp_footer', 'et_e2e_print_state', 9999 );
add_action( 'admin_footer', 'et_e2e_print_state', 9999 );

/**
 * The event pages are on in the JSON mode regardless of the plugin version (they are inactive below 4.0.0, see
 * Evangtermine_Eventpage::is_enabled()), so the tests can reach them before the release.
 *
 * @return bool
 */
function et_e2e_event_pages_enabled() {
	$config = et_e2e_config();
	return $config['event_pages'] && class_exists( 'Evangtermine_Mode' ) && Evangtermine_Mode::is_json();
}
add_filter( 'evangtermine_event_pages_enabled', 'et_e2e_event_pages_enabled' );

/**
 * Version that decides about the upgrade to 4.0. Without `upgrade` it is below 4.0.0, so the upgrade does not run in the
 * middle of the other tests.
 *
 * @param string $version Version of the plugin.
 * @return string
 */
function et_e2e_upgrade_version( $version ) {
	$config = et_e2e_config();
	return $config['upgrade'] ? '4.0.0' : '3.9.0';
}
add_filter( 'evangtermine_upgrade_version', 'et_e2e_upgrade_version' );

/**
 * Upgrade in a cron job: another plugin builds and stores the rewrite rules later in the same request.
 *
 * @return void
 */
function et_e2e_flush_in_cron() {
	if ( wp_doing_cron() && et_e2e_config()['upgrade'] ) {
		flush_rewrite_rules( false );
	}
}
add_action( 'wp_loaded', 'et_e2e_flush_in_cron' );

/**
 * Cold-miss limit from the settings of the mock.
 *
 * @param int $limit Limit per minute.
 * @return int
 */
function et_e2e_cold_limit( $limit ) {
	$config = et_e2e_config();
	return null === $config['cold_limit'] ? $limit : (int) $config['cold_limit'];
}
add_filter( 'evangtermine_cold_miss_limit', 'et_e2e_cold_limit' );

/**
 * Entries per file in the sitemap of WordPress core and of the sitemap plugins (action `plugins`), to test the split.
 *
 * @param int $limit Limit.
 * @return int
 */
function et_e2e_sitemap_limit( $limit ) {
	$wanted = (int) get_option( 'et_e2e_sitemap_limit', 0 );
	return $wanted > 0 ? $wanted : $limit;
}
add_filter( 'wp_sitemaps_max_urls', 'et_e2e_sitemap_limit', 100 );
add_filter( 'sm_sitemap_entries_per_page', 'et_e2e_sitemap_limit' );

/**
 * Counts how often WordPress rebuilt the rewrite rules (the plugin must flush only after a change, not on every request).
 */
function et_e2e_count_rewrite_flush() {
	update_option( 'et_e2e_flush_count', (int) get_option( 'et_e2e_flush_count', 0 ) + 1, false );
}
add_action( 'update_option_rewrite_rules', 'et_e2e_count_rewrite_flush' );

/**
 * A tracker of a third-party plugin (issue #198): prints a marker in wp_head and wp_footer, as Matomo or Site Kit do.
 */
function et_e2e_tracker_head() {
	echo '<script id="et-e2e-tracker-head">window.__tracked = ( window.__tracked || [] ).concat( [ "head" ] );</script>';
}
function et_e2e_tracker_footer() {
	echo '<script id="et-e2e-tracker-footer">window.__tracked = ( window.__tracked || [] ).concat( [ "footer" ] );</script>';
}
add_action( 'wp_head', 'et_e2e_tracker_head' );
add_action( 'wp_footer', 'et_e2e_tracker_footer' );

/**
 * Site language of the test (issue #227), through the filter of get_locale(). The setting "locale" of the mock; the
 * WordPress language files are not needed for the translations of the plugin.
 *
 * @param string $locale Locale of the site.
 * @return string
 */
function et_e2e_locale( $locale ) {
	$config = et_e2e_config();
	return empty( $config['locale'] ) ? $locale : (string) $config['locale'];
}
add_filter( 'locale', 'et_e2e_locale' );

/**
 * Lets switch_to_locale() accept the German locales although their core language packs are not installed.
 *
 * @param array $languages Installed languages.
 * @return array
 */
function et_e2e_available_languages( $languages ) {
	return array_unique( array_merge( $languages, array( 'de_DE', 'de_DE_formal' ) ) );
}
add_filter( 'get_available_languages', 'et_e2e_available_languages' );

// The tests write their own language packs; WordPress must not download the real ones over them.
add_filter( 'automatic_updater_disabled', '__return_true' );

/**
 * Empties the language packs that an earlier test wrote: a pack without strings. They are not deleted, because in
 * WordPress Playground a worker cannot write a file again after another worker has deleted it.
 */
function et_e2e_empty_language_packs() {
	foreach ( (array) glob( WP_LANG_DIR . '/plugins/evangtermine-*' ) as $file ) {
		if ( preg_match( '/evangtermine-([A-Za-z_]+)\.(mo|l10n\.php)$/', $file, $match ) ) {
			et_e2e_write_language_pack( $match[1], array(), 'mo' === $match[2] ? 'mo' : 'php' );
		}
	}
}

/**
 * Writes a language pack of the plugin, as WordPress.org would ship it: ".mo" or (WordPress 6.5+) ".l10n.php".
 *
 * @param string $locale   Locale.
 * @param array  $messages Originals and their translations.
 * @param string $format   "mo" or "php".
 */
function et_e2e_write_language_pack( $locale, array $messages, $format ) {
	wp_mkdir_p( WP_LANG_DIR . '/plugins' );
	$file = WP_LANG_DIR . '/plugins/evangtermine-' . sanitize_file_name( $locale );
	if ( 'php' === $format ) {
		file_put_contents( $file . '.l10n.php', '<?php return ' . var_export( array( 'messages' => $messages ), true ) . ';' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- test helper.
		return;
	}
	require_once ABSPATH . WPINC . '/pomo/mo.php';
	$mo = new MO();
	foreach ( $messages as $original => $translation ) {
		$mo->add_entry(
			array(
				'singular'     => $original,
				'translations' => array( $translation ),
			)
		);
	}
	$mo->export_to_file( $file . '.mo' );
}

/**
 * Translations of the plugin as PHP code would get them: now, or after switching the locale and back.
 *
 * @param array $originals Originals.
 * @param array $locales   Locales to switch to, one after another (null entry: restore the previous locale).
 * @return array One map "original => translation" for the start and one after each step.
 */
function et_e2e_translate( array $originals, array $locales ) {
	$translate = function () use ( $originals ) {
		$out = array();
		foreach ( $originals as $original ) {
			$out[ $original ] = translate( $original, 'evangtermine' ); // phpcs:ignore WordPress.WP.I18n.LowLevelTranslationFunction, WordPress.WP.I18n.NonSingularStringLiteralText -- test helper.
		}
		return $out;
	};
	$results = array( $translate() );
	foreach ( $locales as $locale ) {
		if ( null === $locale ) {
			restore_previous_locale();
		} else {
			switch_to_locale( $locale );
		}
		$results[] = $translate();
	}
	return $results;
}

/**
 * Sends a JSON answer and stops.
 *
 * @param mixed $data Data to send.
 */
function et_e2e_send( $data ) {
	nocache_headers();
	header( 'Content-Type: application/json; charset=UTF-8' );
	echo wp_json_encode( $data );
	exit;
}

/**
 * State of the base page for the tests.
 *
 * @return array
 */
function et_e2e_event_page_info() {
	$page_id = Evangtermine_Basepage::page_id();
	$url     = $page_id ? get_permalink( $page_id ) : '';
	return array(
		'id'      => $page_id,
		'path'    => Evangtermine_Basepage::path(),
		'old'     => Evangtermine_Basepage::old_paths(),
		'url'     => is_string( $url ) ? $url : '',
		'state'   => Evangtermine_Basepage::state(),
		'notice'  => get_option( Evangtermine_Basepage::OPTION_NOTICE, '' ),
		'flag'    => get_option( 'evangtermine_flush_rules', '' ),
		'content' => $page_id ? (string) get_post_field( 'post_content', $page_id ) : '',
	);
}

/**
 * Control interface for the tests: /?et_e2e=<action>
 */
function et_e2e_control() {
	if ( ! isset( $_GET['et_e2e'] ) || ! is_string( $_GET['et_e2e'] ) ) {
		return;
	}
	$input = json_decode( (string) file_get_contents( 'php://input' ), true );
	$input = is_array( $input ) ? $input : array();

	switch ( $_GET['et_e2e'] ) {
		// Start state of every test: mock on, empty log, empty cache, default options, empty debug.log.
		case 'reset':
			$options = isset( $input['options'] ) && is_array( $input['options'] ) ? $input['options'] : array();
			unset( $input['options'] );
			update_option( ET_E2E_CONFIG, array_merge( array( 'mode' => 'mock' ), $input ), false );
			delete_option( ET_E2E_LOG );
			delete_option( 'et_e2e_cleared_fired' );
			et_e2e_clear_cache();
			// Stored images (image proxy) belong to the state of a test as well.
			$et_e2e_uploads = wp_upload_dir();
			foreach ( (array) glob( $et_e2e_uploads['basedir'] . '/' . Evangtermine_Imageproxy::DIRECTORY . '/*' ) as $et_e2e_file ) {
				if ( is_file( $et_e2e_file ) ) {
					wp_delete_file( $et_e2e_file );
				}
			}
			// And the memory of failed downloads.
			$GLOBALS['wpdb']->query( "DELETE FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE '%\\_transient\\_%et\\_img\\_f\\_%'" );
			wp_cache_flush();
			et_e2e_empty_language_packs();
			update_option( 'vid', '1474' );
			foreach ( array( 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost', 'evangtermine_mode', 'evangtermine_mode_notice_dismissed', 'evangtermine_scope', 'evangtermine_seo_notice_dismissed', 'evangtermine_sitemap_state', 'evangtermine_sitemap_set', 'evangtermine_sitemap_series', 'evangtermine_popup', 'evangtermine_matomo', 'evangtermine_google_maps', 'evangtermine_map', 'evangtermine_series', 'evangtermine_feed_links', 'evangtermine_upgrade', 'evangtermine_calendar_page', 'evangtermine_base_view', 'evangtermine_calendar_found', 'evangtermine_internal_robots' ) as $name ) {
				delete_option( $name );
			}
			et_e2e_set_options( $options );
			// The widget of the test site has no mode (= global) at the start of a test.
			$instances = get_option( 'widget_etwidget' );
			if ( is_array( $instances ) && array_intersect_key( $instances[2], array_flip( array( 'mode', 'compact' ) ) ) ) {
				unset( $instances[2]['mode'], $instances[2]['compact'] );
				update_option( 'widget_etwidget', $instances );
			}
			if ( file_exists( WP_CONTENT_DIR . '/debug.log' ) ) {
				file_put_contents( WP_CONTENT_DIR . '/debug.log', '' );
			}
			et_e2e_send( et_e2e_config() );
			break;

		// Sets one field of the widget of the test site (until the next reset, see there).
		case 'widget-field':
			$instances = get_option( 'widget_etwidget' );
			$instances[2][ $input['name'] ] = $input['value'];
			update_option( 'widget_etwidget', $instances );
			et_e2e_send( array( 'ok' => true ) );
			break;

		// Creates or changes a page with this content, for shortcodes that have no page in the blueprint.
		case 'page':
			$et_e2e_page = get_page_by_path( $input['slug'] );
			wp_insert_post(
				array(
					'ID'           => $et_e2e_page ? $et_e2e_page->ID : 0,
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => $input['slug'],
					'post_title'   => $input['slug'],
					'post_content' => '<!-- wp:shortcode -->' . $input['content'] . '<!-- /wp:shortcode -->',
				)
			);
			et_e2e_send( array( 'ok' => true ) );
			break;

		// Writes a language pack for the next requests (issue #227).
		case 'language-pack':
			et_e2e_write_language_pack( $input['locale'], $input['messages'], isset( $input['format'] ) ? $input['format'] : 'mo' );
			et_e2e_send( array( 'ok' => true ) );
			break;

		case 'translate':
			et_e2e_send( et_e2e_translate( $input['originals'], isset( $input['switch'] ) ? $input['switch'] : array() ) );
			break;

		// Activation as WordPress does it. "fresh": remove the settings of 3.6.x first (a new install); without it the
		// settings stay (re-activation of an existing site). The test site's own data is put back afterwards.
		case 'activate':
			$widgets = get_option( 'widget_etwidget' );
			$vid     = get_option( 'vid' );
			if ( ! empty( $input['fresh'] ) ) {
				foreach ( Evangtermine_Mode::LEGACY_OPTIONS as $name ) {
					delete_option( $name );
				}
			}
			do_action( 'activate_' . plugin_basename( ET_BASE_PATH . '/evangtermine.php' ), false );
			$mode = get_option( 'evangtermine_mode' );
			update_option( 'widget_etwidget', $widgets );
			update_option( 'vid', $vid );
			et_e2e_send( array( 'mode' => $mode ) );
			break;

		// Widget: the instance 2 of the test site gets the given mode ("json", "compat", "global" or none), or the widget form
		// and update() are exercised with the given values.
		case 'widget-mode':
			$widgets = get_option( 'widget_etwidget' );
			if ( isset( $input['mode'] ) ) {
				$widgets[2]['mode'] = $input['mode'];
			} else {
				unset( $widgets[2]['mode'] );
			}
			update_option( 'widget_etwidget', $widgets );
			et_e2e_send( array( 'ok' => true ) );
			break;

		case 'widget-mode-form':
			$widget         = new EtWidget();
			$widget->id     = 'etwidget-2';
			$widget->number = 2;
			$old            = isset( $input['instance'] ) ? $input['instance'] : array();
			ob_start();
			$widget->form( $old );
			$html = ob_get_clean();
			et_e2e_send(
				array(
					'html'    => $html,
					'updated' => $widget->update( isset( $input['new'] ) ? $input['new'] : array(), $old ),
				)
			);
			break;

		// Cache diagnostics (issue #109): stores entries the way the data layer does, without a remote request.
		case 'cache-seed':
			Evangtermine_Datacache::store( 'list', 'e2e-list', array( 'x' ), 900 );
			Evangtermine_Datacache::store( 'event', 'e2e-event-1', array( 'x' ), 3600 );
			Evangtermine_Datacache::store( 'event', 'e2e-event-2', array( 'x' ), 3600 );
			Evangtermine_Cachestats::hit();
			Evangtermine_Cachestats::miss();
			if ( ! empty( $input['error'] ) ) {
				Evangtermine_Cachestats::error( 'list', (int) $input['error'], '' );
			}
			Evangtermine_Cachestats::flush();
			et_e2e_send( array( 'ok' => true ) );
			break;

		// Simulates another plugin that empties the cache: the transients disappear, the option with the index stays.
		case 'cache-flush-external':
			global $wpdb;
			$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name REGEXP 'transient(_timeout)?_evangtermine_d[lskcg]_'" );
			wp_cache_flush();
			et_e2e_send( array( 'ok' => true ) );
			break;

		// Reports whether entries of the data layer exist and what the hook "evangtermine_cache_cleared" did.
		case 'cache-state':
			global $wpdb;
			et_e2e_send(
				array(
					'entries' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name REGEXP '^_transient_evangtermine_d[ls]_'" ),
					'fired'   => (int) get_option( 'et_e2e_cleared_fired', 0 ),
					'gen'     => (int) get_option( 'evangtermine_cache_gen', 1 ),
				)
			);
			break;

		// Runs uninstall.php the way WordPress does when the plugin is deleted (uninstall_plugin()).
		// The folder of the plugin is mounted from the host, so the files are never really deleted here.
		case 'uninstall':
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$widgets = get_option( 'widget_etwidget' );
			et_e2e_set_options(
				array(
					'vid'                                => '1474',
					'region'                             => '407',
					'until'                              => '30',
					'css'                                => 'nocss',
					'encoding'                           => 'utf-8',
					'etprotocol'                         => 'https://',
					'ethost'                             => 'www.evangelische-termine.de',
					'evangtermine_mode'                  => 'json',
					'evangtermine_mode_notice_dismissed' => '1',
				)
			);
			// Cached answers of the plugin and data that does not belong to it.
			set_transient( 'et_stream_e2e', 'cached', HOUR_IN_SECONDS );
			update_option( 'et_e2e_unrelated', 'keep' );
			set_transient( 'et_e2e_unrelated', 'keep', HOUR_IN_SECONDS );
			$before = et_e2e_uninstall_state();

			uninstall_plugin( plugin_basename( ET_BASE_PATH . '/evangtermine.php' ) );
			wp_cache_flush();
			$after = et_e2e_uninstall_state();

			// Give the test site its widget back (the later tests need it).
			update_option( 'widget_etwidget', $widgets );
			delete_option( 'et_e2e_unrelated' );
			delete_transient( 'et_e2e_unrelated' );
			et_e2e_send(
				array(
					'before' => $before,
					'after'  => $after,
				)
			);
			break;

		// Multisite variant of "uninstall": the plugin data of every site of the network must go (needs a multisite, see ET_E2E_MULTISITE).
		case 'uninstall-multisite':
			if ( ! is_multisite() ) {
				et_e2e_send( array( 'multisite' => false ) );
			}
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			require_once ABSPATH . 'wp-admin/includes/ms.php';
			$main_id = get_main_site_id();
			$new_id  = wpmu_create_blog( get_network()->domain, get_network()->path . 'et-second/', 'Second site', get_current_user_id() ? get_current_user_id() : 1, array( 'public' => 1 ), get_current_network_id() );
			if ( is_wp_error( $new_id ) ) {
				et_e2e_send( array( 'error' => $new_id->get_error_message() ) );
			}
			$site_ids = array( $main_id, (int) $new_id );
			$before   = array();
			$after    = array();
			$widgets  = get_option( 'widget_etwidget' );

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				et_e2e_set_options(
					array(
						'vid'        => '1474',
						'region'     => '407',
						'until'      => '30',
						'css'        => 'nocss',
						'encoding'   => 'utf-8',
						'etprotocol' => 'https://',
						'ethost'     => 'www.evangelische-termine.de',
					)
				);
				update_option( 'widget_etwidget', array( '_multiwidget' => 1 ) );
				// Written as rows of the options table: set_transient() did not reach the options table in the Playground network
				// (cause not investigated, probably the object cache), and the rows are what uninstall.php deletes.php.
				update_option( '_transient_et_stream_e2e', 'cached' );
				update_option( '_transient_timeout_et_stream_e2e', time() + HOUR_IN_SECONDS );
				update_option( 'et_e2e_unrelated', 'keep' );
				update_option( '_transient_et_e2e_unrelated', 'keep' );
				$before[ $site_id ] = et_e2e_uninstall_state();
				restore_current_blog();
			}

			uninstall_plugin( plugin_basename( ET_BASE_PATH . '/evangtermine.php' ) );
			wp_cache_flush();

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				$after[ $site_id ] = et_e2e_uninstall_state();
				delete_option( 'et_e2e_unrelated' );
				delete_option( '_transient_et_e2e_unrelated' );
				restore_current_blog();
			}

			// Clean up: remove the second site and give the main site its widget back.
			wpmu_delete_blog( (int) $new_id, true );
			switch_to_blog( $main_id );
			update_option( 'widget_etwidget', $widgets );
			restore_current_blog();
			et_e2e_send(
				array(
					'multisite' => true,
					'mainId'    => $main_id,
					'newId'     => (int) $new_id,
					'before'    => $before,
					'after'     => $after,
				)
			);
			break;

		// Base page of the event pages (issue #110). Without input: make sure it exists. With input
		// { slug, parent, status }: change the page like an editor would. Answers id, path, old paths, URL and state.
		case 'event-page':
			// { none: true } forgets the page (the setting "None") and does not create one.
			if ( ! empty( $input['none'] ) ) {
				update_option( Evangtermine_Basepage::OPTION_PAGE, 0 );
				et_e2e_send( et_e2e_event_page_info() );
			}
			Evangtermine_Basepage::ensure();
			$page_id = Evangtermine_Basepage::page_id();
			$changes = array();
			if ( isset( $input['slug'] ) ) {
				$changes['post_name'] = sanitize_title( (string) $input['slug'] );
			}
			if ( isset( $input['content'] ) ) {
				$changes['post_content'] = (string) $input['content'];
			}
			if ( isset( $input['parent'] ) ) {
				$changes['post_parent'] = (int) $input['parent'];
			}
			if ( isset( $input['status'] ) ) {
				$changes['post_status'] = (string) $input['status'];
			}
			// Untrashing gives a draft, so the trash comes first and the other changes (status) after it.
			if ( isset( $input['trash'] ) ) {
				$input['trash'] ? wp_trash_post( $page_id ) : wp_untrash_post( $page_id );
			}
			if ( $changes ) {
				wp_update_post( array_merge( array( 'ID' => $page_id ), $changes ) );
			}
			et_e2e_send( et_e2e_event_page_info() );
			break;

		// A page with a fixed slug and content, for parents and collisions: { slug, content, parent }. Answers its ID.
		case 'make-page':
			$new = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_name'    => isset( $input['slug'] ) ? sanitize_title( (string) $input['slug'] ) : 'et-e2e-page',
					'post_title'   => isset( $input['slug'] ) ? (string) $input['slug'] : 'et-e2e-page',
					'post_parent'  => isset( $input['parent'] ) ? (int) $input['parent'] : 0,
					'post_content' => isset( $input['content'] ) ? (string) $input['content'] : '',
				)
			);
			et_e2e_send( array( 'id' => (int) $new ) );
			break;

		// Forgets the base page and its settings and deletes every page with the placeholder, then activates the plugin like
		// WordPress does (the page must be created again). { slug } creates a page with that slug first (collision).
		case 'event-page-fresh':
			foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 's' => '[et_detail]', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $old_id ) {
				wp_delete_post( $old_id, true );
			}
			// Pages that earlier tests made (collisions, parents, own placeholder pages) would change the slug.
			foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'posts_per_page' => -1 ) ) as $old_page ) {
				if ( preg_match( '/^(veranstaltung(-\d+)?|mein-termin|kalender|hinweise|termin|ignored)(__trashed)?$/', $old_page->post_name ) ) {
					wp_delete_post( $old_page->ID, true );
				}
			}
			foreach ( array( 'evangtermine_page_id', 'evangtermine_base_path', 'evangtermine_old_paths', 'evangtermine_flush_rules', 'evangtermine_pages_version', 'evangtermine_page_notice', 'evangtermine_rules_signature' ) as $name ) {
				delete_option( $name );
			}
			if ( ! empty( $input['slug'] ) ) {
				wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => sanitize_title( (string) $input['slug'] ), 'post_title' => 'Collision', 'post_content' => 'taken' ) );
			}
			if ( ! empty( $input['adopt'] ) ) {
				wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => sanitize_title( (string) $input['adopt'] ), 'post_title' => 'Own page', 'post_content' => '<p>Intro</p>[et_detail]' ) );
			}
			do_action( 'activate_' . plugin_basename( ET_BASE_PATH . '/evangtermine.php' ), false );
			et_e2e_send( et_e2e_event_page_info() );
			break;

		// State of the upgrade to 4.0 (issue #123).
		case 'upgrade-state':
			et_e2e_send(
				array(
					'mode'  => get_option( 'evangtermine_mode' ),
					'scope' => get_option( 'evangtermine_scope' ),
					'page'  => Evangtermine_Basepage::state(),
				)
			);
			break;

		// Runs the background job of the sitemap now.
		case 'sitemap':
			et_e2e_send(
				array(
					'planned' => (bool) wp_next_scheduled( Evangtermine_Sitemap::CRON_HOOK ),
					'built'   => empty( $input['build'] ) ? null : Evangtermine_Sitemap::build(),
				)
			);
			break;

		case 'plugins':
			// Activates exactly these of the installed SEO, sitemap and cache plugins (files below wp-content/plugins).
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$wanted = isset( $input['active'] ) ? (array) $input['active'] : array();
			$known  = array( 'wordpress-seo/wp-seo.php', 'seo-by-rank-math/rank-math.php', 'all-in-one-seo-pack/all_in_one_seo_pack.php', 'schema-and-structured-data-for-wp/structured-data-for-wp.php', 'cache-enabler/cache-enabler.php', 'google-sitemap-generator/sitemap.php', 'xml-sitemap-feed/xml-sitemap.php' );
			deactivate_plugins( array_diff( $known, $wanted ), true );
			// Rank Math works only after its setup, or if the registration was skipped there.
			update_option( 'rank_math_registration_skip', empty( $input['rank_math_setup'] ) ? 0 : 1 );
			// Schema & Structured Data for WP: takes over the structured data of the SEO plugins, with a breadcrumb.
			update_option( 'sd_data', array( 'saswp-for-wordpress' => 1, 'saswp-yoast' => 1, 'saswp-rankmath' => 1, 'saswp_breadcrumb_schema' => 1 ) );
			// XML Sitemap & Google News: `core` (default, extends the sitemap of WordPress) or `plugin` (its own sitemap).
			update_option( 'xmlsf_server', isset( $input['xmlsf_server'] ) ? (string) $input['xmlsf_server'] : 'core' );
			// Entries per sitemap file, see et_e2e_sitemap_limit().
			update_option( 'et_e2e_sitemap_limit', isset( $input['sitemap_limit'] ) ? (int) $input['sitemap_limit'] : 0 );
			$errors = array();
			foreach ( array_intersect( $known, $wanted ) as $file ) {
				$result = activate_plugin( $file );
				if ( is_wp_error( $result ) ) {
					$errors[] = $file . ': ' . $result->get_error_message();
				}
			}
			et_e2e_send( array( 'active' => array_values( array_filter( $known, 'is_plugin_active' ) ), 'errors' => $errors ) );
			break;

		// "Clear cache" as on the settings page.
		case 'clear-all':
			Evangtermine_Cachepurge::clear_all();
			et_e2e_send( array( 'cleared' => true ) );
			break;

		// Parallel requests to the real calendar ({ "urls": [ ... ] }), without the filter of this file that switches them off (#124).
		case 'parallel':
			remove_filter( 'pre_http_request', 'et_e2e_pre_http_request', 10 );
			$et_e2e_layer  = new Evangtermine_Datalayer();
			$et_e2e_method = new ReflectionMethod( $et_e2e_layer, 'request_multiple' );
			$et_e2e_method->setAccessible( true );
			$et_e2e_requests = array();
			foreach ( (array) $input['urls'] as $et_e2e_url ) {
				$et_e2e_requests[] = array( 'url' => (string) $et_e2e_url, 'timeout' => 20 );
			}
			$et_e2e_answers = array();
			foreach ( $et_e2e_method->invoke( $et_e2e_layer, $et_e2e_requests ) as $et_e2e_answer ) {
				$et_e2e_answers[] = array( 'code' => $et_e2e_answer['code'], 'error' => $et_e2e_answer['error'], 'json' => is_array( json_decode( $et_e2e_answer['body'], true ) ) );
			}
			et_e2e_send( array( 'answers' => $et_e2e_answers ) );
			break;

		// Switches the theme (it must be installed).
		case 'theme':
			if ( empty( $input['slug'] ) || ! wp_get_theme( $input['slug'] )->exists() ) {
				et_e2e_send( array( 'error' => 'theme not installed' ) );
			}
			switch_theme( $input['slug'] );
			// Without this, WordPress puts its default widgets back on the first page view.
			delete_option( 'theme_switched' );
			et_e2e_send( array( 'theme' => get_stylesheet(), 'block' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) );
			break;

		// Upgrade to 4.0 on both sites of a network with different settings (issues #123, #124).
		case 'upgrade-multisite':
			if ( ! is_multisite() ) {
				et_e2e_send( array( 'multisite' => false ) );
			}
			require_once ABSPATH . 'wp-admin/includes/ms.php';
			// Left over from a run that broke off.
			$et_e2e_old = get_blog_id_from_url( get_network()->domain, get_network()->path . 'et-upgrade/' );
			if ( $et_e2e_old ) {
				wpmu_delete_blog( $et_e2e_old, true );
			}
			$et_e2e_new = wpmu_create_blog( get_network()->domain, get_network()->path . 'et-upgrade/', 'Upgrade site', 1, array( 'public' => 1 ), get_current_network_id() );
			if ( is_wp_error( $et_e2e_new ) ) {
				et_e2e_send( array( 'multisite' => true, 'error' => $et_e2e_new->get_error_message() ) );
			}
			$et_e2e_ids = array( get_current_blog_id(), $et_e2e_new );
			// Outside of cron and WP-CLI the upgrade needs an administrator.
			wp_set_current_user( 1 );
			$et_e2e_set = array( array( 'vid' => '952' ), array( 'vid' => '777', 'evangtermine_mode' => 'compat' ) );
			$et_e2e_modes = array();
			foreach ( $et_e2e_ids as $et_e2e_index => $et_e2e_id ) {
				switch_to_blog( $et_e2e_id );
				update_option( ET_E2E_CONFIG, array( 'mode' => 'mock', 'upgrade' => true ), false );
				foreach ( array( 'evangtermine_mode', 'evangtermine_upgrade', 'evangtermine_mode_notice_dismissed', 'evangtermine_scope' ) as $et_e2e_name ) {
					delete_option( $et_e2e_name );
				}
				foreach ( $et_e2e_set[ $et_e2e_index ] as $et_e2e_name => $et_e2e_value ) {
					if ( ! add_option( $et_e2e_name, $et_e2e_value ) ) {
						update_option( $et_e2e_name, $et_e2e_value );
					}
				}
				Evangtermine_Upgrade::maybe_run();
				$et_e2e_result = array( 'mode' => get_option( 'evangtermine_mode' ), 'page' => Evangtermine_Basepage::state() );
				// A second call changes nothing: the upgrade runs once per site.
				delete_option( 'evangtermine_mode' );
				Evangtermine_Upgrade::maybe_run();
				$et_e2e_result['again'] = get_option( 'evangtermine_mode' );
				update_option( 'evangtermine_mode', $et_e2e_result['mode'] );
				$et_e2e_modes[] = $et_e2e_result;
				restore_current_blog();
			}
			wpmu_delete_blog( $et_e2e_ids[1], true );
			et_e2e_send( array( 'multisite' => true, 'sites' => $et_e2e_modes ) );
			break;

		// Plain permalinks on/off ({ "plain": true }) for the check that the event pages need pretty permalinks.
		case 'permalinks':
			global $wp_rewrite;
			$wp_rewrite->set_permalink_structure( ! empty( $input['plain'] ) ? '' : '/%postname%/' );
			$wp_rewrite->flush_rules();
			et_e2e_send( array( 'structure' => get_option( 'permalink_structure' ) ) );
			break;

		// Number of times the rewrite rules were rebuilt: the rules must not be flushed on every request.
		case 'rewrite-state':
			et_e2e_send(
				array(
					'rules' => is_array( get_option( 'rewrite_rules' ) ) ? count( get_option( 'rewrite_rules' ) ) : 0,
					'flag'  => get_option( 'evangtermine_flush_rules', '' ),
					'count' => (int) get_option( 'et_e2e_flush_count', 0 ),
					'sig'   => array( get_option( 'evangtermine_rules_signature' ), Evangtermine_Basepage::rules_signature() ),
					'ours'  => array_filter( (array) get_option( 'rewrite_rules' ), function ( $query ) {
						return false !== strpos( $query, 'et_event' );
					} ),
				)
			);
			break;

		case 'config':
			update_option( ET_E2E_CONFIG, array_merge( et_e2e_config(), $input ), false );
			et_e2e_send( et_e2e_config() );
			break;

		case 'state':
			et_e2e_send( et_e2e_state() );
			break;

		// Signatures of the minical proxy (issue #147), as the shortcode and the events route create them:
		// {"parameters": {...}, "ids": [1001]} -> {"sig": "...", "ids": {"1001": "..."}}.
		case 'minical-sign':
			$parameters = isset( $input['parameters'] ) && is_array( $input['parameters'] ) ? $input['parameters'] : array();
			$ids        = array();
			foreach ( isset( $input['ids'] ) && is_array( $input['ids'] ) ? $input['ids'] : array() as $id ) {
				$ids[ (string) $id ] = Evangtermine_MinicalProxy::signEventId( $id );
			}
			et_e2e_send(
				array(
					'sig' => Evangtermine_MinicalProxy::signParameters( $parameters ),
					'ids' => (object) $ids,
				)
			);
			break;

		case 'info':
			et_e2e_send(
				array(
					'php'     => PHP_VERSION,
					'wp'      => get_bloginfo( 'version' ),
					'plugin'  => defined( 'ET_VERSION' ) ? ET_VERSION : '',
					'session' => PHP_SESSION_ACTIVE === session_status(),
				)
			);
			break;

		// Settings form of the widget, as wp-admin shows it.
		case 'widget-form':
			$widget = new EtWidget();
			$widget->_set( 2 );
			nocache_headers();
			header( 'Content-Type: text/html; charset=UTF-8' );
			echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>EtWidget form</title></head><body><form id="et-widget-form">';
			$widget->form( $input );
			echo '</form></body></html>';
			exit;

		// Result of saving the widget settings: {"new": {...}, "old": {...}}.
		case 'widget-update':
			$widget = new EtWidget();
			et_e2e_send(
				$widget->update(
					isset( $input['new'] ) ? $input['new'] : array(),
					isset( $input['old'] ) ? $input['old'] : array()
				)
			);
			break;

		default:
			status_header( 400 );
			et_e2e_send( array( 'error' => 'unknown action' ) );
	}
}
add_action( 'wp_loaded', 'et_e2e_control' );
