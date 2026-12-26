<?php
/**
 * Shortcode et_minical.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode et_minical: month calendar with the events of the month.
 */
class Evangtermine_ShortcodeMinical {


	/**
	 * Registriert die Skripte und Stylesheets des Mini-Kalenders (Hook wp_enqueue_scripts).
	 * jQuery, jQuery UI und moment kommen aus WordPress; mitgeliefert werden nur das Stylesheet von jQuery UI
	 * (WordPress liefert für das Frontend keines aus) und das eigene Skript. Das Popup ist das der Listen (et_popup.js, #255).
	 * Enthält der aufgerufene Beitrag den Shortcode, werden die Stylesheets gleich im Kopf der Seite eingebunden.
	 */
	public static function registerAssets() {
		$baseUrl = plugins_url( 'assets/', ET_BASE_PATH . '/evangtermine.php' );

		wp_register_style( 'evangtermine-jquery-ui', $baseUrl . 'ui/1.12.1/themes/base/jquery-ui.css', array(), '1.12.1' );
		wp_register_style( 'evangtermine-minical', $baseUrl . 'styles/et_minical.css', array( 'evangtermine-jquery-ui' ), ET_VERSION );

		wp_register_script(
			'evangtermine-minical',
			$baseUrl . 'scripts/et_minical.js',
			array( 'jquery', 'jquery-ui-datepicker', 'moment' ),
			ET_VERSION,
			true
		);

		$post = get_post();
		if ( is_singular() && $post instanceof WP_Post && has_shortcode( (string) $post->post_content, 'et_minical' ) ) {
			wp_enqueue_style( 'evangtermine-minical' );
		}
	}

	/**
	 * Verarbeitet die Attribute aus dem Shortcode et_minical und gibt den Mini-Kalender der Evangelischen Termine aus.
	 *
	 * @param array  $attr
	 * @param string $content
	 * @return string
	 */
	public static function etMinical( $attr, $content = null ) {
		$etstream = new Evangtermine_Query();

		// Ausgabemodus: Das Attribut mode überschreibt die Einstellung. In 3.7.0 gibt es noch keine JSON-Vorlagen (#116, #117, #120):
		// Der JSON-Modus liefert vorerst dieselbe Ausgabe wie der Kompatibilitätsmodus. Hier wird später die JSON-Ausgabe eingehängt.
		// Dann: Evangtermine_Mode::is_json( Evangtermine_Mode::override_from( $attr ) ).

		// Optionen und Parameter zusammenführen.
		$etstream->setEtParameters( $attr );

		if ( ! wp_script_is( 'evangtermine-minical', 'registered' ) ) {
			self::registerAssets();
		}

		// Stylesheets und Skripte einbinden. Wird der Shortcode außerhalb des Beitragsinhalts verwendet (z.B. in einem Widget),
		// gibt WordPress die Stylesheets im Fuß der Seite aus.
		wp_enqueue_style( 'evangtermine-minical' );
		wp_enqueue_script( 'evangtermine-minical' );
		$urls     = Evangtermine_MinicalProxy::getUrls();
		$settings = new Evangtermine_Query(); // Der Proxy fragt immer den Host aus den Einstellungen ab.
		Evangtermine_Listview::maybe_enqueue_popup( $urls['detailUrl'] );

		// Parameter und Adressen des Proxys (REST-Routen der eigenen Website) an das Skript übergeben (nur einmal je Seite).
		if ( ! wp_script_is( 'evangtermine-minical', 'done' ) && ! wp_scripts()->get_data( 'evangtermine-minical', 'before' ) ) {
			// Nur die Parameter, die der Proxy weitergibt, bereinigt; die Signatur deckt genau diese Werte ab (Issue #147).
			$parameters = Evangtermine_MinicalProxy::cleanFilterParameters( self::calendarParameters( $etstream->getEtParameters() ) );
			$data       = array_merge(
				array(
					'parameters'  => $parameters,
					'sig'         => Evangtermine_MinicalProxy::signParameters( $parameters ),
					// Monate, die der Proxy beantwortet (vor und nach dem aktuellen Monat).
					'monthsBack'  => Evangtermine_MinicalProxy::MONTH_WINDOW_PAST,
					'monthsAhead' => Evangtermine_MinicalProxy::MONTH_WINDOW_FUTURE,
					// Kalender-Host für die Links der Termine (neues Fenster, ohne Popup).
					'remote'      => $settings->getRemoteBaseUrl(),
					'texts'       => self::getTexts(),
				),
				$urls
			);
			wp_add_inline_script(
				'evangtermine-minical',
				'var etMinicalData = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
				'before'
			);
		}

		// Hier erscheint der Minikalender:.
		$content .= '<div class="et_minical"><div id="et_minicalendar"></div></div>';

		return $content;
	}

	/**
	 * Parameter, die für den Kalender anders sind als für die Listen (#256): vergangene Termine erscheinen, außer mit past="no",
	 * und die Seitenlänge der Listen gilt nicht, sonst blieben Tage am Ende des Monats leer. Ein itemsperpage im Shortcode kann
	 * die Höchstzahl nur erhöhen.
	 *
	 * @param array $params Zusammengeführte Parameter.
	 * @return array
	 */
	public static function calendarParameters( array $params ) {
		$past           = isset( $params['past'] ) && is_scalar( $params['past'] ) ? strtolower( trim( (string) $params['past'] ) ) : '';
		$params['past'] = in_array( $past, array( 'no', '0', '1', 'false' ), true ) ? 'no' : 'yes';
		$number         = isset( $params['itemsPerPage'] ) && is_scalar( $params['itemsPerPage'] ) ? (int) $params['itemsPerPage'] : 0;

		$params['itemsPerPage'] = (string) max( Evangtermine_MinicalProxy::MAX_EVENTS, $number );
		return $params;
	}

	/**
	 * Texte des Skripts.
	 *
	 * @return array
	 */
	private static function getTexts() {
		return array(
			/* translators: 1: first day, 2: last day of an event, for example "1.12." and "24.12." */
			'range'     => __( '%1$s to %2$s', 'evangtermine' ),
			'allDay'    => __( 'All day', 'evangtermine' ),
			'oneEvent'  => __( '1 event', 'evangtermine' ),
			/* translators: %s: number of events of a day */
			'events'    => __( '%s events', 'evangtermine' ),
			'pastDay'   => __( 'already over', 'evangtermine' ),
			'newWindow' => __( '(opens in a new window)', 'evangtermine' ),
			'over'      => __( 'This event has already taken place.', 'evangtermine' ),
			'failed'    => __( 'The events could not be loaded.', 'evangtermine' ),
			'close'     => __( 'Close', 'evangtermine' ),
			'prev'      => __( 'Previous month', 'evangtermine' ),
			'next'      => __( 'Next month', 'evangtermine' ),
		);
	}
}
