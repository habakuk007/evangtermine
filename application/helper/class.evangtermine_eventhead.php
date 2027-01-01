<?php
/**
 * Head output of an event page: meta description, Open Graph, Twitter card and JSON-LD (issue #113).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the SEO values of one event from the normalised event (Evangtermine_Eventmodel) and the page context. It
 * registers no hook: Evangtermine_Seo prints render() without an SEO plugin and hands the values of build() to Yoast SEO or
 * Rank Math.
 *
 * Context keys: `url` (own URL of the event page, required for og:url and JSON-LD), `site_name`, `trail` (breadcrumb
 * crumbs before the event: list of `array( 'name', 'url' )`: home and the parent pages of the base page),
 * `cancelled` (bool, #126).
 *
 * Escaping: text goes through esc_attr(), URLs through esc_url() (http/https only), JSON-LD through
 * Evangtermine_Jsonld::script(). The remote values are never printed unescaped.
 */
class Evangtermine_Eventhead {

	const DESCRIPTION_LENGTH = 160;

	/**
	 * Builds all values. Does not check the event: callers that do not use render() must skip events without ID or title.
	 *
	 * @param array $event   Normalised event.
	 * @param array $context Page context, see the class comment.
	 * @return array {
	 *     @type string $title       Document title (the event title; the theme adds the site name).
	 *     @type string $description Meta description in own wording: date, place, organiser, then the text.
	 *     @type array  $meta        List of `array( 'attr' => 'name'|'property', 'key' => string, 'content' => string )`.
	 *     @type array  $jsonld      Nodes without @context: `event`, `breadcrumb` (empty arrays if not available).
	 * }
	 */
	public static function build( array $event, array $context = array() ) {
		$context = self::with_defaults( $context );
		$title   = self::val( $event, 'title' );
		$url     = Evangtermine_Jsonld::web_url( $context['url'] );
		$desc    = self::description( $event );

		$event_node = Evangtermine_Jsonld::event( $event, $url, array( 'cancelled' => ! empty( $context['cancelled'] ) ) );
		$crumb_node = $event_node ? Evangtermine_Jsonld::breadcrumb( is_array( $context['trail'] ) ? $context['trail'] : array(), $event, $url ) : array();

		$values = array(
			'title'       => $title,
			'description' => $desc,
			'meta'        => self::meta( $title, $desc, $event, $context ),
			'jsonld'      => array(
				'event'      => $event_node,
				'breadcrumb' => $crumb_node,
			),
		);

		/**
		 * Filters the SEO values of an event page.
		 *
		 * @param array $values  Title, description, meta tags and JSON-LD nodes.
		 * @param array $event   Normalised event.
		 * @param array $context Page context.
		 */
		$filtered = apply_filters( 'evangtermine_event_head', $values, $event, $context );
		return is_array( $filtered ) ? $filtered : $values;
	}

	/**
	 * The same values for the page of a series. No Event node: search engines want it only on pages about a single event (D75).
	 *
	 * @param array $series  Series, see Evangtermine_Series.
	 * @param array $event   Normalised event that gives the page its content.
	 * @param array $context Page context, see the class comment.
	 * @return array As in build(); `event` in `jsonld` is empty. Also `crumb`: title without "all dates", for the breadcrumb.
	 */
	public static function build_series( array $series, array $event, array $context = array() ) {
		$context = self::with_defaults( $context );
		// The pages of the dates have the title alone: both in one list of search results must be told apart.
		$title  = Evangtermine_Seriespage::page_title( $series );
		$desc   = self::series_description( $series, $event );
		$values = array(
			'crumb'       => self::val( $series, 'title' ),
			'title'       => $title,
			'description' => $desc,
			'meta'        => self::meta( $title, $desc, $event, $context ),
			'jsonld'      => array(
				'event'      => array(),
				'breadcrumb' => Evangtermine_Jsonld::breadcrumb( is_array( $context['trail'] ) ? $context['trail'] : array(), array( 'title' => self::val( $series, 'title' ) ), Evangtermine_Jsonld::web_url( $context['url'] ) ),
			),
		);

		/**
		 * Filters the meta tags and structured data of the page of a series.
		 *
		 * @param array $values  Values as for `evangtermine_event_head`, and `crumb` (last entry of the breadcrumb).
		 * @param array $series  Series, see Evangtermine_Series.
		 * @param array $context Page context.
		 */
		$filtered = apply_filters( 'evangtermine_series_head', $values, $series, $context );
		return is_array( $filtered ) ? $filtered : $values;
	}

