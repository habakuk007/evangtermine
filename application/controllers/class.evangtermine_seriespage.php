<?php
/**
 * Pages of the event series (issue #321): addresses, redirects, status codes, title and canonical.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves `/<base-page-path>/reihe/<title-slug>-<organizer ID>-<_event_ID>/` through the base page, like Evangtermine_Eventpage.
 *
 * The calendar cannot be asked for an `_event_ID`, so the address says whose dates to read. Which dates belong to the site is
 * decided by its scope, see Evangtermine_Series.
 *
 * On a request that answers 200, get_current() returns the context and the action `evangtermine_series_page` fires once.
 *
 * @see docs/dev/event-page-api.md
 */
class Evangtermine_Seriespage {

	const QUERY = 'et_series';

	/**
	 * Path between the base page and the series. Not translated: the address must not change with the language of the site.
	 */
	const PATH = 'reihe';

	/**
	 * Pattern of the last URL segment: optional title slug, organizer ID, `_event_ID`.
	 */
	const SEGMENT_PATTERN = '/^(?:[a-z0-9-]*?-)?([0-9]{1,12})-([0-9]{1,12})$/iD';

	/**
	 * Context of the current request, null while no request for a series was resolved.
	 *
	 * @var array|null
	 */
	private static $context = null;

	/**
	 * Registers the hooks. The request is resolved by Evangtermine_Eventpage::handle().
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'init', array( __CLASS__, 'add_rules' ) );
		add_filter( 'redirect_canonical', array( __CLASS__, 'keep_url' ) );
		add_filter( 'document_title_parts', array( __CLASS__, 'document_title_parts' ) );
		add_filter( 'the_title', array( __CLASS__, 'the_title' ), 10, 2 );
		add_filter( 'get_canonical_url', array( __CLASS__, 'canonical_url' ) );
		add_filter( 'get_shortlink', array( __CLASS__, 'shortlink' ), 10, 2 );
	}

	/**
	 * Adds the query variable.
	 *
	 * @param array $vars Query variables.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY;
		return $vars;
	}

	/**
	 * Registers the rewrite rules, also below the previous base paths (only to redirect). They do not depend on the setting: without
	 * pages the address answers 404 and WordPress does not guess another page.
	 *
	 * @return void
	 */
	public static function add_rules() {
		$path = Evangtermine_Basepage::path();
		if ( '' === $path || ! Evangtermine_Eventpage::is_enabled() ) {
			return;
		}
		foreach ( array_merge( array( $path ), Evangtermine_Basepage::old_paths() ) as $base ) {
			add_rewrite_rule( '^(?i)' . preg_quote( $base, '#' ) . '/' . self::PATH . '/((?:[a-z0-9-]*-)?[0-9]{1,12}-[0-9]{1,12})/?$', 'index.php?pagename=' . $path . '&' . self::QUERY . '=$matches[1]', 'top' );
		}
	}

	/**
	 * The URL segment of a series: `<title-slug>-<organizer ID>-<_event_ID>` (no title part if the title gives no slug).
	 *
	 * @param array $series Series, see Evangtermine_Series.
	 * @return string
	 */
	public static function segment( array $series ) {
		$slug = Evangtermine_Eventpage::slug( $series['title'] );
		return ( '' === $slug ? '' : $slug . '-' ) . $series['owner'] . '-' . $series['event_id'];
	}

	/**
	 * Public URL of the page of a series.
	 *
	 * @param array $series Series, see Evangtermine_Series.
	 * @return string Empty if there is no base page.
	 */
	public static function url_for( array $series ) {
		$page = Evangtermine_Basepage::page_id();
		$base = 0 === $page ? '' : get_permalink( $page );
		return is_string( $base ) && '' !== $base ? trailingslashit( $base ) . self::PATH . '/' . self::segment( $series ) . '/' : '';
	}

	/**
	 * Context of the current request when it is the page of a series that answers 200, else null.
	 *
	 * @return array|null Keys: `status` (200), `series` (see Evangtermine_Series), `event` (normalised event with the shared content), `url` (canonical URL).
	 */
	public static function get_current() {
		return ( null !== self::$context && 200 === self::$context['status'] ) ? self::$context : null;
	}

	/**
	 * Status of the response for the current request if it is for the page of a series (200, 404, 429 or 503), else 0.
	 *
	 * @return int
	 */
	public static function get_status() {
		return null === self::$context ? 0 : (int) self::$context['status'];
	}

	/**
	 * Resolves the request: 301 for wrong or old addresses, the status code for everything else.
	 *
	 * @return bool Whether the request is for the page of a series.
	 */
	public static function handle() {
		$segment = (string) get_query_var( self::QUERY );
		if ( '' === $segment || ! Evangtermine_Eventpage::is_base_page() ) {
			return false;
		}
		$context = self::resolve( $segment );
		if ( 301 === $context['status'] ) {
			Evangtermine_Datacache::redirect( Evangtermine_Eventpage::keep_query( $context['url'] ), 301 );
		}
		self::$context = $context;
		Evangtermine_Eventpage::send_status( $context['status'] );
		if ( 200 === $context['status'] ) {
			/**
			 * Fires once for a request of the page of a series that answers 200, before the theme template is loaded.
			 *
			 * @param array $series  Series, see Evangtermine_Series.
			 * @param array $context Context: `status`, `series`, `event`, `url`.
			 */
			do_action( 'evangtermine_series_page', $context['series'], $context );
		}
		return true;
	}

