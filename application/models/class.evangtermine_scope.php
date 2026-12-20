<?php
/**
 * Scope check of 4.0 (issue #111): only events of the allowed organisers / regions get a page.
 *
 * Not used by any hook, shortcode or setting yet; the event pages (#110) call it in 4.0.0.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The scope of a site (vid list, region list, kk list) and the decision whether an event belongs to it.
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
	const NEGATIVE_OUT_OF_SCOPE = 'out_of_scope';

	const MAX_TOKENS = 200;

	/**
	 * Normalised scope parameters (only keys that have values): vid, region, kk.
	 *
	 * @var array
	 */
	private $params = array();

	/**
	 * Creates a scope. Invalid list entries are dropped; a dimension without valid entries is left out.
	 *
	 * @param array $raw Keys `vid` (organiser IDs), `region` (three-digit Dekanat numbers or `all`), `kk` (one digit,
	 *                   1 to 6); each a comma separated string.
	 */
	public function __construct( array $raw = array() ) {
		foreach ( self::dimensions() as $name => $pattern ) {
			$tokens = isset( $raw[ $name ] ) ? self::tokens( $raw[ $name ], $pattern ) : array();
			if ( 'region' === $name && in_array( 'all', $tokens, true ) ) {
				$tokens = array( 'all' );
			}
			if ( ! empty( $tokens ) ) {
				$this->params[ $name ] = implode( ',', $tokens );
			}
		}
	}

	/**
	 * The scope pre-filled from the global settings `vid` and `region` (read only).
	 *
	 * @return self
	 */
	public static function from_options() {
		return new self(
			array(
				'vid'    => get_option( 'vid' ),
				'region' => get_option( 'region' ),
			)
		);
	}

	/**
	 * Allowed dimensions and the pattern of one list entry.
	 *
	 * @return array Name => regular expression.
	 */
	private static function dimensions() {
		return array(
			'vid'    => '/^[0-9]{1,10}$/',
			'region' => '/^(?:[0-9]{3}|all)$/',
			'kk'     => '/^[1-6]$/',
		);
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
		foreach ( explode( ',', substr( (string) $value, 0, 2000 ) ) as $token ) {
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
	 * Whether the scope has no entries. An empty scope allows nothing (the calendar would answer a list without
	 * scope with every event of the whole system).
	 *
	 * @return bool
	 */
	public function is_empty() {
		return empty( $this->params );
	}

	/**
	 * Scope parameters for the day list query.
	 *
	 * @return array
	 */
	public function to_params() {
		return $this->params;
	}

	/**
	 * Stable key of the scope, for cache keys.
	 *
	 * @return string
	 */
	public function key() {
		return md5( http_build_query( $this->params ) );
	}

	/**
	 * Whether a list with these (effective) parameters stays inside the scope, e.g. a shortcode: its links may go to
	 * the event pages only then. The parameters must name exactly the dimensions the scope restricts, each with
	 * entries from the scope (region `all` allows any region). Anything else is not covered, because the calendar
	 * cannot tell here which organisers belong to a region; such a list links to the remote detail page.
	 *
	 * @param array $params Parameters with the keys `vid`, `region`, `kk`.
	 * @return bool
	 */
	public function covers( array $params ) {
		if ( $this->is_empty() ) {
			return false;
		}
		$other = new self( $params );
		if ( array_keys( $other->params ) !== array_keys( $this->params ) ) {
			return false;
		}
		foreach ( $other->params as $name => $value ) {
			$allowed = explode( ',', $this->params[ $name ] );
			if ( 'region' === $name && array( 'all' ) === $allowed ) {
				continue;
			}
			if ( array_diff( explode( ',', $value ), $allowed ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Decides whether the event with this ID gets a page.
	 *
	 * Order (`docs/specs/4.0-event-pages.md`, section 6): status of `json?ID=` first (locked answers GONE without a day list), then the day list
	 * of the date in the URL; if that misses the event, the day list of its real start date; only then NOT_FOUND.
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

		$day_params = Evangtermine_Datalayer::build_day_params( $this->params, (string) $url_date );
		if ( empty( $day_params ) ) {
			// No usable date in the URL: the single event gives the real date; the day list follows below.
			$event_result = $layer->get_event( $id, $opts );
			$day_result   = null;
		} else {
			$results      = $layer->get_event_and_day( $id, $day_params, $opts );
			$event_result = $results['event'];
			$day_result   = $results['day'];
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

		if ( null !== $day_result ) {
			$verdict = $this->in_day_list( $day_result, $id );
			if ( true === $verdict ) {
				return $this->decision( self::ALLOW, $event, $date_matches );
			}
			if ( null === $verdict ) {
				return $this->decision( $this->day_failure( $day_result ) );
			}
			$checked = true;
			$stale   = $this->is_stale( $day_result );
		}

		// Not in the list of the URL date: the URL date may be wrong, so ask for the real start date.
		$real_params = Evangtermine_Datalayer::build_day_params( $this->params, $real_date );
		if ( ! empty( $real_params ) && ( empty( $day_params ) || $real_params !== $day_params ) ) {
			$results = $layer->get_event_and_day( $id, $real_params, $opts );
			$verdict = $this->in_day_list( $results['day'], $id );
			if ( true === $verdict ) {
				return $this->decision( self::ALLOW, $event, false );
			}
			if ( null === $verdict ) {
				return $this->decision( $this->day_failure( $results['day'] ) );
			}
			$checked = true;
			$stale   = $stale || $this->is_stale( $results['day'] );
		}

		// A decision from a stale copy is not remembered, the next request checks again.
		// Nothing was checked when neither the URL nor the event gave a usable date: no negative entry then.
		if ( ! $stale && $checked ) {
			Evangtermine_Datacache::store_negative( self::NEGATIVE_TYPE, $neg_id, self::NEGATIVE_OUT_OF_SCOPE );
		}
		return $this->decision( self::NOT_FOUND );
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
	 * Decision for a day list that could not be read.
	 *
	 * @param array $result Data layer result.
	 * @return string
	 */
	private function day_failure( array $result ) {
		return Evangtermine_Datalayer::STATUS_RATE_LIMITED === $result['status'] ? self::RATE_LIMITED : self::UNAVAILABLE;
	}

	/**
	 * Whether the day list holds the event.
	 *
	 * @param array  $result Data layer result of the day list.
	 * @param string $id     Event ID.
	 * @return bool|null True/false, null if the list is not available (never decides).
	 */
	private function in_day_list( array $result, $id ) {
		if ( Evangtermine_Datalayer::STATUS_OK !== $result['status'] || ! is_array( $result['data'] ) ) {
			return null;
		}
		foreach ( $result['data'] as $item ) {
			if ( is_array( $item ) && isset( $item['id'] ) && (string) $item['id'] === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a result comes from a stale copy.
	 *
	 * @param array $result Data layer result.
	 * @return bool
	 */
	private function is_stale( array $result ) {
		return ! empty( $result['stale'] );
	}
}
