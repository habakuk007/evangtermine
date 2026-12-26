<?php
/**
 * Visitor filters of et_veranstalter in the JSON mode (issue #117).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Definition, validation and request handling of the visitor filters.
 *
 * Security model (D13, docs/specs/4.0-event-pages.md section 10):
 * - The scope (`vid`, `region`, `kk`, `own`, `dest`, `auswahl`) and the pre-filters never come from the request.
 *   The filter `organiser` can only narrow `vid` to one organiser of the scope (organiser_in_scope()).
 * - Only the filters that the shortcode enables (attribute `filters`) are read, only from `$_GET`, only under their
 *   `et_` name, and every value is validated against a strict format or a fixed list. An invalid value is dropped,
 *   never repaired and never passed on.
 * - What reaches the calendar host is built here from the validated values (`remote_params()`); the request is never
 *   copied. The values are escaped again where they are printed (the templates).
 */
class Evangtermine_Filters {

	/**
	 * Filters in the order of the default form; `default` says whether the filter is on when the shortcode has no `filters` attribute.
	 *
	 * @var array
	 */
	const FILTERS = array(
		'month'     => array( 'default' => true ),
		'q'         => array( 'default' => true ),
		'eventtype' => array( 'default' => true ),
		'people'    => array( 'default' => true ),
		'highlight' => array( 'default' => true ),
		'organiser' => array( 'default' => true ),
		'place'     => array( 'default' => false ),
		'bf'        => array( 'default' => false ),
		'lang'      => array( 'default' => false ),
		'zip'       => array( 'default' => false ),
		'daterange' => array( 'default' => false ),
		'today'     => array( 'default' => false ),
		'past'      => array( 'default' => false ),
		'education' => array( 'default' => false ),
		'channel'   => array( 'default' => false ),
	);

	/**
	 * Name in the URL of each value (the fields of one filter can be more than one) and the remote parameters it
	 * produces. Only these names are ever read from the request.
	 *
	 * @var array
	 */
	const FIELDS = array(
		'month'     => array( 'et_month' ),
		'q'         => array( 'et_q' ),
		'eventtype' => array( 'et_type' ),
		'people'    => array( 'et_people' ),
		'highlight' => array( 'et_highlight' ),
		'organiser' => array( 'et_organiser' ),
		'place'     => array( 'et_place' ),
		'bf'        => array( 'et_bf' ),
		'lang'      => array( 'et_lang' ),
		'zip'       => array( 'et_zip' ),
		'daterange' => array( 'et_start', 'et_end' ),
		'today'     => array( 'et_today' ),
		'past'      => array( 'et_past' ),
		'education' => array( 'et_prof', 'et_topic', 'et_ctype' ),
		'channel'   => array( 'et_channel' ),
	);

	/**
	 * Other names of a filter in the attribute `filters` (the name in the URL is `et_type`).
	 *
	 * @var array
	 */
	const ALIASES = array( 'type' => 'eventtype' );

	/**
	 * Remote parameters that each filter sets (they replace the shortcode's value while the visitor filter is in use).
	 * `organiser` is missing on purpose: `vid` belongs to the scope, see organiser_in_scope().
	 *
	 * @var array
	 */
	const REMOTE_KEYS = array(
		'month'     => array( 'd', 'month' ),
		'q'         => array( 'q' ),
		'eventtype' => array( 'eventtype' ),
		'people'    => array( 'people' ),
		'highlight' => array( 'highlight' ),
		'place'     => array( 'place' ),
		'bf'        => array( 'bf' ),
		'lang'      => array( 'lang' ),
		'zip'       => array( 'zip' ),
		'daterange' => array( 'start', 'end' ),
		'today'     => array( 'today' ),
		'past'      => array( 'past' ),
		'education' => array( 'prof', 'topic', 'ctype' ),
		'channel'   => array( 'cha' ),
	);

