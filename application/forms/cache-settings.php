<?php
/**
 * Cache part of the settings page (issue #109): cache durations, diagnostics and the "Clear cache" button.
 *
 * Loaded by options.php (wp-admin only).
 *
 * @package evangtermine
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gibt ein Zahlenfeld für eine Cache-Dauer in Minuten aus.
 *
 * @param string $id      ID des Feldes.
 * @param string $name    Name der Option.
 * @param int    $default Standardwert in Minuten.
 */
function evangtermine_show_minutes( $id, $name, $default ) {
	$value = get_option( $name, '' );
	if ( '' === (string) $value ) {
		$value = $default;
	}
	echo '<input id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" type="number" min="' . esc_attr( Evangtermine_Datacache::TTL_MIN_MINUTES ) . '" max="' . esc_attr( Evangtermine_Datacache::TTL_MAX_MINUTES ) . '" step="1" class="small-text" value="' . esc_attr( $value ) . '" aria-describedby="' . esc_attr( $id . '_description' ) . '" /> ';
	echo esc_html__( 'minutes', 'evangtermine' );
}

/**
 * Gibt das Feld für die Cache-Dauer der Listen aus.
 */
function evangtermine_show_ttl_list() {
	evangtermine_show_minutes( 'et_option_ttl_list', Evangtermine_Datacache::OPTION_TTL_LIST, 15 );
	/* translators: 1: shortest value in minutes, 2: longest value in minutes */
	$description = __( 'How long event lists from the JSON interface are kept before they are fetched again from Evangelische Termine. Allowed: %1$d to %2$d minutes. Default: 15. Lists with visitor input (filters, search) are kept for 5 minutes at most.', 'evangtermine' );
	evangtermine_show_description( 'et_option_ttl_list', sprintf( $description, Evangtermine_Datacache::TTL_MIN_MINUTES, Evangtermine_Datacache::TTL_MAX_MINUTES ) );
}

/**
 * Gibt das Feld für die Cache-Dauer der einzelnen Termine aus.
 */
function evangtermine_show_ttl_event() {
	evangtermine_show_minutes( 'et_option_ttl_event', Evangtermine_Datacache::OPTION_TTL_EVENT, 60 );
	/* translators: 1: shortest value in minutes, 2: longest value in minutes */
	$description = __( 'How long a single event (detail view, and the check whether an event belongs to your calendar) is kept before it is fetched again. Allowed: %1$d to %2$d minutes. Default: 60.', 'evangtermine' );
	evangtermine_show_description( 'et_option_ttl_event', sprintf( $description, Evangtermine_Datacache::TTL_MIN_MINUTES, Evangtermine_Datacache::TTL_MAX_MINUTES ) );
}

/**
 * Gibt die Beschreibung des Abschnitts "Cache" aus, mit dem Hinweis auf erkannte Seiten-Caches.
 */
function evangtermine_show_cache_section() {
	echo '<p>' . esc_html__( 'The plugin keeps the data it fetches for a while, so your visitors do not wait for Evangelische Termine and the calendar server is spared.', 'evangtermine' ) . '</p>';
	$detected = Evangtermine_Cachepurge::detected();
	if ( ! empty( $detected ) ) {
		/* translators: %s: names of page-cache plugins, e.g. WP Rocket */
		$text = __( 'A page cache was detected (%s). How old the data on a page can get is the cache duration above plus the lifetime of the page cache.', 'evangtermine' );
		echo '<p>' . esc_html( sprintf( $text, implode( ', ', $detected ) ) ) . '</p>';
	}
	echo '<p>' . esc_html__( 'The two durations apply to the data the plugin fetches over the JSON interface. The mini calendar, and in the compatibility mode also the teaser and the widget, are kept for 5 minutes (filter evangtermine_cache_ttl). "Clear cache" empties both.', 'evangtermine' ) . '</p>';
}

/**
 * Prüft eine Cache-Dauer in Minuten: eine ganze Zahl im erlaubten Bereich. Eine leere Eingabe setzt den
 * Standardwert, eine ungültige Eingabe lässt den bisherigen Wert bestehen, ein zu kleiner oder zu großer Wert
 * wird auf die Grenze gesetzt.
 *
 * @param mixed  $value   Eingegebener Wert.
 * @param string $option  Name der Option.
 * @param int    $default Standardwert in Minuten.
 * @return string
 */
