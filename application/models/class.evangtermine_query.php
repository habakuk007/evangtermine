<?php
/**
 * Builds the query, fetches and post-processes the remote HTML.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the query string, fetches the remote HTML and post-processes it.
 */
class Evangtermine_Query {

	/**
	 * ID des Kalenders auf der Seite (Wrapper von et_veranstalter), Ziel der Anker.
	 *
	 * @var string
	 */
	const ANCHOR = 'et_calendar';

	/**
	 * Attribute und Widget-Felder, die nur die Ausgabe des Plugins im JSON-Modus steuern: Sie gehen nie an den Kalenderserver.
	 *
	 * @var string[]
	 */
	const LOCAL_ATTRIBUTES = array( 'mode', 'filters', 'show_organiser', 'show_city', 'show_person', 'compact' );

	/**
	 * Parameter der Liste im Kompatibilitätsmodus, die in den Links zur Detailansicht und zurück erhalten bleiben.
	 *
	 * @var string[]
	 */
	const LIST_PARAMETERS = array( 'vid', 'region', 'aid', 'date', 'eventtype', 'highlight', 'people', 'itemsPerPage', 'pageID', 'q' );

	// Regex-Teil: Anfang der Adresse einer Datei aus /bundles/vket/ der Evangelischen Termine, mit oder ohne Protokoll und Host.
	const REMOTE_BUNDLE_PREFIX = '(?:(?:https?:)?//[a-z0-9.:-]+)?/bundles/vket/';

	/**
	 * Timeout für den Abruf in Sekunden. Eine Suche dauert bei den Evangelischen Terminen oft länger als 5 Sekunden.
	 *
	 * @var int
	 */
	private $connectionTimeout = 15;

	/**
	 * Name des Moduls bei den Evangelischen Terminen (veranstaltungen-php, detail-php, teaser, ...).
	 *
	 * @var string
	 */
	private $etFilename;

	/**
	 * Parameter der Abfrage.
	 *
	 * @var array
	 */
	private $etParameters;

	/**
	 * Protokoll des Abrufs (Option etprotocol oder Default).
	 *
	 * @var string
	 */
	private $etProtocol;

	/**
	 * Host des Abrufs (Option ethost oder Default).
	 *
	 * @var string
	 */
	private $etHost;

	/**
	 * Detailansicht unterdrücken.
	 *
	 * @var bool
	 */
	private $noDetail = false;

	/**
	 * Stylesheet der Evangelischen Termine laden.
	 *
	 * @var bool
	 */
	private $etLoadCSS = true;

	/**
	 * Fasst die Werte der Optionsseite und die Defaultwerte zusammen.
	 *
	 * @param int $tpl
	 *            Template für die Teaser/Widget-Module (Contentbereich => ET_TEMPLATE_TEASER_SHORTCODE, Sidebar => ET_TEMPLATE_TEASER_WIDGET)
	 */
	public function __construct( $tpl = null ) {
		// Werte aus der Optionsseite und den Defaultwerten zusammenführen.
		$this->etParameters = array(
			'vid'          => get_option( 'vid' ),
			'region'       => get_option( 'region' ),
			'aid'          => ET_OPTION_AID,
			'eventtype'    => ET_OPTION_EVENTTYPE,
			'highlight'    => ET_OPTION_HIGHLIGHT,
			'people'       => ET_OPTION_PEOPLE,
			'place'        => ET_OPTION_PLACE,
			'ipm'          => ET_OPTION_IPM,
			'cha'          => ET_OPTION_CHA,
			'itemsPerPage' => get_option( 'itemsPerPage' ) ? get_option( 'itemsPerPage' ) : ET_OPTION_ITEMSPERPAGE,
			'dest'         => ET_OPTION_DEST,
			'until'        => get_option( 'until' ) ? get_option( 'until' ) : ET_OPTION_UNTIL,
			'q'            => get_option( 'q' ) ? get_option( 'q' ) : '',
			'css'          => 'nocss', // unterbindet das CSS des Teasers in der Sidebar.
			'encoding'     => get_option( 'encoding' ) ? get_option( 'encoding' ) : ET_DEFAULT_CHARSET,
		);

		// Der Teaser im Inhaltsbereich (et_teaser) erhält das Standard-CSS der Evangelischen Termine, solange in den Einstellungen
		// kein eigenes CSS hinterlegt ist. Sonst wäre er (anders als et_veranstalter) komplett ungestaltet.
		if ( ET_TEMPLATE_TEASER_SHORTCODE === (string) $tpl && '' === (string) get_option( 'css' ) ) {
			unset( $this->etParameters['css'] );
		}

		// Protokoll für den Abruf der Evangelischen Termine übernehmen und Default-Host setzen.
		$this->etProtocol = get_option( 'etprotocol' ) ? get_option( 'etprotocol' ) : ET_DEFAULT_PROTOCOL;
		$this->etHost     = get_option( 'ethost' ) ? get_option( 'ethost' ) : ET_DEFAULT_HOST;

		// Filename für den Abruf bei den Evangelischen Terminen setzen, bei Teaser-Abrufen auch das zu verwendende Template setzen.
		if ( ! $tpl ) {
			$this->setFilename( ET_VERANSTALTER_MODUL );
		} else {
			$this->setFilename( ET_TEASER_MODUL );
			$this->etParameters['tpl'] = $tpl;
		}
	}

