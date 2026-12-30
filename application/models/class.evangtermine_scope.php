<?php
/**
 * Scope check of 4.0 (issue #111): only events of the allowed organisers / regions get a page.
 *
 * Used by the event pages (#110), the links of the lists (Evangtermine_Listview) and the settings page.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The scope of a site and the decision whether an event belongs to it.
 *
 * The scope is a list of alternatives (D39): an event belongs to it if at least one alternative allows it. The values inside
 * one alternative (`vid`, `region`, `kk`) restrict each other, as in a request to the calendar.
 *
 * `json?ID=` ignores `vid` and returns any event of the whole calendar, so the decision comes from a day-limited
 * list query with the scope (see Evangtermine_Datalayer::build_day_params()). Every uncertain case fails closed:
 * an empty scope allows nothing, and a remote error never allows an event.
 */
class Evangtermine_Scope {

	// Decisions of check_event(). The HTTP status codes are the caller's business (#110): ALLOW 200, GONE and
	// DELETED 410, NOT_FOUND 404, RATE_LIMITED 429, UNAVAILABLE 503.
	const ALLOW        = 'allow';
	const GONE         = 'gone';
	const DELETED      = 'deleted';
	const NOT_FOUND    = 'not_found';
	const RATE_LIMITED = 'rate_limited';
	const UNAVAILABLE  = 'unavailable';

	const NEGATIVE_TYPE         = 'scope';
	const NEGATIVE_ORGANISER    = 'organiser';
	const NEGATIVE_OUT_OF_SCOPE = 'out_of_scope';

	const MAX_TOKENS = 200;

	// Option with the alternatives of the setting. Missing or empty: the global settings `vid` and `region` apply.
	const OPTION = 'evangtermine_scope';

	// Highest number of alternatives (one day list each per event page), counted after merging.
	const MAX_ALTERNATIVES = 10;

	/**
	 * Normalised alternatives, each with only the keys that have values: vid, region, kk.
	 *
	 * @var array[]
	 */
	private $alternatives = array();

	/**
	 * Whether alternatives were left out because of MAX_ALTERNATIVES.
	 *
	 * @var bool
	 */
	private $truncated = false;

	/**
	 * Creates a scope. Invalid list entries are dropped; a dimension without valid entries is left out, and so is an
	 * alternative without dimensions.
	 *
	 * @param array $raw One alternative or a list of alternatives. Keys of an alternative: `vid` (organiser IDs), `region`
	 *                   (Dekanat numbers with three to six digits or `all`), `kk` (one digit, 1 to 6); each a comma separated string.
	 */
	public function __construct( array $raw = array() ) {
		$list = array_filter( $raw, 'is_array' );
		// A single alternative has string keys and no array values that count.
		if ( empty( $list ) || array_intersect_key( $raw, self::dimensions() ) ) {
			$list = array( $raw );
		}
		$alternatives       = self::merge( array_filter( array_map( array( __CLASS__, 'normalise' ), array_values( $list ) ) ) );
		$this->truncated    = count( $alternatives ) > self::MAX_ALTERNATIVES;
		$this->alternatives = array_slice( $alternatives, 0, self::MAX_ALTERNATIVES );
	}

	/**
	 * The scope of the site: the alternatives of the setting, or the global settings `vid` and `region` if it is empty.
	 *
	 * @return self
	 */
	public static function from_options() {
		$rows = get_option( self::OPTION );
		if ( is_array( $rows ) ) {
			$scope = new self( array_filter( $rows, 'is_array' ) );
			if ( ! $scope->is_empty() ) {
				return $scope;
			}
		}
		return new self(
			array(
				'vid'    => get_option( 'vid' ),
				'region' => get_option( 'region' ),
			)
		);
	}

	/**
	 * Valid values of one alternative.
	 *
	 * @param array $raw Raw values.
	 * @return array Only keys that have values.
	 */
	public static function normalise( array $raw ) {
		$params = array();
		foreach ( self::dimensions() as $name => $pattern ) {
			$tokens = isset( $raw[ $name ] ) ? self::tokens( $raw[ $name ], $pattern ) : array();
			if ( 'region' === $name && in_array( 'all', $tokens, true ) ) {
				$tokens = array( 'all' );
			}
			if ( ! empty( $tokens ) ) {
				$params[ $name ] = implode( ',', $tokens );
			}
		}
		return $params;
	}

