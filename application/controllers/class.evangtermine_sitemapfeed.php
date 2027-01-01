<?php
/**
 * Sitemap of the event pages for "XML Sitemap & Google News" (xml-sitemap-feed, issue #210).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin has two modes. In the default one it extends the sitemap of WordPress core, where Evangtermine_Sitemapcore already
 * lists the events; this class then does nothing. With its own server ("Plugin") it replaces the sitemap of core. This class
 * adds the files to that index, and the plugin prints them with its template for additional addresses:
 * `sitemap-custom-evangtermine-events.xml`. Checked with version 5.7.7.
 */
class Evangtermine_Sitemapfeed {

	// Start of the name of the feed that the plugin serves as a sitemap with additional addresses.
	const FEED = 'sitemap-custom-';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'xmlsf_sitemap_index_after', array( __CLASS__, 'print_files' ) );
		add_filter( 'xmlsf_custom_urls', array( __CLASS__, 'custom_urls' ), 20 );
		// Before other tags: the order of the tags is part of the sitemap format.
		add_action( 'xmlsf_tags_after', array( __CLASS__, 'print_lastmod' ), 5, 2 );
		add_filter( 'xmlsf_excluded', array( __CLASS__, 'exclude_page' ), 10, 2 );
	}

	/**
	 * Sitemap server of the plugin.
	 *
	 * @return object|null Null if the plugin is not active or uses the sitemap of WordPress core.
	 */
	private static function server() {
		$plugin = function_exists( 'xmlsf' ) ? xmlsf() : null;
		$server = isset( $plugin->sitemap ) ? $plugin->sitemap : null;
		return isset( $server->server_type ) && 'plugin' === $server->server_type && is_callable( array( $server, 'get_sitemap_url' ) ) ? $server : null;
	}

	/**
	 * Whether the plugin has replaced the sitemap of WordPress core.
	 *
	 * @return bool
	 */
	public static function replaces_core() {
		return null !== self::server();
	}

	/**
	 * Prints the files in the sitemap index.
	 *
	 * @return void
	 */
	public static function print_files() {
		$server = self::server();
		if ( null === $server ) {
			return;
		}
		foreach ( Evangtermine_Sitemap::files( self::limit() ) as $file ) {
			$url = $server->get_sitemap_url( 'custom', array( 'type' => $file['type'] . ( $file['page'] > 1 ? '-' . $file['page'] : '' ) ) );
			echo '<sitemap><loc>' . esc_url( $url ) . '</loc>';
			if ( $file['time'] > 0 ) {
				echo '<lastmod>' . esc_html( gmdate( DATE_W3C, $file['time'] ) ) . '</lastmod>';
			}
			echo '</sitemap>' . "\n";
		}
	}

	/**
	 * Replaces the additional addresses of the site with those of the requested file. All other sitemaps keep them.
	 *
	 * @param mixed $urls Additional addresses from the settings of the plugin.
	 * @return mixed In a file of this plugin a list of array( address, '', time of the last change ).
	 */
	public static function custom_urls( $urls ) {
		$feed = (string) get_query_var( 'feed' );
		if ( 0 !== strpos( $feed, self::FEED ) || ! preg_match( '/^(.+?)(?:-(\d+))?$/D', substr( $feed, strlen( self::FEED ) ), $parts ) ) {
			return $urls;
		}
		$key = Evangtermine_Sitemap::key_of( $parts[1] );
		if ( '' === $key || null === self::server() ) {
			return $urls;
		}
		$urls = array();
		foreach ( Evangtermine_Sitemap::file_urls( $key, isset( $parts[2] ) ? (int) $parts[2] : 1, self::limit() ) as $url ) {
			// The second value is the priority.
			$urls[] = array( $url['loc'], '', $url['time'] );
		}
		return $urls;
	}

	/**
	 * Prints the time of the last change of an entry from custom_urls().
	 *
	 * @param string $type Type of the sitemap.
	 * @param mixed  $data Entry.
	 * @return void
	 */
	public static function print_lastmod( $type, $data = null ) {
		if ( 'custom' === $type && is_array( $data ) && isset( $data[2] ) && is_int( $data[2] ) && $data[2] > 0 ) {
			echo '<lastmod>' . esc_html( gmdate( DATE_W3C, $data[2] ) ) . '</lastmod>';
		}
	}

	/**
	 * Leaves the base page out of the page sitemap.
	 *
	 * @param mixed $excluded Whether the page is excluded.
	 * @param int   $id       Post ID.
	 * @return mixed
	 */
	public static function exclude_page( $excluded, $id = 0 ) {
		$page = Evangtermine_Sitemap::hidden_page();
		return $page > 0 && (int) $id === $page ? true : $excluded;
	}

	/**
	 * Limit of core for the entries per file: this mode of the plugin has no setting for it.
	 *
	 * @return int
	 */
	private static function limit() {
		return (int) wp_sitemaps_get_max_urls( 'evangtermine' );
	}
}
