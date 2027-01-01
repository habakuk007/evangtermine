<?php
/**
 * Popup of the event pages: setting, script and REST route (issue #118).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The links of the lists stay real links to the event page. On a plain left click the script assets/scripts/et_popup.js
 * opens a dialog instead and fills it with the answer of `GET /wp-json/evangtermine/v1/event/<ID>`: the same template and
 * the same decision (scope, negative cache, limit of uncached requests) as the event page.
 */
class Evangtermine_Eventpopup {

	/**
	 * Option: when the links open the popup.
	 */
	const OPTION = 'evangtermine_popup';

	/**
	 * Option: report views in the popup to Matomo ('1'). Off by default.
	 */
	const OPTION_MATOMO = 'evangtermine_matomo';

	/**
	 * Values of the option. AUTO: on wide screens only.
	 */
	const AUTO   = 'auto';
	const ALWAYS = 'always';
	const NEVER  = 'never';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Current setting. Without event pages the option has no effect: the popup of 3.x (frame) opens on every screen.
	 *
	 * @return string AUTO, ALWAYS or NEVER.
	 */
	public static function mode() {
		if ( ! Evangtermine_Eventpage::is_enabled() ) {
			return self::ALWAYS;
		}
		return self::stored();
	}

	/**
	 * Value of the option, also while it has no effect: the settings page must not save the replacement of mode().
	 *
	 * @return string AUTO, ALWAYS or NEVER.
	 */
	public static function stored() {
		$mode = get_option( self::OPTION, self::AUTO );
		return in_array( $mode, array( self::ALWAYS, self::NEVER ), true ) ? $mode : self::AUTO;
	}

	/**
	 * Value of the attribute `data-et-event`: ID and date of the event. The script builds the address of the route from it.
	 *
	 * @param array $event Normalised event.
	 * @return string `<ID>:<YYYY-MM-DD>`, empty if the links of the site open no popup.
	 */
	public static function attribute( array $event ) {
		return self::NEVER === self::mode() ? '' : $event['id'] . ':' . $event['start_date'];
	}

	/**
	 * Whether the script reports views in the popup to Matomo (#340).
	 *
	 * @return bool
	 */
	public static function counts_in_matomo() {
		return '1' === get_option( self::OPTION_MATOMO );
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public static function register_routes() {
		if ( ! Evangtermine_Eventpage::is_enabled() ) {
			return;
		}
		register_rest_route(
			Evangtermine_Panelsmore::REST_NAMESPACE,
			'/event/(?P<id>[0-9]{1,12})',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true', // Public, read only: the same content as the public event page.
				'args'                => array(
					'id'   => array(
						'description' => 'ID of the event.',
						'type'        => 'string',
						'required'    => true,
					),
					'date' => array(
						'description' => 'Start date of the event (YYYY-MM-DD). Another value is ignored.',
						'type'        => 'string',
					),
				),
			)
		);
	}

	/**
	 * Address of the route without the ID.
	 *
	 * @return string
	 */
	public static function route_url() {
		return Evangtermine_Datacache::versioned_url( rest_url( Evangtermine_Panelsmore::REST_NAMESPACE . '/event/' ) );
	}

	/**
	 * Answers a request of the route.
	 *
	 * @param WP_REST_Request $request Request (`id`, optional `date`: start date, saves a request to the calendar).
	 * @return WP_REST_Response Data: `id`, `title`, `url`, `html`; for an error `message`.
	 */
	public static function handle( $request ) {
		$id     = (string) $request->get_param( 'id' );
		$date   = $request->get_param( 'date' );
		$date   = is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $date ) ? $date : '';
		$result = Evangtermine_Scope::from_options()->check_event( $id, $date );
		$status = Evangtermine_Eventpage::status_of( $result['decision'] );
		$url    = 200 === $status ? Evangtermine_Eventpage::url_for( $result['event'] ) : '';
		if ( 200 === $status && '' === $url ) {
			$status = 404;
		}
		if ( 200 !== $status ) {
			return self::error( $status );
		}
		$series   = Evangtermine_Series::of_event( $result['event'] );
		$html     = Evangtermine_Eventdetail::render(
			$result['event'],
			array(
				'title_level'      => 2,
				'back'             => false,
				'show_title'       => false,
				'url'              => $url,
				'dates'            => $series['dates'],
				'series_url'       => null === $series['series'] ? '' : Evangtermine_Seriespage::url_for( $series['series'] ),
				'ical_url'         => $url . 'ical/',
				'calendar_url'     => Evangtermine_Basepage::calendar_url(),
				'second_organiser' => Evangtermine_Scope::from_options()->second_organiser( $result['event'] ),
			)
		);
		$response = new WP_REST_Response(
			array(
				'id'    => $id,
				'title' => (string) $result['event']['title'],
				'url'   => $url,
				'html'  => $html,
			),
			200
		);
		Evangtermine_Datacache::browser_cache( $response, Evangtermine_Datacache::ttl_event() );
		return $response;
	}

	/**
	 * Answer without an event.
	 *
	 * @param int $status HTTP status.
	 * @return WP_REST_Response
	 */
	private static function error( $status ) {
		$response = new WP_REST_Response( array( 'message' => Evangtermine_Eventpage::notice_text( $status ) ), $status );
		$response->header( 'Cache-Control', 'no-store' );
		if ( 429 === $status || 503 === $status ) {
			$response->header( 'Retry-After', 429 === $status ? '60' : '120' );
		}
		return $response;
	}
}
