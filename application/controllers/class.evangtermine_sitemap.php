<?php
/**
 * Sitemap of the event pages (issue #115): the set of events, built in the background, and the connection to the sitemaps of
 * WordPress core, Yoast SEO, Rank Math, "XML Sitemap Generator for Google" and "XML Sitemap & Google News" (issue #210).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The set holds the upcoming events of the scope within 365 days and later highlights. A WP-Cron event builds it when it is
 * older than six hours; a sitemap request serves the stored set and never waits for the calendar.
 */
class Evangtermine_Sitemap {

	// Start of the name of a sitemap, followed by the key of the set. Yoast SEO, Rank Math and XML Sitemap Generator for Google:
	// `evangtermine-events-sitemap.xml`. Core: `wp-sitemap-evangtermine-events-1.xml`.
	const PREFIX = 'evangtermine-';

	const CRON_HOOK    = 'evangtermine_build_sitemap';
	const STATE_OPTION = 'evangtermine_sitemap_state';
	const SET_OPTION   = 'evangtermine_sitemap_set';
	// Pages of the event series (#321): a set of its own, because the set of the events is keyed by the ID of a date.
	const SERIES_OPTION = 'evangtermine_sitemap_series';

	const HORIZON_DAYS = 365;
	// Last day of the request for later highlights (the calendar ignores `start` without `end`).
	const FAR_DAYS     = 3650;
	const MAX_URLS     = 10000;
	const MAX_PER_FILE = 2000;
	const PAGE_SIZE    = 1000;
	const TIMEOUT      = 20;
	const REFRESH      = 21600;
	const RETRY        = 900;

	/**
	 * Sets of addresses. Each set has its own sitemap with every provider: this is the only place to add one. Key (lower case
	 * letters only, it is part of the file name) => function that returns the addresses like urls().
	 *
	 * @var callable[]
	 */
	private static $sets = array(
		'events' => array( __CLASS__, 'urls' ),
		'series' => array( __CLASS__, 'series_urls' ),
	);

	/**
	 * Entries of the stored set, read once per request.
	 *
	 * @var array|null
	 */
	private static $entries = null;