function evangtermine_sanitize_minutes( $value, $option, $default ) {
	$value = is_scalar( $value ) ? trim( (string) $value ) : '';
	if ( '' === $value ) {
		return (string) $default;
	}
	if ( ! preg_match( '/^[0-9]{1,6}$/', $value ) ) {
		add_settings_error( $option, 'evangtermine_ttl_invalid_' . $option, __( 'The cache duration must be a whole number of minutes. The previous value was kept.', 'evangtermine' ) );
		$previous = (string) get_option( $option, '' );
		return '' === $previous ? (string) $default : $previous;
	}
	$minutes = max( Evangtermine_Datacache::TTL_MIN_MINUTES, min( Evangtermine_Datacache::TTL_MAX_MINUTES, (int) $value ) );
	if ( (int) $value !== $minutes ) {
		/* translators: 1: shortest value in minutes, 2: longest value in minutes, 3: value that was saved */
		$message = __( 'The cache duration must be between %1$d and %2$d minutes. %3$d minutes were saved.', 'evangtermine' );
		add_settings_error( $option, 'evangtermine_ttl_range_' . $option, sprintf( $message, Evangtermine_Datacache::TTL_MIN_MINUTES, Evangtermine_Datacache::TTL_MAX_MINUTES, $minutes ), 'warning' );
	}
	return (string) $minutes;
}

/**
 * Bereinigt die Option evangtermine_ttl_list (Minuten).
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_ttl_list( $value ) {
	return evangtermine_sanitize_minutes( $value, Evangtermine_Datacache::OPTION_TTL_LIST, 15 );
}

/**
 * Bereinigt die Option evangtermine_ttl_event (Minuten).
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_ttl_event( $value ) {
	return evangtermine_sanitize_minutes( $value, Evangtermine_Datacache::OPTION_TTL_EVENT, 60 );
}

/**
 * Formatiert einen Zeitstempel in der Zeitzone der Website (wp_date() gibt es erst seit WordPress 5.2).
 *
 * @param string $format Datumsformat.
 * @param int    $time   Unix-Zeitstempel.
 * @return string
 */
function evangtermine_date( $format, $time ) {
	if ( function_exists( 'wp_date' ) ) {
		return wp_date( $format, $time );
	}
	return date_i18n( $format, $time + (int) ( (float) get_option( 'gmt_offset' ) * 3600 ) );
}

/**
 * Gibt einen Zeitpunkt als Datum mit Uhrzeit und als Alter aus.
 *
 * @param int $time Unix-Zeitstempel, 0 für "nie".
 * @return string
 */
function evangtermine_format_time( $time ) {
	if ( $time <= 0 ) {
		return __( 'never', 'evangtermine' );
	}
	/* translators: 1: date and time, 2: age, e.g. "12 minutes" */
	return sprintf( __( '%1$s (%2$s ago)', 'evangtermine' ), evangtermine_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ), human_time_diff( $time, time() ) );
}

/**
 * Beschriftung eines Cache-Eintragstyps.
 *
 * @param string $type Typ.
 * @return string
 */
function evangtermine_cache_type_label( $type ) {
	$labels = array(
		'list'   => __( 'Event lists', 'evangtermine' ),
		'count'  => __( 'Event counts', 'evangtermine' ),
		'event'  => __( 'Single events', 'evangtermine' ),
		'day'    => __( 'Day checks', 'evangtermine' ),
		'lookup' => __( 'Lookup lists', 'evangtermine' ),
	);
	return isset( $labels[ $type ] ) ? $labels[ $type ] : $type;
}

/**
 * Anzahl und Größe von Cache-Einträgen als Text.
 *
 * @param int $count Anzahl.
 * @param int $size  Größe in Byte.
 * @return string
 */
function evangtermine_format_entries( $count, $size ) {
	/* translators: 1: number of entries, 2: size, e.g. "12 KB" */
	return sprintf( _n( '%1$d entry, %2$s', '%1$d entries, %2$s', $count, 'evangtermine' ), $count, size_format( $size ) );
}

