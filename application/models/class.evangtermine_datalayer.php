<?php
/**
 * Data layer of 4.0 (issue #108): client for the JSON/XML interface of the calendar host with parallel requests and cache.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches lists, single events, counts and lookup lists from the configured calendar host and caches them.
 *
 * Every public method returns a result array: array( 'status' => STATUS_*, 'data' => mixed, 'stale' => bool, 'cached' => bool ).
 * Nothing is thrown and no PHP warning is raised for remote errors: without stale copy the status is STATUS_ERROR.
 */
class Evangtermine_Datalayer {

	const STATUS_OK           = 'ok';
	const STATUS_DELETED      = 'deleted';
	const STATUS_OUT_OF_SCOPE = 'out_of_scope';
	const STATUS_ERROR        = 'error';
	const STATUS_RATE_LIMITED = 'rate_limited';
	const STATUS_INVALID      = 'invalid';
	const STATUS_UNSAFE_HOST  = 'unsafe_host';

	const TIMEOUT_LIST  = 5;
	const TIMEOUT_EVENT = 3;
	const TIMEOUT_DAY   = 3;

	const RETRY_DATES = 300;
	// Dates of an organizer (get_date_lists()). 300 dates took the calendar 1.2 to 1.8 seconds (measured 2026-12-27 and 2027-01-01).
	const DATES_PER_PAGE         = 300;
	const DATE_STEP              = 3;
	const MAX_DATE_PAGES         = 34; // About 10,000 dates, as many as the sitemap has.
	const DATES_BUDGET           = 10;
	const MAX_ITEMS_PER_PAGE     = 3000;
	const DEFAULT_ITEMS_PER_PAGE = 20;
	const MAX_EVENT_FILL         = 100;
	const MAX_LIST_LENGTH        = 2200;
	const MAX_RESPONSE_BYTES     = 16777216;

	// Protocol marker of the calendar host (HTTP 200, plain text). If the host ever changes the wording, deleted
	// events become STATUS_ERROR instead of STATUS_DELETED.
	const NOT_FOUND_TEXT = 'Diese Veranstaltung existiert nicht.';

	const LOOKUPS = array( 'eventtypes', 'people', 'subregions', 'channels' );

	/**
	 * Base URL of the calendar host (protocol and host, no trailing slash); empty if the host is not allowed.
	 *
	 * @var string
	 */
	private $base_url = '';

	/**
	 * Creates the client for a calendar host.
	 *
	 * @param string|null $host     Host; the setting `ethost` (default ET_DEFAULT_HOST) if null.
	 * @param string|null $protocol `http://` or `https://`; the setting `etprotocol` (default ET_DEFAULT_PROTOCOL) if null.
	 */
	public function __construct( $host = null, $protocol = null ) {
		if ( null === $host ) {
			$host = (string) get_option( 'ethost', ET_DEFAULT_HOST );
			$host = '' === trim( $host ) ? ET_DEFAULT_HOST : $host;
		}
		if ( null === $protocol ) {
			$protocol = (string) get_option( 'etprotocol', ET_DEFAULT_PROTOCOL );
		}
		$host     = strtolower( trim( (string) $host ) );
		$protocol = in_array( $protocol, array( 'http://', 'https://' ), true ) ? $protocol : ET_DEFAULT_PROTOCOL;

		if ( preg_match( '/^[a-z0-9.-]+(:[0-9]{1,5})?$/', $host ) && Evangtermine_Query::isSafeHost( $host ) ) {
			$this->base_url = $protocol . $host;
		}
	}

	/**
	 * Event list (`json?<params>`).
	 *
	 * @param array $params Query parameters of the calendar (vid, region, date, ...).
	 * @param array $opts   Options: `visitor_input` (bool, 5 min TTL), `ttl`, `limit_cold` (bool, see resolve()).
	 * @return array Result; data is a list of normalised events (Evangtermine_Eventmodel).
	 */
	public function get_list( array $params, array $opts = array() ) {
		$results = $this->resolve( array( 'list' => $this->list_job( $params, $opts ) ), $opts );
		return $results['list'];
	}

	/**
	 * Several event lists, requested at the same time.
	 *
	 * @param array[] $lists Query parameters of each list.
	 * @param array   $opts  Options.
	 * @return array[] Results in the order of the lists.
	 */
	public function get_lists( array $lists, array $opts = array() ) {
		$jobs = array();
		foreach ( array_values( $lists ) as $index => $params ) {
			$jobs[ 'list' . $index ] = $this->list_job( $params, $opts );
		}
		return empty( $jobs ) ? array() : array_values( $this->resolve( $jobs, $opts ) );
	}

	/**
	 * Event list straight from the calendar, without the cache: for the background job of the sitemap, whose lists are large
	 * and are not needed again.
	 *
	 * @param array $params  Query parameters.
	 * @param int   $timeout Timeout in seconds.
	 * @return array|null array( 'events' => normalised events, 'sent' => number of entries in the answer, also unusable ones ),
	 *                    null on an error.
	 */
	public function fetch_list( array $params, $timeout ) {
		$lists = $this->fetch_lists( array( $params ), $timeout, 'sitemap' );
		return $lists[0];
	}

