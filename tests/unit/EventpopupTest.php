<?php
/**
 * Tests for the popup of the event pages: REST route and setting (issue #118).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_basepage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpopup.php';

class EventpopupTest extends Et_Data_Test_Case {

	/**
	 * Are the event pages active?
	 *
	 * @var bool
	 */
	private $enabled = true;

	protected function setUp(): void {
		parent::setUp();
		$this->options['permalink_structure'] = '/%postname%/';
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				return 'evangtermine_event_pages_enabled' === $hook ? $this->enabled : $value;
			}
		);
	}

	public function test_the_setting_is_auto_unless_it_has_another_valid_value(): void {
		$this->assertSame( 'auto', Evangtermine_Eventpopup::mode() );
		$this->options[ Evangtermine_Eventpopup::OPTION ] = 'never';
		$this->assertSame( 'never', Evangtermine_Eventpopup::mode() );
		$this->options[ Evangtermine_Eventpopup::OPTION ] = array( 'never' );
		$this->assertSame( 'auto', Evangtermine_Eventpopup::mode() );
	}

	public function test_without_event_pages_the_popup_of_the_calendar_page_stays_as_it_was(): void {
		$this->enabled                                    = false;
		$this->options[ Evangtermine_Eventpopup::OPTION ] = 'never';
		$this->assertSame( 'always', Evangtermine_Eventpopup::mode() );
		// The settings page keeps the stored value.
		$this->assertSame( 'never', Evangtermine_Eventpopup::stored() );
	}

	public function test_attribute_of_the_links(): void {
		$event = array(
			'id'         => '1001',
			'start_date' => '2026-11-12',
		);
		$this->assertSame( '1001:2026-11-12', Evangtermine_Eventpopup::attribute( $event ) );
		$this->options[ Evangtermine_Eventpopup::OPTION ] = 'never';
		$this->assertSame( '', Evangtermine_Eventpopup::attribute( $event ) );
	}

	/**
	 * @dataProvider decisions
	 */
	public function test_every_decision_has_the_status_of_the_event_page( string $decision, int $status ): void {
		$this->assertSame( $status, Evangtermine_Eventpage::status_of( $decision ) );
		if ( 200 !== $status ) {
			$this->assertNotSame( Evangtermine_Eventpage::notice_text( 0 ), Evangtermine_Eventpage::notice_text( $status ) );
		}
	}

	public static function decisions(): array {
		return array(
			array( Evangtermine_Scope::ALLOW, 200 ),
			array( Evangtermine_Scope::NOT_FOUND, 404 ),
			array( Evangtermine_Scope::GONE, 410 ),
			array( Evangtermine_Scope::DELETED, 410 ),
			array( Evangtermine_Scope::RATE_LIMITED, 429 ),
			array( Evangtermine_Scope::UNAVAILABLE, 503 ),
			array( 'something else', 404 ),
		);
	}
}
