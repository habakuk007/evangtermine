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
		return Evangtermine_Sitemap::TYPE === $type;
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
		foreach ( array_chunk( Evangtermine_Sitemap::urls(), $this->per_file( $max_entries ) ) as $index => $urls ) {
			$time    = max( array_column( $urls, 'time' ) );
			$links[] = array(
				'loc'     => call_user_func( $this->base_url, Evangtermine_Sitemap::TYPE . '-sitemap' . ( 0 === $index ? '' : $index + 1 ) . '.xml' ),
				'lastmod' => $time > 0 ? gmdate( DATE_W3C, $time ) : '',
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
		$size  = $this->per_file( $max_entries );
		foreach ( array_slice( Evangtermine_Sitemap::urls(), ( max( 1, (int) $current_page ) - 1 ) * $size, $size ) as $url ) {
			$link = array( 'loc' => $url['loc'] );
			if ( $url['time'] > 0 ) {
				$link['mod'] = gmdate( DATE_W3C, $url['time'] );
			}
			$links[] = $link;
		}
		return $links;
	}

	/**
	 * Entries per file.
	 *
	 * @param int $max_entries Setting of the SEO plugin.
	 * @return int
	 */
	private function per_file( $max_entries ) {
		return max( 1, min( Evangtermine_Sitemap::MAX_PER_FILE, (int) $max_entries ) );
	}
}
