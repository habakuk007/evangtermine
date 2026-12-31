<?php
/**
 * Tests of the normalised event model (issue #108).
 *
 * @package evangtermine
 */

use PHPUnit\Framework\TestCase;

class EventmodelTest extends TestCase {

	public function test_raw_end_with_zero_date_is_ignored(): void {
		$event = Evangtermine_Eventmodel::normalise(
			array(
				'ID'        => '1',
				'START_RFC' => '2026-11-23T19:30:00.000+01:00',
				'END'       => '0000-00-00 21:30:00',
				'END_RFC'   => '0000-00-00T21:30:00.000+01:00',
			)
		);
		$this->assertSame( '', $event['end_rfc'] );
		$this->assertSame( '2026-11-23T19:30:00.000+01:00', $event['start_rfc'] );
	}

	public function test_start_with_offset_comes_from_start_if_it_is_missing(): void {
		$event = Evangtermine_Eventmodel::normalise( array( 'ID' => '1', 'START' => '2026-07-05 09:30:00', 'START_RFC' => '' ) );
		$this->assertSame( '2026-07-05T09:30:00.000+02:00', $event['start_rfc'] );
		$event = Evangtermine_Eventmodel::normalise( array( 'ID' => '1', 'START' => '2026-13-05 09:30:00', 'START_RFC' => '' ) );
		$this->assertSame( '', $event['start_rfc'] );
		$event = Evangtermine_Eventmodel::normalise( array( 'ID' => '1', 'START' => '2026-07-05', 'START_RFC' => '' ) );
		$this->assertSame( '', $event['start_rfc'], 'Never an invented time.' );
	}

	public function test_mode_all_day_and_lists(): void {
		$event = Evangtermine_Eventmodel::normalise(
			array(
				'ID'       => '1',
				'MODE'     => 'jeweils',
				'allDay'   => '1',
				'CHANNELS' => 'A, B ,,C',
			)
		);
		$this->assertSame( 'jeweils', $event['mode'] );
		$this->assertTrue( $event['all_day'] );
		$this->assertSame( array( 'A', 'B', 'C' ), $event['channels'] );

		$event = Evangtermine_Eventmodel::normalise(
			array(
				'ID'   => '1',
				'MODE' => 'something',
			)
		);
		$this->assertSame( 'vonbis', $event['mode'] );
		$this->assertFalse( $event['all_day'] );
	}

	/**
	 * @dataProvider sundays
	 */
	public function test_name_of_the_sunday( string $start, string $end, string $expected ): void {
		$event = Evangtermine_Eventmodel::normalise(
			array(
				'ID'         => '1',
				'START'      => str_replace( 'T', ' ', substr( $start, 0, 19 ) ),
				'START_RFC'  => $start,
				'END_RFC'    => $end,
				'LITURG_BEZ' => 'Name',
			)
		);
		$this->assertSame( $expected, $event['sunday'] );
	}

	public static function sundays(): array {
		return array(
			'Sunday'                  => array( '2024-07-14T18:00:00.000+02:00', '2024-07-14T19:00:00.000+02:00', 'Name' ),
			'Sunday just after 0:00'  => array( '2024-07-14T00:30:00.000+02:00', '', 'Name' ),
			'until Monday morning'    => array( '2024-07-14T22:00:00.000+02:00', '2024-07-15T06:00:00.000+02:00', 'Name' ),
			'whole day of 25 hours'   => array( '2026-10-25T00:00:00.000+02:00', '2026-10-26T00:00:00.000+01:00', 'Name' ),
			'longer than a day'       => array( '2026-03-29T00:00:00.000+01:00', '2026-03-30T00:30:00.000+02:00', '' ),
			'several days'            => array( '2024-07-14T18:00:00.000+02:00', '2024-07-20T19:00:00.000+02:00', '' ),
			'a feast on a weekday'    => array( '2024-05-09T10:00:00.000+02:00', '2024-05-09T11:00:00.000+02:00', '' ),
			'Saturday, Sunday in UTC' => array( '2024-07-13T23:30:00.000-02:00', '', '' ),
		);
	}

