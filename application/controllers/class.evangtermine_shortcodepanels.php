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

		// Optionen und Parameter zusammenführen.
		$etstream->setEtParameters( $attr );

		// Ausgabemodus: Das Attribut mode überschreibt die Einstellung. Im JSON-Modus rendert das Plugin die Kacheln selbst,
		// ohne Skripte des Kalenders (#120).
		if ( Evangtermine_Mode::is_json( Evangtermine_Mode::override_from( $attr ) ) ) {
			// Page of the tiles: `et_page` is the target of the button "Load more" without JavaScript (#206).
			$request = Evangtermine_Filters::read_request( array() );
			$view    = new Evangtermine_View( 'et_panel' );
			return $view->buildView( Evangtermine_Listview::render( Evangtermine_Listview::KIND_PANELS, $etstream, array( 'page' => $request['page'] ) ) );
		}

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
