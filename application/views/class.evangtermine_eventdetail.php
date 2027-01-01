<?php
/**
 * Event detail template (issue #112).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders everything the remote detail page shows from a normalised event (Evangtermine_Eventmodel).
 *
 * One template for the event page (#110) and the popup fragment (#118). Nothing registers or calls this class in
 * 3.x: it is used by the 4.0 routing. Escaping: every value is escaped for its context (esc_html, esc_attr, esc_url);
 * the HTML of the `detail` block goes through Evangtermine_Kses::filter(), the plain text descriptions through
 * esc_html() and nl2br().
 *
 * The fields are built as named sections (see FIELDS) and passed through the filter `evangtermine_event_fields`, so
 * that developers can add, remove or reorder them. Sections that are empty produce no markup.
 */
class Evangtermine_Eventdetail {

	/**
	 * Option: link to Google Maps at the place, '1' (default) or '0'.
	 */
	const OPTION_GOOGLE_MAPS = 'evangtermine_google_maps';

	/**
	 * Names and default order of the sections.
	 */
	const FIELDS = array( 'header', 'when', 'where', 'internal', 'past', 'form', 'image', 'description', 'programme', 'link', 'facts', 'details', 'dates', 'series', 'place', 'contact', 'organiser', 'meta', 'actions', 'back' );

	/**
	 * Neighbouring sections that share a container (class `et_event_<group>`), so that the stylesheet can place them side by side.
	 */
	const GROUPS = array(
		'header'      => 'summary',
		'when'        => 'summary',
		'where'       => 'summary',
		'internal'    => 'summary',
		'past'        => 'summary',
		'form'        => 'summary',
		'description' => 'body',
		'programme'   => 'body',
		'link'        => 'body',
		'facts'       => 'body',
		'details'     => 'body',
		'dates'       => 'body',
		'series'      => 'body',
		'place'       => 'columns',
		'contact'     => 'columns',
		'organiser'   => 'about',
		'meta'        => 'about',
		'actions'     => 'footer',
		'back'        => 'footer',
	);

	/**
	 * Labels of the `detail` block that are already shown from structured fields. Their values repeat the place,
	 * the person or the long description.
	 */
	const COVERED_DETAIL_LABELS = array(
		'Ausführliche Beschreibung',
		'Veranstaltungsort',
		'Ort',
		'Gottesdienstort',
		'Ansprechperson',
		'Ansprechpartner',
		'Kontakt',
		'Mailadresse',
	);

	/**
	 * Renders the detail template.
	 *
	 * Arguments: `title_level` (heading level of the title, default 1: the event page has the h1; the popup passes 2),
	 * `show_title` (default true; false when the page heading already shows the title, as on the event page: the article
	 * is then labelled with the title and the subtitle stays),
	 * `url` (address of the event page for the share button, empty = no button), `dates` (further dates of the series, see Evangtermine_Series::of_event()),
	 * `series_url` (page of the series, empty = no link),
	 * `ical_url` (URL that serves the local .ics, empty = no link), `calendar_url` (page with
	 * the upcoming events, linked in the note for past events, empty = no link), `print` (show the print
	 * button, default true), `back` (show the link to `calendar_url` at the end, default true), `now` (time stamp used for the past-event note, default now).
	 *
	 * @param array $event Normalised event, see Evangtermine_Eventmodel::normalise().
	 * @param array $args  Arguments.
	 * @return string HTML, safe to print as it is. Empty if the event has no ID.
	 */
	public static function render( array $event, array $args = array() ) {
		if ( empty( $event['id'] ) ) {
			return '';
		}
		$args = self::arguments( $args );
		return self::article( self::sections( $event, $args ), $event, $args );
	}

	/**
	 * Arguments of render() with their defaults.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public static function arguments( array $args ) {
		return array_merge(
			array(
				'title_level'  => 1,
				'show_title'   => true,
				'url'          => '',
				'dates'        => array(),
				'series_url'   => '',
				'ical_url'     => '',
				'calendar_url' => '',
				'print'        => true,
				'back'         => true,
				'now'          => null,
			),
			$args
		);
	}

	/**
	 * Builds the sections.
	 *
	 * @param array         $event Event.
	 * @param array         $args  Arguments, see arguments().
	 * @param string[]|null $only  Names of the sections to build; the others are empty. All of them by default.
	 * @return string[] Section name => HTML.
	 */
	public static function sections( array $event, array $args, $only = null ) {
		$args['fields'] = self::fields( $event );

		$sections = array();
		foreach ( self::FIELDS as $name ) {
			$sections[ $name ] = null === $only || in_array( $name, $only, true ) ? self::section( $name, $event, $args ) : '';
		}
		return $sections;
	}

	/**
	 * Puts the sections together.
	 *
	 * @param string[] $sections Section name => HTML.
	 * @param array    $event    Event.
	 * @param array    $args     Arguments, see arguments().
	 * @return string HTML.
	 */
	public static function article( array $sections, array $event, array $args ) {
		/**
		 * Filters the sections of the event detail template.
		 *
		 * @param array $sections Section name => HTML (already escaped). Empty strings are dropped.
		 * @param array $event    Normalised event.
		 * @param array $args     Template arguments.
		 */
		$sections = apply_filters( 'evangtermine_event_fields', $sections, $event, $args );
		if ( ! is_array( $sections ) ) {
			return '';
		}

		$html = self::group( $sections );
		if ( '' === $html ) {
			return '';
		}

		$label = ! empty( $args['show_title'] ) ? 'aria-labelledby="' . esc_attr( self::title_id( $event ) ) . '"' : 'aria-label="' . esc_attr( self::val( $event, 'title' ) ) . '"';
		return '<article class="et_event" ' . $label . '>' . $html . '</article>';
	}

