<?php
/**
 * Fallback to the bundled translations (issue #227).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_translations.php';

/**
 * Evangtermine_Translations after a locale switch.
 */
class TranslationsTest extends ET_Test_Case {

	/**
	 * Locales that load_textdomain() was called with.
	 *
	 * @var string[]
	 */
	private $loaded = array();

	/**
	 * WordPress before 6.2 in wp-admin: determine_locale() stays on the locale of the user during a switch.
	 */
	protected function set_up_locale() {
		if ( ! defined( 'WP_LANG_DIR' ) ) {
			define( 'WP_LANG_DIR', '/tmp/languages' );
		}
		$this->loaded = array();
		Functions\when( 'determine_locale' )->justReturn( 'de_DE' );
		Functions\when( 'sanitize_file_name' )->returnArg();
		Functions\when( 'unload_textdomain' )->justReturn( true );
		Functions\when( 'load_textdomain' )->alias(
			function ( $domain, $file, $locale ) {
				$this->loaded[] = $locale;
				return true;
			}
		);
	}

	public function test_switch_to_a_locale_without_translation_loads_nothing() {
		$this->set_up_locale();
		Evangtermine_Translations::reload( 'en_US' );
		$this->assertSame( array(), $this->loaded );
	}

	public function test_switch_loads_the_locale_of_the_hook() {
		$this->set_up_locale();
		Evangtermine_Translations::reload( 'de_DE_formal' );
		$this->assertSame( array( 'de_DE_formal', 'de_DE_formal' ), $this->loaded );
	}

	public function test_init_uses_the_locale_of_the_request() {
		$this->set_up_locale();
		Evangtermine_Translations::load( '' );
		$this->assertSame( array( 'de_DE', 'de_DE' ), $this->loaded );
	}
}
