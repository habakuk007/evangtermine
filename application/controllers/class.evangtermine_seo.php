<?php
/**
 * SEO output of the event pages with WordPress core, Yoast SEO and Rank Math, and `noindex` (issues #113, #114).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * On an event URL WordPress renders the base page, so an SEO plugin would print the title, canonical and structured data of
 * the base page for every event. This class replaces them with the values of the event (Evangtermine_Eventhead).
 *
 * The filters for the values are only added on a request for an event page that answers 200; no other page is touched. The
 * only exception is `noindex` for the base page without an event and for lists with an active filter.
 */
class Evangtermine_Seo {

	const DISMISS_ACTION = 'et_dismiss_seo_notice';
	const NOTICE_OPTION  = 'evangtermine_seo_notice_dismissed';

	// Setting: whether search engines may index the pages of internal events (D49).
	const INTERNAL_OPTION  = 'evangtermine_internal_robots';
	const INTERNAL_NOINDEX = 'noindex';
	const INTERNAL_INDEX   = 'index';

	const YOAST     = 'yoast';
	const RANK_MATH = 'rankmath';

	// SEO plugins that print their own title, canonical or robots tag: key => array( name, constant that they define ).
	const PLUGINS = array(
		self::YOAST     => array( 'Yoast SEO', 'WPSEO_VERSION' ),
		self::RANK_MATH => array( 'Rank Math SEO', 'RANK_MATH_VERSION' ),
		'aioseo'        => array( 'All in One SEO', 'AIOSEO_VERSION' ),
		'seopress'      => array( 'SEOPress', 'SEOPRESS_VERSION' ),
		'tsf'           => array( 'The SEO Framework', 'THE_SEO_FRAMEWORK_VERSION' ),
		'smartcrawl'    => array( 'SmartCrawl', 'SMARTCRAWL_VERSION' ),
		'slimseo'       => array( 'Slim SEO', 'SLIM_SEO_VER' ),
		'squirrly'      => array( 'Squirrly SEO', 'SQ_VERSION' ),
	);

	const SUPPORTED = array( self::YOAST, self::RANK_MATH );

	/**
	 * Values of the current event page (see Evangtermine_Eventhead::build()) plus `url`, `trail` and `base`.
	 *
	 * @var array|null
	 */
	private static $head = null;

