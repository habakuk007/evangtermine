<?php
/**
 * RSS feed and calendar with all events of the site (issues #300 and #301), calendar with the internal events (issue #370).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves `<event page>/rss/` and `<event page>/ical/`: the public events of the scope ("Events with their own page").
 *
 * Both use the same stored set of events, built at most once an hour with a fixed number of requests to the calendar,
 * however many readers and calendar apps ask. If the calendar does not answer, the old set stays in use.
 *
 * `<event page>/ical/interne-termine-<website>.ics` has only the events entered as internal, in a set of its own. A setting
 * switches it on.
 */
class Evangtermine_Feeds {

	const QUERY    = 'et_feed';
	const RSS      = 'rss';
	const ICAL     = 'ical';
	const INTERNAL = 'internal';

	/**
	 * Start of the name of the calendar with the internal events. Every name that starts like this is that calendar: the
	 * subscriptions stay when the website gets a new name. Not translated: the address must not depend on the language.
	 */
	const INTERNAL_NAME = 'interne-termine';

	/**
	 * Option: links below the lists, '1' or '0' (default).
	 */
	const OPTION_LINKS = 'evangtermine_feed_links';

	/**
	 * Option: calendar with the internal events, '1' or '0' (default).
	 */
	const OPTION_INTERNAL = 'evangtermine_internal_ical';

	const TYPE       = 'feed';
	const DAYS_AHEAD = 365;
	const DAYS_BACK  = 30;
	const MAX_EVENTS = 300;
	const MAX_PAGES  = 5;
	const TTL        = 3600;
	const TIMEOUT    = 10;

