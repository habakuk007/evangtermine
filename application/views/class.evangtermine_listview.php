<?php
/**
 * List output of the JSON mode for et_veranstalter, et_teaser and the widget (issue #116).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders event lists from the data layer (JSON) with the plugin's own templates.
 *
 * The templates are in `application/views/templates/`. Every value of the remote data is escaped at the output point
 * (`esc_html()`, `esc_url()`, `esc_attr()`); the list JSON carries no markup, so nothing needs `wp_kses()` here.
 *
 * Images: the 3.x lists show no event images, so the list templates do not use the image proxy. Rendering a list
 * therefore never downloads an image (see "Images in lists" in docs/specs/4.0-event-pages.md, section 13).
 *
 * Click target in 3.7.0 (D29): every event keeps the target of 3.x. It is built in event_url() and nowhere else, so
 * 4.0.0 switches it there (event page for events in scope, remote page otherwise).
 */
class Evangtermine_Listview {

	const KIND_VERANSTALTER = 'veranstalter';
	const KIND_TEASER       = 'teaser';
	const KIND_SIDEBAR      = 'sidebar';
	const KIND_PANELS       = 'panels';

	/**
	 * Parameters of the query object that are not a query to the calendar host.
	 *
	 * @var string[]
	 */
	const LOCAL_PARAMETERS = array( 'title', 'css', 'encoding', 'tpl', 'mode', 'additionalParameters' );

