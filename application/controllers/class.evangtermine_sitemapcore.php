<?php
/**
 * Sitemap of the event pages for WordPress core (issue #115).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provider of `wp-sitemap-evangtermine-events-<page>.xml`. Loaded only if WordPress has the sitemap classes.
 */
class Evangtermine_Sitemapcore extends WP_Sitemaps_Provider {

	/**
	 * Sets the names.
	 */
	public function __construct() {
		$this->name        = 'evangtermine';
		$this->object_type = 'evangtermine';
	}

	/**
	 * One sitemap for each set of Evangtermine_Sitemap.
	 *
	 * @return object[]
	 */
	public function get_object_subtypes() {
		$subtypes = array();
		foreach ( Evangtermine_Sitemap::keys() as $key ) {
			$subtypes[ $key ] = (object) array( 'name' => $key );
		}
		return $subtypes;
	}

	/**
	 * Entries of one file.
	 *
	 * @param int    $page_num       Page.
	 * @param string $object_subtype Subtype: key of the set.
	 * @return array[]
	 */
	public function get_url_list( $page_num, $object_subtype = '' ) {
		$list = array();
		foreach ( Evangtermine_Sitemap::file_urls( $object_subtype, $page_num, $this->limit() ) as $url ) {
			$entry = array( 'loc' => $url['loc'] );
			if ( $url['time'] > 0 ) {
				$entry['lastmod'] = gmdate( DATE_W3C, $url['time'] );
			}
			$list[] = $entry;
		}
		return $list;
	}

	/**
	 * Number of files.
	 *
	 * @param string $object_subtype Subtype: key of the set.
	 * @return int
	 */
	public function get_max_num_pages( $object_subtype = '' ) {
		return (int) ceil( count( Evangtermine_Sitemap::set_urls( $object_subtype ) ) / Evangtermine_Sitemap::per_file( $this->limit() ) );
	}

	/**
	 * Limit of core for the entries per file.
	 *
	 * @return int
	 */
	private function limit() {
		return (int) wp_sitemaps_get_max_urls( 'evangtermine' );
	}
}