	/**
	 * Decides about the request.
	 *
	 * @param string                      $segment Last URL segment (not trusted).
	 * @param Evangtermine_Datalayer|null $layer   Data layer (tests).
	 * @return array Keys: `status` (301: redirect to `url`), `series`, `event`, `url`.
	 */
	public static function resolve( $segment, $layer = null ) {
		$context = array(
			'status' => 404,
			'series' => null,
			'event'  => null,
			'url'    => '',
		);
		if ( ! Evangtermine_Series::is_enabled() || ! preg_match( self::SEGMENT_PATTERN, $segment, $match ) ) {
			return $context;
		}
		$layer = null === $layer ? new Evangtermine_Datalayer() : $layer;
		$found = Evangtermine_Series::find( $match[1], $match[2], $layer );
		if ( 301 === $found['status'] ) {
			$context['url']    = Evangtermine_Eventpage::url_for( $found['date'] );
			$context['status'] = '' === $context['url'] ? 404 : 301;
			return $context;
		}
		$context['status'] = $found['status'];
		if ( 200 !== $found['status'] ) {
			return $context;
		}
		$context['url'] = self::url_for( $found['series'] );
		if ( '' === $context['url'] ) {
			$context['status'] = 404;
		} elseif ( ! Evangtermine_Eventpage::is_request_url( $context['url'] ) ) {
			$context['status'] = 301;
		} else {
			$context['series'] = $found['series'];
			$context['event']  = self::content( $found['series'], $layer );
		}
		return $context;
	}

	/**
	 * The event with the content that all dates share. It is in the scope, because the dates are.
	 *
	 * @param array                  $series Series.
	 * @param Evangtermine_Datalayer $layer  Data layer.
	 * @return array Normalised event; only with the title if the calendar does not send it.
	 */
	private static function content( array $series, $layer ) {
		$date   = Evangtermine_Series::main_date( $series );
		$result = $layer->get_event(
			$date['id'],
			array(
				'limit_cold'  => true,
				'known_event' => true,
			)
		);
		$event  = $result['data'];
		if ( Evangtermine_Datalayer::STATUS_OK === $result['status'] && is_array( $event ) && 'ok' === $event['status'] && $event['event_id'] === $series['event_id'] ) {
			if ( ! $result['cached'] ) {
				$layer->keep_event( $date['id'], array() );
			}
		} else {
			$event = Evangtermine_Eventmodel::normalise( array( 'ID' => $date['id'] ) );
			if ( Evangtermine_Datalayer::STATUS_DELETED !== $result['status'] && Evangtermine_Datalayer::STATUS_OK !== $result['status'] ) {
				// The dates are of use without the description, but no page cache may keep this page.
				Evangtermine_Cachepurge::prevent_page_cache();
			}
		}
		return array_merge(
			$event,
			array(
				'title'    => $series['title'],
				'internal' => $series['internal'],
			)
		);
	}

	/**
	 * Content of the page, for the placeholder `[et_detail]`.
	 *
	 * @return string HTML.
	 */
	public static function render() {
		$context = self::get_current();
		if ( null === $context ) {
			return '';
		}
		return Evangtermine_Seriesview::render(
			$context['series'],
			$context['event'],
			array(
				'show_title'       => false,
				'calendar_url'     => Evangtermine_Basepage::calendar_url(),
				'second_organiser' => Evangtermine_Scope::from_options()->second_organiser( $context['event'] ),
			)
		);
	}

	/**
	 * Title for the browser and for search engines.
	 *
	 * @param array $series Series.
	 * @return string Plain text.
	 */
	public static function page_title( array $series ) {
		/* translators: %s: title of an event series */
		return sprintf( __( '%s: all dates', 'evangtermine' ), $series['title'] );
	}

	/**
	 * Keeps WordPress from "correcting" the address.
	 *
	 * @param string|false $redirect_url Target.
	 * @return string|false
	 */
	public static function keep_url( $redirect_url ) {
		return null !== self::$context ? false : $redirect_url;
	}

	/**
	 * Document title.
	 *
	 * @param array $parts Title parts.
	 * @return array
	 */
	public static function document_title_parts( $parts ) {
		$context = self::get_current();
		if ( null !== $context && is_array( $parts ) && '' !== $context['series']['title'] ) {
			$parts['title'] = self::page_title( $context['series'] );
		}
		return $parts;
	}

	/**
	 * Heading of the page: the title of the series (only the title of the base page in the main loop).
	 *
	 * @param string $title   Title.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function the_title( $title, $post_id = 0 ) {
		$context = self::get_current();
		if ( null === $context || '' === $context['series']['title'] || ! in_the_loop() || ! is_main_query() ) {
			return $title;
		}
		// The title comes from the calendar host and themes print the heading without escaping.
		return Evangtermine_Basepage::page_id() === (int) $post_id ? esc_html( $context['series']['title'] ) : $title;
	}

	/**
	 * Canonical URL (core prints the permalink of the base page otherwise).
	 *
	 * @param string $canonical Canonical URL.
	 * @return string
	 */
	public static function canonical_url( $canonical ) {
		$context = self::get_current();
		return null === $context ? $canonical : $context['url'];
	}

	/**
	 * No short link: the one of the base page (`?p=`) does not lead to the series.
	 *
	 * @param string $shortlink Short link.
	 * @param int    $post_id   Post ID, 0 for the current page.
	 * @return string
	 */
	public static function shortlink( $shortlink, $post_id = 0 ) {
		return null !== self::get_current() && in_array( (int) $post_id, array( 0, Evangtermine_Basepage::page_id() ), true ) ? '' : $shortlink;
	}
}
