<?php
/**
 * Event and breadcrumb JSON-LD builder (issue #113).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds schema.org structured data from a normalised event (Evangtermine_Eventmodel).
 *
 * Pure builder: it registers no hook and prints nothing; Evangtermine_Eventhead is the entry point that the event
 * route (#110) calls. Mapping and decisions: docs/specs/4.0-event-pages.md, section 9 (D14: no contact person, no
 * `offers`, no `performer`).
 *
 * Remote data is only put into array values here. The one place that turns the data into markup is script(), which
 * encodes with JSON_HEX_TAG and friends, so a value such as `</script>` can neither close the block nor start an
 * HTML comment.
 */
class Evangtermine_Jsonld {

	const CONTEXT = 'https://schema.org';

	const STATUS_SCHEDULED = 'https://schema.org/EventScheduled';
	const STATUS_CANCELLED = 'https://schema.org/EventCancelled';

	const MODE_OFFLINE = 'https://schema.org/OfflineEventAttendanceMode';
	const MODE_ONLINE  = 'https://schema.org/OnlineEventAttendanceMode';
	const MODE_MIXED   = 'https://schema.org/MixedEventAttendanceMode';

	/**
	 * Language names of the calendar (German) and their language tags.
	 */
	const LANGUAGES = array(
		'deutsch'        => 'de',
		'englisch'       => 'en',
		'english'        => 'en',
		'german'         => 'de',
		'französisch'    => 'fr',
		'spanisch'       => 'es',
		'italienisch'    => 'it',
		'türkisch'       => 'tr',
		'russisch'       => 'ru',
		'polnisch'       => 'pl',
		'arabisch'       => 'ar',
		'persisch'       => 'fa',
		'farsi'          => 'fa',
		'ukrainisch'     => 'uk',
		'rumänisch'      => 'ro',
		'niederländisch' => 'nl',
	);

	/**
	 * Event node.
	 *
	 * Arguments: `cancelled` (bool, default false: sets eventStatus to EventCancelled, see #126), `max_description`
	 * (characters, default 500).
	 *
	 * @param array  $event Normalised event, see Evangtermine_Eventmodel::normalise().
	 * @param string $url   Own URL of the event page (the canonical).
	 * @param array  $args  Arguments.
	 * @return array Node without @context. Empty if the event has no title or no usable start date.
	 */
	public static function event( array $event, $url, array $args = array() ) {
		$args  = array_merge(
			array(
				'cancelled'       => false,
				'max_description' => 500,
			),
			$args
		);
		$title = self::val( $event, 'title' );
		$dates = self::dates( $event );
		if ( '' === $title || null === $dates ) {
			return array();
		}

		$mode = self::attendance_mode( $event );
		$node = array(
			'@type'     => 'Event',
			'name'      => $title,
			'startDate' => $dates['startDate'],
		);
		if ( isset( $dates['endDate'] ) ) {
			$node['endDate'] = $dates['endDate'];
		}
		if ( isset( $dates['eventSchedule'] ) ) {
			$node['eventSchedule'] = $dates['eventSchedule'];
		}
		$node['eventStatus']         = empty( $args['cancelled'] ) ? self::STATUS_SCHEDULED : self::STATUS_CANCELLED;
		$node['eventAttendanceMode'] = $mode;

		$location = self::location( $event, $mode );
		if ( null !== $location ) {
			$node['location'] = $location;
		}
		$description = self::description( $event, (int) $args['max_description'] );
		if ( '' !== $description ) {
			$node['description'] = $description;
		}
		$images = self::images( $event );
		if ( $images ) {
			$node['image'] = $images;
		}
		$organizer = self::organizer( $event );
		if ( null !== $organizer ) {
			$node['organizer'] = $organizer;
		}
		$url = self::web_url( $url );
		if ( '' !== $url ) {
			$node['url'] = $url;
		}
		$language = self::language( self::val( $event, 'language' ) );
		if ( null !== $language ) {
			$node['inLanguage'] = $language;
		}
		return $node;
	}

