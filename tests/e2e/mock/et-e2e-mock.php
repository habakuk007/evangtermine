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
			'session' => false,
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
 * @param string $month Month as "M.YY" (for example "11.26").
 * @return string
 */
function et_e2e_minical_json( $month ) {
	$parts = explode( '.', $month );
	$year  = 2000 + (int) ( isset( $parts[1] ) ? $parts[1] : 0 );
	$mon   = (int) $parts[0];
	$items = array();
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
	$base   = array(
		'MODE'                    => 'vonbis',
		'allDay'                  => '',
		'_event_STATUS'           => 'ok',
		'_event_HIGHLIGHT'        => 'low',
		'_place_CITY'             => 'Musterstadt',
		'_place_NAME'             => 'Gemeindehaus Musterstadt',
		'_user_REALNAME'          => 'Evang.-Luth. Kirchengemeinde Musterstadt',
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
			'_person_NAME'             => 'Erika',
			'_person_SURNAME'          => 'Beispiel',
		),
		array(
			'ID'           => '1002',
			'START'        => '2026-11-12 19:30:00',
			'START_RFC'    => '2026-11-12T19:30:00.000+01:00',
			'END_RFC'      => '0000-00-00T21:30:00.000+01:00',
			'DATUM'        => 'Donnerstag, 12.11. 19:30 Uhr',
			'_event_TITLE' => 'Chorprobe der Kantorei',
			'_place_NAME'  => 'Friedenskirche',
		),
		array(
			'ID'                       => '1003',
			'START'                    => '2026-11-14 18:00:00',
			'START_RFC'                => '2026-11-14T18:00:00.000+01:00',
			'DATUM'                    => 'Samstag, 14.11. 18 Uhr',
			'_event_TITLE'             => 'Orgelkonzert <script>window.etInjected=1</script>',
			'SUBTITLE'                 => 'Bach & Buxtehude',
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
		),
		array(
			'ID'           => '1006',
			'START'        => '2026-12-03 15:00:00',
			'START_RFC'    => '2026-12-03T15:00:00.000+01:00',
			'DATUM'        => 'Donnerstag, 3.12. 15 Uhr',
			'_event_TITLE' => 'Seniorennachmittag',
		),
		array(
			'ID'           => '1007',
			'START'        => '2026-12-04 20:00:00',
			'START_RFC'    => '2026-12-04T20:00:00.000+01:00',
			'DATUM'        => 'Freitag, 4.12. 20 Uhr',
			'_event_TITLE' => 'Taizé-Andacht',
		),
		array(
			'ID'           => '1008',
			'START'        => '2026-12-06 10:00:00',
			'START_RFC'    => '2026-12-06T10:00:00.000+01:00',
			'DATUM'        => 'Sonntag, 6.12. 10 Uhr',
			'_event_TITLE' => 'Gottesdienst zum 2. Advent',
		),
	);
	$events = et_e2e_filter_events( $events, $query );
	$items  = array();
	foreach ( array_slice( $events, ( $page - 1 ) * $per_page, $per_page ) as $fields ) {
		$items[] = array( 'Veranstaltung' => array_merge( $base, $fields ) );
	}
	return wp_json_encode( $items );
}

/**
 * Applies the visitor filters that the tests use to the mock events: search (title), month ("M.YY"), highlights only,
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

	// Mini calendar (through the proxy of the plugin, not from the data layer, which the lists use with a month filter): two events in the requested month "M.YY", and the detail popup.
	if ( 'json' === $module && '' !== $get( 'month' ) && ! $from_data_layer ) {
		return et_e2e_minical_json( $get( 'month' ) );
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
	if ( ! in_array( $module, array( 'veranstaltungen-php', 'detail-php', 'teaser', 'panels', 'json', 'xml', 'detail-bt', 'image', 'service/eventtypes.json', 'service/people.json' ), true ) ) {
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

	$status = 'http500' === $config['fail'] ? 500 : 200;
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
		if ( in_array( $name, array( 'vid', 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost', 'evangtermine_mode', 'evangtermine_mode_notice_dismissed' ), true ) ) {
			update_option( $name, (string) $value );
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
	$names = array( 'vid', 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost', 'evangtermine_mode', 'evangtermine_mode_notice_dismissed', 'widget_etwidget', 'et_e2e_unrelated' );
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
			update_option( 'vid', '1474' );
			foreach ( array( 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost', 'evangtermine_mode', 'evangtermine_mode_notice_dismissed' ) as $name ) {
				delete_option( $name );
			}
			et_e2e_set_options( $options );
			// The widget of the test site has no mode (= global) at the start of a test.
			$instances = get_option( 'widget_etwidget' );
			if ( is_array( $instances ) && isset( $instances[2]['mode'] ) ) {
				unset( $instances[2]['mode'] );
				update_option( 'widget_etwidget', $instances );
			}
			if ( file_exists( WP_CONTENT_DIR . '/debug.log' ) ) {
				file_put_contents( WP_CONTENT_DIR . '/debug.log', '' );
			}
			et_e2e_send( et_e2e_config() );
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