	/**
	 * Merges alternatives that only name organisers into one and those that only name regions too (one day list instead of
	 * several), and drops duplicates.
	 *
	 * @param array[] $alternatives Normalised alternatives.
	 * @return array[]
	 */
	private static function merge( array $alternatives ) {
		$merged = array();
		foreach ( $alternatives as $params ) {
			$names = array_keys( $params );
			$key   = in_array( $names, array( array( 'vid' ), array( 'region' ) ), true ) ? $names[0] : http_build_query( $params );
			if ( isset( $merged[ $key ] ) && 1 === count( $names ) ) {
				$name    = $names[0];
				$entries = array_unique( array_merge( explode( ',', $merged[ $key ][ $name ] ), explode( ',', $params[ $name ] ) ) );
				if ( count( $entries ) > self::MAX_TOKENS ) {
					// Too many for one request: the rows stay apart, no entry is lost.
					$key = http_build_query( $params );
				} else {
					$params = self::normalise( array( $name => implode( ',', $entries ) ) );
				}
			}
			$merged[ $key ] = $params;
		}
		return array_values( $merged );
	}

	/**
	 * Allowed dimensions and the pattern of one list entry. The deaneries of Bavaria have three digits, those of Westphalia
	 * five. The calendar answers an unknown number with no events.
	 *
	 * @return array Name => regular expression.
	 */
	private static function dimensions() {
		return array(
			'vid'    => '/^[0-9]{1,10}$/',
			'region' => '/^(?:[0-9]{3,6}|all)$/',
			'kk'     => '/^[1-6]$/',
		);
	}

	/**
	 * Whether a single value is a valid entry of a dimension.
	 *
	 * @param string $name  Dimension: vid, region or kk.
	 * @param string $entry Value.
	 * @return bool
	 */
	public static function is_valid_entry( $name, $entry ) {
		$dimensions = self::dimensions();
		return isset( $dimensions[ $name ] ) && 1 === preg_match( $dimensions[ $name ], $entry );
	}

	/**
	 * Splits a comma separated value into valid, unique, sorted entries.
	 *
	 * @param mixed  $value   Value; anything but a scalar gives an empty list.
	 * @param string $pattern Regular expression of one entry.
	 * @return array
	 */
	private static function tokens( $value, $pattern ) {
		if ( ! is_scalar( $value ) ) {
			return array();
		}
		$result = array();
		// The limit counts entries: cutting the text could cut an ID and turn it into another one.
		foreach ( array_slice( explode( ',', (string) $value, 1001 ), 0, 1000 ) as $token ) {
			$token = trim( $token );
			if ( preg_match( $pattern, $token ) ) {
				$result[ $token ] = $token;
			}
		}
		$result = array_values( $result );
		sort( $result, SORT_STRING );
		return array_slice( $result, 0, self::MAX_TOKENS );
	}

	/**
	 * Organizer of the site for an event that it took over from another one (D51): the calendar only names the organizer who
	 * entered the event. Known only if the scope is exactly one organizer.
	 *
	 * @param array                       $event Normalised event that belongs to the scope.
	 * @param Evangtermine_Datalayer|null $layer Data layer (tests).
	 * @return array Organizer like `organiser` of the event; empty if the event is an own one, or the organizer is not known.
	 */
	public function second_organiser( array $event, $layer = null ) {
		$owner = isset( $event['organiser']['id'] ) ? (string) $event['organiser']['id'] : '';
		$own   = 1 === count( $this->alternatives ) && array( 'vid' ) === array_keys( $this->alternatives[0] ) ? (string) $this->alternatives[0]['vid'] : '';
		if ( '' === $owner || '' === $own || false !== strpos( $own, ',' ) || $owner === $own ) {
			return array();
		}
		// Not available a moment ago: one optional line is not worth waiting for on every page view.
		$failed = Evangtermine_Datacache::get_fresh( self::NEGATIVE_ORGANISER, $own );
		if ( null !== $failed && null !== $failed['neg'] ) {
			return array();
		}
		$layer = null === $layer ? new Evangtermine_Datalayer() : $layer;
		$list  = $layer->get_list(
			self::organiser_params( $own ),
			array(
				'ttl'        => Evangtermine_Datacache::TTL_LOOKUP,
				'limit_cold' => true,
			)
		);
		if ( Evangtermine_Datalayer::STATUS_OK !== $list['status'] ) {
			Evangtermine_Datacache::store_negative( self::NEGATIVE_ORGANISER, $own );
		}
		$found = Evangtermine_Datalayer::STATUS_OK === $list['status'] && ! empty( $list['data'][0]['organiser'] ) ? $list['data'][0]['organiser'] : array();
		return isset( $found['id'], $found['name'] ) && $own === (string) $found['id'] && '' !== $found['name'] ? $found : array();
	}

