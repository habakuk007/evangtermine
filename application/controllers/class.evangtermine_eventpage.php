<?php
/**
 * Event pages of 4.0 (issue #110): rewrite rules below the base page, slugs, redirects, status codes and the placeholder.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Serves `/<base-page-path>/YYYY-MM-DD-<title-slug>-<ID>/` through the real base page.
 *
 * The request is a normal request for the base page (`pagename`), so the theme renders it with its page template and
 * every hook of the theme (`wp_head`, `wp_footer`, tracking and SEO plugins) runs. The plugin never prints a page itself
 * and never stops the request except for a redirect or the iCal file. The status of the response is set in
 * `template_redirect`; only a real 404 sets the `is_404()` flag.
 *
 * Inactive until the 4.0 behaviour is on: see is_enabled().
 *
 * Integration for other code (JSON-LD, SEO plugins, the popup): on a request for an event page that answers 200,
 * `Evangtermine_Eventpage::get_current()` returns the context and the action `evangtermine_event_page` fires once in
 * `template_redirect`, before the theme template is loaded.
 *
 * @see docs/dev/event-page-api.md
 */
class Evangtermine_Eventpage {

	const QUERY_EVENT = 'et_event';
	const QUERY_ICAL  = 'et_ical';

	/**
	 * Maximum length of the title part of the URL.
	 */
	const SLUG_LENGTH = 60;

	/**
	 * Pattern of the last URL segment: date, optional title slug, ID.
	 */
	const SEGMENT_PATTERN = '/^(\d{4}-\d{2}-\d{2})-(?:([a-z0-9-]*?)-)?([0-9]{1,12})$/iD';

	/**
	 * Raise it when add_rules() here, in Evangtermine_Feeds or in Evangtermine_Seriespage changes: the rules are then flushed once after the update (Evangtermine_Basepage::rules_signature()).
	 */
	const RULES_VERSION = 4;

	/**
	 * Pattern of the short address: the ID alone. At least five digits: `/<page>/2/` is a part of a page and `/<page>/2026/` can be a year archive.
	 * The IDs of the calendar have seven.
	 */
	const SHORT_PATTERN = '/^[0-9]{5,12}$/D';

