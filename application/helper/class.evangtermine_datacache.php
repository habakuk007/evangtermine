<?php
/**
 * Cache of the data layer (issue #108): transients with a fresh and a stale copy, TTL jitter, negative cache,
 * refresh lock and a per-client limit for cold misses.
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
	const STALE_TTL          = 604800;
	const STALE_TTL_LOOKUP   = 2592000;
	const LOCK_TTL           = 30;
	const JITTER_PERCENT     = 10;
	const COLD_MISS_LIMIT    = 30;
	const COLD_MISS_WINDOW   = 60;
	const TRANSIENT_PREFIX   = 'et_dl_';
	const TRANSIENT_STALE    = 'et_ds_';
	const TRANSIENT_LOCK     = 'et_dk_';
	const TRANSIENT_COLD     = 'et_dc_';
	const NEGATIVE_NOT_FOUND = 'not_found';

	/**
	 * Cache key (transient name, at most 172 characters) of an entry.
	 *
	 * @param string $prefix One of the TRANSIENT_* prefixes.
	 * @param string $type   Entry type (list, event, count, day, lookup).
	 * @param string $id     Normalised identifier (parameter string, event ID, endpoint).
	 * @return string
	 */
	public static function key( $prefix, $type, $id ) {
		return $prefix . substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $type ) ), 0, 12 ) . '_' . md5( (string) $id );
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
	 * Stores data as fresh entry and, optionally, as stale copy.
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
		set_transient( self::key( self::TRANSIENT_PREFIX, $type, $id ), $envelope, self::jitter( $ttl ) );
		if ( $stale_ttl > 0 ) {
			set_transient( self::key( self::TRANSIENT_STALE, $type, $id ), $envelope, $stale_ttl );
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
		set_transient( self::key( self::TRANSIENT_PREFIX, $type, $id ), $envelope, self::jitter( self::TTL_NEGATIVE ) );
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
	 * Counts a remote fetch caused by a cold miss (an ID that is not cached, triggered by an event URL or the REST
	 * endpoint) and tells whether the client is still below the limit (30 per minute).
	 *
	 * The counter is best-effort as well (not atomic). The transient holds a hash of the address for one minute.
	 *
	 * @param string $client Client identifier, normally the IP address.
	 * @return boolean False above the limit: the caller answers 429 without contacting the remote host.
	 */
	public static function cold_miss_allowed( $client ) {
		$key   = self::TRANSIENT_COLD . md5( (string) $client );
		$limit = (int) apply_filters( 'evangtermine_cold_miss_limit', self::COLD_MISS_LIMIT );
		$entry = get_transient( $key );
		$now   = time();

		if ( ! is_array( $entry ) || ! isset( $entry['count'], $entry['start'] ) || $now - (int) $entry['start'] >= self::COLD_MISS_WINDOW ) {
			$entry = array(
				'count' => 0,
				'start' => $now,
			);
		}
		if ( $entry['count'] >= $limit ) {
			return false;
		}
		++$entry['count'];
		set_transient( $key, $entry, self::COLD_MISS_WINDOW );
		return true;
	}

	/**
	 * Client identifier for the cold-miss limit: the IP address of the connection. Forwarding headers are not trusted;
	 * sites behind a proxy set the address with the filter.
	 *
	 * @return string
	 */
	public static function client_id() {
		$ip = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return (string) apply_filters( 'evangtermine_client_ip', $ip );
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
