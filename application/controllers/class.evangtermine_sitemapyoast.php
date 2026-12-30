<?php
/**
 * Sitemap of the event pages for Yoast SEO (issue #115).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yoast SEO accepts only providers with its interface. Loaded only if Yoast SEO is active.
 */
class Evangtermine_Sitemapyoast extends Evangtermine_Sitemapseo implements WPSEO_Sitemap_Provider {

	/**
	 * Creates the provider.
	 */
	public function __construct() {
		parent::__construct( array( 'WPSEO_Sitemaps_Router', 'get_base_url' ) );
	}
}
