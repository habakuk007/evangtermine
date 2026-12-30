<?php
/**
 * Names of the organizers and deaneries in the settings (issue #341).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the name that belongs to an ID, so that a typing mistake is noticed. Only for the administration.
 *
 * The settings page only reads what is stored (known()) and never waits for the calendar; its script asks for the
 * missing names afterwards (load()).
 */
class Evangtermine_Names {

	const TYPE = 'names';

	// Highest number of IDs of a field that get a name: one request to the calendar for each organizer.
	const MAX = 20;

	// Pause in seconds before the calendar is asked for the same IDs again.
	const PAUSE = 300;

	/**
	 * Stored names of the IDs in a setting.
	 *
	 * @param string $dimension Setting: vid or region.
	 * @param string $value     Value of the setting, IDs separated with commas.
	 * @return array ID => name, an empty text if the calendar has nothing for the ID, null if that is not known yet.
	 */
	public static function known( $dimension, $value ) {
		$names = array();
		foreach ( self::ids( $dimension, $value ) as $id ) {
			$entry        = Evangtermine_Datacache::get_fresh( self::TYPE, self::cache_id( $dimension, $id ) );
			$names[ $id ] = null === $entry ? null : ( null === $entry['neg'] ? (string) $entry['data'] : '' );
		}
		return $names;
	}

	/**
	 * Asks the calendar for the names that are not stored. Without an answer no name is stored, and the next
	 * attempt waits for PAUSE seconds.
	 *
	 * @param string                      $dimension Setting: vid or region.
	 * @param string                      $value     Value of the setting.
	 * @param Evangtermine_Datalayer|null $layer     Data layer (tests).
	 * @return void
	 */
	public static function load( $dimension, $value, $layer = null ) {
		$missing = array_map( 'strval', array_keys( self::known( $dimension, $value ), null, true ) );
		if ( empty( $missing ) ) {
			return;
		}
		// Stored before the request: it also counts if the server stops a long request.
		$pause = self::cache_id( $dimension, 'pause ' . implode( ',', $missing ) );
		if ( null !== Evangtermine_Datacache::get_fresh( self::TYPE, $pause ) ) {
			return;
		}
		Evangtermine_Datacache::store( self::TYPE, $pause, 'pause', self::PAUSE, 0 );
		$layer = null === $layer ? new Evangtermine_Datalayer() : $layer;
		$found = 'region' === $dimension ? self::deaneries( $layer, $missing ) : self::organisers( $layer, $missing );
		foreach ( $found as $id => $name ) {
			$cache_id = self::cache_id( $dimension, (string) $id );
			if ( '' === $name ) {
				Evangtermine_Datacache::store_negative( self::TYPE, $cache_id );
			} else {
				Evangtermine_Datacache::store( self::TYPE, $cache_id, $name, Evangtermine_Datacache::TTL_LOOKUP, 0 );
			}
		}
	}

	/**
	 * Names of organizers, from one own event each: the calendar has no list of them.
	 *
	 * @param Evangtermine_Datalayer $layer Data layer.
	 * @param string[]               $ids   Organizer IDs.
	 * @return array ID => name or an empty text; IDs without an answer or with an event without a name are missing.
	 */
	private static function organisers( $layer, array $ids ) {
		$results = $layer->get_lists( array_map( array( 'Evangtermine_Scope', 'organiser_params' ), $ids ), array( 'ttl' => Evangtermine_Datacache::TTL_NEGATIVE ) );
		$names   = array();
		foreach ( $ids as $index => $id ) {
			if ( Evangtermine_Datalayer::STATUS_OK !== $results[ $index ]['status'] ) {
				continue;
			}
			$organiser = isset( $results[ $index ]['data'][0]['organiser'] ) ? $results[ $index ]['data'][0]['organiser'] : array();
			$own       = isset( $organiser['id'], $organiser['name'] ) && $id === (string) $organiser['id'];
			$name      = $own ? trim( $organiser['name'] ) : '';
			if ( ! $own || '' !== $name ) {
				$names[ $id ] = $name;
			}
		}
		return $names;
	}

	/**
	 * Names of deaneries, from the list of the calendar.
	 *
	 * @param Evangtermine_Datalayer $layer Data layer.
	 * @param string[]               $ids   Deanery IDs.
	 * @return array ID => name or an empty text; empty without an answer.
	 */
	private static function deaneries( $layer, array $ids ) {
		$result = $layer->get_lookup( 'subregions' );
		if ( Evangtermine_Datalayer::STATUS_OK !== $result['status'] || empty( $result['data'] ) ) {
			return array();
		}
		$list  = array_column( $result['data'], 'name', 'id' );
		$names = array();
		foreach ( $ids as $id ) {
			$names[ $id ] = isset( $list[ $id ] ) ? trim( $list[ $id ] ) : '';
		}
		return $names;
	}

	/**
	 * Valid IDs of a setting, without the word `all`.
	 *
	 * @param string $dimension Setting: vid or region.
	 * @param string $value     Value of the setting.
	 * @return string[]
	 */
	private static function ids( $dimension, $value ) {
		$ids = array();
		foreach ( array_map( 'trim', explode( ',', (string) $value ) ) as $id ) {
			if ( 'all' !== $id && Evangtermine_Scope::is_valid_entry( $dimension, $id ) ) {
				$ids[] = $id;
			}
		}
		return array_slice( array_values( array_unique( $ids ) ), 0, self::MAX );
	}

	/**
	 * Identifier of a name in the cache: another host has other IDs.
	 *
	 * @param string $dimension Setting.
	 * @param string $id        ID.
	 * @return string
	 */
	private static function cache_id( $dimension, $id ) {
		return strtolower( (string) get_option( 'ethost' ) ) . '|' . $dimension . '|' . $id;
	}
}
