<?php
/**
 * Tests of the list output of the JSON mode (issue #116): query parameters, click target, date notation.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once __DIR__ . '/class-et-test-case.php';

class ListviewTest extends Et_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'add_query_arg' )->alias(
			function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
	}

	private function event( array $fields = array() ): array {
		return array_merge(
			Evangtermine_Eventmodel::normalise(
				array(
					'ID'        => '8160643',
					'START'     => '2026-11-12 14:30:00',
					'START_RFC' => '2026-11-12T14:30:00.000+01:00',
					'END_RFC'   => '2026-11-12T16:30:00.000+01:00',
					'DATUM'     => 'Donnerstag, 12.11. 14:30-16:30 Uhr',
				)
			),
			$fields
		);
	}

	public function test_params_drop_the_local_values_and_keep_the_query(): void {
		$query = $this->make_query(
			array(
				'vid'      => '1475',
				'encoding' => 'iso',
			),
			ET_TEMPLATE_TEASER_WIDGET
		);
		$query->setEtParameters(
			array(
				'title'                => 'Termine',
				'mode'                 => 'json',
				'css'                  => 'nocss',
				'exp-start'            => '0',
				'exp-period'           => '30',
				'additionalParameters' => 'kk=12&tags=a%2Cb&tpl=9',
			)
		);
		$params = Evangtermine_Listview::build_params( $query );
		$this->assertSame( '1475', $params['vid'] );
		$this->assertSame( '0', $params['exp-start'] );
		$this->assertSame( '30', $params['exp-period'] );
		$this->assertSame( '12', $params['kk'] );
		$this->assertSame( 'a,b', $params['tags'] );
		foreach ( array( 'title', 'mode', 'css', 'encoding', 'tpl', 'additionalParameters' ) as $local ) {
			$this->assertArrayNotHasKey( $local, $params );
		}
	}

	public function test_click_target_is_built_in_one_place(): void {
		$context = array(
			'kind'      => Evangtermine_Listview::KIND_VERANSTALTER,
			'remote'    => 'https://www.evangelische-termine.de',
			'link_args' => array( 'q' => 'Chor' ),
			'base_url'  => 'https://example.test/termine/',
		);
		$link    = Evangtermine_Listview::event_url( $this->event(), $context );
		$this->assertSame( 'https://example.test/termine/?q=Chor&etID=8160643', $link['url'] );
		$this->assertFalse( $link['new_window'] );

		foreach ( array( Evangtermine_Listview::KIND_TEASER, Evangtermine_Listview::KIND_SIDEBAR ) as $kind ) {
			$link = Evangtermine_Listview::event_url( $this->event(), array_merge( $context, array( 'kind' => $kind ) ) );
			$this->assertSame( 'https://www.evangelische-termine.de/veranstaltung_im_detail8160643.html', $link['url'] );
			$this->assertTrue( $link['new_window'] );
		}

		// No usable host: no link at all instead of a broken one.
		$link = Evangtermine_Listview::event_url( $this->event(), array_merge( $context, array( 'kind' => Evangtermine_Listview::KIND_TEASER, 'remote' => '' ) ) );
		$this->assertSame( '', $link['url'] );
	}

	public function test_date_notation_of_the_calendar(): void {
		$parts = Evangtermine_Listview::date_parts( $this->event() );
		$this->assertSame( 'Do, 12.11.', $parts['day'] );
		$this->assertSame( '14:30-16:30 Uhr', $parts['time'] );

		$parts = Evangtermine_Listview::date_parts( $this->event( array( 'start' => '2026-11-12 18:00:00', 'end_rfc' => '' ) ) );
		$this->assertSame( '18 Uhr', $parts['time'] );

		$parts = Evangtermine_Listview::date_parts( $this->event( array( 'start' => '2026-11-12 09:30:00', 'end_rfc' => '2026-11-12T11:00:00.000+01:00' ) ) );
		$this->assertSame( '9:30-11 Uhr', $parts['time'] );

		$parts = Evangtermine_Listview::date_parts( $this->event( array( 'all_day' => true ) ) );
		$this->assertSame( 'Do, 12.11.', $parts['day'] );
		$this->assertSame( '', $parts['time'] );
	}

	public function test_several_days_and_jeweils_use_the_text_of_the_calendar(): void {
		$multi = $this->event( array( 'end_rfc' => '2026-11-14T12:00:00.000+01:00', 'date_text' => 'Donnerstag, 12.11. 14:30 Uhr - Samstag, 14.11.' ) );
		$parts = Evangtermine_Listview::date_parts( $multi );
		$this->assertSame( 'Donnerstag, 12.11. 14:30 Uhr - Samstag, 14.11.', $parts['text'] );

		$jeweils = $this->event( array( 'mode' => 'jeweils', 'date_text' => 'Mo, 2.11. - Fr, 6.11. jeweils 10-12 Uhr' ) );
		$this->assertSame( 'Mo, 2.11. - Fr, 6.11. jeweils 10-12 Uhr', Evangtermine_Listview::date_parts( $jeweils )['text'] );
	}

	public function test_month_label(): void {
		$this->assertSame( 'November 2026', Evangtermine_Listview::month_label( $this->event() ) );
		$this->assertSame( 'März 2027', Evangtermine_Listview::month_label( $this->event( array( 'start_date' => '2027-03-01' ) ) ) );
		$this->assertSame( '', Evangtermine_Listview::month_label( $this->event( array( 'start_date' => '' ) ) ) );
	}

	public function test_templates_render_escaped_rows_month_bars_and_pager(): void {
		Functions\stubs(
			array(
				'esc_html'      => static function ( $v ) {
					return htmlspecialchars( (string) $v, ENT_QUOTES );
				},
				'esc_html__'    => static function ( $v ) {
					return htmlspecialchars( (string) $v, ENT_QUOTES );
				},
				'esc_attr__'    => static function ( $v ) {
					return htmlspecialchars( (string) $v, ENT_QUOTES );
				},
				'esc_html_e'    => static function ( $v ) {
					echo htmlspecialchars( (string) $v, ENT_QUOTES );
				},
				'esc_attr_e'    => static function ( $v ) {
					echo htmlspecialchars( (string) $v, ENT_QUOTES );
				},
			)
		);
		$events = array(
			$this->event( array( 'title' => 'Konzert <script>x</script>', 'description_short' => "Eins\r\nZwei <b>x</b>" ) ),
			$this->event( array( 'id' => '2', 'start_date' => '2026-12-02', 'start' => '2026-12-02 09:00:00', 'end_rfc' => '', 'highlight' => 'high' ) ),
		);
		$html   = Evangtermine_Listview::template(
			'list',
			array(
				'kind'      => Evangtermine_Listview::KIND_VERANSTALTER,
				'events'    => $events,
				'per_page'  => 2,
				'total'     => 5,
				'page'      => 2,
				'link_args' => array(),
				'remote'    => 'https://www.evangelische-termine.de',
				'base_url'  => 'https://example.test/termine/',
			)
		);
		$this->assertStringContainsString( 'Konzert &lt;script&gt;x&lt;/script&gt;', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( 'Eins<br>', $html );
		$this->assertStringContainsString( 'Zwei &lt;b&gt;x&lt;/b&gt;', $html );
		$this->assertSame( 2, substr_count( $html, 'class="monthbar"' ) );
		$this->assertStringContainsString( 'et_highlight', $html );
		$this->assertStringContainsString( 'href="https://example.test/termine/?etID=8160643"', $html );
		// 5 events on pages of 2: three pages, two pagers, page 2 is the current one.
		$this->assertSame( 2, substr_count( $html, 'aria-current="page"' ) );
	}

	public function test_page_url_uses_the_et_page_parameter_and_keeps_the_filters(): void {
		$context = array(
			'link_args' => array( 'et_q' => 'Chor' ),
			'base_url'  => 'https://example.test/termine/',
		);
		$this->assertSame( 'https://example.test/termine/?et_q=Chor', Evangtermine_Listview::page_url( $context, 1 ) );
		$this->assertSame( 'https://example.test/termine/?et_q=Chor&et_page=3', Evangtermine_Listview::page_url( $context, 3 ) );
	}
}
