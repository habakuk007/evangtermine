<?php
/**
 * Normalised event model of the data layer (issue #108).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the raw `Veranstaltung` fields of the JSON interface into a small, stable array that the templates use.
 *
 * Output contract: the values are remote data and are only trimmed, not sanitised (like the remote HTML of 3.x, which
 * is returned unfiltered by design). The templates escape at the output point: plain text with `esc_html()`, URLs with
 * `esc_url()` (http/https only), the HTML of `detail`, `description` and `description_short` with `wp_kses()` and an
 * allowlist. Sanitising here would not reach entries that are already cached.
 */
class Evangtermine_Eventmodel {

	const TIMEZONE = 'Europe/Berlin';

	/**
	 * Normalises one event.
	 *
	 * @param array      $raw    The `Veranstaltung` object of the JSON interface.
	 * @param array|null $detail Labelled HTML blocks of `json?ID=` (label => html), null for list items.
	 * @return array|null Null if the data has no usable ID.
	 */
	public static function normalise( array $raw, $detail = null ) {
		$id = self::str( $raw, 'ID' );
		if ( ! preg_match( '/^[0-9]+$/', $id ) ) {
			return null;
		}

		$start_rfc = self::start_rfc( $raw );
		$end_rfc   = self::str( $raw, 'END_RFC' );
		$mode      = self::str( $raw, 'MODE' );

		$event = array(
			'id'                => $id,
			'event_id'          => self::str( $raw, '_event_ID' ),
			'title'             => self::str( $raw, '_event_TITLE' ),
			'subtitle'          => self::str( $raw, 'SUBTITLE' ),
			'status'            => self::str( $raw, '_event_STATUS' ),
			'highlight'         => self::str( $raw, '_event_HIGHLIGHT' ),
			'internal'          => 0 === stripos( self::str( $raw, '_event_DESTINATION' ), 'intern' ), // The calendar sends "intern" or "öffentlich" (checked 2026-12-26).
			'mode'              => 'jeweils' === $mode ? 'jeweils' : 'vonbis',
			'all_day'           => '' !== self::str( $raw, 'allDay' ) && '0' !== self::str( $raw, 'allDay' ),
			'start'             => self::str( $raw, 'START' ),
			'start_rfc'         => $start_rfc,
			'end_rfc'           => self::valid_rfc( $end_rfc ) ? $end_rfc : '',
			'start_date'        => self::berlin_date( self::str( $raw, 'START' ), $start_rfc ),
			'date_text'         => self::str( $raw, 'DATUM' ),
			'date_text_short'   => self::str( $raw, 'DATUM2' ),
			'end_time'          => array_key_exists( 'END_UHRZEIT', $raw ) ? self::str( $raw, 'END_UHRZEIT' ) : null, // "22.00" (H.MM, checked in live data 2026-12-21), "" = no end time; null = unknown (cached before 3.7.1).
			'description'       => self::str( $raw, '_event_LONG_DESCRIPTION' ),
			'description_short' => self::str( $raw, '_event_SHORT_DESCRIPTION' ),
			'link'              => self::str( $raw, '_event_LINK' ),
			'form'              => array( // Web form of the event, for example a registration (#308).
				'id'    => self::str( $raw, '_poll_ID' ),
				'label' => self::str( $raw, '_webform_LINKNAME' ),
			),
			'type'              => self::str( $raw, '_event_EVENTTYPE' ),
			'course_type'       => self::str( $raw, '_event_COURSETYPE' ),
			'people'            => self::str( $raw, '_event_PEOPLE' ),
			'modified'          => self::str( $raw, '_event_MODIFIED' ),
			'language'          => self::str( $raw, '_event_LANG' ),
			'access'            => self::str( $raw, '_event_ACCESS' ),
			'channels'          => self::split_list( self::str( $raw, 'CHANNELS' ) ),
			'tags'              => self::split_list( self::str( $raw, 'TAGS' ) ),
			'place'             => array(
				'id'     => self::str( $raw, '_place_ID' ),
				'name'   => self::str( $raw, '_place_NAME' ),
				'street' => self::str( $raw, '_place_STREET_NR' ),
				'zip'    => self::str( $raw, '_place_ZIP' ),
				'city'   => self::str( $raw, '_place_CITY' ),
				'lat'    => self::str( $raw, '_place_GLAT' ),
				'lng'    => self::str( $raw, '_place_GLONG' ),
				'info'   => self::str( $raw, '_place_INFO' ),
				'open'   => self::str( $raw, '_place_OPEN' ),
				'equip'  => self::str( $raw, '_place_EQUIPTEXT' ),
				'image'  => array(
					'url'       => self::str( $raw, '_place_IMAGE' ),
					'thumbnail' => self::str( $raw, '_place_THUMBNAIL' ),
					'copyright' => self::str( $raw, '_place_IMAGE_COPYRIGHTS' ),
					'license'   => self::str( $raw, '_place_IMAGE_LICENSE' ),
					'alt'       => self::str( $raw, '_place_IMAGE_ALT_DESCRIPTION' ),
					'caption'   => self::str( $raw, '_place_CAPTION' ),
				),
			),
			'person'            => array(
				// `_person_NAME` is the full name, `_person_SURNAME` only the surname (the fallback).
				'name'    => '' !== self::str( $raw, '_person_NAME' ) ? self::str( $raw, '_person_NAME' ) : self::str( $raw, '_person_SURNAME' ),
				'email'   => self::str( $raw, '_person_EMAIL' ),
				'contact' => self::str( $raw, '_person_CONTACT' ),
			),
			'organiser'         => array(
				'id'          => self::str( $raw, '_user_ID' ),
				'name'        => self::str( $raw, '_user_REALNAME' ),
				'description' => self::str( $raw, '_user_DESCRIPTION' ),
				'url'         => self::str( $raw, '_user_URL' ),
				'email'       => self::str( $raw, '_user_EMAIL' ),
				'contact'     => self::str( $raw, '_user_CONTACT' ),
				'image'       => self::str( $raw, '_user_IMAGE' ),
			),
			'image'             => array(
				'url'       => self::str( $raw, '_event_IMAGE' ),
				'thumbnail' => self::str( $raw, '_event_THUMBNAIL' ),
				'big'       => self::str( $raw, '_event_IMAGE_BIG' ),
				'square'    => self::str( $raw, '_event_IMAGE_QUAD' ),
				'copyright' => self::str( $raw, '_event_IMAGE_COPYRIGHTS' ),
				'license'   => self::str( $raw, '_event_IMAGE_LICENSE' ),
				'alt'       => self::str( $raw, '_event_IMAGE_ALT_DESCRIPTION' ),
				'caption'   => self::str( $raw, '_event_CAPTION' ),
			),
			'detail'            => null,
		);

		$event['sunday'] = self::sunday_name( $event, self::str( $raw, 'LITURG_BEZ' ) );

		if ( null !== $detail ) {
			$event['detail'] = array();
			foreach ( $detail as $label => $html ) {
				if ( is_scalar( $html ) ) {
					$event['detail'][ (string) $label ] = (string) $html;
				}
			}
		}
		return $event;
	}

