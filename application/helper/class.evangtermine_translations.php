<?php
/**
 * Fallback to the bundled translations (issue #227).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress loads the language pack of WordPress.org (wp-content/languages/plugins/) and then nothing else. A pack
 * can be older than the plugin, so new strings would be English. This class adds the bundled languages/*.mo behind the
 * pack. In every supported WordPress version the file that is loaded first wins for a string, so the pack keeps priority.
 */
class Evangtermine_Translations {

	const DOMAIN = 'evangtermine';

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register() {
		// Priority 0: the widgets translate their names at "init" with priority 1.
		add_action( 'init', array( __CLASS__, 'load' ), 0 );
		add_action( 'change_locale', array( __CLASS__, 'reload' ) );
	}

	/**
	 * Loads the language pack and then the bundled file, if the plugin has one for the locale.
	 *
	 * @param string $locale Locale; empty (as on "init"): the locale of the request.
	 * @return void
	 */
	public static function load( $locale = '' ) {
		$locale  = $locale ? sanitize_file_name( $locale ) : sanitize_file_name( determine_locale() );
		$bundled = self::bundled_file( $locale );
		if ( '' === $bundled ) {
			return;
		}
		// The pack first, also if nothing has been translated yet. A missing pack is skipped by WordPress.
		load_textdomain( self::DOMAIN, WP_LANG_DIR . '/plugins/' . self::DOMAIN . '-' . $locale . '.mo', $locale );
		load_textdomain( self::DOMAIN, $bundled, $locale );
	}

	/**
	 * Loads the files again after switch_to_locale() or restore_previous_locale().
	 *
	 * Before WordPress 6.5 the switch can leave only the bundled file loaded, which would then win over the pack
	 * that is loaded afterwards. The unload is "reloadable", so WordPress can still load the domain just in time.
	 *
	 * The locale comes from the hook: before WordPress 6.2 determine_locale() does not follow the switch in wp-admin.
	 *
	 * @param string $locale Locale that was switched to.
	 * @return void
	 */
	public static function reload( $locale ) {
		if ( '' === self::bundled_file( $locale ) ) {
			return;
		}
		unload_textdomain( self::DOMAIN, true );
		self::load( $locale );
	}

	/**
	 * Path of the bundled translation file.
	 *
	 * @param string $locale Locale.
	 * @return string Empty if the plugin has no translation for the locale.
	 */
	private static function bundled_file( $locale ) {
		$file = ET_BASE_PATH . '/languages/' . self::DOMAIN . '-' . sanitize_file_name( $locale ) . '.mo';
		return is_readable( $file ) ? $file : '';
	}
}
