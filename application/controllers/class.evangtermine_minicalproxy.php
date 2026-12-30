<?php
/**
 * REST proxy for the mini calendar.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Same-origin proxy für den Mini-Kalender ([et_minical]).
 *
 * Das Skript des Mini-Kalenders ruft die Daten nicht mehr aus dem Browser der Besucher bei den Evangelischen Terminen ab
 * (das hätte die IP-Adresse der Besucher übermittelt, Issue #33), sondern über zwei öffentliche, lesende REST-Routen
 * der eigenen Website. Der Server ruft die Evangelischen Termine ab, mit dem Host und Protokoll aus den Einstellungen.
 *
 * - GET /wp-json/evangtermine/v1/minical/events: Veranstaltungen eines Monats (JSON)
 * - GET /wp-json/evangtermine/v1/minical/detail: Detailansicht einer Veranstaltung (HTML für den Iframe des Popups)
 *
 * Nur die Parameter aus der Positivliste werden weitergegeben, alle Werte werden bereinigt und URL-kodiert.
 *
 * Signaturen (Issue #147): Die Routen sind öffentlich. Damit sie nicht für beliebige Abfragen (Last beim Kalender-Host,
 * Einträge im Cache) genutzt werden können, beantworten sie nur Anfragen, die der Shortcode erzeugt hat:
 * - .../events braucht die Signatur (HMAC-SHA256) des bereinigten Parametersatzes, die etMinical() in die Seite schreibt;
 *   'd' muss 0 sein und 'month' in einem Fenster um den aktuellen Monat liegen. An den Kalender gehen 'start' und 'end'.
 * - .../detail braucht die Signatur der Veranstaltungs-ID, die .../events jeder Veranstaltung mitgibt.
 * Die Schlüssel werden aus wp_salt('auth') abgeleitet. Werden die Salts geändert, werden die Signaturen in
 * zwischengespeicherten Seiten ungültig, bis die Seiten neu erzeugt werden.
 */
class Evangtermine_MinicalProxy {


	const REST_NAMESPACE = 'evangtermine/v1';

	// Parameter, die der Mini-Kalender an die Evangelischen Termine weitergibt (alles andere wird verworfen).
	const FILTER_PARAMETERS = array(
		'vid',
		'region',
		'aid',
		'eventtype',
		'highlight',
		'people',
		'person',
		'place',
		'ipm',
		'cha',
		'auswahl',
		'itemsPerPage',
		'dest',
		'until',
		'q',
		'encoding',
		'css',
		'past',
	);

	// Höchstzahl der Termine eines Monats, wenn der Shortcode keine größere nennt.
	const MAX_EVENTS = 1000;

	// So lange (Sekunden) wird nach einem fehlgeschlagenen Abruf nicht erneut gefragt (#270). Gilt auch, wenn der Cache mit
	// 'evangtermine_cache_ttl' = 0 abgeschaltet ist: Jeder Versuch kann einen PHP-Prozess bis zum Timeout belegen.
	const FAILURE_TTL = 45;

	// Angaben, die das Skript braucht. Alles andere (Beschreibung, Kontaktdaten ...) bleibt auf dem Server.
	const EVENT_FIELDS = array( 'ID', 'START', 'END', 'END_RFC', 'MODE', 'allDay', 'START_UHRZEIT', 'END_UHRZEIT', 'LITURG_BEZ', '_event_TITLE', '_place_NAME' );

	// Höchstlänge eines Parameterwerts.
	const MAX_VALUE_LENGTH = 200;

	// Kontext für die Ableitung der Schlüssel aus wp_salt('auth'): Parametersatz und Veranstaltungs-ID.
	const SIGNATURE_CONTEXT       = 'evangtermine-minical';
	const EVENT_SIGNATURE_CONTEXT = 'evangtermine-minical-event';

	// Länge der Signatur einer Veranstaltungs-ID (Hex-Zeichen).
	// 64 Bit: kurze URL; für eine reine Online-Prüfung ist Durchprobieren aussichtslos.
	const EVENT_SIGNATURE_LENGTH = 16;

	// Erlaubte Monate für .../events: so viele Monate vor und nach dem aktuellen Monat.
	const MONTH_WINDOW_PAST   = 12;
	const MONTH_WINDOW_FUTURE = 24;

