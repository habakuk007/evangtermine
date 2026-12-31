<?php
/**
 * Tests for the suggested privacy policy text (issue #144).
 *
 * @package evangtermine
 */

use Brain\Monkey\Actions;
use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_privacy.php';
require_once ET_BASE_PATH . '/application/views/class.evangtermine_map.php';

class PrivacyTest extends Et_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'esc_html' )->alias(
			function ( $value ) {
				return htmlspecialchars( (string) $value, ENT_QUOTES );
			}
		);
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
	}

	public function test_text_is_hooked_on_admin_init() {
		Actions\expectAdded( 'admin_init' )->once()->with( array( 'Evangtermine_Privacy', 'addPolicyContent' ) );
		Evangtermine_Privacy::register();
		$this->addToAssertionCount( 1 );
	}

	public function test_background_request_does_not_build_the_text() {
		$added = array();
		Functions\when( 'wp_add_privacy_policy_content' )->alias(
			function ( $plugin, $text ) use ( &$added ) {
				$added[] = array( $plugin, $text );
			}
		);
		Functions\when( 'wp_doing_ajax' )->justReturn( true );
		Evangtermine_Privacy::addPolicyContent();
		$this->assertSame( array(), $added );
	}

	public function test_admin_request_adds_the_text() {
		$added = array();
		Functions\when( 'wp_add_privacy_policy_content' )->alias(
			function ( $plugin, $text ) use ( &$added ) {
				$added[] = $plugin;
			}
		);
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'wp_unslash' )->returnArg();
		$_SERVER['SCRIPT_NAME'] = '/wp-admin/options-privacy.php';
		Evangtermine_Privacy::addPolicyContent();
		$this->assertSame( array( 'Evangelische Termine' ), $added );
	}

	public function test_names_the_default_host_and_the_operator_privacy_policy() {
		$html = Evangtermine_Privacy::getContent();
		$this->assertStringContainsString( '<code>www.evangelische-termine.de</code>', $html );
		$this->assertStringContainsString( 'href="https://www.evangelische-termine.de/datenschutz"', $html );
		$this->assertStringContainsString( 'et-live.obsv3.de-global-1.spacenet.cloud', $html );
	}

	public function test_names_the_configured_host() {
		$this->options = array(
			'ethost'     => 'Kalender.Example.org',
			'etprotocol' => 'https://',
		);
		$this->assertSame( 'kalender.example.org', Evangtermine_Privacy::getHost() );
		$this->assertStringContainsString( '<code>kalender.example.org</code>', Evangtermine_Privacy::getContent() );
		$html = Evangtermine_Privacy::getContent();
		$this->assertStringNotContainsString( '<code>www.evangelische-termine.de</code>', $html );
		// The privacy policy and the image host of the default host are not claimed for another host.
		$this->assertStringContainsString( 'href="https://kalender.example.org/datenschutz"', $html );
		$this->assertStringNotContainsString( 'www.evangelische-termine.de', $html );
		$this->assertStringNotContainsString( 'spacenet', $html );
	}

	/**
	 * @dataProvider unsafe_hosts
	 */
	public function test_rejected_host_is_not_named( $host ) {
		$this->options = array( 'ethost' => $host );
		$this->assertSame( '', Evangtermine_Privacy::getHost() );
		$html = Evangtermine_Privacy::getContent();
		$this->assertStringContainsString( '(no permitted host set)', $html );
		$this->assertStringNotContainsString( 'datenschutz', $html );
		$this->assertStringNotContainsString( '<script', $html );
	}

	public static function unsafe_hosts() {
		return array(
			'localhost'   => array( 'localhost' ),
			'private ip'  => array( '192.168.1.10' ),
			'markup'      => array( '"><script>alert(1)</script>' ),
			'with a path' => array( 'example.org/path' ),
		);
	}

	public function test_text_states_the_privacy_facts() {
		$html = Evangtermine_Privacy::getContent();
		$this->assertStringContainsString( 'Your IP address is not passed on', $html );
		$this->assertStringContainsString( 'sets no cookies', $html );
	}

	public function test_event_pages_serve_the_images_themselves() {
		$this->assertStringContainsString( 'in the detail view of an event', Evangtermine_Privacy::getContent() );
		$this->options = array( 'permalink_structure' => '/%postname%/' );
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				return 'evangtermine_event_pages_enabled' === $hook ? true : $value;
			}
		);
		$html = Evangtermine_Privacy::getContent();
		$this->assertStringContainsString( 'delivers them itself', $html );
		$this->assertStringContainsString( 'the detail view of an event that has no page', $html );
		$this->assertStringNotContainsString( 'Except for the mini calendar', $html );
	}

	public function test_map_is_described_only_where_visitors_can_load_it() {
		$this->assertStringNotContainsString( 'map of the place', Evangtermine_Privacy::getContent() );

		$tiles         = array();
		$this->options = array( 'permalink_structure' => '/%postname%/' );
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) use ( &$tiles ) {
				if ( 'evangtermine_map_tiles' === $hook ) {
					return array_merge( $value, $tiles );
				}
				return 'evangtermine_event_pages_enabled' === $hook ? true : $value;
			}
		);
		$html = Evangtermine_Privacy::getContent();
		$this->assertStringContainsString( 'server of OpenStreetMap (<code>tile.openstreetmap.org</code>)', $html );
		$this->assertStringContainsString( 'href="https://osmfoundation.org/wiki/Privacy_Policy"', $html );

		$tiles = array( 'url' => 'https://tiles.example.org/{z}/{x}/{y}.png' );
		$html  = Evangtermine_Privacy::getContent();
		$this->assertStringContainsString( 'server of tiles.example.org (<code>tiles.example.org</code>)', $html );
		$this->assertStringNotContainsString( 'penStreetMap', $html );

		$this->options['evangtermine_map'] = '0';
		$this->assertStringNotContainsString( 'map of the place', Evangtermine_Privacy::getContent() );
	}

	public function test_registers_the_text_with_the_privacy_guide() {
		Functions\when( 'wp_doing_ajax' )->justReturn( false );
		Functions\when( 'sanitize_text_field' )->returnArg();
		Functions\when( 'wp_unslash' )->returnArg();
		$_SERVER['SCRIPT_NAME'] = '/wp-admin/options-privacy.php';
		Functions\expect( 'wp_add_privacy_policy_content' )->once()->with( 'Evangelische Termine', \Mockery::type( 'string' ) );
		Evangtermine_Privacy::addPolicyContent();
		$this->addToAssertionCount( 1 );
	}
}