/**
 * Gibt eine Zeile der Diagnose-Tabelle aus.
 *
 * @param string $label Beschriftung.
 * @param string $value Wert (wird maskiert).
 */
function evangtermine_diagnostics_row( $label, $value ) {
	echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
}

/**
 * Text des letzten Abruffehlers.
 *
 * @param array|null $error Fehler aus der Diagnose.
 * @return string
 */
function evangtermine_describe_error( $error ) {
	if ( ! is_array( $error ) || ! isset( $error['time'], $error['code'], $error['error'] ) ) {
		return __( 'none', 'evangtermine' );
	}
	if ( (int) $error['code'] > 0 ) {
		/* translators: %d: HTTP status code */
		$what = sprintf( __( 'HTTP status %d', 'evangtermine' ), (int) $error['code'] );
	} elseif ( preg_match( '/time/i', (string) $error['error'] ) ) {
		$what = __( 'timeout', 'evangtermine' );
	} else {
		$what = __( 'no answer', 'evangtermine' );
	}
	return evangtermine_format_time( (int) $error['time'] ) . ', ' . $what;
}

/**
 * Gibt den Diagnoseblock und den Knopf "Cache leeren" aus.
 */
function evangtermine_show_diagnostics() {
	Evangtermine_Cachestats::detect_external_flush();
	$data   = Evangtermine_Cachestats::diagnostics();
	$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

	echo '<h2 id="et_cache_diagnostics">' . esc_html__( 'Cache diagnostics', 'evangtermine' ) . '</h2>';
	echo '<table class="widefat striped" style="max-width:50em" aria-labelledby="et_cache_diagnostics"><tbody>';
	foreach ( $data['types'] as $type => $values ) {
		evangtermine_diagnostics_row( evangtermine_cache_type_label( $type ), evangtermine_format_entries( $values['count'], $values['size'] ) );
	}
	evangtermine_diagnostics_row( __( 'Total', 'evangtermine' ), evangtermine_format_entries( $data['count'], $data['size'] ) );
	evangtermine_diagnostics_row( __( 'Oldest entry', 'evangtermine' ), evangtermine_format_time( $data['oldest'] ) );
	evangtermine_diagnostics_row( __( 'Newest entry', 'evangtermine' ), evangtermine_format_time( $data['newest'] ) );
	/* translators: 1: cache hits, 2: cache misses, 3: date of the last reset */
	$counters = __( '%1$d hits, %2$d misses (since %3$s)', 'evangtermine' );
	evangtermine_diagnostics_row( __( 'Hits and misses', 'evangtermine' ), sprintf( $counters, $data['hits'], $data['misses'], evangtermine_date( $format, $data['since'] ) ) );
	evangtermine_diagnostics_row( __( 'Persistent object cache', 'evangtermine' ), $data['ext'] ? __( 'yes', 'evangtermine' ) : __( 'no', 'evangtermine' ) );
	if ( $data['external'] > 0 ) {
		/* translators: %s: date and time the flush was noticed */
		$noticed = __( 'noticed %s', 'evangtermine' );
		evangtermine_diagnostics_row( __( 'External flush detected', 'evangtermine' ), sprintf( $noticed, evangtermine_format_time( $data['external'] ) ) );
	}
	if ( is_array( $data['cleared'] ) ) {
		if ( empty( $data['cleared']['purged'] ) ) {
			$purged = __( 'no page cache purged', 'evangtermine' );
		} else {
			/* translators: %s: names of page-cache plugins */
			$purged = sprintf( __( 'page cache purged: %s', 'evangtermine' ), implode( ', ', $data['cleared']['purged'] ) );
		}
		evangtermine_diagnostics_row( __( 'Last cleared', 'evangtermine' ), evangtermine_format_time( (int) $data['cleared']['time'] ) . ', ' . $purged );
	} else {
		evangtermine_diagnostics_row( __( 'Last cleared', 'evangtermine' ), __( 'never', 'evangtermine' ) );
	}
	evangtermine_diagnostics_row( __( 'Last successful fetch', 'evangtermine' ), evangtermine_format_time( $data['last_ok'] ) );
	evangtermine_diagnostics_row( __( 'Last error', 'evangtermine' ), evangtermine_describe_error( $data['error'] ) );
	echo '</tbody></table>';

	if ( $data['truncated'] ) {
		/* translators: %d: maximum number of entries the index keeps */
		$cut = __( 'Index shortened: more than %d entries. The numbers above are approximate. "Clear cache" still removes everything.', 'evangtermine' );
		echo '<p>' . esc_html( sprintf( $cut, Evangtermine_Cachestats::MAX_ENTRIES ) ) . '</p>';
	}
	if ( ! $data['ext'] ) {
		echo '<p>' . esc_html__( 'Without a persistent object cache the hits are an estimate: only some of the page views that were served from the cache are counted.', 'evangtermine' ) . '</p>';
	}
	if ( $data['external'] > 0 ) {
		echo '<p>' . esc_html__( 'Another plugin or the server may have emptied the cache (for example a flush of the object cache). The plugin fetches the data again when it is needed.', 'evangtermine' ) . '</p>';
	}

	echo '<h2>' . esc_html__( 'Clear cache', 'evangtermine' ) . '</h2>';
	echo '<p>' . esc_html__( 'Deletes the data the plugin has stored and empties the page cache of a detected caching plugin, so the next visit shows current events.', 'evangtermine' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	echo '<input type="hidden" name="action" value="evangtermine_clear_cache" />';
	wp_nonce_field( 'evangtermine_clear_cache', 'evangtermine_clear_cache_nonce' );
	echo '<button type="submit" class="button" id="et_clear_cache">' . esc_html__( 'Clear cache', 'evangtermine' ) . '</button>';
	echo '</form>';
}

/**
 * Leert den Cache (Admin-Post-Aktion) und kehrt zur Einstellungsseite zurück.
 */
function evangtermine_handle_clear_cache() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'evangtermine' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'evangtermine_clear_cache', 'evangtermine_clear_cache_nonce' );
	Evangtermine_Cachepurge::clear_all();
	wp_safe_redirect( add_query_arg( 'et_cache_cleared', '1', admin_url( 'options-general.php?page=options.php' ) ) );
	exit;
}
add_action( 'admin_post_evangtermine_clear_cache', 'evangtermine_handle_clear_cache' );

