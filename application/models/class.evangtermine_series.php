<?php
/**
 * Further dates of the same event (issue #312).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the coming dates of a series: all of them share `_event_ID`, `ID` is the single date.
 *
 * The calendar has no query for a series, and a search for the title takes many seconds. So the plugin reads the coming
 * dates of the organizer who entered the event, once for all of their events, and picks those of the series.
 */
class Evangtermine_Series {

	const NEGATIVE = 'series';
	const LIMIT    = 5;
	// Of the organizer, not of the series. 300 dates took the calendar about 1.2 seconds (measured 2026-12-27).
	const DATES = 300;

	/**
	 * The next dates of the series without the event itself and without past ones.
	 *
	 * @param array                       $event Normalised event that belongs to the scope of the site; the other dates have the same master data, so they do too.
	 * @param Evangtermine_Datalayer|null $layer Data layer (tests).
	 * @param int|null                    $now   Time stamp (tests).
	 * @return array[] Dates see Evangtermine_Datalayer::get_dates(), in order. Empty if there are none or they are not known.
	 */
	public static function dates( array $event, $layer = null, $now = null ) {
		$series = isset( $event['event_id'] ) ? (string) $event['event_id'] : '';
		$owner  = isset( $event['organiser']['id'] ) ? (string) $event['organiser']['id'] : '';
		if ( ! preg_match( '/^[1-9][0-9]*$/D', $series ) || ! preg_match( '/^[1-9][0-9]*$/D', $owner ) ) {
			return array();
		}
		// Not available a moment ago: an optional part is not worth waiting for on every page view.
		$failed = Evangtermine_Datacache::get_fresh( self::NEGATIVE, $owner );
		if ( null !== $failed && null !== $failed['neg'] ) {
			return array();
		}
		$layer = null === $layer ? new Evangtermine_Datalayer() : $layer;
		$list  = $layer->get_dates(
			array(
				'vid'          => $owner,
				'own'          => 'own',
				'dest'         => 'all',
				'highlight'    => 'all',
				'itemsPerPage' => self::DATES,
			),
			// The event has passed the scope check: this request must not use up the limit of the visitors' searches.
			array(
				'limit_cold'  => true,
				'known_event' => true,
			)
		);
		if ( Evangtermine_Datalayer::STATUS_OK !== $list['status'] ) {
			// Not for the limit of requests, which is over in a minute.
			if ( Evangtermine_Datalayer::STATUS_ERROR === $list['status'] ) {
				Evangtermine_Datacache::store_negative( self::NEGATIVE, $owner );
			}
			return array();
		}
		$now   = null === $now ? time() : (int) $now;
		$dates = array();
		foreach ( (array) $list['data'] as $date ) {
			$start = strtotime( $date['start_rfc'] );
			if ( $date['event_id'] === $series && (string) $event['id'] !== $date['id'] && 'ok' === $date['status'] && false !== $start && $start > $now ) {
				$dates[ $start . '-' . $date['id'] ] = $date;
			}
		}
		ksort( $dates, SORT_NATURAL );
		return array_slice( array_values( $dates ), 0, self::LIMIT );
	}
}
