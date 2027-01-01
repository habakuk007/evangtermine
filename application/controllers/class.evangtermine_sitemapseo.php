<?php
/**
 * Sitemap of the event pages for Rank Math, and the common part for Yoast SEO (issue #115).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Both plugins ask an external provider with the same three methods. The number of entries per file is their setting, but at
 * most 2,000.
 */
class Evangtermine_Sitemapseo {

	/**
	 * Function of the SEO plugin that builds the address of a sitemap from its file name.
	 *
	 * @var callable
	 */
	private $base_url;

	/**
	 * Creates the provider.
	 *
	 * @param callable $base_url Function of the SEO plugin.
	 */
	public function __construct( $base_url ) {
		$this->base_url = $base_url;
	}

	/**
	 * Whether this provider builds the sitemap.
	 *
	 * @param string $type Name of the sitemap.
	 * @return bool
	 */
	public function handles_type( $type ) {
		return '' !== Evangtermine_Sitemap::key_of( $type );
	}

	/**
	 * Files for the sitemap index.
	 *
	 * @param int $max_entries Entries per file.
	 * @return array[] Each: `loc` and `lastmod`.
	 */
	public function get_index_links( $max_entries ) {
		$links = array();
		if ( ! is_callable( $this->base_url ) ) {
			return $links;
		}
		foreach ( Evangtermine_Sitemap::files( $max_entries ) as $file ) {
			$links[] = array(
				'loc'     => call_user_func( $this->base_url, $file['type'] . '-sitemap' . ( $file['page'] > 1 ? $file['page'] : '' ) . '.xml' ),
				'lastmod' => $file['time'] > 0 ? gmdate( DATE_W3C, $file['time'] ) : '',
			);
		}
		return $links;
	}

	/**
	 * Entries of one file.
	 *
	 * @param string $type         Name of the sitemap.
	 * @param int    $max_entries  Entries per file.
	 * @param int    $current_page Page.
	 * @return array[] Each: `loc` and, if known, `mod`.
	 */
	public function get_sitemap_links( $type, $max_entries, $current_page ) {
		$links = array();
		foreach ( Evangtermine_Sitemap::file_urls( Evangtermine_Sitemap::key_of( $type ), $current_page, $max_entries ) as $url ) {
			$link = array( 'loc' => $url['loc'] );
			if ( $url['time'] > 0 ) {
				$link['mod'] = gmdate( DATE_W3C, $url['time'] );
			}
			$links[] = $link;
		}
		return $links;
	}
}
