<?php
/**
 * Diagnostics of the data layer cache (issue #109): cache index, hit and miss counters, last remote error.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the data for the diagnostics block of the settings page.
 *
 * - The cache index (non-autoload option) lists the entries that remote fetches stored. It is written once per
 *   request at most, and only when a request stored new data, never on cache hits.
 * - Hit and miss counters and the last remote error are collected in a transient (once per request that used the
 *   cache) and added to the index at most every 5 minutes, together with an index write.
 * - A marker transient shows an external flush: if it is gone while the index still lists live entries, something
 *   else (a persistent object cache flush, a cleanup plugin) deleted the transients.
 */
class Evangtermine_Cachestats {

	const OPTION_INDEX   = 'evangtermine_cache_index';
	const TRANSIENT_PEND = 'evangtermine_dg_stats';
	const TRANSIENT_MARK = 'evangtermine_dg_marker';
	const MERGE_INTERVAL = 300;
	const MAX_ENTRIES    = 2000;
	const MARKER_TTL     = 2592000;
	const PENDING_TTL    = 86400;
	const ERROR_MAX_LEN  = 200;
	const HIT_SAMPLE     = 10;

	/**
	 * Entry types in the order of the diagnostics table.
	 */
	const TYPES = array( 'list', 'count', 'event', 'day', 'lookup' );

	/**
	 * Data of this request that is not yet written.
	 *
	 * @var array
	 */
	private static $request = array(
		'entries' => array(),
		'hits'    => 0,
		'misses'  => 0,
		'error'   => null,
		'ok'      => 0,
	);

	/**
	 * True if the last prune had to drop entries (the index is a diagnostics aid and bounded in size).
	 *
	 * @var boolean
	 */
	private static $truncated = false;

	/**
	 * True once the shutdown hook is registered.
	 *
	 * @var boolean
	 */
	private static $hooked = false;

	/**
	 * Counts a cache hit of this request.
	 */
	public static function hit() {
		++self::$request['hits'];
		self::hook();
	}

	/**
	 * Counts a cache miss of this request (the entry had to be fetched, or the stale copy was served).
	 */
	public static function miss() {
		++self::$request['misses'];
		self::hook();
	}

	/**
	 * Remembers a failed remote fetch (HTTP status or timeout).
	 *
	 * @param string $type  Entry type.
	 * @param int    $code  HTTP status, 0 if there was no answer.
	 * @param string $error Error text of the HTTP API.
	 */
	public static function error( $type, $code, $error ) {
		self::$request['error'] = array(
			'time'  => time(),
			'type'  => (string) $type,
			'code'  => (int) $code,
			'error' => substr( sanitize_text_field( (string) $error ), 0, self::ERROR_MAX_LEN ),
		);
		self::hook();
	}

	/**
	 * Remembers an entry that a remote fetch stored (written to the index at the end of the request).
	 *
	 * @param string $key       Transient name of the fresh copy.
	 * @param string $type      Entry type.
	 * @param int    $ttl       Seconds the fresh copy lives.
	 * @param int    $stale_ttl Seconds the stale copy lives, 0 for none.
	 * @param int    $size      Size of the stored envelope in bytes.
	 */
	public static function stored( $key, $type, $ttl, $stale_ttl, $size ) {
		$now                              = time();
		self::$request['entries'][ $key ] = array(
			't' => (string) $type,
			's' => $now,
			'e' => $now + (int) $ttl,
			'x' => $stale_ttl > 0 ? $now + (int) $stale_ttl : 0,
			'z' => (int) $size,
		);
		self::$request['ok']              = $now;
		self::hook();
	}