	/**
	 * Whether the SEO plugin has taken the structured data of the event into the head of the page. Yoast SEO and Rank Math
	 * build their graph only to print it at once; a plugin that removes the printed script afterwards would not be noticed.
	 *
	 * @var bool
	 */
	private static $has_graph = false;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'evangtermine_event_page', array( __CLASS__, 'on_event_page' ), 10, 2 );
		add_action( 'evangtermine_series_page', array( __CLASS__, 'on_series_page' ), 10, 2 );
		// After the redirects and the status of the event pages (priority 1).
		add_action( 'template_redirect', array( __CLASS__, 'send_noindex_header' ), 20 );

		// WordPress core and the plugins that build on its filter. All in One SEO and Rank Math remove its callbacks, so
		// every plugin also gets its own filter.
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 100 );
		add_filter( 'wpseo_robots_array', array( __CLASS__, 'robots_yoast' ), 100 );
		add_filter( 'rank_math/frontend/robots', array( __CLASS__, 'robots_values' ), 100 );
		add_filter( 'aioseo_robots_meta', array( __CLASS__, 'robots_values' ), 100 );
		add_filter( 'the_seo_framework_robots_meta_array', array( __CLASS__, 'robots_values' ), 100 );
		add_filter( 'seopress_titles_robots_attrs', array( __CLASS__, 'robots_list' ), 100 );

		if ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'show_notice' ) );
			add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'dismiss' ) );
		}
	}

	/**
	 * Active SEO plugins.
	 *
	 * @return string[] Key => name.
	 */
	public static function active_plugins() {
		$active = array();
		foreach ( self::PLUGINS as $key => $plugin ) {
			if ( defined( $plugin[1] ) ) {
				$active[ $key ] = $plugin[0];
			}
		}
		// Rank Math prints nothing on the site before its setup is done: then the plugin prints its own tags.
		if ( isset( $active[ self::RANK_MATH ] ) && ! is_admin() && ! class_exists( 'RankMath\Frontend\Frontend', false ) ) {
			unset( $active[ self::RANK_MATH ] );
		}
		/**
		 * Filters the detected SEO plugins. An entry with a key other than `yoast` and `rankmath` counts as not supported.
		 *
		 * @param string[] $active Key => name.
		 */
		$filtered = apply_filters( 'evangtermine_seo_plugins', $active );
		return is_array( $filtered ) ? $filtered : $active;
	}

	/**
	 * Active SEO plugins that the event pages do not support.
	 *
	 * @return string[] Key => name.
	 */
	public static function unsupported_plugins() {
		return array_diff_key( self::active_plugins(), array_flip( self::SUPPORTED ) );
	}

	/**
	 * Whether search engines may index the pages of events entered as internal. Any value but `index` means no.
	 *
	 * @return bool
	 */
	public static function index_internal() {
		return self::INTERNAL_INDEX === get_option( self::INTERNAL_OPTION );
	}

	/**
	 * Whether the current page must not be indexed: the base page without an event, a list with an active filter or search,
	 * the page of an internal event or series (setting), and every event page while an unsupported SEO plugin is active (it prints the
	 * canonical of the base page).
	 *
	 * @return bool
	 */
	public static function is_noindex() {
		if ( Evangtermine_Eventpage::is_empty_base_page() || Evangtermine_Filters::is_filtered_list() ) {
			return true;
		}
		$current = Evangtermine_Eventpage::get_current();
		// The page of a series has the same rules: `event` is the one that gives it its content.
		$current = null === $current ? Evangtermine_Seriespage::get_current() : $current;
		if ( null !== $current && ! empty( $current['event']['internal'] ) && ! self::index_internal() ) {
			return true;
		}
		// Without a title there are no values for the head (see on_event_page()), so an SEO plugin would describe the base page.
		return null !== $current && ( ! empty( self::unsupported_plugins() ) || '' === (string) $current['event']['title'] );
	}

	/**
	 * Sends the header `X-Robots-Tag`: it works whatever a plugin does with the robots tag.
	 *
	 * @return void
	 */
	public static function send_noindex_header() {
		if ( ! headers_sent() && self::is_noindex() ) {
			// Added to a header that is already there, which can be stricter (`nofollow`).
			header( 'X-Robots-Tag: noindex, follow', false );
		}
	}

	/**
	 * Robots directives of WordPress core (directive => value).
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		if ( is_array( $robots ) && self::is_noindex() ) {
			unset( $robots['index'], $robots['max-image-preview'], $robots['max-snippet'], $robots['max-video-preview'] );
			$robots['noindex'] = true;
			if ( empty( $robots['nofollow'] ) ) {
				$robots['follow'] = true;
			}
		}
		return $robots;
	}

	/**
	 * Robots directives of Yoast SEO (`index` => 'index' or 'noindex', ...).
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots_yoast( $robots ) {
		if ( is_array( $robots ) && self::is_noindex() ) {
			return array(
				'index'  => 'noindex',
				'follow' => isset( $robots['follow'] ) && 'nofollow' === $robots['follow'] ? 'nofollow' : 'follow',
			);
		}
		return $robots;
	}

	/**
	 * Robots directives as directive => text (Rank Math, All in One SEO, The SEO Framework).
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots_values( $robots ) {
		if ( is_array( $robots ) && self::is_noindex() ) {
			$follow = in_array( 'nofollow', $robots, true ) ? 'nofollow' : 'follow';
			return array(
				// Rank Math names the entry `index`, the other two `noindex`; only the values are printed.
				'noindex' => 'noindex',
				$follow   => $follow,
			);
		}
		return $robots;
	}

	/**
	 * Robots directives as a plain list (SEOPress).
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots_list( $robots ) {
		return is_array( $robots ) && self::is_noindex() ? array_values( self::robots_values( $robots ) ) : $robots;
	}

	/**
	 * Hook evangtermine_event_page: builds the values and connects them to core or to the active SEO plugin.
	 *
	 * @param array $event   Normalised event.
	 * @param array $context Context of the event page (`url`).
	 * @return void
	 */
	public static function on_event_page( $event, $context ) {
		// An unsupported plugin prints its own tags: a second set would contradict them. The page is `noindex` then.
		if ( ! empty( self::unsupported_plugins() ) || empty( $event['id'] ) || '' === (string) $event['title'] ) {
			return;
		}
		self::connect( Evangtermine_Eventhead::build( $event, self::head_context( $context['url'] ) ), (string) $event['title'], $context['url'] );
	}

	/**
	 * Hook evangtermine_series_page: the same for the page of a series.
	 *
	 * @param array $series  Series, see Evangtermine_Series.
	 * @param array $context Context of the page (`url`, `event`).
	 * @return void
	 */
	public static function on_series_page( $series, $context ) {
		if ( ! empty( self::unsupported_plugins() ) || '' === (string) $series['title'] ) {
			return;
		}
		self::connect( Evangtermine_Eventhead::build_series( $series, $context['event'], self::head_context( $context['url'] ) ), (string) $series['title'], $context['url'] );
	}

	/**
	 * Page context for Evangtermine_Eventhead.
	 *
	 * @param string $url Address of the page.
	 * @return array
	 */
	private static function head_context( $url ) {
		return array(
			'url'       => $url,
			'site_name' => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'trail'     => self::trail(),
		);
	}

	/**
	 * Hands the values over to core or to the active SEO plugin.
	 *
	 * @param array  $values Values, see Evangtermine_Eventhead::build().
	 * @param string $title  Title if the values have none.
	 * @param string $url    Address of the page.
	 * @return void
	 */
	private static function connect( array $values, $title, $url ) {
		self::quiet_other_plugins();
		$active = self::active_plugins();
		if ( empty( $active ) ) {
			add_action(
				'wp_head',
				static function () use ( $values ) {
					echo Evangtermine_Eventhead::html( $values ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in html().
				},
				1
			);
			return;
		}
		self::$has_graph = false;
		self::$head      = array_merge(
			// The filter `evangtermine_event_head` can leave out entries.
			array(
				'title'       => $title,
				'description' => '',
				'meta'        => array(),
				'jsonld'      => array(),
			),
			$values,
			array(
				'crumb' => isset( $values['crumb'] ) && is_string( $values['crumb'] ) ? $values['crumb'] : ( isset( $values['title'] ) ? $values['title'] : $title ),
				'url'   => $url,
				'base'  => (string) get_permalink( Evangtermine_Basepage::page_id() ),
			)
		);
		// After the output of the SEO plugins.
		add_action( 'wp_head', array( __CLASS__, 'print_missing_schema' ), 100 );
		if ( isset( $active[ self::YOAST ] ) ) {
			self::connect_yoast();
		}
		if ( isset( $active[ self::RANK_MATH ] ) ) {
			self::connect_rank_math();
		}
	}

	/**
	 * Other plugins that describe the base page on an event page, next to the output of an SEO plugin or our own (#303).
	 *
	 * @return void
	 */
	private static function quiet_other_plugins() {
		// Jetpack and Jetpack Social: a second set of og tags. Jetpack has added its action before this point.
		add_filter( 'jetpack_enable_open_graph', '__return_false', 100 );
		remove_action( 'wp_head', 'jetpack_og_tags' );
		// Schema & Structured Data for WP: its breadcrumb ends at the base page, the one of the event page is printed anyway.
		add_filter( 'saswp_modify_breadcrumb_output', '__return_empty_array', 100 );
	}

	/**
	 * Prints the structured data of the event if the SEO plugin did not: its output can be switched off, by a setting or by
	 * a plugin with its own structured data, for example Schema & Structured Data for WP (#303).
	 *
	 * @return void
	 */
	public static function print_missing_schema() {
		if ( self::$has_graph || empty( self::$head['jsonld'] ) || ! is_array( self::$head['jsonld'] ) ) {
			return;
		}
		foreach ( self::$head['jsonld'] as $node ) {
			if ( is_array( $node ) && ! empty( $node ) ) {
				echo Evangtermine_Jsonld::script( $node ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Encoded for a script element in script().
			}
		}
	}

	/**
	 * Breadcrumb before the event: home and the parent pages of the base page (D15). The base page itself is left out:
	 * without an event it is `noindex`.
	 *
	 * @return array[] Each: array( 'name' => string, 'url' => string ).
	 */
	public static function trail() {
		$trail = array(
			array(
				'name' => __( 'Home', 'evangtermine' ),
				'url'  => home_url( '/' ),
			),
		);
		foreach ( array_reverse( (array) get_post_ancestors( Evangtermine_Basepage::page_id() ) ) as $id ) {
			$url = get_permalink( (int) $id );
			if ( is_string( $url ) && 'publish' === get_post_status( (int) $id ) ) {
				$trail[] = array(
					'name' => Evangtermine_Jsonld::plain( get_the_title( (int) $id ) ),
					'url'  => $url,
				);
			}
		}
		return $trail;
	}

	/**
	 * Content of a meta tag of the event.
	 *
	 * @param string $key Name or property, e.g. `og:image`.
	 * @return string Empty if the event has no such value.
	 */
	private static function meta( $key ) {
		foreach ( (array) self::$head['meta'] as $tag ) {
			if ( isset( $tag['key'], $tag['content'] ) && $key === $tag['key'] ) {
				return (string) $tag['content'];
			}
		}
		return '';
	}

	/**
	 * Adds a filter that returns a fixed value.
	 *
	 * @param string $hook  Filter.
	 * @param mixed  $value Value.
	 * @return void
	 */
	private static function fix( $hook, $value ) {
		add_filter(
			$hook,
			static function () use ( $value ) {
				return $value;
			},
			100
		);
	}

	/**
	 * Title of the document with the name of the site, like the SEO plugins print it.
	 *
	 * @return string
	 */
	private static function full_title() {
		/** This filter is documented in wp-includes/general-template.php */
		$separator = (string) apply_filters( 'document_title_separator', '-' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter of WordPress core.
		return implode( ' ' . $separator . ' ', array_filter( array( self::$head['title'], wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ), 'strlen' ) );
	}

	/**
	 * Values for Yoast SEO.
	 *
	 * @return void
	 */
	private static function connect_yoast() {
		self::fix( 'wpseo_title', self::full_title() );
		self::fix( 'wpseo_metadesc', self::$head['description'] );
		self::fix( 'wpseo_canonical', self::$head['url'] );
		self::fix( 'wpseo_opengraph_type', 'article' );
		self::fix( 'wpseo_opengraph_title', self::$head['title'] );
		self::fix( 'wpseo_opengraph_desc', self::$head['description'] );
		self::fix( 'wpseo_opengraph_url', self::$head['url'] );
		self::fix( 'wpseo_twitter_title', self::$head['title'] );
		self::fix( 'wpseo_twitter_description', self::$head['description'] );
		self::fix( 'wpseo_twitter_image', self::meta( 'twitter:image' ) );
		add_filter( 'wpseo_frontend_presentation', array( __CLASS__, 'yoast_presentation' ), 100 );
		add_filter( 'wpseo_breadcrumb_links', array( __CLASS__, 'yoast_breadcrumb' ), 100 );
		add_filter( 'wpseo_schema_graph', array( __CLASS__, 'schema_graph' ), 100 );
	}

	/**
	 * Values of Yoast SEO that have no filter of their own: the images, and the dates of the base page (removed).
	 *
	 * @param object $presentation Presentation of the page.
	 * @return object
	 */
	public static function yoast_presentation( $presentation ) {
		if ( is_object( $presentation ) ) {
			$image  = self::meta( 'og:image' );
			$images = '' === $image ? array() : array(
				$image => array(
					'url' => $image,
					'alt' => self::meta( 'og:image:alt' ),
				),
			);

			$presentation->open_graph_images                 = $images;
			$presentation->open_graph_article_published_time = '';
			$presentation->open_graph_article_modified_time  = '';
		}
		return $presentation;
	}

	/**
	 * Breadcrumb of Yoast SEO: the event takes the place of the base page. Yoast SEO prints the text as HTML, so the title is
	 * escaped here; schema_graph() puts the plain title into the structured data.
	 *
	 * @param array $links Crumbs, each with `url` and `text`.
	 * @return array
	 */
	public static function yoast_breadcrumb( $links ) {
		if ( ! is_array( $links ) ) {
			return $links;
		}
		array_pop( $links );
		$links[] = array(
			'url'  => self::$head['url'],
			'text' => esc_html( self::$head['crumb'] ),
		);
		return $links;
	}

	/**
	 * Values for Rank Math.
	 *
	 * @return void
	 */
	private static function connect_rank_math() {
		// Rank Math keeps the values of the page after the first use. If something asked for them before this point, they are those
		// of the base page: start again with the filters below.
		if ( is_callable( array( 'RankMath\\Paper\\Paper', 'reset' ) ) ) {
			call_user_func( array( 'RankMath\\Paper\\Paper', 'reset' ) );
		}
		self::fix( 'rank_math/frontend/title', self::full_title() );
		self::fix( 'rank_math/frontend/description', self::$head['description'] );
		self::fix( 'rank_math/frontend/canonical', self::$head['url'] );
		self::fix( 'rank_math/opengraph/type', 'article' );
		self::fix( 'rank_math/opengraph/url', self::$head['url'] );
		self::fix( 'rank_math/opengraph/facebook/og_updated_time', '' );
		self::fix( 'rank_math/opengraph/facebook/article_published_time', '' );
		self::fix( 'rank_math/opengraph/facebook/article_modified_time', '' );
		$names      = array(
			'facebook' => 'og',
			'twitter'  => 'twitter',
		);
		$image      = self::meta( 'og:image' );
		$image_data = '' === $image ? array() : array(
			'url' => $image,
			'alt' => self::meta( 'og:image:alt' ),
		);
		foreach ( $names as $network => $prefix ) {
			self::fix( "rank_math/opengraph/{$network}/{$prefix}_title", self::$head['title'] );
			self::fix( "rank_math/opengraph/{$network}/{$prefix}_description", self::$head['description'] );
			// No image of the base page or its content: only the image of the event, if it has one.
			self::fix( "rank_math/opengraph/{$network}/image", $image );
			self::fix( "rank_math/opengraph/{$network}/image_array", $image_data );
		}
		add_filter( 'rank_math/frontend/breadcrumb/items', array( __CLASS__, 'rank_math_breadcrumb' ), 100 );
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'schema_graph' ), 100 );
	}

	/**
	 * Breadcrumb of Rank Math: the event takes the place of the base page.
	 *
	 * @param array $crumbs Crumbs, each array( text, url ).
	 * @return array
	 */
	public static function rank_math_breadcrumb( $crumbs ) {
		if ( ! is_array( $crumbs ) ) {
			return $crumbs;
		}
		array_pop( $crumbs );
		$crumbs[] = array( self::$head['crumb'], self::$head['url'] );
		return $crumbs;
	}

	/**
	 * Structured data of Yoast SEO and Rank Math: the nodes of the base page describe the event page, articles about the base
	 * page are removed, and the event is added.
	 *
	 * @param array $graph Nodes.
	 * @return array
	 */
	public static function schema_graph( $graph ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		if ( doing_action( 'wp_head' ) ) {
			self::$has_graph = true;
		}
		$breadcrumb = false;
		foreach ( $graph as $key => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$types = isset( $node['@type'] ) ? (array) $node['@type'] : array();
			if ( array_intersect( $types, array( 'Article', 'BlogPosting', 'NewsArticle' ) ) ) {
				unset( $graph[ $key ] );
				continue;
			}
			// The featured image of the base page (Yoast SEO: `...#primaryimage`, Rank Math: the entry `primaryImage`).
			if ( 'primaryImage' === $key || ( isset( $node['@id'] ) && is_string( $node['@id'] ) && '#primaryimage' === substr( $node['@id'], -13 ) ) ) {
				unset( $graph[ $key ] );
				continue;
			}
			$node = self::move_ids( $node );
			if ( in_array( 'BreadcrumbList', $types, true ) ) {
				$breadcrumb = true;
				$node       = self::plain_last_crumb( $node );
			}
			if ( in_array( 'WebPage', $types, true ) ) {
				unset( $node['datePublished'], $node['dateModified'], $node['primaryImageOfPage'], $node['image'], $node['thumbnailUrl'], $node['author'] );
				$node['name']        = self::$head['title'];
				$node['description'] = self::$head['description'];
			}
			// The SEO plugin can use the title of the page in other nodes too, for example an ItemPage.
			foreach ( array( 'name', 'headline', 'description' ) as $field ) {
				if ( isset( $node[ $field ] ) ) {
					$node[ $field ] = self::schema_text( $node[ $field ] );
				}
			}
			$graph[ $key ] = $node;
		}
		if ( ! empty( self::$head['jsonld']['event'] ) ) {
			$graph['evangtermine_event'] = self::schema_text( array_merge( array( '@id' => self::$head['url'] . '#event' ), self::$head['jsonld']['event'] ) );
		}
		// The SEO plugin prints a breadcrumb only if the feature is on.
		if ( ! $breadcrumb && ! empty( self::$head['jsonld']['breadcrumb'] ) ) {
			$graph['evangtermine_breadcrumb'] = self::schema_text( self::$head['jsonld']['breadcrumb'] );
		}
		// Yoast SEO expects a list, Rank Math reads the values only.
		return doing_filter( 'wpseo_schema_graph' ) ? array_values( $graph ) : $graph;
	}

	/**
	 * Remote text for the structured data of an SEO plugin: no `<` and `>`.
	 *
	 * The SEO plugin encodes the graph itself. Yoast SEO before 27.3 leaves `</script>` as it is, so a title could close the
	 * block and start its own script; later versions still leave `<!--`. The own output does not need this, see
	 * Evangtermine_Jsonld::encode().
	 *
	 * @param mixed $value Text, or an array of them (nested).
	 * @return mixed
	 */
	private static function schema_text( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'schema_text' ), $value );
		}
		return is_string( $value ) ? str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), $value ) : $value;
	}

	/**
	 * Sets the name of the last crumb, the event, to the plain title: the text of the visible breadcrumb is HTML.
	 *
	 * @param array $node BreadcrumbList.
	 * @return array
	 */
	private static function plain_last_crumb( array $node ) {
		if ( ! empty( $node['itemListElement'] ) && is_array( $node['itemListElement'] ) ) {
			$keys = array_keys( $node['itemListElement'] );
			$last = end( $keys );
			if ( isset( $node['itemListElement'][ $last ]['item'] ) && is_array( $node['itemListElement'][ $last ]['item'] ) ) {
				$node['itemListElement'][ $last ]['item']['name'] = self::schema_text( self::$head['crumb'] );
			} elseif ( is_array( $node['itemListElement'][ $last ] ) ) {
				$node['itemListElement'][ $last ]['name'] = self::schema_text( self::$head['crumb'] );
			}
		}
		return $node;
	}

	/**
	 * Replaces the address of the base page (also with a fragment) by the address of the event. The crumbs stay as they are.
	 *
	 * @param array $node Node.
	 * @return array
	 */
	private static function move_ids( array $node ) {
		foreach ( $node as $key => $value ) {
			if ( 'itemListElement' === $key ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$node[ $key ] = self::move_ids( $value );
			} elseif ( is_string( $value ) && ( self::$head['base'] === $value || 0 === strpos( $value, self::$head['base'] . '#' ) ) ) {
				$node[ $key ] = self::$head['url'] . substr( $value, strlen( self::$head['base'] ) );
			}
		}
		return $node;
	}

	/**
	 * Whether the warning about an unsupported SEO plugin is due. It comes back if another plugin is found.
	 *
	 * @return bool
	 */
	private static function is_notice_due() {
		$plugins = self::unsupported_plugins();
		return ! empty( $plugins ) && Evangtermine_Eventpage::is_enabled() && implode( ',', array_keys( $plugins ) ) !== (string) get_option( self::NOTICE_OPTION );
	}

	/**
	 * Warning on the dashboard, the plugins page and the settings page of the plugin.
	 *
	 * @return void
	 */
	public static function show_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! current_user_can( 'manage_options' ) || null === $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_options' ), true ) || ! self::is_notice_due() ) {
			return;
		}
		$text = sprintf(
			/* translators: 1: name of the SEO plugin(s), 2: list of the supported SEO plugins */
			__( 'The event pages do not support the SEO plugin %1$s yet. It would tell search engines that all events are copies of one page. That is why the event pages are not offered to search engines (noindex). Supported are: %2$s, or no SEO plugin.', 'evangtermine' ),
			implode( ', ', self::unsupported_plugins() ),
			implode( ', ', array( self::PLUGINS[ self::YOAST ][0], self::PLUGINS[ self::RANK_MATH ][0] ) )
		);
		echo '<div class="notice notice-warning" id="et_seo_notice"><p><strong>Evangelische Termine:</strong> ' . esc_html( $text ) . '</p><p><a href="'
			. esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION ) ) . '">'
			. esc_html__( 'Dismiss this notice', 'evangtermine' ) . '</a></p></div>';
	}

	/**
	 * "Dismiss" link: capability and nonce are checked.
	 *
	 * @return void
	 */
	public static function dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'evangtermine' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::DISMISS_ACTION );
		update_option( self::NOTICE_OPTION, implode( ',', array_keys( self::unsupported_plugins() ) ), false );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
