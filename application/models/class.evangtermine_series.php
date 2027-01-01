<?php
/**
 * Event series: which dates belong together (issues #312 and #321).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the dates of a series. All dates of an event share `_event_ID`, `ID` is the single date. A date that gets another
 * place or is cancelled also gets another `_event_ID`, so dates of the same organizer with the same title join (D75).
 *
 * The calendar has no query for a series, and a search for the title takes many seconds. So the plugin reads the dates of the
 * organizer who entered the event, once for all of their events, with the scope of the site: what it finds belongs to the site.
 *
 * A series is an array: `owner` (organizer ID), `event_id` (the `_event_ID` that names it), `title`, `internal` (it only has
 * internal dates), `event_ids` (all of them), `coming` and `past` (dates see Evangtermine_Datalayer::date_fields(), in order).
 */
class Evangtermine_Series {

	/**
	 * Option: pages of the series, '1' (default) or '0'.
	 */
	const OPTION = 'evangtermine_series';

	const NEGATIVE = 'series';

	/**
	 * Number of further dates on the page of an event.
	 */
	const LIMIT = 5;

	/**
	 * Organizer IDs and `_event_ID`s as the calendar writes them.
	 */
	const ID_PATTERN = '/^[1-9][0-9]{0,11}$/D';

	/**
	 * Whether the series have pages (default).
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return '0' !== (string) get_option( self::OPTION, '1' );
	}

	/**
	 * Further dates and series of an event, for its page and the popup.
	 *
	 * The further dates are those of the series, or of the same `_event_ID` if there is no series. Both parts are optional: if the
	 * calendar does not answer, they are missing, and the next page views do not wait again.
	 *
	 * @param array                       $event Normalised event that belongs to the scope of the site.
	 * @param Evangtermine_Datalayer|null $layer Data layer (tests).
	 * @param int|null                    $now   Time stamp (tests).
	 * @return array array( 'dates' => the next dates without the event itself, 'series' => series with a page or null ).
	 */
	public static function of_event( array $event, $layer = null, $now = null ) {
		$result = array(
			'dates'  => array(),
			'series' => null,
		);
		$own    = Evangtermine_Datalayer::date_fields( $event );
		if ( empty( $own['event_id'] ) || ! self::is_id( $own['event_id'] ) || ! self::is_id( $own['owner'] ) || self::is_resting( $own['owner'] ) ) {
			return $result;
		}
		$now    = null === $now ? time() : (int) $now;
		$pages  = self::is_enabled() && ! self::is_resting( 'past|' . $own['owner'] );
		$loaded = self::load(
			$own['owner'],
			$pages,
			$layer,
			$now,
			// The event has passed the scope check: this must not use up the limit of the visitors' searches.
			array(
				'known_event' => true,
				'timeout'     => Evangtermine_Datalayer::TIMEOUT_DAY,
				'budget'      => Evangtermine_Datalayer::TIMEOUT_DAY,
			)
		);
		foreach ( array(
			'coming' => $own['owner'],
			'past'   => 'past|' . $own['owner'],
		) as $range => $name ) {
			// Not for the limit of requests, which is over in a minute, and not if only the time was over: the rest follows with the next page view.
			if ( Evangtermine_Datalayer::STATUS_ERROR === $loaded[ $range ]['status'] && ! $loaded[ $range ]['slow'] ) {
				Evangtermine_Datacache::store_negative( self::NEGATIVE, $name );
			}
		}
		if ( Evangtermine_Datalayer::STATUS_OK !== $loaded['coming']['status'] ) {
			return $result;
		}
		$pages = $pages && Evangtermine_Datalayer::STATUS_OK === $loaded['past']['status'];
		$dates = array_merge( $loaded['coming']['dates'], $loaded['past']['dates'] );
		$group = self::group_of( self::groups( $dates ), $own );
		// Without the past dates the event itself can be the second date of its `_event_ID`.
		$series = null === $group ? null : self::from_group( $pages ? $group : $group + array( $own['id'] => $own ), $now );
		// Both are in order.
		foreach ( null === $series ? self::sort( (array) $group ) : $series['coming'] as $date ) {
			if ( count( $result['dates'] ) >= self::LIMIT ) {
				break;
			}
			if ( $own['id'] !== $date['id'] && strtotime( $date['start_rfc'] ) > $now && ( null !== $series || $own['event_id'] === $date['event_id'] ) ) {
				$result['dates'][] = $date;
			}
		}
		$result['series'] = $pages ? $series : null;
		return $result;
	}