	/**
	 * Parameters of a list with one own event of an organizer, also a past one: every own event names the organizer.
	 *
	 * @param string $id Organizer ID.
	 * @return array
	 */
	public static function organiser_params( $id ) {
		return array(
			'vid'          => $id,
			'own'          => 'own',
			'dest'         => 'all',
			'past'         => 2,
			'highlight'    => 'all',
			'itemsPerPage' => 1,
		);
	}

	/**
	 * Whether the scope has no entries. An empty scope allows nothing (the calendar would answer a list without
	 * scope with every event of the whole system).
	 *
	 * @return bool
	 */
	public function is_empty() {
		return empty( $this->alternatives );
	}

	/**
	 * Whether alternatives were left out because there are more than MAX_ALTERNATIVES.
	 *
	 * @return bool
	 */
	public function is_truncated() {
		return $this->truncated;
	}

	/**
	 * The alternatives, each with the parameters of a query to the calendar.
	 *
	 * @return array[]
	 */
	public function alternatives() {
		return $this->alternatives;
	}

	/**
	 * Stable key of the scope, for cache keys. The order of the alternatives does not matter.
	 *
	 * @return string
	 */
	public function key() {
		$parts = array_map( 'http_build_query', $this->alternatives );
		sort( $parts, SORT_STRING );
		return md5( implode( '|', $parts ) );
	}