	/**
	 * Entfernt alle Zeichen aus einem Parameternamen, die dort nicht vorkommen dürfen (Groß-/Kleinschreibung bleibt erhalten).
	 *
	 * @param mixed $name
	 * @return string
	 */
	public static function cleanParameterName( $name ) {
		return preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $name );
	}

	/**
	 * Prüft, ob ein Host (optional mit Port) als Ziel für den Abruf zulässig ist. IP-Adressen dürfen weder privat noch
	 * reserviert sein; bei Namen wird das Ergebnis der DNS-Auflösung auf reservierte Bereiche geprüft (Loopback, 0.0.0.0/8,
	 * Link-Local wie die Cloud-Metadaten-Adresse 169.254.169.254). Die privaten Bereiche bei Namen deckt reject_unsafe_urls
	 * von WordPress beim Abruf selbst ab; das gilt aber nicht für 169.254.0.0/16.
	 * Ein Name, der sich nicht auflösen lässt (oder wenn gethostbynamel() nicht verfügbar ist), wird nicht blockiert:
	 * der Abruf scheitert dann von selbst.
	 *
	 * @param string $host
	 * @return boolean
	 */
	public static function isSafeHost( $host ) {
		static $cache = array();

		$host = strtolower( trim( (string) $host ) );
		$host = preg_replace( '/:[0-9]{1,5}$/', '', $host );
		if ( '' === $host || 'localhost' === $host || '.localhost' === substr( $host, -10 ) ) {
			return false;
		}
		if ( isset( $cache[ $host ] ) ) {
			return $cache[ $host ];
		}

		if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
			$ips   = array( $host );
			$flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
		} else {
			$ips   = function_exists( 'gethostbynamel' ) ? gethostbynamel( $host ) : false;
			$flags = FILTER_FLAG_NO_RES_RANGE;
		}

		$safe = true;
		if ( ! empty( $ips ) ) {
			foreach ( $ips as $ip ) {
				if ( false === filter_var( $ip, FILTER_VALIDATE_IP, $flags ) ) {
					$safe = false;
					break;
				}
			}
		}

		$cache[ $host ] = $safe;
		return $safe;
	}

	/**
	 * Adresse der Evangelischen Termine für Abrufe des Servers (Protokoll und Host aus den Einstellungen), ohne abschließenden
	 * Schrägstrich. Leer, wenn der Host aus den Einstellungen nicht zulässig ist.
	 *
	 * @return string
	 */
	public function getRemoteBaseUrl() {
		$host     = strtolower( trim( (string) $this->etHost ) );
		$protocol = in_array( $this->etProtocol, array( 'http://', 'https://' ), true ) ? $this->etProtocol : ET_DEFAULT_PROTOCOL;
		if ( ! preg_match( '/^[a-z0-9.-]+(:[0-9]{1,5})?$/', $host ) || ! self::isSafeHost( $host ) ) {
			return '';
		}
		return $protocol . $host;
	}

	/**
	 * Legt den zu verwendenden Filename in Attribut ab.
	 *
	 * @param string $filename
	 */
	public function setFilename( $filename ) {
		$this->etFilename = $filename;
	}

	/**
	 * Setzt die Variable $etLoadCSS, über die entschieden wird, ob das CSS der Evangelischen Termine geladen wird (true),
	 * oder ob ein eigenes CSS verwendet werden soll (false).
	 *
	 * @param boolean $loadCSS
	 */
	public function setLoadCSS( $loadCSS ) {
		$this->etLoadCSS = $loadCSS;
	}

	/**
	 * Setzt einen einzelnen Parameter
	 *
	 * @param string $key   Name des Parameters.
	 * @param mixed  $value Wert des Parameters.
	 */
	public function setEtParameter( $key, $value ) {
		if ( $key && $value ) {
			if ( 'et_q' === $key ) {
				$key = 'q';
			}
			$this->etParameters[ $key ] = $value;
		}
	}

	/**
	 * Liefert einen Parameter zurück
	 *
	 * @param string $key
	 *
	 * @return string
	 */
	public function getEtParameter( $key ) {
		return isset( $this->etParameters[ $key ] ) ? $this->etParameters[ $key ] : '';
	}

	/**
	 * Übergibt $etParameters als Rückgabewert
	 *
	 * @return array $etParameters
	 */
	public function getEtParameters() {
		return $this->etParameters;
	}

	/**
	 * Übernimmt die Werte aus den Shortcode- oder Widget-Einstellungen
	 *
	 * @param array $etParameters
	 *            Werte aus den Shortcode- oder Widget-Einstellungen
	 */
	public function setEtParameters( $etParameters ) {
		if ( is_array( $etParameters ) ) {
			// Das Attribut css erlaubt nur 'nocss'. Eine URL würde der Kalenderserver als Stylesheet-Link ausgeben; ein eigenes
			// CSS wird auf der Einstellungsseite hinterlegt.
			if ( array_key_exists( 'css', $etParameters ) && 'nocss' !== $etParameters['css'] ) {
				unset( $etParameters['css'] );
			}
			// Ausgabemodus, Filter der Besucher und Anzeige der Felder sind keine Abfrage an den Kalenderserver.
			$etParameters       = array_diff_key( $etParameters, array_flip( self::LOCAL_ATTRIBUTES ) );
			$this->etParameters = array_merge( $this->etParameters, $etParameters );
			if ( array_key_exists( 'itemsperpage', $this->etParameters ) ) {
				if ( $etParameters['itemsperpage'] ) {
					$this->etParameters['itemsPerPage'] = $etParameters['itemsperpage'];
					unset( $this->etParameters['itemsperpage'] );
				}
			}
		}
	}

	/**
	 * Setzt die Variable $noDetail, über die entschieden wird, ob die Detailansicht angezeigt werden darf.
	 *
	 * @param boolean $noDetail
	 */
	public function setNoDetail( $noDetail = false ) {
		$this->noDetail = $noDetail;
	}

	/**
	 * Gibt $etParameters als Querystring zurück
	 *
	 * @return string
	 */
	public function getQuerystring() {
		$queryString = '';
		foreach ( $this->etParameters as $key => $value ) {
			if ( 'title' === $key || ! is_scalar( $value ) ) {
				continue;
			}

			if ( 'additionalParameters' === $key ) {
				// Weitere Parameter als fertiger Teil-Querystring (z.B. "foo=1&bar=2"): nur URL-taugliche Zeichen zulassen.
				$additional = ltrim( preg_replace( '/[^A-Za-z0-9_=&%.,+:~\-]/', '', (string) $value ), '&' );
				if ( '' !== $additional ) {
					$queryString .= '&' . $additional;
				}
				continue;
			}

			$cleanKey = self::cleanParameterName( $key );
			if ( '' === $cleanKey ) {
				continue;
			}

			// Werte werden URL-kodiert (Leerzeichen werden dabei zu '+', wie es die Evangelischen Termine für die Suche erwarten).
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.urlencode_urlencode -- '+' for spaces is what the calendar search expects.
			$queryString .= '&' . $cleanKey . '=' . urlencode( (string) $value );
		}

		// erstes Zeichen des Querystrings entfernen ('&').
		$queryString = substr( $queryString, 1, strlen( $queryString ) - 1 );

		return $queryString;
	}

	/**
	 * Ruft die Daten aus der Datenbank der Evangelischen Termine ab.
	 * In $queryString werden die
	 * Parameter für die Abfrage übergeben.
	 *
	 * @param string $queryString
	 * @return string
	 */
	public function retrieveStream( $queryString ) {
		global $wp;

		if ( $this->etParameters['vid'] ) {
			// Dateinamen für den Abruf setzen.
			$filename = $this->etFilename;

			$host = $this->etHost;

			// Wenn etID übergeben wurde, Detailseite aufrufen.
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- öffentlicher Parameter, kein Formular mit Nonce
			$etID = isset( $_GET['etID'] ) && is_scalar( $_GET['etID'] ) ? absint( $_GET['etID'] ) : 0;
			if ( $etID > 0 && ! $this->noDetail ) {
				// TODO eigenes CSS an den $queryString anhängen (Detailansicht).
				$queryString .= '&ID=' . $etID;
				$filename     = ET_DETAILS_MODUL;
			}

			Evangtermine_Debugging::consoleLog( 'Querystring: ', $queryString );

			// TODO Prüfen, ob etHost mit dem angegebenen Protokoll erreichbar ist, wenn nicht, das andere Protokoll testen.
			$url = $this->etProtocol . $host . '/' . $filename . '?' . $queryString;
			Evangtermine_Debugging::consoleLog( 'URL: ', $url );

			// Ziel prüfen (Host aus den Einstellungen): keine lokalen/privaten Adressen.
			if ( ! self::isSafeHost( $host ) ) {
				self::logFetchFailure( $host, 'host rejected (local or private address)' );
				Evangtermine_Cachepurge::prevent_page_cache();
				return '<div>' . esc_html__( 'The event calendar is currently unavailable.', 'evangtermine' ) . '</div>';
			}

			// Kurzer Cache für die Teaser-Ausgabe (Widget und et_teaser), damit nicht jeder Seitenaufruf die Evangelischen Termine abfragt.
			$cacheTtl = $this->getCacheTtl();
			$cacheKey = $this->getCacheKey( $url, $filename, $cacheTtl );
			$stream   = false === $cacheKey ? false : get_transient( $cacheKey );

			if ( false === $stream || ! is_string( $stream ) ) {
				// Abfrage der Evangelischen Termine über die http-Api von WordPress.
				$response = wp_remote_get(
					$url,
					array(
						'timeout'            => $this->getConnectionTimeout(),
						'reject_unsafe_urls' => true, // lehnt Ziele im lokalen Netz, Loopback und ungewöhnliche Ports ab.
						'user-agent'         => 'evangtermine/' . ET_VERSION . ' Wordpress-Plugin',
						'headers'            => array(
							'Referer' => home_url( $wp->request ),
						),
					)
				);

				if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					$stream = wp_remote_retrieve_body( $response );
					if ( '[{' !== substr( $stream, 0, 2 ) ) {
						$stream = $this->filterStream( $stream );
					}
					if ( false !== $cacheKey && '' !== $stream ) {
						set_transient( $cacheKey, $stream, $cacheTtl );
					}
				} else {
					// Fehlermeldung $host ist vorübergehend nicht erreichbar (wird nicht zwischengespeichert).
					if ( is_wp_error( $response ) ) {
						self::logFetchFailure( $host, $response->get_error_code() . ': ' . $response->get_error_message() );
					} else {
						self::logFetchFailure( $host, 'HTTP status ' . (int) wp_remote_retrieve_response_code( $response ) );
					}
					// Auch Seiten-Caches sollen die Meldung nicht behalten (#336).
					Evangtermine_Cachepurge::prevent_page_cache();
					$stream = '<div>' . esc_html__( 'The event calendar is currently unavailable.', 'evangtermine' ) . '</div>';
				}
			}
		} else {
			$stream = esc_html__( 'Error: plugin "Evangelische Termine": the organizer ID is not set.', 'evangtermine' );
		}

		if ( is_string( $stream ) && '[{' !== substr( $stream, 0, 2 ) ) {
			// Läuft nach dem Cache: dieselbe zwischengespeicherte Ausgabe wird für normale und AMP-Aufrufe verwendet.
			if ( self::isAmpRequest() ) {
				$stream = $this->makeLinksAmpCompatible( $stream );
			}
			$stream = $this->localizeLibraries( $stream );
		}

		return $stream;
	}

	/**
	 * Prüft, ob die aktuelle Seite als AMP-Seite ausgeliefert wird (Plugin "AMP", Funktion amp_is_request()).
	 * Über den Filter 'evangtermine_is_amp' lässt sich das Ergebnis ändern, zum Beispiel für andere AMP-Lösungen.
	 *
	 * @return boolean
	 */
	public static function isAmpRequest() {
		$isAmp = function_exists( 'amp_is_request' ) && amp_is_request();
		return (bool) apply_filters( 'evangtermine_is_amp', $isAmp );
	}

	/**
	 * Ersetzt in AMP-Seiten die Links, die nur mit JavaScript funktionieren, durch normale Links (#166).
	 * AMP entfernt <script>-Tags, onclick-Attribute und javascript:-Adressen; die Detail-Links von [et_teaser] / Widget
	 * (href="javascript:;" + onclick="ET_openWindow(...)") und [et_panels] (href="javascript:showDetail(ID)") hätten dann
	 * kein Ziel mehr. Sie führen stattdessen in einem neuen Tab auf die Detailseite der Evangelischen Termine.
	 * Außerhalb von AMP bleibt die Ausgabe unverändert.
	 *
	 * Die Muster hängen am aktuellen HTML des Kalenders (Reihenfolge href/onclick, Verschachtelung des Detail-Fensters bei
	 * [et_panels]). Ändert der Dienst das Markup, greifen sie nicht und die Ausgabe bleibt unverändert (siehe AmpLinksTest).
	 * Der Teil nach ".html" (PHPSESSID, popup=1, css=none) gehört zum Popup und wird absichtlich weggelassen.
	 *
	 * @param string $stream
	 * @return string
	 */
	private function makeLinksAmpCompatible( $stream ) {
		if ( ET_TEASER_MODUL === $this->etFilename ) {
			$result = preg_replace_callback(
				'#href=(["\'])javascript:;\1\s+onclick=(["\'])ET_openWindow\(\s*\'(https?://[^\'"\s?<>]+/veranstaltung_im_detail(\d+)\.html)[^"]*\2#i',
				static function ( $match ) {
					return 'href="' . esc_url( $match[3] ) . '" target="_blank" rel="noopener"';
				},
				$stream
			);
			$stream = null === $result ? $stream : $result;
		} elseif ( ET_PANEL_MODUL === $this->etFilename ) {
			$detailUrl = $this->etProtocol . $this->etHost . '/veranstaltung_im_detail';
			$result    = preg_replace_callback(
				'#href=(["\'])javascript:showDetail\((\d+)\);?\1#i',
				static function ( $match ) use ( $detailUrl ) {
					return 'href="' . esc_url( $detailUrl . $match[2] . '.html' ) . '" target="_blank" rel="noopener"';
				},
				$stream
			);
			$stream    = null === $result ? $stream : $result;
			// Das Überlagerungsfenster für die Details wird per JavaScript ausgeblendet und ist ohne JavaScript nur im Weg.
			$result = preg_replace(
				'#<div id="et_detailcontainer">.*?<div class="panel-body" id="et_detailcontent"></div>\s*</div>\s*</div>#s',
				'',
				$stream
			);
			$stream = null === $result ? $stream : $result;
		}

		return $stream;
	}

	/**
	 * Ersetzt die Skripte, die das HTML der Evangelischen Termine vom Host des Kalenders nachlädt (jQuery, jQuery UI und
	 * common.js), durch jQuery und den Datepicker aus WordPress und das Skript assets/scripts/et_calendar.js des Plugins.
	 * Die Skripte werden an der Stelle des ersten ersetzten Tags ausgegeben, weil die Inline-Skripte im HTML des Kalenders
	 * sie sofort verwenden. Was WordPress auf der Seite schon ausgegeben hat, wird nicht noch einmal geladen.
	 * Läuft nach dem Cache, weil das Ergebnis davon abhängt, was auf der aktuellen Seite schon geladen ist.
	 *
	 * @param string $stream
	 * @return string
	 */
	private function localizeLibraries( $stream ) {
		$pattern = '#<script\b[^>]*\bsrc=(["\'])' . self::REMOTE_BUNDLE_PREFIX . 'js/(jquery/jquery\.min\.js|jquery/jquery-ui\.min\.js|common\.js)(?:\?[^"\']*)?\1[^>]*>\s*</script>#i';
		if ( ! preg_match_all( $pattern, $stream, $matches ) ) {
			return $stream;
		}

		if ( ! wp_script_is( 'evangtermine-calendar', 'registered' ) ) {
			wp_register_script(
				'evangtermine-calendar',
				plugins_url( 'assets/scripts/et_calendar.js', ET_BASE_PATH . '/evangtermine.php' ),
				array( 'jquery' ),
				ET_VERSION,
				false
			);
		}
		$handles = array( 'evangtermine-calendar' );
		if ( in_array( 'jquery/jquery-ui.min.js', array_map( 'strtolower', $matches[2] ), true ) ) {
			$handles[] = 'jquery-ui-datepicker';
		}

		ob_start();
		wp_scripts()->do_items( $handles );
		$tags = ob_get_clean();

		$first  = true;
		$result = preg_replace_callback(
			$pattern,
			function ( $match ) use ( &$first, $tags ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- callback signature.
				if ( $first ) {
					$first = false;
					return $tags;
				}
				return '';
			},
			$stream
		);

		return null === $result ? $stream : $result;
	}

	/**
	 * Timeout für den Abruf in Sekunden (Standard: 15). Über den Filter 'evangtermine_http_timeout' änderbar;
	 * der Wert wird auf 1 bis 30 Sekunden begrenzt.
	 *
	 * @return int
	 */
	private function getConnectionTimeout() {
		$timeout = (int) apply_filters( 'evangtermine_http_timeout', $this->connectionTimeout );
		return min( 30, max( 1, $timeout ) );
	}

	/**
	 * Lebensdauer des Caches in Sekunden (Standard: 5 Minuten). Über den Filter 'evangtermine_cache_ttl' änderbar;
	 * 0 schaltet den Cache ab.
	 *
	 * @return int
	 */
	private function getCacheTtl() {
		$ttl = (int) apply_filters( 'evangtermine_cache_ttl', 5 * MINUTE_IN_SECONDS );
		return max( 0, $ttl );
	}

	/**
	 * Liefert den Cache-Schlüssel für den Abruf oder false, wenn dieser Abruf nicht zwischengespeichert wird.
	 * Nur die Teaser-Ausgabe (Widget, et_teaser) wird gecacht, nicht die interaktiven Module (Suche, Seitenwechsel, Detailansicht).
	 * Der Schlüssel enthält alles, was die Ausgabe verändert: die komplette Abruf-URL (Protokoll, Host, Parameter), die Plugin-Version,
	 * ob das Fremd-CSS entfernt wird und die aktuelle Seite (die Links im Stream werden auf deren Permalink umgeschrieben).
	 *
	 * @param string $url      Abruf-URL
	 * @param string $filename Aufgerufenes Modul
	 * @param int    $ttl      Lebensdauer des Caches in Sekunden (0 = kein Cache)
	 * @return string|false
	 */
	private function getCacheKey( $url, $filename, $ttl ) {
		if ( ET_TEASER_MODUL !== $filename || 0 === $ttl ) {
			return false;
		}
		$variant = array(
			ET_VERSION,
			Evangtermine_Datacache::generation(), // "Cache leeren" startet eine neue Generation.
			$url,
			$this->etLoadCSS ? 1 : 0,
			(string) get_permalink(),
		);
		return 'et_stream_' . md5( wp_json_encode( $variant ) );
	}

	/**
	 * Schreibt den Grund eines fehlgeschlagenen Abrufs ins Debug-Log (nur bei WP_DEBUG).
	 * Ohne Query-String und ohne Request-Daten. Die Ausgabe für Besucher bleibt unverändert.
	 *
	 * @param string $host   Host der Evangelischen Termine.
	 * @param string $reason Fehlercode/-meldung oder HTTP-Status.
	 */
	private static function logFetchFailure( $host, $reason ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}
		$clean = static function ( $value ) {
			return substr( preg_replace( '/[^ -~]/', '?', (string) $value ), 0, 300 );
		};
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( 'evangtermine: fetch failed for host ' . $clean( $host ) . ' - ' . $clean( $reason ) );
	}

	/**
	 * Baut den von den Evangelischen Terminen empfangenen Stream sinnvoll um
	 *
	 * @param string $stream
	 * @return string $stream
	 */
	private function filterStream( $stream ) {
		// nocss entfernen - verursacht eine Warnung.
        // phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Suchmuster: die Tags werden aus dem empfangenen HTML entfernt, nicht ausgegeben
		$stream = str_replace( '<link rel="stylesheet" type="text/css" href="nocss"  />', '', $stream );
		$stream = str_replace( '<link href="nocss" media="screen, projection" rel="stylesheet" type="text/css" />', '', $stream );
        // phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet

		// Bootstrap, Font Awesome und das Stylesheet von jQuery UI aus dem Plugin laden statt vom Host der Evangelischen Termine.
		// Die Adressen kommen je nach Modul relativ (/bundles/...), absolut (https://host/bundles/...) oder
		// protokoll-relativ (//host/bundles/...), mit oder ohne Versionsparameter (?v=...); ersetzt wird deshalb über den Pfad.
		$assetsUrl = plugins_url( 'assets/', ET_BASE_PATH . '/evangtermine.php' );
		$bundled   = array(
			'css/panels/bootstrap3.3.7.min.css'       => 'styles/bootstrap3.3.7.min.css',
			'css/panels/bootstrap-theme3.3.7.min.css' => 'styles/bootstrap-theme3.3.7.min.css',
			'css/font-awesome.min.css'                => 'font-awesome-4.7.0/css/font-awesome.min.css',
			'css/jquery-ui.min.css'                   => 'ui/1.12.1/themes/base/jquery-ui.css',
			// Standard-CSS der Evangelischen Termine (Kopie, Hintergrundbild liegt in styles/images/) und Platzhalterbild (#33).
			'css/publicintegration.css'               => 'styles/publicintegration.css',
			'images/placeholder.png'                  => 'images/placeholder.png',
		);
		// Soll das CSS der Evangelischen Termine nicht geladen werden (eigenes CSS in den Einstellungen), wird der Link entfernt.
		if ( ! $this->etLoadCSS ) {
            // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- Suchmuster: das Tag wird aus dem empfangenen HTML entfernt, nicht ausgegeben
			$stream = preg_replace(
				'#<link\b[^>]*\bhref=(["\'])' . self::REMOTE_BUNDLE_PREFIX . 'css/publicintegration\.css(?:\?[^"\']*)?\1[^>]*>#i',
				'',
				$stream
			);
		}
		// Das Bootstrap-JavaScript des Panels-Moduls wird nicht mitgeliefert: das Markup nutzt keine Bootstrap-Komponenten (#67).
		$stream = preg_replace(
			'#<script\b[^>]*\bsrc=(["\'])' . self::REMOTE_BUNDLE_PREFIX . 'css/panels/bootstrap3\.3\.7\.min\.js(?:\?[^"\']*)?\1[^>]*>\s*</script>#i',
			'',
			$stream
		);
		foreach ( $bundled as $remotePath => $localPath ) {
			$stream = preg_replace(
				'#\b(src|href)=(["\'])' . self::REMOTE_BUNDLE_PREFIX . preg_quote( $remotePath, '#' ) . '(?:\?[^"\']*)?\2#i',
				'$1="' . esc_url( $assetsUrl . $localPath ) . '"',
				$stream
			);
		}

		// Kacheln an die Breite der Spalte anpassen, nicht an die des Browserfensters (#177).
		if ( ET_PANEL_MODUL === $this->etFilename ) {
			$stream = $this->fitPanelsToColumn( $stream );
		}

		// Detailansicht des Teasermoduls im Hauptfenster
		// $etID = substr ( $stream, strpos($stream, 'veranstaltung_im_detail' ) + 23, strpos ( $stream, '.html') - strpos($stream, 'veranstaltung_im_detail') - 23);
		// $stream = str_replace ( 'href="javascript:;" ', 'href="' . get_permalink ( $post->ID ) . '?etID=' , $stream );
		// $stream = str_replace ( 'OnClick="ET_openWindow(\'http://www.evangelische-termine.de/veranstaltung_im_detail', '', $stream );
		// zwischen .html und dem Ende der URL alles ersetzen
		// .html?PHPSESSID=fvro05sp1he2294iq431do0972&popup=1&css=none','Detail','toolbar=no,location=no,status=no,menubar=no,scrollbars=yes,resizable=yes,width=600,height=650,top=10,left=200');
		// ggf. über eine Schleife alle Ersetzungen durchführen.

		// Liste und Detailansicht von et_veranstalter: Links mit Anker und Zustand der Liste (#254).
		if ( ET_VERANSTALTER_MODUL === $this->etFilename ) {
			$stream = $this->linkToCalendar( $stream );
		}

		// URLs umschreiben.
		$stream = str_replace( '/Upload/', $this->etProtocol . $this->etHost . '/Upload/', $stream );
		$stream = str_replace( 'http://_HOST_/?', esc_attr( get_permalink() . '?' . $this->getQuerystring() ) . '&amp;', $stream );

		// Überschrift "Veranstaltungen" entfernen und <h1>-Überschrift der Evangelischen Termine in ein <h2> umwandeln.
		$stream = str_replace( '<div id="et_headline"><h1>Veranstaltungen</h1></div>', '', $stream );
		// Öffnende Tags auch mit Attributen (z. B. id="et_detail_title"), damit öffnendes und schließendes Tag zusammenpassen.
		$stream = preg_replace( '/<h1(\s[^>]*)?>/i', '<h2$1>', $stream );
		$stream = preg_replace( '/<\/h1\s*>/i', '</h2>', $stream );

		// Doppelpunkte nach dem Titel korrigieren.
		$stream = str_replace( ' : <span class="et_content_subtitle">', ': <span class="et_content_subtitle">', $stream );

		// Obsolete Elemente entfernen.
		$stream = str_replace( ' language="javascript"', '', $stream );
		$stream = str_replace( ' align="absmiddle"', '', $stream );
		$stream = str_replace( '<a name="veranstaltungen" ></a>', '', $stream );

		// SSL für die Icons der Barrierefreiheit anpassen.
		if ( ( 'https://' === $this->etProtocol ) && ( strstr( $stream, 'http://' . $this->etHost . '/' ) ) ) {
			$stream = str_replace( 'http://' . $this->etHost, $this->etProtocol . $this->etHost, $stream );
		}

		// Bild des Ortes in der Detailansicht
		// Dauerhaft groß anzeigen - Problem: der Defaultzustand wird nicht angezeigt.
		// img-Tags werden durch die Style-Parameter ergänzt -> kein Zugriff von jquery auf die styles.
		// TODO Defaultwert für jquery herausfinden
		// TODO Thumbnail abhängig von den Einstellungen im Optionsmenü ein-/ausschalten.

		return $stream;
	}

	/**
	 * Hängt Parameter und Anker an eine Adresse. Die Werte werden URL-kodiert (add_query_arg() tut das nicht), die
	 * Adresse ist nicht escaped: bei der Ausgabe esc_url() oder esc_attr() verwenden.
	 *
	 * @param string $url      Adresse ohne Anker.
	 * @param array  $args     Parameter.
	 * @param string $fragment Anker ohne '#', leer: keiner.
	 * @return string
	 */
	public static function add_args( $url, array $args, $fragment = '' ) {
		$query = http_build_query( $args, '', '&' );
		if ( '' !== $query ) {
			$url .= ( false === strpos( $url, '?' ) ? '?' : '&' ) . $query;
		}
		return '' === $fragment ? $url : $url . '#' . $fragment;
	}

	/**
	 * Filter, Suche und Seite der Liste aus der aktuellen Adresse, für die Links zur Detailansicht und zurück.
	 * Nur GET (die Formulare senden GET) und nur bekannte Parameter; die Werte werden bereinigt und erst bei der Ausgabe kodiert und escaped.
	 *
	 * @return array
	 */
	public static function visitor_args() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- öffentliche Filter-Parameter, kein Formular mit Nonce
		$source = $_GET;
		if ( empty( $source ) || ( isset( $source['reset'] ) && '1' === $source['reset'] ) ) {
			return array();
		}
		$args = array();
		foreach ( array_merge( self::LIST_PARAMETERS, Evangtermine_Filters::url_parameters() ) as $name ) {
			if ( ! isset( $source[ $name ] ) ) {
				continue;
			}
			// Nur et_bf (Barrierefreiheit) ist eine Liste.
			if ( 'et_bf' === $name && is_array( $source[ $name ] ) ) {
				$value = array_map( 'sanitize_text_field', wp_unslash( array_filter( $source[ $name ], 'is_scalar' ) ) );
			} elseif ( is_scalar( $source[ $name ] ) ) {
				$value = sanitize_text_field( wp_unslash( (string) $source[ $name ] ) );
			} else {
				continue;
			}
			if ( '' !== $value && array() !== $value ) {
				$args[ $name ] = $value;
			}
		}
		return $args;
	}

	/**
	 * Links von et_veranstalter im HTML des Kalenders (#254): Blättern, Filtern, Detailansicht und "Zurück" laden die Seite
	 * neu und springen mit dem Anker zum Kalender statt zum Seitenanfang. Der Link zur Detailansicht trägt Filter und Seite
	 * der Liste, "Zurück" führt damit ohne JavaScript dorthin zurück (der Kalender liefert href="javascript:history.back()").
	 * Die Detailansicht bekommt die Klasse et_remote_detail, an der ihr Stylesheet (et_detail.css) hängt.
	 *
	 * @param string $stream
	 * @return string
	 */
	private function linkToCalendar( $stream ) {
		$anchor = '#' . self::ANCHOR;
		// Der Kalender schreibt nach dem E-Mail-Symbol "&nbsp" ohne Semikolon, WordPress macht daraus sichtbaren Text.
		$stream = preg_replace( '/&nbsp(?![;a-z0-9])/i', '&nbsp;', $stream );
		$stream = preg_replace( '~(href="http://_HOST_/\?[^"#]*)"~', '$1' . $anchor . '"', $stream );
		$stream = preg_replace( '~<form\b(?![^>]*\saction=)(?=[^>]*\smethod="get")~i', '$0 action="' . $anchor . '"', $stream );

		$state  = self::visitor_args();
		$stream = preg_replace_callback(
			'~href="\?(etID=\d+[^"#]*)"~',
			static function ( $link ) use ( $state ) {
				parse_str( html_entity_decode( $link[1], ENT_QUOTES, 'UTF-8' ), $args );
				// Vollständige Adresse: "?etID=" allein würde bei einfachen Permalinks die Seite (page_id) verlieren.
				return 'href="' . esc_url( self::add_args( (string) get_permalink(), $args + $state, self::ANCHOR ) ) . '"';
			},
			$stream
		);

		if ( false !== strpos( $stream, 'id="et_detail_header"' ) ) {
			$back   = 'href="' . esc_url( self::add_args( (string) get_permalink(), $state, self::ANCHOR ) ) . '"';
			$stream = str_replace(
				array( 'href="javascript:history.back()"', '<div id="et_container">' ),
				array( $back, '<div id="et_container" class="et_remote_detail">' ),
				$stream
			);
		}
		return $stream;
	}

	/**
	 * Passt die Zahl der Kacheln von [et_panels] an die Breite der Kachelzeile an (#177).
	 *
	 * Das Raster der Evangelischen Termine (Bootstrap 3, col-md-2 usw.) richtet sich nach der Breite des Browserfensters.
	 * In Themes mit schmaler Inhaltsspalte entstehen so sechs etwa 80 px breite Kacheln mit abgeschnittenen Texten.
	 * Die Container Query richtet sich nach der Kachelzeile #panels1; Browser ohne Container Queries behalten das
	 * bisherige Raster. Der Container ist bewusst nicht .et_panel: die Containment-Regeln würden das Detail-Fenster
	 * (#et_detailcontainer) an der Spalte statt an der Seite ausrichten, sein JavaScript rechnet mit der Seite.
	 * Die Regeln hängen am Markup des Dienstes (#panels1 und die Spalten direkt darunter, auch die "Mehr laden"-Kachel).
	 * Ändert der Dienst es, greifen sie nicht und das bisherige Raster bleibt (siehe FilterStreamTest).
	 * In AMP-Seiten werden keine Regeln eingefügt, AMP erlaubt dort kein eigenes CSS dieser Art.
	 * Die Regeln stehen vor dem ersten </style> des Moduls, sonst am Anfang der Ausgabe.
	 *
	 * @param string $stream
	 * @return string
	 */
	private function fitPanelsToColumn( $stream ) {
		if ( self::isAmpRequest() ) {
			return $stream;
		}
		$css = '#panels1{container-type:inline-size}'
			. '@container (max-width:999px){#panels1>div{width:25%}}'
			. '@container (max-width:799px){#panels1>div{width:33.333333%}}'
			. '@container (max-width:499px){#panels1>div{width:50%}}';

		$pos = stripos( $stream, '</style>' );
		if ( false === $pos ) {
			return '<style>' . $css . '</style>' . $stream;
		}
		return substr( $stream, 0, $pos ) . $css . substr( $stream, $pos );
	}
}
