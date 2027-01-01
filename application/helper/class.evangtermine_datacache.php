<?php
/**
 * Cache of the data layer (issue #108): transients with a fresh and a stale copy, TTL jitter, negative cache,
 * refresh lock and a limit per site for cold misses.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores remote data as transients. Every entry has a fresh copy (short TTL) and, for the data that matters when the
 * remote host is down, a stale copy (long TTL) that is served on errors and while another request refreshes.
 */
class Evangtermine_Datacache {

	/**
	 * Default fresh TTLs in seconds (the settings page may override them in a later issue).
	 */
	const TTL_LIST           = 900;
	const TTL_LIST_VISITOR   = 300;
	const TTL_EVENT          = 3600;
	const TTL_DAY            = 3600;
	const TTL_LOOKUP         = 86400;
	const TTL_NEGATIVE       = 600;
	const BROWSER_TTL        = 900;
	const STALE_TTL          = 604800;
	const STALE_TTL_VISITOR  = 3600;
	const STALE_TTL_RANGE    = 86400;
	const STALE_TTL_LOOKUP   = 2592000;
	const LOCK_TTL           = 30;
	const JITTER_PERCENT     = 10;
	const COLD_MISS_LIMIT    = 120;
	const KNOWN_EVENT_LIMIT  = 600;
	const COLD_MISS_WINDOW   = 60;
	const TRANSIENT_PREFIX   = 'evangtermine_dl_';
	const TRANSIENT_STALE    = 'evangtermine_ds_';
	const TRANSIENT_LOCK     = 'evangtermine_dk_';
	const TRANSIENT_COLD     = 'evangtermine_dc_';
	const NEGATIVE_NOT_FOUND = 'not_found';

	const OPTION_GENERATION = 'evangtermine_cache_gen';
	const OPTION_TTL_LIST   = 'evangtermine_ttl_list';
	const OPTION_TTL_EVENT  = 'evangtermine_ttl_event';
	const TTL_MIN_MINUTES   = 1;
	const TTL_MAX_MINUTES   = 1440;

	/**
	 * Fresh TTL of lists in seconds, from the setting (minutes; default 15, validated).
	 *
	 * @return int
	 */
	public static function ttl_list() {
		return self::minutes_option( self::OPTION_TTL_LIST, self::TTL_LIST ) * 60;
	}

	/**
	 * Fresh TTL of lists with visitor input (filters, search): 5 minutes, but never longer than the list TTL.
	 *
	 * @return int
	 */
	public static function ttl_list_visitor() {
		return min( self::TTL_LIST_VISITOR, self::ttl_list() );
	}

	/**
	 * Fresh TTL of single events and day lists in seconds, from the setting (minutes; default 60, validated).
	 *
	 * @return int
	 */
	public static function ttl_event() {
		return self::minutes_option( self::OPTION_TTL_EVENT, self::TTL_EVENT ) * 60;
	}

	/**
	 * Reads a TTL setting in minutes and returns a value inside the allowed range (the default if it is not a number).
	 *
	 * @param string $option  Option name.
	 * @param int    $default Default in seconds.
	 * @return int Minutes.
	 */
	private static function minutes_option( $option, $default ) {
		$value = get_option( $option, '' );
		if ( ! is_scalar( $value ) || ! preg_match( '/^[0-9]{1,6}$/', trim( (string) $value ) ) ) {
			return (int) ( $default / 60 );
		}
		return max( self::TTL_MIN_MINUTES, min( self::TTL_MAX_MINUTES, (int) $value ) );
	}

	/**
	 * Generation of the cache, read once per request.
	 *
	 * @var int|null
	 */
	private static $generation = null;

	/**
	 * Generation number that is part of every cache key. "Clear cache" raises it, so entries of an older generation
	 * are never read again, with or without a persistent object cache and however many entries there are. They
	 * expire on their own; the clearing also deletes the ones it knows as a best-effort cleanup of space.
	 *
	 * @return int
	 */
	public static function generation() {
		if ( null === self::$generation ) {
			self::$generation = max( 1, (int) get_option( self::OPTION_GENERATION, 1 ) );
		}
		return self::$generation;
	}

