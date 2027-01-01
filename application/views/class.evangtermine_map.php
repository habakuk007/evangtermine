<?php
/**
 * Map of the place that loads after a click (issue #128).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Placeholder, settings and script of the map on the event page and in the popup.
 *
 * The placeholder says what happens; nothing is requested from the tile server before the click (D70, D76). The script
 * assets/scripts/et_map.js loads the bundled Leaflet and the tiles after the click. Without the script the stylesheet hides
 * the placeholder. The click is not remembered.
 */
class Evangtermine_Map {

	/**
	 * Option: map of the place, '1' (default) or '0'.
	 */
	const OPTION = 'evangtermine_map';

	/**
	 * Folder of the bundled Leaflet in assets/. The version is part of the name, so browsers never mix two versions.
	 */
	const LIBRARY = 'leaflet-1.9.4';

	/**
	 * Tiles of OpenStreetMap. The usage policy asks for exactly this address: https://operations.osmfoundation.org/policies/tiles/
	 */
	const TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

	/**
	 * Name of the service in the text of the placeholder and in the suggested privacy text.
	 */
	const PROVIDER = 'OpenStreetMap';

	/**
	 * Highest zoom level of the tiles of OpenStreetMap.
	 */
	const MAX_ZOOM = 19;

	/**
	 * Whether the map is switched on (default).
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return '0' !== (string) get_option( self::OPTION, '1' );
	}

	/**
	 * Where the tiles come from.
	 *
	 * @return array array( 'url' => string, 'host' => string, 'provider' => string, 'attribution' => string (HTML, not filtered), 'max_zoom' => int ), empty if a filter returns no valid address.
	 */
	public static function tiles() {
		$default = array(
			'url'         => self::TILE_URL,
			'provider'    => self::PROVIDER,
			'attribution' => '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
			'max_zoom'    => self::MAX_ZOOM,
		);
		/**
		 * Filters the tile server of the map.
		 *
		 * @param array $tiles `url`: https address with {z}, {x} and {y}; `provider`: name in the text of the placeholder, which tells visitors
		 *                     who gets their IP address; `attribution`: HTML shown on the map (links only); `max_zoom`: highest zoom
		 *                     level of the server.
		 */
		$tiles = apply_filters( 'evangtermine_map_tiles', $default );
		$tiles = is_array( $tiles ) ? array_merge( $default, $tiles ) : array();
		$url   = isset( $tiles['url'] ) && is_string( $tiles['url'] ) ? $tiles['url'] : '';
		// No fallback to OpenStreetMap: a site that chose another server does not want requests to go there.
		if ( ! preg_match( '#^https://([^/?\#]+)/#i', $url, $match ) || false === strpos( $url, '{z}' ) || false === strpos( $url, '{x}' ) || false === strpos( $url, '{y}' ) ) {
			return array();
		}
		$host     = str_replace( '{s}.', '', $match[1] );
		$provider = is_string( $tiles['provider'] ) ? trim( $tiles['provider'] ) : '';
		if ( '' === $provider || ( self::PROVIDER === $provider && self::TILE_URL !== $url ) ) {
			// Only the address was changed: the text must not name OpenStreetMap.
			$provider = $host;
		}
		return array(
			'url'         => $url,
			'host'        => $host,
			'provider'    => $provider,
			'attribution' => is_string( $tiles['attribution'] ) ? $tiles['attribution'] : '',
			'max_zoom'    => is_numeric( $tiles['max_zoom'] ) && (int) $tiles['max_zoom'] > 0 ? (int) $tiles['max_zoom'] : self::MAX_ZOOM,
		);
	}

	/**
	 * Placeholder of the map.
	 *
	 * @param array  $place Place array of the model.
	 * @param string $id    ID of the event.
	 * @return string Empty without valid coordinates, on AMP pages (no JavaScript) and if the map is switched off.
	 */
	public static function placeholder( array $place, $id ) {
		$point = Evangtermine_Eventdetail::coordinates( $place );
		// A single zero is a missing value as well: no place of the calendar is on the equator or the prime meridian.
		if ( ! $point || 0.0 === (float) $point[0] || 0.0 === (float) $point[1] || ! self::is_enabled() || Evangtermine_Query::isAmpRequest() ) {
			return '';
		}
		$tiles = self::tiles();
		if ( ! $tiles ) {
			return '';
		}
		$name  = isset( $place['name'] ) && is_scalar( $place['name'] ) ? trim( (string) $place['name'] ) : '';
		$label = __( 'Map', 'evangtermine' );
		if ( '' !== $name ) {
			/* translators: %s: name of the place */
			$label = sprintf( __( 'Map: %s', 'evangtermine' ), $name );
		}
		$note = 'et_map_note_' . preg_replace( '/[^0-9]/', '', (string) $id );
		return '<div class="et_map" data-et-map="' . esc_attr( implode( ',', $point ) ) . '" data-et-map-label="' . esc_attr( $label ) . '"><div class="et_map_ask">'
			/* translators: %1$s: name of the service that delivers the map, for example OpenStreetMap */
			. '<p class="et_map_note" id="' . esc_attr( $note ) . '">' . esc_html( sprintf( __( 'When you click the button, the map is loaded from %1$s. %1$s then receives your IP address.', 'evangtermine' ), $tiles['provider'] ) ) . '</p>'
			. '<button type="button" class="et_map_button" aria-describedby="' . esc_attr( $note ) . '">' . esc_html__( 'Show map', 'evangtermine' ) . '</button></div>'
			// Never hidden: screen readers only announce changes in an element that is already there.
			. '<p class="et_map_status" role="status"></p></div>';
	}

	/**
	 * Script of the placeholder, once per page. Pages with lists need it too: the popup gets only the HTML of the event.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( ! self::is_enabled() || Evangtermine_Query::isAmpRequest() || wp_script_is( 'evangtermine-map', 'enqueued' ) ) {
			return;
		}
		$tiles = self::tiles();
		if ( ! $tiles ) {
			return;
		}
		$base = plugins_url( 'assets/', ET_BASE_PATH . '/evangtermine.php' );
		wp_enqueue_script( 'evangtermine-map', $base . 'scripts/et_map.js', array(), ET_ASSET_VERSION, true );
		$data = array(
			// The script takes all addresses from here, never from the markup.
			'library'     => $base . self::LIBRARY . '/',
			'tiles'       => $tiles['url'],
			'maxZoom'     => $tiles['max_zoom'],
			'attribution' => wp_kses( $tiles['attribution'], array( 'a' => array( 'href' => true ) ) ),
			'loading'     => __( 'Loading …', 'evangtermine' ),
			'failed'      => __( 'The map could not be loaded.', 'evangtermine' ),
			'zoomIn'      => __( 'Zoom in', 'evangtermine' ),
			'zoomOut'     => __( 'Zoom out', 'evangtermine' ),
		);
		// Not wp_localize_script(): it decodes entities, so text in the attribution could become markup after wp_kses().
		wp_add_inline_script(
			'evangtermine-map',
			'var etMapL10n = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}
}