	/**
	 * Joins the sections. Neighbours of the same group get a container; the summary, the image after it and the texts after that get one more.
	 *
	 * @param array $sections Section name => HTML.
	 * @return string
	 */
	private static function group( array $sections ) {
		$blocks = array();
		foreach ( $sections as $name => $section ) {
			if ( ! is_string( $section ) || '' === trim( $section ) ) {
				continue;
			}
			$group = isset( self::GROUPS[ $name ] ) ? self::GROUPS[ $name ] : '';
			$last  = count( $blocks ) - 1;
			if ( '' !== $group && $last >= 0 && $blocks[ $last ]['group'] === $group ) {
				$blocks[ $last ]['html'] .= $section;
				continue;
			}
			$blocks[] = array(
				'name'  => $name,
				'group' => $group,
				'html'  => $section,
			);
		}
		$html  = '';
		$total = count( $blocks );
		$wrap  = static function ( array $block ) {
			return '' === $block['group'] ? $block['html'] : '<div class="et_event_' . $block['group'] . '">' . $block['html'] . '</div>';
		};
		for ( $index = 0; $index < $total; $index++ ) {
			if ( 'summary' !== $blocks[ $index ]['group'] || ! isset( $blocks[ $index + 1 ] ) || 'image' !== $blocks[ $index + 1 ]['name'] ) {
				$html .= $wrap( $blocks[ $index ] );
				continue;
			}
			// The image comes first, so that summary and texts can flow around it; in one column the stylesheet puts the summary above it.
			$html .= '<div class="et_event_intro">' . $wrap( $blocks[ $index + 1 ] ) . $wrap( $blocks[ $index ] );
			++$index;
			if ( isset( $blocks[ $index + 1 ] ) && 'body' === $blocks[ $index + 1 ]['group'] ) {
				++$index;
				$html .= $wrap( $blocks[ $index ] );
			}
			$html .= '</div>';
		}
		return $html;
	}

	/**
	 * Builds one section.
	 *
	 * @param string $name  Section name.
	 * @param array  $event Normalised event.
	 * @param array  $args  Template arguments.
	 * @return string
	 */
	private static function section( $name, array $event, array $args ) {
		switch ( $name ) {
			case 'header':
				return self::header( $event, $args );
			case 'when':
				return self::when( $event );
			case 'where':
				return self::where( $event );
			case 'internal':
				return empty( $event['internal'] ) ? '' : '<p class="et_event_internal">' . esc_html__( 'Internal event', 'evangtermine' ) . '</p>';
			case 'past':
				return self::past( $event, $args );
			case 'image':
				return self::image( $event );
			case 'description':
				return self::description( $event );
			case 'place':
				return self::place( $event, $args );
			case 'details':
				return self::details( $event, $args );
			case 'programme':
				return self::programme( $args );
			case 'facts':
				return self::facts( $event, $args );
			case 'dates':
				return self::dates( $event, $args );
			case 'series':
				return '' === (string) $args['series_url'] ? '' : '<p class="et_event_series"><a href="' . esc_url( $args['series_url'] ) . '">' . esc_html__( 'All dates of this series', 'evangtermine' ) . '</a></p>';
			case 'contact':
				return self::contact( $event, $args );
			case 'organiser':
				return self::organiser( $event, $args );
			case 'link':
				return self::link( $event );
			case 'meta':
				return self::meta( $event, $args );
			case 'form':
				return self::form( $event );
			case 'actions':
				return self::actions( $event, $args );
			case 'back':
				return self::back( $args );
		}
		return '';
	}

	/**
	 * Title and subtitle.
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function header( array $event, array $args ) {
		$title = self::val( $event, 'title' );
		if ( '' === $title ) {
			return '';
		}
		if ( empty( $args['show_title'] ) ) {
			return '' !== self::val( $event, 'subtitle' ) ? '<header class="et_event_header"><p class="et_event_subtitle">' . esc_html( $event['subtitle'] ) . '</p></header>' : '';
		}
		$level = min( 6, max( 1, (int) $args['title_level'] ) );
		$html  = '<header class="et_event_header"><h' . $level . ' class="et_event_title" id="' . esc_attr( self::title_id( $event ) ) . '">' . esc_html( $title ) . '</h' . $level . '>';
		if ( '' !== self::val( $event, 'subtitle' ) ) {
			$html .= '<p class="et_event_subtitle">' . esc_html( $event['subtitle'] ) . '</p>';
		}
		return $html . '</header>';
	}

	/**
	 * Date and time. The remote text (`DATUM`) already covers `jeweils`, all-day and multi-day events, but has no year;
	 * without it the text is built from the RFC dates.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function when( array $event ) {
		$text = self::date_text( $event );
		if ( '' === $text ) {
			return '';
		}
		$html  = Evangtermine_Listview::time_html( $text );
		$start = self::val( $event, 'start_rfc' );
		$inner = '' !== $start ? '<time datetime="' . esc_attr( $start ) . '">' . $html . '</time>' : $html;

		return self::leaf( $start, Evangtermine_Listview::is_highlight( $event ) ) . '<p class="et_event_when"><span class="et_label">' . esc_html__( 'When:', 'evangtermine' ) . '</span> ' . $inner . '</p>'
			. ( '' === self::val( $event, 'sunday' ) ? '' : '<p class="et_event_sunday">' . esc_html( $event['sunday'] ) . '</p>' );
	}

	/**
	 * The first day as a leaf of a calendar. Only for the eye: the line after it has the whole date.
	 *
	 * @param string $start_rfc Start.
	 * @param bool   $highlight Whether the event is a highlight (regional or of the organiser): golden glow, and a word for screen readers.
	 * @return string
	 */
	private static function leaf( $start_rfc, $highlight ) {
		$start = self::parse_date( $start_rfc );
		if ( null === $start ) {
			return '';
		}
		return '<div class="et_event_leaf' . ( $highlight ? ' et_leaf_highlight' : '' ) . '" aria-hidden="true"><span class="et_leaf_month">' . esc_html( rtrim( self::format_berlin( $start, 'M' ), '.' ) ) . '</span><span class="et_leaf_day">' . esc_html( self::format_berlin( $start, 'j' ) )
			. '</span><span class="et_leaf_weekday">' . esc_html( rtrim( self::format_berlin( $start, 'D' ), '.' ) ) . '</span></div>'
			. ( $highlight ? '<p class="screen-reader-text">' . esc_html__( 'Highlight', 'evangtermine' ) . '</p>' : '' );
	}