	/**
	 * Parameters of 3.x that get a 301 to the new name (`false`: dropped, the scope is not a visitor matter).
	 *
	 * @var array
	 */
	const LEGACY = array(
		'date'         => 'et_month',
		'eventtype'    => 'et_type',
		'people'       => 'et_people',
		'highlight'    => 'et_highlight',
		'q'            => 'et_q',
		'pageID'       => 'et_page',
		'itemsPerPage' => false,
		'vid'          => false,
		'region'       => false,
		'aid'          => false,
		'kk'           => false,
		'own'          => false,
		'dest'         => false,
		'reset'        => false,
	);

	/**
	 * Languages of the language filter (codes of the calendar).
	 *
	 * @var string[]
	 */
	const LANGUAGES = array( 'deu', 'eng', 'fra', 'ita', 'spa', 'pol', 'zxx' );

	/**
	 * Longest search term in characters.
	 *
	 * @var int
	 */
	const MAX_SEARCH_LENGTH = 100;

	/**
	 * Shortcode attributes that preset a filter. A filter of the default set is not offered if the shortcode presets it
	 * (the author fixed that value; a visitor must not widen it). With an explicit `filters` attribute the author decides.
	 *
	 * @var array
	 */
	const PRESET_KEYS = array(
		'month'     => array( 'd', 'month', 'date', 'year' ),
		'q'         => array( 'q' ),
		'eventtype' => array( 'eventtype' ),
		'people'    => array( 'people' ),
		'highlight' => array( 'highlight' ),
	);

	/**
	 * Names of the filters that the shortcode enables, in the order of the attribute (without it: the default order).
	 *
	 * @param mixed $attribute Value of the attribute `filters` (comma list), or null if the attribute is missing:
	 *                         then the default set is on. An empty value or `none` switches the form off.
	 * @param array $presets   Shortcode attributes; a default filter that they preset is left out (see PRESET_KEYS).
	 * @return string[]
	 */
	public static function enabled( $attribute, array $presets = array() ) {
		if ( null === $attribute || ! is_scalar( $attribute ) ) {
			$wanted = array();
			foreach ( array_keys( array_filter( wp_list_pluck( self::FILTERS, 'default' ) ) ) as $name ) {
				$preset = false;
				foreach ( isset( self::PRESET_KEYS[ $name ] ) ? self::PRESET_KEYS[ $name ] : array() as $key ) {
					if ( isset( $presets[ $key ] ) && is_scalar( $presets[ $key ] ) && '' !== trim( (string) $presets[ $key ] ) ) {
						$preset = true;
					}
				}
				if ( ! $preset ) {
					$wanted[] = $name;
				}
			}
		} else {
			$wanted = array_map( 'trim', explode( ',', strtolower( (string) $attribute ) ) );
		}
		$enabled = array();
		foreach ( $wanted as $name ) {
			$name = isset( self::ALIASES[ $name ] ) ? self::ALIASES[ $name ] : $name;
			if ( isset( self::FILTERS[ $name ] ) && ! in_array( $name, $enabled, true ) ) {
				$enabled[] = $name;
			}
		}
		return $enabled;
	}

	/**
	 * The parameters of the shortcode without what the enabled filters can replace: the scope from which the options of
	 * the filter form are derived (#234). The dates of the shortcode (`past`, `start`, `end`, `today`) stay, else the options
	 * would come from other events than the list. Neutral defaults (`people=0`, `place=all`) stay as well: without a visitor
	 * filter this is then the count request of the pager, from the cache.
	 *
	 * @param array    $params  Query parameters of the shortcode, before the visitor values are merged in.
	 * @param string[] $enabled Enabled filters.
	 * @return array
	 */
	public static function scope_params( array $params, array $enabled ) {
		foreach ( $enabled as $name ) {
			if ( ! isset( self::REMOTE_KEYS[ $name ] ) || in_array( $name, array( 'past', 'daterange', 'today' ), true ) ) {
				continue;
			}
			foreach ( self::REMOTE_KEYS[ $name ] as $key ) {
				if ( 'month' === $name || ! isset( $params[ $key ] ) || ! in_array( (string) $params[ $key ], array( '0', 'all' ), true ) ) {
					unset( $params[ $key ] );
				}
			}
		}
		unset( $params['pageID'] );
		$params['itemsPerPage'] = (string) Evangtermine_Datalayer::MAX_ITEMS_PER_PAGE;
		return $params;
	}