	/**
	 * Starts a new generation (called by "Clear cache").
	 *
	 * @return int The new generation.
	 */
	public static function new_generation() {
		$current          = max( self::generation(), (int) get_option( self::OPTION_GENERATION, 1 ) );
		self::$generation = $current + 1;
		update_option( self::OPTION_GENERATION, self::$generation, true );
		return self::$generation;
	}

	/**
	 * Lets browsers keep the answer of a REST route, at most 15 minutes: the time adds to the age of the data in the cache
	 * of the plugin (#345). `Expires` is needed too: without it `mod_expires` appends the default
	 * of the server (often 30 days) to `Cache-Control` (#309).
	 *
	 * @param WP_REST_Response $response Response.
	 * @param int              $ttl      Seconds.
	 * @return void
	 */
	public static function browser_cache( $response, $ttl ) {
		$ttl = min( self::BROWSER_TTL, max( 0, (int) $ttl ) );
		$response->header( 'Cache-Control', 'public, max-age=' . $ttl );
		$response->header( 'Expires', gmdate( 'D, d M Y H:i:s', time() + $ttl ) . ' GMT' );
	}

	/**
	 * Hook `template_redirect`: browsers ask the server each time for a page with events. Otherwise `mod_expires` lets them
	 * keep it for the default of the server, often 30 days (#338). A page cache on the server may still store the page.
	 *
	 * @return void
	 */
	public static function browsers_ask_again() {
		if ( self::is_page_with_events() ) {
			self::send_ask_again();
		}
	}

	/**
	 * Redirect of the plugin; ends the request. Browsers ask again each time: `mod_expires` would let them keep the redirect
	 * for up to 30 days, although the setting or the date of the event has changed (#345).
	 *
	 * @param string $url    Address on this site.
	 * @param int    $status 301 or 302.
	 * @return void
	 */
	public static function redirect( $url, $status ) {
		self::send_ask_again();
		wp_safe_redirect( $url, $status, 'Evangelische Termine' );
		exit;
	}

	/**
	 * Sends the headers with which browsers ask the server each time, unless `Cache-Control` is set already.
	 *
	 * @return void
	 */
	private static function send_ask_again() {
		if ( headers_sent() ) {
			return;
		}
		foreach ( headers_list() as $header ) {
			// Set by WordPress (logged-in users, errors) or by another plugin.
			if ( 0 === stripos( $header, 'Cache-Control:' ) ) {
				return;
			}
		}
		header( 'Cache-Control: max-age=0, must-revalidate' );
		header( 'Expires: ' . gmdate( 'D, d M Y H:i:s' ) . ' GMT' );
	}

