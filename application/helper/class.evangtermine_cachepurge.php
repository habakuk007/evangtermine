<?php
/**
 * "Clear cache" (issue #109): deletes the data of the plugin and purges the page caches of other plugins.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clears the transients of the data layer and calls the purge function of the detected page-cache plugins.
 */
class Evangtermine_Cachepurge {

	/**
	 * Options that change the output of the lists and pages; `evangtermine_base_path` is the address of the event pages.
	 */
	const OUTPUT_OPTIONS = array( 'vid', 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost', 'evangtermine_mode', 'evangtermine_page_id', 'evangtermine_base_path', 'evangtermine_popup', 'evangtermine_scope', 'evangtermine_calendar_page', 'evangtermine_base_view', 'evangtermine_internal_robots', 'evangtermine_matomo', 'evangtermine_google_maps', 'evangtermine_map', 'evangtermine_series', 'evangtermine_feed_links' );

	/**
	 * Version and build of the plugin at the last request.
	 */
	const OPTION_VERSION = 'evangtermine_version';

	/**
	 * Registers the hooks: a changed setting empties the page caches, otherwise visitors keep the old output.
	 *
	 * @return void
	 */
	public static function register() {
		// Late: after the upgrade to 4.0, whose result the new pages show.
		add_action( 'init', array( __CLASS__, 'check_version' ), 30 );
		foreach ( self::OUTPUT_OPTIONS as $name ) {
			add_action( 'add_option_' . $name, array( __CLASS__, 'purge_later' ), 10, 0 );
			add_action( 'update_option_' . $name, array( __CLASS__, 'on_update' ), 10, 2 );
		}
	}

	/**
	 * First request after an update of the plugin: clears everything, like the button. The request that installs the update
	 * still runs the old code, and WordPress does not call the activation hook for an update.
	 *
	 * The build tells two ZIPs with the same version number apart (#305). It is part of the code, so this works however the
	 * files got there, also on a site of a network whose main site does not use the plugin.
	 *
	 * @return void
	 */
	public static function check_version() {
		$installed = ET_VERSION . '|' . ET_BUILD;
		if ( get_option( self::OPTION_VERSION ) === $installed ) {
			return;
		}
		// Stored first and only once: another request at the same time does not clear again.
		if ( update_option( self::OPTION_VERSION, $installed ) ) {
			self::clear_all();
		}
	}

	/**
	 * A setting was stored. A number and the same number as text are no change (the ID of the event page from the form).
	 *
	 * @param mixed $old   Old value.
	 * @param mixed $value New value.
	 * @return void
	 */
	public static function on_update( $old, $value ) {
		if ( (string) maybe_serialize( $old ) !== (string) maybe_serialize( $value ) ) {
			self::purge_later();
		}
	}

	/**
	 * Empties the page caches at the end of the request, once for all changes.
	 *
	 * @return void
	 */
	public static function purge_later() {
		if ( ! has_action( 'shutdown', array( __CLASS__, 'purge_page_caches' ) ) ) {
			add_action( 'shutdown', array( __CLASS__, 'purge_page_caches' ), 5, 0 );
		}
	}

	/**
	 * Keeps a temporary message ("too many requests", "currently unavailable") or an incomplete list out of the page
	 * caches. A shortcode runs after the headers were sent, so the constant is the part that works there: the common page
	 * cache plugins read it at the end of the request.
	 *
	 * @return void
	 */
	public static function prevent_page_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Constant of the page cache plugins.
		}
		do_action( 'litespeed_control_set_nocache', 'evangtermine' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook of the LiteSpeed Cache plugin.
		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	/**
	 * Page-cache plugins: label => array( detection, purge ). Both are callables.
	 *
	 * The hook names of other plugins cannot carry our prefix.
	 *
	 * @return array
	 */
	private static function purgers() {
		$purgers = array(
			'WP Rocket'                  => array(
				function () {
					return function_exists( 'rocket_clean_domain' );
				},
				function () {
					rocket_clean_domain();
				},
			),
			'LiteSpeed Cache'            => array(
				function () {
					return defined( 'LSCWP_V' ) || has_action( 'litespeed_purge_all' );
				},
				function () {
					do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook of the LiteSpeed Cache plugin.
				},
			),
			'WP Super Cache'             => array(
				function () {
					return function_exists( 'wp_cache_clear_cache' );
				},
				function () {
					wp_cache_clear_cache();
				},
			),
			'W3 Total Cache'             => array(
				function () {
					return function_exists( 'w3tc_flush_all' );
				},
				function () {
					w3tc_flush_all();
				},
			),
			'WP Fastest Cache'           => array(
				function () {
					return function_exists( 'wpfc_clear_all_cache' );
				},
				function () {
					wpfc_clear_all_cache( true );
				},
			),
			'Cache Enabler'              => array(
				function () {
					return class_exists( 'Cache_Enabler' ) && method_exists( 'Cache_Enabler', 'clear_complete_cache' );
				},
				function () {
					Cache_Enabler::clear_complete_cache();
				},
			),
			'SiteGround Speed Optimizer' => array(
				function () {
					return function_exists( 'sg_cachepress_purge_cache' );
				},
				function () {
					sg_cachepress_purge_cache();
				},
			),
			'Breeze'                     => array(
				function () {
					return has_action( 'breeze_clear_all_cache' );
				},
				function () {
					do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Hook of the Breeze plugin.
				},
			),
		);
		/**
		 * Adds page-cache plugins to the purge of "Clear cache".
		 *
		 * @param array $purgers Label => array( detection callable returning bool, purge callable ).
		 */
		return apply_filters( 'evangtermine_page_cache_purgers', $purgers );
	}

	/**
	 * Names of the detected page-cache plugins.
	 *
	 * @return string[]
	 */
	public static function detected() {
		$found = array();
		foreach ( self::purgers() as $label => $purger ) {
			if ( is_array( $purger ) && 2 === count( $purger ) && is_callable( $purger[0] ) && is_callable( $purger[1] ) && call_user_func( $purger[0] ) ) {
				$found[] = (string) $label;
			}
		}
		return $found;
	}

	/**
	 * Deletes all transients of the data layer (fresh and stale copies, locks, counters, marker) and the cache index.
	 */
	public static function delete_data() {
		$index = Evangtermine_Cachestats::index();
		foreach ( array_keys( $index['entries'] ) as $key ) {
			delete_transient( $key );
			delete_transient( Evangtermine_Datacache::TRANSIENT_STALE . substr( $key, strlen( Evangtermine_Datacache::TRANSIENT_PREFIX ) ) );
		}

		// Entries that the index does not know (older than the index, or lost from it) and, without a persistent
		// object cache, the locks and counters: transients are rows in the options table then.
		if ( ! wp_using_ext_object_cache() ) {
			global $wpdb;
			// et_stream_ is the cache of the remote HTML (teaser, widget, mini calendar); with an object cache the
			// generation in its key takes care of it.
			foreach ( array( Evangtermine_Datacache::TRANSIENT_PREFIX, Evangtermine_Datacache::TRANSIENT_STALE, Evangtermine_Datacache::TRANSIENT_LOCK, Evangtermine_Datacache::TRANSIENT_COLD, 'et_stream_' ) as $prefix ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
						$wpdb->esc_like( '_transient_' . $prefix ) . '%',
						$wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%'
					)
				);
			}
		}
	}

	/**
	 * Calls the purge function of every detected page-cache plugin. A plugin that fails does not stop the others.
	 *
	 * @return string[] Names of the plugins that were purged.
	 */
	public static function purge_page_caches() {
		$done = array();
		foreach ( self::purgers() as $label => $purger ) {
			if ( ! is_array( $purger ) || 2 !== count( $purger ) || ! is_callable( $purger[0] ) || ! is_callable( $purger[1] ) || ! call_user_func( $purger[0] ) ) {
				continue;
			}
			try {
				call_user_func( $purger[1] );
				$done[] = (string) $label;
			} catch ( Throwable $e ) {
				continue;
			}
		}
		return $done;
	}

	/**
	 * Clears the plugin data (new cache generation, then a best-effort deletion), purges the page caches and fires the action.
	 *
	 * @return string[] Names of the purged page-cache plugins.
	 */
	public static function clear_all() {
		// A new generation makes every old entry unreachable, whatever the index knows (it is capped) and whether a
		// persistent object cache is used. The deletion below only frees the space of the entries it can find.
		Evangtermine_Datacache::new_generation();
		self::delete_data();
		$purged = self::purge_page_caches();
		Evangtermine_Cachestats::after_clear( $purged );

		/**
		 * Fires after "Clear cache" has cleared the plugin data and purged the page caches.
		 */
		do_action( 'evangtermine_cache_cleared' );
		return $purged;
	}
}