	/**
	 * Organiser IDs of the scope if the shortcode names several.
	 *
	 * @param array $scope Parameters of the scope.
	 * @return string[] Empty for a single organiser and for `all`.
	 */
	public static function organiser_ids( array $scope ) {
		$ids = isset( $scope['vid'] ) ? array_map( 'trim', explode( ',', (string) $scope['vid'] ) ) : array();
		$ids = array_values( array_unique( preg_grep( '/^[0-9]+$/', $ids ) ) );
		return count( $ids ) > 1 ? $ids : array();
	}

	/**
	 * May a visitor narrow the list to this organiser? The remote parameter is `vid`, the scope itself, so the ID has to be
	 * one of the shortcode's own list, or with `vid=all` the organiser of an event of the scope (region and all other
	 * parameters stay as they are). Everything else is refused: a visitor never widens the scope (D13).
	 *
	 * @param string $id    Organiser ID (validated format).
	 * @param array  $scope Parameters of the scope.
	 * @param array  $names Organisers of the events in the scope (ID => name), see Evangtermine_Listview::organisers().
	 * @return bool
	 */
	public static function organiser_in_scope( $id, array $scope, array $names ) {
		$ids = self::organiser_ids( $scope );
		if ( ! empty( $ids ) ) {
			return in_array( (string) $id, $ids, true );
		}
		return isset( $scope['vid'] ) && 'all' === $scope['vid'] && isset( $names[ $id ] );
	}

	/**
	 * Names of all URL parameters of the filters and the page number.
	 *
	 * @return string[]
	 */
	public static function url_parameters() {
		$names = array( 'et_page' );
		foreach ( self::FIELDS as $fields ) {
			$names = array_merge( $names, $fields );
		}
		return $names;
	}

	/**
	 * Reads the request: the validated values of the enabled filters and the page number.
	 *
	 * @param string[]   $enabled Enabled filters (see enabled()).
	 * @param array|null $source  Request values, default `$_GET` (tests pass their own).
	 * @return array array( 'values' => array( url name => string|array ), 'page' => int ).
	 */
	public static function read_request( array $enabled, $source = null ) {
		if ( null === $source ) {
			$source = $_GET; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public filter parameters of a GET form, validated below.
		}
		$source = is_array( $source ) ? wp_unslash( $source ) : array();
		$values = array();
		foreach ( $enabled as $name ) {
			foreach ( self::FIELDS[ $name ] as $field ) {
				if ( ! isset( $source[ $field ] ) ) {
					continue;
				}
				$value = self::validate( $field, $source[ $field ] );
				if ( null !== $value ) {
					$values[ $field ] = $value;
				}
			}
		}

		$page = 1;
		if ( isset( $source['et_page'] ) && is_scalar( $source['et_page'] ) && preg_match( '/^[0-9]{1,5}$/', (string) $source['et_page'] ) ) {
			$page = max( 1, (int) $source['et_page'] );
		}
		return array(
			'values' => $values,
			'page'   => $page,
		);
	}