	// Weekdays, months and "Uhr" follow the notation of the calendar (German); they are deliberately not translatable.
	const WEEKDAYS = array( 'So', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa' );

	const MONTHS = array( '', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember' );

	/**
	 * Query parameters for the data layer: the parameters of the query object (options, shortcode attributes, widget
	 * fields, request values) without the local ones, plus the parts of `additionalParameters`.
	 *
	 * @param Evangtermine_Query $query Query object after all values were merged in.
	 * @return array
	 */
	public static function build_params( Evangtermine_Query $query ) {
		$params = array();
		foreach ( $query->getEtParameters() as $key => $value ) {
			if ( in_array( $key, self::LOCAL_PARAMETERS, true ) || ! is_scalar( $value ) ) {
				continue;
			}
			$clean = Evangtermine_Query::cleanParameterName( $key );
			if ( '' !== $clean ) {
				$params[ $clean ] = (string) $value;
			}
		}

		// Weitere Parameter: fertiger Teil-Querystring des Widgets, nur URL-taugliche Zeichen (wie in Evangtermine_Query::getQuerystring).
		$additional = $query->getEtParameter( 'additionalParameters' );
		if ( is_scalar( $additional ) && '' !== (string) $additional ) {
			$clean_additional = ltrim( preg_replace( '/[^A-Za-z0-9_=&%.,+:~\-]/', '', (string) $additional ), '&' );
			$extra            = array();
			parse_str( $clean_additional, $extra );
			foreach ( $extra as $key => $value ) {
				$clean = Evangtermine_Query::cleanParameterName( $key );
				if ( '' !== $clean && is_scalar( $value ) && ! in_array( $clean, self::LOCAL_PARAMETERS, true ) ) {
					$params[ $clean ] = (string) $value;
				}
			}
		}
		return $params;
	}

	/**
	 * Renders a list.
	 *
	 * @param string             $kind    KIND_VERANSTALTER, KIND_TEASER, KIND_SIDEBAR or KIND_PANELS.
	 * @param Evangtermine_Query $query   Query object after all values were merged in.
	 * @param array              $context Optional: `link_args` (array, request values that links keep, e.g. the search term),
	 *                                    `visitor_input` (bool), `page` (int, current page), `base_url` (string, page of the shortcode).
	 * @return string HTML (without the wrapper of Evangtermine_View).
	 */
	public static function render( $kind, Evangtermine_Query $query, array $context = array() ) {
		$context = wp_parse_args(
			$context,
			array(
				'link_args'     => array(),
				'visitor_input' => false,
				'page'          => 1,
				'base_url'      => '',
			)
		);

		// Same rule as the compatibility mode: without an organiser ID nothing is requested.
		if ( ! $query->getEtParameter( 'vid' ) ) {
			return esc_html__( 'Error: plugin "Evangelische Termine": the organizer ID is not set.', 'evangtermine' );
		}

		$params = self::build_params( $query );
		$opts   = array( 'visitor_input' => (bool) $context['visitor_input'] );
		$layer  = new Evangtermine_Datalayer();
		$pager  = self::KIND_VERANSTALTER === $kind;

		if ( $pager ) {
			$results = $layer->get_list_and_count( $params, $opts );
			$list    = $results['list'];
			$count   = $results['count'];
		} else {
			$list  = $layer->get_list( $params, $opts );
			$count = null;
		}

		if ( Evangtermine_Datalayer::STATUS_OK !== $list['status'] ) {
			return '<p class="et_message et_unavailable">' . esc_html__( 'The event calendar is currently unavailable.', 'evangtermine' ) . '</p>';
		}

		self::maybe_enqueue_style( $kind, $query );

		$context['kind']     = $kind;
		$context['remote']   = $query->getRemoteBaseUrl();
		$context['events']   = $list['data'];
		$context['per_page'] = (int) $layer->normalise_params( $params )['itemsPerPage'];
		$context['total']    = ( null !== $count && Evangtermine_Datalayer::STATUS_OK === $count['status'] && isset( $count['data']['total'] ) ) ? (int) $count['data']['total'] : 0;

		return self::template( self::KIND_PANELS === $kind ? 'panels' : 'list', $context );
	}

	/**
	 * Loads the bundled stylesheet of the 3.x layout, as the remote HTML did, unless the site has its own stylesheet
	 * (option `css`). The sidebar output is unstyled, as in 3.x (`css=nocss`). The new mobile-first stylesheet is #122.
	 *
	 * @param string             $kind  List kind.
	 * @param Evangtermine_Query $query Query object.
	 * @return void
	 */
	private static function maybe_enqueue_style( $kind, Evangtermine_Query $query ) {
		// The panels need their own layout (grid of tiles) whatever the option says: it replaces the Bootstrap grid of the remote module (#120).
		if ( self::KIND_PANELS === $kind ) {
			wp_enqueue_style( 'evangtermine-panels', plugins_url( 'assets/styles/et_panels.css', ET_BASE_PATH . '/evangtermine.php' ), array(), ET_VERSION );
			return;
		}
		if ( '' !== (string) get_option( 'css' ) ) {
			return;
		}
		if ( self::KIND_VERANSTALTER !== $kind && 'nocss' === $query->getEtParameter( 'css' ) ) {
			return;
		}
		// Enqueued while the shortcode runs: WordPress prints it in the footer, as it does for every late enqueue.
		wp_enqueue_style( 'evangtermine-lists', plugins_url( 'assets/styles/publicintegration.css', ET_BASE_PATH . '/evangtermine.php' ), array(), ET_VERSION );
	}

	/**
	 * Include a template file and return its output.
	 *
	 * @param string $name Template name (file in application/views/templates/).
	 * @param array  $view Variables for the template.
	 * @return string
	 */
	public static function template( $name, array $view ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- $view is used by the included template.
		ob_start();
		include ET_BASE_PATH . '/application/views/templates/' . $name . '.php';
		return (string) ob_get_clean();
	}

	/**
	 * The click target of an event. This is the only place that decides where a list entry leads (D29).
	 *
	 * 3.7.0, as in 3.x: in `et_veranstalter` the detail view on the same page (`?etID=<ID>`, plus the request values
	 * that the list keeps), in the teaser and the widget the remote detail page of the calendar.
	 * 4.0.0 switches this function: event page for events in scope, remote page otherwise.
	 *
	 * @param array $event   Normalised event.
	 * @param array $context Template context (`kind`, `remote`, `link_args`, `base_url`).
	 * @return array array( 'url' => string, 'new_window' => bool )
	 */
	public static function event_url( array $event, array $context ) {
		if ( self::KIND_VERANSTALTER === $context['kind'] ) {
			$args         = $context['link_args'];
			$args['etID'] = $event['id'];
			return array(
				'url'        => add_query_arg( $args, self::base_url( $context ) ),
				'new_window' => false,
			);
		}
		return array(
			'url'        => '' === $context['remote'] ? '' : $context['remote'] . '/veranstaltung_im_detail' . $event['id'] . '.html',
			'new_window' => true,
		);
	}

	/**
	 * Address of the page that holds the shortcode (without query string).
	 *
	 * @param array $context Template context.
	 * @return string
	 */
	public static function base_url( array $context ) {
		if ( '' !== $context['base_url'] ) {
			return $context['base_url'];
		}
		$permalink = get_permalink();
		if ( is_string( $permalink ) && '' !== $permalink ) {
			return $permalink;
		}
		global $wp;
		return home_url( isset( $wp->request ) ? $wp->request : '' );
	}

	/**
	 * URL of a page of the pager.
	 *
	 * @param array $context Template context.
	 * @param int   $page    Page number.
	 * @return string
	 */
	public static function page_url( array $context, $page ) {
		$args = $context['link_args'];
		if ( $page > 1 ) {
			$args['pageID'] = $page;
		}
		return add_query_arg( $args, self::base_url( $context ) );
	}

	/**
	 * Date and time of an event for the list, in the notation of the calendar.
	 *
	 * A single-day event gives day and time separately (`et_tag`, `et_uhrzeit`), anything else (several days,
	 * "jeweils", all-day) the text that the calendar delivers.
	 *
	 * @param array $event Normalised event.
	 * @return array array( 'day' => string, 'time' => string, 'text' => string ); `text` is set instead of day/time for the free-text case.
	 */
	public static function date_parts( array $event ) {
		$fallback = array(
			'day'  => '',
			'time' => '',
			'text' => $event['date_text'],
		);
		if ( 'vonbis' !== $event['mode'] || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $event['start_date'], $date ) ) {
			return $fallback;
		}
		$end_date = '';
		$end_time = '';
		if ( '' !== $event['end_rfc'] && preg_match( '/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/', $event['end_rfc'], $end ) ) {
			$end_date = $end[1];
			$end_time = $end[2];
		}
		if ( '' !== $end_date && $end_date !== $event['start_date'] ) {
			return $fallback;
		}

		$timestamp = gmmktime( 12, 0, 0, (int) $date[2], (int) $date[3], (int) $date[1] );
		$day       = self::WEEKDAYS[ (int) gmdate( 'w', $timestamp ) ] . ', ' . (int) $date[3] . '.' . (int) $date[2] . '.';

		$time = '';
		if ( ! $event['all_day'] && preg_match( '/^\d{4}-\d{2}-\d{2}[ T](\d{2}):(\d{2})/', $event['start'], $start ) ) {
			$time = self::format_time( $start[1], $start[2] );
			if ( '' !== $end_time && substr( $end_time, 0, 2 ) . substr( $end_time, 3, 2 ) !== $start[1] . $start[2] ) {
				$time .= '-' . self::format_time( substr( $end_time, 0, 2 ), substr( $end_time, 3, 2 ) );
			}
			$time .= ' Uhr';
		}
		return array(
			'day'  => $day,
			'time' => $time,
			'text' => '',
		);
	}

	/**
	 * "9:30", or "18" for a full hour (as the calendar writes it).
	 *
	 * @param string $hour   Hour (two digits).
	 * @param string $minute Minute (two digits).
	 * @return string
	 */
	private static function format_time( $hour, $minute ) {
		return '00' === $minute ? (string) (int) $hour : (int) $hour . ':' . $minute;
	}

	/**
	 * Month heading ("November 2026") of an event, empty if the date is unknown.
	 *
	 * @param array $event Normalised event.
	 * @return string
	 */
	public static function month_label( array $event ) {
		if ( preg_match( '/^(\d{4})-(\d{2})-\d{2}$/', $event['start_date'], $m ) ) {
			return self::MONTHS[ (int) $m[2] ] . ' ' . $m[1];
		}
		return '';
	}

	/**
	 * Plain text with line breaks as `<br>` (the descriptions of the list JSON contain no markup, only CRLF).
	 *
	 * @param string $text Text.
	 * @return string Escaped HTML.
	 */
	public static function text_to_html( $text ) {
		return nl2br( esc_html( $text ), false );
	}
}