	/**
	 * Several event lists like fetch_list(), requested at the same time.
	 *
	 * @param array[] $lists   Query parameters of each list.
	 * @param int     $timeout Timeout in seconds.
	 * @param string  $source  Who asks, for the last error in the diagnostics.
	 * @return array[] Results in the order of the lists.
	 */
	public function fetch_lists( array $lists, $timeout, $source ) {
		$requests = array();
		foreach ( array_values( $lists ) as $index => $params ) {
			$job = $this->list_job( $params, array() );
			if ( '' !== $job['url'] ) {
				$requests[ 'list' . $index ] = array(
					'url'     => $job['url'],
					'timeout' => (int) $timeout,
				);
			}
		}
		$responses = empty( $requests ) ? array() : $this->http_get_many( $requests );
		$results   = array();
		foreach ( array_keys( array_values( $lists ) ) as $index ) {
			$results[ $index ] = null;
			if ( ! isset( $responses[ 'list' . $index ] ) ) {
				continue;
			}
			$response = $responses[ 'list' . $index ];
			$parsed   = 200 === $response['code'] && '' === $response['error'] ? $this->parse_list( $response['body'] ) : array( 'kind' => 'error' );
			if ( 'ok' !== $parsed['kind'] ) {
				Evangtermine_Cachestats::error( $source, (int) $response['code'], $response['error'] );
				continue;
			}
			$results[ $index ] = array(
				'events' => $parsed['data'],
				'sent'   => $parsed['sent'],
			);
		}
		return $results;
	}

	/**
	 * Total number of events and the month list (`xml?<params>&itemsPerPage=1`).
	 *
	 * @param array $params Query parameters as for the list.
	 * @param array $opts   Options as for get_list().
	 * @return array Result; data is array( 'total' => int, 'months' => array( key => label ) ).
	 */
	public function get_count( array $params, array $opts = array() ) {
		$results = $this->resolve( array( 'count' => $this->count_job( $params, $opts ) ), $opts );
		return $results['count'];
	}

	/**
	 * List and total count of the same query, requested in parallel.
	 *
	 * @param array $params Query parameters.
	 * @param array $opts   Options as for get_list().
	 * @return array array( 'list' => result, 'count' => result ).
	 */
	public function get_list_and_count( array $params, array $opts = array() ) {
		return $this->resolve(
			array(
				'list'  => $this->list_job( $params, $opts ),
				'count' => $this->count_job( $params, $opts ),
			),
			$opts
		);
	}

	/**
	 * Single event with its `detail` block (`json?ID=`).
	 *
	 * The calendar answers an unknown ID with HTTP 200 and a plain text; this gives STATUS_DELETED (and is cached
	 * for 10 minutes). Locked events (`status` other than `ok`) are returned as they are; the caller decides.
	 *
	 * @param string|int $id   Event ID (date occurrence).
	 * @param array      $opts Options: `need_detail` (default true; false also accepts the list-derived copy without
	 *                         `detail`), `limit_cold` and `known_event` (bool, see resolve()).
	 * @return array Result; data is a normalised event.
	 */
	public function get_event( $id, array $opts = array() ) {
		$job = $this->event_job( $id, $opts );
		if ( null === $job ) {
			return $this->result( self::STATUS_INVALID );
		}
		$results = $this->resolve( array( 'event' => $job ), $opts );
		return $results['event'];
	}

	/**
	 * Single event and the day lists of the scope check (one per alternative of the scope), requested in parallel.
	 *
	 * @param string|int $id         Event ID.
	 * @param array[]    $day_params Parameters of the day lists, see build_day_params().
	 * @param array      $opts       Options as for get_event().
	 * @return array array( 'event' => result, 'days' => result[] ); the data of a day list is a list of array( 'id' => string ).
	 */
	public function get_event_and_days( $id, array $day_params, array $opts = array() ) {
		$job = $this->event_job( $id, $opts );
		if ( null === $job ) {
			return array(
				'event' => $this->result( self::STATUS_INVALID ),
				'days'  => array_fill( 0, count( $day_params ), $this->result( self::STATUS_INVALID ) ),
			);
		}
		$jobs = array( 'event' => $job );
		foreach ( array_values( $day_params ) as $index => $params ) {
			$jobs[ 'day' . $index ] = $this->day_job( $params, $opts );
		}
		$results = $this->resolve( $jobs, $opts );
		$event   = $results['event'];
		unset( $results['event'] );
		return array(
			'event' => $event,
			'days'  => array_values( $results ),
		);
	}

	/**
	 * Lookup list of the calendar: event types, target groups, sub-regions (Dekanate) or channels of an organiser.
	 *
	 * @param string          $name One of LOOKUPS.
	 * @param string|int|null $vid  Organiser ID, required for `channels`.
	 * @param array           $opts Options.
	 * @return array Result; data is a list of array( 'id' => string, 'name' => string, 'description' => string ).
	 */
	public function get_lookup( $name, $vid = null, array $opts = array() ) {
		if ( ! in_array( $name, self::LOOKUPS, true ) ) {
			return $this->result( self::STATUS_INVALID );
		}
		$file = $name;
		if ( 'channels' === $name ) {
			if ( ! preg_match( '/^[0-9]+$/', (string) $vid ) ) {
				return $this->result( self::STATUS_INVALID );
			}
			$file = 'channels-' . $vid;
		}
		$job     = $this->make_job( 'lookup', 'service/' . $file . '.json', array(), 'parse_lookup', self::TIMEOUT_LIST, Evangtermine_Datacache::TTL_LOOKUP, Evangtermine_Datacache::STALE_TTL_LOOKUP );
		$results = $this->resolve( array( 'lookup' => $job ), $opts );
		return $results['lookup'];
	}