	/**
	 * BreadcrumbList node: the trail (home and the parent pages of the base page) and the event as last item.
	 *
	 * @param array  $trail Crumbs in order, each `array( 'name' => string, 'url' => string )`. Crumbs without name or
	 *                      usable URL are skipped.
	 * @param array  $event Normalised event.
	 * @param string $url   Own URL of the event page.
	 * @return array Node without @context. Empty if there is no event title.
	 */
	public static function breadcrumb( array $trail, array $event, $url ) {
		$title = self::val( $event, 'title' );
		if ( '' === $title ) {
			return array();
		}
		$items = array();
		foreach ( $trail as $crumb ) {
			if ( ! is_array( $crumb ) || ! isset( $crumb['name'], $crumb['url'] ) || ! is_scalar( $crumb['name'] ) ) {
				continue;
			}
			$name = trim( (string) $crumb['name'] );
			$curl = self::web_url( $crumb['url'] );
			if ( '' === $name || '' === $curl ) {
				continue;
			}
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => count( $items ) + 1,
				'name'     => $name,
				'item'     => $curl,
			);
		}
		$last = array(
			'@type'    => 'ListItem',
			'position' => count( $items ) + 1,
			'name'     => $title,
		);
		$url  = self::web_url( $url );
		if ( '' !== $url ) {
			$last['item'] = $url;
		}
		$items[] = $last;

