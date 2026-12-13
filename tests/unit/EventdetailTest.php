<?php
/**
 * Tests for the event detail template and the local iCal file (issue #112).
 *
 * @package evangtermine
 */

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_kses.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_imageproxy.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_ical.php';
require_once ET_BASE_PATH . '/application/views/class.evangtermine_eventdetail.php';

class EventdetailTest extends Et_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'esc_html' )->alias(
			function ( $value ) {
				return htmlspecialchars( (string) $value, ENT_QUOTES );
			}
		);
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'esc_url' )->alias(
			function ( $url, $protocols = null ) {
				return preg_match( '#^(https?|mailto):#i', (string) $url ) ? htmlspecialchars( (string) $url, ENT_QUOTES ) : '';
			}
		);
		Functions\when( 'is_email' )->alias(
			function ( $value ) {
				return false !== filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : false;
			}
		);
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		// The real wp_kses() of WordPress core, as in KsesTest (a Brain Monkey stand-in would stay defined for other tests).
		if ( ! function_exists( 'wp_kses' ) ) {
			$dir  = getenv( 'WP_CORE_DIR' );
			$file = $dir ? rtrim( $dir, '/\\' ) . '/wp-includes/kses.php' : '';
			if ( '' === $file || ! is_readable( $file ) ) {
				$this->markTestSkipped( 'Set WP_CORE_DIR to a WordPress directory to run the template tests.' );
			}
			require_once $file;
		}
		Functions\when( 'date_i18n' )->alias(
			function ( $format, $timestamp, $gmt ) {
				return gmdate( str_replace( 'l, j. F Y', 'D, j.n.Y', $format ), $timestamp );
			}
		);
	}

	private function event( array $override = array() ): array {
		return array_replace_recursive(
			Evangtermine_Eventmodel::normalise(
				array(
					'ID'                       => '8160643',
					'_event_TITLE'             => 'Konzert <b>live</b>',
					'SUBTITLE'                 => 'Mit "Chor"',
					'DATUM'                    => 'Mittwoch, 2.12. 18 Uhr',
					'START'                    => '2026-12-02 18:00:00',
					'START_RFC'                => '2026-12-02T18:00:00.000+01:00',
					'END_RFC'                  => '2026-12-02T19:30:00.000+01:00',
					'_event_LONG_DESCRIPTION'  => "Erste Zeile\r\nZweite Zeile\r\n\r\nNeuer Absatz <script>",
					'_event_LINK'              => 'https://example.org/x',
					'_event_EVENTTYPE'         => 'Konzert',
					'_event_PEOPLE'            => 'Kinder',
					'_event_LANG'              => 'Deutsch',
					'_event_ACCESS'            => 'Induktive Höranlage',
					'CHANNELS'                 => 'A,B',
					'_place_NAME'              => 'Kirche',
					'_place_STREET_NR'         => 'Weg 1',
					'_place_ZIP'               => '86159',
					'_place_CITY'              => 'Augsburg',
					'_place_GLAT'              => '48.333697',
					'_place_GLONG'             => '10.901513',
					'_place_INFO'              => "Bus 2\r\nHaltestelle Mitte",
					'_person_NAME'             => 'Anna',
					'_person_SURNAME'          => 'Muster',
					'_person_EMAIL'            => 'anna@example.org',
				),
				array(
					'Referent:innen' => 'Pfr. <strong>X</strong><script>alert(1)</script>',
					'Kontakt'        => 'covered',
					'Leer'           => '',
				)
			),
			$override
		);
	}

	public function test_renders_the_fields_escaped(): void {
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) );

		$this->assertStringContainsString( '<h1 class="et_event_title" id="et_event_title_8160643">Konzert &lt;b&gt;live&lt;/b&gt;</h1>', $html );
		$this->assertStringContainsString( 'Mit &quot;Chor&quot;', $html );
		$this->assertStringContainsString( '<time datetime="2026-12-02T18:00:00.000+01:00">Mittwoch, 2.12. 18 Uhr</time>', $html );
		$this->assertStringContainsString( 'Erste Zeile<br />', $html );
		$this->assertStringContainsString( '<p>Neuer Absatz &lt;script&gt;</p>', $html );
		$this->assertStringContainsString( 'Bus 2<br />', $html );
		$this->assertStringContainsString( 'href="mailto:anna@example.org"', $html );
		$this->assertStringContainsString( '>example.org</a>', $html );
		$this->assertStringContainsString( '<dt>Accessibility</dt><dd>Induktive Höranlage</dd>', $html );
		$this->assertStringContainsString( '<dt>Channels</dt><dd>A, B</dd>', $html );
		$this->assertStringContainsString( 'data-et-print', $html );
	}

	public function test_the_title_can_be_left_to_the_page_heading(): void {
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1, 'show_title' => false ) );

		$this->assertStringNotContainsString( 'et_event_title', $html );
		$this->assertStringNotContainsString( '<h1', $html );
		$this->assertStringContainsString( 'aria-label="Konzert &lt;b&gt;live&lt;/b&gt;"', $html );
		$this->assertStringNotContainsString( 'aria-labelledby="et_event_title', $html );
		$this->assertStringContainsString( '<p class="et_event_subtitle">Mit &quot;Chor&quot;</p>', $html );
	}

	public function test_detail_block_is_filtered_and_covered_labels_are_skipped(): void {
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) );

		$this->assertStringContainsString( '<dt>Referent:innen</dt><dd>Pfr. <strong>X</strong>alert(1)</dd>', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'covered', $html );
		$this->assertStringNotContainsString( '<dt>Leer</dt>', $html );
	}

	public function test_openstreetmap_link_without_google(): void {
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) );

		$this->assertStringContainsString( 'https://www.openstreetmap.org/?mlat=48.333697&amp;mlon=10.901513#map=17/48.333697/10.901513', $html );
		$this->assertStringNotContainsString( 'google', $html );
		$this->assertSame( '', Evangtermine_Eventdetail::map_link( array( 'lat' => 'x', 'lng' => '1' ) ) );
		$this->assertSame( '', Evangtermine_Eventdetail::map_link( array( 'lat' => '0', 'lng' => '0' ) ) );
		$this->assertSame( '', Evangtermine_Eventdetail::map_link( array( 'lat' => '91', 'lng' => '1' ) ) );
	}

	public function test_empty_fields_produce_no_markup(): void {
		$html = Evangtermine_Eventdetail::render(
			Evangtermine_Eventmodel::normalise( array( 'ID' => '5', '_event_TITLE' => 'Nur Titel' ) ),
			array( 'print' => false, 'now' => 1 )
		);

		$this->assertStringContainsString( 'Nur Titel', $html );
		foreach ( array( 'et_event_place', 'et_event_contact', 'et_event_meta', 'et_event_details', 'et_event_when', 'et_event_link', 'et_event_actions', 'et_event_subtitle', 'et_event_image' ) as $class ) {
			$this->assertStringNotContainsString( $class, $html );
		}
	}

	public function test_javascript_link_and_bad_email_are_dropped(): void {
		$html = Evangtermine_Eventdetail::render(
			$this->event( array( 'link' => 'javascript:alert(1)', 'person' => array( 'email' => 'not an email' ) ) ),
			array( 'now' => 1 )
		);

		$this->assertStringNotContainsString( 'javascript', $html );
		$this->assertStringNotContainsString( 'mailto', $html );
	}

	public function test_title_level_for_the_popup(): void {
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'title_level' => 2, 'now' => 1 ) );

		$this->assertStringContainsString( '<h2 class="et_event_title"', $html );
		$this->assertStringContainsString( '<h3 id="et_place_h_8160643">Place</h3>', $html );
	}

	public function test_past_note(): void {
		$past   = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => strtotime( '2027-01-01' ) ) );
		$future = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => strtotime( '2026-01-01' ) ) );

		$this->assertStringContainsString( 'et_event_past', $past );
		$this->assertStringNotContainsString( 'et_event_past', $future );
	}

	public function test_ical_link_only_with_url(): void {
		$with    = Evangtermine_Eventdetail::render( $this->event(), array( 'ical_url' => 'https://example.test/e.ics', 'now' => 1 ) );
		$without = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) );

		$this->assertStringContainsString( 'class="et_ical" href="https://example.test/e.ics"', $with );
		$this->assertStringNotContainsString( 'et_ical', $without );
	}

	public function test_fields_filter_can_remove_and_add_sections(): void {
		Filters\expectApplied( 'evangtermine_event_fields' )->once()->andReturnUsing(
			function ( $sections ) {
				unset( $sections['place'] );
				$sections['extra'] = '<p class="x">extra</p>';
				return $sections;
			}
		);
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) );

		$this->assertStringNotContainsString( 'et_event_place', $html );
		$this->assertStringContainsString( '<p class="x">extra</p>', $html );
	}

	public function test_date_fallback_without_remote_text(): void {
		$event = $this->event( array( 'date_text' => '' ) );
		$html  = Evangtermine_Eventdetail::render( $event, array( 'now' => 1 ) );
		$this->assertStringContainsString( 'Wed, 2.12.2026, 18:00 o&#039;clock to 19:30 o&#039;clock', $html );

		$all_day = Evangtermine_Eventdetail::render( $this->event( array( 'date_text' => '', 'all_day' => true ) ), array( 'now' => 1 ) );
		$this->assertStringContainsString( 'Wed, 2.12.2026</time>', $all_day );

		$multi = Evangtermine_Eventdetail::render( $this->event( array( 'date_text' => '', 'end_rfc' => '2026-12-04T10:00:00.000+01:00' ) ), array( 'now' => 1 ) );
		$this->assertStringContainsString( 'Wed, 2.12.2026, 18:00 o&#039;clock to Fri, 4.12.2026, 10:00 o&#039;clock', $multi );

		$each = Evangtermine_Eventdetail::render( $this->event( array( 'date_text' => '', 'mode' => 'jeweils', 'end_rfc' => '2026-12-04T19:30:00.000+01:00' ) ), array( 'now' => 1 ) );
		$this->assertStringContainsString( 'Wed, 2.12.2026 to Fri, 4.12.2026, each day 18:00 o&#039;clock to 19:30 o&#039;clock', $each );
	}

	public function test_ical_single_event(): void {
		$ics = Evangtermine_Ical::build( $this->event(), 'https://example.test/e/8160643/', 1700000000 );

		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\n", $ics );
		$this->assertStringContainsString( "UID:et-8160643@evangelische-termine\r\n", $ics );
		$this->assertStringContainsString( "DTSTAMP:20231114T221320Z\r\n", $ics );
		$this->assertStringContainsString( "DTSTART:20261202T170000Z\r\n", $ics );
		$this->assertStringContainsString( "DTEND:20261202T183000Z\r\n", $ics );
		$this->assertStringContainsString( "SUMMARY:Konzert <b>live</b>\r\n", $ics );
		$this->assertStringContainsString( "LOCATION:Kirche\\, Weg 1\\, 86159 Augsburg\r\n", $ics );
		$this->assertStringContainsString( "GEO:48.333697;10.901513\r\n", $ics );
		$this->assertStringContainsString( "URL:https://example.test/e/8160643/\r\n", $ics );
		$this->assertStringEndsWith( "END:VCALENDAR\r\n", $ics );
	}

	public function test_ical_all_day_and_jeweils(): void {
		$all_day = Evangtermine_Ical::build( $this->event( array( 'all_day' => true ) ), '', 1 );
		$this->assertStringContainsString( "DTSTART;VALUE=DATE:20261202\r\n", $all_day );
		$this->assertStringContainsString( "DTEND;VALUE=DATE:20261203\r\n", $all_day );

		$each = Evangtermine_Ical::build( $this->event( array( 'mode' => 'jeweils', 'end_rfc' => '2026-12-04T19:30:00.000+01:00' ) ), '', 1 );
		$this->assertStringContainsString( "DTSTART;TZID=Europe/Berlin:20261202T180000\r\n", $each );
		$this->assertStringContainsString( "DTEND;TZID=Europe/Berlin:20261202T193000\r\n", $each );
		$this->assertStringContainsString( "BEGIN:VTIMEZONE\r\n", $each );
		$this->assertStringContainsString( "RRULE:FREQ=DAILY;UNTIL=20261204T183000Z\r\n", $each );
	}

	public function test_ical_escapes_and_folds_and_needs_a_start(): void {
		$long = Evangtermine_Ical::build( $this->event( array( 'title' => str_repeat( 'Überschrift; ', 12 ) ) ), '', 1 );
		foreach ( explode( "\r\n", $long ) as $line ) {
			$this->assertLessThanOrEqual( 75, strlen( $line ) );
		}
		$this->assertStringContainsString( '\\;', $long );
		$this->assertSame( '', Evangtermine_Ical::build( array( 'id' => '1', 'start_rfc' => '' ) ) );
		$this->assertSame( '', Evangtermine_Ical::build( $this->event( array( 'id' => "\r\n" ) ), '', 1 ) );
		$this->assertStringContainsString( "UID:et-1X2@evangelische-termine\r\n", Evangtermine_Ical::build( $this->event( array( 'id' => "1\r\nX:2" ) ), '', 1 ) );
	}
}