	/**
	 * Registers the write at the end of the request (once).
	 */
	private static function hook() {
		if ( ! self::$hooked ) {
			self::$hooked = true;
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 5 );
		}
	}

	/**
	 * Resets the data of this request (tests).
	 */
	public static function reset_request() {
		self::$request = array(
			'entries' => array(),
			'hits'    => 0,
			'misses'  => 0,
			'error'   => null,
			'ok'      => 0,
		);
	}

	/**
	 * Empty index structure.
	 *
	 * @return array
	 */
	public static function empty_index() {
		return array(
			'entries'  => array(),
			'hits'     => 0,
			'misses'   => 0,
			'since'    => time(),
			'merged'   => 0,
			'last_ok'  => 0,
			'error'    => null,
			'external' => 0,
			'cleared'  => null,
			'cut'      => false,
		);
	}

	/**
	 * Index from the option (always complete).
	 *
	 * @return array
	 */
	public static function index() {
		$index = get_option( self::OPTION_INDEX );
		if ( ! is_array( $index ) ) {
			return self::empty_index();
		}
		return array_merge( self::empty_index(), $index );
	}

	/**
	 * Writes the data of this request. Called at shutdown.
	 *
	 * The transient with the counters is written for every request that used the cache. The index option is only
	 * written if this request stored new data, and then at most once.
	 */
	public static function flush() {
		$request = self::$request;
		self::reset_request();

		$has_counts = $request['hits'] > 0 || $request['misses'] > 0 || null !== $request['error'];
		if ( ! $has_counts && empty( $request['entries'] ) ) {
			return;
		}

		// Without a persistent object cache every transient write is a write to the options table, and a page that is
		// served from the cache should cost none. Requests that only had hits are therefore counted on a sample
		// (one in HIT_SAMPLE, counted HIT_SAMPLE times); requests with a miss, an error or a store already caused a
		// remote fetch and are counted exactly. With a persistent object cache every request is counted exactly.
		if ( $request['hits'] > 0 && 0 === $request['misses'] && null === $request['error'] && empty( $request['entries'] ) && ! wp_using_ext_object_cache() ) {
			if ( 1 !== wp_rand( 1, self::HIT_SAMPLE ) ) {
				return;
			}
			$request['hits'] *= self::HIT_SAMPLE;
		}

		$pending = self::pending();
		$now     = time();

		$pending['hits']   += $request['hits'];
		$pending['misses'] += $request['misses'];
		if ( null !== $request['error'] ) {
			$pending['error'] = $request['error'];
		}

		if ( empty( $request['entries'] ) ) {
			if ( $has_counts ) {
				set_transient( self::TRANSIENT_PEND, $pending, self::PENDING_TTL );
			}
			return;
		}

		// New data was stored: write the index (once), merge the counters if the last merge is 5 minutes ago.
		$index = self::index();
		$index = self::check_external_flush( $index, $now );
		foreach ( $request['entries'] as $key => $entry ) {
			$index['entries'][ $key ] = $entry;
		}
		$index['entries'] = self::prune( $index['entries'], $now );
		if ( self::$truncated ) {
			$index['cut'] = $now; // Time of the cut: the dropped entries are gone after the stale TTL at the latest.
		}
		$index['last_ok'] = max( (int) $index['last_ok'], (int) $request['ok'] );

		if ( $now - (int) $index['merged'] >= self::MERGE_INTERVAL ) {
			$index['hits']   += $pending['hits'];
			$index['misses'] += $pending['misses'];
			if ( null !== $pending['error'] ) {
				$index['error'] = $pending['error'];
			}
			$index['merged'] = $now;
			$pending         = array(
				'hits'   => 0,
				'misses' => 0,
				'error'  => null,
			);
			delete_transient( self::TRANSIENT_PEND );
		} elseif ( $has_counts ) {
			set_transient( self::TRANSIENT_PEND, $pending, self::PENDING_TTL );
		}

		update_option( self::OPTION_INDEX, $index, false );
		set_transient( self::TRANSIENT_MARK, 1, self::MARKER_TTL );
	}

	/**
	 * Counters and error that are not yet merged into the index.
	 *
	 * @return array
	 */
	private static function pending() {
		$pending = get_transient( self::TRANSIENT_PEND );
		if ( ! is_array( $pending ) ) {
			$pending = array();
		}
		return array_merge(
			array(
				'hits'   => 0,
				'misses' => 0,
				'error'  => null,
			),
			$pending
		);
	}

	/**
	 * Removes expired entries (fresh and stale copy gone) and keeps at most MAX_ENTRIES (the ones that expire last).
	 *
	 * @param array $entries Entries by key.
	 * @param int   $now     Current time.
	 * @return array
	 */
	private static function prune( array $entries, $now ) {
		foreach ( $entries as $key => $entry ) {
			if ( self::entry_end( $entry ) <= $now ) {
				unset( $entries[ $key ] );
			}
		}
		self::$truncated = false;
		if ( count( $entries ) > self::MAX_ENTRIES ) {
			self::$truncated = true;
			uasort(
				$entries,
				function ( $a, $b ) {
					return self::entry_end( $b ) - self::entry_end( $a );
				}
			);
			$entries = array_slice( $entries, 0, self::MAX_ENTRIES, true );
		}
		return $entries;
	}

	/**
	 * Time at which the last copy of an entry is gone.
	 *
	 * @param array $entry Index entry.
	 * @return int
	 */
	private static function entry_end( array $entry ) {
		return max( (int) $entry['e'], (int) $entry['x'] );
	}

	/**
	 * Detects an external flush: the marker transient is gone, but the index lists live entries. The index then
	 * forgets them and remembers the time of the finding.
	 *
	 * @param array $index Index.
	 * @param int   $now   Current time.
	 * @return array Index (changed if a flush was found).
	 */
	private static function check_external_flush( array $index, $now ) {
		if ( false !== get_transient( self::TRANSIENT_MARK ) ) {
			return $index;
		}
		foreach ( $index['entries'] as $entry ) {
			if ( self::entry_end( $entry ) > $now ) {
				$index['entries']  = array();
				$index['external'] = $now;
				break;
			}
		}
		return $index;
	}

	/**
	 * Called by the settings page: finds an external flush even if no request stored data since.
	 */
	public static function detect_external_flush() {
		$index   = self::index();
		$changed = self::check_external_flush( $index, time() );
		if ( $changed !== $index ) {
			update_option( self::OPTION_INDEX, $changed, false );
		}
		if ( false === get_transient( self::TRANSIENT_MARK ) ) {
			set_transient( self::TRANSIENT_MARK, 1, self::MARKER_TTL );
		}
	}

	/**
	 * Called by "Clear cache": forgets the entries and the counters, keeps the time of the clearing.
	 *
	 * @param array $purged Names of the page cache plugins that were purged.
	 */
	public static function after_clear( array $purged ) {
		self::reset_request();
		$index            = self::empty_index();
		$index['cleared'] = array(
			'time'   => time(),
			'purged' => array_values( $purged ),
		);
		$old              = self::index();
		$index['last_ok'] = (int) $old['last_ok'];
		$index['error']   = $old['error'];
		update_option( self::OPTION_INDEX, $index, false );
		delete_transient( self::TRANSIENT_PEND );
		set_transient( self::TRANSIENT_MARK, 1, self::MARKER_TTL );
	}

	/**
	 * Values for the diagnostics block.
	 *
	 * @return array {
	 *     @type array   $types    Per type: count and size in bytes.
	 *     @type int     $count    Number of live entries.
	 *     @type int     $size     Size of the fresh and stale copies together, bytes.
	 *     @type int     $oldest   Time the oldest live entry was stored, 0 if none.
	 *     @type int     $newest   Time the newest live entry was stored, 0 if none.
	 *     @type int     $hits     Hits since the last reset.
	 *     @type int     $misses   Misses since the last reset.
	 *     @type int     $since    Time of the last reset.
	 *     @type boolean $ext      Persistent object cache active.
	 *     @type int     $external Time an external flush was found, 0 if none.
	 *     @type boolean $truncated The index dropped entries (more than MAX_ENTRIES), the numbers are approximate.
	 *     @type array   $cleared  Last clearing (time, purged) or null.
	 *     @type array   $error    Last remote error or null.
	 *     @type int     $last_ok  Time of the last successful fetch, 0 if none.
	 * }
	 */
	public static function diagnostics() {
		$index   = self::index();
		$pending = self::pending();
		$now     = time();
		$types   = array();
		foreach ( self::TYPES as $type ) {
			$types[ $type ] = array(
				'count' => 0,
				'size'  => 0,
			);
		}
		$count  = 0;
		$size   = 0;
		$oldest = 0;
		$newest = 0;
		foreach ( $index['entries'] as $entry ) {
			if ( self::entry_end( $entry ) <= $now || ! isset( $types[ $entry['t'] ] ) ) {
				continue;
			}
			++$types[ $entry['t'] ]['count'];
			$types[ $entry['t'] ]['size'] += (int) $entry['z'];
			++$count;
			$size  += (int) $entry['z'];
			$stamp  = (int) $entry['s'];
			$oldest = ( 0 === $oldest || $stamp < $oldest ) ? $stamp : $oldest;
			$newest = max( $newest, $stamp );
		}
		$error = $index['error'];
		if ( null !== $pending['error'] && ( ! is_array( $error ) || $pending['error']['time'] >= $error['time'] ) ) {
			$error = $pending['error'];
		}
		return array(
			'types'     => $types,
			'count'     => $count,
			'size'      => $size,
			'oldest'    => $oldest,
			'newest'    => $newest,
			'hits'      => (int) $index['hits'] + (int) $pending['hits'],
			'misses'    => (int) $index['misses'] + (int) $pending['misses'],
			'since'     => (int) $index['since'],
			'ext'       => (bool) wp_using_ext_object_cache(),
			'external'  => (int) $index['external'],
			'truncated' => ! empty( $index['cut'] ) && time() - (int) $index['cut'] < Evangtermine_Datacache::STALE_TTL,
			'cleared'   => $index['cleared'],
			'error'     => $error,
			'last_ok'   => (int) $index['last_ok'],
		);
	}
}