	/**
	 * The series for an address. Both numbers are request data: they only choose among the dates in the scope.
	 *
	 * @param string                      $owner Organizer ID.
	 * @param string                      $id    An `_event_ID`.
	 * @param Evangtermine_Datalayer|null $layer Data layer (tests).
	 * @param int|null                    $now   Time stamp (tests).
	 * @param bool                        $again Look for the series of another organizer if the one of the address does not have this `_event_ID`.
	 * @return array array( 'status' => 200 (`series`), 301 (`date`: the only date that is left), 404, 429 or 503, 'series' => array|null, 'date' => array|null ).
	 */
	public static function find( $owner, $id, $layer = null, $now = null, $again = true ) {
		$owner = (string) $owner;
		$id    = (string) $id;
		if ( ! self::is_id( $owner ) || ! self::is_id( $id ) || Evangtermine_Scope::from_options()->is_empty() ) {
			return self::found( 404 );
		}
		$now    = null === $now ? time() : (int) $now;
		$layer  = null === $layer ? new Evangtermine_Datalayer() : $layer;
		$known  = Evangtermine_Sitemap::is_known_series( $owner, $id );
		$loaded = self::load(
			$owner,
			true,
			$layer,
			$now,
			array(
				'known_event'   => $known,
				// Made-up organizer IDs must not fill the database: their stale copies are short.
				'visitor_input' => ! $known,
			)
		);
		foreach ( array( 'coming', 'past' ) as $range ) {
			// Never with a part of the dates: another `_event_ID` could name the series then, and the redirect would be wrong.
			if ( Evangtermine_Datalayer::STATUS_OK !== $loaded[ $range ]['status'] ) {
				return self::found( Evangtermine_Datalayer::STATUS_RATE_LIMITED === $loaded[ $range ]['status'] ? 429 : 503 );
			}
		}
		$dates  = array_merge( $loaded['coming']['dates'], $loaded['past']['dates'] );
		$groups = self::groups( $dates );
		$group  = null;
		$date   = null;
		foreach ( $groups as $candidate ) {
			foreach ( $candidate as $entry ) {
				if ( $entry['event_id'] !== $id ) {
					continue;
				}
				if ( $entry['owner'] === $owner ) {
					$group = $candidate;
					$date  = $entry;
					break 2;
				}
				$date = $entry;
			}
		}
		if ( null === $group ) {
			// Another organizer entered it: the caller redirects, because the address of the series has the other ID.
			return null !== $date && $again ? self::find( $date['owner'], $id, $layer, $now, false ) : self::found( 404 );
		}
		$series = self::from_group( $group, $now );
		if ( null !== $series ) {
			return self::found( 200, $series );
		}
		// No `_event_ID` of the group has two dates, so this is the only one of this `_event_ID`.
		return self::found( 301, null, $date );
	}

	/**
	 * Result of find().
	 *
	 * @param int        $status Status.
	 * @param array|null $series Series.
	 * @param array|null $date   Date.
	 * @return array
	 */
	private static function found( $status, $series = null, $date = null ) {
		return array(
			'status' => $status,
			'series' => $series,
			'date'   => $date,
		);
	}

	/**
	 * Whether a value is an ID of the calendar.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function is_id( $value ) {
		return is_string( $value ) && 1 === preg_match( self::ID_PATTERN, $value );
	}

	/**
	 * Whether the calendar did not answer a moment ago: an optional part is not worth waiting for on every page view.
	 *
	 * @param string $name What was asked for.
	 * @return bool
	 */
	private static function is_resting( $name ) {
		$failed = Evangtermine_Datacache::get_fresh( self::NEGATIVE, $name );
		return null !== $failed && null !== $failed['neg'];
	}