	/**
	 * Entries of the stored set of the series, read once per request.
	 *
	 * @var array|null
	 */
	private static $series = null;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'build' ) );
		add_action( 'init', array( __CLASS__, 'register_provider' ), 20 );
		add_filter( 'wpseo_sitemaps_providers', array( __CLASS__, 'add_yoast' ) );
		add_filter( 'rank_math/sitemap/providers', array( __CLASS__, 'add_rank_math' ) );
		// The base page is noindex without an event, so no sitemap lists it.
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'exclude_core' ), 10, 2 );
		add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', array( __CLASS__, 'exclude_yoast' ) );
		add_filter( 'rank_math/sitemap/entry', array( __CLASS__, 'exclude_rank_math' ), 10, 3 );
		// Their hooks only run if the sitemap plugin is active.
		Evangtermine_Sitemapgenerator::register();
		Evangtermine_Sitemapfeed::register();
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'ensure_fresh' ), 20 );
		}
		// Without event pages no job runs that clears the sitemaps stored by an SEO plugin.
		add_action( 'update_option_evangtermine_mode', array( __CLASS__, 'clear_plugin_caches' ) );
		add_action( 'evangtermine_cache_cleared', array( __CLASS__, 'expire' ) );
		// The set holds internal events only while search engines may index them.
		add_action( 'add_option_' . Evangtermine_Seo::INTERNAL_OPTION, array( __CLASS__, 'change_internal' ), 10, 0 );
		add_action( 'update_option_' . Evangtermine_Seo::INTERNAL_OPTION, array( __CLASS__, 'change_internal' ), 10, 0 );
		// The set of the series is only built while they have pages.
		add_action( 'add_option_' . Evangtermine_Series::OPTION, array( __CLASS__, 'change_internal' ), 10, 0 );
		add_action( 'update_option_' . Evangtermine_Series::OPTION, array( __CLASS__, 'change_internal' ), 10, 0 );
	}

	/**
	 * Whether the site has a sitemap of event pages: not without event pages, and not with an SEO plugin that makes them
	 * `noindex`.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return Evangtermine_Eventpage::is_enabled() && 'ok' === Evangtermine_Basepage::state() && ! Evangtermine_Scope::from_options()->is_empty() && empty( Evangtermine_Seo::unsupported_plugins() );
	}

	/**
	 * Identifies what the set was built for: another scope or calendar host, or the setting for internal events, makes it invalid.
	 *
	 * @return string
	 */
	private static function key() {
		return md5( Evangtermine_Scope::from_options()->key() . '|' . get_option( 'etprotocol' ) . get_option( 'ethost' ) . '|' . ( Evangtermine_Seo::index_internal() ? 'all' : 'extern' ) );
	}

	/**
	 * Plans the background job at once if there was none for this scope yet, or if its next run is overdue. Normally every job
	 * plans the next one (see save_state()): an SEO plugin serves its stored sitemap without asking for the events.
	 *
	 * @return void
	 */
	public static function ensure_fresh() {
		if ( ! self::is_available() ) {
			return;
		}
		$state = get_option( self::STATE_OPTION );
		$name  = self::key();
		if ( is_array( $state ) && isset( $state['name'], $state['next'] ) && $name === $state['name'] && time() < (int) $state['next'] ) {
			return;
		}
		$planned = wp_next_scheduled( self::CRON_HOOK );
		if ( ! $planned || $planned > time() ) {
			self::plan( 0 );
		}
	}

	/**
	 * Plans the next background job in place of the one that is planned.
	 *
	 * @param int $delay Seconds from now.
	 * @return void
	 */
	private static function plan( $delay ) {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_single_event( time() + $delay, self::CRON_HOOK );
	}

	/**
	 * After "Clear cache": the set is built again soon. The old one is served until then.
	 *
	 * @return void
	 */
	public static function expire() {
		delete_option( self::STATE_OPTION );
		self::reset();
		self::ensure_fresh();
	}

	/**
	 * The setting for internal events or for the series was changed: the old set does not count any more (see key() and
	 * series_entries()), and the sitemaps stored by an SEO plugin go at once, not after the next job.
	 *
	 * @return void
	 */
	public static function change_internal() {
		self::expire();
		self::clear_plugin_caches();
	}

	/**
	 * Removes the background job and the sitemaps stored by an SEO plugin (deactivation).
	 *
	 * @return void
	 */
	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		self::clear_plugin_caches();
	}

	/**
	 * Cron job: reads the events of all alternatives of the scope and stores the sets. If a request fails, the old set stays.
	 *
	 * @param Evangtermine_Datalayer|null $layer Data layer (tests).
	 * @return bool Whether all sets were stored.
	 */
	public static function build( $layer = null ) {
		if ( ! self::is_available() ) {
			return false;
		}
		$name = self::key();
		// Before the requests: a second job at the same time, or after a crash, does not start over at once.
		self::save_state( $name, self::RETRY );
		$layer       = $layer instanceof Evangtermine_Datalayer ? $layer : new Evangtermine_Datalayer();
		$today       = new DateTimeImmutable( 'today', new DateTimeZone( 'Europe/Berlin' ) );
		$entries     = array();
		$dates       = array();
		$with_series = Evangtermine_Series::is_enabled();
		$ranges      = array(
			array( 0, self::HORIZON_DAYS, false ),
			array( self::HORIZON_DAYS + 1, self::FAR_DAYS, true ),
		);
		foreach ( $ranges as $range ) {
			$params = array(
				'start' => $today->modify( '+' . $range[0] . ' days' )->format( 'Y-m-d' ),
				'end'   => $today->modify( '+' . $range[1] . ' days' )->format( 'Y-m-d' ),
			);
			// The calendar cannot filter the highlights of an organiser.
			$only_highlights = $range[2];
			foreach ( Evangtermine_Scope::from_options()->alternatives() as $alternative ) {
				$done = self::read(
					$layer,
					array_merge( $alternative, $params ),
					static function ( $event ) use ( &$entries, &$dates, $with_series, $only_highlights ) {
						if ( $with_series ) {
							$dates[ $event['id'] ] = self::series_fields( $event );
						}
						$segment = Evangtermine_Eventpage::segment( $event );
						// Without a title the page is `noindex` (Evangtermine_Seo::is_noindex()).
						if ( ! isset( $entries[ $event['id'] ] ) && '' !== $segment && '' !== (string) $event['title'] && 'ok' === $event['status'] && ( ! $only_highlights || in_array( $event['highlight'], array( 'high', 'rhigh' ), true ) ) ) {
							$entries[ $event['id'] ] = array( $segment, self::timestamp( $event['modified'] ), self::end_time( $event ) );
						}
					}
				);
				if ( ! $done ) {
					return false;
				}
			}
		}
		// The segment starts with the date, so this is the order of the events; the cap cuts the latest ones.
		uasort(
			$entries,
			static function ( $a, $b ) {
				return strcmp( $a[0], $b[0] );
			}
		);
		self::store( self::SET_OPTION, $name, array_slice( $entries, 0, self::MAX_URLS, true ) );
		self::save_state( $name, self::REFRESH );
		if ( $with_series && ! self::build_series( $layer, $name, $dates ) ) {
			self::save_state( $name, self::RETRY );
			self::clear_plugin_caches();
			return false;
		}
		self::clear_plugin_caches();
		return true;
	}

	/**
	 * Second part of the job: the series with a coming date. Only the past dates are requested again: one of them and a coming
	 * date are a series too, and all of them decide which address it has.
	 *
	 * @param Evangtermine_Datalayer $layer Data layer.
	 * @param string                 $name  Key of the set, see key().
	 * @param array[]                $dates Coming dates by ID, see series_fields().
	 * @return bool False if a request failed; the old set stays then.
	 */
	private static function build_series( Evangtermine_Datalayer $layer, $name, array $dates ) {
		$now = time();
		foreach ( Evangtermine_Scope::from_options()->alternatives() as $alternative ) {
			$done = self::read(
				$layer,
				array_merge( $alternative, Evangtermine_Series::past_range( $now ) ),
				static function ( $event ) use ( &$dates ) {
					$dates[ $event['id'] ] = self::series_fields( $event );
				}
			);
			if ( ! $done ) {
				return false;
			}
		}
		$entries = array();
		foreach ( Evangtermine_Series::groups( $dates ) as $group ) {
			$series = Evangtermine_Series::from_group( $group, $now );
			// Without a title, and with internal dates only, the page is `noindex`.
			if ( null === $series || empty( $series['coming'] ) || '' === $series['title'] || ( $series['internal'] && ! Evangtermine_Seo::index_internal() ) ) {
				continue;
			}
			$entries[ $series['owner'] . '-' . $series['event_id'] ] = array(
				Evangtermine_Seriespage::segment( $series ),
				max( array_map( array( __CLASS__, 'timestamp' ), array_column( $group, 'modified' ) ) ),
				max( array_map( array( __CLASS__, 'end_time' ), $series['coming'] ) ),
			);
		}
		self::store( self::SERIES_OPTION, $name, array_slice( $entries, 0, self::MAX_URLS, true ) );
		return true;
	}

	/**
	 * What the series in the sitemap need of a date, without the texts for visitors: a wide scope has many thousand dates.
	 *
	 * @param array $event Normalised event.
	 * @return array
	 */
	private static function series_fields( array $event ) {
		return array_diff_key( Evangtermine_Datalayer::date_fields( $event ), array_flip( array( 'subtitle', 'date_text', 'sunday', 'place' ) ) );
	}

	/**
	 * Stores a set. An option, not a transient: an object cache can drop a transient at any time, or refuse one of this size.
	 *
	 * @param string $option  Name of the option.
	 * @param string $name    Key of the set, see key().
	 * @param array  $entries Entries.
	 * @return void
	 */
	private static function store( $option, $name, array $entries ) {
		update_option(
			$option,
			array(
				'name'    => $name,
				'entries' => $entries,
			),
			false
		);
		self::reset();
	}

	/**
	 * Remembers for what the last job ran, and plans the next one.
	 *
	 * @param string $name  Key of the set, see key().
	 * @param int    $delay Seconds until the next job.
	 * @return void
	 */
	private static function save_state( $name, $delay ) {
		update_option(
			self::STATE_OPTION,
			array(
				'name' => $name,
				'next' => time() + $delay,
			),
			false
		);
		self::plan( $delay );
	}

	/**
	 * Hands over the events of a list, page by page: a wide scope has several MB.
	 *
	 * @param Evangtermine_Datalayer $layer    Data layer.
	 * @param array                  $params   Parameters of the scope and of the days.
	 * @param callable               $callback Gets each normalised event that may be in a sitemap: not the internal ones, unless search engines may index them.
	 * @return bool False if a request failed.
	 */
	private static function read( Evangtermine_Datalayer $layer, array $params, $callback ) {
		for ( $page = 1; $page <= self::MAX_URLS / self::PAGE_SIZE; $page++ ) {
			$list = $layer->fetch_list(
				array_merge(
					$params,
					array(
						'highlight'    => 'all',
						'own'          => 'all',
						'dest'         => Evangtermine_Seo::index_internal() ? 'all' : 'extern',
						'itemsPerPage' => self::PAGE_SIZE,
						'pageID'       => $page,
					)
				),
				self::TIMEOUT
			);
			if ( null === $list ) {
				return false;
			}
			foreach ( $list['events'] as $event ) {
				if ( ! $event['internal'] || Evangtermine_Seo::index_internal() ) {
					$callback( $event );
				}
			}
			if ( $list['sent'] < self::PAGE_SIZE ) {
				break;
			}
		}
		return true;
	}

	/**
	 * Time of the last change, `dd.mm.yyyy hh:mm` in German time.
	 *
	 * @param string $value Value of the calendar.
	 * @return int 0 if it is not understood.
	 */
	public static function timestamp( $value ) {
		$date = DateTimeImmutable::createFromFormat( '!d.m.Y H:i', substr( trim( (string) $value ), 0, 16 ), new DateTimeZone( 'Europe/Berlin' ) );
		return $date ? $date->getTimestamp() : 0;
	}

	/**
	 * Time after which the event is over: its end, else the end of its day. The last night of a `jeweils` event ends on the
	 * day after the range.
	 *
	 * @param array $event Normalised event.
	 * @return int
	 */
	public static function end_time( array $event ) {
		$end = (string) $event['end_rfc'];
		// An end at midnight belongs to an event without an exact time.
		if ( '' !== $end && empty( $event['all_day'] ) ) {
			$time = strtotime( $end );
			if ( false !== $time ) {
				$daily = Evangtermine_Eventmodel::daily_times( $event );
				if ( null !== $daily ) {
					$length = null === $daily['end'] ? 3600 : $daily['end']->getTimestamp() - $daily['start']->getTimestamp();
					$time   = max( $time, $daily['last']->getTimestamp() + $length );
				}
				return $time;
			}
		}
		$day  = '' !== $end ? substr( $end, 0, 10 ) : $event['start_date'];
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $day, new DateTimeZone( 'Europe/Berlin' ) );
		return $date ? $date->modify( '+1 day' )->getTimestamp() : 0;
	}

	/**
	 * Entries of the stored set.
	 *
	 * @return array Event ID => array( segment, time of the last change, time of the end ).
	 */
	private static function entries() {
		if ( null === self::$entries ) {
			self::$entries = self::stored( self::SET_OPTION );
		}
		return self::$entries;
	}

	/**
	 * Entries of the stored set of the series.
	 *
	 * @return array `<organizer ID>-<_event_ID>` => array( segment, time of the last change, time of the end of the last date ). Empty while the series have no pages.
	 */
	private static function series_entries() {
		if ( null === self::$series ) {
			self::$series = Evangtermine_Series::is_enabled() ? self::stored( self::SERIES_OPTION ) : array();
		}
		return self::$series;
	}

	/**
	 * Reads a stored set.
	 *
	 * @param string $option Name of the option.
	 * @return array Empty if the set was built for something else, see key().
	 */
	private static function stored( $option ) {
		$stored = get_option( $option );
		return is_array( $stored ) && isset( $stored['name'], $stored['entries'] ) && self::key() === $stored['name'] ? (array) $stored['entries'] : array();
	}

	/**
	 * Forgets the sets read in this request (also for the tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$entries = null;
		self::$series  = null;
	}

	/**
	 * Start date of an event of the set: such an event is known without asking the calendar (#271).
	 *
	 * @param string|int $id Event ID.
	 * @return string Date as YYYY-MM-DD, empty if the event is not in the set.
	 */
	public static function known_event_date( $id ) {
		$entries = self::entries();
		return isset( $entries[ (int) $id ][0] ) ? substr( $entries[ (int) $id ][0], 0, 10 ) : '';
	}

	/**
	 * Whether a series is in the set: it is known without asking the calendar.
	 *
	 * @param string $owner Organizer ID.
	 * @param string $id    The `_event_ID` that names the series.
	 * @return bool
	 */
	public static function is_known_series( $owner, $id ) {
		return isset( self::series_entries()[ $owner . '-' . $id ] );
	}

	/**
	 * Events for the sitemap: the stored set without the events that ended since it was built. The cap counts the series too.
	 *
	 * @return array[] Each: array( 'loc' => string, 'time' => int ).
	 */
	public static function urls() {
		self::ensure_fresh();
		$urls = self::current_urls( self::entries(), '' );
		return array_slice( $urls, 0, max( 0, self::MAX_URLS - count( self::series_urls() ) ) );
	}

	/**
	 * Series for the sitemap: the stored set without those whose last date is over since it was built.
	 *
	 * @return array[] As in urls().
	 */
	public static function series_urls() {
		self::ensure_fresh();
		return self::current_urls( self::series_entries(), Evangtermine_Seriespage::PATH . '/' );
	}

	/**
	 * Addresses of the entries that are not over.
	 *
	 * @param array[] $entries Entries of a set.
	 * @param string  $path    Path below the base page, with a slash at the end.
	 * @return array[] As in urls().
	 */
	private static function current_urls( array $entries, $path ) {
		$base = trailingslashit( (string) get_permalink( Evangtermine_Basepage::page_id() ) ) . $path;
		$now  = time();
		$urls = array();
		foreach ( $entries as $entry ) {
			if ( $entry[2] >= $now ) {
				$urls[] = array(
					'loc'  => $base . $entry[0] . '/',
					'time' => (int) $entry[1],
				);
			}
		}
		return $urls;
	}

	/**
	 * Keys of the sets.
	 *
	 * @return string[]
	 */
	public static function keys() {
		return array_keys( self::$sets );
	}

	/**
	 * Addresses of a set. Every provider reads them here, so this is the check for all of them that the site has a sitemap.
	 *
	 * @param string $key Key of the set.
	 * @return array[] Each: array( 'loc' => string, 'time' => int ). Empty for an unknown set and without a sitemap.
	 */
	public static function set_urls( $key ) {
		return isset( self::$sets[ $key ] ) && self::is_available() ? call_user_func( self::$sets[ $key ] ) : array();
	}

	/**
	 * Key of the set that a sitemap belongs to.
	 *
	 * @param string $type Name of the sitemap, e.g. `evangtermine-events`.
	 * @return string Empty if it is not a sitemap of this plugin.
	 */
	public static function key_of( $type ) {
		foreach ( self::keys() as $key ) {
			if ( self::PREFIX . $key === $type ) {
				return $key;
			}
		}
		return '';
	}

	/**
	 * Entries per file: at most 2,000, less if the site or its sitemap plugin has a lower limit.
	 *
	 * @param int $limit Limit of the site.
	 * @return int
	 */
	public static function per_file( $limit ) {
		return max( 1, min( self::MAX_PER_FILE, (int) $limit ) );
	}

	/**
	 * Files of all sets for a sitemap index.
	 *
	 * @param int $limit Entries per file, see per_file().
	 * @return array[] Each: array( 'type' => name of the sitemap, 'page' => int, 'time' => last change in the file, 0 if unknown ).
	 */
	public static function files( $limit ) {
		$files = array();
		foreach ( self::keys() as $key ) {
			foreach ( array_chunk( self::set_urls( $key ), self::per_file( $limit ) ) as $index => $urls ) {
				$files[] = array(
					'type' => self::PREFIX . $key,
					'page' => $index + 1,
					'time' => max( array_column( $urls, 'time' ) ),
				);
			}
		}
		return $files;
	}

	/**
	 * Addresses of one file.
	 *
	 * @param string $key   Key of the set.
	 * @param int    $page  Number of the file, from 1.
	 * @param int    $limit Entries per file, see per_file().
	 * @return array[] As in set_urls().
	 */
	public static function file_urls( $key, $page, $limit ) {
		$size = self::per_file( $limit );
		// The number can come from the address. There are never more files than entries.
		$page = min( self::MAX_URLS, max( 1, (int) $page ) );
		return array_slice( self::set_urls( $key ), ( $page - 1 ) * $size, $size );
	}

	/**
	 * Registers the sitemap of WordPress core. An SEO plugin with its own sitemap switches the one of core off.
	 *
	 * @return void
	 */
	public static function register_provider() {
		// Registering a provider would start the sitemap of core again that the plugin has replaced.
		if ( Evangtermine_Sitemapfeed::replaces_core() ) {
			return;
		}
		if ( class_exists( 'WP_Sitemaps_Provider' ) && function_exists( 'wp_register_sitemap_provider' ) && self::is_available() ) {
			wp_register_sitemap_provider( 'evangtermine', new Evangtermine_Sitemapcore() );
		}
	}

	/**
	 * Adds the sitemap to Yoast SEO.
	 *
	 * @param array $providers Providers.
	 * @return array
	 */
	public static function add_yoast( $providers ) {
		if ( is_array( $providers ) && interface_exists( 'WPSEO_Sitemap_Provider' ) ) {
			$providers[] = new Evangtermine_Sitemapyoast();
		}
		return $providers;
	}

	/**
	 * Adds the sitemap to Rank Math.
	 *
	 * @param array $providers Providers.
	 * @return array
	 */
	public static function add_rank_math( $providers ) {
		if ( is_array( $providers ) ) {
			$providers[] = new Evangtermine_Sitemapseo( array( 'RankMath\Sitemap\Router', 'get_base_url' ) );
		}
		return $providers;
	}

	/**
	 * Yoast SEO and Rank Math store finished sitemaps: a new set makes them outdated. XML Sitemap Generator for Google and XML
	 * Sitemap & Google News build every sitemap on request (checked in 4.1.26 and 5.7.7).
	 *
	 * @return void
	 */
	public static function clear_plugin_caches() {
		$types = array();
		foreach ( self::keys() as $key ) {
			$types[] = self::PREFIX . $key;
		}
		if ( is_callable( array( 'WPSEO_Sitemaps_Cache', 'clear' ) ) ) {
			WPSEO_Sitemaps_Cache::clear( $types );
		}
		if ( is_callable( array( 'RankMath\Sitemap\Cache', 'invalidate_storage' ) ) ) {
			foreach ( $types as $type ) {
				call_user_func( array( 'RankMath\Sitemap\Cache', 'invalidate_storage' ), $type );
			}
			call_user_func( array( 'RankMath\Sitemap\Cache', 'invalidate_storage' ), '1' );
		}
	}

	/**
	 * ID of the base page while the event pages are active, else 0.
	 *
	 * @return int
	 */
	public static function hidden_page() {
		return Evangtermine_Eventpage::is_enabled() ? Evangtermine_Basepage::page_id() : 0;
	}

	/**
	 * Leaves the base page out of the page sitemap of WordPress core.
	 *
	 * @param array  $args      Query arguments.
	 * @param string $post_type Post type.
	 * @return array
	 */
	public static function exclude_core( $args, $post_type ) {
		$page = 'page' === $post_type ? self::hidden_page() : 0;
		if ( $page > 0 && is_array( $args ) ) {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- One ID.
			$args['post__not_in'] = array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), array( $page ) );
		}
		return $args;
	}

	/**
	 * Leaves the base page out of the page sitemap of Yoast SEO.
	 *
	 * @param int[] $ids Excluded posts.
	 * @return int[]
	 */
	public static function exclude_yoast( $ids ) {
		$page = self::hidden_page();
		return $page > 0 ? array_merge( (array) $ids, array( $page ) ) : $ids;
	}

	/**
	 * Leaves the base page out of the page sitemap of Rank Math.
	 *
	 * @param array|false $url    Entry.
	 * @param string      $type   Type of the object, e.g. `post`.
	 * @param object      $target Object of the entry.
	 * @return array|false
	 */
	public static function exclude_rank_math( $url, $type = '', $target = null ) {
		$page = self::hidden_page();
		return 'post' === $type && $page > 0 && isset( $target->ID ) && (int) $target->ID === $page ? false : $url;
	}
}