	/**
	 * Further dates of the same event as links to their pages. Time, title and place are only shown where they differ: nothing but
	 * the title ("entfällt: …") says that a date is cancelled (D27).
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function dates( array $event, array $args ) {
		$own   = self::parse_date( self::val( $event, 'start_rfc' ) );
		$items = '';
		foreach ( (array) $args['dates'] as $date ) {
			$start = self::parse_date( self::val( $date, 'start_rfc' ) );
			$url   = Evangtermine_Eventpage::url_for( $date );
			if ( null === $start || '' === $url ) {
				continue;
			}
			$text = self::format_berlin( $start, 'D, j.n.Y' );
			$time = self::format_berlin( $start, 'H:i' );
			if ( empty( $event['all_day'] ) && ( null === $own || self::format_berlin( $own, 'H:i' ) !== $time ) ) {
				/* translators: %s: time of day, for example 18:00 */
				$text .= ', ' . sprintf( __( '%s o\'clock', 'evangtermine' ), $time );
			}
			if ( '' !== self::val( $date, 'sunday' ) ) {
				$text .= ' · ' . $date['sunday'];
			}
			$more  = self::differing_title( $date, self::val( $event, 'title' ) );
			$place = self::place_text( $date );
			if ( self::place_text( $event ) !== $place && '' !== $place ) {
				$more .= ' · ' . $place;
			}
			$items .= '<li><a href="' . esc_url( $url ) . '"><time datetime="' . esc_attr( self::val( $date, 'start_rfc' ) ) . '">' . Evangtermine_Listview::time_html( $text ) . '</time>' . esc_html( $more ) . '</a></li>';
		}
		return '' === $items ? '' : self::section_wrap( 'et_event_dates', 'et_dates_h_', __( 'More dates', 'evangtermine' ), '<ul role="list">' . $items . '</ul>', $event, $args );
	}

	/**
	 * Name and town of the place in one line; the address and the map are in the section `place`.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function where( array $event ) {
		$text = self::place_text( $event );
		return '' === $text ? '' : '<p class="et_event_where"><span class="et_label">' . esc_html__( 'Where:', 'evangtermine' ) . '</span> ' . esc_html( $text ) . '</p>';
	}

	/**
	 * Title of a date for the text behind its time, if it is not the title that visitors already see.
	 *
	 * @param array  $date  Date of a series.
	 * @param string $title Title of the event or the series.
	 * @return string Plain text with a separator in front, or empty.
	 */
	public static function differing_title( array $date, $title ) {
		$own = self::val( $date, 'title' );
		return '' === $own || $own === $title ? '' : ' · ' . $own;
	}

	/**
	 * Name and town of the place. The town is left out if the name has it.
	 *
	 * @param array $event Event, or a date of a series.
	 * @return string Plain text.
	 */
	public static function place_text( array $event ) {
		$place = isset( $event['place'] ) && is_array( $event['place'] ) ? $event['place'] : array();
		$name  = self::val( $place, 'name' );
		$city  = self::val( $place, 'city' );
		if ( '' !== $name && '' !== $city && 1 === preg_match( '/\b' . preg_quote( $city, '/' ) . '\b/iu', $name ) ) {
			$city = '';
		}
		return implode( ', ', array_filter( array( $name, $city ), 'strlen' ) );
	}

	/**
	 * Link to all events. Not in the popup, which is opened from a list.
	 *
	 * @param array $args Arguments.
	 * @return string
	 */
	private static function back( array $args ) {
		return empty( $args['back'] ) || '' === (string) $args['calendar_url'] ? '' : '<p class="et_event_back"><a href="' . esc_url( $args['calendar_url'] ) . '">' . esc_html__( 'Show all events', 'evangtermine' ) . '</a></p>';
	}

	/**
	 * Date and time with the year: the text of the calendar, else one built from the data.
	 *
	 * @param array $event Event, or a date of a series.
	 * @return string
	 */
	public static function date_text( array $event ) {
		$text = Evangtermine_Eventmodel::date_with_year( $event );
		return '' === $text ? self::date_fallback( $event ) : $text;
	}

	/**
	 * Date text built from the data: used only if the remote text is missing.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function date_fallback( array $event ) {
		$start = self::parse_date( self::val( $event, 'start_rfc' ) );
		if ( null === $start ) {
			return '';
		}
		$end      = self::parse_date( self::val( $event, 'end_rfc' ) );
		$date_fmt = 'l, j. F Y';
		$day      = self::format_berlin( $start, $date_fmt );
		$time     = static function ( DateTimeImmutable $moment ) {
			return self::format_berlin( $moment, 'H:i' );
		};
		$clock    = static function ( $value ) {
			/* translators: %s: time of day, for example 18:00 */
			return sprintf( __( '%s o\'clock', 'evangtermine' ), $value );
		};

		$same_day = null === $end || self::format_berlin( $end, 'Y-m-d' ) === self::format_berlin( $start, 'Y-m-d' );
		$all_day  = ! empty( $event['all_day'] );

		if ( 'jeweils' === ( isset( $event['mode'] ) ? $event['mode'] : '' ) && ! $same_day ) {
			$text = sprintf(
				/* translators: 1: first date, 2: last date */
				__( '%1$s to %2$s', 'evangtermine' ),
				$day,
				self::format_berlin( $end, $date_fmt )
			);
			if ( ! $all_day ) {
				$text .= ', ' . sprintf(
					/* translators: 1: start time, 2: end time, each day */
					__( 'each day %1$s to %2$s', 'evangtermine' ),
					$clock( $time( $start ) ),
					$clock( $time( $end ) )
				);
			}
			return $text;
		}
		if ( $all_day ) {
			return $same_day ? $day : sprintf(
				/* translators: 1: first date, 2: last date */
				__( '%1$s to %2$s', 'evangtermine' ),
				$day,
				self::format_berlin( $end, $date_fmt )
			);
		}
		if ( $same_day ) {
			return null === $end ? $day . ', ' . $clock( $time( $start ) ) : $day . ', ' . sprintf(
				/* translators: 1: start time, 2: end time */
				__( '%1$s to %2$s', 'evangtermine' ),
				$clock( $time( $start ) ),
				$clock( $time( $end ) )
			);
		}
		return sprintf(
			/* translators: 1: start date and time, 2: end date and time */
			__( '%1$s to %2$s', 'evangtermine' ),
			$day . ', ' . $clock( $time( $start ) ),
			self::format_berlin( $end, $date_fmt ) . ', ' . $clock( $time( $end ) )
		);
	}

	/**
	 * Formats a moment as Europe/Berlin wall-clock time with translated day and month names.
	 *
	 * Works on WordPress 5.0 (wp_date() needs 5.3): the Berlin wall-clock time is turned into a time stamp as if it
	 * were UTC and formatted with date_i18n() in GMT mode, so the site time zone does not shift it.
	 *
	 * @param DateTimeImmutable $moment Moment.
	 * @param string            $format Date format.
	 * @return string
	 */
	private static function format_berlin( DateTimeImmutable $moment, $format ) {
		$wall = new DateTimeImmutable( $moment->setTimezone( new DateTimeZone( Evangtermine_Eventmodel::TIMEZONE ) )->format( 'Y-m-d H:i:s' ), new DateTimeZone( 'UTC' ) );
		return date_i18n( $format, $wall->getTimestamp(), true );
	}

	/**
	 * Note for events that have already taken place, with the same end as in the sitemap and the feeds.
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function past( array $event, array $args ) {
		$end = Evangtermine_Sitemap::end_time( $event );
		$now = null === $args['now'] ? time() : (int) $args['now'];
		if ( 0 === $end || $end >= $now ) {
			return '';
		}
		return '<p class="et_event_past" role="note">' . esc_html__( 'This event has already taken place.', 'evangtermine' )
			. ( '' !== (string) $args['calendar_url'] ? ' <a href="' . esc_url( $args['calendar_url'] ) . '">' . esc_html__( 'Show the upcoming events', 'evangtermine' ) . '</a>' : '' ) . '</p>';
	}

	/**
	 * Event image with copyright, licence and alt text, served by the image proxy.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function image( array $event ) {
		if ( empty( $event['image'] ) || ! is_array( $event['image'] ) ) {
			return '';
		}
		return self::figure( $event['image'], 'scaled', self::val( $event, 'title' ), 'et_event_image' );
	}

	/**
	 * A figure with an image from the proxy and its caption (copyright and licence).
	 *
	 * @param array  $image   Image array of the model.
	 * @param string $variant Image variant.
	 * @param string $alt     Fallback alt text.
	 * @param string $class   CSS class of the figure.
	 * @return string Empty if the image is not usable.
	 */
	private static function figure( array $image, $variant, $alt, $class ) {
		$data = Evangtermine_Imageproxy::getImage( $image, $variant, $alt );
		if ( '' === $data['url'] ) {
			return '';
		}
		$credit = Evangtermine_Imageproxy::getCredit( $data );
		// The event image is at the top of the page, so it is not lazy. With its size the browser reserves the space before the image is loaded.
		$size = Evangtermine_Imageproxy::getSize( $data['url'] );
		$html = '<figure class="' . esc_attr( $class ) . '"><img src="' . esc_url( $data['url'] ) . '" alt="' . esc_attr( $data['alt'] ) . '"'
			. ( $size ? ' width="' . (int) $size[0] . '" height="' . (int) $size[1] . '"' : '' ) . ( 'et_event_image' === $class ? '' : ' loading="lazy"' ) . '>';
		if ( '' !== $credit ) {
			$html .= '<figcaption class="et_caption">' . esc_html( $credit ) . '</figcaption>';
		}
		return $html . '</figure>';
	}

	/**
	 * Short and long description. Both are plain text in the JSON data (long description: `\r\n` line breaks). Some
	 * input masks put the long description only into the `detail` block, as HTML.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function description( array $event ) {
		$html  = '';
		$short = self::val( $event, 'description_short' );
		if ( '' !== $short ) {
			// One line works like a small headline, a longer text like the opening paragraph of an article (D63).
			$class = ( mb_strlen( $short ) > 80 || preg_match( '/[\r\n]/', $short ) ) ? 'et_event_lead' : 'et_event_lead et_event_lead_line';
			$html .= '<p class="' . esc_attr( $class ) . '">' . self::link_urls( self::text( $short ) ) . '</p>';
		}
		if ( '' !== self::val( $event, 'description' ) ) {
			$html .= '<div class="et_event_text">' . self::link_urls( self::paragraphs( $event['description'] ) ) . '</div>';
		} elseif ( isset( $event['detail']['Ausführliche Beschreibung'] ) ) {
			$filtered = self::link_remote( self::remote_html( $event['detail']['Ausführliche Beschreibung'] ) );
			if ( '' !== trim( $filtered ) ) {
				$html .= '<div class="et_event_text">' . $filtered . '</div>';
			}
		}
		return $html;
	}

	/**
	 * Place: name, address, info texts, image and the links to OpenStreetMap and Google Maps.
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function place( array $event, array $args ) {
		$place = isset( $event['place'] ) && is_array( $event['place'] ) ? $event['place'] : array();
		$name  = isset( $place['name'] ) ? trim( (string) $place['name'] ) : '';
		$lines = array();
		foreach ( array( 'street' ) as $key ) {
			if ( ! empty( $place[ $key ] ) ) {
				$lines[] = esc_html( $place[ $key ] );
			}
		}
		$city = trim( ( isset( $place['zip'] ) ? $place['zip'] : '' ) . ' ' . ( isset( $place['city'] ) ? $place['city'] : '' ) );
		if ( '' !== $city ) {
			$lines[] = esc_html( $city );
		}

		$html = '';
		if ( '' !== $name ) {
			$html .= '<p class="et_place_name"><strong>' . esc_html( $name ) . '</strong></p>';
		}
		if ( $lines ) {
			$html .= '<p class="et_place_address">' . implode( '<br>', $lines ) . '</p>';
		}
		foreach ( array(
			'info'  => 'et_place_info',
			'open'  => 'et_place_open',
			'equip' => 'et_place_equip',
		) as $key => $class ) {
			if ( ! empty( $place[ $key ] ) ) {
				$html .= '<p class="' . esc_attr( $class ) . '">' . self::link_urls( self::text( $place[ $key ] ) ) . '</p>';
			}
		}
		$html .= self::card_lines( self::group_fields( $args, Evangtermine_Eventfields::PLACE ) );
		if ( ! empty( $place['image'] ) && is_array( $place['image'] ) ) {
			$html .= self::figure( $place['image'], 'scaled', $name, 'et_place_image' );
		}
		$html .= Evangtermine_Map::placeholder( $place, $event['id'] );
		// Both links leave the website: the hidden text says so and names the place.
		$hidden = '' !== $name ? ' (' . $name . ')' : '';
		/* translators: Hidden text for screen readers after the text of a link that leaves the website. */
		$hidden = '<span class="screen-reader-text">' . esc_html( $hidden . ' ' . __( '(external link)', 'evangtermine' ) ) . '</span>';
		$map    = self::map_link( $place );
		if ( '' !== $map ) {
			$html .= '<p class="et_place_map"><a href="' . esc_url( $map ) . '" rel="noopener noreferrer external">' . esc_html__( 'Show on OpenStreetMap', 'evangtermine' ) . $hidden . '</a></p>';
		}
		$google = self::shows_google_maps() ? self::google_link( $place ) : '';
		if ( '' !== $google ) {
			$html .= '<p class="et_place_map et_place_google"><a href="' . esc_url( $google ) . '" rel="noopener noreferrer external">' . esc_html__( 'Open in Google Maps', 'evangtermine' ) . $hidden . '</a></p>';
		}

		if ( '' === $html ) {
			return '';
		}
		return self::section_wrap( 'et_event_place', 'et_place_h_', __( 'Place', 'evangtermine' ), $html, $event, $args );
	}

	/**
	 * OpenStreetMap link for the coordinates of the place. A plain link; the map itself is in Evangtermine_Map.
	 *
	 * @param array $place Place array of the model.
	 * @return string Empty without valid coordinates.
	 */
	public static function map_link( array $place ) {
		$point = self::coordinates( $place );
		return $point ? 'https://www.openstreetmap.org/?mlat=' . $point[0] . '&mlon=' . $point[1] . '#map=17/' . $point[0] . '/' . $point[1] : '';
	}

	/**
	 * Google Maps link for the place (D69): its coordinates, or its address without them. A plain link, nothing is loaded from Google.
	 *
	 * @param array $place Place array of the model.
	 * @return string Empty without coordinates and without a complete address.
	 */
	public static function google_link( array $place ) {
		$point = self::coordinates( $place );
		if ( $point ) {
			$query = implode( ',', $point );
		} else {
			$part = static function ( $key ) use ( $place ) {
				return isset( $place[ $key ] ) && is_scalar( $place[ $key ] ) ? trim( (string) $place[ $key ] ) : '';
			};
			// Without the street the search would only find the town.
			if ( '' === $part( 'street' ) || '' === $part( 'city' ) ) {
				return '';
			}
			$query = $part( 'street' ) . ', ' . trim( $part( 'zip' ) . ' ' . $part( 'city' ) );
		}
		return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $query );
	}

	/**
	 * Whether the place has a link to Google Maps (on by default).
	 *
	 * @return bool
	 */
	public static function shows_google_maps() {
		return '0' !== (string) get_option( self::OPTION_GOOGLE_MAPS, '1' );
	}

	/**
	 * Coordinates of the place for an address, without trailing zeros.
	 *
	 * @param array $place Place array of the model.
	 * @return string[] Latitude and longitude, empty without valid coordinates.
	 */
	public static function coordinates( array $place ) {
		if ( ! isset( $place['lat'], $place['lng'] ) || ! Evangtermine_Ical::valid_coordinates( $place['lat'], $place['lng'] ) ) {
			return array();
		}
		$point = array();
		foreach ( array( 'lat', 'lng' ) as $key ) {
			$point[] = rtrim( rtrim( number_format( (float) $place[ $key ], 6, '.', '' ), '0' ), '.' );
		}
		return $point;
	}

	/**
	 * Fields of the `detail` block that are not shown elsewhere, sorted by what a visitor wants to know (D59).
	 *
	 * @param array $event Event.
	 * @return array[] Group (see Evangtermine_Eventfields) => list of array( 'label', 'html' (filtered), 'plain' ), in the order of the calendar.
	 */
	private static function fields( array $event ) {
		$fields = array();
		if ( empty( $event['detail'] ) || ! is_array( $event['detail'] ) ) {
			return $fields;
		}
		$place  = isset( $event['place'] ) && is_array( $event['place'] ) ? $event['place'] : array();
		$person = isset( $event['person'] ) && is_array( $event['person'] ) ? $event['person'] : array();
		$values = static function ( array $data, array $keys ) {
			$texts = array();
			foreach ( $keys as $key ) {
				$texts[] = self::comparable( esc_html( self::val( $data, $key ) ) );
			}
			return $texts;
		};
		// The labels differ per input mask, so repeated texts are found by their value.
		$shown = array_merge(
			array( 'Deutsch' ), // The language is not shown if it is German.
			$values( $event, array( 'title', 'subtitle', 'description_short', 'description', 'link', 'type', 'people', 'access', 'language' ) ),
			$values( $place, array( 'info', 'open', 'equip' ) ),
			$values( $person, array( 'contact' ) )
		);
		// Only a repetition within the same card: a preacher may also be the contact person.
		$cards = array(
			Evangtermine_Eventfields::PLACE   => $values( $place, array( 'name', 'street', 'city' ) ),
			Evangtermine_Eventfields::CONTACT => $values( $person, array( 'name', 'email' ) ),
		);
		foreach ( $event['detail'] as $label => $value ) {
			$label = trim( (string) $label );
			$group = Evangtermine_Eventfields::group( $label );
			if ( '' === $label || Evangtermine_Eventfields::HIDDEN === $group || Evangtermine_Eventfields::is_one_of( $label, self::COVERED_DETAIL_LABELS ) ) {
				continue;
			}
			$html  = self::remote_html( $value );
			$plain = self::comparable( $html );
			$known = isset( $cards[ $group ] ) ? array_merge( $shown, $cards[ $group ] ) : $shown;
			if ( '' === $plain || ( in_array( $plain, $known, true ) && ! self::has_other_link( $html, $known ) ) ) {
				continue;
			}
			$text = trim( html_entity_decode( (string) preg_replace( '/<[^>]*>/', ' ', $html ), ENT_QUOTES, 'UTF-8' ) );
			if ( Evangtermine_Eventfields::is_empty( $label, $text ) ) {
				continue;
			}
			$fields[ $group ][] = array(
				'label' => $label,
				'html'  => self::link_remote( $html ),
				'plain' => $text,
			);
			if ( isset( $cards[ $group ] ) ) {
				$cards[ $group ][] = $plain;
			}
		}
		return $fields;
	}

	/**
	 * Fields of one group.
	 *
	 * @param array  $args  Arguments.
	 * @param string $group Group, see Evangtermine_Eventfields.
	 * @return array[]
	 */
	private static function group_fields( array $args, $group ) {
		return isset( $args['fields'][ $group ] ) ? $args['fields'][ $group ] : array();
	}

	/**
	 * Fields as terms and descriptions.
	 *
	 * @param array[] $fields Fields.
	 * @return string
	 */
	private static function terms( array $fields ) {
		$html = '';
		foreach ( $fields as $field ) {
			$html .= '<dt>' . esc_html( Evangtermine_Eventfields::title( $field['label'] ) ) . '</dt><dd>' . $field['html'] . '</dd>';
		}
		return $html;
	}

	/**
	 * Who takes part and what is on: speakers, preacher, musicians, works.
	 *
	 * @param array $args Arguments.
	 * @return string
	 */
	private static function programme( array $args ) {
		$html = self::terms( self::group_fields( $args, Evangtermine_Eventfields::PROGRAMME ) );
		return '' === $html ? '' : '<dl class="et_event_details et_event_programme">' . $html . '</dl>';
	}

	/**
	 * What a visitor needs to decide and to prepare: price, bad weather, families, and the button to the ticket shop.
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function facts( array $event, array $args ) {
		$items = '';
		$long  = ''; // After the short ones, which stand side by side.
		foreach ( self::group_fields( $args, Evangtermine_Eventfields::FACTS ) as $field ) {
			$class = 'et_fact et_fact_' . Evangtermine_Eventfields::icon( $field['label'] );
			$label = Evangtermine_Eventfields::title( $field['label'] );
			$value = $field['html'];
			if ( 'ja' === strtolower( $field['plain'] ) ) {
				// The label says it: "Familienfreundlich".
				$class .= ' et_fact_yes';
				$value  = '<span class="screen-reader-text">' . esc_html( $field['plain'] ) . '</span>';
			} elseif ( mb_strlen( $field['plain'] ) > 60 ) {
				$class .= ' et_fact_long';
			}
			$item = '<div class="' . esc_attr( $class ) . '"><dt>' . esc_html( $label ) . '</dt><dd>' . $value . '</dd></div>';
			if ( false !== strpos( $class, 'et_fact_long' ) ) {
				$long .= $item;
			} else {
				$items .= $item;
			}
		}
		$items .= $long;
		$html   = '' === $items ? '' : '<dl>' . $items . '</dl>';

		$shop = self::ticket_shop( $event );
		if ( '' !== $shop['url'] ) {
			$html .= '<p class="et_event_tickets"><a class="et_form_link" href="' . $shop['url'] . '" rel="noopener noreferrer">' . esc_html( $shop['label'] ) . '</a></p>';
		}
		return '' === $html ? '' : self::section_wrap( 'et_event_facts', 'et_facts_h_', __( 'Good to know', 'evangtermine' ), $html, $event, $args );
	}

	/**
	 * Ticket shop of the event (input masks for concerts): the fields "Ticketshop" (address) and "Button" (its text).
	 *
	 * @param array $event Event.
	 * @return array array( 'url' => escaped address or empty, 'label' => text of the button )
	 */
	private static function ticket_shop( array $event ) {
		$text = static function ( $label ) use ( $event ) {
			foreach ( isset( $event['detail'] ) && is_array( $event['detail'] ) ? $event['detail'] : array() as $name => $value ) {
				if ( is_scalar( $value ) && Evangtermine_Eventfields::is_one_of( $name, array( $label ) ) ) {
					$value = trim( html_entity_decode( (string) preg_replace( '/<[^>]*>/', ' ', (string) $value ), ENT_QUOTES, 'UTF-8' ) );
					return Evangtermine_Eventfields::is_empty( $label, $value ) ? '' : $value;
				}
			}
			return '';
		};
		$url  = $text( 'Ticketshop' );
		return array(
			'url'   => 1 === preg_match( '#^https?://\S+$#i', $url ) ? esc_url( $url, array( 'http', 'https' ) ) : '',
			'label' => '' !== $text( 'Button' ) ? $text( 'Button' ) : __( 'Tickets', 'evangtermine' ),
		);
	}

	/**
	 * All fields the plugin does not know: organizers can name their own, so nothing is dropped.
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function details( array $event, array $args ) {
		$shop   = '' !== self::ticket_shop( $event )['url'];
		$fields = array();
		foreach ( self::group_fields( $args, Evangtermine_Eventfields::OTHER ) as $field ) {
			if ( ! $shop || ! Evangtermine_Eventfields::is_one_of( $field['label'], array( 'Ticketshop', 'Button' ) ) ) {
				$fields[] = $field;
			}
		}
		$html = self::terms( $fields );
		return '' === $html ? '' : self::section_wrap( 'et_event_more', 'et_more_h_', __( 'Further information', 'evangtermine' ), '<dl class="et_event_details">' . $html . '</dl>', $event, $args );
	}

	/**
	 * Lines of a card: a small label and the value. E-mail addresses and telephone numbers are links.
	 *
	 * @param array[] $fields Fields.
	 * @return string
	 */
	private static function card_lines( array $fields ) {
		$html = '';
		foreach ( $fields as $field ) {
			$plain = $field['plain'];
			$class = 'et_field';
			$typo  = ' noTypo'; // The plugin wp-typography would put special hyphens into addresses and numbers; copied, they do not work.
			$value = $field['html'];
			// The same rule as for the organiser: only plain addresses, see organiser_contact().
			if ( is_email( $plain ) && preg_match( '/^[A-Za-z0-9._%+@-]+$/', $plain ) ) {
				$class .= ' et_field_email';
				$value  = '<a href="mailto:' . antispambot( $plain, 1 ) . '">' . antispambot( $plain ) . '</a>';
			} elseif ( '' !== self::phone( $plain ) ) {
				$class .= ' et_field_phone';
				$value  = '<a href="' . esc_url( 'tel:' . self::phone( $plain ), array( 'tel' ) ) . '">' . esc_html( $plain ) . '</a>';
			} else {
				$typo = '';
			}
			$html .= '<div class="' . $class . '"><span class="et_field_label">' . esc_html( Evangtermine_Eventfields::title( rtrim( $field['label'], ': ' ) ) ) . ':</span> <div class="et_field_value' . $typo . '">' . $value . '</div></div>';
		}
		return $html;
	}

	/**
	 * Number to dial of a text that is nothing but one telephone number.
	 *
	 * @param string $text Text.
	 * @return string Empty for any other text, also for two numbers ("08322 1015 / 08322 1016"): a link can only call one.
	 */
	private static function phone( $text ) {
		if ( ! preg_match( '#^(?:\+|0)[0-9 ()/.\-]{4,24}$#', $text ) || preg_match( '#[0-9]{3,}\s*/\s*0[0-9]+.*[0-9]{3}|[0-9]\s+0[0-9]{2,}[ /\-]+[0-9]{3}#', $text ) ) {
			return '';
		}
		// "+49 (0)911 ...": the zero in brackets is not dialled after the country code.
		$number = preg_match( '/^(?:\+|00)/', $text ) ? str_replace( '(0)', '', $text ) : $text;
		$number = (string) preg_replace( '/[^0-9+]/', '', $number );
		return strlen( $number ) > 16 ? '' : $number; // At most 15 digits (E.164) and the plus.
	}

	/**
	 * Text of a piece of HTML for a comparison: without tags, spaces and the slash at the end of an address. The calendar
	 * separates the values of a list with commas in the structured fields and with semicolons in the `detail` block.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function comparable( $html ) {
		$text  = html_entity_decode( (string) preg_replace( '/<[^>]*>/', ' ', (string) $html ), ENT_QUOTES, 'UTF-8' );
		$short = preg_replace( '/[\s\x{00A0}]+/u', '', $text );
		return rtrim( str_replace( ';', ',', null === $short ? $text : $short ), '/' );
	}

	/**
	 * Whether a piece of HTML has a link to an address that the page does not show yet.
	 *
	 * @param string   $html  Filtered HTML.
	 * @param string[] $shown Texts that are shown, see comparable().
	 * @return bool
	 */
	private static function has_other_link( $html, array $shown ) {
		preg_match_all( '/<a\s[^>]*href=(["\'])(.*?)\1/is', $html, $found );
		return array() !== array_diff( array_map( array( __CLASS__, 'comparable' ), $found[2] ), $shown );
	}

	/**
	 * Links the web addresses in filtered HTML that has no links yet.
	 *
	 * @param string $html Filtered HTML.
	 * @return string
	 */
	private static function link_remote( $html ) {
		return 1 === preg_match( '/<a\s/i', $html ) ? $html : self::link_urls( $html );
	}

	/**
	 * Turns web addresses in escaped text into links. Only http(s); no e-mail addresses and no names without a protocol.
	 *
	 * @param string $html Escaped text, may contain tags (their attributes stay as they are), but no links.
	 * @return string
	 */
	private static function link_urls( $html ) {
		$parts = preg_split( '/(<[^>]*>)/', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( (array) $parts as $index => $part ) {
			if ( 0 !== $index % 2 ) {
				continue; // A tag.
			}
			$linked = preg_replace_callback(
				'~\bhttps?://(?:(?!&(?:quot|lt|gt|nbsp|#0?39);)[^\s<>"\'])+~iu',
				static function ( $found ) {
					$text = rtrim( $found[0], '.,:!?' );
					// "(https://example.org)", but not "https://example.org/Kirche_(Ort)".
					if ( ')' === substr( $text, -1 ) && substr_count( $text, ')' ) > substr_count( $text, '(' ) ) {
						$text = rtrim( $text, '.,:!?)' );
					}
					$url = esc_url( html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ), array( 'http', 'https' ) );
					return '' === $url ? $found[0] : '<a class="et_url" href="' . $url . '" rel="noopener noreferrer">' . $text . '</a>' . substr( $found[0], strlen( $text ) );
				},
				$part
			);
			// Null: the text is not valid UTF-8. It stays as it is.
			$parts[ $index ] = null === $linked ? $part : $linked;
		}
		return implode( '', (array) $parts );
	}

	/**
	 * HTML of the calendar: filtered, and images replaced by their alternative text. Their address is on the calendar
	 * server, which would get the IP address of the visitor. The images of the event and of the place come from the image
	 * proxy, so what is left here are pictograms such as "Rollstuhlgeeignet".
	 *
	 * @param mixed $value HTML.
	 * @return string
	 */
	private static function remote_html( $value ) {
		return (string) preg_replace_callback(
			'/<img\b[^>]*>/i',
			static function ( $tag ) {
				return preg_match( '/\salt=(["\'])(.*?)\1/is', $tag[0], $alt ) ? esc_html( $alt[2] ) : '';
			},
			Evangtermine_Kses::filter( $value )
		);
	}

	/**
	 * Contact person with the e-mail address as mailto link, then the person in charge and the parish office.
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function contact( array $event, array $args ) {
		$person = isset( $event['person'] ) && is_array( $event['person'] ) ? $event['person'] : array();
		$html   = '';
		if ( ! empty( $person['name'] ) ) {
			$html .= '<p class="et_contact_name">' . esc_html( $person['name'] ) . '</p>';
		}
		if ( ! empty( $person['email'] ) && is_email( $person['email'] ) ) {
			$html .= '<p class="et_contact_email noTypo"><a href="' . esc_url( 'mailto:' . $person['email'], array( 'mailto' ) ) . '">' . esc_html( $person['email'] ) . '</a></p>';
		}
		if ( ! empty( $person['contact'] ) ) {
			$html .= '<p class="et_contact_text">' . self::link_urls( self::text( $person['contact'] ) ) . '</p>';
		}
		$html .= self::card_lines( Evangtermine_Eventfields::sort( self::group_fields( $args, Evangtermine_Eventfields::CONTACT ), Evangtermine_Eventfields::CONTACT ) );
		if ( '' === $html ) {
			return '';
		}
		return self::section_wrap( 'et_event_contact', 'et_contact_h_', __( 'Contact', 'evangtermine' ), $html, $event, $args );
	}

	/**
	 * Compact organiser block ("Published by"): name, description and exactly one contact line (issue #130).
	 *
	 * Contact fallback: web address, else e-mail (mailto link, obfuscated with antispambot()), else the free contact
	 * text (escaped, line breaks kept, no auto-linking). Not shown: address, internal data, image and the technical
	 * `[vid: ... - id ...]` line. The block is left out without a name.
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function organiser( array $event, array $args ) {
		$html = self::organiser_lines( isset( $event['organiser'] ) && is_array( $event['organiser'] ) ? $event['organiser'] : array() );
		if ( '' === $html ) {
			return '';
		}
		// A taken-over event: the organizer of the site follows (D51).
		if ( ! empty( $args['second_organiser'] ) && is_array( $args['second_organiser'] ) ) {
			$html .= self::organiser_lines( $args['second_organiser'] );
		}
		return self::section_wrap( 'et_event_organiser', 'et_organiser_h_', __( 'Published by:', 'evangtermine' ), $html, $event, $args );
	}

	/**
	 * Name, description and contact line of one organiser.
	 *
	 * @param array $org Organiser array of the model.
	 * @return string HTML, empty without a name.
	 */
	private static function organiser_lines( array $org ) {
		$name = self::val( $org, 'name' );
		if ( '' === $name ) {
			return '';
		}
		$html = '<p class="et_organiser_name"><strong>' . esc_html( $name ) . '</strong></p>';
		if ( '' !== self::val( $org, 'description' ) ) {
			$html .= '<p class="et_organiser_description">' . self::text( $org['description'] ) . '</p>';
		}
		$line = self::organiser_contact( $org );
		if ( '' !== $line ) {
			$html .= '<p class="et_organiser_contact">' . $line . '</p>';
		}
		return $html;
	}

	/**
	 * The one contact line of the organiser: the first of web address, e-mail, contact text that is usable.
	 *
	 * An unusable value (not an http(s) URL, not an e-mail address) falls through to the next one.
	 *
	 * @param array $org Organiser array of the model.
	 * @return string HTML, empty if there is no contact line.
	 */
	private static function organiser_contact( array $org ) {
		$url = esc_url( self::val( $org, 'url' ), array( 'http', 'https' ) );
		if ( '' !== $url ) {
			return '<a href="' . $url . '" rel="noopener noreferrer">' . esc_html( rtrim( self::val( $org, 'url' ), '/' ) ) . '</a>';
		}
		$email = self::val( $org, 'email' );
		// is_email() also allows characters (& and ') that antispambot() would hand on raw: keep to the plain ones.
		if ( '' !== $email && is_email( $email ) && preg_match( '/^[A-Za-z0-9._%+@-]+$/', $email ) ) {
			return '<a class="noTypo" href="mailto:' . antispambot( $email, 1 ) . '">' . antispambot( $email ) . '</a>';
		}
		$contact = self::val( $org, 'contact' );
		return '' !== $contact ? self::text( $contact ) : '';
	}

	/**
	 * Web link of the event.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function link( array $event ) {
		$url = esc_url( self::val( $event, 'link' ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			return '';
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$text = is_string( $host ) && '' !== $host ? $host : $url;
		return '<p class="et_event_link"><span class="et_label">' . esc_html__( 'Web:', 'evangtermine' ) . '</span> <a href="' . $url . '" rel="noopener noreferrer">' . esc_html( $text ) . '</a></p>';
	}

	/**
	 * Button to the web form of the event (registration, feedback, poll) on the calendar host, with the label of the
	 * organizer. Also for past events: the form may ask for feedback; whether it is still open is up to the calendar.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function form( array $event ) {
		$form = isset( $event['form'] ) && is_array( $event['form'] ) ? $event['form'] : array();
		$id   = self::val( $form, 'id' );
		if ( ! preg_match( '/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/iD', $id ) ) {
			return '';
		}
		$settings = new Evangtermine_Query();
		$base     = $settings->getRemoteBaseUrl();
		if ( '' === $base ) {
			return '';
		}
		$label = self::val( $form, 'label' );
		return '<p class="et_event_form"><a class="et_form_link" href="' . esc_url( $base . '/webformular/input/liste/' . $id, array( 'http', 'https' ) ) . '" rel="noopener noreferrer">'
			. esc_html( '' !== $label ? $label : __( 'Open the web form', 'evangtermine' ) ) . '</a></p>';
	}

	/**
	 * Category, target group, accessibility, language and the further classification of the input mask. Not the channels: they are keywords to filter events by, not for visitors.
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function meta( array $event, array $args ) {
		// A list of pairs, not label => value: two labels that translate to the same text must not collapse.
		$people = self::val( $event, 'people' );
		$rows   = array(
			array( __( 'Category', 'evangtermine' ), self::val( $event, 'type' ) ),
			array( __( 'Target group', 'evangtermine' ), Evangtermine_Eventfields::is_everybody( $people ) ? '' : $people ), // Everybody: nothing to say.
			array( __( 'Accessibility', 'evangtermine' ), self::val( $event, 'access' ) ),
			// German is what a visitor expects.
			array( __( 'Language', 'evangtermine' ), 'deutsch' === strtolower( self::val( $event, 'language' ) ) ? '' : self::val( $event, 'language' ) ),
		);
		$html = '';
		foreach ( $rows as $row ) {
			// "keine Angabe": the calendar's word for no value.
			if ( ! in_array( strtolower( trim( (string) $row[1] ) ), array( '', 'keine angabe' ), true ) ) {
				$html .= '<dt>' . esc_html( $row[0] ) . '</dt><dd>' . esc_html( $row[1] ) . '</dd>';
			}
		}
		$html .= self::terms( self::group_fields( $args, Evangtermine_Eventfields::ABOUT ) );
		return '' === $html ? '' : '<dl class="et_event_meta">' . $html . '</dl>';
	}

	/**
	 * Link to the local iCal file and print button. Print is hidden on small screens by the stylesheet (class `et_hide_mobile`); the
	 * button only triggers window.print(), it carries no content, so hiding it hides nothing.
	 *
	 * @param array $event Event.
	 * @param array $args  Arguments.
	 * @return string
	 */
	private static function actions( array $event, array $args ) {
		$html = '';
		if ( '' !== (string) $args['ical_url'] ) {
			$html .= '<a class="et_ical" href="' . esc_url( $args['ical_url'] ) . '">' . esc_html__( 'Add to calendar (iCal)', 'evangtermine' ) . '<span class="screen-reader-text"> (' . esc_html( self::val( $event, 'title' ) ) . ')</span></a>';
		}
		if ( '' !== (string) $args['url'] ) {
			// Hidden until the script finds the share menu of a phone or tablet.
			$html .= '<button type="button" class="et_share" data-et-share="' . esc_url( $args['url'] ) . '">' . esc_html__( 'Share', 'evangtermine' ) . '</button>';
		}
		// The button needs JavaScript, which AMP removes.
		if ( ! empty( $args['print'] ) && ! Evangtermine_Query::isAmpRequest() ) {
			$html .= '<button type="button" class="et_print et_hide_mobile" data-et-print>' . esc_html__( 'Print', 'evangtermine' ) . '</button>';
		}
		return '' === $html ? '' : '<p class="et_event_actions">' . $html . '</p>';
	}

	/**
	 * Wraps already escaped content in a labelled section with a heading one level below the title.
	 *
	 * @param string $class   CSS class.
	 * @param string $id_base Prefix of the heading id.
	 * @param string $label   Heading text (not escaped yet).
	 * @param string $html    Content.
	 * @param array  $event   Event.
	 * @param array  $args    Arguments.
	 * @return string
	 */
	private static function section_wrap( $class, $id_base, $label, $html, array $event, array $args ) {
		$level = min( 6, max( 1, (int) $args['title_level'] ) + 1 );
		$id    = esc_attr( $id_base . preg_replace( '/[^0-9]/', '', (string) $event['id'] ) );
		return '<section class="' . esc_attr( $class ) . '" aria-labelledby="' . $id . '"><h' . $level . ' class="et_event_heading" id="' . $id . '">' . esc_html( $label ) . '</h' . $level . '>' . $html . '</section>';
	}

	/**
	 * Escaped plain text with line breaks.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function text( $text ) {
		return nl2br( esc_html( str_replace( array( "\r\n", "\r" ), "\n", trim( (string) $text ) ) ) );
	}

	/**
	 * Escaped plain text as paragraphs (blank line = new paragraph).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function paragraphs( $text ) {
		$text   = str_replace( array( "\r\n", "\r" ), "\n", trim( (string) $text ) );
		$result = '';
		foreach ( preg_split( '/\n{2,}/', $text ) as $paragraph ) {
			if ( '' !== trim( $paragraph ) ) {
				$result .= '<p>' . nl2br( esc_html( trim( $paragraph ) ) ) . '</p>';
			}
		}
		return $result;
	}

	/**
	 * Parses an RFC 3339 date.
	 *
	 * @param string $value Value.
	 * @return DateTimeImmutable|null
	 */
	private static function parse_date( $value ) {
		if ( '' === $value ) {
			return null;
		}
		try {
			return new DateTimeImmutable( $value );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Id of the title element (target of aria-labelledby).
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function title_id( array $event ) {
		return 'et_event_title_' . preg_replace( '/[^0-9]/', '', (string) $event['id'] );
	}

	/**
	 * String value of a key of the event, empty if missing.
	 *
	 * @param array  $event Event.
	 * @param string $key   Key.
	 * @return string
	 */
	private static function val( array $event, $key ) {
		return ( isset( $event[ $key ] ) && is_scalar( $event[ $key ] ) ) ? trim( (string) $event[ $key ] ) : '';
	}
}
