<?php
/**
 * "Load more" of et_panels in the JSON mode (issue #206): REST route that renders the next page of tiles.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Route `evangtermine/v1/panels`: the tiles of one page as HTML from the panels template.
 *
 * The browser asks the own site only; the server reads the (cached) data layer and the image proxy, so a visitor never
 * contacts the calendar host. The route is public, so the query parameters of the shortcode travel with a signature
 * (HMAC-SHA256, key derived from wp_salt('auth'), like the mini calendar, issue #147): a request that was not created by a
 * page of this site is answered with 403 before anything is fetched. The page number is not signed, it is limited to the
 * pages of the list. The cap of four new image downloads per request applies as everywhere (Evangtermine_Imageproxy).
 */
class Evangtermine_Panelsmore {

	const REST_NAMESPACE = 'evangtermine/v1';

	const SIGNATURE_CONTEXT = 'evangtermine-panels';

	const SCRIPT_HANDLE = 'evangtermine-panels-more';

	// Highest page number a request may ask for (the visitor filter of the lists uses the same limit).
	const MAX_PAGE = 99999;

	/**
	 * Registers the route (hook rest_api_init).
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/panels',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'handle' ),
				'permission_callback' => '__return_true', // Public, read only; the signature restricts the queries.
			)
		);
	}

	/**
	 * Loads the script of the button (only on pages with a next page).
	 *
	 * @return void
	 */
	public static function enqueue_script() {
		wp_enqueue_script( self::SCRIPT_HANDLE, plugins_url( 'assets/scripts/et_panels_more.js', ET_BASE_PATH . '/evangtermine.php' ), array(), ET_ASSET_VERSION, true );
	}

	/**
	 * Canonical form of the query parameters: scalar values with valid names, sorted by name, without the page.
	 *
	 * @param array $params Query parameters of the list.
	 * @return array
	 */
	public static function clean_params( array $params ) {
		$clean = array();
		foreach ( $params as $name => $value ) {
			$name = Evangtermine_Query::cleanParameterName( (string) $name );
			if ( '' === $name || 'pageID' === $name || ! is_scalar( $value ) ) {
				continue;
			}
			$clean[ $name ] = (string) $value;
		}
		ksort( $clean );
		return $clean;
	}

	/**
	 * Signature of a parameter set.
	 *
	 * @param array $params Query parameters of the list.
	 * @return string 64 hex characters.
	 */
	public static function sign( array $params ) {
		$canonical = http_build_query( self::clean_params( $params ), '', '&', PHP_QUERY_RFC3986 );
		return hash_hmac( 'sha256', $canonical, hash_hmac( 'sha256', self::SIGNATURE_CONTEXT, wp_salt( 'auth' ) ) );
	}

	/**
	 * Arguments of the button for the page after the current one: the address of the route (parameters and signature, the
	 * script adds the page) and the number of the next page.
	 *
	 * @param array $params Query parameters of the list.
	 * @param int   $page   Number of the page the button loads.
	 * @return array array( 'url' => string, 'page' => int )
	 */
	public static function more_args( array $params, $page ) {
		$clean = self::clean_params( $params );
		return array(
			'url'  => add_query_arg(
				array(
					'q'   => rawurlencode( http_build_query( $clean, '', '&', PHP_QUERY_RFC3986 ) ), // add_query_arg() does not encode values.
					'sig' => self::sign( $clean ),
				),
				Evangtermine_Datacache::versioned_url( rest_url( self::REST_NAMESPACE . '/panels' ) )
			),
			'page' => (int) $page,
		);
	}

	/**
	 * Route .../panels: checks the signature and renders the tiles of the page.
	 *
	 * @param WP_REST_Request $request Request (`q`, `sig`, `page`).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function handle( $request ) {
		$raw_query = $request->get_param( 'q' );
		$sig       = $request->get_param( 'sig' );
		$page      = $request->get_param( 'page' );

		$params = array();
		if ( is_string( $raw_query ) ) {
			parse_str( $raw_query, $params );
		}
		$params = self::clean_params( $params );
		if ( ! is_string( $sig ) || '' === $sig || empty( $params['vid'] ) || ! hash_equals( self::sign( $params ), $sig ) ) {
			return new WP_Error( 'evangtermine_forbidden', 'Invalid signature.', array( 'status' => 403 ) );
		}
		if ( ! is_scalar( $page ) || ! preg_match( '/^[0-9]{1,5}$/', (string) $page ) || (int) $page < 2 || (int) $page > self::MAX_PAGE ) {
			return new WP_Error( 'evangtermine_bad_page', 'Invalid page.', array( 'status' => 400 ) );
		}
		$page = (int) $page;

		// The (cached) count first: a page behind the last one is answered without a request for the list (no amplification).
		$layer    = new Evangtermine_Datalayer();
		$count    = $layer->get_count( $params, array( 'visitor_input' => false ) );
		$per_page = (int) $layer->normalise_params( $params )['itemsPerPage'];
		if ( Evangtermine_Datalayer::STATUS_OK === $count['status'] && isset( $count['data']['total'] ) && $per_page > 0 && ( $page - 1 ) * $per_page >= (int) $count['data']['total'] ) {
			return new WP_Error( 'evangtermine_no_page', 'No such page.', array( 'status' => 404 ) );
		}

		$query  = new Evangtermine_Query();
		$result = Evangtermine_Listview::panels_context( $params, $page, $query->getRemoteBaseUrl() );
		if ( is_string( $result ) ) {
			return new WP_Error( 'evangtermine_unavailable', 'The event calendar is currently unavailable.', array( 'status' => 503 ) );
		}

		$count    = count( $result['events'] );
		$response = new WP_REST_Response(
			array(
				'html'     => Evangtermine_Listview::template( 'panels-tiles', $result ),
				'count'    => $count,
				'page'     => $page,
				'has_next' => $result['has_next'],
				'message'  => sprintf(
					/* translators: %d: number of events that were added to the list of tiles */
					_n( '%d more event loaded.', '%d more events loaded.', $count, 'evangtermine' ),
					$count
				),
			)
		);
		if ( $result['complete'] ) {
			Evangtermine_Datacache::browser_cache( $response, Evangtermine_Datacache::ttl_list() );
		} else {
			// Without the number of events there is no "Load more": browsers must not keep this answer (#336).
			$response->header( 'Cache-Control', 'no-store' );
		}
		return $response;
	}
}
