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
	 * The only sitemap of this provider.
	 *
	 * @return object[]
	 */
	public function get_object_subtypes() {
		return array( 'events' => (object) array( 'name' => 'events' ) );
	}

	/**
	 * Entries of one file.
	 *
	 * @param int    $page_num       Page.
	 * @param string $object_subtype Subtype.
	 * @return array[]
	 */
	public function get_url_list( $page_num, $object_subtype = '' ) {
		$list = array();
		if ( 'events' !== $object_subtype ) {
			return $list;
		}
		foreach ( array_slice( Evangtermine_Sitemap::urls(), ( max( 1, (int) $page_num ) - 1 ) * $this->per_file(), $this->per_file() ) as $url ) {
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
	 * @param string $object_subtype Subtype.
	 * @return int
	 */
	public function get_max_num_pages( $object_subtype = '' ) {
		return 'events' === $object_subtype ? (int) ceil( count( Evangtermine_Sitemap::urls() ) / $this->per_file() ) : 0;
	}

	/**
	 * Entries per file: at most 2,000, less if the site lowers the limit of core.
	 *
	 * @return int
	 */
	private function per_file() {
		return max( 1, min( Evangtermine_Sitemap::MAX_PER_FILE, (int) wp_sitemaps_get_max_urls( 'evangtermine' ) ) );
	}
}
