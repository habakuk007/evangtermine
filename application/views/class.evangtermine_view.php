<?php
/**
 * View für den Shortcode et_veranstalter. Dem Konstruktor wird die Klasse für den <div>-Wrapper übergeben.
 *
 * @author Norbert Räbiger
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wraps the content of the shortcode in a div.
 */
class Evangtermine_View {

	/**
	 * Wrapper with placeholders for class and content.
	 *
	 * @var string
	 */
	private $wrapcontent = '<div class="###etwrapperclass###">###content###</div>';

	/**
	 * Der Konstruktor baut den Wrapper für die Ausgabe des $content auf.
	 * Der Parameter ist die CSS-Klasse für das umschließende <div>-Tag.
	 *
	 * @param string $etwrapperclass
	 * @param string $id Optionale ID des Wrappers (Ziel der Anker, siehe Evangtermine_Query::ANCHOR).
	 */
	public function __construct( $etwrapperclass = null, $id = '' ) {
		if ( '' !== $id ) {
			$this->wrapcontent = str_replace( '<div ', '<div id="' . esc_attr( $id ) . '" ', $this->wrapcontent );
		}
		if ( null !== $etwrapperclass && '' !== $etwrapperclass ) {
			$this->wrapcontent = str_replace( '###etwrapperclass###', $etwrapperclass, $this->wrapcontent );
		} else {
			$this->wrapcontent = str_replace( '###etwrapperclass###', 'et_evangtermine', $this->wrapcontent );
		}
	}

	/**
	 * Fügt den $content in den umschließenden <div>-Container ein.
	 *
	 * @param string $content
	 * @return string
	 */
	public function buildView( $content ) {
		$buildviewcontent = str_replace( '###content###', $content, $this->wrapcontent );

		return $buildviewcontent;
	}
}
