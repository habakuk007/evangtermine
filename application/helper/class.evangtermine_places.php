<?php
/**
 * Finds the places of a site that show events: shortcodes in published content and widgets (issues #111, #123).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * List of the shortcodes and widgets with their effective query parameters. Only for the administration: it searches the
 * content of all published posts, so it never runs on a page of the site.
 */
class Evangtermine_Places {

	const SHORTCODES = array( 'et_veranstalter', 'et_teaser', 'et_panels', 'et_minical' );

	// Highest number of posts that are read.
	const MAX_POSTS = 200;

	// Core widgets that can hold a shortcode: option => field.
	const TEXT_WIDGETS = array(
		'widget_block'       => 'content',
		'widget_text'        => 'text',
		'widget_custom_html' => 'content',
	);

	/**
	 * All places of the current site.
	 *
	 * @return array[] Each: `label` (string, title of the page or name of the widget), `edit_url` (string, may be empty),
	 *                 `source` (shortcode name or `widget`), `attributes` (array as stored), `params` (array, effective
	 *                 parameters with the global settings merged in).
	 */
	public static function find() {
		return array_merge( self::in_posts(), self::in_widgets() );
	}

	/**
	 * Whether the site has more pages with shortcodes than MAX_POSTS, so find() may miss places.
	 *
	 * @var bool
	 */
	private static $incomplete = false;

	/**
	 * Whether the last search did not read all pages.
	 *
	 * @return bool
	 */
	public static function is_incomplete() {
		return self::$incomplete;
	}

	/**
	 * Places whose links should go to event pages but cannot, because their list is not inside the scope.
	 *
	 * @param Evangtermine_Scope $scope Scope.
	 * @return array[] See find().
	 */
	public static function outside( Evangtermine_Scope $scope ) {
		return array_values(
			array_filter(
				self::find(),
				static function ( $place ) use ( $scope ) {
					return Evangtermine_Mode::is_json( Evangtermine_Mode::override_from( $place['attributes'] ) ) && ! $scope->covers( $place['params'] );
				}
			)
		);
	}

	/**
	 * Adds the events of places outside the scope to it. The existing alternatives stay.
	 *
	 * @param Evangtermine_Scope $scope  Scope.
	 * @param array[]            $places See outside().
	 * @return array Keys: `scope` (Evangtermine_Scope, the result), `added` (array[], the new alternatives, empty if nothing
	 *               can be added), `left` (array[], places that stay outside: internal events, the whole calendar, or no room).
	 */
	public static function extend( Evangtermine_Scope $scope, array $places ) {
		$rows  = $scope->alternatives();
		$added = array();
		$left  = array();
		// Wide lists first: they may cover the narrow ones, which then need no row.
		$narrow = array();
		foreach ( $places as $index => $place ) {
			$narrow[ $index ] = count( Evangtermine_Scope::normalise( $place['params'] ) );
		}
		asort( $narrow );
		foreach ( array_keys( $narrow ) as $index ) {
			$place = $places[ $index ];
			$done  = new Evangtermine_Scope( $rows );
			if ( $done->covers( $place['params'] ) ) {
				continue;
			}
			$new = Evangtermine_Upgrade::scope_of( array( $place ) );
			$try = new Evangtermine_Scope( array_merge( $rows, $new ) );
			if ( empty( $new ) || $try->is_truncated() || ! $try->covers( $place['params'] ) ) {
				$left[] = $place;
				continue;
			}
			$rows  = $try->alternatives();
			$added = array_merge( $added, $new );
		}
		$added = new Evangtermine_Scope( $added );
		return array(
			'scope' => new Evangtermine_Scope( $rows ),
			'added' => $added->alternatives(),
			'left'  => $left,
		);
	}

	/**
	 * Shortcodes in a text.
	 *
	 * @param string $content Text.
	 * @return array[] Each: array( 'source' => string, 'attributes' => array ).
	 */
	public static function shortcodes_in( $content ) {
		$found = array();
		if ( false === strpos( (string) $content, '[et_' ) ) {
			return $found;
		}
		preg_match_all( '/' . get_shortcode_regex( self::SHORTCODES ) . '/', (string) $content, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			// "[[et_teaser]]" is the escaped notation: WordPress prints the text and does not run the shortcode.
			if ( '[' === $match[1] && ']' === $match[6] ) {
				continue;
			}
			$attributes = shortcode_parse_atts( $match[3] );
			$found[]    = array(
				'source'     => $match[2],
				'attributes' => is_array( $attributes ) ? $attributes : array(),
			);
		}
		return $found;
	}