		return array(
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $items,
		);
	}

	/**
	 * Encodes a node as JSON for a script block. `<`, `>`, `&`, `'` and `"` are written as \uXXXX, so the output cannot
	 * contain `</script>`, `<!--` or a quote that breaks an attribute, and stays valid JSON. Unicode and slashes are kept
	 * readable.
	 *
	 * @param array $node Node (with or without @context).
	 * @return string Empty if the data cannot be encoded (for example invalid UTF-8).
	 */
	public static function encode( array $node ) {
		$json = wp_json_encode( $node, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) ? $json : '';
	}

	/**
	 * Script block for a node: adds @context and wraps the encoded JSON.
	 *
	 * @param array $node Node without @context.
	 * @return string Empty for an empty node or if encoding fails.
	 */
	public static function script( array $node ) {
		if ( ! $node ) {
			return '';
		}
		$json = self::encode( array_merge( array( '@context' => self::CONTEXT ), $node ) );
		if ( '' === $json ) {
			return '';
		}
		return '<script type="application/ld+json">' . $json . '</script>';
	}

	/**
	 * Start and end date. Times keep the offset of the data (Europe/Berlin), milliseconds are dropped.
	 *
	 * - Normal event: startDate, endDate only if there is a real end after the start, not the guess of the calendar.
	 * - All-day event: dates only (the end date only if it is a later day).
	 * - `jeweils` over several days (same times every day): start and end of the first day plus an eventSchedule with
	 *   the date range and the daily times, so that the event is not claimed to run without a break. No end without a
	 *   usable end time.
	 *
	 * @param array $event Event.
	 * @return array|null Null without a usable start date.
	 */
	private static function dates( array $event ) {
		$start = self::parse( self::val( $event, 'start_rfc' ) );
		if ( null === $start ) {
			return null;
		}
		$end = self::parse( self::val( $event, 'end_rfc' ) );
		if ( null !== $end && ( $end <= $start || Evangtermine_Eventmodel::is_guessed_end( $event, $start, $end ) ) ) {
			$end = null;
		}

		if ( ! empty( $event['all_day'] ) ) {
			$start_d = $start->format( 'Y-m-d' );
			$end_d   = null === $end ? $start_d : Evangtermine_Eventmodel::last_day( self::val( $event, 'end_rfc' ), $end )->format( 'Y-m-d' );
			$result  = array( 'startDate' => $start_d );
			if ( $end_d > $start_d ) {
				$result['endDate'] = $end_d;
			}
			return $result;
		}

		$daily = Evangtermine_Eventmodel::daily_times( $event );
		if ( null !== $daily ) {
			$result   = array( 'startDate' => $daily['start']->format( 'Y-m-d\TH:i:sP' ) );
			$schedule = array(
				'@type'           => 'Schedule',
				'repeatFrequency' => 'P1D',
				'startDate'       => $daily['start']->format( 'Y-m-d' ),
				'endDate'         => $daily['last']->format( 'Y-m-d' ),
				'startTime'       => $daily['start']->format( 'H:i:s' ),
			);
			if ( null !== $daily['end'] ) {
				$result['endDate']   = $daily['end']->format( 'Y-m-d\TH:i:sP' );
				$schedule['endTime'] = $daily['end']->format( 'H:i:s' );
			}
			$schedule['scheduleTimezone'] = Evangtermine_Eventmodel::TIMEZONE;
			$result['eventSchedule']      = $schedule;
			return $result;
		}

		$result = array( 'startDate' => $start->format( 'Y-m-d\TH:i:sP' ) );
		if ( null !== $end ) {
			$result['endDate'] = $end->format( 'Y-m-d\TH:i:sP' );
		}
		return $result;
	}

	/**
	 * Attendance mode from `course_type` (`_event_COURSETYPE`, "Offline/Online", only filled for Fortbildungen; filter
	 * parameter `ctype`): "Präsenz" (10), "Vollständig Online: Synchron" (20) / "Asynchron" (30), "Hybrid" (40),
	 * "Blended" (50). The codes and the texts are accepted. Every other event, and an empty value, is an in-person event.
	 *
	 * @param array $event Event.
	 * @return string schema.org URL.
	 */
	public static function attendance_mode( array $event ) {
		$value = strtolower( self::val( $event, 'course_type' ) );
		if ( '' === $value ) {
			return self::MODE_OFFLINE;
		}
		if ( in_array( $value, array( '40', '50' ), true ) || false !== strpos( $value, 'hybrid' ) || false !== strpos( $value, 'blended' ) ) {
			return self::MODE_MIXED;
		}
		if ( in_array( $value, array( '20', '30' ), true ) || false !== strpos( $value, 'online' ) ) {
			return self::MODE_ONLINE;
		}
		return self::MODE_OFFLINE;
	}

	/**
	 * Location: a Place for in-person and hybrid events, a VirtualLocation (with the event link) for online and
	 * hybrid events.
	 *
	 * @param array  $event Event.
	 * @param string $mode  Attendance mode URL.
	 * @return array|null
	 */
	private static function location( array $event, $mode ) {
		$locations = array();
		if ( self::MODE_ONLINE !== $mode ) {
			$place = self::place( isset( $event['place'] ) && is_array( $event['place'] ) ? $event['place'] : array() );
			if ( null !== $place ) {
				$locations[] = $place;
			}
		}
		if ( self::MODE_OFFLINE !== $mode ) {
			$link = self::web_url( self::val( $event, 'link' ) );
			if ( '' !== $link ) {
				$locations[] = array(
					'@type' => 'VirtualLocation',
					'url'   => $link,
				);
			}
		}
		if ( ! $locations ) {
			return null;
		}
		return 1 === count( $locations ) ? $locations[0] : $locations;
	}

	/**
	 * Place with name, address and coordinates.
	 *
	 * @param array $place Place array of the model.
	 * @return array|null Null if there is neither a name nor an address.
	 */
	private static function place( array $place ) {
		$name    = self::val( $place, 'name' );
		$address = array();
		foreach ( array(
			'streetAddress'   => 'street',
			'postalCode'      => 'zip',
			'addressLocality' => 'city',
		) as $property => $key ) {
			if ( '' !== self::val( $place, $key ) ) {
				$address[ $property ] = self::val( $place, $key );
			}
		}
		if ( '' === $name && ! $address ) {
			return null;
		}
		$node = array( '@type' => 'Place' );
		if ( '' !== $name ) {
			$node['name'] = $name;
		}
		if ( $address ) {
			$node['address'] = array_merge(
				array( '@type' => 'PostalAddress' ),
				$address,
				array( 'addressCountry' => 'DE' )
			);
		}
		if ( isset( $place['lat'], $place['lng'] ) && Evangtermine_Ical::valid_coordinates( $place['lat'], $place['lng'] ) ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $place['lat'],
				'longitude' => (float) $place['lng'],
			);
		}
		return $node;
	}

	/**
	 * Plain text description: the short description, else the long description (also from the `detail` block), shortened
	 * at a word boundary.
	 *
	 * @param array $event Event.
	 * @param int   $max   Maximum length in characters.
	 * @return string
	 */
	public static function description( array $event, $max = 500 ) {
		$text = self::plain( self::val( $event, 'description_short' ) );
		if ( '' === $text ) {
			$text = self::plain( self::val( $event, 'description' ) );
		}
		if ( '' === $text && isset( $event['detail']['Ausführliche Beschreibung'] ) && is_string( $event['detail']['Ausführliche Beschreibung'] ) ) {
			$text = self::plain( $event['detail']['Ausführliche Beschreibung'] );
		}
		return self::shorten( $text, $max );
	}

	/**
	 * Image URLs on the own domain (image proxy, #121): the large and the square variant, without duplicates.
	 * Nothing is hotlinked: an image that cannot be stored is left out.
	 *
	 * @param array $event Event.
	 * @return string[]
	 */
	public static function images( array $event ) {
		if ( empty( $event['image'] ) || ! is_array( $event['image'] ) ) {
			return array();
		}
		$urls = array();
		foreach ( array( 'big', 'square' ) as $variant ) {
			$url = self::web_url( Evangtermine_Imageproxy::getUrlForVariant( $event['image'], $variant ) );
			if ( '' !== $url && ! in_array( $url, $urls, true ) ) {
				$urls[] = $url;
			}
		}
		return $urls;
	}

	/**
	 * Organiser: the parish (the account that entered the event), not the contact person.
	 *
	 * @param array $event Event.
	 * @return array|null
	 */
	private static function organizer( array $event ) {
		$org  = isset( $event['organiser'] ) && is_array( $event['organiser'] ) ? $event['organiser'] : array();
		$name = self::val( $org, 'name' );
		if ( '' === $name ) {
			return null;
		}
		$node = array(
			'@type' => 'Organization',
			'name'  => $name,
		);
		$url  = self::web_url( self::val( $org, 'url' ) );
		if ( '' !== $url ) {
			$node['url'] = $url;
		}
		return $node;
	}

	/**
	 * Language tag(s) for the language text of the event ("Deutsch", "Deutsch, Englisch", "de").
	 *
	 * @param string $value Value of the data.
	 * @return string|string[]|null
	 */
	private static function language( $value ) {
		$tags = array();
		foreach ( preg_split( '/[,;\/]+/', $value ) as $part ) {
			$part = strtolower( trim( $part ) );
			if ( '' === $part ) {
				continue;
			}
			if ( preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/', $part ) ) {
				// BCP 47 case: language lower case, two-letter region upper case (de-DE).
				$tag = preg_replace_callback(
					'/-([a-z]{2})(?=-|$)/',
					static function ( $m ) {
						return '-' . strtoupper( $m[1] );
					},
					$part
				);
			} elseif ( isset( self::LANGUAGES[ $part ] ) ) {
				$tag = self::LANGUAGES[ $part ];
			} else {
				continue;
			}
			if ( ! in_array( $tag, $tags, true ) ) {
				$tags[] = $tag;
			}
		}
		if ( ! $tags ) {
			return null;
		}
		return 1 === count( $tags ) ? $tags[0] : $tags;
	}

	/**
	 * Plain text: tags removed, entities decoded, white space collapsed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function plain( $text ) {
		$text = preg_replace( '#<(script|style)\b.*?</\1\s*>#is', ' ', (string) $text );
		$text = wp_strip_all_tags( (string) $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return is_string( $text ) ? trim( $text ) : '';
	}

	/**
	 * Shortens a text at a word boundary and adds an ellipsis.
	 *
	 * @param string $text Plain text.
	 * @param int    $max  Maximum length in characters, including the ellipsis.
	 * @return string
	 */
	public static function shorten( $text, $max ) {
		$max = max( 2, (int) $max );
		if ( mb_strlen( $text ) <= $max ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, $max - 1 );
		$space = mb_strrpos( $cut, ' ' );
		if ( false !== $space && $space > ( $max / 2 ) ) {
			$cut = mb_substr( $cut, 0, $space );
		}
		return rtrim( $cut, " \t\n\r.,;:-" ) . '…';
	}

	/**
	 * Parses an RFC 3339 date and keeps its offset.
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
	 * Returns an absolute http(s) URL as it is, everything else (javascript:, data:, relative, empty) as an empty string.
	 *
	 * @param mixed $url URL.
	 * @return string
	 */
	public static function web_url( $url ) {
		if ( ! is_string( $url ) ) {
			return '';
		}
		$url = trim( $url );
		if ( ! preg_match( '#^https?://[^\s<>"\']+$#i', $url ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * String value of a key, empty if missing or not scalar.
	 *
	 * @param array  $data Array.
	 * @param string $key  Key.
	 * @return string
	 */
	private static function val( array $data, $key ) {
		return ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) ? trim( (string) $data[ $key ] ) : '';
	}
}
