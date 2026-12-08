<?php
/**
 * Shortcode et_teaser.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode et_teaser: teaser list of the upcoming events.
 */
class Evangtermine_ShortcodeTeaser {

	/**
	 * Verarbeitet die Attribute aus dem Shortcode et_teaser und gibt die Daten aus den Evangelischen Terminen aus.
	 *
	 * @param array  $attr
	 * @param string $content
	 * @return string
	 */
	public static function etTeaser( $attr, $content = null ) {

		$etstream = new Evangtermine_Query( ET_TEMPLATE_TEASER_SHORTCODE );
		$etstream->setNoDetail( true ); // Detailansicht für dieses Modul unterdrücken.
		if ( '' !== (string) get_option( 'css' ) ) {
			$etstream->setLoadCSS( false );
		}

		// Ausgabemodus: Das Attribut mode überschreibt die Einstellung. In 3.7.0 gibt es noch keine JSON-Vorlagen (#116, #117, #120):
		// Der JSON-Modus liefert vorerst dieselbe Ausgabe wie der Kompatibilitätsmodus. Hier wird später die JSON-Ausgabe eingehängt.
		$jsonMode = Evangtermine_Mode::is_json( Evangtermine_Mode::override_from( $attr ) );

		// Optionen und Parameter zusammenführen.
		$etstream->setEtParameters( $attr );

		// Querystring erstellen.
		$querystring = $etstream->getQuerystring();

		// Daten von den Evangelischen Terminen abrufen.
		$content = $etstream->retrieveStream( $querystring );

		// View für die Ausgabe aufrufen.
		$view    = new Evangtermine_View( 'et_teaser' );
		$content = $view->buildView( $content );

		return $content;
	}
}