	public function test_internal_events_are_marked(): void {
		foreach ( array( 'intern' => true, 'öffentlich' => false, 'extern' => false, '' => false ) as $value => $internal ) {
			$event = Evangtermine_Eventmodel::normalise(
				array(
					'ID'                 => '1',
					'_event_DESTINATION' => $value,
				)
			);
			$this->assertSame( $internal, $event['internal'], $value );
		}
		$this->assertFalse( Evangtermine_Eventmodel::normalise( array( 'ID' => '1' ) )['internal'] );
	}

	public function test_invalid_id_gives_null(): void {
		$this->assertNull( Evangtermine_Eventmodel::normalise( array( 'ID' => 'abc' ) ) );
		$this->assertNull( Evangtermine_Eventmodel::normalise( array() ) );
	}

	public function test_start_is_berlin_local_time_regardless_of_the_time_zone_of_the_site(): void {
		$previous = date_default_timezone_get();
		date_default_timezone_set( 'America/Los_Angeles' );
		try {
			// START is Berlin local time and is used as it is.
			$this->assertSame( '2026-11-23', Evangtermine_Eventmodel::berlin_date( '2026-11-23 23:30:00', '2026-11-23T23:30:00.000+01:00' ) );
			// Without START the date comes from START_RFC, converted to Berlin: 23:30 at -01:00 is 01:30 UTC the next day, 02:30 in Berlin.
			$this->assertSame( '2026-11-24', Evangtermine_Eventmodel::berlin_date( '', '2026-11-23T23:30:00.000-01:00' ) );
			// 23:30 UTC in summer is 01:30 the next day in Berlin.
			$this->assertSame( '2026-07-01', Evangtermine_Eventmodel::berlin_date( '', '2026-06-30T23:30:00.000+00:00' ) );
		} finally {
			date_default_timezone_set( $previous );
		}
		$this->assertSame( '', Evangtermine_Eventmodel::berlin_date( 'nonsense', 'nonsense' ) );
		$this->assertSame( '', Evangtermine_Eventmodel::berlin_date( '2026-13-45 10:00:00', '' ) );
	}

	public function test_detail_block_is_kept_only_when_given(): void {
		$list = Evangtermine_Eventmodel::normalise( array( 'ID' => '1' ) );
		$this->assertNull( $list['detail'] );

		$single = Evangtermine_Eventmodel::normalise( array( 'ID' => '1' ), array( 'Beschreibung' => '<p>x</p>' ) );
		$this->assertSame( array( 'Beschreibung' => '<p>x</p>' ), $single['detail'] );
	}

	public function test_image_place_person_and_organiser(): void {
		$event = Evangtermine_Eventmodel::normalise(
			array(
				'ID'                           => '1',
				'_event_IMAGE'                 => 'https://h/i.jpg',
				'_event_IMAGE_COPYRIGHTS'      => 'Foto: A',
				'_event_IMAGE_LICENSE'         => 'CC BY 4.0',
				'_event_IMAGE_ALT_DESCRIPTION' => 'Kirche',
				'_place_GLAT'                  => '48.3',
				'_person_NAME'                 => 'Anna Muster',
				'_person_SURNAME'              => 'Muster',
				'_user_REALNAME'               => 'Gemeinde',
			)
		);
		$this->assertSame( 'Foto: A', $event['image']['copyright'] );
		$this->assertSame( 'CC BY 4.0', $event['image']['license'] );
		$this->assertSame( 'Kirche', $event['image']['alt'] );
		$this->assertSame( '48.3', $event['place']['lat'] );
		$this->assertSame( 'Anna Muster', $event['person']['name'] );
		$this->assertSame( 'Gemeinde', $event['organiser']['name'] );
	}

	public function test_person_name_is_the_full_name_and_the_surname_only_the_fallback(): void {
		$name = static function ( array $raw ) {
			return Evangtermine_Eventmodel::normalise( array_merge( array( 'ID' => '1' ), $raw ) )['person']['name'];
		};
		$this->assertSame( 'Rosi Daum', $name( array( '_person_NAME' => 'Rosi Daum', '_person_SURNAME' => 'Daum' ) ) );
		$this->assertSame( 'Daum', $name( array( '_person_NAME' => ' ', '_person_SURNAME' => 'Daum' ) ) );
		$this->assertSame( '', $name( array() ) );
	}
}
