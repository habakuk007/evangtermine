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
 * The click target of an event is built in event_url() and nowhere else.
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
	const LOCAL_PARAMETERS = array( 'title', 'css', 'encoding', 'tpl', 'mode', 'filters', 'show_organiser', 'show_city', 'show_person', 'compact', 'additionalParameters' );

	/**
	 * Largest scope (number of events) whose events decide which filter fields are useful (#234). Above it every enabled
	 * field is shown.
	 *
	 * @var int
	 */
	const MAX_SCOPE_EVENTS = 300;

	/**
	 * Fields of a list entry that can be switched off (#230) with their allowed values, the default first.
	 *
	 * @var array
	 */
	const SHOW_FIELDS = array(
		'show_organiser' => array( 'auto', 'show', 'hide' ),
		'show_city'      => array( 'auto', 'show', 'hide' ),
		'show_person'    => array( 'hide', 'show' ),
	);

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
	 * Display settings from shortcode attributes or widget fields; a missing or unknown value is the default.
	 *
	 * @param mixed $attributes Shortcode attributes or widget instance.
	 * @return array Name of the setting => value, see SHOW_FIELDS.
	 */
	public static function display_options( $attributes ) {
		$options = array();
		foreach ( self::SHOW_FIELDS as $name => $allowed ) {
			$value            = is_array( $attributes ) && isset( $attributes[ $name ] ) && is_scalar( $attributes[ $name ] ) ? strtolower( trim( (string) $attributes[ $name ] ) ) : '';
			$options[ $name ] = in_array( $value, $allowed, true ) ? $value : $allowed[0];
		}
		return $options;
	}

	/**
	 * Is the compact list switched on (shortcode attribute or widget field `compact`, #236)?
	 *
	 * @param mixed $attributes Shortcode attributes or widget instance.
	 * @return bool
	 */
	public static function is_compact( $attributes ) {
		return is_array( $attributes ) && isset( $attributes['compact'] ) && is_scalar( $attributes['compact'] )
			&& in_array( strtolower( trim( (string) $attributes['compact'] ) ), array( '1', 'true', 'yes' ), true );
	}

	/**
	 * Which of the optional fields the entries of this page show. `auto` leaves a field out if it says the same on every
	 * entry; entries without a value (an online event has no city) do not count.
	 *
	 * @param array[] $events  Events of the page.
	 * @param array   $options Display settings, see display_options().
	 * @return array `organiser`, `city`, `person` => bool
	 */
	public static function shown_fields( array $events, array $options ) {
		$options = array_merge( self::display_options( array() ), $options );
		$values  = array(
			'organiser' => array(),
			'city'      => array(),
		);
		foreach ( $events as $event ) {
			$values['organiser'][ trim( $event['organiser']['name'] ) ] = true;
			$values['city'][ trim( $event['place']['city'] ) ]          = true;
		}
		$show = array( 'person' => 'show' === $options['show_person'] );
		foreach ( $values as $field => $found ) {
			unset( $found[''] );
			$setting        = $options[ 'show_' . $field ];
			$show[ $field ] = 'auto' === $setting ? count( $found ) > 1 : 'show' === $setting;
		}
		return $show;
	}

	/**
	 * Renders a list.
	 *
	 * @param string             $kind    KIND_VERANSTALTER, KIND_TEASER, KIND_SIDEBAR or KIND_PANELS.
	 * @param Evangtermine_Query $query   Query object after all values were merged in.
	 * @param array              $context Optional: `link_args` (array, request values that links keep, e.g. the search term),
	 *                                    `visitor_input` (bool), `page` (int, current page), `base_url` (string, page of the shortcode),
	 *                                    `filters` (string[], enabled visitor filters), `filter_values` (array, their validated values),
	 *                                    `scope` (array, parameters without the visitor values, see Evangtermine_Filters::scope_params()),
	 *                                    `display` (array, see display_options()), `compact` (bool, see is_compact()).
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
				'filters'       => array(),
				'filter_values' => array(),
				'scope'         => null,
				'display'       => array(),
				'compact'       => false,
			)
		);

		// Same rule as the compatibility mode: without an organiser ID nothing is requested.
		if ( ! $query->getEtParameter( 'vid' ) ) {
			return esc_html__( 'Error: plugin "Evangelische Termine": the organizer ID is not set.', 'evangtermine' );
		}

		$params = self::build_params( $query );

		if ( self::KIND_PANELS === $kind ) {
			$result = self::panels_context( $params, (int) $context['page'], $query->getRemoteBaseUrl(), $context );
			if ( is_string( $result ) ) {
				return $result;
			}
			self::maybe_enqueue_style( $kind, $query );
			self::maybe_enqueue_popup( $result['popup_url'], $result['link_target'] );
			if ( $result['has_next'] ) {
				Evangtermine_Panelsmore::enqueue_script();
			}
			return self::template( 'panels', $result );
		}

		$opts  = array(
			'visitor_input' => (bool) $context['visitor_input'],
			// A visitor can think up any number of searches; the list of the page itself is never limited.
			'limit_cold'    => (bool) $context['visitor_input'],
		);
		$layer = new Evangtermine_Datalayer();
		$pager = self::KIND_VERANSTALTER === $kind;

		// The calendar cannot filter organizer highlights (`rhigh`): the whole scope list is requested and cut here.
		// Only the list request uses these changed values (no page, up to 3000 events: a larger scope is cut to its
		// first 3000 events before the highlights are picked). The count request always asks for one item and still
		// gives the month list of the whole scope, the form builds its own scope request for the places.
		$organizer_highlights = $pager && isset( $context['filter_values']['et_highlight'] ) && 'rhigh' === $context['filter_values']['et_highlight'];
		$per_page             = (int) $layer->normalise_params( $params )['itemsPerPage'];
		if ( $organizer_highlights ) {
			unset( $params['pageID'] );
			$params['itemsPerPage'] = (string) Evangtermine_Datalayer::MAX_ITEMS_PER_PAGE;
		}

		if ( $pager ) {
			$results = self::list_and_count( $layer, $params, $organizer_highlights ? 1 : (int) $context['page'], $per_page, $opts );
			$list    = $results['list'];
			$count   = $results['count'];
		} else {
			$list  = $layer->get_list( $params, $opts );
			$count = null;
		}

		$context['limited'] = Evangtermine_Datalayer::STATUS_RATE_LIMITED === $list['status'];
		// Temporary output: a message, or a list without its number of results and pager.
		self::not_for_page_cache( $list );
		if ( null !== $count ) {
			self::not_for_page_cache( $count );
		}
		if ( $context['limited'] ) {
			// The page keeps its status 200 (the headers are sent already) and the form its entries.
			$list['data'] = array();
		} elseif ( Evangtermine_Datalayer::STATUS_OK !== $list['status'] ) {
			return '<p class="et_message et_unavailable">' . esc_html__( 'The event calendar is currently unavailable.', 'evangtermine' ) . '</p>';
		}

		self::maybe_enqueue_style( $kind, $query, (bool) $context['compact'] );

		$context['filter_form'] = '';
		if ( $pager && ! empty( $context['filters'] ) ) {
			$context['filter_form'] = self::filter_form( $context, $params, $layer, $count );
			wp_enqueue_script( 'evangtermine-count', plugins_url( 'assets/scripts/et_count.js', ET_BASE_PATH . '/evangtermine.php' ), array(), ET_ASSET_VERSION, true );
		}

		$context['kind']        = $kind;
		$context['remote']      = $query->getRemoteBaseUrl();
		$context['link_target'] = Evangtermine_Eventpage::link_target( $params, $context['remote'] );
		$context['popup_url']   = 'page' === $context['link_target'] || ( '' === $context['link_target'] && self::KIND_VERANSTALTER === $kind ) ? '' : self::popup_base( $context['remote'] );
		self::maybe_enqueue_popup( $context['popup_url'], $context['link_target'] );
		$context['events']   = $list['data'];
		$context['per_page'] = $per_page;
		$context['total']    = ( null !== $count && Evangtermine_Datalayer::STATUS_OK === $count['status'] && isset( $count['data']['total'] ) ) ? (int) $count['data']['total'] : 0;

		if ( $organizer_highlights ) {
			$highlights        = array_values(
				array_filter(
					$list['data'],
					function ( $event ) {
						return in_array( $event['highlight'], array( 'high', 'rhigh' ), true );
					}
				)
			);
			$context['total']  = count( $highlights );
			$context['events'] = array_slice( $highlights, ( max( 1, (int) $context['page'] ) - 1 ) * $per_page, $per_page );
		}

		$context['show'] = self::shown_fields( $context['events'], $context['display'] );
		return self::template( 'list', $context );
	}

	/**
	 * The next events of the scope of the site, for the base page without an event (#296). Only public events.
	 *
	 * @param int $limit Highest number of events.
	 * @return string|null HTML, empty if there are no events, null if the calendar does not answer.
	 */
	public static function render_upcoming( $limit = 10 ) {
		$query = new Evangtermine_Query( ET_TEMPLATE_TEASER_SHORTCODE );
		$query->setEtParameters( array( 'itemsPerPage' => $limit ) );
		$result = self::upcoming_events( new Evangtermine_Datalayer(), self::build_params( $query ), $limit );
		$events = $result['events'];
		if ( $result['failed'] ) {
			// Temporary output: an incomplete list or a note.
			Evangtermine_Cachepurge::prevent_page_cache();
		}
		if ( empty( $events ) ) {
			return $result['failed'] ? null : '';
		}
		self::maybe_enqueue_style( self::KIND_TEASER, $query );
		self::maybe_enqueue_popup( '', 'page' );
		$view = new Evangtermine_View( 'et_teaser' );
		return $view->buildView(
			self::template(
				'list',
				array(
					'kind'        => self::KIND_TEASER,
					'events'      => $events,
					'show'        => self::shown_fields( $events, array() ),
					'per_page'    => $limit,
					'total'       => 0,
					'page'        => 1,
					'link_args'   => array(),
					'compact'     => false,
					'remote'      => $query->getRemoteBaseUrl(),
					'link_target' => 'page',
					'popup_url'   => '',
				)
			)
		);
	}

	/**
	 * The next events of all alternatives of the scope: each event once, in the order of their start.
	 *
	 * @param Evangtermine_Datalayer $layer  Data layer.
	 * @param array                  $params Query parameters; the scope replaces organizer, region and church district.
	 * @param int                    $limit  Highest number of events.
	 * @return array array( 'events' => normalised events, 'failed' => bool, whether a request failed ).
	 */
	public static function upcoming_events( Evangtermine_Datalayer $layer, array $params, $limit ) {
		$base   = array_diff_key( $params, array_flip( array( 'vid', 'region', 'kk' ) ) );
		$lists  = array();
		$events = array();
		$failed = false;
		foreach ( Evangtermine_Scope::from_options()->alternatives() as $alternative ) {
			$lists[] = array_merge( $base, $alternative );
		}
		foreach ( $layer->get_lists( $lists ) as $list ) {
			if ( Evangtermine_Datalayer::STATUS_OK !== $list['status'] ) {
				$failed = true;
				continue;
			}
			foreach ( $list['data'] as $event ) {
				$events[ (string) $event['id'] ] = $event;
			}
		}
		usort(
			$events,
			static function ( $a, $b ) {
				return strcmp( (string) $a['start'], (string) $b['start'] );
			}
		);
		return array(
			'events' => array_slice( $events, 0, $limit ),
			'failed' => $failed,
		);
	}

	/**
	 * List and total of one page. A visitor can put any page number into the address, so for a page above 1 the total is read
	 * first (one cached entry for all pages), and a page behind the last one is empty without a request for the list.
	 *
	 * @param Evangtermine_Datalayer $layer    Data layer.
	 * @param array                  $params   Query parameters.
	 * @param int                    $page     Page number.
	 * @param int                    $per_page Events per page.
	 * @param array                  $opts     Options of the data layer.
	 * @return array array( 'list' => result, 'count' => result ).
	 */
	private static function list_and_count( Evangtermine_Datalayer $layer, array $params, $page, $per_page, array $opts ) {
		if ( $page <= 1 ) {
			return $layer->get_list_and_count( $params, $opts );
		}
		$count = $layer->get_count( $params, $opts );
		if ( Evangtermine_Datalayer::STATUS_OK === $count['status'] && isset( $count['data']['total'] ) && ( $page - 1 ) * $per_page >= (int) $count['data']['total'] ) {
			$list         = $count;
			$list['data'] = array();
		} else {
			if ( Evangtermine_Datalayer::STATUS_OK !== $count['status'] ) {
				// Without the total every page number would cause a request, so these requests count towards the limit.
				$opts['limit_cold'] = true;
			}
			$list = $layer->get_list( $params, $opts );
		}
		return array(
			'list'  => $list,
			'count' => $count,
		);
	}

	/**
	 * Data of one page of tiles for the panels template (#206): the shortcode renders page 1 (or the page of `et_page`) with it,
	 * the REST route of "load more" renders the next ones. The count request (cached, like the one of the pager) tells whether
	 * there is a next page.
	 *
	 * @param array  $params  Query parameters (see build_params()); `pageID` is set here.
	 * @param int    $page    Page number (1 or more).
	 * @param string $remote  Base URL of the calendar host (for the click target).
	 * @param array  $context Template context of the caller (`link_args`, `base_url`).
	 * @return array|string Template context, or an HTML message if the calendar is not available.
	 */
	public static function panels_context( array $params, $page, $remote, array $context = array() ) {
		$page = max( 1, (int) $page );
		unset( $params['pageID'] );
		if ( $page > 1 ) {
			$params['pageID'] = (string) $page;
		}
		$layer    = new Evangtermine_Datalayer();
		$per_page = (int) $layer->normalise_params( $params )['itemsPerPage'];
		$results  = self::list_and_count( $layer, $params, $page, $per_page, array( 'visitor_input' => false ) );
		$list     = $results['list'];
		$count    = $results['count'];
		self::not_for_page_cache( $list );
		self::not_for_page_cache( $count );
		if ( Evangtermine_Datalayer::STATUS_OK !== $list['status'] ) {
			return '<p class="et_message et_unavailable">' . esc_html__( 'The event calendar is currently unavailable.', 'evangtermine' ) . '</p>';
		}

		$total = ( Evangtermine_Datalayer::STATUS_OK === $count['status'] && isset( $count['data']['total'] ) ) ? (int) $count['data']['total'] : 0;

		$context                = wp_parse_args(
			$context,
			array(
				'link_args' => array(),
				'base_url'  => '',
			)
		);
		$context['kind']        = self::KIND_PANELS;
		$context['remote']      = $remote;
		$context['link_target'] = Evangtermine_Eventpage::link_target( $params, $remote );
		$context['popup_url']   = 'page' === $context['link_target'] ? '' : self::popup_base( $remote );
		$context['events']      = $list['data'];
		$context['per_page']    = $per_page;
		$context['total']       = $total;
		$context['complete']    = Evangtermine_Datalayer::STATUS_OK === $count['status'];
		$context['page']        = $page;
		$context['has_next']    = $per_page > 0 && $total > $page * $per_page;
		$context['more']        = $context['has_next'] ? Evangtermine_Panelsmore::more_args( $params, $page + 1 ) : array();
		return $context;
	}

	/**
	 * The visitor filter form (GET form, works without JavaScript).
	 *
	 * @param array                  $context Template context.
	 * @param array                  $params  Query parameters of the list (shortcode values and validated visitor values).
	 * @param Evangtermine_Datalayer $layer  Data layer.
	 * @param array|null             $count   Result of the count request (months), or null.
	 * @return string HTML
	 */
	private static function filter_form( array $context, array $params, Evangtermine_Datalayer $layer, $count ) {
		$fields = self::filter_fields( $context['filters'], $context['filter_values'], $params, $layer, $count, $context['scope'] );
		if ( empty( $fields ) ) {
			return '';
		}
		$base   = self::base_url( $context );
		$hidden = array();
		$query  = wp_parse_url( $base, PHP_URL_QUERY );
		if ( is_string( $query ) && '' !== $query ) {
			parse_str( $query, $hidden );
			$hidden = array_filter( $hidden, 'is_scalar' );
		}
		return self::template(
			'filter-form',
			array_merge(
				$context,
				array(
					'fields'    => $fields,
					'action'    => strtok( $base, '?' ) . '#' . Evangtermine_Query::ANCHOR,
					'hidden'    => $hidden,
					'reset_url' => $base . '#' . Evangtermine_Query::ANCHOR,
					'active'    => ! empty( $context['filter_values'] ),
				)
			)
		);
	}

	/**
	 * Fields of the filter form: type, label, options and the current value. Options come from the calendar's lookup
	 * lists (cached for a day) and are only fetched for the filters that are enabled.
	 *
	 * A field without a choice is left out (#234): category, target group and place with less than two values in the scope,
	 * highlights without a highlight, organiser with less than two organisers. A filter in use always keeps its field.
	 *
	 * @param string[]               $enabled Enabled filters.
	 * @param array                  $values  Validated visitor values (URL name => value).
	 * @param array                  $params  Query parameters of the list.
	 * @param Evangtermine_Datalayer $layer   Data layer.
	 * @param array|null             $count   Result of the count request.
	 * @param array|null             $scope   Parameters of the scope, null: derived from $params.
	 * @return array[]
	 */
	public static function filter_fields( array $enabled, array $values, array $params, Evangtermine_Datalayer $layer, $count, $scope = null ) {
		if ( ! is_array( $scope ) ) {
			$scope = Evangtermine_Filters::scope_params( $params, $enabled );
		}
		$enabled = self::useful_filters( $enabled, $values, $scope, $layer );
		$val     = static function ( $name ) use ( $values ) {
			return isset( $values[ $name ] ) ? $values[ $name ] : '';
		};
		$fields  = array();
		foreach ( $enabled as $name ) {
			switch ( $name ) {
				case 'month':
					$options = array( '' => __( 'All dates', 'evangtermine' ) );
					if ( is_array( $count ) && Evangtermine_Datalayer::STATUS_OK === $count['status'] && ! empty( $count['data']['months'] ) ) {
						foreach ( $count['data']['months'] as $key => $label ) {
							if ( Evangtermine_Filters::valid_month( (string) $key ) ) {
								$options[ ltrim( (string) $key, '0' ) ] = (string) $label;
							}
						}
					}
					$current = ltrim( (string) $val( 'et_month' ), '0' );
					if ( '' !== $current && ! isset( $options[ $current ] ) ) {
						$options[ $current ] = $current;
					}
					$fields[] = self::select_field( 'et_month', __( 'Month', 'evangtermine' ), $options, $current );
					break;
				case 'q':
					$fields[] = array(
						'type'  => 'search',
						'name'  => 'et_q',
						'label' => __( 'Search', 'evangtermine' ),
						'value' => (string) $val( 'et_q' ),
					);
					break;
				case 'eventtype':
					$fields[] = self::lookup_field( $layer, 'eventtypes', null, 'et_type', __( 'Category', 'evangtermine' ), __( 'All categories', 'evangtermine' ), (string) $val( 'et_type' ) );
					break;
				case 'people':
					$fields[] = self::lookup_field( $layer, 'people', null, 'et_people', __( 'Target group', 'evangtermine' ), __( 'All target groups', 'evangtermine' ), (string) $val( 'et_people' ) );
					break;
				case 'highlight':
					$fields[] = self::select_field(
						'et_highlight',
						__( 'Highlights', 'evangtermine' ),
						array(
							''      => __( 'All events', 'evangtermine' ),
							'high'  => __( 'Regional highlights', 'evangtermine' ),
							'rhigh' => __( 'Organizer highlights (including regional)', 'evangtermine' ),
						),
						(string) $val( 'et_highlight' )
					);
					break;
				case 'place':
					$fields[] = self::select_field( 'et_place', __( 'Place', 'evangtermine' ), self::place_options( $layer, $scope ), (string) $val( 'et_place' ) );
					break;
				case 'organiser':
					$organisers = self::organisers( $layer, $scope );
					$current    = (string) $val( 'et_organiser' );
					if ( '' !== $current && ! isset( $organisers[ $current ] ) ) {
						$organisers[ $current ] = $current;
					}
					if ( count( $organisers ) > 1 || '' !== $current ) {
						$fields[] = self::select_field( 'et_organiser', __( 'Organizer', 'evangtermine' ), array( '' => __( 'All organizers', 'evangtermine' ) ) + $organisers, $current );
					}
					break;
				case 'bf':
					$fields[] = array(
						'type'    => 'checkboxes',
						'name'    => 'et_bf',
						'label'   => __( 'Accessibility', 'evangtermine' ),
						'options' => Evangtermine_Filters::bf_options(),
						'value'   => is_array( $val( 'et_bf' ) ) ? $val( 'et_bf' ) : array(),
					);
					break;
				case 'lang':
					$fields[] = self::select_field( 'et_lang', __( 'Language', 'evangtermine' ), array( '' => __( 'All languages', 'evangtermine' ) ) + Evangtermine_Filters::language_options(), (string) $val( 'et_lang' ) );
					break;
				case 'zip':
					$fields[] = array(
						'type'  => 'zip',
						'name'  => 'et_zip',
						'label' => __( 'ZIP code', 'evangtermine' ),
						'value' => (string) $val( 'et_zip' ),
					);
					break;
				case 'daterange':
					$fields[] = array(
						'type'  => 'date',
						'name'  => 'et_start',
						'label' => __( 'From', 'evangtermine' ),
						'value' => (string) $val( 'et_start' ),
					);
					$fields[] = array(
						'type'  => 'date',
						'name'  => 'et_end',
						'label' => __( 'To', 'evangtermine' ),
						'value' => (string) $val( 'et_end' ),
					);
					break;
				case 'today':
					$fields[] = self::checkbox_field( 'et_today', __( 'Today only', 'evangtermine' ), '' !== $val( 'et_today' ) );
					break;
				case 'past':
					$fields[] = self::select_field(
						'et_past',
						__( 'Time', 'evangtermine' ),
						array(
							''  => __( 'Upcoming events', 'evangtermine' ),
							'2' => __( 'Upcoming and past events', 'evangtermine' ),
							'3' => __( 'Past events only', 'evangtermine' ),
						),
						(string) $val( 'et_past' )
					);
					break;
				case 'education':
					$labels = array(
						'prof'  => array( __( 'Profession', 'evangtermine' ), __( 'All professions', 'evangtermine' ) ),
						'topic' => array( __( 'Topic', 'evangtermine' ), __( 'All topics', 'evangtermine' ) ),
						'ctype' => array( __( 'Form', 'evangtermine' ), __( 'All forms', 'evangtermine' ) ),
					);
					foreach ( $labels as $key => $text ) {
						$fields[] = self::select_field( 'et_' . $key, $text[0], array( '' => $text[1] ) + Evangtermine_Filters::education_options( $key ), (string) $val( 'et_' . $key ) );
					}
					break;
				case 'channel':
					// The channels belong to one organiser; with several organisers there is no list.
					if ( isset( $scope['vid'] ) && preg_match( '/^[0-9]+$/', $scope['vid'] ) ) {
						$fields[] = self::lookup_field( $layer, 'channels', $scope['vid'], 'et_channel', __( 'Channel', 'evangtermine' ), __( 'All channels', 'evangtermine' ), (string) $val( 'et_channel' ) );
					}
					break;
			}
		}
		return array_values( array_filter( $fields ) );
	}

	/**
	 * Field of type select.
	 *
	 * @param string $name    Name in the URL.
	 * @param string $label   Label.
	 * @param array  $options value => label; the first entry is "all".
	 * @param string $value   Current value.
	 * @return array
	 */
	private static function select_field( $name, $label, array $options, $value ) {
		return array(
			'type'    => 'select',
			'name'    => $name,
			'label'   => $label,
			'options' => $options,
			'value'   => $value,
		);
	}

	/**
	 * Field of type checkbox.
	 *
	 * @param string $name    Name in the URL.
	 * @param string $label   Label.
	 * @param bool   $checked Is it on?
	 * @return array
	 */
	private static function checkbox_field( $name, $label, $checked ) {
		return array(
			'type'    => 'checkbox',
			'name'    => $name,
			'label'   => $label,
			'checked' => $checked,
		);
	}

	/**
	 * Select field with the options of a lookup list; empty (no field) if the list is not available.
	 *
	 * @param Evangtermine_Datalayer $layer     Data layer.
	 * @param string                 $lookup    Lookup name.
	 * @param string|null            $vid       Organiser ID (channels).
	 * @param string                 $name      Name in the URL.
	 * @param string                 $label     Label.
	 * @param string                 $all_label Text of the first option.
	 * @param string                 $value     Current value.
	 * @return array
	 */
	private static function lookup_field( Evangtermine_Datalayer $layer, $lookup, $vid, $name, $label, $all_label, $value ) {
		$result = $layer->get_lookup( $lookup, $vid );
		// Not the channels: for organisers without channels the calendar always answers with an error.
		if ( 'channels' !== $lookup ) {
			self::not_for_page_cache( $result );
		}
		if ( Evangtermine_Datalayer::STATUS_OK !== $result['status'] || empty( $result['data'] ) ) {
			return array();
		}
		$options = array( '' => $all_label );
		foreach ( $result['data'] as $entry ) {
			if ( preg_match( '/^[0-9]+$/', $entry['id'] ) && '0' !== $entry['id'] ) {
				$options[ $entry['id'] ] = $entry['name'];
			}
		}
		return self::select_field( $name, $label, $options, $value );
	}

	/**
	 * Keeps the page out of the page caches if data is missing, because the calendar does not answer or too many requests
	 * were sent (#336). Otherwise visitors see the message or the incomplete list long after the calendar works again.
	 *
	 * @param array $result Result of the data layer. A stale copy counts as complete.
	 * @return void
	 */
	private static function not_for_page_cache( array $result ) {
		if ( Evangtermine_Datalayer::STATUS_OK !== $result['status'] ) {
			Evangtermine_Cachepurge::prevent_page_cache();
		}
	}

	/**
	 * Events of the scope, if there are not more than MAX_SCOPE_EVENTS. Both requests are cached; without a visitor
	 * filter the count is the one of the pager.
	 *
	 * @param Evangtermine_Datalayer $layer Data layer.
	 * @param array                  $scope Parameters of the scope.
	 * @return array[]|null Null if the scope is larger or the calendar does not answer.
	 */
	private static function scope_events( Evangtermine_Datalayer $layer, array $scope ) {
		$count = $layer->get_count( $scope );
		self::not_for_page_cache( $count );
		if ( Evangtermine_Datalayer::STATUS_OK !== $count['status'] || ! isset( $count['data']['total'] ) || (int) $count['data']['total'] > self::MAX_SCOPE_EVENTS ) {
			return null;
		}
		$list = $layer->get_list( $scope );
		self::not_for_page_cache( $list );
		return Evangtermine_Datalayer::STATUS_OK === $list['status'] ? $list['data'] : null;
	}

	/**
	 * Leaves out the filters that offer no choice in the scope (#234), see filter_fields().
	 *
	 * @param string[]               $enabled Enabled filters.
	 * @param array                  $values  Validated visitor values.
	 * @param array                  $scope   Parameters of the scope.
	 * @param Evangtermine_Datalayer $layer   Data layer.
	 * @return string[]
	 */
	private static function useful_filters( array $enabled, array $values, array $scope, Evangtermine_Datalayer $layer ) {
		$checked = array_intersect( $enabled, array( 'eventtype', 'people', 'highlight', 'place' ) );
		// The scope holds the upcoming events; with other dates in use it says nothing about the list.
		if ( empty( $checked ) || array_intersect_key( $values, array_flip( array( 'et_past', 'et_start', 'et_end' ) ) ) ) {
			return $enabled;
		}
		$events = self::scope_events( $layer, $scope );
		if ( null === $events ) {
			return $enabled;
		}
		$found = array_fill_keys( $checked, array() );
		foreach ( $events as $event ) {
			$found['eventtype'][ $event['type'] ] = true;
			// "Alle" and "Alle Zielgruppen" are the same choice.
			$people                     = 0 === strpos( $event['people'], 'Alle' ) ? 'Alle' : $event['people'];
			$place                      = '' === $event['place']['name'] ? '' : $event['place']['id'];
			$found['people'][ $people ] = true;
			$found['place'][ $place ]   = true;
			if ( in_array( $event['highlight'], array( 'high', 'rhigh' ), true ) ) {
				$found['highlight'] = array(
					'low'  => true,
					'high' => true,
				);
			}
		}
		$useful = array();
		foreach ( $enabled as $name ) {
			if ( in_array( $name, $checked, true ) && ! isset( $values[ Evangtermine_Filters::FIELDS[ $name ][0] ] ) ) {
				unset( $found[ $name ][''] );
				if ( count( $found[ $name ] ) < 2 ) {
					continue;
				}
			}
			$useful[] = $name;
		}
		return $useful;
	}

	/**
	 * Organisers a visitor can choose from: those of the events in the scope. With a list of IDs in the shortcode only
	 * these (an event can come from another organiser); in a large scope those of the next MAX_SCOPE_EVENTS events. With
	 * `vid=all` only if the scope is small enough to be loaded.
	 *
	 * @param Evangtermine_Datalayer $layer Data layer.
	 * @param array                  $scope Parameters of the scope.
	 * @return array ID => name; empty for a single organiser.
	 */
	public static function organisers( Evangtermine_Datalayer $layer, array $scope ) {
		$ids = Evangtermine_Filters::organiser_ids( $scope );
		if ( empty( $ids ) && ( ! isset( $scope['vid'] ) || 'all' !== $scope['vid'] ) ) {
			return array();
		}
		$events = self::scope_events( $layer, $scope );
		if ( null === $events && ! empty( $ids ) ) {
			// Large scope: the next events are enough for the names and the request stays small.
			$scope['itemsPerPage'] = (string) self::MAX_SCOPE_EVENTS;
			$list                  = $layer->get_list( $scope );
			self::not_for_page_cache( $list );
			$events = Evangtermine_Datalayer::STATUS_OK === $list['status'] ? $list['data'] : null;
		}
		$organisers = array();
		foreach ( (array) $events as $event ) {
			$id = $event['organiser']['id'];
			if ( preg_match( '/^[0-9]+$/', $id ) && '' !== $event['organiser']['name'] && ( empty( $ids ) || in_array( $id, $ids, true ) ) ) {
				$organisers[ $id ] = $event['organiser']['name'];
			}
		}
		asort( $organisers, SORT_NATURAL | SORT_FLAG_CASE );
		return $organisers;
	}

	/**
	 * Places of the scope as options: derived from the (cached) list of the scope without visitor filters, fetched only
	 * when the place filter is enabled.
	 *
	 * @param Evangtermine_Datalayer $layer Data layer.
	 * @param array                  $scope Parameters of the scope.
	 * @return array value => label
	 */
	private static function place_options( Evangtermine_Datalayer $layer, array $scope ) {
		$list = $layer->get_list( $scope );
		self::not_for_page_cache( $list );
		$options = array( '' => __( 'All places', 'evangtermine' ) );
		if ( Evangtermine_Datalayer::STATUS_OK !== $list['status'] ) {
			return $options;
		}
		$places = array();
		foreach ( $list['data'] as $event ) {
			$id = $event['place']['id'];
			if ( preg_match( '/^[0-9]+$/', $id ) && '' !== $event['place']['name'] && ! isset( $places[ $id ] ) ) {
				$places[ $id ] = $event['place']['name'] . ( '' !== $event['place']['city'] ? ', ' . $event['place']['city'] : '' );
			}
		}
		asort( $places, SORT_NATURAL | SORT_FLAG_CASE );
		return $options + $places;
	}

	/**
	 * Loads the bundled stylesheet of the 3.x layout, as the remote HTML did, unless the site has its own stylesheet
	 * (option `css`). The sidebar output is unstyled, as in 3.x (`css=nocss`). The mobile-first stylesheet of the JSON mode
	 * (et_json.css, #122) is loaded after it and in the same cases.
	 *
	 * @param string             $kind  List kind.
	 * @param Evangtermine_Query $query Query object.
	 * @param bool               $compact Compact list (see is_compact()).
	 * @return void
	 */
	private static function maybe_enqueue_style( $kind, Evangtermine_Query $query, $compact = false ) {
		// The panels need their own layout (grid of tiles) whatever the option says: it replaces the Bootstrap grid of the remote module (#120).
		if ( self::KIND_PANELS === $kind ) {
			wp_enqueue_style( 'evangtermine-panels', plugins_url( 'assets/styles/et_panels.css', ET_BASE_PATH . '/evangtermine.php' ), array(), ET_ASSET_VERSION );
			return;
		}
		if ( '' !== (string) get_option( 'css' ) ) {
			return;
		}
		// The widget has no list stylesheet (as in 3.x), the compact list needs its own.
		if ( $compact && ( self::KIND_TEASER !== $kind || 'nocss' !== $query->getEtParameter( 'css' ) ) ) {
			wp_enqueue_style( 'evangtermine-compact', plugins_url( 'assets/styles/et_compact.css', ET_BASE_PATH . '/evangtermine.php' ), array(), ET_ASSET_VERSION );
		}
		if ( self::KIND_VERANSTALTER !== $kind && 'nocss' === $query->getEtParameter( 'css' ) ) {
			return;
		}
		// Enqueued while the shortcode runs: WordPress prints it in the footer, as it does for every late enqueue.
		wp_enqueue_style( 'evangtermine-lists', plugins_url( 'assets/styles/publicintegration.css', ET_BASE_PATH . '/evangtermine.php' ), array(), ET_ASSET_VERSION );
		self::enqueue_json_style( array( 'evangtermine-lists' ) );
	}

	/**
	 * Loads the mobile-first stylesheet of the JSON mode (#122). Lists load it after the 3.x stylesheet.
	 *
	 * @param string[] $deps Handles that must load first.
	 * @return void
	 */
	public static function enqueue_json_style( array $deps = array() ) {
		wp_enqueue_style( 'evangtermine-json', plugins_url( 'assets/styles/et_json.css', ET_BASE_PATH . '/evangtermine.php' ), $deps, ET_ASSET_VERSION );
	}

	/**
	 * Loads the stylesheet of the event detail (event page and popup), whatever stylesheet the lists use.
	 *
	 * @return void
	 */
	public static function enqueue_event_style() {
		wp_enqueue_style( 'evangtermine-event', plugins_url( 'assets/styles/et_event.css', ET_BASE_PATH . '/evangtermine.php' ), array(), ET_ASSET_VERSION );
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
	 * With active event pages (4.0.0): the event page for lists inside the scope, the remote page otherwise.
	 *
	 * Teaser, widget and panels also carry `popup`: the detail view on the own site (route of the mini calendar, signed ID)
	 * that the script assets/scripts/et_popup.js shows in a dialog on a plain left click. The link itself stays the remote
	 * page in a new window, for right click, modifier keys and visitors without JavaScript.
	 *
	 * @param array $event   Normalised event.
	 * @param array $context Template context (`kind`, `remote`, `link_args`, `base_url`, optional `popup_url` and `link_target`,
	 *                       see Evangtermine_Eventpage::link_target()).
	 * @return array array( 'url' => string, 'new_window' => bool, 'popup' => string, 'event' => string ), `event`: value of
	 *               `data-et-event`, see Evangtermine_Eventpopup.
	 */
	public static function event_url( array $event, array $context ) {
		$target = isset( $context['link_target'] ) ? $context['link_target'] : '';
		if ( 'page' === $target ) {
			$url = Evangtermine_Eventpage::url_for( $event );
			if ( '' !== $url ) {
				return array(
					'url'        => $url,
					'new_window' => false,
					'popup'      => '',
					'event'      => Evangtermine_Eventpopup::attribute( $event ),
				);
			}
		}
		if ( '' === $target && self::KIND_VERANSTALTER === $context['kind'] ) {
			$args = $context['link_args'];
			if ( isset( $context['page'] ) && $context['page'] > 1 ) {
				$args['et_page'] = $context['page'];
			}
			$args['etID'] = $event['id'];
			return array(
				'url'        => Evangtermine_Query::add_args( self::base_url( $context ), $args, Evangtermine_Query::ANCHOR ),
				'new_window' => false,
				'popup'      => '',
				'event'      => '',
			);
		}
		$url   = '' === $context['remote'] ? '' : $context['remote'] . '/veranstaltung_im_detail' . $event['id'] . '.html';
		$popup = '';
		if ( '' !== $url && ! empty( $context['popup_url'] ) ) {
			$popup = add_query_arg(
				array(
					'ID'  => $event['id'],
					'sig' => Evangtermine_MinicalProxy::signEventId( $event['id'] ),
				),
				$context['popup_url']
			);
		}
		return array(
			'url'        => $url,
			'new_window' => true,
			'popup'      => $popup,
			'event'      => '',
		);
	}

	/**
	 * Address of the detail route for the popup.
	 *
	 * The route fetches from the host of the settings; a list from another host (shortcode attribute) gets no popup.
	 *
	 * @param string $remote Base URL of the calendar host of the list.
	 * @return string Empty if there is no popup.
	 */
	private static function popup_base( $remote ) {
		$settings = new Evangtermine_Query();
		if ( '' === $remote || $settings->getRemoteBaseUrl() !== $remote || Evangtermine_Eventpopup::NEVER === Evangtermine_Eventpopup::mode() ) {
			return '';
		}
		$urls = Evangtermine_MinicalProxy::getUrls();
		return $urls['detailUrl'];
	}

	/**
	 * Script and stylesheet of the popup, once per page. Only the shortcodes (also `et_minical`) and the widget call this, not the REST route of
	 * "load more" (its tiles land on a page that has them already).
	 *
	 * @param string $popup_url   Address of the detail route (empty: no popup with the remote detail view on this list).
	 * @param string $link_target Target of the links, see Evangtermine_Eventpage::link_target().
	 * @return void
	 */
	public static function maybe_enqueue_popup( $popup_url, $link_target = '' ) {
		if ( '' === $popup_url && ( 'page' !== $link_target || Evangtermine_Eventpopup::NEVER === Evangtermine_Eventpopup::mode() ) ) {
			return;
		}
		self::enqueue_popup_script();
	}

	/**
	 * Script, stylesheet and texts of the popup and the print button, and the script of the map in the event (#128).
	 *
	 * @return void
	 */
	public static function enqueue_popup_script() {
		$base = plugins_url( 'assets/', ET_BASE_PATH . '/evangtermine.php' );
		wp_enqueue_style( 'evangtermine-popup', $base . 'styles/et_popup.css', array(), ET_ASSET_VERSION );
		if ( Evangtermine_Eventpage::is_enabled() ) {
			self::enqueue_event_style();
			Evangtermine_Map::enqueue();
		}
		if ( ! wp_script_is( 'evangtermine-popup', 'enqueued' ) ) {
			$proxy = Evangtermine_MinicalProxy::getUrls();
			wp_enqueue_script( 'evangtermine-popup', $base . 'scripts/et_popup.js', array(), ET_ASSET_VERSION, true );
			wp_localize_script(
				'evangtermine-popup',
				'etPopupL10n',
				array(
					'close'      => __( 'Close', 'evangtermine' ),
					'newWindow'  => __( 'Open in a new window', 'evangtermine' ),
					'copy'       => __( 'Copy link', 'evangtermine' ),
					'copied'     => __( 'Link copied', 'evangtermine' ),
					'copyFailed' => __( 'The link could not be copied.', 'evangtermine' ),
					'ownPage'    => __( 'Open as its own page', 'evangtermine' ),
					'loading'    => __( 'Loading …', 'evangtermine' ),
					'loaded'     => __( 'The event has been loaded.', 'evangtermine' ),
					'failed'     => __( 'The event could not be loaded.', 'evangtermine' ),
					// The script builds the addresses it loads from these routes, never from the markup.
					'detailUrl'  => $proxy['detailUrl'],
					'eventUrl'   => Evangtermine_Eventpage::is_enabled() ? Evangtermine_Eventpopup::route_url() : '',
					'wideOnly'   => Evangtermine_Eventpopup::AUTO === Evangtermine_Eventpopup::mode() ? '1' : '',
					'matomo'     => Evangtermine_Eventpopup::counts_in_matomo() ? '1' : '',
				)
			);
		}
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
			$args['et_page'] = $page;
		}
		// Only et_veranstalter has the anchor (#254): the page opens at the calendar.
		$anchor = isset( $context['kind'] ) && self::KIND_VERANSTALTER === $context['kind'] ? Evangtermine_Query::ANCHOR : '';
		return Evangtermine_Query::add_args( self::base_url( $context ), $args, $anchor );
	}

	/**
	 * Whether an event is a highlight, of the region (`high`) or of the organiser (`rhigh`).
	 *
	 * @param array $event Normalised event.
	 * @return bool
	 */
	public static function is_highlight( array $event ) {
		return isset( $event['highlight'] ) && in_array( $event['highlight'], array( 'high', 'rhigh' ), true );
	}

	/**
	 * Escaped text for the output in which a time stays on one line, for example "18-20:30 Uhr". The style is inline, because
	 * the widget and lists with own CSS load no stylesheet of the plugin. The dates of the calendar are always German.
	 *
	 * @param string $text Text with times, for example "Di, 1.12. 18-20:30 Uhr".
	 * @return string Escaped HTML.
	 */
	public static function time_html( $text ) {
		$clock = '\d{1,2}(?:[:.]\d{2})?';
		return (string) preg_replace( '/(?<![\d:.])(' . $clock . '(?: ?- ?' . $clock . ')?) Uhr\b/', "<span class=\"et_time\" style=\"white-space:nowrap\">\$1\xC2\xA0Uhr</span>", esc_html( (string) $text ) );
	}

	/**
	 * Date and time of an event for the list, in the notation of the calendar.
	 *
	 * A single-day event gives day and time separately (`et_tag`, `et_uhrzeit`), anything else (several days,
	 * "jeweils") the short text that the calendar delivers (`DATUM2`, "Di, 1.12. - Do, 24.12. 24 Uhr"), so that it
	 * reads like the other entries; the long text (`DATUM`) only if the short one is missing (entries cached before 3.7.1).
	 * The end time comes from `END_UHRZEIT`: the calendar fills `END_RFC` with start + 1 hour when an event has no end time.
	 *
	 * @param array $event Normalised event.
	 * @return array array( 'day' => string, 'time' => string, 'text' => string ); `text` is set instead of day/time for the free-text case.
	 */
	public static function date_parts( array $event ) {
		$fallback = array(
			'day'  => '',
			'time' => '',
			'text' => isset( $event['date_text_short'] ) && '' !== $event['date_text_short'] ? $event['date_text_short'] : $event['date_text'],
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
		if ( isset( $event['end_time'] ) ) {
			// "22.00" or empty (no end time); entries cached before 3.7.1 have no `end_time` and keep the time of END_RFC.
			$end_time = preg_match( '/^(\d{1,2})[.:](\d{2})$/', $event['end_time'], $clock ) ? sprintf( '%02d:%s', $clock[1], $clock[2] ) : '';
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
