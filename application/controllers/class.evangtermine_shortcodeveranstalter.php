<?php
/**
 * Shortcode et_veranstalter.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode et_veranstalter: event list with filters and detail view.
 */
class Evangtermine_ShortcodeVeranstalter {

	/**
	 * Parameter, die als ganze Zahl behandelt werden.
	 *
	 * @var array
	 */
	private static $numericKeys = array( 'pageID', 'itemsPerPage', 'people' );

	/**
	 * Liefert den bereinigten Wert eines Request-Parameters (GET oder POST, nie Cookies) oder null, wenn er fehlt.
	 * Die Werte werden nicht escaped, sondern erst beim Aufbau der URL (urlencode) bzw. der Ausgabe.
	 *
	 * @param string $key Name des Parameters
	 * @return string|null
	 */
	public static function getRequestValue( $key ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing -- öffentliche Filter-Parameter, kein Formular mit Nonce
		$source = array_merge( $_GET, $_POST );
		// phpcs:enable
		if ( ! isset( $source[ $key ] ) || ! is_scalar( $source[ $key ] ) ) {
			return null;
		}
		$value = sanitize_text_field( wp_unslash( (string) $source[ $key ] ) );
		if ( in_array( $key, self::$numericKeys, true ) ) {
			$value = (string) absint( $value );
		}
		return $value;
	}