	/**
	 * Whether a list with these (effective) parameters stays inside the scope, e.g. a shortcode: its links may go to
	 * the event pages only then. One alternative must cover the list: every dimension that it restricts is restricted by the
	 * list too, to entries of the alternative (region `all` allows any region). A list may restrict more, because the
	 * calendar combines `vid`, `region` and `kk` with "and" (checked 2026-12-26). A value that is not understood is not covered.
	 *
	 * @param array $params Parameters with the keys `vid`, `region`, `kk`.
	 * @return bool
	 */
	public function covers( array $params ) {
		// Public and internal events have a page (D49). An unknown value is not covered.
		if ( isset( $params['dest'] ) && ! in_array( $params['dest'], array( '', 'extern', 'intern', 'all' ), true ) ) {
			return false;
		}
		$list = array();
		foreach ( self::dimensions() as $name => $pattern ) {
			$value = isset( $params[ $name ] ) && is_scalar( $params[ $name ] ) ? trim( (string) $params[ $name ] ) : '';
			if ( '' === $value || ( 'vid' === $name && 'all' === $value ) ) {
				continue;
			}
			$entries = array_map( 'trim', explode( ',', $value ) );
			foreach ( $entries as $entry ) {
				if ( ! preg_match( $pattern, $entry ) ) {
					return false;
				}
			}
			$list[ $name ] = $entries;
		}
		foreach ( $this->alternatives as $alternative ) {
			if ( self::alternative_covers( $alternative, $list ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether one alternative covers a list.
	 *
	 * @param array $alternative Normalised alternative.
	 * @param array $entries     Dimension => entries of the list.
	 * @return bool
	 */
	private static function alternative_covers( array $alternative, array $entries ) {
		foreach ( $alternative as $name => $value ) {
			if ( empty( $entries[ $name ] ) ) {
				return false;
			}
			if ( 'region' === $name && 'all' === $value ) {
				continue;
			}
			if ( array_diff( $entries[ $name ], explode( ',', $value ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Decides whether the event with this ID gets a page.
	 *
	 * Order (`docs/specs/4.0-event-pages.md`, section 6): status of `json?ID=` first (locked answers GONE without a day list), then the day lists
	 * of the date in the URL, one per alternative (one match is enough); if they miss the event, the day lists of its real start date; only then NOT_FOUND.
	 *
	 * Data may come from a stale copy when the remote host is down (spec section 4): an event that has just left the
	 * scope or been locked can still be allowed until the copy is refreshed. That trade-off is accepted for availability;
	 * a decision from a stale copy is never stored as a negative entry. Callers that need the `detail` block pass
	 * `need_detail` (default true in the data layer) in `$opts`.
	 *
	 * @param string|int                  $id        Event ID (date occurrence).
	 * @param string                      $url_date  Date from the URL, YYYY-MM-DD (may be wrong or invalid).
	 * @param Evangtermine_Datalayer|null $layer   Data layer; a new one if null.
	 * @param array                       $opts      Options of the data layer; `limit_cold` is on by default.
	 * @return array array( 'decision' => ALLOW|..., 'event' => normalised event|null, 'date_matches' => bool ), the
	 *               event is only set for ALLOW and GONE. `date_matches` is false if the URL date differs from the
	 *               real start date (the caller redirects, #110).
	 */
	public function check_event( $id, $url_date, $layer = null, array $opts = array() ) {
		$id = (string) $id;
		if ( $this->is_empty() || ! preg_match( '/^[0-9]{1,12}$/', $id ) ) {
			return $this->decision( self::NOT_FOUND );
		}
		if ( ! array_key_exists( 'limit_cold', $opts ) ) {
			$opts['limit_cold'] = true;
		}
		$neg_id = $this->key() . '_' . $id;
		$fresh  = Evangtermine_Datacache::get_fresh( self::NEGATIVE_TYPE, $neg_id );
		if ( null !== $fresh && null !== $fresh['neg'] ) {
			return $this->decision( self::NOT_FOUND );
		}
		if ( null === $layer ) {
			$layer = new Evangtermine_Datalayer();
		}
		// A known event has a higher limit, but not with a wrong date: such an address can be made up in any number.
		// Without a date (3.x links) only the real start date is requested.
		$opts['known_event'] = false;
		foreach ( array( $layer, 'Evangtermine_Sitemap' ) as $source ) {
			$known = call_user_func( array( $source, 'known_event_date' ), $id );
			if ( '' !== $known && in_array( (string) $url_date, array( '', $known ), true ) ) {
				$opts['known_event'] = true;
				break;
			}
		}

		$day_params = $this->day_params( (string) $url_date );
		if ( empty( $day_params ) ) {
			// No usable date in the URL: the single event gives the real date; the day lists follow below.
			$event_result = $layer->get_event( $id, $opts );
			$day_results  = null;
		} else {
			$results      = $layer->get_event_and_days( $id, $day_params, $opts );
			$event_result = $results['event'];
			$day_results  = $results['days'];
		}

		$failure = $this->event_failure( $event_result );
		if ( null !== $failure ) {
			return $this->decision( $failure );
		}
		$event = $event_result['data'];
		if ( ! is_array( $event ) || (string) $event['id'] !== $id ) {
			return $this->decision( self::NOT_FOUND );
		}
		// Locked events are missing from every list: the day list cannot decide, so this comes first.
		if ( 'ok' !== $event['status'] ) {
			return $this->decision( self::GONE, $event, false );
		}

		$real_date    = (string) $event['start_date'];
		$date_matches = ( (string) $url_date === $real_date );
		$stale        = false;
		$checked      = false;

		if ( null !== $day_results ) {
			$verdict = $this->in_day_lists( $day_results, $id );
			if ( true === $verdict ) {
				$this->keep( $layer, $id, $date_matches ? $day_params : array(), array_merge( array( $event_result ), $day_results ) );
				return $this->decision( self::ALLOW, $event, $date_matches );
			}
			if ( null === $verdict ) {
				return $this->decision( $this->day_failure( $day_results ) );
			}
			$checked = true;
			$stale   = $this->is_stale( $day_results );
		}

		// Not in the lists of the URL date: the URL date may be wrong, so ask for the real start date.
		$real_params = $this->day_params( $real_date );
		if ( ! empty( $real_params ) && $real_params !== $day_params ) {
			$results = $layer->get_event_and_days( $id, $real_params, $opts );
			$verdict = $this->in_day_lists( $results['days'], $id );
			if ( true === $verdict ) {
				$this->keep( $layer, $id, $real_params, array_merge( array( $event_result ), $results['days'] ) );
				return $this->decision( self::ALLOW, $event, false );
			}
			if ( null === $verdict ) {
				return $this->decision( $this->day_failure( $results['days'] ) );
			}
			$checked = true;
			$stale   = $stale || $this->is_stale( $results['days'] );
		}

		// A decision from a stale copy is not remembered, the next request checks again.
		// Nothing was checked when neither the URL nor the event gave a usable date: no negative entry then.
		if ( ! $stale && $checked ) {
			Evangtermine_Datacache::store_negative( self::NEGATIVE_TYPE, $neg_id, self::NEGATIVE_OUT_OF_SCOPE );
			// The calendar answers for every event of all organisers: nothing of the others stays in the database.
			$layer->forget_event( $id );
		}
		return $this->decision( self::NOT_FOUND );
	}

	/**
	 * Keeps the data of an allowed event for the full time, so that its page survives an outage of the calendar (D45). Only
	 * after a remote fetch: a page view from the cache writes nothing.
	 *
	 * @param Evangtermine_Datalayer $layer      Data layer.
	 * @param string                 $id         Event ID.
	 * @param array[]                $day_params Parameters of the day lists of the real start date.
	 * @param array[]                $results    Data layer results of this check.
	 * @return void
	 */
	private function keep( $layer, $id, array $day_params, array $results ) {
		if ( in_array( false, array_column( $results, 'cached' ), true ) ) {
			$layer->keep_event( $id, $day_params );
		}
	}

	/**
	 * Parameters of the day lists, one per alternative.
	 *
	 * @param string $date Date as YYYY-MM-DD.
	 * @return array[] Empty if the date is invalid.
	 */
	private function day_params( $date ) {
		$list = array();
		foreach ( $this->alternatives as $alternative ) {
			$list[] = Evangtermine_Datalayer::build_day_params( $alternative, $date );
		}
		return array_values( array_filter( $list ) );
	}

	/**
	 * Builds the decision array.
	 *
	 * @param string     $decision     Decision.
	 * @param array|null $event        Event.
	 * @param bool       $date_matches Whether the URL date is the start date.
	 * @return array
	 */
	private function decision( $decision, $event = null, $date_matches = true ) {
		return array(
			'decision'     => $decision,
			'event'        => $event,
			'date_matches' => $date_matches,
		);
	}

	/**
	 * Decision for a failed single event request, null if the event is there.
	 *
	 * @param array $result Data layer result.
	 * @return string|null
	 */
	private function event_failure( array $result ) {
		switch ( $result['status'] ) {
			case Evangtermine_Datalayer::STATUS_OK:
				return null;
			case Evangtermine_Datalayer::STATUS_DELETED:
				return self::DELETED;
			case Evangtermine_Datalayer::STATUS_INVALID:
				return self::NOT_FOUND;
			case Evangtermine_Datalayer::STATUS_RATE_LIMITED:
				return self::RATE_LIMITED;
			default:
				return self::UNAVAILABLE;
		}
	}

	/**
	 * Decision when no day list has the event and at least one could not be read.
	 *
	 * @param array[] $results Data layer results.
	 * @return string
	 */
	private function day_failure( array $results ) {
		return in_array( Evangtermine_Datalayer::STATUS_RATE_LIMITED, array_column( $results, 'status' ), true ) ? self::RATE_LIMITED : self::UNAVAILABLE;
	}

	/**
	 * Whether one of the day lists holds the event.
	 *
	 * @param array[] $results Data layer results of the day lists.
	 * @param string  $id      Event ID.
	 * @return bool|null True/false, null if no list has it but one is not available (never decides).
	 */
	private function in_day_lists( array $results, $id ) {
		$complete = true;
		foreach ( $results as $result ) {
			if ( Evangtermine_Datalayer::STATUS_OK !== $result['status'] || ! is_array( $result['data'] ) ) {
				$complete = false;
				continue;
			}
			foreach ( $result['data'] as $item ) {
				if ( is_array( $item ) && isset( $item['id'] ) && (string) $item['id'] === $id ) {
					return true;
				}
			}
		}
		return $complete ? false : null;
	}

	/**
	 * Whether one of the results comes from a stale copy.
	 *
	 * @param array[] $results Data layer results.
	 * @return bool
	 */
	private function is_stale( array $results ) {
		return ! empty( array_filter( array_column( $results, 'stale' ) ) );
	}
}
