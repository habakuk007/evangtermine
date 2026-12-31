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
require_once ET_BASE_PATH . '/application/models/class.evangtermine_eventfields.php';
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
				return preg_match( '#^(https?|mailto|tel):#i', (string) $url ) ? htmlspecialchars( (string) $url, ENT_QUOTES ) : '';
			}
		);
		Functions\when( 'is_email' )->alias(
			function ( $value ) {
				return false !== filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : false;
			}
		);
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		// antispambot() of WordPress core encodes characters at random; the stand-in encodes every second one, deterministic.
		Functions\when( 'antispambot' )->alias(
			function ( $email, $hex_encoding = 0 ) {
				$out = '';
				foreach ( str_split( (string) $email ) as $i => $char ) {
					$out .= 0 === $i % 2 ? ( $hex_encoding ? '&#x' . dechex( ord( $char ) ) . ';' : '&#' . ord( $char ) . ';' ) : $char;
				}
				return $out;
			}
		);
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
					'_person_NAME'             => 'Anna Muster',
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
		$this->assertStringContainsString( '<time datetime="2026-12-02T18:00:00.000+01:00">Mittwoch, 2.12.2026, <span class="et_time" style="white-space:nowrap">18' . "\u{00A0}" . 'Uhr</span></time>', $html );
		$this->assertStringContainsString( 'Erste Zeile<br />', $html );
		$this->assertStringContainsString( '<p>Neuer Absatz &lt;script&gt;</p>', $html );
		$this->assertStringContainsString( 'Bus 2<br />', $html );
		$this->assertStringContainsString( 'href="mailto:anna@example.org"', $html );
		$this->assertStringContainsString( '>example.org</a>', $html );
		$this->assertStringContainsString( '<dt>Accessibility</dt><dd>Induktive Höranlage</dd>', $html );
		$this->assertStringNotContainsString( 'Channels', $html );
		$this->assertStringNotContainsString( 'A, B', $html );
		$this->assertStringContainsString( 'data-et-print', $html );
	}

	/**
	 * Issue #315: AMP removes JavaScript, so the print button would do nothing; iCal is a link and stays.
	 */
	public function test_no_print_button_on_amp_pages(): void {
		\Brain\Monkey\Filters\expectApplied( 'evangtermine_is_amp' )->andReturn( true );
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1, 'ical_url' => 'https://example.org/ical/' ) );
		$this->assertStringNotContainsString( 'data-et-print', $html );
		$this->assertStringContainsString( 'class="et_ical"', $html );
	}

	/**
	 * Issue #294: the `detail` block repeats texts with labels that differ per input mask.
	 */
	public function test_detail_values_that_are_already_shown_are_skipped(): void {
		$event = $this->event(
			array(
				'description_short' => "Tee & Kaffee\r\nim Garten",
				'detail'            => array(
					'Kurzbeschreibung / Untertitel' => 'Tee &amp; Kaffee<br />im Garten',
					'Internetadresse'               => 'https://example.org/x/',
					'Anmeldung'                     => 'Unter https://example.org/a?b=1&amp;c=2.',
					'Mehr'                          => '<a href="https://example.org/m">https://example.org/m</a>',
				),
			)
		);
		$html  = Evangtermine_Eventdetail::render( $event, array( 'now' => 1 ) );

		$this->assertStringNotContainsString( 'Kurzbeschreibung', $html );
		$this->assertStringNotContainsString( 'Internetadresse', $html );
		$this->assertStringContainsString( 'Unter <a class="et_url" href="https://example.org/a?b=1&amp;c=2" rel="noopener noreferrer">https://example.org/a?b=1&amp;c=2</a>.', $html );
		$this->assertSame( 2, substr_count( $html, 'https://example.org/m' ) );
	}

	/**
	 * Issue #330: the same list has commas in the structured field and semicolons in the `detail` block.
	 */
	public function test_lists_with_other_separators_are_repetitions(): void {
		$event = $this->event(
			array(
				'type'   => 'Gruppen / Kreise, Sonstiges, Meditation / spirituelle Angebote',
				'people' => 'Jugendliche, Erwachsene',
				'detail' => array(
					'Art der Veranstaltung' => 'Gruppen / Kreise; Sonstiges; Meditation / spirituelle Angebote',
					'Zielgruppe'            => 'Jugendliche; Erwachsene',
					'Veranstaltungsart'     => 'Gruppen / Kreise; Vortrag',
				),
			)
		);
		$html  = Evangtermine_Eventdetail::render( $event, array( 'now' => 1 ) );
		$this->assertSame( 1, substr_count( $html, 'spirituelle Angebote' ) );
		$this->assertStringNotContainsString( 'Art der Veranstaltung', $html );
		$this->assertSame( 1, substr_count( $html, 'Erwachsene' ) );
		$this->assertStringContainsString( 'Gruppen / Kreise; Vortrag', $html );
	}

	/**
	 * D63: one line works like a small headline, a longer text like an opening paragraph.
	 *
	 * @dataProvider short_descriptions
	 */
	public function test_short_description_has_a_style_for_its_length( string $text, string $class ): void {
		$html = Evangtermine_Eventdetail::render( $this->event( array( 'description_short' => $text ) ), array( 'now' => 1 ) );
		$this->assertStringContainsString( '<p class="' . $class . '">', $html );
		$this->assertSame( 1, substr_count( $html, 'et_event_lead"' ) + substr_count( $html, 'et_event_lead_line"' ) );
	}

	public static function short_descriptions(): array {
		return array(
			'one line'      => array( 'Lesen und diskutieren', 'et_event_lead et_event_lead_line' ),
			'80 characters' => array( ' ' . str_repeat( 'ä', 80 ) . "\r\n", 'et_event_lead et_event_lead_line' ),
			'81 characters' => array( str_repeat( 'ä', 81 ), 'et_event_lead' ),
			'two lines'     => array( "Tee\r\nim Garten", 'et_event_lead' ),
		);
	}

	/**
	 * HTML of one part of the event.
	 */
	private function part( string $html, string $class ): string {
		return preg_match( '#<(section|dl) class="(?:[^"]* )?' . $class . '"[^>]*>.*?</\\1>#s', $html, $found ) ? $found[0] : '';
	}

	/**
	 * D59: the fields of the input mask stand where a visitor looks for them.
	 */
	public function test_detail_fields_are_sorted_for_visitors(): void {
		$event = $this->event(
			array(
				'people' => 'Alle Zielgruppen',
				'detail' => array(
					'Bereich'                                  => 'Gottesdienste im Freien',
					'Regierungsbezirk'                         => 'Mittelfranken',
					'musikalische Kategorie'                   => 'Gesang/Chormusik',
					'Pfarramt'                                 => 'Dekanat Musterstadt',
					'Telefon des Pfarramtes'                   => '0911 123456 0',
					'Emailadresse des Pfarramts'               => 'amt@example.org',
					'politische Gemeinde des Gottesdienstortes' => 'Augsburg',
					'Verantwortlich'                           => 'Anna Muster',
					'Treffpunkt / Wegbeschreibung'             => 'Am Brunnen',
					'Eintritt'                                 => 'Eintritt frei',
					'Ausweichtermin und/oder Ort'              => 'Auch bei Regen (Entfällt bei Unwetter). Infos über den Infokanal der Gemeinde.',
					'Bergbahn'                                 => 'Nein',
					'familienfreundlich'                       => 'Ja',
					'Abendmahl'                                => 'Nein',
					'Handlungsfeld'                            => 'Intern',
					'Anmeldung nötig'                          => 'Nein',
					'Saal'                                     => 'keine Angabe',
				),
			)
		);
		$html  = Evangtermine_Eventdetail::render( $event, array( 'now' => 1 ) );

		$facts = $this->part( $html, 'et_event_facts' );
		$this->assertStringContainsString( '<div class="et_fact et_fact_price"><dt>Eintritt</dt><dd>Eintritt frei</dd></div>', $facts );
		$this->assertStringContainsString( '<div class="et_fact et_fact_weather et_fact_long"><dt>Ausweichtermin und/oder Ort</dt>', $facts );
		$this->assertStringContainsString( '<div class="et_fact et_fact_people et_fact_yes"><dt>Familienfreundlich</dt><dd><span class="screen-reader-text">Ja</span></dd></div>', $facts );
		$this->assertStringContainsString( '<dt>Abendmahl</dt><dd>Nein</dd>', $facts );

		$this->assertStringContainsString( 'Am Brunnen', $this->part( $html, 'et_event_place' ) );
		$contact = $this->part( $html, 'et_event_contact' );
		$this->assertStringContainsString( 'Dekanat Musterstadt', $contact );
		$this->assertStringContainsString( '<div class="et_field_value noTypo"><a href="tel:09111234560">0911 123456 0</a>', $contact );
		$this->assertStringContainsString( 'et_field_email', $contact );
		$this->assertStringNotContainsString( 'amt@example.org', $html ); // antispambot().
		$this->assertSame( 1, substr_count( $contact, 'Anna Muster' ) );  // The contact person is in charge: once.

		$this->assertLessThan( strpos( $facts, 'Ausweichtermin' ), strpos( $facts, 'Familienfreundlich' ) ); // Short ones first.

		foreach ( array( 'Bereich', 'Regierungsbezirk', 'Musikalische Kategorie' ) as $label ) {
			$this->assertStringContainsString( '<dt>' . $label . '</dt>', $this->part( $html, 'et_event_meta' ) );
		}
		// Not known, so it stays, also with "Nein".
		$this->assertStringContainsString( '<dt>Anmeldung nötig</dt><dd>Nein</dd>', $this->part( $html, 'et_event_more' ) );
		foreach ( array( 'Bergbahn', 'politische Gemeinde', 'Handlungsfeld', 'keine Angabe', 'Alle Zielgruppen' ) as $hidden ) {
			$this->assertStringNotContainsString( $hidden, $html );
		}

		// The description leads, then what a visitor needs to know (wish of the pilot).
		$this->assertLessThan( strpos( $html, 'et_event_facts' ), strpos( $html, 'et_event_text' ) );
		$this->assertLessThan( strpos( $html, 'et_event_more' ), strpos( $html, 'et_event_facts' ) );
	}

	public function test_the_person_in_charge_comes_first(): void {
		$detail = array(
			'Pfarramt'              => 'Dekanat',
			'Telefon des Pfarramtes' => '0911 1234',
			'Verantwortlich'        => 'Max Beispiel',
		);
		$html   = $this->part( Evangtermine_Eventdetail::render( $this->event( array( 'detail' => $detail ) ), array( 'now' => 1 ) ), 'et_event_contact' );
		$this->assertMatchesRegularExpression( '/Max Beispiel.*Dekanat.*0911 1234/s', $html );
	}

	public function test_another_town_than_that_of_the_place_stays(): void {
		$html = Evangtermine_Eventdetail::render( $this->event( array( 'detail' => array( 'politische Gemeinde des Gottesdienstortes' => 'Oberstdorf' ) ) ), array( 'now' => 1 ) );
		$this->assertStringContainsString( 'Oberstdorf', $this->part( $html, 'et_event_place' ) );
	}

	/**
	 * @dataProvider phone_numbers
	 */
	public function test_phone_numbers( string $text, string $href ): void {
		$html = Evangtermine_Eventdetail::render( $this->event( array( 'detail' => array( 'Telefon des Pfarramtes' => $text ) ) ), array( 'now' => 1 ) );
		if ( '' === $href ) {
			$this->assertStringNotContainsString( 'tel:', $html );
			$this->assertStringContainsString( $text, $html );
		} else {
			$this->assertStringContainsString( 'href="' . $href . '"', $html );
		}
	}

	public static function phone_numbers(): array {
		return array(
			'spaces'       => array( '08322 1015', 'tel:083221015' ),
			'country code' => array( '+49 (0)911 / 12-34', 'tel:+499111234' ),
			'00 as plus'   => array( '0049 (0)911 1234', 'tel:00499111234' ),
			'slash'        => array( '0911 / 123456', 'tel:0911123456' ),
			'zero inside'  => array( '0911 / 1234-0', 'tel:091112340' ),
			'two numbers'  => array( '08322 1015 / 08322 1016', '' ),
			'two, short'   => array( '0911 1234 0911 5678', '' ),
			'too long'     => array( '0911 1234567890 123456', '' ),
			'a text'       => array( '0911 1234 (nur vormittags)', '' ),
		);
	}

	public function test_ticket_shop_is_a_button(): void {
		$shop = array(
			'Ticketshop' => 'https://tickets.example/7',
			'Button'     => 'Karten <b>kaufen</b>',
		);
		$html = Evangtermine_Eventdetail::render( $this->event( array( 'detail' => $shop ) ), array( 'now' => 1 ) );
		$this->assertMatchesRegularExpression( '#<a class="et_form_link" href="https://tickets\.example/7" rel="noopener noreferrer">Karten\s+kaufen</a>#', $html );
		$this->assertStringNotContainsString( '<dt>Button</dt>', $html );

		// Labels with a colon; "keine Angabe" is no text for the button.
		$html = Evangtermine_Eventdetail::render( $this->event( array( 'detail' => array( 'Ticketshop:' => 'https://tickets.example/7', 'Button:' => 'keine Angabe' ) ) ), array( 'now' => 1 ) );
		$this->assertStringContainsString( 'rel="noopener noreferrer">Tickets</a>', $html );
		$this->assertStringNotContainsString( 'Ticketshop', $html );

		// No address: an ordinary field.
		$html = Evangtermine_Eventdetail::render( $this->event( array( 'detail' => array( 'Ticketshop' => 'javascript:alert(1)' ) ) ), array( 'now' => 1 ) );
		$this->assertStringNotContainsString( 'et_event_tickets', $html );
		$this->assertStringContainsString( '<dt>Ticketshop</dt>', $html );
	}

	public function test_target_group_everybody_is_left_out(): void {
		foreach ( array( 'Alle', 'Alle Zielgruppen' ) as $everybody ) {
			$html = Evangtermine_Eventdetail::render( $this->event( array( 'people' => $everybody, 'detail' => array( 'Zielgruppe' => 'Alle Zielgruppen' ) ) ), array( 'now' => 1 ) );
			$this->assertStringNotContainsString( '<dd>Alle', $html );
		}
		$html = Evangtermine_Eventdetail::render( $this->event( array( 'detail' => array( 'Zielgruppe' => 'Alle Interessierten', 'übernachtung' => 'Zelt' ) ) ), array( 'now' => 1 ) );
		$this->assertMatchesRegularExpression( '#<dl class="et_event_meta">.*<dd>Alle Interessierten</dd>#s', $html );
		$this->assertStringContainsString( '<dt>Übernachtung</dt>', $html );
	}

	public function test_name_of_the_sunday_follows_the_date(): void {
		$html = Evangtermine_Eventdetail::render( $this->event( array( 'sunday' => '3. <b>Advent</b>' ) ), array( 'now' => 1 ) );
		$this->assertStringContainsString( '</time></p><p class="et_event_sunday">3. &lt;b&gt;Advent&lt;/b&gt;</p>', $html );
		$this->assertStringNotContainsString( 'et_event_sunday', Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) ) );
	}

	public function test_web_addresses_in_texts_are_links(): void {
		$event = $this->event(
			array(
				'description' => 'Siehe "https://example.org/?q=<b>" und (http://example.org/y), javascript://x',
				'place'       => array( 'info' => "https://example.org/ort/\r\nBus 2" ),
			)
		);
		$html  = Evangtermine_Eventdetail::render( $event, array( 'now' => 1 ) );

		$this->assertStringContainsString( '<a class="et_url" href="https://example.org/?q=" rel="noopener noreferrer">https://example.org/?q=</a>&lt;b&gt;&quot;', $html );
		$this->assertStringContainsString( '(<a class="et_url" href="http://example.org/y" rel="noopener noreferrer">http://example.org/y</a>), javascript://x', $html );
		$this->assertStringContainsString( '<a class="et_url" href="https://example.org/ort/" rel="noopener noreferrer">https://example.org/ort/</a><br />', $html );
	}

	public function test_a_repeated_text_with_another_link_stays(): void {
		$event = $this->event(
			array(
				'place'  => array( 'equip' => 'Beamer' ),
				'detail' => array(
					'Karten'   => '<a href="https://tickets.example/42">Konzert &lt;b&gt;live&lt;/b&gt;</a>',
					'Technik'  => 'Beamer',
					'Sprache'  => 'Deutsch',
					'Lexikon'  => 'https://example.org/Kirche_(Ort)',
				),
			)
		);
		$html  = Evangtermine_Eventdetail::render( $event, array( 'now' => 1 ) );

		$this->assertStringContainsString( 'https://tickets.example/42', $html );
		$this->assertStringNotContainsString( 'Technik', $html );
		$this->assertStringNotContainsString( 'Sprache', $html );
		$this->assertStringContainsString( '>https://example.org/Kirche_(Ort)</a>', $html );
	}

	public function test_long_description_from_the_detail_block_is_linked(): void {
		$event = $this->event( array( 'detail' => array( 'Ausführliche Beschreibung' => 'Mehr: https://example.org/lang' ) ) );
		$event['description'] = '';
		$this->assertStringContainsString( 'Mehr: <a class="et_url" href="https://example.org/lang"', Evangtermine_Eventdetail::render( $event, array( 'now' => 1 ) ) );
	}

	public function test_order_and_groups(): void {
		$html = Evangtermine_Eventdetail::render(
			$this->event(),
			array(
				'now'          => 1,
				'ical_url'     => 'https://example.org/ical/',
				'calendar_url' => 'https://example.org/termine/',
			)
		);
		$last = -1;
		foreach ( array( 'et_event_summary', 'et_event_when', 'et_event_where', 'et_event_body', 'et_event_text', 'et_event_columns', 'et_event_place"', 'et_event_contact"', 'et_event_about', 'et_event_meta', 'et_event_footer', 'et_event_actions', 'et_event_back' ) as $class ) {
			$position = strpos( $html, $class );
			$this->assertIsInt( $position, $class );
			$this->assertGreaterThan( $last, $position, $class );
			$last = $position;
		}
		$this->assertStringContainsString( '</span> Kirche, Augsburg</p>', $html );
		$this->assertStringNotContainsString( 'Deutsch', $html );
		$this->assertStringNotContainsString( 'keine Angabe', Evangtermine_Eventdetail::render( array_merge( $this->event(), array( 'type' => 'keine Angabe' ) ), array( 'now' => 1 ) ) );
		$this->assertSame( substr_count( $html, '<div' ), substr_count( $html, '</div>' ) );
	}

	/**
	 * Date texts as the calendar delivers them.
	 *
	 * @dataProvider date_texts
	 * @param string $text     Text.
	 * @param string $start    Start.
	 * @param string $end      End.
	 * @param string $expected Text with the year.
	 */
	public function test_date_with_year( $text, $start, $end, $expected ): void {
		$this->assertSame(
			$expected,
			Evangtermine_Eventmodel::date_with_year(
				array(
					'date_text' => $text,
					'start_rfc' => $start,
					'end_rfc'   => $end,
				)
			)
		);
	}

	public static function date_texts(): array {
		return array(
			array( 'Montag, 11.1. 19:30-21:30 Uhr', '2027-01-11T19:30:00.000+01:00', '2027-01-11T21:30:00.000+01:00', 'Montag, 11.1.2027, 19:30-21:30 Uhr' ),
			array( 'Mittwoch, 23.12. - Freitag, 1.1.', '2026-12-23T00:00:00.000+01:00', '2027-01-01T23:50:00.000+01:00', 'Mittwoch, 23.12.2026 - Freitag, 1.1.2027' ),
			array( 'Sonntag, 15.11. 10 Uhr - Dienstag, 17.11. 12 Uhr', '2026-11-15T10:00:00.000+01:00', '', 'Sonntag, 15.11.2026, 10 Uhr - Dienstag, 17.11.2026, 12 Uhr' ),
			array( 'Mo, 11.1.2027 19.30 Uhr', '2027-01-11T19:30:00.000+01:00', '', 'Mo, 11.1.2027 19.30 Uhr' ),
			array( 'Do, 31.12. - Fr, 1.1.', '2026-12-31T19:30:00.000+01:00', '', 'Do, 31.12.2026 - Fr, 1.1.2027' ),
			array( 'Mo, 11.1. 2027 bis 19.30.', '2027-01-11T19:30:00.000+01:00', '', 'Mo, 11.1. 2027 bis 19.30.' ),
			array( 'Montag, 11.1.', '', '', 'Montag, 11.1.' ),
			array( 'Do, 12.11. - Fr, 13.11.', '2026-11-12T19:30:00.000+01:00', '0000-00-00T21:30:00.000+01:00', 'Do, 12.11.2026 - Fr, 13.11.2026' ),
		);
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

	public function test_images_in_the_text_do_not_contact_the_calendar(): void {
		$event = Evangtermine_Eventmodel::normalise(
			array(
				'ID'           => '5',
				'_event_TITLE' => 'Titel',
			),
			array( 'Weitere Informationen' => 'Zugang: <img class="equipicon" alt="Rollstuhlgeeignet" src="//termine.example.org/x.png" /><img src="//termine.example.org/y.png">' )
		);
		$html  = Evangtermine_Eventdetail::render( $event, array( 'now' => 1 ) );
		$this->assertStringContainsString( 'Zugang: Rollstuhlgeeignet', $html );
		$this->assertStringNotContainsString( 'termine.example.org', $html );
	}

	public function test_google_maps_link_and_its_setting(): void {
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) );
		$this->assertStringContainsString( 'href="https://www.google.com/maps/search/?api=1&amp;query=48.333697%2C10.901513" rel="noopener noreferrer external">Open in Google Maps<span class="screen-reader-text"> (Kirche) (external link)</span></a>', $html );

		$place = array(
			'name'   => 'Kirche',
			'street' => 'Königstraße 1 & 2',
			'zip'    => '90402',
			'city'   => 'Nürnberg',
		);
		$this->assertSame( 'https://www.google.com/maps/search/?api=1&query=K%C3%B6nigstra%C3%9Fe%201%20%26%202%2C%2090402%20N%C3%BCrnberg', Evangtermine_Eventdetail::google_link( $place ) );
		foreach ( array( 'street', 'city' ) as $key ) {
			$this->assertSame( '', Evangtermine_Eventdetail::google_link( array_merge( $place, array( $key => ' ' ) ) ), $key );
		}

		Functions\when( 'get_option' )->justReturn( '0' );
		$this->assertStringNotContainsString( 'google', Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) ) );
	}

	public function test_openstreetmap_link(): void {
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) );

		$this->assertStringContainsString( 'https://www.openstreetmap.org/?mlat=48.333697&amp;mlon=10.901513#map=17/48.333697/10.901513', $html );
		$this->assertSame( '', Evangtermine_Eventdetail::map_link( array( 'lat' => 'x', 'lng' => '1' ) ) );
		$this->assertSame( '', Evangtermine_Eventdetail::map_link( array( 'lat' => '0', 'lng' => '0' ) ) );
		$this->assertSame( '', Evangtermine_Eventdetail::map_link( array( 'lat' => '91', 'lng' => '1' ) ) );
	}

	public function test_button_to_the_web_form(): void {
		$raw    = array(
			'ID'                => '8380867',
			'_event_TITLE'      => 'Test',
			'_poll_ID'          => '0c296637-8d83-4cc6-81a2-d43208855002',
			'_webform_LINKNAME' => 'Zur <b>Rückmeldung</b>',
		);
		$render = static function ( array $values ) use ( $raw ) {
			return Evangtermine_Eventdetail::render( Evangtermine_Eventmodel::normalise( array_merge( $raw, $values ) ), array( 'now' => 1 ) );
		};
		Functions\when( 'get_option' )->justReturn( false );

		$html = $render( array() );
		$this->assertStringContainsString( 'href="https://www.evangelische-termine.de/webformular/input/liste/0c296637-8d83-4cc6-81a2-d43208855002"', $html );
		$this->assertStringContainsString( '>Zur &lt;b&gt;Rückmeldung&lt;/b&gt;</a>', $html );
		$this->assertLessThan( strpos( $html, 'et_event_actions' ), strpos( $html, 'et_event_form' ) );
		$this->assertStringContainsString( '>Open the web form</a>', $render( array( '_webform_LINKNAME' => '' ) ) );
		foreach ( array( '', '0', '-', '../../x', $raw['_poll_ID'] . '/x', $raw['_poll_ID'] . '"' ) as $id ) {
			$this->assertStringNotContainsString( 'et_event_form', $render( array( '_poll_ID' => $id ) ), $id );
		}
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

	private function organiser_html( array $organiser ): string {
		return Evangtermine_Eventdetail::render( $this->event( array( 'organiser' => $organiser, 'person' => array( 'email' => '' ) ) ), array( 'now' => 1 ) );
	}

	public function test_a_taken_over_event_names_both_organisers(): void {
		$html = Evangtermine_Eventdetail::render(
			$this->event( array( 'organiser' => array( 'name' => 'Gemeinde A' ) ) ),
			array(
				'now'              => 1,
				'second_organiser' => array(
					'name' => 'Gemeinde <B>',
					'url'  => 'https://b.example/',
				),
			)
		);
		$this->assertSame( 1, substr_count( $html, 'Published by:' ) );
		$this->assertMatchesRegularExpression( '~Gemeinde A</strong></p><p class="et_organiser_name"><strong>Gemeinde &lt;B&gt;</strong></p><p class="et_organiser_contact"><a href="https://b.example/"~', $html );
	}

	public function test_organiser_block_with_url_hides_email_and_contact(): void {
		$html = $this->organiser_html(
			array(
				'name'        => 'Lichtzeit Fürth',
				'description' => 'Community für Glaubende und Zweifelnde',
				'url'         => 'https://lichtzeit-fuerth.de/',
				'email'       => 'info@lichtzeit-fuerth.de',
				'contact'     => 'Tel. 089 1',
				'image'       => 'x.jpg',
			)
		);

		$this->assertStringContainsString( '<section class="et_event_organiser" aria-labelledby="et_organiser_h_8160643"><h2 class="et_event_heading" id="et_organiser_h_8160643">Published by:</h2>', $html );
		$this->assertStringContainsString( '<p class="et_organiser_name"><strong>Lichtzeit Fürth</strong></p>', $html );
		$this->assertStringContainsString( '<p class="et_organiser_description">Community für Glaubende und Zweifelnde</p>', $html );
		$this->assertStringContainsString( '<p class="et_organiser_contact"><a href="https://lichtzeit-fuerth.de/" rel="noopener noreferrer">https://lichtzeit-fuerth.de</a></p>', $html );
		$this->assertSame( 1, substr_count( $html, 'et_organiser_contact' ) );
		$this->assertStringNotContainsString( 'info@', $html );
		$this->assertStringNotContainsString( 'Tel. 089', $html );
		$this->assertStringNotContainsString( 'x.jpg', $html );
		$this->assertStringNotContainsString( 'vid:', $html );
	}

	public function test_organiser_email_fallback_is_obfuscated(): void {
		$html = $this->organiser_html( array( 'name' => 'Gemeinde', 'url' => '', 'email' => 'info@example.org', 'contact' => 'Tel. 089 1' ) );

		$this->assertStringContainsString( '<a class="noTypo" href="mailto:&#x69;n&#x66;o&#x40;e', $html );
		$this->assertStringNotContainsString( 'info@example.org', $html );
		$this->assertStringNotContainsString( 'Tel. 089', $html );
	}

	public function test_organiser_contact_text_fallback_keeps_line_breaks_without_linking(): void {
		$html = $this->organiser_html( array( 'name' => 'Gemeinde', 'contact' => "Tel. 089 41074105\r\nFax: 089 41074108\r\nhttps://nolink.example" ) );

		$this->assertStringContainsString( '<p class="et_organiser_contact">Tel. 089 41074105<br />' . "\n" . 'Fax: 089 41074108<br />' . "\n" . 'https://nolink.example</p>', $html );
		$this->assertStringNotContainsString( 'href="https://nolink', $html );
	}

	public function test_organiser_without_contact_shows_name_and_description_only(): void {
		$html = $this->organiser_html( array( 'name' => 'Gemeinde', 'description' => 'Text' ) );

		$this->assertStringContainsString( 'et_organiser_name', $html );
		$this->assertStringContainsString( 'et_organiser_description', $html );
		$this->assertStringNotContainsString( 'et_organiser_contact', $html );
	}

	public function test_organiser_block_is_left_out_without_name(): void {
		$html = $this->organiser_html( array( 'name' => '  ', 'description' => 'Text', 'url' => 'https://example.org' ) );

		$this->assertStringNotContainsString( 'et_event_organiser', $html );
		$this->assertStringNotContainsString( 'Published by', $html );
	}

	public function test_organiser_hostile_values_are_escaped_or_dropped(): void {
		$html = $this->organiser_html(
			array(
				'name'        => '<script>alert(1)</script>',
				'description' => '<img src=x onerror=alert(1)>',
				'url'         => 'javascript:alert(1)',
				'email'       => 'a"onmouseover="x@example.org',
				'contact'     => '<b>Tel</b>',
			)
		);

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( 'href="javascript', $html );
		$this->assertStringNotContainsString( 'mailto', $html );
		$this->assertStringContainsString( '&lt;b&gt;Tel&lt;/b&gt;', $html );
	}

	public function test_organiser_fallback_skips_an_unusable_url(): void {
		$html = $this->organiser_html( array( 'name' => 'Gemeinde', 'url' => 'ftp://x.example', 'email' => 'a@example.org' ) );

		$this->assertStringContainsString( 'href="mailto:', $html );
		$this->assertStringNotContainsString( 'ftp:', $html );
	}

	public function test_organiser_uppercase_email_is_linked(): void {
		$html = $this->organiser_html( array( 'name' => 'Gemeinde', 'email' => 'Info@Example.ORG' ) );

		$this->assertStringContainsString( 'href="mailto:', $html );
	}

	public function test_organiser_email_with_ampersand_is_not_linked(): void {
		$html = $this->organiser_html( array( 'name' => 'Gemeinde', 'email' => "o'a&b@example.org" ) );

		$this->assertStringNotContainsString( 'mailto', $html );
	}

	public function test_title_level_for_the_popup(): void {
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'title_level' => 2, 'now' => 1 ) );

		$this->assertStringContainsString( '<h2 class="et_event_title"', $html );
		$this->assertStringContainsString( '<h3 class="et_event_heading" id="et_place_h_8160643">Place</h3>', $html );
	}

	public function test_only_internal_events_are_marked(): void {
		$html = Evangtermine_Eventdetail::render( array_merge( $this->event(), array( 'internal' => true ) ), array( 'now' => 1 ) );

		$this->assertStringContainsString( '<p class="et_event_internal">Internal event</p>', $html );
		$this->assertStringNotContainsString( 'et_event_internal', Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) ) );
	}

	public function test_highlights_have_a_golden_leaf(): void {
		foreach ( array( 'high' => true, 'rhigh' => true, 'low' => false, '' => false ) as $value => $marked ) {
			$html = Evangtermine_Eventdetail::render( array_merge( $this->event(), array( 'highlight' => $value ) ), array( 'now' => 1 ) );
			$this->assertSame( $marked, false !== strpos( $html, 'class="et_event_leaf et_leaf_highlight"' ), $value );
			$this->assertSame( $marked, false !== strpos( $html, '<p class="screen-reader-text">Highlight</p>' ), $value );
		}
	}

	public function test_past_note(): void {
		$past   = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => strtotime( '2027-01-01' ) ) );
		$future = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => strtotime( '2026-01-01' ) ) );

		$this->assertStringContainsString( 'et_event_past', $past );
		$this->assertStringNotContainsString( 'et_event_past', $future );
	}

	/**
	 * @dataProvider event_ends
	 */
	public function test_past_note_starts_after_the_real_end( array $fields, string $end ): void {
		$event = array_merge( $this->event(), $fields );
		$time  = strtotime( $end );

		$this->assertStringNotContainsString( 'et_event_past', Evangtermine_Eventdetail::render( $event, array( 'now' => $time ) ) );
		$this->assertStringContainsString( 'et_event_past', Evangtermine_Eventdetail::render( $event, array( 'now' => $time + 1 ) ) );
	}

	public static function event_ends(): array {
		return array(
			'normal event'          => array( array(), '2026-12-02T19:30:00+01:00' ),
			'jeweils, last night'   => array( array( 'mode' => 'jeweils', 'start_rfc' => '2026-12-14T22:00:00.000+01:00', 'end_rfc' => '2026-12-16T01:00:00.000+01:00', 'end_time' => '01.00' ), '2026-12-17T01:00:00+01:00' ),
			'jeweils on two nights' => array( array( 'mode' => 'jeweils', 'start_rfc' => '2026-12-14T22:00:00.000+01:00', 'end_rfc' => '2026-12-15T01:00:00.000+01:00', 'end_time' => '01.00' ), '2026-12-16T01:00:00+01:00' ),
			'all day'               => array( array( 'all_day' => true, 'start_rfc' => '2026-12-24T00:00:00+01:00', 'end_rfc' => '2026-12-24T00:00:00+01:00' ), '2026-12-25T00:00:00+01:00' ),
			'without an end'        => array( array( 'end_rfc' => '' ), '2026-12-03T00:00:00+01:00' ),
			'guessed end'           => array( array( 'end_rfc' => '2026-12-02T19:00:00.000+01:00', 'end_time' => '' ), '2026-12-03T00:00:00+01:00' ),
		);
	}

	public function test_no_past_note_without_a_date(): void {
		$event = array_merge( $this->event(), array( 'start_rfc' => '', 'start_date' => '', 'end_rfc' => '' ) );
		$this->assertStringNotContainsString( 'et_event_past', Evangtermine_Eventdetail::render( $event, array( 'now' => strtotime( '2027-01-01' ) ) ) );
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

	/**
	 * The containers stay balanced, whatever is missing or moved by the filter (#312).
	 *
	 * @dataProvider section_orders
	 */
	public function test_containers_are_balanced( array $names, string $expected ): void {
		$sections = array();
		foreach ( $names as $name ) {
			$sections[ $name ] = '<i>' . $name . '</i>';
		}
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) use ( $sections ) {
				return 'evangtermine_event_fields' === $hook ? $sections : $value;
			}
		);
		$html = Evangtermine_Eventdetail::render( $this->event(), array( 'now' => 1 ) );
		$html = preg_replace( array( '#^<article[^>]*>|</article>$#', '#<div class="et_event_(\\w+)">#', '#</div>#', '#</?i>#' ), array( '', '[$1 ', ']', ' ' ), $html );
		$this->assertSame( $expected, preg_replace( '/\s+/', ' ', trim( str_replace( ' ]', ']', $html ) ) ) );
	}

	public static function section_orders(): array {
		return array(
			'all'                  => array( array( 'when', 'form', 'image', 'description', 'dates', 'place', 'actions', 'back' ), '[intro image [summary when form][body description dates]][columns place][footer actions back]' ),
			'no text'              => array( array( 'when', 'image', 'place' ), '[intro image [summary when]][columns place]' ),
			'only summary, image'  => array( array( 'when', 'image' ), '[intro image [summary when]]' ),
			'no image'             => array( array( 'when', 'description', 'place' ), '[summary when][body description][columns place]' ),
			'no summary'           => array( array( 'image', 'description' ), 'image [body description]' ),
			'text before image'    => array( array( 'when', 'description', 'image', 'link' ), '[summary when][body description] image [body link]' ),
			'own section between'  => array( array( 'when', 'image', 'own', 'description' ), '[intro image [summary when]] own [body description]' ),
			'summary split'        => array( array( 'when', 'image', 'where', 'link' ), '[intro image [summary when]][summary where][body link]' ),
		);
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

	/**
	 * @dataProvider fallback_texts
	 */
	public function test_date_fallback_follows_the_end_time_rules( array $fields, string $expected ): void {
		$html = Evangtermine_Eventdetail::render( array_merge( $this->event( array( 'date_text' => '' ) ), $fields ), array( 'now' => 1 ) );
		preg_match( '#<time datetime[^>]*>(.*?)</time>#', $html, $match );
		$this->assertSame( $expected, str_replace( "\u{00A0}", ' ', html_entity_decode( strip_tags( $match[1] ), ENT_QUOTES ) ) );
	}

	public static function fallback_texts(): array {
		$night = array( 'mode' => 'jeweils', 'start_rfc' => '2026-12-14T22:00:00.000+01:00', 'end_rfc' => '2026-12-16T01:00:00.000+01:00', 'end_time' => '01.00' );
		return array(
			'guessed end'                    => array( array( 'end_rfc' => '2026-12-02T19:00:00.000+01:00', 'end_time' => '' ), "Wed, 2.12.2026, 18:00 o'clock" ),
			'guessed end after midnight'     => array( array( 'mode' => 'jeweils', 'start_rfc' => '2026-12-02T23:30:00.000+01:00', 'end_rfc' => '2026-12-03T00:30:00.000+01:00', 'end_time' => '' ), "Wed, 2.12.2026, 23:30 o'clock" ),
			'several days without end time'  => array( array( 'end_rfc' => '2026-12-04T23:50:00.000+01:00', 'end_time' => '' ), "Wed, 2.12.2026, 18:00 o'clock to Fri, 4.12.2026" ),
			'until 24:00'                    => array( array( 'end_rfc' => '2026-12-02T24:00:00+01:00', 'end_time' => '24.00' ), "Wed, 2.12.2026, 18:00 o'clock to 24:00 o'clock" ),
			'all day until 24:00'            => array( array( 'all_day' => true, 'end_rfc' => '2026-12-03T24:00:00+01:00' ), 'Wed, 2.12.2026 to Thu, 3.12.2026' ),
			'jeweils until after midnight'   => array( $night, "Mon, 14.12.2026 to Wed, 16.12.2026, each day 22:00 o'clock to 01:00 o'clock" ),
			'jeweils on two nights'          => array( array( 'end_rfc' => '2026-12-15T01:00:00.000+01:00' ) + $night, "Mon, 14.12.2026 to Tue, 15.12.2026, each day 22:00 o'clock to 01:00 o'clock" ),
			'jeweils until 24:00'            => array( array( 'end_rfc' => '2026-12-16T24:00:00+01:00', 'end_time' => '24.00' ) + $night, "Mon, 14.12.2026 to Wed, 16.12.2026, each day 22:00 o'clock to 24:00 o'clock" ),
			'jeweils, long day until 24:00'  => array( array( 'start_rfc' => '2026-12-14T10:00:00+01:00', 'end_rfc' => '2026-12-16T24:00:00+01:00', 'end_time' => '24.00' ) + $night, "Mon, 14.12.2026 to Wed, 16.12.2026, each day 10:00 o'clock to 24:00 o'clock" ),
			'end before the start'           => array( array( 'end_rfc' => '2026-12-02T01:00:00.000+01:00', 'end_time' => '01.00' ), "Wed, 2.12.2026, 18:00 o'clock" ),
			'jeweils without an end time'    => array( array( 'end_rfc' => '2026-12-16T23:50:00.000+01:00', 'end_time' => '' ) + $night, "Mon, 14.12.2026 to Wed, 16.12.2026, each day at 22:00 o'clock" ),
			'jeweils with a typing mistake'  => array( array( 'end_rfc' => '2026-12-16T21:00:00.000+01:00', 'end_time' => '21.00' ) + $night, "Mon, 14.12.2026 to Wed, 16.12.2026, each day at 22:00 o'clock" ),
		);
	}

	public function test_ical_single_event(): void {
		$ics = Evangtermine_Ical::build( $this->event(), 'https://example.test/e/8160643/', 1700000000 );

		$this->assertStringStartsWith( "BEGIN:VCALENDAR\r\n", $ics );
		$this->assertStringContainsString( "UID:ca8f056f-8d1a-5644-914d-ef0882d20deb\r\n", $ics );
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
		$this->assertStringContainsString( "RRULE:FREQ=DAILY;UNTIL=20261204T170000Z\r\n", $each );
	}

	public function test_ical_escapes_and_folds_and_needs_a_start(): void {
		$long = Evangtermine_Ical::build( $this->event( array( 'title' => str_repeat( 'Überschrift; ', 12 ) ) ), '', 1 );
		foreach ( explode( "\r\n", $long ) as $line ) {
			$this->assertLessThanOrEqual( 75, strlen( $line ) );
		}
		$this->assertStringContainsString( '\\;', $long );
		$this->assertSame( '', Evangtermine_Ical::build( array( 'id' => '1', 'start_rfc' => '' ) ) );
		$this->assertSame( '', Evangtermine_Ical::build( $this->event( array( 'id' => "\r\n" ) ), '', 1 ) );
		$this->assertStringContainsString( 'UID:' . Evangtermine_Ical::uid( array( 'id' => '1X2' ) ) . "\r\n", Evangtermine_Ical::build( $this->event( array( 'id' => "1\r\nX:2" ) ), '', 1 ) );
	}

	public function test_ical_uid_is_unique_for_each_calendar_and_never_changes(): void {
		$uid = Evangtermine_Ical::uid( array( 'id' => '8160643' ) );
		$this->assertSame( 'ca8f056f-8d1a-5644-914d-ef0882d20deb', $uid, 'uuid5( NAMESPACE_URL, "https://www.evangelische-termine.de/d-8160643" )' );
		$this->options['ethost'] = 'WWW.evangelische-termine.de ';
		$this->assertSame( $uid, Evangtermine_Ical::uid( array( 'id' => '8160643' ) ) );
		$this->options['ethost'] = 'termine.ekir.de';
		$this->assertSame( '54866d80-2ead-5b47-819b-830671851cb1', Evangtermine_Ical::uid( array( 'id' => '8160643' ) ) );
	}

	/**
	 * Lines with the times of one event.
	 *
	 * @param array $event Fields to replace.
	 * @return string[]
	 */
	private function ical_times( array $event ): array {
		$ics = Evangtermine_Ical::build( $this->event( $event ), '', 1 );
		preg_match_all( '/^(?:DTSTART|DTEND|RRULE).*$/m', substr( $ics, (int) strpos( $ics, 'BEGIN:VEVENT' ) ), $found );
		return array_map( 'trim', $found[0] );
	}

	/**
	 * @dataProvider ical_time_cases
	 */
	public function test_ical_times( array $event, array $expected ): void {
		$this->assertSame( $expected, $this->ical_times( $event ) );
	}

	public static function ical_time_cases(): array {
		$zone  = ';TZID=Europe/Berlin:';
		$night = array( 'mode' => 'jeweils', 'start_rfc' => '2026-12-14T22:00:00.000+01:00', 'end_rfc' => '2026-12-16T01:00:00.000+01:00' );
		return array(
			'jeweils until after midnight'       => array( $night + array( 'end_time' => '01.00' ), array( "DTSTART{$zone}20261214T220000", "DTEND{$zone}20261215T010000", 'RRULE:FREQ=DAILY;UNTIL=20261216T210000Z' ) ),
			'the same, stored without end_time'  => array( $night, array( "DTSTART{$zone}20261214T220000", "DTEND{$zone}20261215T010000", 'RRULE:FREQ=DAILY;UNTIL=20261216T210000Z' ) ),
			'jeweils over the end of summer time' => array( array( 'mode' => 'jeweils', 'start_rfc' => '2026-10-24T19:00:00.000+02:00', 'end_rfc' => '2026-10-26T20:00:00.000+01:00', 'end_time' => '20.00' ), array( "DTSTART{$zone}20261024T190000", "DTEND{$zone}20261024T200000", 'RRULE:FREQ=DAILY;UNTIL=20261026T180000Z' ) ),
			'jeweils with a typing mistake'      => array( array( 'mode' => 'jeweils', 'start_rfc' => '2026-11-27T18:15:00.000+01:00', 'end_rfc' => '2026-11-29T16:45:00.000+01:00', 'end_time' => '16.45' ), array( "DTSTART{$zone}20261127T181500", 'RRULE:FREQ=DAILY;UNTIL=20261129T171500Z' ) ),
			'jeweils without an end time'        => array( array( 'mode' => 'jeweils', 'start_rfc' => '2026-12-14T15:00:00.000+01:00', 'end_rfc' => '2026-12-16T23:50:00.000+01:00', 'end_time' => '' ), array( "DTSTART{$zone}20261214T150000", 'RRULE:FREQ=DAILY;UNTIL=20261216T140000Z' ) ),
			'jeweils until 24:00'                => array( array( 'mode' => 'jeweils', 'start_rfc' => '2026-12-14T20:00:00+01:00', 'end_rfc' => '2026-12-16T24:00:00+01:00', 'end_time' => '24.00' ), array( "DTSTART{$zone}20261214T200000", "DTEND{$zone}20261215T000000", 'RRULE:FREQ=DAILY;UNTIL=20261216T190000Z' ) ),
			'jeweils until 24:00 on one day'     => array( array( 'mode' => 'jeweils', 'start_rfc' => '2026-12-14T20:00:00+01:00', 'end_rfc' => '2026-12-14T24:00:00+01:00', 'end_time' => '24.00' ), array( 'DTSTART:20261214T190000Z', 'DTEND:20261214T230000Z' ) ),
			'jeweils on two days, as in the text of the calendar' => array( array( 'end_rfc' => '2026-12-15T01:00:00.000+01:00', 'end_time' => '01.00' ) + $night, array( "DTSTART{$zone}20261214T220000", "DTEND{$zone}20261215T010000", 'RRULE:FREQ=DAILY;UNTIL=20261215T210000Z' ) ),
			'no end time'                        => array( array( 'end_rfc' => '2026-12-02T19:00:00.000+01:00', 'end_time' => '' ), array( 'DTSTART:20261202T170000Z' ) ),
			'no end time, guess after midnight'  => array( array( 'mode' => 'jeweils', 'start_rfc' => '2026-12-24T23:30:00.000+01:00', 'end_rfc' => '2026-12-25T00:30:00.000+01:00', 'end_time' => '' ), array( 'DTSTART:20261224T223000Z' ) ),
			'no end time, but a last day'        => array( array( 'start_rfc' => '2026-12-24T18:30:00.000+01:00', 'end_rfc' => '2027-01-08T23:50:00.000+01:00', 'end_time' => '' ), array( 'DTSTART:20261224T173000Z', 'DTEND:20270108T225000Z' ) ),
			'end time of one hour'               => array( array( 'end_rfc' => '2026-12-02T19:00:00.000+01:00', 'end_time' => '19.00' ), array( 'DTSTART:20261202T170000Z', 'DTEND:20261202T180000Z' ) ),
			'unknown end time'                   => array( array( 'end_rfc' => '2026-12-02T19:00:00.000+01:00', 'end_time' => null ), array( 'DTSTART:20261202T170000Z', 'DTEND:20261202T180000Z' ) ),
			'all day until 24:00'                => array( array( 'all_day' => true, 'start_rfc' => '2026-12-24T00:00:00+01:00', 'end_rfc' => '2026-12-24T24:00:00+01:00' ), array( 'DTSTART;VALUE=DATE:20261224', 'DTEND;VALUE=DATE:20261225' ) ),
			'all day, several days'              => array( array( 'all_day' => true, 'start_rfc' => '2026-12-24T00:00:00+01:00', 'end_rfc' => '2026-12-26T23:50:00+01:00', 'end_time' => '' ), array( 'DTSTART;VALUE=DATE:20261224', 'DTEND;VALUE=DATE:20261227' ) ),
		);
	}
}