	// Timeout für den Abruf in Sekunden (Filter 'evangtermine_http_timeout', begrenzt auf 1 bis 30).
	const DEFAULT_TIMEOUT = 10;

	/**
	 * Registriert die Routen (Hook rest_api_init).
	 */
	public static function registerRoutes() {
		// Einmal registrieren; serveRaw() greift nur bei der Route .../minical/detail.
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serveRaw' ), 10, 4 );
		register_rest_route(
			self::REST_NAMESPACE,
			'/minical/events',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handleEvents' ),
				'permission_callback' => '__return_true', // öffentlich, nur lesend.
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/minical/detail',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handleDetail' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Adressen der beiden Routen für das Skript des Mini-Kalenders.
	 *
	 * @return array
	 */
	public static function getUrls() {
		return array(
			'eventsUrl' => Evangtermine_Datacache::versioned_url( rest_url( self::REST_NAMESPACE . '/minical/events' ) ),
			'detailUrl' => Evangtermine_Datacache::versioned_url( rest_url( self::REST_NAMESPACE . '/minical/detail' ) ),
		);
	}

	/**
	 * Filterparameter aus der Positivliste, bereinigt und nach Namen sortiert. Leere Werte entfallen.
	 * Dieselbe Bereinigung gilt für die Signatur im Shortcode und für die Anfrage an die Route.
	 *
	 * @param array $params Parameter (Shortcode oder Anfrage)
	 * @return array name => bereinigter Wert
	 */
	public static function cleanFilterParameters( $params ) {
		$clean = array();
		if ( ! is_array( $params ) ) {
			return $clean;
		}
		foreach ( self::FILTER_PARAMETERS as $name ) {
			if ( isset( $params[ $name ] ) && is_scalar( $params[ $name ] ) ) {
				$value = self::cleanValue( $params[ $name ] );
				if ( '' !== $value ) {
					$clean[ $name ] = $value;
				}
			}
		}
		ksort( $clean, SORT_STRING );
		return $clean;
	}

	/**
	 * Signatur eines Parametersatzes für die Route .../events (HMAC-SHA256 über die bereinigten, sortierten Parameter).
	 *
	 * @param array $params Parameter, die das Skript an die Route sendet
	 * @return string 64 Hex-Zeichen
	 */
	public static function signParameters( $params ) {
		$canonical = http_build_query( self::cleanFilterParameters( $params ), '', '&', PHP_QUERY_RFC3986 );
		return hash_hmac( 'sha256', $canonical, self::getKey( self::SIGNATURE_CONTEXT ) );
	}

	/**
	 * Signatur einer Veranstaltungs-ID für die Route .../detail (gekürzter HMAC-SHA256).
	 *
	 * @param int|string $id
	 * @return string EVENT_SIGNATURE_LENGTH Hex-Zeichen
	 */
	public static function signEventId( $id ) {
		$signature = hash_hmac( 'sha256', (string) absint( $id ), self::getKey( self::EVENT_SIGNATURE_CONTEXT ) );
		return substr( $signature, 0, self::EVENT_SIGNATURE_LENGTH );
	}

	/**
	 * Prüft, ob der Monat (M.JJ) im erlaubten Fenster um den aktuellen Monat liegt (MONTH_WINDOW_PAST, MONTH_WINDOW_FUTURE).
	 *
	 * @param string   $month Monat im Format M.JJ oder MM.JJ
	 * @param int|null $now   Zeitpunkt (Unix-Zeit), Standard: jetzt
	 * @return bool
	 */
	public static function isMonthInWindow( $month, $now = null ) {
		if ( ! is_string( $month ) || ! preg_match( '/^(0?[1-9]|1[0-2])\.([0-9]{2})$/', $month, $match ) ) {
			return false;
		}
		$now     = null === $now ? time() : (int) $now;
		$current = (int) gmdate( 'Y', $now ) * 12 + (int) gmdate( 'n', $now ) - 1;
		// Zweistelliges Jahr als 20JJ (gilt bis 2099).
		$requested = ( 2000 + (int) $match[2] ) * 12 + (int) $match[1] - 1;
		return $requested >= $current - self::MONTH_WINDOW_PAST && $requested <= $current + self::MONTH_WINDOW_FUTURE;
	}

	/**
	 * Baut aus der Anfrage die Parameter für die Evangelischen Termine. Nur Parameter aus der Positivliste.
	 * Die Signatur ('sig') muss zum Parametersatz passen (sonst 403), 'd' muss 0 sein und 'month' im erlaubten Fenster
	 * liegen (sonst 400). Die Prüfungen laufen vor jedem Abruf und jedem Zugriff auf den Cache.
	 *
	 * @param array    $params Abfrageparameter der Anfrage
	 * @param int|null $now    Zeitpunkt für das Monatsfenster (Unix-Zeit), Standard: jetzt
	 * @return array|WP_Error Parameter (name => bereinigter Wert)
	 */
	public static function buildEventsQuery( $params, $now = null ) {
		$params    = is_array( $params ) ? $params : array();
		$signature = isset( $params['sig'] ) && is_string( $params['sig'] ) ? $params['sig'] : '';
		if ( '' === $signature || ! hash_equals( self::signParameters( $params ), $signature ) ) {
			return new WP_Error( 'evangtermine_forbidden', 'Invalid signature.', array( 'status' => 403 ) );
		}

		$query = self::cleanFilterParameters( $params );

		// Monat im Format M.JJ oder MM.JJ, im erlaubten Fenster um den aktuellen Monat.
		$month = isset( $params['month'] ) && is_scalar( $params['month'] ) ? trim( (string) $params['month'] ) : '';
		if ( ! self::isMonthInWindow( $month, $now ) ) {
			return new WP_Error( 'evangtermine_bad_request', 'Invalid month.', array( 'status' => 400 ) );
		}

		// Das Skript fragt immer den ganzen Monat ab (d=0).
		$day = isset( $params['d'] ) && is_scalar( $params['d'] ) ? trim( (string) $params['d'] ) : '0';
		if ( '0' !== $day ) {
			return new WP_Error( 'evangtermine_bad_request', 'Invalid day.', array( 'status' => 400 ) );
		}

		// Zeitraum statt month: Nur so liefert der Kalender auch Termine, die vor dem Monat begonnen haben (#256, geprüft am
		// 24.12.2026). Vergangene Termine nur mit past=2; Seiten aus einem Cache von vor 3.8.0 senden kein past.
		$past = isset( $query['past'] ) ? $query['past'] : 'no';
		unset( $query['past'] );
		if ( 'no' !== $past ) {
			$query['past'] = '2';
		}
		list( $number, $year ) = array_map( 'intval', explode( '.', $month ) );
		$first                 = gmmktime( 0, 0, 0, $number, 1, 2000 + $year );
		// Seiten aus einem Cache von vor 4.0 senden die Zahl des Shortcodes ohne Obergrenze (#270).
		if ( isset( $query['itemsPerPage'] ) ) {
			$items                 = (int) $query['itemsPerPage'];
			$query['itemsPerPage'] = (string) min( Evangtermine_Datalayer::MAX_ITEMS_PER_PAGE, $items > 0 ? $items : self::MAX_EVENTS );
		}
		$query['start'] = gmdate( 'Y-m-d', $first );
		$query['end']   = gmdate( 'Y-m-t', $first );
		return $query;
	}

	/**
	 * Ergänzt jede Veranstaltung der Antwort von .../events um die Signatur ihrer ID ('sig') für die Route .../detail.
	 *
	 * @param array $data Antwort der Evangelischen Termine (Liste von {"Veranstaltung": {...}})
	 * @return array
	 */
	public static function addEventSignatures( $data ) {
		foreach ( $data as $key => $item ) {
			$event = is_array( $item ) && isset( $item['Veranstaltung'] ) ? $item['Veranstaltung'] : null;
			if ( is_array( $event ) && isset( $event['ID'] ) && is_scalar( $event['ID'] ) && preg_match( '/^[0-9]{1,10}$/', (string) $event['ID'] ) ) {
				$data[ $key ]['Veranstaltung']['sig'] = self::signEventId( $event['ID'] );
			}
		}
		return $data;
	}

	/**
	 * Ergänzt die Adresse der Veranstaltungsseite ('url'), wenn die Termine dieses Kalenders eine haben (#119).
	 *
	 * @param array $data   Antwort der Evangelischen Termine (Liste von {"Veranstaltung": {...}}).
	 * @param array $params Bereinigte Parameter des Kalenders.
	 * @return array
	 */
	public static function addEventUrls( $data, $params ) {
		$settings = new Evangtermine_Query();
		if ( 'page' !== Evangtermine_Eventpage::link_target( $params, $settings->getRemoteBaseUrl() ) ) {
			return $data;
		}
		// Einmal für alle Termine: get_permalink() kann mit Mehrsprachigkeits-Plugins langsam sein.
		$base = (string) get_permalink( Evangtermine_Basepage::page_id() );
		if ( '' === $base ) {
			return $data;
		}
		foreach ( $data as $key => $item ) {
			$event = is_array( $item ) && isset( $item['Veranstaltung'] ) && is_array( $item['Veranstaltung'] ) ? $item['Veranstaltung'] : array();
			if ( ! isset( $event['ID'], $event['START'] ) || ! is_scalar( $event['ID'] ) || ! is_scalar( $event['START'] ) ) {
				continue;
			}
			$segment = Evangtermine_Eventpage::segment(
				array(
					'id'         => (string) $event['ID'],
					'start_date' => substr( (string) $event['START'], 0, 10 ),
					'title'      => isset( $event['_event_TITLE'] ) && is_scalar( $event['_event_TITLE'] ) ? (string) $event['_event_TITLE'] : '',
				)
			);
			if ( '' !== $segment ) {
				$data[ $key ]['Veranstaltung']['url'] = trailingslashit( $base ) . $segment . '/';
			}
		}
		return $data;
	}

	/**
	 * Kürzt die Antwort der Evangelischen Termine auf EVENT_FIELDS, bevor sie in den Cache kommt.
	 *
	 * @param string $body JSON (Liste von {"Veranstaltung": {...}}).
	 * @return string JSON; leer, wenn die Antwort keine Liste ist.
	 */
	public static function reduceEvents( $body ) {
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return '';
		}
		$events = array();
		foreach ( $data as $item ) {
			if ( is_array( $item ) && isset( $item['Veranstaltung'] ) && is_array( $item['Veranstaltung'] ) ) {
				$events[] = array( 'Veranstaltung' => array_intersect_key( $item['Veranstaltung'], array_flip( self::EVENT_FIELDS ) ) );
			}
		}
		return (string) wp_json_encode( $events );
	}

	/**
	 * Schlüssel für einen Zweck, abgeleitet aus wp_salt('auth').
	 *
	 * @param string $context SIGNATURE_CONTEXT oder EVENT_SIGNATURE_CONTEXT
	 * @return string
	 */
	private static function getKey( $context ) {
		return hash_hmac( 'sha256', $context, wp_salt( 'auth' ) );
	}

	/**
	 * Bereinigt einen Parameterwert: Text ohne Tags, Steuerzeichen und überflüssige Leerzeichen, höchstens 200 Zeichen.
	 *
	 * @param mixed $value
	 * @return string
	 */
	private static function cleanValue( $value ) {
		$value = sanitize_text_field( wp_unslash( (string) $value ) );
		return mb_substr( $value, 0, self::MAX_VALUE_LENGTH );
	}

	/**
	 * Route .../minical/events
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handleEvents( $request ) {
		$query = self::buildEventsQuery( $request->get_query_params() );
		if ( is_wp_error( $query ) ) {
			return $query;
		}

		$result = self::fetch( 'json', $query, 'application/json', array( __CLASS__, 'reduceEvents' ) );
		if ( is_wp_error( $result ) ) {
			return self::errorResponse( $result );
		}

		$data = (array) json_decode( $result['body'], true );
		$data = self::addEventUrls( self::addEventSignatures( $data ), self::cleanFilterParameters( $request->get_query_params() ) );

		$response = new WP_REST_Response( $data );
		Evangtermine_Datacache::browser_cache( $response, self::getCacheTtl() );
		return $response;
	}

	/**
	 * Route .../minical/detail
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handleDetail( $request ) {
		$params = $request->get_query_params();
		$id     = isset( $params['ID'] ) && is_scalar( $params['ID'] ) && preg_match( '/^[0-9]{1,10}$/', (string) $params['ID'] ) ? absint( $params['ID'] ) : 0;
		if ( $id < 1 ) {
			return new WP_Error( 'evangtermine_bad_request', 'Invalid ID.', array( 'status' => 400 ) );
		}
		// Nur IDs, die .../events signiert hat: der Kalender-Host beschränkt 'ID' nicht auf den Veranstalter (Issue #147).
		$signature = isset( $params['sig'] ) && is_string( $params['sig'] ) ? $params['sig'] : '';
		if ( '' === $signature || ! hash_equals( self::signEventId( $id ), $signature ) ) {
			return new WP_Error( 'evangtermine_forbidden', 'Invalid signature.', array( 'status' => 403 ) );
		}

		$result = self::fetch( 'detail-bt', array( 'ID' => $id ), 'text/html' );
		if ( is_wp_error( $result ) ) {
			return self::errorResponse( $result );
		}

		$html = self::rewriteDetailHtml( $result['body'], $result['base'] );

		$response = new WP_REST_Response( $html );
		$response->header( 'Content-Type', $result['contentType'] );
		Evangtermine_Datacache::browser_cache( $response, self::getCacheTtl() );
		// Fremder Inhalt im Iframe der eigenen Website: in eine eigene Origin sperren, keine Skripte ausführen (#143),
		// nur im Iframe der eigenen Website anzeigen und nicht umdeuten lassen.
		$response->header( 'Content-Security-Policy', "sandbox allow-popups allow-popups-to-escape-sandbox; frame-ancestors 'self'" );
		$response->header( 'X-Frame-Options', 'SAMEORIGIN' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );

		// Das HTML wird unverändert ausgegeben, nicht als JSON (Filter serveRaw, siehe registerRoutes()).
		return $response;
	}

	/**
	 * Baut die Detailansicht der Evangelischen Termine für das Popup um (#143).
	 *
	 * Der Browser der Besucher soll keine Stylesheets, Skripte oder Schriften vom Host der Evangelischen Termine laden:
	 * - alle <script>-, <link>- und <style>-Elemente und Weiterleitungen per <meta http-equiv="refresh"> werden entfernt
	 *   (Skripte liefen ohnehin nicht, die Sandbox erlaubt keine Skripte),
	 * - stattdessen wird das Stylesheet assets/styles/et_minical_detail.css des Plugins eingebunden,
	 * - <base href> zeigt auf den Host der Evangelischen Termine, damit relative Links und Bilder (#121) funktionieren.
	 * Außerdem wird die Adresszeile des Ortes bereinigt (#243, siehe cleanAddressLine()).
	 *
	 * @param string $html Detailansicht der Evangelischen Termine
	 * @param string $base Basisadresse des Hosts (Protokoll und Host, ohne / am Ende)
	 * @return string
	 */
	public static function rewriteDetailHtml( $html, $base ) {
		// Kein Sanitizer: die Muster enden am ersten ">", ein ">" in einem Attributwert hinterlässt Text, Event-Handler-Attribute
		// und javascript:-Links bleiben stehen. Das Entfernen dient nur dazu, keine Ressourcen des Hosts zu laden; die Sandbox im
		// Header der Route (ohne allow-scripts) bleibt die eigentliche Schutzmaßnahme.
		$patterns = array(
			'#<script\b[^>]*/>#i',                     // <script .../>
			'#<script\b[^>]*>.*?</script\s*>#is',      // Skripte mit Inhalt oder src.
			'#<script\b[^>]*>#i',                      // Rest: <script> ohne schließendes Tag.
			'#<style\b[^>]*>.*?</style\s*>#is',        // eingebettete Stylesheets (könnten @import enthalten).
			'#<style\b[^>]*>#i',
			'#<link\b[^>]*>#i',                        // Stylesheets, Favicon, canonical, preload ...
			'#<meta\b[^>]*\bhttp-equiv\s*=\s*(["\']?)refresh\1[^>]*>#i',
		);
		// Wiederholen, bis sich nichts mehr ändert: das Entfernen darf kein neues Tag zusammensetzen
		// (z. B. "<scr<script></script>ipt src=...>"). Bei einem Fehler der Regex lieber nichts als ungefiltertes HTML ausgeben.
		$stripped = $html;
		for ( $i = 0; $i < 10; $i++ ) {
			$previous = $stripped;
			$stripped = preg_replace( $patterns, '', $previous );
			if ( null === $stripped || $stripped === $previous ) {
				break;
			}
		}
		if ( null === $stripped || $stripped !== $previous ) {
			$stripped = '';
		}
		$stripped = self::cleanAddressLine( $stripped );

		$stylesheet = plugins_url( 'assets/styles/et_minical_detail.css', ET_BASE_PATH . '/evangtermine.php' );
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- eigenständige HTML-Seite im Iframe, kein WordPress-Theme
		$head = '<base href="' . esc_url( $base . '/' ) . '"><link rel="stylesheet" href="' . esc_url( $stylesheet . '?ver=' . rawurlencode( ET_ASSET_VERSION ) ) . '">';

		$count    = 0;
		$withHead = preg_replace_callback(
			'/<head\b[^>]*>/i',
			function ( $match ) use ( $head ) {
				return $match[0] . $head;
			},
			$stripped,
			1,
			$count
		);
		return ( $count && null !== $withHead ) ? $withHead : $head . $stripped;
	}

	/**
	 * Entfernt überflüssige Kommas und Leerzeichen aus der Adresszeile des Ortes (#243).
	 *
	 * Die Evangelischen Termine setzen das Komma zwischen Straße und PLZ/Ort immer, auch wenn ein Teil fehlt (",  Fürth").
	 * Geändert wird nur der Absatz direkt nach dem Namen des Ortes (data-cy="place_name"), eine leere Adresszeile entfällt.
	 * Ändert der Dienst das Markup, greift das Muster nicht und das HTML bleibt unverändert (siehe MinicalDetailTest).
	 *
	 * @param string $html
	 * @return string
	 */
	private static function cleanAddressLine( $html ) {
		$cleaned = preg_replace_callback(
			'#(<p\b[^>]*\bdata-cy="place_name"[^>]*>(?:(?!</p>).)*+</p>)(\s*<p class="mb-3">)([^<]*)</p>#is',
			static function ( $matches ) {
				$address = trim( preg_replace( '/[ \t\r\n]+/', ' ', $matches[3] ), ' ,' );
				return '' === $address ? $matches[1] : $matches[1] . $matches[2] . $address . '</p>';
			},
			$html
		);
		return null === $cleaned ? $html : $cleaned;
	}

	/**
	 * Gibt die Antwort der Route .../minical/detail als HTML aus (Filter rest_pre_serve_request).
	 *
	 * @param bool             $served
	 * @param WP_HTTP_Response $result
	 * @param WP_REST_Request  $request
	 * @param WP_REST_Server   $server
	 * @return bool
	 */
	public static function serveRaw( $served, $result, $request, $server ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- filter signature.
		if ( ! is_string( $result->get_data() ) || false === strpos( (string) $request->get_route(), '/minical/detail' ) ) {
			return $served;
		}
		$headers = $result->get_headers();
		if ( isset( $headers['Content-Type'] ) ) {
			header( 'Content-Type: ' . $headers['Content-Type'] );
		}
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inhalt der Evangelischen Termine, bewusst unverändert (Iframe mit sandbox)
		echo $result->get_data();
		return true;
	}

	/**
	 * Antwort nach einem fehlgeschlagenen Abruf: wie die eines WP_Error, aber nicht speicherbar.
	 *
	 * @param WP_Error $error Fehler.
	 * @return WP_REST_Response
	 */
	private static function errorResponse( $error ) {
		$data     = (array) $error->get_error_data();
		$response = new WP_REST_Response(
			array(
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
				'data'    => $data,
			),
			isset( $data['status'] ) ? (int) $data['status'] : 502
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Merkt sich einen fehlgeschlagenen Abruf für FAILURE_TTL Sekunden (#270).
	 *
	 * @param string $key     Schlüssel des Transients.
	 * @param string $code    Fehlercode.
	 * @param string $message Text.
	 * @return WP_Error
	 */
	private static function failure( $key, $code, $message ) {
		set_transient(
			$key,
			array(
				'code'    => $code,
				'message' => $message,
			),
			self::FAILURE_TTL
		);
		return new WP_Error( $code, $message, array( 'status' => 502 ) );
	}

	/**
	 * Ruft ein Modul der Evangelischen Termine ab (Host und Protokoll aus den Einstellungen), mit kurzem Cache.
	 *
	 * @param string        $module       Modul (json, detail-bt)
	 * @param array         $query        Bereinigte Parameter
	 * @param string        $expectedType Erwarteter Content-Type (Anfang)
	 * @param callable|null $reduce       Bearbeitet den Inhalt vor dem Speichern im Cache
	 * @return array|WP_Error array('body' => ..., 'contentType' => ..., 'base' => ...)
	 */
	private static function fetch( $module, $query, $expectedType, $reduce = null ) {
		$et   = new Evangtermine_Query();
		$base = $et->getRemoteBaseUrl();
		if ( '' === $base ) {
			return new WP_Error( 'evangtermine_unavailable', 'The event calendar is currently unavailable.', array( 'status' => 503 ) );
		}

		$url = $base . '/' . $module . '?' . http_build_query( $query );

		$ttl      = self::getCacheTtl();
		$cacheKey = 'et_stream_minical_' . md5( wp_json_encode( array( ET_VERSION, Evangtermine_Datacache::generation(), $url ) ) );
		if ( $ttl > 0 ) {
			$cached = get_transient( $cacheKey );
			if ( is_array( $cached ) && isset( $cached['body'], $cached['contentType'] ) ) {
				$cached['base'] = $base;
				return $cached;
			}
		}

		$failureKey = $cacheKey . '_f';
		$failed     = get_transient( $failureKey );
		if ( is_array( $failed ) && isset( $failed['code'], $failed['message'] ) ) {
			return new WP_Error( $failed['code'], $failed['message'], array( 'status' => 502 ) );
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::getTimeout(),
				'reject_unsafe_urls'  => true,
				// Eine abgeschnittene Antwort ist kein gültiges JSON und gilt als Fehler.
				'limit_response_size' => Evangtermine_Datalayer::MAX_RESPONSE_BYTES,
				'user-agent'          => 'evangtermine/' . ET_VERSION . ' Wordpress-Plugin',
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return self::failure( $failureKey, 'evangtermine_unavailable', 'The event calendar is currently unavailable.' );
		}

		$contentType = (string) wp_remote_retrieve_header( $response, 'content-type' );
		if ( 0 !== stripos( $contentType, $expectedType ) ) {
			// Eine Detailansicht muss HTML sein. Bei JSON ist die Angabe des Hosts nicht verlässlich, die Prüfung folgt am Inhalt.
			if ( 'text/html' === $expectedType ) {
				return self::failure( $failureKey, 'evangtermine_bad_response', 'The event calendar sent an unexpected answer.' );
			}
			$contentType = $expectedType;
		}

		$body   = (string) wp_remote_retrieve_body( $response );
		$result = array(
			'body'        => null === $reduce ? $body : (string) call_user_func( $reduce, $body ),
			'contentType' => $contentType,
		);
		// Ein Monat ohne Termine ist "[]", eine leere Antwort also immer ein Fehler.
		if ( '' === trim( $result['body'] ) ) {
			return self::failure( $failureKey, 'evangtermine_bad_response', 'The event calendar sent an unexpected answer.' );
		}
		if ( $ttl > 0 ) {
			set_transient( $cacheKey, $result, $ttl );
		}
		$result['base'] = $base;
		return $result;
	}

	/**
	 * Lebensdauer des Caches in Sekunden (Filter 'evangtermine_cache_ttl', Standard 5 Minuten, 0 = kein Cache).
	 *
	 * @return int
	 */
	private static function getCacheTtl() {
		return max( 0, (int) apply_filters( 'evangtermine_cache_ttl', 5 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Timeout für den Abruf in Sekunden (Filter 'evangtermine_http_timeout', begrenzt auf 1 bis 30).
	 *
	 * @return int
	 */
	private static function getTimeout() {
		return min( 30, max( 1, (int) apply_filters( 'evangtermine_http_timeout', self::DEFAULT_TIMEOUT ) ) );
	}
}
