<?php
/**
 * Sitemap of the event pages for "XML Sitemap Generator for Google" (google-sitemap-generator, issue #210).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin asks for the entries of its index and of each file with an action and hands over its generator object. A file is
 * `<name>-sitemap<page>.xml`, as with Yoast SEO. Checked with version 4.1.26.
 */
class Evangtermine_Sitemapgenerator {

	// Type that the plugin gives to every file it does not know itself; it finds no post type of this name and prints nothing.
	const TYPE = 'pt';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'sm_build_index', array( __CLASS__, 'add_files' ), 20 );
		add_action( 'sm_build_content', array( __CLASS__, 'add_urls' ), 20, 3 );
		add_filter( 'sm_xml_sitemap_post_url', array( __CLASS__, 'exclude_page' ), 10, 2 );
	}

	/**
	 * Adds the files to the sitemap index.
	 *
	 * @param object $generator Generator of the plugin.
	 * @return void
	 */
	public static function add_files( $generator ) {
		if ( ! is_callable( array( $generator, 'add_sitemap' ) ) ) {
			return;
		}
		foreach ( Evangtermine_Sitemap::files( self::limit( $generator ) ) as $file ) {
			$generator->add_sitemap( self::TYPE, $file['type'] . '-sitemap' . ( $file['page'] > 1 ? $file['page'] : '' ), $file['time'] );
		}
	}

	/**
	 * Prints the entries of one file.
	 *
	 * @param object $generator Generator of the plugin.
	 * @param string $type      Type of the file.
	 * @param string $params    `<name>-p<page>-<date>` for a request, `<name>-sitemap<page>` in the test mode of the plugin.
	 * @return void
	 */
	public static function add_urls( $generator, $type = '', $params = '' ) {
		if ( self::TYPE !== $type || ! is_callable( array( $generator, 'add_url' ) ) || ! preg_match( '/^(.+)-(?:p|sitemap)(\d*)(?:-\d{4}-\d{2})?$/D', (string) $params, $parts ) ) {
			return;
		}
		foreach ( Evangtermine_Sitemap::file_urls( Evangtermine_Sitemap::key_of( $parts[1] ), (int) $parts[2], self::limit( $generator ) ) as $url ) {
			// Without a change frequency: the calendar does not tell it.
			$generator->add_url( $url['loc'], $url['time'], '' );
		}
	}

	/**
	 * Leaves the base page out of the page sitemap. Not with `sm_exclude_from_sitemap_by_post_ids`: the plugin saves the IDs of
	 * that filter in its settings, where they would stay after the event pages are switched off.
	 *
	 * @param string $url  Address of the post.
	 * @param object $post Post.
	 * @return string Empty for the base page.
	 */
	public static function exclude_page( $url, $post = null ) {
		$page = Evangtermine_Sitemap::hidden_page();
		return $page > 0 && isset( $post->ID ) && (int) $post->ID === $page ? '' : $url;
	}

	/**
	 * Entries per file in the settings of the plugin.
	 *
	 * @param object $generator Generator of the plugin.
	 * @return int
	 */
	private static function limit( $generator ) {
		return is_callable( array( $generator, 'get_entries_per_page' ) ) ? (int) $generator->get_entries_per_page() : Evangtermine_Sitemap::MAX_PER_FILE;
	}
}