	/**
	 * Parameters that a place sends to the calendar: its own values before the global settings.
	 *
	 * @param array $attributes Shortcode attributes or widget fields.
	 * @return array
	 */
	public static function effective_params( array $attributes ) {
		$query = new Evangtermine_Query();
		$query->setEtParameters( $attributes );
		return Evangtermine_Listview::build_params( $query );
	}

	/**
	 * Shortcodes in published posts, pages, templates and reusable blocks.
	 *
	 * @return array[]
	 */
	private static function in_posts() {
		global $wpdb;
		$like = array();
		foreach ( self::SHORTCODES as $name ) {
			$like[] = '%' . $wpdb->esc_like( '[' . $name ) . '%';
		}
		$like[] = self::MAX_POSTS + 1;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Search for several texts at once, administration only; $like holds the five values.
		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type <> 'revision' AND ( post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s ) ORDER BY ID LIMIT %d",
				$like
			)
		);
		// phpcs:enable
		$posts            = (array) $posts;
		self::$incomplete = count( $posts ) > self::MAX_POSTS;
		$places           = array();
		foreach ( array_slice( $posts, 0, self::MAX_POSTS ) as $post ) {
			$title = '' !== trim( (string) $post->post_title ) ? (string) $post->post_title : '#' . (int) $post->ID;
			foreach ( self::shortcodes_in( $post->post_content ) as $found ) {
				$places[] = self::place( $title, (string) get_edit_post_link( (int) $post->ID, 'raw' ), $found['source'], $found['attributes'] );
			}
		}
		return $places;
	}

	/**
	 * Widgets in the active sidebars: the widget of the plugin and core widgets that hold a shortcode.
	 *
	 * @return array[]
	 */
	private static function in_widgets() {
		$active = array();
		foreach ( (array) get_option( 'sidebars_widgets', array() ) as $sidebar => $widgets ) {
			if ( 'wp_inactive_widgets' !== $sidebar && 0 !== strpos( (string) $sidebar, 'orphaned_widgets' ) && is_array( $widgets ) ) {
				$active = array_merge( $active, $widgets );
			}
		}
		$url    = admin_url( 'widgets.php' );
		$places = array();
		foreach ( self::instances( 'widget_etwidget', $active ) as $instance ) {
			$title    = isset( $instance['title'] ) && is_scalar( $instance['title'] ) ? trim( (string) $instance['title'] ) : '';
			$places[] = self::place( '' !== $title ? $title : __( 'Widget', 'evangtermine' ), $url, 'widget', $instance );
		}
		foreach ( self::TEXT_WIDGETS as $option => $field ) {
			foreach ( self::instances( $option, $active ) as $instance ) {
				$content = isset( $instance[ $field ] ) && is_string( $instance[ $field ] ) ? $instance[ $field ] : '';
				foreach ( self::shortcodes_in( $content ) as $found ) {
					$places[] = self::place( __( 'Widget', 'evangtermine' ), $url, $found['source'], $found['attributes'] );
				}
			}
		}
		return $places;
	}

	/**
	 * Stored instances of a widget that are in an active sidebar.
	 *
	 * @param string   $option Option of the widget (`widget_<id_base>`).
	 * @param string[] $active Widget IDs of the active sidebars.
	 * @return array[]
	 */
	private static function instances( $option, array $active ) {
		$found = array();
		foreach ( (array) get_option( $option, array() ) as $number => $instance ) {
			if ( is_array( $instance ) && in_array( substr( $option, 7 ) . '-' . $number, $active, true ) ) {
				$found[] = $instance;
			}
		}
		return $found;
	}

	/**
	 * Builds an entry.
	 *
	 * @param string $label      Title.
	 * @param string $edit_url   Address in the administration.
	 * @param string $source     Shortcode name or `widget`.
	 * @param array  $attributes Stored values.
	 * @return array
	 */
	private static function place( $label, $edit_url, $source, array $attributes ) {
		$params = self::effective_params( $attributes );
		return array(
			'label'      => $label,
			'edit_url'   => $edit_url,
			'source'     => $source,
			'attributes' => $attributes,
			// The mini calendar sends only some of the parameters to the calendar.
			'params'     => 'et_minical' === $source ? Evangtermine_MinicalProxy::cleanFilterParameters( $params ) : $params,
		);
	}
}
