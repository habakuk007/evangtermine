<?php
/**
 * Tests for Evangtermine_Mode (issue #184): resolver, overrides and the default of a new install.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

class ModeTest extends Et_Test_Case {

	public function test_absent_option_means_compatibility_mode() {
		$this->assertSame( 'compat', Evangtermine_Mode::get_global() );
		$this->assertFalse( Evangtermine_Mode::is_json() );
	}

	public function test_invalid_option_means_compatibility_mode() {
		foreach ( array( 'xml', '', array( 'json' ), 1 ) as $value ) {
			$this->options['evangtermine_mode'] = $value;
			$this->assertSame( 'compat', Evangtermine_Mode::resolve(), var_export( $value, true ) );
		}
	}

	public function test_global_json() {
		$this->options['evangtermine_mode'] = 'json';
		$this->assertTrue( Evangtermine_Mode::is_json() );
	}

	/**
	 * @dataProvider overrides
	 */
	public function test_override_beats_global( $global, $override, $expected ) {
		$this->options['evangtermine_mode'] = $global;
		$this->assertSame( $expected, Evangtermine_Mode::resolve( $override ) );
	}

	public static function overrides() {
		return array(
			'json over compat'     => array( 'compat', 'json', 'json' ),
			'compat over json'     => array( 'json', 'compat', 'compat' ),
			'case and spaces'      => array( 'compat', ' JSON ', 'json' ),
			'invalid falls back'   => array( 'json', 'xml', 'json' ),
			'global keyword'       => array( 'json', 'global', 'json' ),
			'null falls back'      => array( 'compat', null, 'compat' ),
			'array falls back'     => array( 'json', array( 'compat' ), 'json' ),
		);
	}

	public function test_override_from_attributes() {
		$this->assertSame( 'json', Evangtermine_Mode::override_from( array( 'mode' => 'json' ) ) );
		$this->assertNull( Evangtermine_Mode::override_from( array( 'mode' => 'global' ) ) );
		$this->assertNull( Evangtermine_Mode::override_from( array( 'vid' => '1' ) ) );
		// A shortcode without attributes gives an empty string to the callback.
		$this->assertNull( Evangtermine_Mode::override_from( '' ) );
	}

	public function test_mode_is_not_sent_to_the_calendar_host() {
		$query = $this->make_query();
		$query->setEtParameters( array( 'mode' => 'json', 'vid' => '952' ) );
		$this->assertStringNotContainsString( 'mode', $query->getQuerystring() );
		$this->assertStringContainsString( 'vid=952', $query->getQuerystring() );
	}

	public function test_new_install_starts_in_json_mode() {
		Functions\expect( 'add_option' )->once()->with( 'evangtermine_mode', 'json' );
		Evangtermine_Mode::on_activation();
		$this->addToAssertionCount( 1 );
	}

	/**
	 * @dataProvider existing_sites
	 */
	public function test_existing_site_is_not_switched( $options ) {
		$this->options = $options;
		Functions\expect( 'add_option' )->never();
		Evangtermine_Mode::on_activation();
		$this->assertTrue( true );
	}

	public static function existing_sites() {
		return array(
			'mode already chosen' => array( array( 'evangtermine_mode' => 'compat' ) ),
			'vid of 3.6'          => array( array( 'vid' => '952' ) ),
			'empty legacy value'  => array( array( 'css' => '' ) ),
			'widget of 3.6'       => array( array( 'widget_etwidget' => array() ) ),
		);
	}

	public function test_network_activation_sets_the_default_on_every_site() {
		Functions\when( 'is_multisite' )->justReturn( true );
		Functions\when( 'get_sites' )->justReturn( array( 1, 2, 3 ) );
		Functions\expect( 'switch_to_blog' )->times( 3 );
		Functions\expect( 'restore_current_blog' )->times( 3 );
		Functions\expect( 'add_option' )->times( 3 )->with( 'evangtermine_mode', 'json' );
		Evangtermine_Mode::on_activation( true );
		$this->addToAssertionCount( 1 );
	}

	public function test_notice_is_due_until_the_mode_is_chosen_or_dismissed() {
		$this->assertTrue( Evangtermine_ModeNotice::is_due() );
		$this->options['evangtermine_mode_notice_dismissed'] = '1';
		$this->assertFalse( Evangtermine_ModeNotice::is_due() );
		$this->options = array( 'evangtermine_mode' => 'compat' );
		$this->assertFalse( Evangtermine_ModeNotice::is_due() );
	}

	public function test_mode_option_sanitizer_keeps_the_previous_mode_on_invalid_input() {
		require_once ET_BASE_PATH . '/application/forms/options.php';
		$this->options['evangtermine_mode'] = 'json';
		$this->assertSame( 'compat', evangtermine_sanitize_mode( 'compat' ) );
		$this->assertSame( 'json', evangtermine_sanitize_mode( 'xml' ) );
		$this->assertSame( 'json', evangtermine_sanitize_mode( null ) );
	}

	public function test_saving_the_default_does_not_create_the_mode_option() {
		require_once ET_BASE_PATH . '/application/forms/options.php';
		// Absent option, form sends the default: update_option() gets the old value back and writes nothing.
		$this->assertFalse( evangtermine_keep_mode_unset( 'compat', false ) );
		// A real choice is stored.
		$this->assertSame( 'json', evangtermine_keep_mode_unset( 'json', false ) );
		// Once stored, every change is written.
		$this->assertSame( 'compat', evangtermine_keep_mode_unset( 'compat', 'json' ) );
	}

	public function test_hidden_encoding_field_keeps_its_value() {
		require_once ET_BASE_PATH . '/application/forms/options.php';
		$this->options['encoding'] = 'latin1';
		// Not sent by the form in the JSON mode (null) -> the stored value stays.
		$this->assertSame( 'latin1', evangtermine_sanitize_encoding( null ) );
		$this->assertSame( 'utf8', evangtermine_sanitize_encoding( 'bogus' ) );
		$this->options = array();
		$this->assertSame( 'utf8', evangtermine_sanitize_encoding( null ) );
	}
}