	/**
	 * Context of the current request, null while no event page request was resolved.
	 *
	 * @var array|null
	 */
	private static $context = null;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_shortcode( Evangtermine_Basepage::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'init', array( __CLASS__, 'add_rules' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 1 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'keep_url' ) );
		add_filter( 'document_title_parts', array( __CLASS__, 'document_title_parts' ) );
		add_filter( 'the_title', array( __CLASS__, 'the_title' ), 10, 2 );
		add_filter( 'get_canonical_url', array( __CLASS__, 'canonical_url' ) );
		add_filter( 'get_shortlink', array( __CLASS__, 'shortlink' ), 10, 2 );
	}

	/**
	 * Whether the event pages are active.
	 *
	 * They are inactive in the compatibility mode, without pretty permalinks (the rewrite rule needs them) and, as long as
	 * the plugin is below 4.0.0, in every mode: 3.7.0 ships the mode switch and the JSON lists, but its lists still
	 * link to the remote detail page (D29), so event pages would exist without a link to them. The filter
	 * `evangtermine_event_pages_enabled` lets a site or a test switch them on early.
	 *
	 * @param bool $ignore_permalinks Leave the permalink structure out of the check (admin notice).
	 * @return bool
	 */
	public static function is_enabled( $ignore_permalinks = false ) {
		$enabled = Evangtermine_Mode::is_json() && version_compare( ET_VERSION, '4.0.0', '>=' );
		/**
		 * Filters whether the event pages are active.
		 *
		 * @param bool $enabled Default: JSON mode and plugin version 4.0.0 or later.
		 */
		$enabled = (bool) apply_filters( 'evangtermine_event_pages_enabled', $enabled );
		return $enabled && ( $ignore_permalinks || '' !== (string) get_option( 'permalink_structure' ) );
	}

	/**
	 * Adds the query variables.
	 *
	 * @param array $vars Query variables.
	 * @return array
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_EVENT;
		$vars[] = self::QUERY_ICAL;
		return $vars;
	}

	/**
	 * Registers the rewrite rules: below the current base path and below the previous base paths (those only to redirect).
	 * Only the form date-title-ID and the ID alone match, so real child pages of the base page keep working (WordPress gives no
	 * page a slug of digits only).
	 *
	 * @return void
	 */
	public static function add_rules() {
		$path = Evangtermine_Basepage::path();
		if ( '' === $path || ! self::is_enabled() ) {
			return;
		}
		$segment = '(\d{4}-\d{2}-\d{2}-(?:[a-z0-9-]*-)?[0-9]{1,12})';
		foreach ( array_merge( array( $path ), Evangtermine_Basepage::old_paths() ) as $base ) {
			// WordPress matches rules case-sensitively; an upper-case URL is meant to be redirected to the canonical one.
			$prefix = '^(?i)' . preg_quote( $base, '#' ) . '/' . $segment;
			add_rewrite_rule( $prefix . '/ical/?$', 'index.php?pagename=' . $path . '&' . self::QUERY_EVENT . '=$matches[1]&' . self::QUERY_ICAL . '=1', 'top' );
			add_rewrite_rule( $prefix . '/?$', 'index.php?pagename=' . $path . '&' . self::QUERY_EVENT . '=$matches[1]', 'top' );
			add_rewrite_rule( '^(?i)' . preg_quote( $base, '#' ) . '/([0-9]{5,12})/?$', 'index.php?pagename=' . $path . '&' . self::QUERY_EVENT . '=$matches[1]', 'top' );
		}
	}

	/**
	 * The URL segment of an event: `YYYY-MM-DD-<title-slug>-<ID>` (no title part if the title gives no slug).
	 *
	 * @param array $event Normalised event.
	 * @return string Empty if the event has no usable date or ID.
	 */
	public static function segment( array $event ) {
		$date = isset( $event['start_date'] ) ? (string) $event['start_date'] : '';
		$id   = isset( $event['id'] ) ? (string) $event['id'] : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $date ) || ! preg_match( '/^[0-9]{1,12}$/D', $id ) ) {
			return '';
		}
		$slug = self::slug( isset( $event['title'] ) ? (string) $event['title'] : '' );
		return $date . '-' . ( '' !== $slug ? $slug . '-' : '' ) . $id;
	}

	/**
	 * Title slug: lower case ASCII with German umlauts spelled out (independent of the site language), at most
	 * SLUG_LENGTH characters, cut at a hyphen where possible. Characters without an ASCII form are dropped.
	 *
	 * @param string $title Event title.
	 * @return string
	 */
	public static function slug( $title ) {
		$title = strtr(
			$title,
			array(
				'ä' => 'ae',
				'ö' => 'oe',
				'ü' => 'ue',
				'Ä' => 'Ae',
				'Ö' => 'Oe',
				'Ü' => 'Ue',
				'ß' => 'ss',
			)
		);
		$slug  = sanitize_title( $title );
		// Anything sanitize_title() left percent-encoded has no ASCII form.
		$slug = (string) preg_replace( '/%[0-9a-fA-F]{2}/', '', $slug );
		$slug = strtolower( (string) preg_replace( '/[^a-z0-9-]+/i', '', $slug ) );
		$slug = trim( (string) preg_replace( '/-+/', '-', $slug ), '-' );
		if ( strlen( $slug ) > self::SLUG_LENGTH ) {
			$cut  = substr( $slug, 0, self::SLUG_LENGTH );
			$next = substr( $slug, self::SLUG_LENGTH, 1 );
			if ( '-' !== $next && false !== strrpos( $cut, '-' ) ) {
				$cut = substr( $cut, 0, (int) strrpos( $cut, '-' ) );
			}
			$slug = trim( $cut, '-' );
		}
		return $slug;
	}

	/**
	 * Public URL of an event page.
	 *
	 * @param array $event Normalised event.
	 * @return string Empty if there is no base page or the event has no usable date.
	 */
	public static function url_for( array $event ) {
		$segment = self::segment( $event );
		$page    = Evangtermine_Basepage::page_id();
		if ( '' === $segment || 0 === $page ) {
			return '';
		}
		$base = get_permalink( $page );
		return is_string( $base ) && '' !== $base ? trailingslashit( $base ) . $segment . '/' : '';
	}

	/**
	 * Short address of an event, which stays the same when its title or date changes. It redirects to the event page.
	 *
	 * @param array $event Normalised event.
	 * @return string Empty if there is no base page or the ID is too short (SHORT_PATTERN).
	 */
	public static function short_url_for( array $event ) {
		$id   = isset( $event['id'] ) ? (string) $event['id'] : '';
		$page = Evangtermine_Basepage::page_id();
		if ( 0 === $page || ! preg_match( self::SHORT_PATTERN, $id ) ) {
			return '';
		}
		$base = get_permalink( $page );
		return is_string( $base ) && '' !== $base ? trailingslashit( $base ) . $id . '/' : '';
	}

	/**
	 * Where the events of a list link to.
	 *
	 * @param array  $params Effective query parameters of the list (`vid`, `region`, `kk`).
	 * @param string $remote Base URL of the calendar host of the list.
	 * @return string `page` (event pages of this site), `remote` (the event pages are active, but the list is outside the
	 *                scope or there is no usable base page) or empty (the event pages are inactive: target of 3.x).
	 */
	public static function link_target( array $params, $remote ) {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$settings = new Evangtermine_Query();
		$own      = '' !== $remote && $settings->getRemoteBaseUrl() === $remote;
		return $own && 'ok' === Evangtermine_Basepage::state() && Evangtermine_Scope::from_options()->covers( $params ) ? 'page' : 'remote';
	}

	/**
	 * Context of the current request when it is an event page that answers 200, else null.
	 *
	 * @return array|null Keys: `status` (200), `event` (normalised event, see Evangtermine_Eventmodel), `url` (canonical
	 *                    URL of the event page), `ical_url`.
	 */
	public static function get_current() {
		return ( null !== self::$context && 200 === self::$context['status'] ) ? self::$context : null;
	}

	/**
	 * Status of the response for the current request if it is an event page request (200, 404, 410, 429 or 503), else 0.
	 *
	 * @return int
	 */
	public static function get_status() {
		return null === self::$context ? 0 : (int) self::$context['status'];
	}

	/**
	 * Resolves the request in `template_redirect`: 301 for wrong or old URLs, the status code for everything else.
	 *
	 * @return void
	 */
	public static function handle() {
		if ( ! self::is_enabled() || is_admin() ) {
			return;
		}
		$segment = (string) get_query_var( self::QUERY_EVENT );
		if ( '' === $segment && Evangtermine_Seriespage::handle() ) {
			return;
		}
		if ( '' === $segment ) {
			self::redirect_legacy_link();
			self::redirect_base_page();
			return;
		}
		if ( ! self::is_base_page() ) {
			return;
		}
		$ical    = '' !== (string) get_query_var( self::QUERY_ICAL );
		$context = self::resolve( $segment, $ical );
		if ( 'redirect' === $context['action'] ) {
			Evangtermine_Datacache::redirect( self::keep_query( $context['url'] ), 301 );
		}
		self::$context = $context;
		self::send_status( $context['status'] );

		if ( 200 !== $context['status'] ) {
			return;
		}
		if ( ! empty( $context['ical'] ) ) {
			self::send_ical( $context );
		}
		/**
		 * Fires once for a request of an event page that answers 200, before the theme template is loaded.
		 *
		 * @param array $event   Normalised event (Evangtermine_Eventmodel::normalise()).
		 * @param array $context Context: `status`, `event`, `url`, `ical_url`.
		 */
		do_action( 'evangtermine_event_page', $context['event'], $context );
	}

	/**
	 * Whether the current request is for the base page. False while no base page is set (is_page( 0 ) would be true for
	 * every page).
	 *
	 * @return bool
	 */
	public static function is_base_page() {
		$id = Evangtermine_Basepage::page_id();
		return $id > 0 && is_page( $id );
	}

	/**
	 * Decides about the request.
	 *
	 * @param string $segment Last URL segment (not trusted).
	 * @param bool   $ical    Whether the iCal file is requested.
	 * @return array Keys: `action` (`redirect` or `page`), `status`, `event`, `url`, `ical_url`, `ical`.
	 */
	private static function resolve( $segment, $ical ) {
		$context = array(
			'action'   => 'page',
			'status'   => 404,
			'event'    => null,
			'url'      => '',
			'ical_url' => '',
			'ical'     => $ical,
		);
		if ( preg_match( self::SHORT_PATTERN, $segment ) ) {
			$id   = $segment;
			$date = '';
		} elseif ( preg_match( self::SEGMENT_PATTERN, $segment, $m ) ) {
			$id   = $m[3];
			$date = $m[1];
		} else {
			return $context;
		}
		$scope  = Evangtermine_Scope::from_options();
		$result = $scope->check_event( $id, $date );

		$status = self::status_of( $result['decision'] );
		if ( 200 !== $status ) {
			$context['status'] = $status;
			return $context;
		}

		$event = $result['event'];
		$url   = self::url_for( $event );
		if ( '' === $url ) {
			return $context;
		}
		$canonical = $ical ? $url . 'ical/' : $url;
		if ( ! $result['date_matches'] || self::segment( $event ) !== $segment || ! self::is_request_url( $canonical ) ) {
			$context['action'] = 'redirect';
			$context['url']    = $canonical;
			return $context;
		}
		$context['status']   = 200;
		$context['event']    = $event;
		$context['url']      = $url;
		$context['ical_url'] = $url . 'ical/';
		return $context;
	}

	/**
	 * HTTP status for a decision of the scope check.
	 *
	 * @param string $decision Decision, see Evangtermine_Scope::check_event().
	 * @return int 200, 404, 410, 429 or 503.
	 */
	public static function status_of( $decision ) {
		switch ( $decision ) {
			case Evangtermine_Scope::ALLOW:
				return 200;
			case Evangtermine_Scope::GONE:
			case Evangtermine_Scope::DELETED:
				return 410;
			case Evangtermine_Scope::RATE_LIMITED:
				return 429;
			case Evangtermine_Scope::UNAVAILABLE:
				return 503;
		}
		return 404;
	}

	/**
	 * Text for a request without an event to show, for the page and the popup.
	 *
	 * @param int $status HTTP status (0: the base page without an event).
	 * @return string
	 */
	public static function notice_text( $status ) {
		switch ( $status ) {
			case 404:
			case 410:
				return __( 'This event is no longer available.', 'evangtermine' );
			case 429:
				return __( 'Too many requests. Please try again in a minute.', 'evangtermine' );
			case 503:
				return __( 'The events are currently not available. Please try again later.', 'evangtermine' );
		}
		return __( 'Please choose an event from the calendar.', 'evangtermine' );
	}

	/**
	 * Whether the path of the current request is the path of this URL (case of percent escapes and the trailing slash count).
	 *
	 * @param string $url Canonical URL.
	 * @return bool
	 */
	public static function is_request_url( $url ) {
		$request = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared.
		$request = is_string( $request ) ? (string) wp_parse_url( $request, PHP_URL_PATH ) : '';
		$wanted  = (string) wp_parse_url( $url, PHP_URL_PATH );
		return strtolower( $request ) === strtolower( $wanted );
	}

	/**
	 * Adds the query string of the request (campaign parameters and the like) to a redirect target. The internal
	 * variables, the 3.x parameter and the page variables of WordPress (they name the page that is left) are removed.
	 *
	 * @param string $url Target URL.
	 * @return string
	 */
	public static function keep_query( $url ) {
		$query = isset( $_SERVER['QUERY_STRING'] ) ? wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed and rebuilt below.
		if ( ! is_string( $query ) || '' === $query ) {
			return $url;
		}
		parse_str( $query, $args );
		unset( $args[ self::QUERY_EVENT ], $args[ self::QUERY_ICAL ], $args[ Evangtermine_Seriespage::QUERY ], $args['etID'], $args['p'], $args['page_id'], $args['pagename'] );
		// Plain keys only: add_query_arg() does not encode keys, and a decoded key could carry a separator.
		foreach ( array_keys( $args ) as $key ) {
			if ( ! preg_match( '/^[A-Za-z0-9_-]+$/D', (string) $key ) ) {
				unset( $args[ $key ] );
			}
		}
		return empty( $args ) ? $url : add_query_arg( urlencode_deep( $args ), $url );
	}

	/**
	 * 3.x links (`?etID=<ID>` on a list page) go to the event page with a 301, if the event has a page. Anything else is left to
	 * the page, so the 3.x detail view keeps working for events without a page.
	 *
	 * @return void
	 */
	private static function redirect_legacy_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public link, read only to build a redirect.
		$id = isset( $_GET['etID'] ) && is_string( $_GET['etID'] ) ? sanitize_text_field( wp_unslash( $_GET['etID'] ) ) : '';
		if ( ! preg_match( '/^[0-9]{1,12}$/D', $id ) || ! is_singular() || self::is_base_page() ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$result = Evangtermine_Scope::from_options()->check_event( $id, '' );
		if ( Evangtermine_Scope::ALLOW !== $result['decision'] ) {
			return;
		}
		$url = self::url_for( $result['event'] );
		if ( '' !== $url ) {
			Evangtermine_Datacache::redirect( self::keep_query( $url ), 301 );
		}
	}

	/**
	 * The base page without an event goes to the page with all events, if the setting says so. A 302: the setting can change.
	 *
	 * @return void
	 */
	private static function redirect_base_page() {
		if ( ! self::is_base_page() || is_preview() || is_customize_preview() || is_feed() || is_embed() ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		$url    = in_array( $method, array( 'GET', 'HEAD' ), true ) ? Evangtermine_Basepage::redirect_url() : '';
		if ( '' !== $url ) {
			Evangtermine_Datacache::redirect( self::keep_query( $url ), 302 );
		}
	}

	/**
	 * Sends the status of the response and prepares the query for it. A real 404 sets the `is_404()` flag (the theme shows
	 * its 404 page); 200, 410, 429 and 503 keep the base page, which shows a note through the placeholder.
	 *
	 * @param int $status HTTP status.
	 * @return void
	 */
	public static function send_status( $status ) {
		global $wp_query;
		if ( 404 === $status ) {
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}
		if ( 200 === $status ) {
			return;
		}
		status_header( $status );
		if ( 429 === $status || 503 === $status ) {
			Evangtermine_Cachepurge::prevent_page_cache();
			header( 'Retry-After: ' . ( 429 === $status ? '60' : '120' ) );
		}
	}

	/**
	 * Sends the iCal file of the event and stops (the only place where the plugin ends the request).
	 *
	 * @param array $context Context of the request.
	 * @return void
	 */
	private static function send_ical( array $context ) {
		$ics = Evangtermine_Ical::build( $context['event'], $context['url'] );
		if ( '' === $ics ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}
		nocache_headers();
		header( 'Content-Type: text/calendar; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="event-' . absint( $context['event']['id'] ) . '.ics"' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex' ); // A file for the calendar of the visitor, not a search result.
		echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Calendar text, escaped by Evangtermine_Ical.
		exit;
	}

	/**
	 * Keeps WordPress from "correcting" an event URL (the plugin redirects by itself).
	 *
	 * @param string|false $redirect_url Target.
	 * @return string|false
	 */
	public static function keep_url( $redirect_url ) {
		// The context is only set for a request of the base page with an event segment (also after set_404(), when is_page() is false).
		return null !== self::$context ? false : $redirect_url;
	}

	/**
	 * Document title: the title of the event.
	 *
	 * @param array $parts Title parts.
	 * @return array
	 */
	public static function document_title_parts( $parts ) {
		$context = self::get_current();
		if ( null !== $context && is_array( $parts ) && '' !== (string) $context['event']['title'] ) {
			$parts['title'] = (string) $context['event']['title'];
		}
		return $parts;
	}

	/**
	 * Heading of the page: the title of the event (only the title of the base page in the main loop).
	 *
	 * @param string $title   Title.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public static function the_title( $title, $post_id = 0 ) {
		$context = self::get_current();
		if ( null === $context || '' === (string) $context['event']['title'] || ! in_the_loop() || ! is_main_query() ) {
			return $title;
		}
		// The title comes from the calendar host and themes print the heading without escaping.
		return Evangtermine_Basepage::page_id() === (int) $post_id ? esc_html( (string) $context['event']['title'] ) : $title;
	}

	/**
	 * Canonical URL: the event page (core prints the permalink of the base page otherwise).
	 *
	 * @param string $canonical Canonical URL.
	 * @return string
	 */
	public static function canonical_url( $canonical ) {
		$context = self::get_current();
		return null === $context ? $canonical : $context['url'];
	}

	/**
	 * Short link of an event page: core prints the one of the base page (`?p=`), which does not lead to the event.
	 *
	 * @param string $shortlink Short link.
	 * @param int    $post_id   Post ID, 0 for the current page.
	 * @return string
	 */
	public static function shortlink( $shortlink, $post_id = 0 ) {
		$context = self::get_current();
		if ( null === $context || ! in_array( (int) $post_id, array( 0, Evangtermine_Basepage::page_id() ), true ) ) {
			return $shortlink;
		}
		return self::short_url_for( $context['event'] );
	}

	/**
	 * Whether the current page is the base page without an event: only a list of the next events, not to be indexed (Evangtermine_Seo).
	 *
	 * @return bool
	 */
	public static function is_empty_base_page() {
		return null === self::$context && 0 === Evangtermine_Seriespage::get_status() && self::is_enabled() && self::is_base_page();
	}

	/**
	 * Content between `[et_detail]` and `[/et_detail]`, without the halves of the paragraphs that WordPress puts around the two
	 * placeholders ("<p>[et_detail]</p> ... <p>[/et_detail]</p>").
	 *
	 * @param string|null $content Content.
	 * @return string Empty if there is nothing to show.
	 */
	public static function own_content( $content ) {
		$content = (string) preg_replace( '#^(?:\s|&nbsp;|\xC2\xA0|<p>(?:\s|&nbsp;|\xC2\xA0)*</p>|</p>|<br\s*/?>)+|(?:\s|&nbsp;|\xC2\xA0|<p>(?:\s|&nbsp;|\xC2\xA0)*</p>|<p>|<br\s*/?>)+$#i', '', (string) $content );
		// Text on the line of a placeholder: WordPress took away the start of the first paragraph, or the end of the last one.
		if ( preg_match_all( '#<(/?)p(?:\s[^>]*)?>#i', $content, $tags ) ) {
			$content = ( '/' === $tags[1][0] ? '<p>' : '' ) . $content . ( '' === end( $tags[1] ) ? '</p>' : '' );
		}
		return preg_match_all( '#<p[\s>]#i', $content ) === preg_match_all( '#</p>#i', $content ) ? $content : force_balance_tags( $content );
	}

	/**
	 * Placeholder `[et_detail]`: the event, or a note for the status of the request. `[et_detail]...[/et_detail]`: the content in
	 * between is shown when the page is opened without an event, instead of the next events (D62).
	 *
	 * @param array|string $attributes Attributes, not used.
	 * @param string|null  $content    Content of the enclosing form.
	 * @return string HTML.
	 */
	public static function shortcode( $attributes = array(), $content = null ) {
		// Only on the base page: elsewhere (another page, an excerpt) the placeholder prints nothing.
		if ( ! self::is_enabled() || ! self::is_base_page() ) {
			return '';
		}
		$status = self::get_status();
		Evangtermine_Listview::enqueue_event_style();
		if ( 200 === Evangtermine_Seriespage::get_status() ) {
			return Evangtermine_Seriespage::render();
		}
		if ( 0 === $status ) {
			$status = Evangtermine_Seriespage::get_status(); // Without a page of the series: the same notes as for an event.
		}
		if ( $status > 0 ) {
			// Print button, and going back to the list after a reload of the address that the popup had set.
			Evangtermine_Listview::enqueue_popup_script();
		}
		if ( 200 === $status ) {
			$context = self::get_current();
			$series  = Evangtermine_Series::of_event( $context['event'] );
			return Evangtermine_Eventdetail::render(
				$context['event'],
				array(
					'title_level'      => 1,
					'show_title'       => false,
					'url'              => $context['url'],
					'dates'            => $series['dates'],
					'series_url'       => null === $series['series'] ? '' : Evangtermine_Seriespage::url_for( $series['series'] ),
					'ical_url'         => $context['ical_url'],
					'calendar_url'     => Evangtermine_Basepage::calendar_url(),
					'second_organiser' => Evangtermine_Scope::from_options()->second_organiser( $context['event'] ),
				)
			);
		}
		if ( 404 === $status ) {
			return '';
		}
		$own = 0 === $status ? self::own_content( $content ) : '';
		if ( '' !== $own ) {
			// WordPress took only the outer placeholder out of its paragraph, not the shortcodes in between.
			/** This filter is documented at the end of this method. */
			return (string) apply_filters( 'evangtermine_event_notice_html', '<div class="et_base_content">' . do_shortcode( shortcode_unautop( $own ) ) . '</div>', 0 );
		}
		// The base page without an event: the next events, so that the page is of use when somebody opens it.
		$list = 0 === $status ? Evangtermine_Listview::render_upcoming() : '';
		if ( null !== $list && '' !== $list ) {
			$html  = '<h2 class="et_upcoming_title">' . esc_html__( 'Upcoming events', 'evangtermine' ) . '</h2>' . $list;
			$label = __( 'Show all events', 'evangtermine' );
		} else {
			// Null: the calendar does not answer.
			$html  = '<p class="et_event_notice">' . esc_html( self::notice_text( null === $list ? 503 : $status ) ) . '</p>';
			$label = __( 'Show the upcoming events', 'evangtermine' );
		}
		$html .= '<p class="et_event_calendar_link"><a href="' . esc_url( Evangtermine_Basepage::calendar_url() ) . '">' . esc_html( $label ) . '</a></p>';
		/**
		 * Filters what the placeholder prints when there is no event to show: the next events (status 0) or a note.
		 *
		 * @param string $html   HTML.
		 * @param int    $status HTTP status of the request (0: not an event request).
		 */
		return (string) apply_filters( 'evangtermine_event_notice_html', $html, $status );
	}
}