	/**
	 * Validates the value of one field.
	 *
	 * @param string $field URL name (`et_...`).
	 * @param mixed  $raw   Raw request value.
	 * @return string|string[]|null The validated value, null if it is empty, not allowed or has the wrong format.
	 */
	public static function validate( $field, $raw ) {
		if ( 'et_bf' === $field ) {
			$list = is_array( $raw ) ? $raw : ( is_scalar( $raw ) ? explode( ',', (string) $raw ) : array() );
			$bf   = array();
			foreach ( $list as $code ) {
				if ( is_scalar( $code ) && preg_match( '/^[pv][1-9]$/', trim( (string) $code ) ) ) {
					$bf[ trim( (string) $code ) ] = trim( (string) $code );
				}
			}
			return empty( $bf ) ? null : array_values( $bf );
		}
		if ( ! is_scalar( $raw ) ) {
			return null;
		}
		$value = trim( (string) $raw );
		if ( '' === $value ) {
			return null;
		}
		switch ( $field ) {
			case 'et_month':
				return self::valid_month( $value ) ? $value : null;
			case 'et_q':
				$text = trim( sanitize_text_field( $value ) );
				return '' === $text ? null : mb_substr( $text, 0, self::MAX_SEARCH_LENGTH, 'UTF-8' );
			case 'et_type':
			case 'et_place':
			case 'et_organiser':
			case 'et_channel':
				return preg_match( '/^[0-9]{1,10}$/', $value ) ? (string) (int) $value : null;
			case 'et_people':
				return ( preg_match( '/^[0-9]{1,3}$/', $value ) && (int) $value > 0 ) ? (string) (int) $value : null;
			case 'et_highlight':
				return in_array( $value, array( 'high', 'rhigh' ), true ) ? $value : null;
			case 'et_today':
				return '1' === $value ? '1' : null;
			case 'et_lang':
				return in_array( $value, self::LANGUAGES, true ) ? $value : null;
			case 'et_zip':
				return preg_match( '/^[0-9]{4,5}(,[0-9]{4,5}){0,9}$/', $value ) ? $value : null;
			case 'et_start':
			case 'et_end':
				return self::valid_date( $value ) ? $value : null;
			case 'et_past':
				return in_array( $value, array( '2', '3' ), true ) ? $value : null;
			case 'et_prof':
			case 'et_topic':
			case 'et_ctype':
				$options = self::education_options( substr( $field, 3 ) );
				return isset( $options[ $value ] ) ? $value : null;
		}
		return null;
	}

	/**
	 * Month as the calendar writes it (`M.YY` or `MM.YY`, month 1-12).
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function valid_month( $value ) {
		return (bool) preg_match( '/^(0?[1-9]|1[0-2])\.[0-9]{2}$/', $value );
	}

	/**
	 * Date as `YYYY-MM-DD`, an existing day.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	public static function valid_date( $value ) {
		return preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * The remote parameters that the validated values stand for. This is the only way request data reaches the URL
	 * of the calendar host.
	 *
	 * @param array $values Validated values (read_request()); `et_organiser` only after organiser_in_scope().
	 * @return array Remote parameter => value.
	 */
	public static function remote_params( array $values ) {
		$map    = array(
			'et_q'         => 'q',
			'et_type'      => 'eventtype',
			'et_people'    => 'people',
			'et_place'     => 'place',
			'et_lang'      => 'lang',
			'et_zip'       => 'zip',
			'et_start'     => 'start',
			'et_end'       => 'end',
			'et_past'      => 'past',
			'et_prof'      => 'prof',
			'et_topic'     => 'topic',
			'et_ctype'     => 'ctype',
			'et_channel'   => 'cha',
			'et_organiser' => 'vid',
		);
		$params = array();
		foreach ( $map as $field => $remote ) {
			if ( isset( $values[ $field ] ) ) {
				$params[ $remote ] = $values[ $field ];
			}
		}
		if ( isset( $values['et_month'] ) ) {
			// The whole month, written like the month list of the calendar (see the mini calendar).
			$params['d']     = '0';
			$params['month'] = ltrim( $values['et_month'], '0' );
		}
		// `high` (regional highlights) is filtered by the calendar. The calendar ignores `highlight=rhigh` (it answers
		// with all events), so the organiser highlights are cut out of the list by Evangtermine_Listview.
		if ( isset( $values['et_highlight'] ) && 'high' === $values['et_highlight'] ) {
			$params['highlight'] = 'high';
		}
		if ( isset( $values['et_today'] ) ) {
			$params['today'] = 'true';
		}
		if ( isset( $values['et_bf'] ) ) {
			$params['bf'] = implode( ',', $values['et_bf'] );
		}
		return $params;
	}

