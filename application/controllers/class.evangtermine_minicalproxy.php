<?php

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
 * - GET /wp-json/evangtermine/v1/minical/detail: Detailansicht einer Veranstaltung (HTML für den Colorbox-Iframe)
 *
 * Nur die Parameter aus der Positivliste werden weitergegeben, alle Werte werden bereinigt und URL-kodiert.
 */
class Evangtermine_MinicalProxy
{

    const REST_NAMESPACE = 'evangtermine/v1';

    // Parameter, die der Mini-Kalender an die Evangelischen Termine weitergibt (alles andere wird verworfen).
    const FILTER_PARAMETERS = array(
        'vid', 'region', 'aid', 'eventtype', 'highlight', 'people', 'person', 'place', 'ipm', 'cha',
        'auswahl', 'itemsPerPage', 'dest', 'until', 'q', 'encoding', 'css'
    );

    // Höchstlänge eines Parameterwerts.
    const MAX_VALUE_LENGTH = 200;

    // Timeout für den Abruf in Sekunden (Filter 'evangtermine_http_timeout', begrenzt auf 1 bis 30).
    const DEFAULT_TIMEOUT = 10;

    /**
     * Registriert die Routen (Hook rest_api_init).
     */
    public static function registerRoutes()
    {
        // Einmal registrieren; serveRaw() greift nur bei der Route .../minical/detail.
        add_filter('rest_pre_serve_request', array(__CLASS__, 'serveRaw'), 10, 4);
        register_rest_route(self::REST_NAMESPACE, '/minical/events', array(
            'methods'             => 'GET',
            'callback'            => array(__CLASS__, 'handleEvents'),
            'permission_callback' => '__return_true' // öffentlich, nur lesend
        ));
        register_rest_route(self::REST_NAMESPACE, '/minical/detail', array(
            'methods'             => 'GET',
            'callback'            => array(__CLASS__, 'handleDetail'),
            'permission_callback' => '__return_true'
        ));
    }

    /**
     * Adressen der beiden Routen für das Skript des Mini-Kalenders.
     *
     * @return array
     */
    public static function getUrls()
    {
        return array(
            'eventsUrl' => rest_url(self::REST_NAMESPACE . '/minical/events'),
            'detailUrl' => rest_url(self::REST_NAMESPACE . '/minical/detail')
        );
    }

    /**
     * Baut aus der Anfrage die Parameter für die Evangelischen Termine. Nur Parameter aus der Positivliste.
     *
     * @param array $params Abfrageparameter der Anfrage
     * @return array|WP_Error Parameter (name => bereinigter Wert)
     */
    public static function buildEventsQuery($params)
    {
        $query = array();
        foreach (self::FILTER_PARAMETERS as $name) {
            if (isset($params[$name]) && is_scalar($params[$name])) {
                $value = self::cleanValue($params[$name]);
                if ('' !== $value) {
                    $query[$name] = $value;
                }
            }
        }

        // Monat im Format M.JJ oder MM.JJ
        $month = isset($params['month']) && is_scalar($params['month']) ? trim((string) $params['month']) : '';
        if (! preg_match('/^(?:0?[1-9]|1[0-2])\.[0-9]{2}$/', $month)) {
            return new WP_Error('evangtermine_bad_request', 'Invalid month.', array('status' => 400));
        }

        $day = isset($params['d']) && is_scalar($params['d']) ? trim((string) $params['d']) : '0';
        if (! preg_match('/^[0-9]{1,2}$/', $day) || (int) $day > 31) {
            return new WP_Error('evangtermine_bad_request', 'Invalid day.', array('status' => 400));
        }

        $query['d'] = $day;
        $query['month'] = $month;
        return $query;
    }

    /**
     * Bereinigt einen Parameterwert: Text ohne Tags, Steuerzeichen und überflüssige Leerzeichen, höchstens 200 Zeichen.
     *
     * @param mixed $value
     * @return string
     */
    private static function cleanValue($value)
    {
        $value = sanitize_text_field(wp_unslash((string) $value));
        return mb_substr($value, 0, self::MAX_VALUE_LENGTH);
    }