	/**
	 * Name of the Sunday in the church year ("7. Sonntag nach Trinitatis"), which the calendar sends with the date.
	 *
	 * Not for weekdays, which the calendar names on some feasts, and not for an event of several days: the name belongs to the first
	 * day only, beside a range of dates it would be wrong. A night until Monday morning still is one day.
	 *
	 * @param array  $event Event with `start_date`, `start_rfc` and `end_rfc`.
	 * @param string $name  Name from the calendar.
	 * @return string Empty if there is nothing to show.
	 */
	private static function sunday_name( array $event, $name ) {
		if ( '' === $name || '' === $event['start_date'] || '0' !== gmdate( 'w', (int) strtotime( $event['start_date'] . ' 12:00:00 UTC' ) ) ) {
			return '';
		}
		if ( ! self::valid_rfc( $event['start_rfc'] ) || ! self::valid_rfc( $event['end_rfc'] ) ) {
			return $name;
		}
		try {
			// At most until the same time on Monday: an event that lasts the whole day may be sent with the end 24:00. By the clock,
			// not in seconds: the Sunday on which summer time ends has 25 hours.
			$zone  = new DateTimeZone( self::TIMEZONE );
			$start = ( new DateTimeImmutable( $event['start_rfc'] ) )->setTimezone( $zone );
			$end   = ( new DateTimeImmutable( $event['end_rfc'] ) )->setTimezone( $zone );
			return $end > $start->modify( '+1 day' ) ? '' : $name;
		} catch ( Exception $e ) {
			return $name;
		}
	}

