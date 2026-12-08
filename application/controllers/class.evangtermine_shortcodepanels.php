<?php
/**
 * Shortcode et_panels.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode et_panels: events as panels.
 */
class Evangtermine_ShortcodePanels {

	/**
	 * Verarbeitet die Attribute aus dem Shortcode et_panel und gibt die Daten aus den Evangelischen Terminen aus.
	 *
	 * @param array  $attr
	 * @param string $content
	 * @return string
	 */
	public static function etPanels( $attr, $content = null ) {

		$etstream = new Evangtermine_Query();

		// Ausgabemodus: Das Attribut mode überschreibt die Einstellung. In 3.7.0 gibt es noch keine JSON-Vorlagen (#116, #117, #120):
		// Der JSON-Modus liefert vorerst dieselbe Ausgabe wie der Kompatibilitätsmodus. Hier wird später die JSON-Ausgabe eingehängt.
		$jsonMode = Evangtermine_Mode::is_json( Evangtermine_Mode::override_from( $attr ) );

		// Optionen und Parameter zusammenführen.
		$etstream->setEtParameters( $attr );

		// Querystring erstellen.
		$querystring = $etstream->getQuerystring();

		// Daten von den Evangelischen Terminen abrufen.
		$etstream->setFilename( ET_PANEL_MODUL );
		$content = $etstream->retrieveStream( $querystring );

		// View für die Ausgabe aufrufen.
		$view    = new Evangtermine_View( 'et_panel' );
		$content = $view->buildView( $content );

		return $content;
	}
}