	/**
	 * Parameters of the day list for the scope check: `json?<scope>&date=DD.MM.YYYY&past=2&highlight=all&own=all&dest=all&itemsPerPage=3000`.
	 *
	 * @param array  $scope Scope parameters (vid, region, kk).
	 * @param string $date  Date as YYYY-MM-DD.
	 * @return array Parameters for get_event_and_days(), empty if the date is invalid.
	 */
	public static function build_day_params( array $scope, $date ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return array();
		}
		return array_merge(
			$scope,
			array(
				'date'         => $m[3] . '.' . $m[2] . '.' . $m[1],
				'past'         => 2,
				'highlight'    => 'all',
				'own'          => 'all',
				// With the events entered as internal (D49), which the calendar leaves out by default.
				'dest'         => 'all',
				'itemsPerPage' => self::MAX_ITEMS_PER_PAGE,
			)
		);
	}

	/**
	 * Normalises query parameters: only scalar values and plain names, no empty values, sorted, `highlight=all`
	 * unless the caller sets a highlight on purpose and always an explicit `itemsPerPage` (without it the calendar
	 * returns up to 3,000 items).
	 *
	 * @param array $params Parameters.
	 * @return array
	 */
	public function normalise_params( array $params ) {
		$clean = array();
		foreach ( $params as $key => $value ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_-]{1,32}$/', $key ) || ! is_scalar( $value ) ) {
				continue;
			}
			$value = trim( preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $value ) );
			if ( '' === $value ) {
				continue;
			}
			// Lists of organisers and regions can be long. They are only cut between two entries: a cut number would be another one.
			$is_list = in_array( $key, array( 'vid', 'region' ), true );
			$max     = $is_list ? self::MAX_LIST_LENGTH : 200;
			// A long value without a comma is broken: it is sent as it is, without it the request would lose its restriction.
			if ( strlen( $value ) > $max && ! ( $is_list && false === strpos( substr( $value, 0, $max + 1 ), ',' ) ) ) {
				$value = substr( $value, 0, $max + ( $is_list ? 1 : 0 ) );
				$value = $is_list ? (string) substr( $value, 0, (int) strrpos( $value, ',' ) ) : $value;
			}
			if ( '' !== $value ) {
				$clean[ $key ] = $value;
			}
		}
		if ( ! isset( $clean['highlight'] ) ) {
			$clean['highlight'] = 'all';
		}
		$per_page = isset( $clean['itemsPerPage'] ) ? (int) $clean['itemsPerPage'] : self::DEFAULT_ITEMS_PER_PAGE;
		if ( $per_page < 1 ) {
			$per_page = self::DEFAULT_ITEMS_PER_PAGE;
		}
		$clean['itemsPerPage'] = (string) min( $per_page, self::MAX_ITEMS_PER_PAGE );
		ksort( $clean );
		return $clean;
	}

	/**
	 * Builds the job of a list request.
	 *
	 * @param array $params Parameters.
	 * @param array $opts   Options.
	 * @return array
	 */
	private function list_job( array $params, array $opts ) {
		$ttl = isset( $opts['ttl'] ) ? (int) $opts['ttl'] : ( empty( $opts['visitor_input'] ) ? Evangtermine_Datacache::ttl_list() : Evangtermine_Datacache::ttl_list_visitor() );
		return $this->make_job( 'list', 'json', $this->normalise_params( $params ), 'parse_list', self::TIMEOUT_LIST, $ttl, $this->stale_ttl( $opts ) );
	}

	/**
	 * Builds the job of a count request (`xml?<params>&itemsPerPage=1`). Paging does not change the total.
	 *
	 * @param array $params Parameters.
	 * @param array $opts   Options.
	 * @return array
	 */
	private function count_job( array $params, array $opts ) {
		unset( $params['pageID'] );
		$params                 = $this->normalise_params( $params );
		$params['itemsPerPage'] = '1';
		$ttl                    = isset( $opts['ttl'] ) ? (int) $opts['ttl'] : ( empty( $opts['visitor_input'] ) ? Evangtermine_Datacache::ttl_list() : Evangtermine_Datacache::ttl_list_visitor() );
		return $this->make_job( 'count', 'xml', $params, 'parse_count', self::TIMEOUT_LIST, $ttl, $this->stale_ttl( $opts ) );
	}

	/**
	 * TTL of the stale copy of a list or count: short for the many possible searches of the visitors.
	 *
	 * @param array $opts Options.
	 * @return int
	 */
	private function stale_ttl( array $opts ) {
		return empty( $opts['visitor_input'] ) ? Evangtermine_Datacache::STALE_TTL : Evangtermine_Datacache::STALE_TTL_VISITOR;
	}

	/**
	 * Start date of an event that the plugin knows without asking the calendar: from a list or an earlier request.
	 *
	 * @param string|int $id Event ID.
	 * @return string Date as YYYY-MM-DD, empty if the event is not known.
	 */
	public function known_event_date( $id ) {
		$cache_id = $this->base_url . '|' . $id;
		$entry    = Evangtermine_Datacache::get_fresh( 'event', $cache_id );
		$entry    = null === $entry ? Evangtermine_Datacache::get_stale( 'event', $cache_id ) : $entry;
		// Locked events can belong to anybody: they are never known.
		return isset( $entry['data']['start_date'], $entry['data']['status'] ) && 'ok' === $entry['data']['status'] ? (string) $entry['data']['start_date'] : '';
	}

	/**
	 * Removes an event from the cache (fresh and stale copy).
	 *
	 * @param string|int $id Event ID.
	 * @return void
	 */
	public function forget_event( $id ) {
		Evangtermine_Datacache::delete( 'event', $this->base_url . '|' . $id );
	}

	/**
	 * Keeps the stale copies of an allowed event and of the day lists of its start date for the full time. The requests of
	 * visitors store them for 1 hour only, see event_ttls().
	 *
	 * @param string|int $id         Event ID.
	 * @param array[]    $day_params Parameters of the day lists, see build_day_params().
	 * @return void
	 */
	public function keep_event( $id, array $day_params ) {
		Evangtermine_Datacache::keep_stale( 'event', $this->base_url . '|' . $id );
		foreach ( $day_params as $params ) {
			$job = $this->day_job( $params, array() );
			Evangtermine_Datacache::keep_stale( $job['type'], $job['cache_id'] );
		}
	}

	/**
	 * How long an event or a day list is kept. Visitors can make up IDs and dates in any number: the entries of their
	 * requests are kept as short as those of a search, so that they do not fill the database (D35, D45). The scope check
	 * calls keep_event() for the events of the site.
	 *
	 * @param array $opts Options, see resolve().
	 * @return int[] Fresh TTL and TTL of the stale copy in seconds.
	 */
	private static function event_ttls( array $opts ) {
		$fresh = Evangtermine_Datacache::ttl_event();
		if ( empty( $opts['limit_cold'] ) ) {
			return array( $fresh, Evangtermine_Datacache::STALE_TTL );
		}
		return array( empty( $opts['known_event'] ) ? min( $fresh, Evangtermine_Datacache::TTL_EVENT ) : $fresh, Evangtermine_Datacache::STALE_TTL_VISITOR );
	}

	/**
	 * Builds the job of a day list.
	 *
	 * @param array $params Parameters, see build_day_params().
	 * @param array $opts   Options.
	 * @return array
	 */
	private function day_job( array $params, array $opts ) {
		list( $fresh, $stale ) = self::event_ttls( $opts );
		return $this->make_job( 'day', 'json', $this->normalise_params( $params ), 'parse_day', self::TIMEOUT_DAY, $fresh, $stale );
	}

	/**
	 * All dates of several lists, each list read in pages of DATES_PER_PAGE, with the few fields that the series need (date_fields()).
	 *
	 * The first pages of all lists are requested at the same time. A list that goes on is read DATE_STEP pages at a time: nobody
	 * waits for one page after the other, and the calendar answers a page behind the end quickly. Every page is cached on
	 * its own, so a reading that was too slow goes on where it stopped with the next page view.
	 *
	 * @param array[] $lists Query parameters of each list, without `itemsPerPage` and `pageID`.
	 * @param array   $opts  Options as for get_list(), also `timeout` (of a request) and `budget` (no further pages after this time), both in seconds.
	 * @return array[] For each key of `$lists` a result; data is a list of dates. Incomplete lists are an error (`slow`: only the time was over).
	 */
	public function get_date_lists( array $lists, array $opts = array() ) {
		$timeout = isset( $opts['timeout'] ) ? (int) $opts['timeout'] : self::TIMEOUT_LIST;
		$budget  = isset( $opts['budget'] ) ? (int) $opts['budget'] : self::DATES_BUDGET;
		$began   = microtime( true );
		$found   = array_fill_keys( array_keys( $lists ), array() );
		$results = array();
		$open    = $lists;
		$step    = 1;
		$ttl     = empty( $opts['visitor_input'] ) ? Evangtermine_Datacache::ttl_list() : Evangtermine_Datacache::ttl_list_visitor();
		for ( $page = 1; ! empty( $open ) && $page <= self::MAX_DATE_PAGES; $page += $step, $step = self::DATE_STEP ) {
			if ( $page > 1 && microtime( true ) - $began >= $budget ) {
				foreach ( array_keys( $open ) as $key ) {
					$results[ $key ]         = $this->result( self::STATUS_ERROR );
					$results[ $key ]['slow'] = true;
				}
				// The lists that are complete already get their result below.
				$open = array();
				break;
			}
			$jobs = array();
			foreach ( $open as $key => $params ) {
				// The range of past dates changes every day, so an older copy is never read again.
				$stale = isset( $params['end'] ) ? min( Evangtermine_Datacache::STALE_TTL_RANGE, $this->stale_ttl( $opts ) ) : $this->stale_ttl( $opts );
				for ( $number = $page; $number < $page + $step; $number++ ) {
					$params['itemsPerPage'] = self::DATES_PER_PAGE;
					if ( $number > 1 ) {
						$params['pageID'] = $number;
					}
					$jobs[ $key . '-' . $number ] = $this->make_job( 'day', 'json', $this->normalise_params( $params ), 'parse_dates', $timeout, $ttl, $stale );
				}
			}
			$answers = $this->resolve( $jobs, $opts );
			foreach ( array_keys( $open ) as $key ) {
				for ( $number = $page; $number < $page + $step; $number++ ) {
					$answer = $answers[ $key . '-' . $number ];
					if ( self::STATUS_OK !== $answer['status'] ) {
						$results[ $key ] = $answer;
						unset( $open[ $key ] );
						break;
					}
					if ( $answer['stale'] ) {
						// The calendar did not answer: the known dates count as fresh for some minutes, so the next page views do not wait again.
						$job = $jobs[ $key . '-' . $number ];
						Evangtermine_Datacache::store( $job['type'], $job['cache_id'], $answer['data'], self::RETRY_DATES, 0 );
					}
					$found[ $key ] = array_merge( $found[ $key ], $answer['data']['dates'] );
					if ( $answer['data']['sent'] < self::DATES_PER_PAGE ) {
						unset( $open[ $key ] );
						break;
					}
				}
			}
		}
		foreach ( array_keys( $open ) as $key ) {
			$results[ $key ] = $this->result( self::STATUS_ERROR );
		}
		foreach ( $found as $key => $dates ) {
			if ( ! isset( $results[ $key ] ) ) {
				$results[ $key ] = $this->result( self::STATUS_OK, $dates );
			}
		}
		return array_replace( $lists, $results );
	}

	/**
	 * The fields of an event that a series needs: a whole event has several KB.
	 *
	 * @param array $event Normalised event.
	 * @return array
	 */
	public static function date_fields( array $event ) {
		$small          = array_intersect_key( $event, array_flip( array( 'id', 'event_id', 'title', 'subtitle', 'status', 'internal', 'mode', 'all_day', 'start_rfc', 'end_rfc', 'end_time', 'start_date', 'date_text', 'sunday', 'modified' ) ) );
		$small['owner'] = isset( $event['organiser']['id'] ) ? (string) $event['organiser']['id'] : '';
		$small['place'] = array_intersect_key( isset( $event['place'] ) ? (array) $event['place'] : array(), array_flip( array( 'name', 'city' ) ) );
		return $small;
	}

	/**
	 * Builds the job of a single event; null for an invalid ID.
	 *
	 * @param string|int $id   Event ID.
	 * @param array      $opts Options.
	 * @return array|null
	 */
	private function event_job( $id, array $opts ) {
		$id = (string) $id;
		if ( ! preg_match( '/^[0-9]{1,12}$/', $id ) ) {
			return null;
		}
		list( $fresh, $stale ) = self::event_ttls( $opts );

		$ttl             = isset( $opts['ttl'] ) ? (int) $opts['ttl'] : $fresh;
		$job             = $this->make_job( 'event', 'json', array( 'ID' => $id ), 'parse_event', self::TIMEOUT_EVENT, $ttl, $stale );
		$job['cache_id'] = $this->base_url . '|' . $id;
		$job['detail']   = ! isset( $opts['need_detail'] ) || $opts['need_detail'];
		return $job;
	}

	/**
	 * Builds a job: what to fetch, how long to cache it and how to parse the answer.
	 *
	 * @param string $type      Entry type.
	 * @param string $path      Path below the host.
	 * @param array  $params    Query parameters.
	 * @param string $parser    Parser method.
	 * @param int    $timeout   Timeout in seconds.
	 * @param int    $ttl       Fresh TTL.
	 * @param int    $stale_ttl TTL of the stale copy.
	 * @return array
	 */
	private function make_job( $type, $path, array $params, $parser, $timeout, $ttl, $stale_ttl ) {
		return array(
			'type'      => $type,
			'cache_id'  => $this->base_url . '|' . $path . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 ),
			'url'       => $this->url( $path, $params ),
			'parser'    => $parser,
			'timeout'   => $timeout,
			'ttl'       => $ttl,
			'stale_ttl' => $stale_ttl,
			'detail'    => false,
		);
	}

	/**
	 * Full URL of a request; empty if the host is not allowed.
	 *
	 * @param string $path   Path below the host.
	 * @param array  $params Query parameters.
	 * @return string
	 */
	private function url( $path, array $params ) {
		if ( '' === $this->base_url ) {
			return '';
		}
		$query = empty( $params ) ? '' : '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		return $this->base_url . '/' . $path . $query;
	}

	/**
	 * Resolves jobs: fresh cache, negative cache, cold-miss limit, refresh lock, one parallel remote round for all
	 * jobs that are missing, parsing, caching, stale copy on errors.
	 *
	 * @param array $jobs Jobs by name.
	 * @param array $opts Options: `limit_cold` (bool, the visitor can trigger these requests at will: they count towards the
	 *                    limit of the site; above it only cached data is served), `known_event` (bool, the higher limit).
	 * @return array Results by name.
	 */
	private function resolve( array $jobs, array $opts ) {
		$results = array();
		$pending = array();

		foreach ( $jobs as $name => $job ) {
			if ( '' === $job['url'] ) {
				$results[ $name ] = $this->result( self::STATUS_UNSAFE_HOST );
				continue;
			}
			$fresh = Evangtermine_Datacache::get_fresh( $job['type'], $job['cache_id'] );
			if ( null !== $fresh && null !== $fresh['neg'] ) {
				$status = Evangtermine_Datacache::NEGATIVE_NOT_FOUND === $fresh['neg'] ? self::STATUS_DELETED : self::STATUS_OUT_OF_SCOPE;
				Evangtermine_Cachestats::hit();
				$results[ $name ] = $this->result( $status, null, false, true );
				continue;
			}
			if ( null !== $fresh && ! ( $job['detail'] && 'event' === $job['type'] && is_array( $fresh['data'] ) && null === $fresh['data']['detail'] ) ) {
				Evangtermine_Cachestats::hit();
				$results[ $name ] = $this->result( self::STATUS_OK, $fresh['data'], false, true );
				continue;
			}
			Evangtermine_Cachestats::miss();
			$pending[ $name ] = $job;
		}

		$limit_cold = ! empty( $opts['limit_cold'] );
		$to_fetch   = array();

		foreach ( $pending as $name => $job ) {
			$stale = Evangtermine_Datacache::get_stale( $job['type'], $job['cache_id'] );
			$stale = ( null !== $stale && null === $stale['neg'] ) ? $stale['data'] : null;

			if ( $limit_cold && ! Evangtermine_Datacache::cold_miss_allowed( ! empty( $opts['known_event'] ) ) ) {
				$results[ $name ] = null === $stale ? $this->result( self::STATUS_RATE_LIMITED ) : $this->result( self::STATUS_OK, $stale, true, true );
				continue;
			}

			$locked = Evangtermine_Datacache::acquire_lock( $job['type'], $job['cache_id'] );
			if ( ! $locked && null !== $stale ) {
				// Another request refreshes this entry: serve the stale copy instead of one more remote call. Without
				// a stale copy there is nothing to serve, so the request fetches itself (the lock is best-effort).
				$results[ $name ] = $this->result( self::STATUS_OK, $stale, true, true );
				continue;
			}
			$job['locked']     = $locked;
			$job['stale_data'] = $stale;
			$to_fetch[ $name ] = $job;
		}

		if ( ! empty( $to_fetch ) ) {
			$requests = array();
			foreach ( $to_fetch as $name => $job ) {
				$requests[ $name ] = array(
					'url'     => $job['url'],
					'timeout' => $job['timeout'],
				);
			}
			$responses = $this->http_get_many( $requests );

			foreach ( $to_fetch as $name => $job ) {
				try {
					$response = isset( $responses[ $name ] ) ? $responses[ $name ] : array(
						'code'  => 0,
						'body'  => '',
						'error' => 'no response',
					);
					$parsed   = array( 'kind' => 'error' );
					if ( 200 === $response['code'] && '' === $response['error'] ) {
						try {
							$parsed = $this->{$job['parser']}( $response['body'] );
						} catch ( Throwable $e ) {
							$parsed = array( 'kind' => 'error' );
						}
					}

					if ( 'ok' === $parsed['kind'] ) {
						Evangtermine_Datacache::store( $job['type'], $job['cache_id'], $parsed['data'], $job['ttl'], $job['stale_ttl'] );
						if ( 'list' === $job['type'] ) {
							$this->fill_event_cache( $parsed['data'] );
						}
						$results[ $name ] = $this->result( self::STATUS_OK, $parsed['data'] );
					} elseif ( 'deleted' === $parsed['kind'] ) {
						Evangtermine_Datacache::store_negative( $job['type'], $job['cache_id'], Evangtermine_Datacache::NEGATIVE_NOT_FOUND );
						$results[ $name ] = $this->result( self::STATUS_DELETED );
					} else {
						// Fires for every failed fetch, also when the stale copy is served instead.
						Evangtermine_Cachestats::error( $job['type'], (int) $response['code'], $response['error'] );
						do_action( 'evangtermine_remote_error', $job['type'], (int) $response['code'], $response['error'] );
						$results[ $name ] = null !== $job['stale_data']
							? $this->result( self::STATUS_OK, $job['stale_data'], true, true )
							: $this->result( self::STATUS_ERROR, null, false, false, (int) $response['code'] );
					}
				} finally {
					if ( $job['locked'] ) {
						Evangtermine_Datacache::release_lock( $job['type'], $job['cache_id'] );
					}
				}
			}
		}

		// Same order as the jobs.
		$ordered = array();
		foreach ( array_keys( $jobs ) as $name ) {
			$ordered[ $name ] = $results[ $name ];
		}
		return $ordered;
	}

	/**
	 * List items also fill the single-event cache, without the `detail` block (that comes from `json?ID=` only and
	 * is never replaced by a list item). Only the fresh copy is written, no stale copy.
	 *
	 * @param array $events Normalised events.
	 */
	private function fill_event_cache( array $events ) {
		// A cap keeps a large list from causing thousands of transient writes; day lists (scope check) do not fill it.
		foreach ( array_slice( $events, 0, self::MAX_EVENT_FILL ) as $event ) {
			$cache_id = $this->base_url . '|' . $event['id'];
			$existing = Evangtermine_Datacache::get_fresh( 'event', $cache_id );
			if ( null !== $existing ) {
				continue;
			}
			Evangtermine_Datacache::store( 'event', $cache_id, $event, Evangtermine_Datacache::ttl_event(), 0 );
		}
	}

	/**
	 * Parses a list: JSON array of `{"Veranstaltung": {...}}`.
	 *
	 * @param string $body Response body.
	 * @return array
	 */
	private function parse_list( $body ) {
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) ) {
			return array( 'kind' => 'error' );
		}
		$events = array();
		foreach ( $json as $item ) {
			if ( is_array( $item ) && isset( $item['Veranstaltung'] ) && is_array( $item['Veranstaltung'] ) ) {
				$event = Evangtermine_Eventmodel::normalise( $item['Veranstaltung'] );
				if ( null !== $event ) {
					$events[] = $event;
				}
			}
		}
		if ( ! empty( $json ) && empty( $events ) ) {
			return array( 'kind' => 'error' );
		}
		return array(
			'kind' => 'ok',
			'data' => $events,
			'sent' => count( $json ),
		);
	}

	/**
	 * Parses a day list. The scope check only needs the IDs, and the lists of a large region are long.
	 *
	 * @param string $body Response body.
	 * @return array
	 */
	private function parse_day( $body ) {
		$parsed = $this->parse_list( $body );
		if ( 'ok' === $parsed['kind'] ) {
			foreach ( $parsed['data'] as $index => $event ) {
				$parsed['data'][ $index ] = array( 'id' => (string) $event['id'] );
			}
		}
		return $parsed;
	}

	/**
	 * Parses a page of get_date_lists().
	 *
	 * @param string $body Response body.
	 * @return array
	 */
	private function parse_dates( $body ) {
		$parsed = $this->parse_list( $body );
		if ( 'ok' === $parsed['kind'] ) {
			$parsed['data'] = array(
				'sent'  => $parsed['sent'],
				'dates' => array_map( array( __CLASS__, 'date_fields' ), $parsed['data'] ),
			);
		}
		return $parsed;
	}

	/**
	 * Parses a single event: `{"detail": {...}, "0": {"Veranstaltung": {...}}}`, or the plain text for unknown IDs.
	 *
	 * @param string $body Response body.
	 * @return array
	 */
	private function parse_event( $body ) {
		if ( 0 === strpos( trim( $body ), self::NOT_FOUND_TEXT ) ) {
			return array( 'kind' => 'deleted' );
		}
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) || ! isset( $json['0']['Veranstaltung'] ) || ! is_array( $json['0']['Veranstaltung'] ) ) {
			return array( 'kind' => 'error' );
		}
		$detail = ( isset( $json['detail'] ) && is_array( $json['detail'] ) ) ? $json['detail'] : array();
		$event  = Evangtermine_Eventmodel::normalise( $json['0']['Veranstaltung'], $detail );
		if ( null === $event ) {
			return array( 'kind' => 'error' );
		}
		return array(
			'kind' => 'ok',
			'data' => $event,
		);
	}

	/**
	 * Parses the XML count: `<meta><totalItems>` and `<months>`.
	 *
	 * @param string $body Response body.
	 * @return array
	 */
	private function parse_count( $body ) {
		// The calendar never sends a DTD; refusing it rules out entity attacks on every PHP version.
		if ( preg_match( '/<!(DOCTYPE|ENTITY)/i', $body ) ) {
			return array( 'kind' => 'error' );
		}
		$previous = libxml_use_internal_errors( true );
		$xml      = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( false === $xml || ! isset( $xml->Export->meta->totalItems ) ) {
			return array( 'kind' => 'error' );
		}
		$months = array();
		if ( isset( $xml->Export->meta->months->month ) ) {
			foreach ( $xml->Export->meta->months->month as $month ) {
				$months[ (string) $month['key'] ] = (string) $month;
			}
		}
		return array(
			'kind' => 'ok',
			'data' => array(
				'total'  => max( 0, (int) $xml->Export->meta->totalItems ),
				'months' => $months,
			),
		);
	}

	/**
	 * Parses a lookup list: JSON array of `{"id": ..., "name": ...}`.
	 *
	 * @param string $body Response body.
	 * @return array
	 */
	private function parse_lookup( $body ) {
		$json = json_decode( $body, true );
		if ( ! is_array( $json ) ) {
			return array( 'kind' => 'error' );
		}
		$entries = array();
		foreach ( $json as $item ) {
			if ( is_array( $item ) && isset( $item['id'], $item['name'] ) && is_scalar( $item['id'] ) && is_scalar( $item['name'] ) ) {
				$entries[] = array(
					'id'          => (string) $item['id'],
					'name'        => (string) $item['name'],
					'description' => isset( $item['description'] ) && is_scalar( $item['description'] ) ? (string) $item['description'] : '',
				);
			}
		}
		if ( ! empty( $json ) && empty( $entries ) ) {
			return array( 'kind' => 'error' );
		}
		return array(
			'kind' => 'ok',
			'data' => $entries,
		);
	}

	/**
	 * Fetches several URLs, in parallel if possible: `WpOrg\Requests\Requests::request_multiple()` (WordPress 6.2+),
	 * `Requests::request_multiple()` (Requests 1.x, WordPress 5.8-6.1), sequential `wp_remote_get()` as last fallback
	 * and for every request that failed in the parallel round. A timeout is not repeated: the host is slow, and each further
	 * try would block the page again.
	 *
	 * @param array $requests Requests by name: array( 'url' => string, 'timeout' => int ).
	 * @return array Responses by name: array( 'code' => int, 'body' => string, 'error' => string ).
	 */
	protected function http_get_many( array $requests ) {
		$responses = array();
		if ( count( $requests ) > 1 ) {
			$responses = $this->request_multiple( $requests );
		}
		foreach ( $requests as $name => $request ) {
			if ( isset( $responses[ $name ] ) && ( '' === $responses[ $name ]['error'] || preg_match( '/timed out|cURL error 28/i', $responses[ $name ]['error'] ) ) ) {
				continue;
			}
			$responses[ $name ] = $this->request_single( $request );
		}
		return $responses;
	}

	/**
	 * Tells whether the parallel round may bypass the WordPress HTTP API. `Requests::request_multiple()` does not run
	 * the HTTP API filters, so it is used only when the site does not rely on them: no blocked external requests
	 * (`WP_HTTP_BLOCK_EXTERNAL`, `WP_ACCESSIBLE_HOSTS`), no proxy, no `pre_http_request`, `http_request_args` or
	 * `http_api_curl` filter. Otherwise all requests go through `wp_remote_get()`. The filter
	 * `evangtermine_parallel_requests` can switch the parallel round off.
	 *
	 * @param array $requests Requests by name.
	 * @return boolean
	 */
	protected function parallel_allowed( array $requests ) {
		if ( ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL ) || defined( 'WP_PROXY_HOST' ) ) {
			return false;
		}
		if ( has_filter( 'pre_http_request' ) || has_filter( 'http_request_args' ) || has_filter( 'http_api_curl' ) ) {
			return false;
		}
		if ( class_exists( 'WP_Http' ) ) {
			$http = new WP_Http();
			foreach ( $requests as $request ) {
				if ( $http->block_request( $request['url'] ) ) {
					return false;
				}
			}
		}
		return (bool) apply_filters( 'evangtermine_parallel_requests', true );
	}

	/**
	 * Parallel requests with the Requests library bundled with WordPress. Anything that is missing or has an
	 * error is repeated sequentially by the caller, except a timeout. Never throws.
	 *
	 * @param array $requests Requests by name.
	 * @return array Responses by name.
	 */
	protected function request_multiple( array $requests ) {
		if ( ! $this->parallel_allowed( $requests ) ) {
			return array();
		}
		$class = null;
		if ( class_exists( 'WpOrg\Requests\Requests' ) ) {
			$class = 'WpOrg\Requests\Requests';
		} elseif ( class_exists( 'Requests' ) ) {
			$class = 'Requests';
		}
		if ( null === $class ) {
			return array();
		}

		// Requests sets the certificates of WordPress only for single requests. Without a list of the system (some Windows
		// servers) every parallel request failed and was repeated one after the other.
		$hooks_class  = 'Requests' === $class ? 'Requests_Hooks' : 'WpOrg\Requests\Hooks';
		$certificates = static function ( $handle ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- the handle belongs to the Requests library of WordPress, which has no option for it here.
			curl_setopt( $handle, CURLOPT_CAINFO, ABSPATH . WPINC . '/certificates/ca-bundle.crt' );
		};

		$batch = array();
		foreach ( $requests as $name => $request ) {
			// URL check of the WordPress HTTP API (reject_unsafe_urls), which does not apply to Requests directly.
			// Redirects are not followed here; the sequential retry (wp_remote_get) is the only place that follows a few.
			if ( ! wp_http_validate_url( $request['url'] ) ) {
				continue;
			}
			// One object per request: Requests adds its own callbacks to it.
			$hooks = new $hooks_class();
			$hooks->register( 'curl.before_multi_add', $certificates );
			$batch[ $name ] = array(
				'url'     => $request['url'],
				'headers' => array( 'User-Agent' => $this->user_agent() ),
				'type'    => 'GET',
				'options' => array(
					'timeout'         => $request['timeout'],
					'connect_timeout' => $request['timeout'],
					'redirects'       => 0,
					'hooks'           => $hooks,
				),
			);
		}
		if ( empty( $batch ) ) {
			return array();
		}

		$responses = array();
		try {
			$raw = call_user_func( array( $class, 'request_multiple' ), $batch );
			foreach ( $raw as $name => $response ) {
				if ( is_object( $response ) && isset( $response->status_code ) ) {
					$code = (int) $response->status_code;
					// Redirects are not followed here; the sequential retry follows a few of them.
					$responses[ $name ] = array(
						'code'  => $code,
						'body'  => (string) $response->body,
						'error' => ( $code >= 300 && $code < 400 ) ? 'redirect' : '',
					);
				} elseif ( $response instanceof Throwable ) {
					$responses[ $name ] = array(
						'code'  => 0,
						'body'  => '',
						'error' => 'request failed: ' . $response->getMessage(),
					);
				}
			}
		} catch ( Throwable $e ) {
			return array();
		}
		return $responses;
	}

	/**
	 * Single request with the WordPress HTTP API.
	 *
	 * @param array $request array( 'url' => string, 'timeout' => int ).
	 * @return array array( 'code' => int, 'body' => string, 'error' => string ).
	 */
	protected function request_single( array $request ) {
		$response = wp_remote_get(
			$request['url'],
			array(
				'timeout'             => $request['timeout'],
				'redirection'         => 2,
				'reject_unsafe_urls'  => true,
				'limit_response_size' => self::MAX_RESPONSE_BYTES,
				'user-agent'          => $this->user_agent(),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'code'  => 0,
				'body'  => '',
				'error' => $response->get_error_message(),
			);
		}
		return array(
			'code'  => (int) wp_remote_retrieve_response_code( $response ),
			'body'  => (string) wp_remote_retrieve_body( $response ),
			'error' => '',
		);
	}

	/**
	 * User agent of the requests.
	 *
	 * @return string
	 */
	private function user_agent() {
		return 'evangtermine/' . ET_VERSION . ' Wordpress-Plugin';
	}

	/**
	 * Builds a result.
	 *
	 * @param string $status STATUS_*.
	 * @param mixed  $data   Data.
	 * @param bool   $stale  True if the data is a stale copy.
	 * @param bool   $cached True if the data comes from the cache.
	 * @param int    $http   HTTP code of a failed request.
	 * @return array
	 */
	private function result( $status, $data = null, $stale = false, $cached = false, $http = 0 ) {
		return array(
			'status' => $status,
			'data'   => $data,
			'stale'  => $stale,
			'cached' => $cached,
			'http'   => $http,
		);
	}
}