	/**
	 * Context with its defaults.
	 *
	 * @param array $context Page context.
	 * @return array
	 */
	private static function with_defaults( array $context ) {
		return array_merge(
			array(
				'url'       => '',
				'site_name' => '',
				'trail'     => array(),
				'cancelled' => false,
			),
			$context
		);
	}

	/**
	 * Meta description, Open Graph and Twitter card.
	 *
	 * @param string $title   Title.
	 * @param string $desc    Description.
	 * @param array  $event   Event with the image.
	 * @param array  $context Page context.
	 * @return array[] Tags, see build().
	 */
	private static function meta( $title, $desc, array $event, array $context ) {
		$url   = Evangtermine_Jsonld::web_url( $context['url'] );
		$image = self::first_image( $event );
		$alt   = '' !== $image ? self::image_alt( $event ) : '';

		$meta   = array();
		$meta[] = self::tag( 'name', 'description', $desc );
		// `article` on purpose: an event page is a content page of the site (`website` is meant for the home page).
		$meta[] = self::tag( 'property', 'og:type', 'article' );
		$meta[] = self::tag( 'property', 'og:title', $title );
		$meta[] = self::tag( 'property', 'og:description', $desc );
		$meta[] = self::tag( 'property', 'og:url', $url );
		$meta[] = self::tag( 'property', 'og:site_name', is_scalar( $context['site_name'] ) ? trim( (string) $context['site_name'] ) : '' );
		$meta[] = self::tag( 'property', 'og:image', $image );
		$meta[] = self::tag( 'property', 'og:image:alt', $alt );
		$meta[] = self::tag( 'name', 'twitter:card', '' !== $image ? 'summary_large_image' : 'summary' );
		$meta[] = self::tag( 'name', 'twitter:title', $title );
		$meta[] = self::tag( 'name', 'twitter:description', $desc );
		$meta[] = self::tag( 'name', 'twitter:image', $image );
		$meta[] = self::tag( 'name', 'twitter:image:alt', $alt );
		return array_values( array_filter( $meta ) );
	}

	/**
	 * Markup for wp_head: meta tags and the JSON-LD blocks. Empty if the event has no ID or title.
	 *
	 * @param array $event   Normalised event.
	 * @param array $context Page context, see the class comment.
	 * @return string HTML, safe to print as it is.
	 */
	public static function render( array $event, array $context = array() ) {
		if ( empty( $event['id'] ) || '' === self::val( $event, 'title' ) ) {
			return '';
		}
		return self::html( self::build( $event, $context ) );
	}

	/**
	 * Markup of the values.
	 *
	 * @param array $values Values, see build(). Not trusted: they went through a filter.
	 * @return string HTML, safe to print as it is.
	 */
	public static function html( array $values ) {
		$html   = '';
		$meta   = isset( $values['meta'] ) && is_array( $values['meta'] ) ? $values['meta'] : array();
		$jsonld = isset( $values['jsonld'] ) && is_array( $values['jsonld'] ) ? $values['jsonld'] : array();
		foreach ( $meta as $tag ) {
			if ( ! is_array( $tag ) || ! isset( $tag['attr'], $tag['key'], $tag['content'] ) || ! is_scalar( $tag['key'] ) || ! is_scalar( $tag['content'] ) ) {
				continue;
			}
			$attr  = 'property' === $tag['attr'] ? 'property' : 'name';
			$html .= '<meta ' . $attr . '="' . esc_attr( $tag['key'] ) . '" content="' . self::escape_content( $tag ) . '" />' . "\n";
		}
		foreach ( $jsonld as $node ) {
			if ( is_array( $node ) ) {
				$script = Evangtermine_Jsonld::script( $node );
				if ( '' !== $script ) {
					$html .= $script . "\n";
				}
			}
		}
		return $html;
	}

