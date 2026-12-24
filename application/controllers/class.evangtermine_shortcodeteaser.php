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

		// Optionen und Parameter zusammenführen.
		$etstream->setEtParameters( $attr );

		// Ausgabemodus: Das Attribut mode überschreibt die Einstellung. Im JSON-Modus rendert das Plugin die Liste selbst (#116).
		if ( Evangtermine_Mode::is_json( Evangtermine_Mode::override_from( $attr ) ) ) {
			$view = new Evangtermine_View( 'et_teaser' );
			return $view->buildView(
				Evangtermine_Listview::render(
					Evangtermine_Listview::KIND_TEASER,
					$etstream,
					array(
						'display' => Evangtermine_Listview::display_options( $attr ),
						'compact' => Evangtermine_Listview::is_compact( $attr ),
					)
				)
			);
		}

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