	/**
	 * Reads the dates of an organizer from the cache or from the calendar: one request per alternative of the scope and range, all at
	 * the same time. Of an alternative with several organizers only the one asked for is read: a part of the scope, never more. If
	 * it is not among them, they can have taken over its events (`own=all`); then their dates are read and the others left out later.
	 *
	 * @param string                      $owner Organizer ID.
	 * @param bool                        $past  Also the dates of the last 12 months.
	 * @param Evangtermine_Datalayer|null $layer Data layer.
	 * @param int                         $now   Time stamp.
	 * @param array                       $opts  Options of Evangtermine_Datalayer::get_date_lists().
	 * @return array[] `coming` and `past`: array( 'status' => Evangtermine_Datalayer::STATUS_*, 'dates' => dates, 'slow' => bool ).
	 */
	private static function load( $owner, $past, $layer, $now, array $opts ) {
		$layer = null === $layer ? new Evangtermine_Datalayer() : $layer;
		$lists = array();
		foreach ( Evangtermine_Scope::from_options()->alternatives() as $index => $alternative ) {
			$params = array_merge(
				array( 'vid' => $owner ),
				$alternative,
				array(
					'own'       => 'all',
					'dest'      => 'all',
					'highlight' => 'all',
				)
			);

			if ( in_array( $owner, explode( ',', $params['vid'] ), true ) ) {
				$params['vid'] = $owner;
			}

			$lists[ 'coming' . $index ] = $params;
			if ( $past ) {
				$lists[ 'past' . $index ] = array_merge( $params, self::past_range( $now ) );
			}
		}
		$empty  = array(
			'status' => Evangtermine_Datalayer::STATUS_OK,
			'dates'  => array(),
			'slow'   => false,
		);
		$loaded = array(
			'coming' => $empty,
			'past'   => $empty,
		);
		foreach ( $layer->get_date_lists( $lists, $opts + array( 'limit_cold' => true ) ) as $key => $list ) {
			$range = 0 === strpos( $key, 'past' ) ? 'past' : 'coming';
			if ( Evangtermine_Datalayer::STATUS_OK === $list['status'] ) {
				$loaded[ $range ]['dates'] = array_merge( $loaded[ $range ]['dates'], $list['data'] );
			} elseif ( Evangtermine_Datalayer::STATUS_RATE_LIMITED !== $loaded[ $range ]['status'] ) {
				$loaded[ $range ]['status'] = $list['status'];
				$loaded[ $range ]['slow']   = ! empty( $list['slow'] );
			}
		}
		return $loaded;
	}

	/**
	 * Parameters for the dates of the last 12 months. With today: without `past` the calendar leaves out what is over.
	 *
	 * @param int $now Time stamp.
	 * @return array
	 */
	public static function past_range( $now ) {
		$today = ( new DateTimeImmutable( '@' . (int) $now ) )->setTimezone( new DateTimeZone( Evangtermine_Eventmodel::TIMEZONE ) );
		return array(
			'past'  => 2,
			'start' => $today->modify( '-12 months' )->format( 'Y-m-d' ),
			'end'   => $today->format( 'Y-m-d' ),
		);
	}

	/**
	 * Groups dates: same organizer and same title. All dates of an `_event_ID` have the same title, so they stay together.
	 *
	 * Internal dates have groups of their own unless search engines may index them (D49): they are neither listed nor counted with
	 * the public ones.
	 *
	 * @param array[] $dates Dates.
	 * @return array[] Lists of dates, keyed by the ID of the date.
	 */
	public static function groups( array $dates ) {
		$with_internal = Evangtermine_Seo::index_internal();
		$titles        = array();
		$groups        = array();
		foreach ( $dates as $date ) {
			if ( 'ok' !== $date['status'] || ! self::is_id( $date['event_id'] ) || ! self::is_id( $date['owner'] ) || '' === $date['start_date'] || false === strtotime( $date['start_rfc'] ) ) {
				continue;
			}
			$event = $date['owner'] . '|' . $date['event_id'];
			if ( ! isset( $titles[ $event ] ) ) {
				$title            = self::title_key( $date['title'] );
				$titles[ $event ] = $date['owner'] . '|' . ( $date['internal'] && ! $with_internal ? 'internal' : '' ) . '|' . ( '' === $title ? '#' . $date['event_id'] : $title );
			}
			$groups[ $titles[ $event ] ][ $date['id'] ] = $date;
		}
		return array_values( $groups );
	}