/**
 * WordPress entfernt den Parameter der Erfolgsmeldung nach dem Laden aus der Adresse, damit die Meldung nach einem
 * Neuladen nicht erneut erscheint (wie bei "settings-updated").
 *
 * @param array $args Entfernbare Query-Parameter.
 * @return array
 */
function evangtermine_removable_query_args( $args ) {
	$args[] = 'et_cache_cleared';
	$args[] = 'et_scope_added';
	return $args;
}
add_filter( 'removable_query_args', 'evangtermine_removable_query_args' );

/**
 * Registriert den Abschnitt "Cache" und die beiden Einstellungen. Die Abschnitte erscheinen in der Reihenfolge der
 * Registrierung: Priorität 11, damit "Cache" nach den Grundeinstellungen (options.php, Priorität 10) kommt.
 */
function evangtermine_cache_settings_init() {
	add_settings_section( 'et_cache_section', __( 'Cache', 'evangtermine' ), 'evangtermine_show_cache_section', 'et_menu_slug' );
	add_settings_field( 'evangtermine_ttl_list', __( 'Cache duration of event lists', 'evangtermine' ), 'evangtermine_show_ttl_list', 'et_menu_slug', 'et_cache_section', array( 'label_for' => 'et_option_ttl_list' ) );
	add_settings_field( 'evangtermine_ttl_event', __( 'Cache duration of single events', 'evangtermine' ), 'evangtermine_show_ttl_event', 'et_menu_slug', 'et_cache_section', array( 'label_for' => 'et_option_ttl_event' ) );

	register_setting( 'et_group', Evangtermine_Datacache::OPTION_TTL_LIST, array( 'sanitize_callback' => 'evangtermine_sanitize_ttl_list' ) );
	register_setting( 'et_group', Evangtermine_Datacache::OPTION_TTL_EVENT, array( 'sanitize_callback' => 'evangtermine_sanitize_ttl_event' ) );
}
add_action( 'admin_init', 'evangtermine_cache_settings_init', 11 );
