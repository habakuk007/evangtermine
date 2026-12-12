<?php
/**
 * Local iCal (.ics) generation for one event (issue #112).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds an RFC 5545 calendar file for one normalised event (Evangtermine_Eventmodel), so that the visitor's browser
 * never has to leave the site for "add to calendar". The route that serves the file is part of the event page
 * routing (#110); this class only builds the text.
 */
class Evangtermine_Ical {

	/**
	 * Builds the calendar file.
	 *
	 * Rules: an all-day event uses DATE values (the end day is exclusive). `jeweils` events happen on every day of the
	 * range at the same time of day, so they get the time span of the first day and a daily recurrence up to the last
	 * day. All other events use the start and end of the data. Times are written in UTC.
	 *
	 * @param array    $event     Normalised event.
	 * @param string   $url       Public URL of the event page (optional, written as URL).
	 * @param int|null $timestamp Time stamp of the file (DTSTAMP); default now.
	 * @return string Calendar text with CRLF line breaks; empty if the event has no usable start.
	 */
	public static function build( array $event, $url = '', $timestamp = null ) {
		$start = self::parse( isset( $event['start_rfc'] ) ? (string) $event['start_rfc'] : '' );
		if ( null === $start ) {
			return '';
		}
		$uid = isset( $event['id'] ) ? preg_replace( '/[^0-9A-Za-z_-]/', '', (string) $event['id'] ) : '';
		if ( '' === $uid ) {
			return '';
		}
		$end     = self::parse( isset( $event['end_rfc'] ) ? (string) $event['end_rfc'] : '' );
		$stamp   = gmdate( 'Ymd\THis\Z', null === $timestamp ? time() : (int) $timestamp );
		$utc     = new DateTimeZone( 'UTC' );
		$berlin  = new DateTimeZone( Evangtermine_Eventmodel::TIMEZONE );
		$all_day = ! empty( $event['all_day'] );
		$title   = isset( $event['title'] ) ? (string) $event['title'] : '';

		$with_zone = false;
		$lines     = array();
		$lines[]   = 'BEGIN:VCALENDAR';
		$lines[]   = 'VERSION:2.0';
		$lines[]   = 'PRODID:-//Evangelische Termine//WordPress plugin//DE';
		$lines[]   = 'CALSCALE:GREGORIAN';
		$lines[]   = 'METHOD:PUBLISH';
		$vevent_at = count( $lines );
		$lines[]   = 'BEGIN:VEVENT';
		$lines[]   = 'UID:et-' . $uid . '@evangelische-termine';
		$lines[]   = 'DTSTAMP:' . $stamp;

		if ( $all_day ) {
			$first = $start->setTimezone( $berlin );
			$last  = null === $end ? $first : $end->setTimezone( $berlin );
			if ( $last < $first ) {
				$last = $first;
			}
			$lines[] = 'DTSTART;VALUE=DATE:' . $first->format( 'Ymd' );
			$lines[] = 'DTEND;VALUE=DATE:' . $last->modify( '+1 day' )->format( 'Ymd' );
		} elseif ( null !== $end && isset( $event['mode'] ) && 'jeweils' === $event['mode'] && $end->setTimezone( $berlin )->format( 'Y-m-d' ) !== $start->setTimezone( $berlin )->format( 'Y-m-d' ) ) {
			// Local times with a time zone, so that the daily recurrence keeps the clock time across a DST change.
			$first_day = $start->setTimezone( $berlin );
			$day_end   = $first_day->setTime( (int) $end->setTimezone( $berlin )->format( 'G' ), (int) $end->setTimezone( $berlin )->format( 'i' ) );
			$with_zone = true;
			$lines[]   = 'DTSTART;TZID=' . Evangtermine_Eventmodel::TIMEZONE . ':' . $first_day->format( 'Ymd\THis' );
			if ( $day_end > $first_day ) {
				$lines[] = 'DTEND;TZID=' . Evangtermine_Eventmodel::TIMEZONE . ':' . $day_end->format( 'Ymd\THis' );
			}
			// UNTIL must be UTC when DTSTART has a time zone.
			$lines[] = 'RRULE:FREQ=DAILY;UNTIL=' . $end->setTimezone( $utc )->format( 'Ymd\THis\Z' );
		} else {
			$lines[] = 'DTSTART:' . $start->setTimezone( $utc )->format( 'Ymd\THis\Z' );
			if ( null !== $end && $end > $start ) {
				$lines[] = 'DTEND:' . $end->setTimezone( $utc )->format( 'Ymd\THis\Z' );
			}
		}

		$lines[] = 'SUMMARY:' . self::escape( $title );

		$description = array();
		foreach ( array( 'subtitle', 'description_short' ) as $key ) {
			if ( ! empty( $event[ $key ] ) ) {
				$description[] = (string) $event[ $key ];
			}
		}
		if ( $description ) {
			$lines[] = 'DESCRIPTION:' . self::escape( implode( "\n\n", $description ) );
		}

		$place = isset( $event['place'] ) && is_array( $event['place'] ) ? $event['place'] : array();
		$where = self::place_text( $place );
		if ( '' !== $where ) {
			$lines[] = 'LOCATION:' . self::escape( $where );
		}
		if ( isset( $place['lat'], $place['lng'] ) && self::valid_coordinates( $place['lat'], $place['lng'] ) ) {
			$lines[] = 'GEO:' . number_format( (float) $place['lat'], 6, '.', '' ) . ';' . number_format( (float) $place['lng'], 6, '.', '' );
		}
		if ( preg_match( '#^https?://#i', (string) $url ) ) {
			$lines[] = 'URL:' . str_replace( array( "\r", "\n" ), '', (string) $url );
		}
		if ( isset( $event['status'] ) && 'ok' !== $event['status'] && '' !== $event['status'] ) {
			$lines[] = 'STATUS:TENTATIVE';
		}

		$lines[] = 'END:VEVENT';
		if ( $with_zone ) {
			array_splice( $lines, $vevent_at, 0, self::timezone_lines() );
		}
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * VTIMEZONE of Europe/Berlin (European Union rules: last Sunday of March and October).
	 *
	 * @return string[]
	 */
	private static function timezone_lines() {
		return array(
			'BEGIN:VTIMEZONE',
			'TZID:' . Evangtermine_Eventmodel::TIMEZONE,
			'BEGIN:DAYLIGHT',
			'TZOFFSETFROM:+0100',
			'TZOFFSETTO:+0200',
			'TZNAME:CEST',
			'DTSTART:19700329T020000',
			'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU',
			'END:DAYLIGHT',
			'BEGIN:STANDARD',
			'TZOFFSETFROM:+0200',
			'TZOFFSETTO:+0100',
			'TZNAME:CET',
			'DTSTART:19701025T030000',
			'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU',
			'END:STANDARD',
			'END:VTIMEZONE',
		);
	}

	/**
	 * Place as one line: name, street, zip and city.
	 *
	 * @param array $place Place array of the event model.
	 * @return string
	 */
	public static function place_text( array $place ) {
		$city  = trim( ( isset( $place['zip'] ) ? $place['zip'] : '' ) . ' ' . ( isset( $place['city'] ) ? $place['city'] : '' ) );
		$parts = array();
		foreach ( array( isset( $place['name'] ) ? $place['name'] : '', isset( $place['street'] ) ? $place['street'] : '', $city ) as $part ) {
			if ( '' !== trim( (string) $part ) ) {
				$parts[] = trim( (string) $part );
			}
		}
		return implode( ', ', $parts );
	}

	/**
	 * Tells whether two values are a plausible WGS84 coordinate pair.
	 *
	 * @param mixed $lat Latitude.
	 * @param mixed $lng Longitude.
	 * @return boolean
	 */
	public static function valid_coordinates( $lat, $lng ) {
		return is_numeric( $lat ) && is_numeric( $lng ) && abs( (float) $lat ) <= 90 && abs( (float) $lng ) <= 180 && ( 0.0 !== (float) $lat || 0.0 !== (float) $lng );
	}

	/**
	 * Parses an RFC 3339 date.
	 *
	 * @param string $value Value.
	 * @return DateTimeImmutable|null
	 */
	private static function parse( $value ) {
		if ( '' === $value ) {
			return null;
		}
		try {
			return new DateTimeImmutable( $value );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Escapes a TEXT value (RFC 5545 section 3.3.11).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape( $text ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = str_replace( array( '\\', ';', ',', "\n" ), array( '\\\\', '\;', '\,', '\n' ), $text );
		// Remove the remaining control characters.
		return preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );
	}

	/**
	 * Folds a content line at 75 octets, never inside a UTF-8 character.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function fold( $line ) {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$chars = preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY );
		if ( false === $chars ) {
			return $line;
		}
		$out   = '';
		$chunk = '';
		$limit = 75;
		foreach ( $chars as $char ) {
			if ( strlen( $chunk ) + strlen( $char ) > $limit ) {
				$out  .= $chunk . "\r\n ";
				$chunk = '';
				$limit = 74;
			}
			$chunk .= $char;
		}
		return $out . $chunk;
	}
}