    /**
     * Route .../minical/events
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public static function handleEvents($request)
    {
        $query = self::buildEventsQuery($request->get_query_params());
        if (is_wp_error($query)) {
            return $query;
        }

        $result = self::fetch('json', $query, 'application/json');
        if (is_wp_error($result)) {
            return $result;
        }

        $data = json_decode($result['body'], true);
        if (! is_array($data)) {
            return new WP_Error('evangtermine_bad_response', 'The event calendar sent an unexpected answer.', array('status' => 502));
        }

        $response = new WP_REST_Response($data);
        $response->header('Cache-Control', 'public, max-age=' . self::getCacheTtl());
        return $response;
    }

    /**
     * Route .../minical/detail
     *
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public static function handleDetail($request)
    {
        $params = $request->get_query_params();
        $id = isset($params['ID']) && is_scalar($params['ID']) && preg_match('/^[0-9]{1,10}$/', (string) $params['ID']) ? absint($params['ID']) : 0;
        if ($id < 1) {
            return new WP_Error('evangtermine_bad_request', 'Invalid ID.', array('status' => 400));
        }

        $result = self::fetch('detail-bt', array('ID' => $id), 'text/html');
        if (is_wp_error($result)) {
            return $result;
        }

        $html = self::rewriteDetailHtml($result['body'], $result['base']);

        $response = new WP_REST_Response($html);
        $response->header('Content-Type', $result['contentType']);
        $response->header('Cache-Control', 'public, max-age=' . self::getCacheTtl());
        // Fremder Inhalt im Iframe der eigenen Website: in eine eigene Origin sperren, keine Skripte ausführen (#143),
        // nur im Iframe der eigenen Website anzeigen und nicht umdeuten lassen.
        $response->header('Content-Security-Policy', "sandbox allow-popups allow-popups-to-escape-sandbox; frame-ancestors 'self'");
        $response->header('X-Frame-Options', 'SAMEORIGIN');
        $response->header('X-Content-Type-Options', 'nosniff');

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
     *
     * @param string $html Detailansicht der Evangelischen Termine
     * @param string $base Basisadresse des Hosts (Protokoll und Host, ohne / am Ende)
     * @return string
     */
    public static function rewriteDetailHtml($html, $base)
    {
        // Kein Sanitizer: die Muster enden am ersten ">", ein ">" in einem Attributwert hinterlässt Text, Event-Handler-Attribute
        // und javascript:-Links bleiben stehen. Das Entfernen dient nur dazu, keine Ressourcen des Hosts zu laden; die Sandbox im
        // Header der Route (ohne allow-scripts) bleibt die eigentliche Schutzmaßnahme.
        $patterns = array(
            '#<script\b[^>]*/>#i',                     // <script .../>
            '#<script\b[^>]*>.*?</script\s*>#is',      // Skripte mit Inhalt oder src
            '#<script\b[^>]*>#i',                      // Rest: <script> ohne schließendes Tag
            '#<style\b[^>]*>.*?</style\s*>#is',        // eingebettete Stylesheets (könnten @import enthalten)
            '#<style\b[^>]*>#i',
            '#<link\b[^>]*>#i',                        // Stylesheets, Favicon, canonical, preload ...
            '#<meta\b[^>]*\bhttp-equiv\s*=\s*(["\']?)refresh\1[^>]*>#i'
        );
        // Wiederholen, bis sich nichts mehr ändert: das Entfernen darf kein neues Tag zusammensetzen
        // (z. B. "<scr<script></script>ipt src=...>"). Bei einem Fehler der Regex lieber nichts als ungefiltertes HTML ausgeben.
        $stripped = $html;
        for ($i = 0; $i < 10; $i++) {
            $previous = $stripped;
            $stripped = preg_replace($patterns, '', $previous);
            if (null === $stripped || $stripped === $previous) {
                break;
            }
        }
        if (null === $stripped || $stripped !== $previous) {
            $stripped = '';
        }

        $stylesheet = plugins_url('assets/styles/et_minical_detail.css', ET_BASE_PATH . '/evangtermine.php');
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- eigenständige HTML-Seite im Iframe, kein WordPress-Theme
        $head = '<base href="' . esc_url($base . '/') . '"><link rel="stylesheet" href="' . esc_url($stylesheet . '?ver=' . rawurlencode(ET_VERSION)) . '">';

        $count = 0;
        $withHead = preg_replace_callback(
            '/<head\b[^>]*>/i',
            function ($match) use ($head) {
                return $match[0] . $head;
            },
            $stripped,
            1,
            $count
        );
        return ($count && null !== $withHead) ? $withHead : $head . $stripped;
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
    public static function serveRaw($served, $result, $request, $server)
    {
        if (! is_string($result->get_data()) || false === strpos((string) $request->get_route(), '/minical/detail')) {
            return $served;
        }
        $headers = $result->get_headers();
        if (isset($headers['Content-Type'])) {
            header('Content-Type: ' . $headers['Content-Type']);
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Inhalt der Evangelischen Termine, bewusst unverändert (Iframe mit sandbox)
        echo $result->get_data();
        return true;
    }

    /**
     * Ruft ein Modul der Evangelischen Termine ab (Host und Protokoll aus den Einstellungen), mit kurzem Cache.
     *
     * @param string $module       Modul (json, detail-bt)
     * @param array  $query        Bereinigte Parameter
     * @param string $expectedType Erwarteter Content-Type (Anfang)
     * @return array|WP_Error array('body' => ..., 'contentType' => ..., 'base' => ...)
     */
    private static function fetch($module, $query, $expectedType)
    {
        $et = new Evangtermine_Query();
        $base = $et->getRemoteBaseUrl();
        if ('' === $base) {
            return new WP_Error('evangtermine_unavailable', 'The event calendar is currently unavailable.', array('status' => 503));
        }

        $url = $base . '/' . $module . '?' . http_build_query($query);

        $ttl = self::getCacheTtl();
        $cacheKey = 'et_stream_minical_' . md5(wp_json_encode(array(ET_VERSION, $url)));
        if ($ttl > 0) {
            $cached = get_transient($cacheKey);
            if (is_array($cached) && isset($cached['body'], $cached['contentType'])) {
                $cached['base'] = $base;
                return $cached;
            }
        }

        $response = wp_remote_get($url, array(
            'timeout'            => self::getTimeout(),
            'reject_unsafe_urls' => true,
            'user-agent'         => 'evangtermine/' . ET_VERSION . ' Wordpress-Plugin'
        ));
        if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
            return new WP_Error('evangtermine_unavailable', 'The event calendar is currently unavailable.', array('status' => 502));
        }

        $contentType = (string) wp_remote_retrieve_header($response, 'content-type');
        if (0 !== stripos($contentType, $expectedType)) {
            // Eine Detailansicht muss HTML sein. Bei JSON ist die Angabe des Hosts nicht verlässlich, die Prüfung folgt am Inhalt.
            if ('text/html' === $expectedType) {
                return new WP_Error('evangtermine_bad_response', 'The event calendar sent an unexpected answer.', array('status' => 502));
            }
            $contentType = $expectedType;
        }

        $result = array(
            'body'        => (string) wp_remote_retrieve_body($response),
            'contentType' => $contentType
        );
        if ($ttl > 0 && '' !== $result['body']) {
            set_transient($cacheKey, $result, $ttl);
        }
        $result['base'] = $base;
        return $result;
    }

    /**
     * Lebensdauer des Caches in Sekunden (Filter 'evangtermine_cache_ttl', Standard 5 Minuten, 0 = kein Cache).
     *
     * @return int
     */
    private static function getCacheTtl()
    {
        return max(0, (int) apply_filters('evangtermine_cache_ttl', 5 * MINUTE_IN_SECONDS));
    }

    /**
     * Timeout für den Abruf in Sekunden (Filter 'evangtermine_http_timeout', begrenzt auf 1 bis 30).
     *
     * @return int
     */
    private static function getTimeout()
    {
        return min(30, max(1, (int) apply_filters('evangtermine_http_timeout', self::DEFAULT_TIMEOUT)));
    }
}