	/**
	 * The group that an event belongs to: by its `_event_ID`, else by its title. The event itself can be older than the dates.
	 *
	 * @param array[] $groups Groups, see groups().
	 * @param array   $event  Fields of the event, see Evangtermine_Datalayer::date_fields().
	 * @return array|null
	 */
	private static function group_of( array $groups, array $event ) {
		foreach ( $groups as $group ) {
			foreach ( $group as $date ) {
				if ( $date['event_id'] === $event['event_id'] && $date['owner'] === $event['owner'] ) {
					return $group;
				}
			}
		}
		$title = self::title_key( $event['title'] );
		$mixed = Evangtermine_Seo::index_internal();
		foreach ( '' === $title ? array() : $groups as $group ) {
			$date = reset( $group );
			if ( $date['owner'] === $event['owner'] && ( $mixed || (bool) $date['internal'] === (bool) $event['internal'] ) && self::title_key( $date['title'] ) === $title ) {
				return $group;
			}
		}
		return null;
	}

	/**
	 * Title for the comparison: without case, without "entfällt:" and "abgesagt:" in front, one space between the words.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	private static function title_key( $title ) {
		$title = trim( (string) preg_replace( '/\s+/u', ' ', (string) $title ) );
		$title = trim( (string) preg_replace( '/^(?:(?:entfällt|abgesagt) ?: ?)+/iu', '', $title ) );
		// WordPress works without the extension mbstring and has no replacement for this function.
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $title, 'UTF-8' ) : strtolower( $title );
	}

	/**
	 * Makes a series of a group.
	 *
	 * @param array[] $group Dates of a group.
	 * @param int     $now   Time stamp.
	 * @return array|null Null if no `_event_ID` has two dates: events that were only entered one by one are no series.
	 */
	public static function from_group( array $group, $now ) {
		$counts = array_count_values( array_column( $group, 'event_id' ) );
		if ( empty( $counts ) || max( $counts ) < 2 ) {
			return null;
		}
		// The most dates, then the smaller number.
		$name   = (string) min( array_keys( $counts, max( $counts ), true ) );
		$series = array(
			'owner'     => '',
			'event_id'  => $name,
			'title'     => '',
			'internal'  => true,
			'event_ids' => array_map( 'strval', array_keys( $counts ) ),
			'coming'    => array(),
			'past'      => array(),
		);
		foreach ( self::sort( $group ) as $date ) {
			$series['owner']    = $date['owner'];
			$series['internal'] = $series['internal'] && $date['internal'];
			if ( $date['event_id'] === $name ) {
				$series['title'] = (string) $date['title'];
			}
			$series[ Evangtermine_Sitemap::end_time( $date ) >= $now ? 'coming' : 'past' ][] = $date;
		}
		return $series;
	}

	/**
	 * The date whose image, description and contact stand on the page of the series: the next one with its `_event_ID`, else the last.
	 *
	 * @param array $series Series.
	 * @return array
	 */
	public static function main_date( array $series ) {
		foreach ( array_merge( $series['coming'], array_reverse( $series['past'] ) ) as $date ) {
			if ( $date['event_id'] === $series['event_id'] ) {
				return $date;
			}
		}
		return array();
	}

	/**
	 * Sorts dates by their start, then by their ID.
	 *
	 * @param array[] $dates Dates.
	 * @return array[]
	 */
	private static function sort( array $dates ) {
		$starts = array();
		$ids    = array();
		foreach ( $dates as $date ) {
			// Once for each date: in a comparison it would run many times.
			$starts[] = (int) strtotime( $date['start_rfc'] );
			$ids[]    = (int) $date['id'];
		}
		array_multisort( $starts, $ids, $dates );
		return $dates;
	}
}