	/**
	 * Pause in seconds between two attempts to read the events from the calendar.
	 */
	const PAUSE = 300;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'init', array( __CLASS__, 'add_rules' ) );
		// Before Evangtermine_Eventpage::handle(), which takes the address for the event page without an event.
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'print_head' ) );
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
	 * Registers the rewrite rules, also below the previous addresses of the event page: subscriptions stay for years.
	 *
	 * @return void
	 */
	public static function add_rules() {
		$path = Evangtermine_Basepage::path();
		if ( '' === $path || ! Evangtermine_Eventpage::is_enabled() ) {
			return;
		}
		foreach ( array_merge( array( $path ), Evangtermine_Basepage::old_paths() ) as $base ) {
			$prefix = '^(?i)' . preg_quote( $base, '#' ) . '/';
			$target = 'index.php?pagename=' . $path . '&' . self::QUERY . '=';
			add_rewrite_rule( $prefix . '(' . self::RSS . '|' . self::ICAL . ')/?$', $target . '$matches[1]', 'top' );
			// Also without `.ics`: some web servers look for a file then and do not ask WordPress.
			add_rewrite_rule( $prefix . self::ICAL . '/' . self::INTERNAL_NAME . '[^/]*/?$', $target . self::INTERNAL, 'top' );
		}
	}

	/**
	 * Whether the site has the feeds: they link to the event pages.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return Evangtermine_Eventpage::is_enabled() && 'ok' === Evangtermine_Basepage::state() && ! Evangtermine_Scope::from_options()->is_empty();
	}

	/**
	 * Whether the calendar with the internal events is switched on.
	 *
	 * @return bool
	 */
	public static function has_internal() {
		return '1' === (string) get_option( self::OPTION_INTERNAL );
	}

	/**
	 * Address of a feed.
	 *
	 * @param string $type RSS, ICAL or INTERNAL.
	 * @return string
	 */
	public static function url( $type ) {
		if ( self::INTERNAL === $type ) {
			return self::named_url( self::file_name( self::INTERNAL_NAME ) );
		}
		return user_trailingslashit( trailingslashit( (string) get_permalink( Evangtermine_Basepage::page_id() ) ) . $type );
	}

	/**
	 * Address of a calendar with a name. Some calendar apps (Thunderbird) take the name of the calendar from it, so there is
	 * no slash at the end.
	 *
	 * @param string $name Last part of the address.
	 * @return string
	 */
	private static function named_url( $name ) {
		return trailingslashit( (string) get_permalink( Evangtermine_Basepage::page_id() ) ) . self::ICAL . '/' . $name;
	}

	/**
	 * Name of a calendar file with the name of the website, for example `interne-termine-lichtzeit.ics`.
	 *
	 * @param string $prefix Start of the name.
	 * @return string
	 */
	private static function file_name( $prefix ) {
		$slug = Evangtermine_Eventpage::slug( self::site_name() );
		return $prefix . ( '' === $slug ? '' : '-' . $slug ) . '.ics';
	}

	/**
	 * Name of the website as plain text.
	 *
	 * @return string
	 */
	private static function site_name() {
		return wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Address with which a calendar app subscribes.
	 *
	 * @return string
	 */
	public static function subscribe_url() {
		return (string) preg_replace( '#^https?://#i', 'webcal://', self::url( self::ICAL ) );
	}

	/**
	 * Answers a request for a feed and stops.
	 *
	 * @return void
	 */
	public static function handle() {
		$type = strtolower( (string) get_query_var( self::QUERY ) );
		if ( '' === $type || is_admin() ) {
			return;
		}
		$internal = self::INTERNAL === $type;
		if ( ! in_array( $type, array( self::RSS, self::ICAL, self::INTERNAL ), true ) || ( $internal && ! self::has_internal() ) || ! self::is_available() ) {
			global $wp_query;
			$wp_query->set_404();
			// WordPress would guess the event page, and a calendar app would keep that address.
			add_filter( 'redirect_canonical', '__return_false' );
			status_header( 404 );
			nocache_headers();
			return;
		}
		$url = self::url( $type );
		// Any name of the internal calendar stays as it is; only the previous addresses of the event page lead to the new one.
		$address = $internal ? self::named_url( self::INTERNAL_NAME ) : $url;
		if ( ! Evangtermine_Eventpage::is_request_url( $address, $internal ) ) {
			$request = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			if ( $internal && preg_match( '#/' . self::INTERNAL_NAME . '[^/?]*(?<!\.ics)/?(?:\?|$)#i', $request ) ) {
				// Asked without `.ics`: the web server may not pass the address with it to WordPress.
				$url = substr( $url, 0, -4 );
			}
			Evangtermine_Datacache::redirect( $url, 301 );
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// A page cache would serve the text as HTML.
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Known to the page-cache plugins.
		}
		header( 'X-Robots-Tag: noindex' );
		header( 'X-Content-Type-Options: nosniff' );
		$set = self::events( null, $internal );
		if ( null === $set ) {
			status_header( 503 );
			nocache_headers();
			header( 'Retry-After: ' . self::PAUSE );
			header( 'Content-Type: text/plain; charset=utf-8' );
			esc_html_e( 'The event calendar is currently unavailable. Please try again later.', 'evangtermine' );
			exit;
		}
		$body = self::RSS === $type ? self::rss( $set ) : self::ical( $set, $internal );
		$tag  = md5( $body );
		status_header( 200 );
		header( 'Cache-Control: max-age=0, must-revalidate' );
		header( 'Expires: ' . gmdate( 'D, d M Y H:i:s' ) . ' GMT' );
		header( 'ETag: "' . $tag . '"' );
		$known = isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '';
		// The web server may have changed the tag for a compressed answer (`W/"…"`, `"…-gzip"`).
		if ( false !== strpos( $known, $tag ) ) {
			status_header( 304 );
			exit;
		}
		if ( self::RSS === $type ) {
			header( 'Content-Type: application/rss+xml; charset=utf-8' );
		} else {
			header( 'Content-Type: text/calendar; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . ( $internal ? self::file_name( self::INTERNAL_NAME ) : 'termine.ics' ) . '"' );
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML or calendar text, every value is escaped in rss() and in Evangtermine_Ical.
		exit;
	}

	/**
	 * The events of the site, from the cache or from the calendar.
	 *
	 * @param Evangtermine_Datalayer|null $layer    Data layer (tests).
	 * @param bool                        $internal Only the events entered as internal, else only the public ones.
	 * @return array|null array( 'time' => int, 'past' => events, 'coming' => events ), null if the calendar never answered.
	 */
	public static function events( $layer = null, $internal = false ) {
		$scope = Evangtermine_Scope::from_options();
		$name  = ( $internal ? 'internal|' : '' ) . $scope->key() . '|' . get_option( 'etprotocol' ) . get_option( 'ethost' );
		$fresh = Evangtermine_Datacache::get_fresh( self::TYPE, $name );
		if ( null !== $fresh ) {
			return $fresh['data'];
		}
		$stale = Evangtermine_Datacache::get_stale( self::TYPE, $name );
		$old   = null === $stale ? null : $stale['data'];
		// Stored before the requests and never released: one reader at a time, a pause after a failure, and a limit even if an
		// object cache refuses the set because of its size.
		if ( null !== Evangtermine_Datacache::get_fresh( self::TYPE, 'attempt|' . $name ) ) {
			return $old;
		}
		Evangtermine_Datacache::store( self::TYPE, 'attempt|' . $name, 1, self::PAUSE, 0 );
		$set = self::build( $scope, null === $layer ? new Evangtermine_Datalayer() : $layer, $internal );
		if ( null === $set ) {
			return $old;
		}
		if ( null !== $old && $old['past'] === $set['past'] && $old['coming'] === $set['coming'] ) {
			// Nothing has changed: the same time gives the same text, so the readers do not load it again.
			$set['time'] = $old['time'];
		}
		Evangtermine_Datacache::store( self::TYPE, $name, $set, self::TTL );
		return $set;
	}

	/**
	 * Reads the events from the calendar.
	 *
	 * @param Evangtermine_Scope     $scope    Scope.
	 * @param Evangtermine_Datalayer $layer    Data layer.
	 * @param bool                   $internal Internal events instead of the public ones.
	 * @return array|null Null if a request failed.
	 */
	private static function build( Evangtermine_Scope $scope, $layer, $internal ) {
		$today  = new DateTimeImmutable( 'today', new DateTimeZone( Evangtermine_Eventmodel::TIMEZONE ) );
		$ranges = array(
			array( 0, self::DAYS_AHEAD, array() ),
			// The calendar sends the oldest events first: the last week has its own request, and full pages of the past are
			// followed by the next one, else the latest events would be missing. The last week includes
			// today, because without `past` the events of today that are over are missing.
			array( -7, 0, array( 'past' => 2 ) ),
			array( -self::DAYS_BACK, -8, array( 'past' => 2 ) ),
		);
		$found = array();
		$began = time();
		foreach ( $scope->alternatives() as $alternative ) {
			$lists = array();
			foreach ( $ranges as $range ) {
				$lists[] = array_merge(
					$alternative,
					array(
						'start'        => $today->modify( $range[0] . ' days' )->format( 'Y-m-d' ),
						'end'          => $today->modify( $range[1] . ' days' )->format( 'Y-m-d' ),
						'highlight'    => 'all',
						'own'          => 'all',
						'dest'         => $internal ? 'intern' : 'extern',
						'itemsPerPage' => self::MAX_EVENTS,
					),
					$range[2]
				);
			}
			for ( $page = 1; $page <= self::MAX_PAGES && ! empty( $lists ); $page++ ) {
				if ( $page > 1 && time() - $began >= 2 * self::TIMEOUT ) {
					break; // A reader waits: with a slow calendar the first page has to do.
				}
				$next = array();
				foreach ( $layer->fetch_lists( $lists, self::TIMEOUT, self::TYPE ) as $index => $list ) {
					if ( null === $list ) {
						return null;
					}
					foreach ( $list['events'] as $event ) {
						if ( 'ok' === $event['status'] && $internal === $event['internal'] && '' !== (string) $event['title'] && '' !== Evangtermine_Eventpage::segment( $event ) ) {
							$found[ $event['id'] ] = self::reduce( $event );
						}
					}
					// Of the coming events the first page is enough: the set keeps the next ones.
					if ( isset( $lists[ $index ]['past'] ) && $list['sent'] >= self::MAX_EVENTS ) {
						$next[] = array_merge( $lists[ $index ], array( 'pageID' => $page + 1 ) );
					}
				}
				$lists = $next;
			}
		}
		uasort(
			$found,
			static function ( $a, $b ) {
				$order = strcmp( $a['start_date'] . $a['start_rfc'], $b['start_date'] . $b['start_rfc'] );
				// PHP 7.4 does not keep the order of equal entries, and the ETag must not change without a reason.
				return 0 === $order ? (int) $a['id'] - (int) $b['id'] : $order;
			}
		);
		$now    = time();
		$past   = array();
		$coming = array();
		foreach ( $found as $event ) {
			if ( Evangtermine_Sitemap::end_time( $event ) < $now ) {
				$past[] = $event;
			} else {
				$coming[] = $event;
			}
		}
		return array(
			'time'   => $now,
			'past'   => array_slice( $past, -self::MAX_EVENTS ),
			'coming' => array_slice( $coming, 0, self::MAX_EVENTS ),
		);
	}

	/**
	 * The fields of an event that the feeds need: a whole event has several KB.
	 *
	 * @param array $event Normalised event.
	 * @return array
	 */
	private static function reduce( array $event ) {
		$small          = array_intersect_key( $event, array_flip( array( 'id', 'title', 'subtitle', 'description_short', 'date_text', 'start_date', 'start_rfc', 'end_rfc', 'end_time', 'all_day', 'mode', 'status', 'modified', 'type' ) ) );
		$small['place'] = array_intersect_key( $event['place'], array_flip( array( 'name', 'street', 'zip', 'city', 'lat', 'lng' ) ) );
		$small['image'] = array_intersect_key( $event['image'], array_flip( array( 'url', 'big', 'square', 'copyright', 'license' ) ) );
		return $small;
	}

	/**
	 * Name of the feeds.
	 *
	 * @param bool $internal Calendar with the internal events.
	 * @return string
	 */
	private static function name( $internal = false ) {
		/* translators: %s: name of the website */
		$name = $internal ? __( 'Internal events – %s', 'evangtermine' ) : __( 'Events – %s', 'evangtermine' );
		return sprintf( $name, self::site_name() );
	}

	/**
	 * Calendar file with the coming events and those of the last 30 days, which would otherwise vanish from subscribed calendars.
	 *
	 * @param array $set      Set of events, see events().
	 * @param bool  $internal Calendar with the internal events.
	 * @return string
	 */
	public static function ical( array $set, $internal = false ) {
		$events = array();
		foreach ( array_merge( $set['past'], $set['coming'] ) as $event ) {
			$events[] = array( $event, Evangtermine_Eventpage::url_for( $event ) );
		}
		return Evangtermine_Ical::build_all( $events, self::name( $internal ), $set['time'] );
	}

	/**
	 * RSS 2.0 with the coming events.
	 *
	 * @param array $set Set of events, see events().
	 * @return string
	 */
	public static function rss( array $set ) {
		$zone  = new DateTimeZone( Evangtermine_Eventmodel::TIMEZONE );
		$date  = static function ( $time ) use ( $zone ) {
			return ( new DateTimeImmutable( '@' . $time ) )->setTimezone( $zone )->format( DATE_RSS );
		};
		$lines = array(
			'<?xml version="1.0" encoding="UTF-8"?>',
			'<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom">',
			'<channel>',
			'<title>' . self::xml( self::name() ) . '</title>',
			'<link>' . self::xml( Evangtermine_Basepage::calendar_url() ) . '</link>',
			'<atom:link href="' . self::xml( self::url( self::RSS ) ) . '" rel="self" type="application/rss+xml"/>',
			'<description>' . self::xml( __( 'The next events', 'evangtermine' ) ) . '</description>',
			'<language>' . self::xml( (string) get_bloginfo( 'language' ) ) . '</language>',
			'<lastBuildDate>' . $date( $set['time'] ) . '</lastBuildDate>',
			'<ttl>' . (int) ( self::TTL / MINUTE_IN_SECONDS ) . '</ttl>',
		);
		foreach ( $set['coming'] as $event ) {
			if ( Evangtermine_Sitemap::end_time( $event ) < time() ) {
				continue;
			}
			$when    = Evangtermine_Eventmodel::date_with_year( $event );
			$changed = Evangtermine_Sitemap::timestamp( $event['modified'] );
			// A set stored before the update has no image and no type. The proxy loads a few new images with each request, the next
			// events first; the others follow with the next requests (D73).
			$image  = isset( $event['image'] ) ? $event['image'] : array();
			$url    = Evangtermine_Imageproxy::getUrlForVariant( $image );
			$file   = '' === $url ? null : Evangtermine_Imageproxy::getFileInfo( $url );
			$credit = null === $file ? '' : Evangtermine_Imageproxy::getCredit( $image );
			/* translators: %s: copyright and licence of the image */
			$credit = '' === $credit ? '' : sprintf( __( 'Image: %s', 'evangtermine' ), $credit );
			$text   = '';
			foreach ( array( $when, Evangtermine_Ical::place_text( $event['place'] ), $event['subtitle'], $event['description_short'], $credit ) as $part ) {
				$text .= '' === (string) $part ? '' : '<p>' . nl2br( esc_html( $part ) ) . '</p>';
			}
			$lines[] = '<item>';
			$lines[] = '<title>' . self::xml( $event['title'] . ( '' === $when ? '' : ' – ' . $when ) ) . '</title>';
			$lines[] = '<link>' . self::xml( Evangtermine_Eventpage::url_for( $event ) ) . '</link>';
			$lines[] = '<guid isPermaLink="false">' . self::xml( Evangtermine_Ical::uid( $event ) ) . '</guid>';
			if ( $changed > 0 ) {
				// Not the start of the event: a date in the future hides items or moves the most distant event to the top (D71).
				$lines[] = '<pubDate>' . $date( $changed ) . '</pubDate>';
			}
			foreach ( Evangtermine_Eventmodel::split_list( isset( $event['type'] ) ? $event['type'] : '' ) as $type ) {
				// The calendar sends "keine Angabe" for no value.
				if ( ! Evangtermine_Eventfields::is_empty( 'Kategorie', $type ) ) {
					$lines[] = '<category>' . self::xml( $type ) . '</category>';
				}
			}
			if ( null !== $file ) {
				$lines[] = '<enclosure url="' . self::xml( $url ) . '" length="' . (int) $file['length'] . '" type="' . self::xml( $file['type'] ) . '"/>';
			}
			$lines[] = '<description>' . self::xml( $text ) . '</description>';
			$lines[] = '</item>';
		}
		$lines[] = '</channel>';
		$lines[] = '</rss>';
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Escapes a value for XML; characters that XML does not allow are left out.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function xml( $text ) {
		$text = htmlspecialchars( (string) $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_XML1, 'UTF-8' );
		return (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text );
	}

	/**
	 * Announces the RSS feed in the head of the page with all events.
	 *
	 * @return void
	 */
	public static function print_head() {
		if ( ! is_page() || ! self::is_available() || get_permalink( get_queried_object_id() ) !== Evangtermine_Basepage::calendar_link() ) {
			return;
		}
		echo '<link rel="alternate" type="application/rss+xml" title="' . esc_attr( self::name() ) . '" href="' . esc_url( self::url( self::RSS ) ) . '" />' . "\n";
	}

	/**
	 * Links below a list, if the setting is on.
	 *
	 * @return string HTML.
	 */
	public static function links() {
		if ( '1' !== (string) get_option( self::OPTION_LINKS ) || ! self::is_available() ) {
			return '';
		}
		$links = array(
			'et_feed_rss'       => array( self::url( self::RSS ), __( 'RSS feed', 'evangtermine' ) ),
			'et_feed_subscribe' => array( self::subscribe_url(), __( 'Subscribe to the calendar', 'evangtermine' ) ),
			'et_feed_file'      => array( self::url( self::ICAL ), __( 'Download the calendar file', 'evangtermine' ) ),
		);
		$html  = '<div class="et_feeds"><p class="et_feeds_title">' . esc_html__( 'All events of this website:', 'evangtermine' ) . '</p><ul>';
		foreach ( $links as $name => $link ) {
			$html .= '<li><a class="' . esc_attr( $name ) . '" href="' . esc_url( $link[0], array( 'http', 'https', 'webcal' ) ) . '" rel="nofollow">' . esc_html( $link[1] ) . '</a></li>';
		}
		return $html . '</ul><p class="et_feeds_note">' . esc_html__( 'A subscribed calendar is updated automatically. The file contains the events as they are today.', 'evangtermine' ) . '</p></div>';
	}
}
