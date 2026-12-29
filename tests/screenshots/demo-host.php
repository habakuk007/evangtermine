<?php
/**
 * Made-up events for the screenshots (tests/screenshots). Loaded as a must-use plugin by the blueprint of this folder,
 * never part of a release (the folder "tests" is listed in .distignore).
 *
 * It answers all requests of the plugin to the calendar host itself (filter "pre_http_request"). The dates follow the current
 * day: the first event is in the first week of next month. All people, places and addresses are invented.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The events, sorted by date, with the fields as the calendar delivers them.
 *
 * @return array List of field arrays.
 */
function et_shots_events() {
	$zone  = new DateTimeZone( 'Europe/Berlin' );
	$first = new DateTime( 'first monday of next month', $zone );
	$base  = array(
		'MODE'                         => 'vonbis',
		'allDay'                       => '',
		'_event_STATUS'                => 'ok',
		'_event_HIGHLIGHT'             => 'low',
		'_event_PEOPLE'                => 'Alle Zielgruppen',
		'_event_EVENTTYPE'             => 'Gottesdienste',
		'_event_MODIFIED'              => '2026-12-01 10:00:00',
		'_place_ID'                    => '501',
		'_place_NAME'                  => 'Gemeindehaus',
		'_place_STREET_NR'             => 'Lindenweg 4',
		'_place_ZIP'                   => '12345',
		'_place_CITY'                  => 'Musterstadt',
		'_user_ID'                     => '952',
		'_user_REALNAME'               => 'Evangelische Kirchengemeinde Musterstadt',
		'_user_EMAIL'                  => 'gemeindebuero@example.org',
		'_user_URL'                    => 'https://www.example.org/',
	);
	$church = array(
		'_place_ID'        => '502',
		'_place_NAME'      => 'Friedenskirche',
		'_place_STREET_NR' => 'Kirchplatz 1',
	);
	// Day after the first Monday, start, end, image, fields.
	$events = array(
		array( 1, '9:30', '11:00', 'begegnung', array( '_event_TITLE' => 'Frühstück für alle', '_event_EVENTTYPE' => 'Gruppen / Kreise', '_event_SHORT_DESCRIPTION' => 'Gemeinsam in den Tag starten: Kaffee, Brötchen und Zeit zum Reden' ) ),
		array( 3, '19:30', '21:00', 'orgel', array( '_event_TITLE' => 'Chorprobe', '_event_EVENTTYPE' => 'Konzerte / Theater / Musik', '_event_SHORT_DESCRIPTION' => 'Neue Stimmen sind herzlich willkommen' ) + $church ),
		array( 5, '18:00', '20:00', 'gartenkonzert', array(
			'_event_TITLE'             => 'Lichterabend im Pfarrgarten',
			'SUBTITLE'                 => 'Musik, Lichter und gutes Essen',
			'_event_EVENTTYPE'         => 'Konzerte / Theater / Musik',
			'_event_HIGHLIGHT'         => 'high',
			'_event_SHORT_DESCRIPTION' => 'Ein Abend unter Lichterketten mit Musik der Band „Himmelblau“.',
			'_event_LONG_DESCRIPTION'  => "Sobald es dunkel ist, verwandelt sich unser Garten in eine Bühne: Die Band „Himmelblau“ spielt eigene Lieder und bekannte Stücke zum Mitsingen.\r\n\r\nFür Essen und Getränke ist gesorgt. Bringt gerne eine Decke mit. Bei Regen feiern wir im Gemeindehaus.",
			'_place_NAME'              => 'Pfarrgarten',
			'_place_ID'                => '503',
			'_place_STREET_NR'         => 'Kirchplatz 3',
			'_person_NAME'             => 'Anna Muster',
			'_person_SURNAME'          => 'Muster',
			'_person_EMAIL'            => 'anna@example.org',
			'_poll_ID'                 => '0c296637-8d83-4cc6-81a2-d43208855002',
			'_webform_LINKNAME'        => 'Zur Anmeldung',
		) ),
		array( 6, '10:00', '11:00', 'gottesdienst', array( '_event_TITLE' => 'Gottesdienst', '_event_SHORT_DESCRIPTION' => 'Mit Kirchenkaffee im Anschluss' ) + $church ),
		array( 9, '15:00', '17:00', 'kinder', array( '_event_TITLE' => 'Kindernachmittag', '_event_EVENTTYPE' => 'Gruppen / Kreise', '_event_PEOPLE' => 'Kinder', '_event_SHORT_DESCRIPTION' => 'Spielen, basteln und Geschichten hören, für Kinder ab 5 Jahren' ) ),
		array( 13, '10:00', '11:00', 'gottesdienst', array( '_event_TITLE' => 'Familiengottesdienst', '_event_PEOPLE' => 'Familien', '_event_SHORT_DESCRIPTION' => 'Für Große und Kleine, gestaltet vom Kindergarten' ) + $church ),
		array( 19, '19:00', '20:30', 'orgel', array( '_event_TITLE' => 'Orgelkonzert bei Kerzenschein', '_event_EVENTTYPE' => 'Konzerte / Theater / Musik', '_event_HIGHLIGHT' => 'high', '_event_SHORT_DESCRIPTION' => 'Werke von Bach und Buxtehude, der Eintritt ist frei' ) + $church ),
		array( 24, '14:30', '16:30', 'begegnung', array( '_event_TITLE' => 'Offener Nachmittag', '_event_EVENTTYPE' => 'Gruppen / Kreise', '_event_PEOPLE' => 'Senioren', '_event_SHORT_DESCRIPTION' => 'Kaffee, Kuchen und Gespräche' ) ),
	);

	$days   = array( 'Sonntag', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag' );
	$result = array();
	foreach ( $events as $index => $event ) {
		list( $offset, $from, $to, $image, $fields ) = $event;
		$start = new DateTime( $first->format( 'Y-m-d' ) . ' ' . $from, $zone );
		$start->modify( '+' . $offset . ' days' );
		$end = new DateTime( $start->format( 'Y-m-d' ) . ' ' . $to, $zone );
		$url = 'https://www.evangelische-termine.de/Upload/' . $image . '.png';

		$result[] = array_merge(
			$base,
			array(
				'ID'                           => (string) ( 1001 + $index ),
				'_event_ID'                    => (string) ( 5001 + $index ),
				'START'                        => $start->format( 'Y-m-d H:i:s' ),
				'START_UHRZEIT'                => $start->format( 'H:i' ),
				'START_RFC'                    => $start->format( 'Y-m-d\TH:i:s.000P' ),
				'END_RFC'                      => $end->format( 'Y-m-d\TH:i:s.000P' ),
				'DATUM'                        => $days[ (int) $start->format( 'w' ) ] . ', ' . $start->format( 'j.n.' ) . ' ' . $start->format( 'G:i' ) . '-' . $end->format( 'G:i' ) . ' Uhr',
				'_event_IMAGE'                 => $url,
				'_event_THUMBNAIL'             => $url,
				'_event_IMAGE_ALT_DESCRIPTION' => 'Illustration',
			),
			$fields
		);
	}
	return $result;
}

/**
 * Answers the requests to the calendar host.
 *
 * @param false|array|WP_Error $pre  Short-circuit value.
 * @param array                $args Request arguments.
 * @param string               $url  Request URL.
 * @return false|array|WP_Error
 */
function et_shots_request( $pre, $args, $url ) {
	// The host is the default of the setting "ethost", which the blueprint leaves as it is.
	$parts = wp_parse_url( $url );
	if ( ! isset( $parts['host'], $parts['path'] ) || 'www.evangelische-termine.de' !== $parts['host'] ) {
		return $pre;
	}
	$module = ltrim( $parts['path'], '/' );
	$query  = array();
	parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $query );
	$type = 'text/html; charset=UTF-8';
	$body = '[]';

	if ( 0 === strpos( $module, 'Upload/' ) ) {
		// PNG files that run.js made from the drawings in "images".
		$type = 'image/png';
		$file = __DIR__ . '/.tmp/' . basename( $module );
		if ( ! is_file( $file ) ) {
			return new WP_Error( 'http_request_failed', 'Screenshots: no drawing ' . basename( $module ) );
		}
		$body = (string) file_get_contents( $file );
	} elseif ( 'json' === $module && isset( $query['ID'] ) ) {
		$body = 'Diese Veranstaltung existiert nicht.';
		foreach ( et_shots_events() as $fields ) {
			if ( $query['ID'] === $fields['ID'] ) {
				$detail = '1003' === $fields['ID'] ? array( 'Eintritt' => 'Eintritt frei, Spenden erbeten' ) : array();
				$body   = wp_json_encode( array( 'detail' => $detail, '0' => array( 'Veranstaltung' => $fields ) ) );
			}
		}
	} elseif ( 'json' === $module ) {
		$items = array();
		$day   = isset( $query['date'] ) ? implode( '-', array_reverse( explode( '.', $query['date'] ) ) ) : '';
		foreach ( et_shots_events() as $fields ) {
			$date = substr( $fields['START'], 0, 10 );
			if ( ( '' !== $day && $day !== $date ) || ( ! empty( $query['start'] ) && $date < $query['start'] ) || ( ! empty( $query['end'] ) && $date > $query['end'] ) ) {
				continue;
			}
			$items[] = array( 'Veranstaltung' => $fields );
		}
		$size = empty( $query['itemsPerPage'] ) ? 20 : max( 1, (int) $query['itemsPerPage'] );
		$page = empty( $query['pageID'] ) ? 1 : max( 1, (int) $query['pageID'] );
		$body = wp_json_encode( array_slice( $items, ( $page - 1 ) * $size, $size ) );
	} elseif ( 'xml' === $module ) {
		$names  = array( 1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );
		$months = '';
		foreach ( et_shots_events() as $fields ) {
			$date   = new DateTime( $fields['START'] );
			$month  = '<month key="' . $date->format( 'n.y' ) . '">' . $names[ (int) $date->format( 'n' ) ] . ' ' . $date->format( 'Y' ) . '</month>';
			$months = false === strpos( $months, $month ) ? $months . $month : $months;
		}
		$body = '<?xml version="1.0" encoding="UTF-8"?><root><Export><meta><totalItems>' . count( et_shots_events() ) . '</totalItems><months><month key="all">alle Termine</month>' . $months . '</months></meta></Export></root>';
	} elseif ( 'service/eventtypes.json' === $module ) {
		$body = '[{"id":"1","name":"Gottesdienste"},{"id":"2","name":"Gruppen / Kreise"},{"id":"4","name":"Konzerte / Theater / Musik"}]';
	} elseif ( 'service/people.json' === $module ) {
		$body = '[{"id":"0","name":"alle"},{"id":"5","name":"Kinder"},{"id":"10","name":"Familien"},{"id":"30","name":"Senioren"}]';
	}

	return array(
		'headers'  => array( 'content-type' => $type ),
		'body'     => $body,
		'response' => array(
			'code'    => 200,
			'message' => 'OK',
		),
		'cookies'  => array(),
		'filename' => null,
	);
}
add_filter( 'pre_http_request', 'et_shots_request', 10, 3 );

// "?et_theme=<folder>" shows a page in another installed theme, only on this test site.
$et_shots_theme = isset( $_GET['et_theme'] ) ? sanitize_key( $_GET['et_theme'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Test site.
if ( '' !== $et_shots_theme ) {
	add_filter(
		'pre_option_stylesheet',
		static function () use ( $et_shots_theme ) {
			return $et_shots_theme;
		}
	);
	add_filter(
		'pre_option_template',
		static function () use ( $et_shots_theme ) {
			return $et_shots_theme;
		}
	);
}
add_filter( 'show_admin_bar', '__return_false' );

// The classic widgets screen shows the settings of the widget without the block editor around them.
add_filter( 'use_widgets_block_editor', '__return_false' );
// White background for the picture of the widget.
add_filter(
	'theme_mod_background_color',
	static function () {
		return 'ffffff';
	}
);