	/**
	 * Is a filter or a search in use? (Then the page gets `noindex, follow`.)
	 *
	 * @param array|null $source Request values, default `$_GET`.
	 * @return bool
	 */
	public static function is_active( $source = null ) {
		$result = self::read_request( array_keys( self::FILTERS ), $source );
		return ! empty( $result['values'] );
	}

	/**
	 * The accessibility options (`bf`) with their labels.
	 *
	 * @return array code => label
	 */
	public static function bf_options() {
		return array(
			'p1' => __( 'Wheelchair accessible venue', 'evangtermine' ),
			'p2' => __( 'Induction loop at the venue', 'evangtermine' ),
			'p3' => __( 'Accessible toilet', 'evangtermine' ),
			'p4' => __( 'Accessible parking', 'evangtermine' ),
			'v1' => __( 'Sign language present', 'evangtermine' ),
			'v2' => __( 'Sermon or liturgy in writing', 'evangtermine' ),
			'v3' => __( 'Easy language', 'evangtermine' ),
			'v4' => __( 'Sign language interpreter on request', 'evangtermine' ),
			'v5' => __( 'Pick-up or transport service on request', 'evangtermine' ),
			'v6' => __( 'Induction hearing system', 'evangtermine' ),
			'v7' => __( 'FM system', 'evangtermine' ),
			'v8' => __( 'Braille or large print on request', 'evangtermine' ),
			'v9' => __( 'Escort service on request', 'evangtermine' ),
		);
	}

	/**
	 * Languages of the filter.
	 *
	 * @return array code => label
	 */
	public static function language_options() {
		return array(
			'deu' => __( 'German', 'evangtermine' ),
			'eng' => __( 'English', 'evangtermine' ),
			'fra' => __( 'French', 'evangtermine' ),
			'ita' => __( 'Italian', 'evangtermine' ),
			'spa' => __( 'Spanish', 'evangtermine' ),
			'pol' => __( 'Polish', 'evangtermine' ),
			'zxx' => __( 'Other languages', 'evangtermine' ),
		);
	}

	/**
	 * Fixed lists of the continuing education filters (handbook "Ausgabe-Parameter").
	 *
	 * @param string $name `prof`, `topic` or `ctype`.
	 * @return array value => label
	 */
	public static function education_options( $name ) {
		switch ( $name ) {
			case 'prof':
				return array(
					'999' => __( 'All staff', 'evangtermine' ),
					'20'  => __( 'Deacons', 'evangtermine' ),
					'30'  => __( 'Digitalisation, IT, marketing', 'evangtermine' ),
					'40'  => __( 'Volunteers', 'evangtermine' ),
					'50'  => __( 'Educators', 'evangtermine' ),
					'60'  => __( 'Trainers', 'evangtermine' ),
					'70'  => __( 'Managers', 'evangtermine' ),
					'80'  => __( 'Facility management, sextons, housekeeping', 'evangtermine' ),
					'90'  => __( 'Youth workers', 'evangtermine' ),
					'100' => __( 'Lawyers', 'evangtermine' ),
					'110' => __( 'Church musicians', 'evangtermine' ),
					'120' => __( 'Pastors', 'evangtermine' ),
					'130' => __( 'Religious education teachers, catechists', 'evangtermine' ),
					'140' => __( 'Social workers', 'evangtermine' ),
					'150' => __( 'Administrative staff', 'evangtermine' ),
					'160' => __( 'Others', 'evangtermine' ),
				);
			case 'topic':
				return array(
					'1'  => __( 'Society and history', 'evangtermine' ),
					'2'  => __( 'Education, psychology, family', 'evangtermine' ),
					'3'  => __( 'Religion, spirituality, philosophy', 'evangtermine' ),
					'4'  => __( 'Integration, migration', 'evangtermine' ),
					'5'  => __( 'Art, culture', 'evangtermine' ),
					'6'  => __( 'Media, internet', 'evangtermine' ),
					'7'  => __( 'Science, technology', 'evangtermine' ),
					'8'  => __( 'Ecology, sustainability', 'evangtermine' ),
					'9'  => __( 'Languages', 'evangtermine' ),
					'10' => __( 'Countries, cultures', 'evangtermine' ),
					'11' => __( 'Health, care, household, nutrition', 'evangtermine' ),
					'12' => __( 'Practical life topics', 'evangtermine' ),
					'13' => __( 'School qualifications', 'evangtermine' ),
					'14' => __( 'Further education, profession', 'evangtermine' ),
				);
			case 'ctype':
				return array(
					'10' => __( 'In person', 'evangtermine' ),
					'20' => __( 'Online, live', 'evangtermine' ),
					'30' => __( 'Online, self-paced', 'evangtermine' ),
					'40' => __( 'Hybrid', 'evangtermine' ),
					'50' => __( 'Blended', 'evangtermine' ),
				);
		}
		return array();
	}