	/**
	 * Whether the request is for an event page, the page of a series, a page with a shortcode of the plugin or a list with parameters.
	 *
	 * @return bool
	 */
	public static function is_page_with_events() {
		if ( 0 !== Evangtermine_Eventpage::get_status() || 0 !== Evangtermine_Seriespage::get_status() ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the names of the parameters, nothing is changed.
		foreach ( array_keys( $_GET ) as $name ) {
			if ( 0 === strpos( (string) $name, 'et_' ) || 'etID' === $name ) {
				return true;
			}
		}
		$post = is_singular() ? get_post() : null;
		if ( ! $post ) {
			return false;
		}
		foreach ( array( 'et_veranstalter', 'et_teaser', 'et_panels', 'et_minical', 'et_detail' ) as $shortcode ) {
			if ( has_shortcode( $post->post_content, $shortcode ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Address of a REST route that changes with every update and with "Clear cache", so that no browser uses an answer
	 * from before (#309). The route ignores the parameter.
	 *
	 * @param string $url Address of the route.
	 * @return string
	 */
	public static function versioned_url( $url ) {
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'et_v=' . rawurlencode( ET_ASSET_VERSION . '-' . self::generation() );
	}

	/**
	 * Forgets the generation read in this request (tests).
	 */
	public static function reset_generation() {
		self::$generation = null;
	}

	/**
	 * Cache key (transient name, at most 172 characters) of an entry.
	 *
	 * @param string $prefix One of the TRANSIENT_* prefixes.
	 * @param string $type   Entry type (list, event, count, day, lookup).
	 * @param string $id     Normalised identifier (parameter string, event ID, endpoint).
	 * @return string
	 */
	public static function key( $prefix, $type, $id ) {
		return $prefix . self::generation() . '_' . substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $type ) ), 0, 12 ) . '_' . md5( (string) $id );
	}

	/**
	 * Adds a random +/- 10 % to a TTL so that entries written together do not expire together.
	 *
	 * @param int $ttl TTL in seconds.
	 * @return int
	 */
	public static function jitter( $ttl ) {
		$ttl   = max( 1, (int) $ttl );
		$delta = (int) floor( $ttl * self::JITTER_PERCENT / 100 );
		if ( $delta < 1 ) {
			return $ttl;
		}
		return $ttl + wp_rand( -$delta, $delta );
	}

	/**
	 * Fresh entry.
	 *
	 * @param string $type Entry type.
	 * @param string $id   Identifier.
	 * @return array|null Envelope array( 'data' => mixed, 'neg' => string|null, 'time' => int ) or null.
	 */
	public static function get_fresh( $type, $id ) {
		return self::read( self::key( self::TRANSIENT_PREFIX, $type, $id ) );
	}

	/**
	 * Stale copy of an entry.
	 *
	 * @param string $type Entry type.
	 * @param string $id   Identifier.
	 * @return array|null Envelope or null.
	 */
	public static function get_stale( $type, $id ) {
		return self::read( self::key( self::TRANSIENT_STALE, $type, $id ) );
	}

	/**
	 * Stores data as fresh entry and, optionally, as stale copy. A stale copy that lasts longer keeps its expiry: a request
	 * with a made-up address must not shorten the copy of a real event (D45).
	 *
	 * @param string $type      Entry type.
	 * @param string $id        Identifier.
	 * @param mixed  $data      Data to store.
	 * @param int    $ttl       Fresh TTL in seconds (jitter is added).
	 * @param int    $stale_ttl TTL of the stale copy, 0 for none.
	 */
	public static function store( $type, $id, $data, $ttl, $stale_ttl = self::STALE_TTL ) {
		$envelope = array(
			'data' => $data,
			'neg'  => null,
			'time' => time(),
		);
		$key      = self::key( self::TRANSIENT_PREFIX, $type, $id );
		$fresh    = self::jitter( $ttl );
		set_transient( $key, $envelope, $fresh );
		if ( $stale_ttl > 0 ) {
			$old               = self::get_stale( $type, $id );
			$stale_ttl         = max( $stale_ttl, isset( $old['until'] ) ? (int) $old['until'] - time() : 0 );
			$envelope['until'] = time() + $stale_ttl;
			set_transient( self::key( self::TRANSIENT_STALE, $type, $id ), $envelope, $stale_ttl );
		}
		Evangtermine_Cachestats::stored( $key, $type, $fresh, $stale_ttl, strlen( maybe_serialize( $envelope ) ) );
	}

	/**
	 * Keeps an existing stale copy for STALE_TTL from now on.
	 *
	 * @param string $type Entry type.
	 * @param string $id   Identifier.
	 * @return void
	 */
	public static function keep_stale( $type, $id ) {
		$envelope = self::get_stale( $type, $id );
		if ( null !== $envelope ) {
			$envelope['until'] = time() + self::STALE_TTL;
			set_transient( self::key( self::TRANSIENT_STALE, $type, $id ), $envelope, self::STALE_TTL );
		}
	}

	/**
	 * Negative cache: "does not exist" or "out of scope" for 10 minutes, so repeated requests cause no remote calls.
	 *
	 * @param string $type   Entry type.
	 * @param string $id     Identifier.
	 * @param string $reason Reason, e.g. NEGATIVE_NOT_FOUND.
	 */
	public static function store_negative( $type, $id, $reason = self::NEGATIVE_NOT_FOUND ) {
		$envelope = array(
			'data' => null,
			'neg'  => (string) $reason,
			'time' => time(),
		);
		$key      = self::key( self::TRANSIENT_PREFIX, $type, $id );
		$fresh    = self::jitter( self::TTL_NEGATIVE );
		set_transient( $key, $envelope, $fresh );
		Evangtermine_Cachestats::stored( $key, $type, $fresh, 0, strlen( maybe_serialize( $envelope ) ) );
		// A deleted event must not be served from an old stale copy.
		delete_transient( self::key( self::TRANSIENT_STALE, $type, $id ) );
	}

	/**
	 * Removes an entry (fresh and stale copy).
	 *
	 * @param string $type Entry type.
	 * @param string $id   Identifier.
	 */
	public static function delete( $type, $id ) {
		delete_transient( self::key( self::TRANSIENT_PREFIX, $type, $id ) );
		delete_transient( self::key( self::TRANSIENT_STALE, $type, $id ) );
	}

	/**
	 * Takes the refresh lock of an entry. Only the request that gets the lock fetches from the remote host; parallel
	 * requests get the stale copy (without a stale copy they fetch as well). The lock expires after 30 seconds, so a
	 * crashed request cannot block the entry. It is best-effort: check and set on a transient are not atomic, so two
	 * requests can occasionally both get it. The stale copy is the safety net, not the lock.
	 *
	 * @param string $type Entry type.
	 * @param string $id   Identifier.
	 * @return boolean True if this request holds the lock now.
	 */
	public static function acquire_lock( $type, $id ) {
		$key = self::key( self::TRANSIENT_LOCK, $type, $id );
		if ( false !== get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, 1, self::LOCK_TTL );
		return true;
	}

	/**
	 * Releases the refresh lock.
	 *
	 * @param string $type Entry type.
	 * @param string $id   Identifier.
	 */
	public static function release_lock( $type, $id ) {
		delete_transient( self::key( self::TRANSIENT_LOCK, $type, $id ) );
	}

	/**
	 * Decisions of cold_miss_allowed() in this request.
	 *
	 * @var bool[]
	 */
	private static $cold_miss = array();

	/**
	 * Counts a page view that needs a remote fetch which visitors can trigger at will (a search or filter, an event URL, the
	 * REST endpoint) and tells whether the site is still below its limit per minute.
	 *
	 * There is one limit for the whole site: an IP address says nothing about the visitor behind a proxy or CDN. Events the
	 * plugin knows have their own, higher limit, so that a search engine can read the sitemap. A page view counts once,
	 * whatever it fetches. The counter is best-effort (not atomic).
	 *
	 * @param bool $known Whether the request is for a known event, see Evangtermine_Datalayer::known_event_date().
	 * @return boolean False above the limit: the remote host must not be contacted.
	 */
	public static function cold_miss_allowed( $known = false ) {
		$name = $known ? 'known' : 'site';
		if ( isset( self::$cold_miss[ $name ] ) ) {
			return self::$cold_miss[ $name ];
		}
		$limit = $known
			? (int) apply_filters( 'evangtermine_known_event_limit', self::KNOWN_EVENT_LIMIT )
			: (int) apply_filters( 'evangtermine_cold_miss_limit', self::COLD_MISS_LIMIT );
		$key   = self::TRANSIENT_COLD . $name;
		$entry = get_transient( $key );
		$now   = time();

		if ( ! is_array( $entry ) || ! isset( $entry['count'], $entry['start'] ) || $now - (int) $entry['start'] >= self::COLD_MISS_WINDOW ) {
			$entry = array(
				'count' => 0,
				'start' => $now,
			);
		}
		$allowed = $entry['count'] < $limit;
		if ( $allowed ) {
			++$entry['count'];
			set_transient( $key, $entry, self::COLD_MISS_WINDOW );
		}
		self::$cold_miss[ $name ] = $allowed;
		return $allowed;
	}

	/**
	 * Forgets the decisions of this request (tests).
	 */
	public static function reset_cold_miss() {
		self::$cold_miss = array();
	}

	/**
	 * Reads and validates an envelope.
	 *
	 * @param string $key Transient name.
	 * @return array|null
	 */
	private static function read( $key ) {
		$envelope = get_transient( $key );
		if ( ! is_array( $envelope ) || ! array_key_exists( 'data', $envelope ) || ! array_key_exists( 'neg', $envelope ) ) {
			return null;
		}
		return $envelope;
	}
}
