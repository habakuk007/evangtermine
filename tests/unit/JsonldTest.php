<?php
/**
 * Tests for the event JSON-LD, breadcrumb, meta description and og tags (issue #113).
 *
 * @package evangtermine
 */

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_imageproxy.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_ical.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_jsonld.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_eventhead.php';

class JsonldTest extends Et_Test_Case {

	const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

	const URL = 'https://example.test/termine/e/8160643-konzert/';

	private $dir;

	protected function setUp(): void {
		parent::setUp();
		Evangtermine_Imageproxy::resetRequestState();
		$this->dir = sys_get_temp_dir() . '/et-jsonld-test-' . uniqid();
		mkdir( $this->dir );

		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_strip_all_tags' )->alias(
			function ( $text ) {
				return strip_tags( (string) $text );
			}
		);
		Functions\when( 'esc_url' )->alias(
			function ( $url ) {
				return preg_match( '#^https?://#i', (string) $url ) ? str_replace( '&', '&#038;', (string) $url ) : '';
			}
		);
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'wp_upload_dir' )->alias(
			function () {
				return array(
					'basedir' => $this->dir,
					'baseurl' => 'https://example.test/wp-content/uploads',
					'error'   => false,
				);
			}
		);
		Functions\when( 'wp_mkdir_p' )->alias(
			function ( $path ) {
				return is_dir( $path ) || mkdir( $path, 0777, true );
			}
		);
		Functions\when( 'get_transient' )->justReturn( false );
		Functions\when( 'set_transient' )->justReturn( true );
	}

	protected function tearDown(): void {
		$folder = $this->dir . '/evangtermine';
		if ( is_dir( $folder ) ) {
			foreach ( scandir( $folder ) as $name ) {
				if ( is_file( $folder . '/' . $name ) ) {
					unlink( $folder . '/' . $name );
				}
			}
			rmdir( $folder );
		}
		rmdir( $this->dir );
		parent::tearDown();
	}

	/**
	 * Puts an image into the image proxy folder, so the proxy hands out its URL without a download.
	 */
	private function store_image( string $remote_url ): string {
		$folder = $this->dir . '/evangtermine';
		mkdir( $folder, 0777, true );
		$name = sha1( $remote_url ) . '.png';
		file_put_contents( $folder . '/' . $name, base64_decode( self::PNG ) );
		return 'https://example.test/wp-content/uploads/evangtermine/' . $name;
	}

	/**
	 * A real-shaped event of the JSON interface (list item) as the data layer normalises it.
	 */
	private function event( array $raw = array(), $detail = null ): array {
		return Evangtermine_Eventmodel::normalise(
			array_merge(
				array(
					'ID'                       => '8160643',
					'_event_ID'                => '3151432',
					'_event_TITLE'             => 'Adventskonzert mit dem Kirchenchor',
					'SUBTITLE'                 => 'Werke von Bach',
					'MODE'                     => 'vonbis',
					'allDay'                   => '0',
					'START'                    => '2026-12-13 17:00:00',
					'START_RFC'                => '2026-12-13T17:00:00.000+01:00',
					'END_RFC'                  => '2026-12-13T18:30:00.000+01:00',
					'DATUM'                    => 'Sonntag, 13.12.2026, 17 bis 18:30 Uhr',
					'_event_SHORT_DESCRIPTION' => 'Der Kirchenchor singt Advents- und Weihnachtslieder.',
					'_event_LONG_DESCRIPTION'  => "Lange Beschreibung.\r\nZweite Zeile.",
					'_event_LINK'              => 'https://www.kirche-beispiel.de/konzert',
					'_event_EVENTTYPE'         => 'Konzert',
					'_event_LANG'              => 'Deutsch',
					'_place_NAME'              => 'Christuskirche',
					'_place_STREET_NR'         => 'Kirchweg 1',
					'_place_ZIP'               => '86159',
					'_place_CITY'              => 'Augsburg',
					'_place_GLAT'              => '48.333697',
					'_place_GLONG'             => '10.901513',
					'_user_ID'                 => '42',
					'_user_REALNAME'           => 'Ev.-Luth. Kirchengemeinde Beispiel',
					'_user_URL'                => 'https://www.kirche-beispiel.de',
					'_user_EMAIL'              => 'gemeinde@example.org',
					'_person_NAME'             => 'Anna Muster',
					'_person_SURNAME'          => 'Muster',
					'_person_EMAIL'            => 'anna.muster@example.org',
					'_person_CONTACT'          => 'Tel. 0821 123456',
				),
				$raw
			),
			$detail
		);
	}

	private function node( array $raw = array(), array $args = array() ): array {
		return Evangtermine_Jsonld::event( $this->event( $raw ), self::URL, $args );
	}

	public function test_event_maps_all_fields(): void {
		$node = $this->node();

		$this->assertSame( 'Event', $node['@type'] );
		$this->assertSame( 'Adventskonzert mit dem Kirchenchor', $node['name'] );
		$this->assertSame( '2026-12-13T17:00:00+01:00', $node['startDate'] );
		$this->assertSame( '2026-12-13T18:30:00+01:00', $node['endDate'] );
		$this->assertSame( 'https://schema.org/EventScheduled', $node['eventStatus'] );
		$this->assertSame( 'https://schema.org/OfflineEventAttendanceMode', $node['eventAttendanceMode'] );
		$this->assertSame( 'Der Kirchenchor singt Advents- und Weihnachtslieder.', $node['description'] );
		$this->assertSame( self::URL, $node['url'] );
		$this->assertSame( 'de', $node['inLanguage'] );
		$this->assertSame(
			array(
				'@type' => 'Organization',
				'name'  => 'Ev.-Luth. Kirchengemeinde Beispiel',
				'url'   => 'https://www.kirche-beispiel.de',
			),
			$node['organizer']
		);
		$this->assertSame(
			array(
				'@type'   => 'Place',
				'name'    => 'Christuskirche',
				'address' => array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => 'Kirchweg 1',
					'postalCode'      => '86159',
					'addressLocality' => 'Augsburg',
					'addressCountry'  => 'DE',
				),
				'geo'     => array(
					'@type'     => 'GeoCoordinates',
					'latitude'  => 48.333697,
					'longitude' => 10.901513,
				),
			),
			$node['location']
		);
	}

	public function test_no_contact_person_no_offers_no_performer(): void {
		$json = Evangtermine_Jsonld::encode( $this->node() );

		$this->assertArrayNotHasKey( 'offers', $this->node() );
		$this->assertArrayNotHasKey( 'performer', $this->node() );
		$this->assertArrayNotHasKey( 'contactPoint', $this->node() );
		foreach ( array( 'Anna', 'Muster', 'anna.muster', '0821', 'gemeinde@example.org', 'mailto' ) as $private ) {
			$this->assertStringNotContainsString( $private, $json );
		}
	}

	public function test_milliseconds_are_dropped_and_the_offset_is_kept(): void {
		$node = $this->node(
			array(
				'START_RFC' => '2026-07-04T09:30:15.123+02:00',
				'END_RFC'   => '2026-07-04T11:00:00.000+02:00',
			)
		);
		$this->assertSame( '2026-07-04T09:30:15+02:00', $node['startDate'] );
		$this->assertSame( '2026-07-04T11:00:00+02:00', $node['endDate'] );
	}

	public function test_no_end_date_without_a_real_end(): void {
		// Raw END values such as 0000-00-00 21:30:00 are dropped by the model, an end before the start is not an end.
		$this->assertArrayNotHasKey( 'endDate', $this->node( array( 'END_RFC' => '' ) ) );
		$this->assertArrayNotHasKey( 'endDate', $this->node( array( 'END_RFC' => '0000-00-00T21:30:00.000+01:00' ) ) );
		$this->assertArrayNotHasKey( 'endDate', $this->node( array( 'END_RFC' => '2026-12-13T17:00:00.000+01:00' ) ) );
		$this->assertArrayNotHasKey( 'endDate', $this->node( array( 'END_RFC' => '2026-12-13T16:00:00.000+01:00' ) ) );
	}

	public function test_multi_day_event_runs_from_start_to_end(): void {
		$node = $this->node(
			array(
				'MODE'      => 'vonbis',
				'START_RFC' => '2026-08-01T10:00:00.000+02:00',
				'END_RFC'   => '2026-08-03T16:00:00.000+02:00',
			)
		);
		$this->assertSame( '2026-08-01T10:00:00+02:00', $node['startDate'] );
		$this->assertSame( '2026-08-03T16:00:00+02:00', $node['endDate'] );
		$this->assertArrayNotHasKey( 'eventSchedule', $node );
	}

	public function test_jeweils_event_has_daily_times_and_a_schedule(): void {
		$node = $this->node(
			array(
				'MODE'      => 'jeweils',
				'START_RFC' => '2026-12-14T19:00:00.000+01:00',
				'END_RFC'   => '2026-12-18T20:30:00.000+01:00',
			)
		);
		$this->assertSame( '2026-12-14T19:00:00+01:00', $node['startDate'] );
		$this->assertSame( '2026-12-14T20:30:00+01:00', $node['endDate'] );
		$this->assertSame(
			array(
				'@type'            => 'Schedule',
				'repeatFrequency'  => 'P1D',
				'startDate'        => '2026-12-14',
				'endDate'          => '2026-12-18',
				'startTime'        => '19:00:00',
				'endTime'          => '20:30:00',
				'scheduleTimezone' => 'Europe/Berlin',
			),
			$node['eventSchedule']
		);
	}

	public function test_jeweils_event_with_end_time_after_midnight(): void {
		$node = $this->node(
			array(
				'MODE'      => 'jeweils',
				'START_RFC' => '2026-12-14T22:00:00.000+01:00',
				'END_RFC'   => '2026-12-16T01:00:00.000+01:00',
			)
		);
		$this->assertSame( '2026-12-15T01:00:00+01:00', $node['endDate'] );
	}

	/**
	 * D74: the calendar sends start + 1 hour as END_RFC if an event has no end time.
	 */
	public function test_no_end_date_for_the_guessed_end(): void {
		$guess = array( 'END_RFC' => '2026-12-13T18:00:00.000+01:00', 'END_UHRZEIT' => '' );
		$this->assertArrayNotHasKey( 'endDate', $this->node( $guess ) );
		$this->assertSame( '2026-12-13T18:00:00+01:00', $this->node( array( 'END_UHRZEIT' => '18.00' ) + $guess )['endDate'] );

		$midnight = $this->node(
			array(
				'MODE'        => 'jeweils',
				'START_RFC'   => '2026-12-24T23:30:00.000+01:00',
				'END_RFC'     => '2026-12-25T00:30:00.000+01:00',
				'END_UHRZEIT' => '',
			)
		);
		$this->assertArrayNotHasKey( 'endDate', $midnight );
		$this->assertArrayNotHasKey( 'eventSchedule', $midnight );
	}

	/**
	 * The last day of an event over several days is real, even without an end time.
	 */
	public function test_last_day_without_an_end_time_stays(): void {
		$node = $this->node( array( 'END_RFC' => '2026-12-20T23:50:00.000+01:00', 'END_UHRZEIT' => '' ) );
		$this->assertSame( '2026-12-20T23:50:00+01:00', $node['endDate'] );
	}

	/**
	 * @dataProvider daily_events
	 */
	public function test_jeweils_end_times( string $start, string $end, string $end_time, ?string $first_end, string $last_day ): void {
		$node = $this->node( array( 'MODE' => 'jeweils', 'START_RFC' => $start, 'END_RFC' => $end, 'END_UHRZEIT' => $end_time ) );

		$this->assertSame( $first_end, $node['endDate'] ?? null );
		$this->assertSame( null === $first_end ? null : substr( $first_end, 11, 8 ), $node['eventSchedule']['endTime'] ?? null );
		$this->assertSame( $last_day, $node['eventSchedule']['endDate'] );
	}

	public static function daily_events(): array {
		return array(
			'no end time'               => array( '2026-12-14T15:00:00.000+01:00', '2026-12-16T23:50:00.000+01:00', '', null, '2026-12-16' ),
			'typing mistake'            => array( '2026-11-27T18:15:00.000+01:00', '2026-11-29T16:45:00.000+01:00', '16.45', null, '2026-11-29' ),
			'two nights'                => array( '2026-12-14T22:00:00.000+01:00', '2026-12-15T01:00:00.000+01:00', '01.00', '2026-12-15T01:00:00+01:00', '2026-12-15' ),
			'until 24:00'               => array( '2026-12-14T20:00:00+01:00', '2026-12-16T24:00:00+01:00', '24.00', '2026-12-15T00:00:00+01:00', '2026-12-16' ),
			'over the end of summer time' => array( '2026-10-24T19:00:00.000+02:00', '2026-10-26T20:00:00.000+01:00', '20.00', '2026-10-24T20:00:00+02:00', '2026-10-26' ),
		);
	}

	public function test_jeweils_on_a_single_day_is_a_normal_event(): void {
		$node = $this->node( array( 'MODE' => 'jeweils' ) );
		$this->assertSame( '2026-12-13T18:30:00+01:00', $node['endDate'] );
		$this->assertArrayNotHasKey( 'eventSchedule', $node );
	}

	public function test_all_day_event_has_dates_only(): void {
		$node = $this->node(
			array(
				'allDay'    => '1',
				'START_RFC' => '2026-12-24T00:00:00.000+01:00',
				'END_RFC'   => '2026-12-24T23:59:00.000+01:00',
			)
		);
		$this->assertSame( '2026-12-24', $node['startDate'] );
		$this->assertArrayNotHasKey( 'endDate', $node );

		$node = $this->node(
			array(
				'allDay'    => '1',
				'START_RFC' => '2026-12-24T00:00:00.000+01:00',
				'END_RFC'   => '2026-12-26T23:59:00.000+01:00',
			)
		);
		$this->assertSame( '2026-12-24', $node['startDate'] );
		$this->assertSame( '2026-12-26', $node['endDate'] );
	}

	public function test_all_day_event_until_24_00_ends_on_that_day(): void {
		$day = array( 'allDay' => '1', 'START_RFC' => '2026-12-24T00:00:00+01:00' );
		$this->assertArrayNotHasKey( 'endDate', $this->node( $day + array( 'END_RFC' => '2026-12-24T24:00:00+01:00' ) ) );
		$this->assertSame( '2026-12-26', $this->node( $day + array( 'END_RFC' => '2026-12-26T24:00:00+01:00' ) )['endDate'] );
	}

	public function test_summer_time_offset_is_kept(): void {
		$node = $this->node(
			array(
				'START_RFC' => '2026-07-01T20:00:00.000+02:00',
				'END_RFC'   => '',
			)
		);
		$this->assertSame( '2026-07-01T20:00:00+02:00', $node['startDate'] );
	}

	public function test_no_node_without_title_or_start(): void {
		$this->assertSame( array(), $this->node( array( '_event_TITLE' => '' ) ) );
		$this->assertSame( array(), $this->node( array( 'START' => '', 'START_RFC' => '' ) ) );
		$this->assertSame( array(), $this->node( array( 'START' => '', 'START_RFC' => 'garbage' ) ) );
		$this->assertSame( array(), Evangtermine_Jsonld::breadcrumb( array(), array(), self::URL ) );
	}

	public function test_cancelled_event_status(): void {
		$this->assertSame( 'https://schema.org/EventCancelled', $this->node( array(), array( 'cancelled' => true ) )['eventStatus'] );
	}

	/**
	 * @dataProvider attendance_modes
	 */
	public function test_attendance_mode( $course_type, string $expected ): void {
		$event                = $this->event();
		$event['course_type'] = $course_type;
		$this->assertSame( 'https://schema.org/' . $expected, Evangtermine_Jsonld::attendance_mode( $event ) );
	}

	public static function attendance_modes(): array {
		return array(
			'none'                => array( null, 'OfflineEventAttendanceMode' ),
			'empty'               => array( '', 'OfflineEventAttendanceMode' ),
			'10 Präsenz'          => array( '10', 'OfflineEventAttendanceMode' ),
			'Präsenz'             => array( 'Präsenz', 'OfflineEventAttendanceMode' ),
			'unknown'             => array( '99', 'OfflineEventAttendanceMode' ),
			'20 online synchron'  => array( '20', 'OnlineEventAttendanceMode' ),
			'30 online asynchron' => array( 30, 'OnlineEventAttendanceMode' ),
			'Online'              => array( 'Vollständig Online: Synchron (z.B. Webinar)', 'OnlineEventAttendanceMode' ),
			'40 Hybrid'           => array( '40', 'MixedEventAttendanceMode' ),
			'Hybrid'              => array( 'Hybrid (z.B. Streaming-Veranstaltung)', 'MixedEventAttendanceMode' ),
			'50 Blended'          => array( '50', 'MixedEventAttendanceMode' ),
			'Blended Learning'    => array( 'Blended (Abwechselnd Präsenz und Online)', 'MixedEventAttendanceMode' ),
		);
	}

	public function test_course_type_of_the_data_sets_the_attendance_mode(): void {
		// Real shape: a Fortbildung of the JSON interface, online, no place ("Ohne Ort"), with a link.
		$node = $this->node(
			array(
				'_event_COURSETYPE' => 'Vollständig Online: Synchron (z.B. Webinar)',
				'_place_NAME'       => 'Ohne Ort',
				'_place_STREET_NR'  => '',
				'_place_ZIP'        => '',
				'_place_CITY'       => '',
			)
		);
		$this->assertSame( 'https://schema.org/OnlineEventAttendanceMode', $node['eventAttendanceMode'] );
		$this->assertSame( 'VirtualLocation', $node['location']['@type'] );

		$node = $this->node( array( '_event_COURSETYPE' => 'Blended (Abwechselnd Präsenz und Online)' ) );
		$this->assertSame( 'https://schema.org/MixedEventAttendanceMode', $node['eventAttendanceMode'] );
		$node = $this->node( array( '_event_COURSETYPE' => 'Präsenz' ) );
		$this->assertSame( 'https://schema.org/OfflineEventAttendanceMode', $node['eventAttendanceMode'] );
	}

	public function test_online_event_has_a_virtual_location_and_no_place(): void {
		$event                = $this->event();
		$event['course_type'] = '20';
		$node                 = Evangtermine_Jsonld::event( $event, self::URL );

		$this->assertSame( 'https://schema.org/OnlineEventAttendanceMode', $node['eventAttendanceMode'] );
		$this->assertSame(
			array(
				'@type' => 'VirtualLocation',
				'url'   => 'https://www.kirche-beispiel.de/konzert',
			),
			$node['location']
		);
	}

	public function test_online_event_without_link_has_no_location(): void {
		$event                = $this->event( array( '_event_LINK' => '' ) );
		$event['course_type'] = '20';
		$this->assertArrayNotHasKey( 'location', Evangtermine_Jsonld::event( $event, self::URL ) );
	}

	public function test_hybrid_event_has_place_and_virtual_location(): void {
		$event                = $this->event();
		$event['course_type'] = 'Hybrid';
		$node                 = Evangtermine_Jsonld::event( $event, self::URL );

		$this->assertSame( 'https://schema.org/MixedEventAttendanceMode', $node['eventAttendanceMode'] );
		$this->assertSame( 'Place', $node['location'][0]['@type'] );
		$this->assertSame( 'VirtualLocation', $node['location'][1]['@type'] );
	}

	public function test_in_person_event_does_not_use_the_web_link_as_virtual_location(): void {
		$this->assertSame( 'Place', $this->node()['location']['@type'] );
	}

	public function test_location_parts_are_optional(): void {
		$node = $this->node(
			array(
				'_place_NAME'      => '',
				'_place_STREET_NR' => '',
				'_place_ZIP'       => '',
				'_place_CITY'      => 'Augsburg',
				'_place_GLAT'      => '0',
				'_place_GLONG'     => '0',
			)
		);
		$this->assertSame(
			array(
				'@type'           => 'PostalAddress',
				'addressLocality' => 'Augsburg',
				'addressCountry'  => 'DE',
			),
			$node['location']['address']
		);
		$this->assertArrayNotHasKey( 'name', $node['location'] );
		$this->assertArrayNotHasKey( 'geo', $node['location'] );

		$node = $this->node(
			array(
				'_place_NAME'      => '',
				'_place_STREET_NR' => '',
				'_place_ZIP'       => '',
				'_place_CITY'      => '',
			)
		);
		$this->assertArrayNotHasKey( 'location', $node );
	}

	public function test_invalid_coordinates_are_left_out(): void {
		$this->assertArrayNotHasKey(
			'geo',
			$this->node(
				array(
					'_place_GLAT'  => '91',
					'_place_GLONG' => '10',
				)
			)['location']
		);
		$this->assertArrayNotHasKey(
			'geo',
			$this->node(
				array(
					'_place_GLAT'  => 'x',
					'_place_GLONG' => '10',
				)
			)['location']
		);
	}

	public function test_description_falls_back_to_the_shortened_plain_long_description(): void {
		$long = '<p>Erster&nbsp;Satz &amp; mehr.</p><script>alert(1)</script><b>Zweiter</b> Satz. ' . str_repeat( 'Wort ', 200 );
		$node = $this->node(
			array(
				'_event_SHORT_DESCRIPTION' => '',
				'_event_LONG_DESCRIPTION'  => $long,
			)
		);
		$this->assertStringStartsWith( 'Erster Satz & mehr. Zweiter Satz. Wort', $node['description'] );
		$this->assertStringNotContainsString( 'alert', $node['description'] );
		$this->assertStringNotContainsString( '<', $node['description'] );
		$this->assertLessThanOrEqual( 500, mb_strlen( $node['description'] ) );
		$this->assertStringEndsWith( '…', $node['description'] );
	}

	public function test_description_from_the_detail_block_and_missing_description(): void {
		$event = $this->event(
			array(
				'_event_SHORT_DESCRIPTION' => '',
				'_event_LONG_DESCRIPTION'  => '',
			),
			array( 'Ausführliche Beschreibung' => '<p>Nur im <em>Detail</em>.</p>' )
		);
		$this->assertSame( 'Nur im Detail.', Evangtermine_Jsonld::event( $event, self::URL )['description'] );

		$this->assertArrayNotHasKey(
			'description',
			$this->node(
				array(
					'_event_SHORT_DESCRIPTION' => '',
					'_event_LONG_DESCRIPTION'  => '',
				)
			)
		);
	}

	public function test_shorten_keeps_unicode_and_cuts_at_a_word(): void {
		$text = 'Größe Übung Änderung ' . str_repeat( 'äöü ', 50 );
		$cut  = Evangtermine_Jsonld::shorten( $text, 40 );
		$this->assertLessThanOrEqual( 40, mb_strlen( $cut ) );
		$this->assertStringEndsWith( '…', $cut );
		$this->assertSame( 'Kurz', Evangtermine_Jsonld::shorten( 'Kurz', 40 ) );
	}

	public function test_images_go_through_the_image_proxy(): void {
		$big    = $this->store_image( 'https://www.evangelische-termine.de/bilder/big.jpg' );
		$square = 'https://www.evangelische-termine.de/bilder/quad.jpg';
		$sq_url = $this->store_image_again( $square );

		$node = $this->node(
			array(
				'_event_IMAGE_BIG'  => 'https://www.evangelische-termine.de/bilder/big.jpg',
				'_event_IMAGE_QUAD' => $square,
			)
		);
		$this->assertSame( array( $big, $sq_url ), $node['image'] );
		foreach ( $node['image'] as $url ) {
			$this->assertStringStartsWith( 'https://example.test/', $url );
			$this->assertStringNotContainsString( 'evangelische-termine.de', $url );
		}
	}

	private function store_image_again( string $remote_url ): string {
		$name = sha1( $remote_url ) . '.png';
		file_put_contents( $this->dir . '/evangtermine/' . $name, base64_decode( self::PNG ) );
		return 'https://example.test/wp-content/uploads/evangtermine/' . $name;
	}

	public function test_one_stored_variant_gives_one_image_url(): void {
		$url  = $this->store_image( 'https://www.evangelische-termine.de/bilder/a.jpg' );
		$node = $this->node( array( '_event_IMAGE' => 'https://www.evangelische-termine.de/bilder/a.jpg' ) );
		$this->assertSame( array( $url ), $node['image'] );
	}

	public function test_images_that_are_not_allowed_or_missing_are_left_out(): void {
		$this->assertArrayNotHasKey( 'image', $this->node() );
		// Not on the allowlist: never hotlinked, never downloaded.
		$this->assertArrayNotHasKey(
			'image',
			$this->node(
				array(
					'_event_IMAGE'     => 'https://evil.example/a.jpg',
					'_event_IMAGE_BIG' => 'http://www.evangelische-termine.de/a.jpg',
				)
			)
		);
	}

	public function test_organizer_url_must_be_http_or_https(): void {
		$node = $this->node( array( '_user_URL' => 'javascript:alert(1)' ) );
		$this->assertSame(
			array(
				'@type' => 'Organization',
				'name'  => 'Ev.-Luth. Kirchengemeinde Beispiel',
			),
			$node['organizer']
		);
		$this->assertArrayNotHasKey( 'organizer', $this->node( array( '_user_REALNAME' => '' ) ) );
	}

	public function test_web_links_are_checked(): void {
		foreach ( array( 'javascript:alert(1)', 'data:text/html,x', '//example.org/x', '/relativ', 'ftp://example.org', 'https://a.example/"x', 'https://a.example/<x', '' ) as $bad ) {
			$this->assertSame( '', Evangtermine_Jsonld::web_url( $bad ), $bad );
		}
		$this->assertSame( 'https://a.example/x?y=1&z=2', Evangtermine_Jsonld::web_url( ' https://a.example/x?y=1&z=2 ' ) );
		$this->assertSame( '', Evangtermine_Jsonld::web_url( array( 'https://a.example' ) ) );
		$this->assertArrayNotHasKey( 'url', Evangtermine_Jsonld::event( $this->event(), 'javascript:alert(1)' ) );
	}

	/**
	 * @dataProvider languages
	 */
	public function test_language( string $value, $expected ): void {
		$node = $this->node( array( '_event_LANG' => $value ) );
		if ( null === $expected ) {
			$this->assertArrayNotHasKey( 'inLanguage', $node );
		} else {
			$this->assertSame( $expected, $node['inLanguage'] );
		}
	}

	public static function languages(): array {
		return array(
			'Deutsch'          => array( 'Deutsch', 'de' ),
			'Englisch'         => array( 'Englisch', 'en' ),
			'tag'              => array( 'de-DE', 'de-DE' ),
			'two'              => array( 'Deutsch, Englisch', array( 'de', 'en' ) ),
			'duplicates'       => array( 'Deutsch, de', 'de' ),
			'unknown language' => array( 'Klingonisch', null ),
			'empty'            => array( '', null ),
		);
	}

	public function test_breadcrumb_trail(): void {
		$node = Evangtermine_Jsonld::breadcrumb(
			array(
				array(
					'name' => 'Startseite',
					'url'  => 'https://example.test/',
				),
				array(
					'name' => 'Gemeinde',
					'url'  => 'https://example.test/gemeinde/',
				),
				array(
					'name' => 'Termine',
					'url'  => 'https://example.test/termine/',
				),
			),
			$this->event(),
			self::URL
		);
		$this->assertSame( 'BreadcrumbList', $node['@type'] );
		$this->assertCount( 4, $node['itemListElement'] );
		$this->assertSame( array( 1, 2, 3, 4 ), array_column( $node['itemListElement'], 'position' ) );
		$this->assertSame( array( 'Startseite', 'Gemeinde', 'Termine', 'Adventskonzert mit dem Kirchenchor' ), array_column( $node['itemListElement'], 'name' ) );
		$this->assertSame( self::URL, $node['itemListElement'][3]['item'] );
		$this->assertSame( 'ListItem', $node['itemListElement'][0]['@type'] );
	}

	public function test_breadcrumb_skips_bad_crumbs_and_positions_stay_consecutive(): void {
		$node = Evangtermine_Jsonld::breadcrumb(
			array(
				'text',
				array(
					'name' => '',
					'url'  => 'https://example.test/',
				),
				array(
					'name' => 'Ohne URL',
					'url'  => 'javascript:x',
				),
				array( 'name' => 'Nur Name' ),
				array(
					'name' => 'Termine',
					'url'  => 'https://example.test/termine/',
				),
			),
			$this->event(),
			self::URL
		);
		$this->assertSame( array( 'Termine', 'Adventskonzert mit dem Kirchenchor' ), array_column( $node['itemListElement'], 'name' ) );
		$this->assertSame( array( 1, 2 ), array_column( $node['itemListElement'], 'position' ) );
	}

	public function test_script_block_cannot_be_closed_by_remote_data(): void {
		$node   = $this->node(
			array(
				'_event_TITLE'             => 'Ende </script><script>alert(1)</script> <!-- x -->',
				'_event_SHORT_DESCRIPTION' => 'A & B "quoted" \'single\' <img src=x onerror=alert(1)> Ümlaut – 😀 / Slash',
				'_user_REALNAME'           => 'Gemeinde </SCRIPT>',
			)
		);
		$script = Evangtermine_Jsonld::script( $node );

		$this->assertStringStartsWith( '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Event"', $script );
		$this->assertSame( 1, substr_count( strtolower( $script ), '</script' ) );
		$this->assertSame( 1, substr_count( strtolower( $script ), '<script' ) );
		$this->assertStringNotContainsString( '<!--', $script );
		$inner = substr( $script, strlen( '<script type="application/ld+json">' ), -strlen( '</script>' ) );
		$this->assertStringNotContainsString( '<', $inner );
		$this->assertStringNotContainsString( '>', $inner );
		// Still valid JSON that decodes to the original values.
		$decoded = json_decode( $inner, true );
		$this->assertSame( 'Ende </script><script>alert(1)</script> <!-- x -->', $decoded['name'] );
		$this->assertStringContainsString( 'Ümlaut – 😀 / Slash', $decoded['description'] );
		$this->assertStringContainsString( 'Ümlaut – 😀 / Slash', $inner, 'Unicode and slashes stay readable.' );
	}

	public function test_invalid_utf8_gives_no_script_block(): void {
		Functions\when( 'wp_json_encode' )->justReturn( false );
		$this->assertSame( '', Evangtermine_Jsonld::script( $this->node() ) );
		$this->assertSame( '', Evangtermine_Jsonld::script( array() ) );
	}

	public function test_jsonld_is_json_with_the_expected_context(): void {
		$script = Evangtermine_Jsonld::script( $this->node() );
		$inner  = substr( $script, strlen( '<script type="application/ld+json">' ), -strlen( '</script>' ) );
		$data   = json_decode( $inner, true );
		$this->assertSame( 'https://schema.org', $data['@context'] );
		$this->assertSame( 'Event', $data['@type'] );
	}

	// --- Eventhead: meta description, og, twitter ---------------------------------------------------------------

	private function context( array $override = array() ): array {
		return array_merge(
			array(
				'url'       => self::URL,
				'site_name' => 'Gemeinde Beispiel',
				'trail'     => array(
					array(
						'name' => 'Startseite',
						'url'  => 'https://example.test/',
					),
					array(
						'name' => 'Termine',
						'url'  => 'https://example.test/termine/',
					),
				),
			),
			$override
		);
	}

	private function tags( array $values ): array {
		$tags = array();
		foreach ( $values['meta'] as $tag ) {
			$tags[ $tag['key'] ] = $tag['content'];
		}
		return $tags;
	}

	public function test_description_in_own_wording_with_date_place_and_organiser(): void {
		$text = Evangtermine_Eventhead::description(
			$this->event(
				array(
					'_event_SHORT_DESCRIPTION' => '',
					'_event_LONG_DESCRIPTION'  => '',
				)
			)
		);
		$this->assertSame( 'Sonntag, 13.12.2026, 17 bis 18:30 Uhr · in Christuskirche, Augsburg · Organiser: Ev.-Luth. Kirchengemeinde Beispiel', $text );
	}

	public function test_description_is_about_160_characters(): void {
		$text = Evangtermine_Eventhead::description( $this->event( array( '_event_SHORT_DESCRIPTION' => str_repeat( 'Beschreibung ', 50 ) ) ) );
		$this->assertLessThanOrEqual( 160, mb_strlen( $text ) );
		$this->assertStringEndsWith( '…', $text );
		$this->assertStringStartsWith( 'Sonntag, 13.12.2026', $text );
	}

	public function test_description_without_date_text_uses_the_start_date(): void {
		$text = Evangtermine_Eventhead::description(
			$this->event(
				array(
					'DATUM'                    => '',
					'_place_NAME'              => '',
					'_place_CITY'              => '',
					'_user_REALNAME'           => '',
					'_event_SHORT_DESCRIPTION' => 'Text.',
				)
			)
		);
		$this->assertSame( '2026-12-13 – Text.', $text );
	}

	public function test_build_returns_title_description_meta_and_nodes(): void {
		$url    = $this->store_image( 'https://www.evangelische-termine.de/bilder/big.jpg' );
		$values = Evangtermine_Eventhead::build(
			$this->event(
				array(
					'_event_IMAGE_BIG'             => 'https://www.evangelische-termine.de/bilder/big.jpg',
					'_event_IMAGE_ALT_DESCRIPTION' => 'Der Chor in der Kirche',
				)
			),
			$this->context()
		);
		$tags   = $this->tags( $values );

		$this->assertSame( 'Adventskonzert mit dem Kirchenchor', $values['title'] );
		$this->assertSame( $values['description'], $tags['description'] );
		$this->assertSame( 'article', $tags['og:type'] );
		$this->assertSame( 'Adventskonzert mit dem Kirchenchor', $tags['og:title'] );
		$this->assertSame( $values['description'], $tags['og:description'] );
		$this->assertSame( self::URL, $tags['og:url'] );
		$this->assertSame( 'Gemeinde Beispiel', $tags['og:site_name'] );
		$this->assertSame( $url, $tags['og:image'] );
		$this->assertSame( 'Der Chor in der Kirche', $tags['og:image:alt'] );
		$this->assertSame( 'summary_large_image', $tags['twitter:card'] );
		$this->assertSame( $url, $tags['twitter:image'] );
		$this->assertSame( 'Der Chor in der Kirche', $tags['twitter:image:alt'] );
		$this->assertSame( 'Event', $values['jsonld']['event']['@type'] );
		$this->assertSame( 'BreadcrumbList', $values['jsonld']['breadcrumb']['@type'] );
	}

	public function test_without_image_only_the_small_card_and_no_image_tags(): void {
		$tags = $this->tags( Evangtermine_Eventhead::build( $this->event(), $this->context() ) );
		$this->assertSame( 'summary', $tags['twitter:card'] );
		foreach ( array( 'og:image', 'og:image:alt', 'twitter:image', 'twitter:image:alt' ) as $key ) {
			$this->assertArrayNotHasKey( $key, $tags );
		}
	}

	public function test_empty_values_produce_no_tags(): void {
		$tags = $this->tags(
			Evangtermine_Eventhead::build(
				$this->event(),
				$this->context(
					array(
						'site_name' => '',
						'url'       => '',
					)
				)
			)
		);
		$this->assertArrayNotHasKey( 'og:site_name', $tags );
		$this->assertArrayNotHasKey( 'og:url', $tags );
	}

	public function test_render_prints_escaped_markup(): void {
		$html = Evangtermine_Eventhead::render(
			$this->event(
				array(
					'_event_TITLE'             => 'Konzert "live" <b>&</b> \'mehr\'',
					'_event_SHORT_DESCRIPTION' => 'Text mit "Anführungszeichen" und <i>Tags</i>',
				)
			),
			$this->context( array( 'site_name' => 'Gemeinde "X" <y>' ) )
		);

		$this->assertStringContainsString( '<meta name="description" content="', $html );
		$this->assertStringContainsString( '<meta property="og:title" content="Konzert &quot;live&quot; &lt;b&gt;&amp;&lt;/b&gt; &#039;mehr&#039;" />', $html );
		$this->assertStringContainsString( '<meta property="og:url" content="' . self::URL . '" />', $html );
		$this->assertStringContainsString( '<meta property="og:site_name" content="Gemeinde &quot;X&quot; &lt;y&gt;" />', $html );
		$this->assertSame( 2, substr_count( $html, '<script type="application/ld+json">' ) );
		$this->assertSame( 1, substr_count( $html, '"@type":"Event"' ) );
		$this->assertSame( 1, substr_count( $html, '"@type":"BreadcrumbList"' ) );
		// Every attribute value is closed: no raw quote, no raw angle bracket in the content of a meta tag.
		preg_match_all( '/<meta [^>]*>/', $html, $metas );
		foreach ( $metas[0] as $meta ) {
			$this->assertMatchesRegularExpression( '/^<meta (name|property)="[a-z:_]+" content="[^"<>]*" \/>$/', $meta );
		}
	}

	public function test_render_is_empty_without_id_or_title(): void {
		$this->assertSame( '', Evangtermine_Eventhead::render( array(), $this->context() ) );
		$this->assertSame( '', Evangtermine_Eventhead::render( $this->event( array( '_event_TITLE' => '' ) ), $this->context() ) );
	}

	public function test_render_without_a_usable_event_date_has_meta_but_no_jsonld(): void {
		$html = Evangtermine_Eventhead::render( $this->event( array( 'START' => '', 'START_RFC' => '' ) ), $this->context() );
		$this->assertStringContainsString( '<meta property="og:title"', $html );
		$this->assertStringNotContainsString( 'ld+json', $html );
	}

	public function test_one_event_json_ld_and_no_private_data_in_the_head(): void {
		$html = Evangtermine_Eventhead::render( $this->event(), $this->context() );
		$this->assertSame( 1, substr_count( $html, '"@type":"Event"' ) );
		foreach ( array( 'Anna', 'Muster', 'anna.muster', '0821 123456' ) as $private ) {
			$this->assertStringNotContainsString( $private, $html );
		}
	}

	public function test_filter_can_change_the_values_and_a_bad_filter_result_is_ignored(): void {
		Filters\expectApplied( 'evangtermine_event_head' )->once()->andReturnUsing(
			function ( $values ) {
				$values['title'] = 'Anders';
				return $values;
			}
		);
		$this->assertSame( 'Anders', Evangtermine_Eventhead::build( $this->event(), $this->context() )['title'] );
	}

	public function test_a_filter_returning_a_non_array_is_ignored(): void {
		Filters\expectApplied( 'evangtermine_event_head' )->once()->andReturn( 'kaputt' );
		$this->assertSame( 'Adventskonzert mit dem Kirchenchor', Evangtermine_Eventhead::build( $this->event(), $this->context() )['title'] );
	}

	public function test_render_survives_a_filter_that_breaks_the_structure(): void {
		Filters\expectApplied( 'evangtermine_event_head' )->once()->andReturn( array( 'title' => 'x' ) );
		$this->assertSame( '', Evangtermine_Eventhead::render( $this->event(), $this->context() ) );

		Filters\expectApplied( 'evangtermine_event_head' )->once()->andReturnUsing(
			function ( $values ) {
				$values['meta'][] = array(
					'attr'    => 'name',
					'key'     => 'x',
					'content' => array( 'a' ),
				);
				$values['meta'][] = array(
					'attr'    => 'name',
					'key'     => array( 'k' ),
					'content' => 'c',
				);
				return $values;
			}
		);
		$html = Evangtermine_Eventhead::render( $this->event(), $this->context() );
		$this->assertStringContainsString( 'og:title', $html );
		$this->assertStringNotContainsString( 'name="x"', $html );
	}

	public function test_builders_register_no_hooks(): void {
		Evangtermine_Eventhead::render( $this->event(), $this->context() );
		$this->assertFalse( has_action( 'wp_head' ) );
		$this->assertFalse( has_filter( 'pre_get_document_title' ) );
	}
}