	/**
	 * The 3.x parameters of the current request as their `et_` replacement: the target address of the 301, or null
	 * if there is nothing to redirect.
	 *
	 * @param array  $source Request values (`$_GET`).
	 * @param string $url    Address of the page without query string.
	 * @return string|null
	 */
	public static function legacy_redirect_url( array $source, $url ) {
		$legacy = array_intersect_key( $source, self::LEGACY );
		if ( empty( $legacy ) ) {
			return null;
		}
		$args = array_diff_key( $source, self::LEGACY );
		foreach ( $legacy as $old => $value ) {
			$new = self::LEGACY[ $old ];
			if ( false === $new || ! is_scalar( $value ) || isset( $args[ $new ] ) ) {
				continue;
			}
			$value = trim( (string) $value );
			if ( 'date' === $old ) {
				// The 3.x field was a month ("11.26") or a day; a day becomes a date range of one day.
				if ( preg_match( '/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
					$iso              = sprintf( '%04d-%02d-%02d', $m[3], $m[2], $m[1] );
					$args['et_start'] = $iso;
					$args['et_end']   = $iso;
					continue;
				}
			}
			if ( 'highlight' === $old ) {
				$value = 'high' === $value ? 'high' : '';
			}
			if ( 'people' === $old && '0' === $value ) {
				$value = '';
			}
			if ( '' !== $value && 'all' !== $value ) {
				$args[ $new ] = $value;
			}
		}
		return add_query_arg( $args, $url );
	}

	/**
	 * Does the current page show et_veranstalter in the JSON mode? (Only then the 3.x parameters are redirected
	 * and a filter makes the page `noindex`.)
	 *
	 * @return bool
	 */
	private static function is_json_list_page() {
		$post = get_post();
		if ( ! is_singular() || ! $post instanceof WP_Post || ! has_shortcode( $post->post_content, 'et_veranstalter' ) ) {
			return false;
		}
		// The mode of each et_veranstalter of the page, as the shortcode itself resolves it (attribute `mode`, else the setting).
		if ( preg_match_all( '/' . get_shortcode_regex( array( 'et_veranstalter' ) ) . '/', $post->post_content, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $match ) {
				$atts = shortcode_parse_atts( $match[3] );
				if ( Evangtermine_Mode::is_json( Evangtermine_Mode::override_from( is_array( $atts ) ? $atts : array() ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Hook `template_redirect`: 3.x parameters (`date`, `eventtype`, `people`, `pageID`, ...) get a 301 to the `et_`
	 * names; the scope parameters of 3.x (`vid`, `region`, ...) are dropped.
	 *
	 * @return void
	 */
	public static function maybe_redirect_legacy() {
		$source = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public parameters, only mapped to other names.
		if ( empty( array_intersect_key( $source, self::LEGACY ) ) || ! self::is_json_list_page() ) {
			return;
		}
		$target = self::legacy_redirect_url( $source, get_permalink() );
		if ( null !== $target ) {
			wp_safe_redirect( $target, 301, 'Evangelische Termine' );
			exit;
		}
	}

	/**
	 * Hook `wp_robots`: a page with an active filter or search is `noindex, follow`; plain paging stays indexable.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( is_array( $robots ) && self::is_json_list_page() && self::is_active() ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['index'] );
		}
		return $robots;
	}
}
