<?php
/**
 * Tests of the panels template of the JSON mode (issue #120): date label, escaping, click target.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_imageproxy.php';
require_once __DIR__ . '/class-et-test-case.php';

class PanelsTemplateTest extends Et_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'esc_html' )->alias(
			function ( $text ) {
				return htmlspecialchars( (string) $text, ENT_QUOTES );
			}
		);
		Functions\when( 'esc_html__' )->returnArg();
	}

	private function render( array $events ): string {
		return Evangtermine_Listview::template(
			'panels',
			array(
				'kind'      => Evangtermine_Listview::KIND_PANELS,
				'remote'    => 'https://www.evangelische-termine.de',
				'events'    => $events,
				'link_args' => array(),
				'base_url'  => '',
			)
		);
	}

	private function event( array $raw = array() ): array {
		return Evangtermine_Eventmodel::normalise(
			array_merge(
				array(
					'ID'           => '1001',
					'START'        => '2026-11-12 14:30:00',
					'START_RFC'    => '2026-11-12T14:30:00.000+01:00',
					'END_RFC'      => '2026-11-12T16:30:00.000+01:00',
					'DATUM'        => 'Donnerstag, 12.11. 14:30-16:30 Uhr',
					'_event_TITLE' => 'Offener Kreis',
					'_place_NAME'  => 'Gemeindehaus',
				),
				$raw
			)
		);
	}

	public function test_tile_shows_date_with_year_title_place_and_remote_link(): void {
		$html = $this->render( array( $this->event() ) );
		$this->assertStringContainsString( '<div class="et-datum"><span>Do, 12.11.2026 <span class="et_time" style="white-space:nowrap">14:30-16:30' . "\u{00A0}" . 'Uhr</span></span></div>', $html );
		$this->assertStringContainsString( 'Offener Kreis', $html );
		$this->assertStringContainsString( '<p>Gemeindehaus</p>', $html );
		$this->assertStringContainsString( 'href="https://www.evangelische-termine.de/veranstaltung_im_detail1001.html"', $html );
		$this->assertStringContainsString( 'target="_blank" rel="noopener"', $html );
	}

	public function test_no_image_and_no_script_without_image_data(): void {
		$html = $this->render( array( $this->event() ) );
		$this->assertStringContainsString( '<div class="et_placeholder" aria-hidden="true"></div>', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
	}

	public function test_markup_from_the_calendar_is_escaped(): void {
		$html = $this->render( array( $this->event( array( '_event_TITLE' => '<script>alert(1)</script>' ) ) ) );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_multi_day_event_uses_the_text_of_the_calendar(): void {
		$html = $this->render(
			array(
				$this->event(
					array(
						'END_RFC' => '2026-11-14T12:00:00.000+01:00',
						'DATUM'   => 'Do, 12.11. - Sa, 14.11.',
					)
				),
			)
		);
		$this->assertStringContainsString( '<div class="et-datum"><span>Do, 12.11. - Sa, 14.11.</span></div>', $html );
	}

	public function test_empty_list_shows_the_message(): void {
		$html = $this->render( array() );
		$this->assertStringContainsString( 'et_empty', $html );
		$this->assertStringNotContainsString( 'panels1', $html );
	}
}
