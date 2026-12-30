<?php
/**
 * Output mode of the plugin: JSON mode or compatibility mode (issue #184).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides per call whether the JSON mode or the compatibility mode (remote HTML, as in 3.6.x) is used.
 *
 * Order of precedence: the per-call override (shortcode attribute "mode" or widget field) beats the global setting
 * (option "evangtermine_mode"); without a valid value the compatibility mode applies. An absent option therefore means
 * "compatibility mode", which is exactly what a site updated from 3.6.x needs, without any migration code.
 *
 * Status in 3.7.0: the list templates of et_veranstalter, et_teaser and the widget exist (#116, Evangtermine_Listview);
 * the panels (#120) use the same data layer with their own template. The filter form (#117) does not yet and still
 * delivers the compatibility output in the JSON mode (a safe no-op), as do the detail view (`?etID=`) and the minical.
 */
class Evangtermine_Mode {

	const OPTION = 'evangtermine_mode';

	/**
	 * Option that remembers that the admin notice about the new mode was dismissed.
	 */
	const NOTICE_OPTION = 'evangtermine_mode_notice_dismissed';

	const JSON   = 'json';
	const COMPAT = 'compat';

	/**
	 * Option names of 3.6.x (no prefix). If one of them exists, the site was installed before the mode switch.
	 *
	 * @var string[]
	 */
	const LEGACY_OPTIONS = array( 'vid', 'region', 'until', 'css', 'encoding', 'etprotocol', 'ethost', 'widget_etwidget' );

	/**
	 * Returns the mode if it is a valid value, otherwise null.
	 *
	 * @param mixed $value Value to check.
	 * @return string|null
	 */
	public static function normalize( $value ) {
		if ( is_string( $value ) ) {
			$value = strtolower( trim( $value ) );
			if ( self::JSON === $value || self::COMPAT === $value ) {
				return $value;
			}
		}
		return null;
	}

	/**
	 * Global mode from the settings. Absent or invalid: compatibility mode.
	 *
	 * @return string
	 */
	public static function get_global() {
		$mode = self::normalize( get_option( self::OPTION ) );
		return null === $mode ? self::COMPAT : $mode;
	}

	/**
	 * Mode for one call: a valid override wins, otherwise the global mode.
	 *
	 * @param mixed $override Value of the shortcode attribute "mode" or of the widget field (invalid or "global": ignored).
	 * @return string "json" or "compat".
	 */
	public static function resolve( $override = null ) {
		$mode = self::normalize( $override );
		return null === $mode ? self::get_global() : $mode;
	}

	/**
	 * Is the JSON mode active for this call?
	 *
	 * @param mixed $override Optional override, see resolve().
	 * @return bool
	 */
	public static function is_json( $override = null ) {
		return self::JSON === self::resolve( $override );
	}

	/**
	 * Reads the override from shortcode attributes or widget settings.
	 *
	 * @param mixed $attributes Attributes (array) or anything else.
	 * @return string|null "json", "compat" or null (not set or invalid, that is: use the global mode).
	 */
	public static function override_from( $attributes ) {
		if ( is_array( $attributes ) && array_key_exists( 'mode', $attributes ) ) {
			return self::normalize( $attributes['mode'] );
		}
		return null;
	}

	/**
	 * Activation hook: a fresh install starts in the JSON mode, a site that already has settings of 3.6.x keeps the
	 * compatibility mode (re-activation of an existing site).
	 *
	 * Why the activation hook and not an "installed version" option: 3.6.x stored no version, so a missing version
	 * cannot tell a 3.6.x site without any setting (everything in shortcode attributes) from a new install. The
	 * activation hook does not run on an update, which is exactly the distinction needed, and an absent option already
	 * means compatibility mode. Limitation: a 3.6.x site without any stored setting (everything in shortcode
	 * attributes) that is deactivated and activated again, or deleted and reinstalled, counts as new and starts in the JSON mode. Network activation: the hook runs for every site that exists at that moment; sites
	 * created later start in the compatibility mode until an admin chooses.
	 *
	 * @param bool $network_wide Whether the plugin is activated for the whole network.
	 * @return void
	 */
	public static function on_activation( $network_wide = false ) {
		if ( $network_wide && is_multisite() ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				self::set_default_for_new_install();
				restore_current_blog();
			}
			return;
		}
		self::set_default_for_new_install();
	}

	/**
	 * Stores the JSON mode if the mode was never chosen and no setting of 3.6.x exists.
	 *
	 * @return void
	 */
	public static function set_default_for_new_install() {
		if ( false !== get_option( self::OPTION ) ) {
			return;
		}
		if ( ! self::has_legacy_options() ) {
			add_option( self::OPTION, self::JSON );
		}
	}

	/**
	 * Whether the site has a setting of 3.x.
	 *
	 * @return bool
	 */
	public static function has_legacy_options() {
		foreach ( self::LEGACY_OPTIONS as $name ) {
			if ( false !== get_option( $name ) ) {
				return true;
			}
		}
		return false;
	}
}