	/**
	 * Meta description in own wording, not the text of the remote page: when and where, who organises, then the start of
	 * the description. About 160 characters.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	public static function description( array $event ) {
		$parts = array();
		$date  = Evangtermine_Eventmodel::date_with_year( $event );
		if ( '' === $date ) {
			$date = self::val( $event, 'start_date' );
		}
		if ( '' !== $date ) {
			$parts[] = $date;
		}
		$place = isset( $event['place'] ) && is_array( $event['place'] ) ? $event['place'] : array();
		$where = array_filter( array( self::val( $place, 'name' ), self::val( $place, 'city' ) ), 'strlen' );
		if ( $where ) {
			/* translators: %s: place of the event, for example "Christuskirche, Augsburg" */
			$parts[] = sprintf( __( 'in %s', 'evangtermine' ), implode( ', ', $where ) );
		}
		return self::join_description( $parts, $event );
	}

	/**
	 * Meta description of a series: the next date with its place, who organises, then the start of the description.
	 *
	 * @param array $series Series.
	 * @param array $event  Event that gives the page its content.
	 * @return string
	 */
	private static function series_description( array $series, array $event ) {
		$parts = array();
		if ( ! empty( $series['coming'] ) ) {
			$next = $series['coming'][0];
			/* translators: %s: date, for example "Monday, 11 January 2027, 19:30" */
			$parts[] = sprintf( __( 'Next date: %s', 'evangtermine' ), Evangtermine_Eventdetail::date_text( $next ) ) . Evangtermine_Eventdetail::differing_title( $next, self::val( $series, 'title' ) );
			$where   = Evangtermine_Eventdetail::place_text( $next );
			if ( '' !== $where ) {
				/* translators: %s: place of the event, for example "Christuskirche, Augsburg" */
				$parts[] = sprintf( __( 'in %s', 'evangtermine' ), $where );
			}
		}
		return self::join_description( $parts, $event );
	}

	/**
	 * Adds organiser and description of the event to the first parts of a meta description and shortens it.
	 *
	 * @param string[] $parts Date and place.
	 * @param array    $event Event.
	 * @return string
	 */
	private static function join_description( array $parts, array $event ) {
		$org = isset( $event['organiser'] ) && is_array( $event['organiser'] ) ? self::val( $event['organiser'], 'name' ) : '';
		if ( '' !== $org ) {
			/* translators: %s: name of the organiser (parish) */
			$parts[] = sprintf( __( 'Organiser: %s', 'evangtermine' ), $org );
		}
		$text = Evangtermine_Jsonld::description( $event, 1000 );
		$head = implode( ' · ', $parts );
		if ( '' !== $head && '' !== $text ) {
			$head .= ' – ';
		}
		return Evangtermine_Jsonld::shorten( Evangtermine_Jsonld::plain( $head . $text ), self::DESCRIPTION_LENGTH );
	}

	/**
	 * Image for og:image and the Twitter card: the large variant through the image proxy, empty if there is none.
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function first_image( array $event ) {
		$urls = Evangtermine_Jsonld::images( $event );
		return $urls ? $urls[0] : '';
	}

	/**
	 * Alt text of the event image (falls back to the title).
	 *
	 * @param array $event Event.
	 * @return string
	 */
	private static function image_alt( array $event ) {
		$alt = isset( $event['image']['alt'] ) && is_scalar( $event['image']['alt'] ) ? trim( (string) $event['image']['alt'] ) : '';
		return Evangtermine_Jsonld::shorten( Evangtermine_Jsonld::plain( '' !== $alt ? $alt : self::val( $event, 'title' ) ), 420 );
	}

	/**
	 * One tag entry, or null without content.
	 *
	 * @param string $attr    `name` or `property`.
	 * @param string $key     Tag name.
	 * @param string $content Content.
	 * @return array|null
	 */
	private static function tag( $attr, $key, $content ) {
		$content = trim( (string) $content );
		if ( '' === $content ) {
			return null;
		}
		return array(
			'attr'    => $attr,
			'key'     => $key,
			'content' => $content,
		);
	}

	/**
	 * Escaped content of a tag: URL tags through esc_url(), everything else through esc_attr().
	 *
	 * @param array $tag Tag entry.
	 * @return string
	 */
	private static function escape_content( array $tag ) {
		$content = (string) $tag['content'];
		if ( in_array( $tag['key'], array( 'og:url', 'og:image', 'twitter:image' ), true ) ) {
			return esc_url( $content, array( 'http', 'https' ) );
		}
		return esc_attr( $content );
	}

	/**
	 * String value of a key, empty if missing or not scalar.
	 *
	 * @param array  $data Array.
	 * @param string $key  Key.
	 * @return string
	 */
	private static function val( array $data, $key ) {
		return ( isset( $data[ $key ] ) && is_scalar( $data[ $key ] ) ) ? trim( (string) $data[ $key ] ) : '';
	}
}