	/**
	 * Wurde die Detailansicht einer Veranstaltung angefordert (?etID=)?
	 *
	 * @return bool
	 */
	private static function hasDetailRequest() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- öffentlicher Parameter, kein Formular mit Nonce
		return isset( $_GET['etID'] ) && is_scalar( $_GET['etID'] ) && absint( $_GET['etID'] ) > 0;
	}

	/**
	 * Verarbeitet die Attribute aus dem Shortcode et_veranstalter und gibt die Daten aus den Evangelischen Terminen aus.
	 *
	 * @param array  $attr
	 * @param string $content
	 * @return string
	 */
	public static function etVeranstalter( $attr, $content = null ) {

		// @TODO Default-Werte festlegen und an Evangtermine_Query übermitteln
		$etstream = new Evangtermine_Query();
		if ( '' !== (string) get_option( 'css' ) ) {
			$etstream->setLoadCSS( false );
		}

		// Ausgabemodus: Das Attribut mode überschreibt die Einstellung. Im JSON-Modus rendert das Plugin die Liste selbst (#116);
		// die Detailansicht (?etID=) kommt in 3.7.0 weiter von den Evangelischen Terminen (wie in 3.x, siehe D29).
		$jsonMode = Evangtermine_Mode::is_json( Evangtermine_Mode::override_from( $attr ) ) && ! self::hasDetailRequest();

		// Optionen und Parameter zusammenführen.
		$etstream->setEtParameters( $attr );

		if ( $jsonMode ) {
			return self::renderJson( $etstream, is_array( $attr ) ? $attr : array() );
		}

		// Kompatibilitätsmodus (unverändert): Die Filterwerte stehen nur in der URL, es gibt keine PHP-Session: Die Links und
		// das Formular im HTML der Evangelischen Termine führen auf diese Seite zurück und enthalten die aktuellen Werte.
		// Wenn im Filter 'Zurücksetzen' geklickt wurde (reset=1), bleiben die Standardwerte aus dem Shortcode
		// bzw. von der Options-Page erhalten. Sonst werden die Werte aus dem Request übernommen.
		if ( '1' !== self::getRequestValue( 'reset' ) ) {
			foreach ( array( 'vid', 'region', 'aid', 'date', 'eventtype', 'highlight', 'people', 'itemsPerPage', 'pageID' ) as $key ) {
				$value = self::getRequestValue( $key );
				if ( null !== $value && '' !== $value ) {
					$etstream->setEtParameter( $key, $value );
				}
			}
		}

		// Suchbegriff: Das Suchformular sendet 'et_q', die Links (z.B. zur Seite 2) in den Evangelischen Terminen
		// enthalten 'q'. 'et_q' hat Vorrang. Bei reset=1 wird der Suchbegriff aus dem Request ignoriert, ein 'q'-Default
		// aus dem Shortcode bleibt erhalten.
		if ( '1' !== self::getRequestValue( 'reset' ) ) {
			$searchTerm = self::getRequestValue( 'et_q' );
			if ( null === $searchTerm ) {
				$searchTerm = self::getRequestValue( 'q' );
			}
			if ( null !== $searchTerm && '' !== $searchTerm ) {
				$etstream->setEtParameter( 'q', $searchTerm );
			}
		}

		// Eigenes Layout der Detailansicht in beiden Modi, außer die Website hat ihr eigenes Stylesheet (#254).
		if ( self::hasDetailRequest() && '' === (string) get_option( 'css' ) ) {
			wp_enqueue_style( 'evangtermine-detail', plugins_url( 'assets/styles/et_detail.css', ET_BASE_PATH . '/evangtermine.php' ), array(), ET_ASSET_VERSION );
		}

		// Querystring erstellen.
		$querystring = $etstream->getQuerystring();

		// Andere Request-Parameter werden bewusst nicht an die Evangelischen Termine weitergegeben (Allowlist): Gibt der
		// Kalenderserver einen Wert ungefiltert wieder, wäre das sonst reflektiertes XSS auf dieser Seite (Issue #41).
		// Weitere Parameter setzt der Seitenautor über Shortcode-Attribute.

		// Daten von den Evangelischen Terminen abrufen.
		$content = $etstream->retrieveStream( $querystring );

		// View für die Ausgabe aufrufen.
		$view    = new Evangtermine_View( 'et_veranstalter', Evangtermine_Query::ANCHOR );
		$content = $view->buildView( $content );

		return $content;
	}

	/**
	 * Liste im JSON-Modus (#117): Die Filter der Besucher kommen nur aus den `et_`-Parametern der Adresse, nur für die im
	 * Attribut `filters` freigegebenen Filter und nur geprüft (Evangtermine_Filters). Der Umfang (vid, region, kk, own, dest)
	 * und die Vorfilter kommen nie aus dem Request.
	 *
	 * @param Evangtermine_Query $etstream Query mit Optionen und Shortcode-Attributen.
	 * @param array              $attr     Shortcode-Attribute.
	 * @return string
	 */
	private static function renderJson( Evangtermine_Query $etstream, array $attr ) {
		$enabled = Evangtermine_Filters::enabled( isset( $attr['filters'] ) ? $attr['filters'] : null, $attr );
		$request = Evangtermine_Filters::read_request( $enabled );
		$scope   = Evangtermine_Filters::scope_params( Evangtermine_Listview::build_params( $etstream ), $enabled );
		// Der Veranstalter ist Teil des Umfangs: Der Besucher darf nur auf einen Veranstalter des Umfangs einschränken.
		if ( isset( $request['values']['et_organiser'] ) ) {
			// Nennt der Shortcode die Nummern selbst, braucht die Prüfung keine Abfrage.
			$names = empty( Evangtermine_Filters::organiser_ids( $scope ) ) ? Evangtermine_Listview::organisers( new Evangtermine_Datalayer(), $scope ) : array();
			if ( ! Evangtermine_Filters::organiser_in_scope( $request['values']['et_organiser'], $scope, $names ) ) {
				unset( $request['values']['et_organiser'] );
			}
		}
		// setEtParameters() und nicht setEtParameter(): Dieses verwirft Werte wie d=0 (ganzer Monat).
		$etstream->setEtParameters( Evangtermine_Filters::remote_params( $request['values'] ) );
		if ( $request['page'] > 1 ) {
			$etstream->setEtParameter( 'pageID', (string) $request['page'] );
		}

		$view    = new Evangtermine_View( 'et_veranstalter', Evangtermine_Query::ANCHOR );
		$content = Evangtermine_Listview::render(
			Evangtermine_Listview::KIND_VERANSTALTER,
			$etstream,
			array(
				'link_args'     => $request['values'],
				'visitor_input' => ! empty( $request['values'] ),
				'page'          => $request['page'],
				'filters'       => $enabled,
				'filter_values' => $request['values'],
				'scope'         => $scope,
				'display'       => Evangtermine_Listview::display_options( $attr ),
				'compact'       => Evangtermine_Listview::is_compact( $attr ),
			)
		);
		return $view->buildView( $content );
	}
}