	/**
	 * Start date (YYYY-MM-DD) in Europe/Berlin, as delivered by the calendar host. `START` is local Berlin time, so it
	 * is used as it is and never converted with the time zone of the WordPress site. Without `START` the date comes
	 * from `START_RFC`, converted to Europe/Berlin.
	 *
	 * @param string $start     Value of START.
	 * @param string $start_rfc Value of START_RFC.
	 * @return string Empty string if neither value is usable.
	 */
	public static function berlin_date( $start, $start_rfc = '' ) {
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', (string) $start, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $m[1] . '-' . $m[2] . '-' . $m[3];
		}
		if ( self::valid_rfc( (string) $start_rfc ) ) {
			try {
				$date = new DateTimeImmutable( $start_rfc );
				return $date->setTimezone( new DateTimeZone( self::TIMEZONE ) )->format( 'Y-m-d' );
			} catch ( Exception $e ) {
				return '';
			}
		}
		return '';
	}

	/**
	 * `START_RFC`; if it is missing or unusable, the same value from `START`, which is local time in Berlin. All that
	 * needs a start with an offset (page, JSON-LD, calendar file) then works for such an event too.
	 *
	 * @param array $raw Raw fields.
	 * @return string
	 */
	private static function start_rfc( array $raw ) {
		$value = self::str( $raw, 'START_RFC' );
		$start = self::str( $raw, 'START' );
		if ( self::valid_rfc( $value ) || '' === self::berlin_date( $start ) || ! preg_match( '/^(\d{4}-\d{2}-\d{2})[ T]((?:[01]\d|2[0-3]):[0-5]\d)/', $start, $m ) ) {
			return $value;
		}
		return ( new DateTimeImmutable( $m[1] . ' ' . $m[2], new DateTimeZone( self::TIMEZONE ) ) )->format( 'Y-m-d\TH:i:s.vP' );
	}

	/**
	 * Tells whether the end is only a guess of the calendar: without an end time it sends start + 1 hour as `END_RFC`.
	 * The last day of an event over several days is real, even without a time (`END_RFC` is 23:50 on that day then).
	 *
	 * @param array             $event Event; without `end_time` (stored by an earlier version) the end counts as real.
	 * @param DateTimeImmutable $start Start.
	 * @param DateTimeImmutable $end   End.
	 * @return bool
	 */
	public static function is_guessed_end( array $event, DateTimeImmutable $start, DateTimeImmutable $end ) {
		if ( ! isset( $event['end_time'] ) || '' !== $event['end_time'] ) {
			return false;
		}
		$zone = new DateTimeZone( self::TIMEZONE );
		// One hour can end after midnight.
		return $end->getTimestamp() - $start->getTimestamp() <= 3600 || $start->setTimezone( $zone )->format( 'Ymd' ) === $end->setTimezone( $zone )->format( 'Ymd' );
	}

	/**
	 * Day of an end. PHP reads 24:00 as 0:00 of the next day, which is not a day of the event.
	 *
	 * @param string            $end_rfc End as the calendar sends it.
	 * @param DateTimeImmutable $end     The same, parsed.
	 * @return DateTimeImmutable Any time on the last day.
	 */
	public static function last_day( $end_rfc, DateTimeImmutable $end ) {
		return false === strpos( (string) $end_rfc, 'T24:' ) ? $end : $end->modify( '-1 day' );
	}

	/**
	 * Times of a `jeweils` event over several days, which takes place on each day at the same time.
	 *
	 * The last day of the range has its own occurrence, as in the calendar files of the platform. One that ends after midnight
	 * ends on the next day; more than 12 hours of that kind are a typing mistake ("jeweils 18:15-16:45"), not a night.
	 *
	 * @param array $event Event.
	 * @return array|null array( 'start' => first start, 'end' => first end or null if unknown, 'last' => last start ) in
	 *                    Berlin time; null for any other event.
	 */
	public static function daily_times( array $event ) {
		if ( ! isset( $event['mode'] ) || 'jeweils' !== $event['mode'] || ! empty( $event['all_day'] ) || empty( $event['start_rfc'] ) || empty( $event['end_rfc'] ) ) {
			return null;
		}
		try {
			$zone  = new DateTimeZone( self::TIMEZONE );
			$start = ( new DateTimeImmutable( $event['start_rfc'] ) )->setTimezone( $zone );
			$until = ( new DateTimeImmutable( $event['end_rfc'] ) )->setTimezone( $zone );
		} catch ( Exception $e ) {
			return null;
		}
		$day = self::last_day( $event['end_rfc'], $until );
		if ( $day->format( 'Ymd' ) <= $start->format( 'Ymd' ) || self::is_guessed_end( $event, $start, $until ) ) {
			return null;
		}
		$end = null;
		if ( ! isset( $event['end_time'] ) || '' !== $event['end_time'] ) {
			$end = $start->setTime( (int) $until->format( 'G' ), (int) $until->format( 'i' ) );
			if ( $end <= $start ) {
				$end = $end->modify( '+1 day' );
				// 24:00 is not a night.
				$end = $day >= $until && $end->getTimestamp() - $start->getTimestamp() > 12 * 3600 ? null : $end;
			}
		}
		return array(
			'start' => $start,
			'end'   => $end,
			'last'  => $start->setDate( (int) $day->format( 'Y' ), (int) $day->format( 'n' ), (int) $day->format( 'j' ) ),
		);
	}

	/**
	 * Time after which the event is over, for the note on its page, the sitemap and the feeds. The last night of a `jeweils`
	 * event ends on the day after the range. An event without a known end is over at the end of its (last) day.
	 *
	 * @param array $event Normalised event.
	 * @return int 0 if the event has no date.
	 */
	public static function end_time( array $event ) {
		$end_rfc = (string) $event['end_rfc'];
		$day     = '' !== $end_rfc ? substr( $end_rfc, 0, 10 ) : $event['start_date'];
		$time    = 0;
		// An end at midnight belongs to an event without an exact time.
		if ( '' !== $end_rfc && empty( $event['all_day'] ) ) {
			try {
				$end   = new DateTimeImmutable( $end_rfc );
				$start = empty( $event['start_rfc'] ) ? null : new DateTimeImmutable( $event['start_rfc'] );
				$time  = $end->getTimestamp();
				$daily = self::daily_times( $event );
				if ( null !== $daily && null !== $daily['end'] ) {
					return max( $time, $daily['last']->getTimestamp() + $daily['end']->getTimestamp() - $daily['start']->getTimestamp() );
				}
				if ( null !== $daily ) {
					$day = $daily['last']->format( 'Y-m-d' );
				} elseif ( null !== $start && ( $end <= $start || self::is_guessed_end( $event, $start, $end ) ) ) {
					// The guess of one hour can be on the next day; an end that is not after the start is a typing mistake.
					$day = $start->setTimezone( new DateTimeZone( self::TIMEZONE ) )->format( 'Y-m-d' );
				} elseif ( ! isset( $event['end_time'] ) || '' !== $event['end_time'] ) {
					return $time;
				}
			} catch ( Exception $e ) {
				$time = 0;
			}
		}
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $day, new DateTimeZone( self::TIMEZONE ) );
		return $date ? max( $time, $date->modify( '+1 day' )->getTimestamp() ) : 0;
	}

	/**
	 * Tells whether a value is an RFC 3339 date. Raw `END` values such as `0000-00-00 21:30:00` are not.
	 *
	 * @param string $value Value.
	 * @return boolean
	 */
	private static function valid_rfc( $value ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})T\d{2}:\d{2}:\d{2}/', $value, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Splits a comma separated list into trimmed, non-empty entries.
	 *
	 * @param string $value List.
	 * @return string[]
	 */
	private static function split_list( $value ) {
		if ( '' === $value ) {
			return array();
		}
		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) );
	}

	/**
	 * String value of a field; missing fields and non-scalars give an empty string.
	 *
	 * @param array  $raw  Raw fields.
	 * @param string $name Field name.
	 * @return string
	 */
	private static function str( array $raw, $name ) {
		return ( isset( $raw[ $name ] ) && is_scalar( $raw[ $name ] ) ) ? trim( (string) $raw[ $name ] ) : '';
	}

	/**
	 * Date text of the calendar (`DATUM`, "Montag, 11.1. 19:30-21:30 Uhr") with the year, which it leaves out.
	 *
	 * @param array $event Normalised event.
	 * @return string Empty if there is no text.
	 */
	public static function date_with_year( array $event ) {
		$text  = isset( $event['date_text'] ) && is_scalar( $event['date_text'] ) ? trim( (string) $event['date_text'] ) : '';
		$year  = static function ( $key ) use ( $event ) {
			return isset( $event[ $key ] ) && is_string( $event[ $key ] ) && preg_match( '/^([1-9]\d{3})-/', $event[ $key ], $found ) ? $found[1] : '';
		};
		$start = $year( 'start_rfc' );
		$end   = $year( 'end_rfc' );
		if ( '' === $text || '' === $start ) {
			return $text;
		}
		$first = 0;
		// "11.1." but not "11.1.2027", "11.1. 2027" or a time like "19.30.".
		return (string) preg_replace_callback(
			'/\b\d{1,2}\.(0?[1-9]|1[0-2])\.(?!\s?\d{4}\b)(?!\d)( (?=\d))?/',
			static function ( $found ) use ( &$first, $start, $end ) {
				$month = (int) $found[1];
				$value = $start;
				if ( 0 === $first ) {
					$first = $month;
				} elseif ( '' !== $end ) {
					$value = $end;
				} elseif ( $month < $first ) {
					$value = (string) ( (int) $start + 1 ); // Over New Year, and the calendar gives no usable end.
				}
				return rtrim( $found[0] ) . $value . ( isset( $found[2] ) ? ', ' : '' );
			},
			$text
		);
	}
}
