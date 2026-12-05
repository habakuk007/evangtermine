<?php
/**
 * Debugging helper (active only if ET_DEBUG is true).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Debugging helper, active only if ET_DEBUG is true.
 */
class Evangtermine_Debugging {

	/**
	 * Writes a value to the browser console.
	 *
	 * @param string $description Label of the value.
	 * @param mixed  $data        Value.
	 */
	public static function consoleLog( $description, $data ) {
		if ( ET_DEBUG ) {
			$output = '';

			if ( is_array( $data ) ) {
				foreach ( $data as $key => $value ) {
					$output .= $key . ' => ' . ( is_scalar( $value ) ? $value : wp_json_encode( $value ) ) . "\n";
				}
			} else {
				$output = is_scalar( $data ) ? (string) $data : wp_json_encode( $data );
			}

			// Nur Debug-Ausgabe: als JSON-String ausgeben, damit Werte aus dem Request das Script nicht verlassen können.
			echo '<script>console.log(' . wp_json_encode( $description . ': ' . $output, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ');</script>' . PHP_EOL;
		}
	}
}
