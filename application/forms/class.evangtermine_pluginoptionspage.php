<?php
/**
 * Link to the settings on the plugins page.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the settings link to the plugins page.
 */
class Evangtermine_PluginOptionsPage {

	/**
	 * Optionspage auf der Pluginseite aufrufbar
	 *
	 * @since 1.8
	 *
	 * @param array $links Action links of the plugin.
	 * @return array
	 */
	public static function etPluginActions( $links ) {
		$links [] = '<a href="' . esc_url( get_admin_url( null, 'options-general.php?page=options.php' ) ) . '">' . esc_html__( 'Settings', 'evangtermine' ) . '</a>';
		$links [] = '<a href="' . esc_url( ET_DOCS_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'evangtermine' ) . '</a>';
		return $links;
	}
}
