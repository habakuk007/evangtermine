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
		Functions\when( 'nocache_headers' )->justReturn( null );
		Functions\when( 'do_action' )->justReturn( null );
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

	/** Layer with fixed answers; $total is the size of the scope (null: the calendar does not answer the count request). */
	private function layer( array $lookups, array $events = array(), ?int $total = null ): Evangtermine_Datalayer {
		$layer = $this->createMock( Evangtermine_Datalayer::class );
		$layer->method( 'get_lookup' )->willReturnCallback(
			function ( $name ) use ( $lookups ) {
				return isset( $lookups[ $name ] ) ? array(
					'status' => Evangtermine_Datalayer::STATUS_OK,
					'data'   => $lookups[ $name ],
				) : array(
					'status' => Evangtermine_Datalayer::STATUS_ERROR,
					'data'   => array(),
				);
			}
		);
		$layer->method( 'get_list' )->willReturn(
			array(
				'status' => Evangtermine_Datalayer::STATUS_OK,
				'data'   => $events,
			)
		);
		$layer->method( 'get_count' )->willReturn(
			array(
				'status' => null === $total ? Evangtermine_Datalayer::STATUS_ERROR : Evangtermine_Datalayer::STATUS_OK,
				'data'   => null === $total ? null : array( 'total' => $total, 'months' => array() ),
			)
		);
		return $layer;
	}

	/** Incomplete data must not stay in a page cache (#336); LiteSpeed Cache is told with an action, which a test can see. */
	public function test_missing_data_is_kept_out_of_the_page_caches(): void {
		$told = 0;
		Functions\when( 'do_action' )->alias(
			function ( $hook ) use ( &$told ) {
				$told += 'litespeed_control_set_nocache' === $hook ? 1 : 0;
			}
		);
		Evangtermine_Listview::organisers( $this->layer( array(), array( $this->event() ), 1 ), array( 'vid' => 'all' ) );
		$this->assertSame( 0, $told );
		Evangtermine_Listview::organisers( $this->layer( array() ), array( 'vid' => 'all' ) );
		$this->assertSame( 1, $told );
		// A filter without its entries; the channels are an exception, some organisers have none and the calendar answers with an error.
		Evangtermine_Listview::filter_fields( array( 'channel' ), array(), array( 'vid' => '952' ), $this->layer( array(), array( $this->event() ), 1 ), null );
		$this->assertSame( 1, $told );
		Evangtermine_Listview::filter_fields( array( 'eventtype' ), array( 'et_type' => '5' ), array( 'vid' => '952' ), $this->layer( array(), array( $this->event() ), 1 ), null );
		$this->assertSame( 2, $told );
	}

	private function field( array $fields, string $name ): ?array {
		foreach ( $fields as $field ) {
			if ( $name === $field['name'] ) {
				return $field;
			}
		}
		return null;
	}

	public function test_display_options_fall_back_to_the_defaults(): void {
		$defaults = array( 'show_organiser' => 'auto', 'show_city' => 'auto', 'show_person' => 'hide' );
		$this->assertSame( $defaults, Evangtermine_Listview::display_options( '' ) );
		$this->assertSame( $defaults, Evangtermine_Listview::display_options( array( 'show_person' => 'auto', 'show_city' => array( 'x' ), 'show_organiser' => 'yes' ) ) );
		$this->assertSame( 'show', Evangtermine_Listview::display_options( array( 'show_person' => ' Show ' ) )['show_person'] );
	}

	public function test_compact_is_only_on_for_a_yes(): void {
		foreach ( array( '1', 'true', 'YES', 1 ) as $value ) {
			$this->assertTrue( Evangtermine_Listview::is_compact( array( 'compact' => $value ) ) );
		}
		foreach ( array( '0', '', 'no', 'false', array( '1' ) ) as $value ) {
			$this->assertFalse( Evangtermine_Listview::is_compact( array( 'compact' => $value ) ) );
		}
		$this->assertFalse( Evangtermine_Listview::is_compact( '' ) );
	}

	public function test_auto_shows_a_field_only_if_it_differs(): void {
		$event = function ( $organiser, $city ) {
			return $this->event( array( 'organiser' => array( 'id' => '', 'name' => $organiser ), 'place' => array( 'id' => '', 'name' => '', 'city' => $city ) ) );
		};
		$same  = array( $event( 'A', 'X' ), $event( 'A', '' ), $event( 'A', 'X' ) );
		$this->assertSame( array( 'person' => false, 'organiser' => false, 'city' => false ), Evangtermine_Listview::shown_fields( $same, array() ) );
		$mixed = array( $event( 'A', 'X' ), $event( 'B', 'X' ) );
		$this->assertSame( array( 'person' => false, 'organiser' => true, 'city' => false ), Evangtermine_Listview::shown_fields( $mixed, array() ) );
		$this->assertSame(
			array( 'person' => true, 'organiser' => false, 'city' => true ),
			Evangtermine_Listview::shown_fields( $mixed, array( 'show_person' => 'show', 'show_organiser' => 'hide', 'show_city' => 'show' ) )
		);
		$this->assertSame( array( 'person' => false, 'organiser' => false, 'city' => false ), Evangtermine_Listview::shown_fields( array(), array() ) );
	}

	public function test_display_attributes_are_not_sent_to_the_calendar(): void {
		// Every local attribute is in both lists: the query object and the data layer leave it out.
		$this->assertSame( array(), array_diff( array_keys( Evangtermine_Listview::SHOW_FIELDS ), Evangtermine_Query::LOCAL_ATTRIBUTES ) );
		$this->assertSame( array(), array_diff( Evangtermine_Query::LOCAL_ATTRIBUTES, Evangtermine_Listview::LOCAL_PARAMETERS ) );
		$query = new Evangtermine_Query();
		$query->setEtParameters( array( 'vid' => '952', 'show_city' => 'show', 'show_person' => 'show', 'show_organiser' => 'show', 'compact' => '1', 'person' => '7', 'additionalParameters' => 'show_city=show&people=5' ) );
		$params = Evangtermine_Listview::build_params( $query );
		$this->assertSame( array(), preg_grep( '/^(show_|compact)/', array_keys( $params ) ) );
		$this->assertSame( '7', $params['person'] );
		$this->assertStringNotContainsString( 'show_person', $query->getQuerystring() );
	}

	public function test_place_options_are_derived_from_the_scope_list_sorted_and_without_duplicates(): void {
		$events = array(
			$this->event( array( 'place' => array( 'id' => '502', 'name' => 'Friedenskirche', 'city' => '' ) ) ),
			$this->event( array( 'place' => array( 'id' => '501', 'name' => 'Gemeindehaus', 'city' => 'Musterstadt' ) ) ),
			$this->event( array( 'place' => array( 'id' => '502', 'name' => 'Friedenskirche', 'city' => '' ) ) ),
			$this->event( array( 'place' => array( 'id' => '', 'name' => 'Ohne ID', 'city' => '' ) ) ),
			$this->event( array( 'place' => array( 'id' => 'x1', 'name' => 'Ungueltig', 'city' => '' ) ) ),
		);
		$fields = Evangtermine_Listview::filter_fields( array( 'place' ), array( 'et_place' => '501' ), array( 'vid' => '952' ), $this->layer( array(), $events ), null );
		$place  = $this->field( $fields, 'et_place' );
		$this->assertSame( 'select', $place['type'] );
		$this->assertSame( '501', $place['value'] );
		// PHP turns numeric string keys into integers.
		$this->assertSame( array( '', '502', '501' ), array_map( 'strval', array_keys( $place['options'] ) ) );
		$this->assertSame( 'Gemeindehaus, Musterstadt', $place['options']['501'] );
	}

	/** Names of the fields for a scope with these events. */
	private function names( array $events, array $values = array(), ?int $total = 2, array $enabled = array( 'highlight', 'type', 'q', 'people', 'place' ), array $scope = array( 'vid' => '952' ) ): array {
		$entries = array( array( 'id' => '4', 'name' => 'Eintrag' ) );
		$layer   = $this->layer( array( 'eventtypes' => $entries, 'people' => $entries ), $events, $total );
		return array_column( Evangtermine_Listview::filter_fields( Evangtermine_Filters::enabled( implode( ',', $enabled ) ), $values, $scope, $layer, null ), 'name' );
	}

	public function test_fields_without_a_choice_are_hidden(): void {
		$place = array( 'id' => '501', 'name' => 'Gemeindehaus', 'city' => '' );
		$same  = array(
			$this->event( array( 'type' => 'Gottesdienste', 'people' => 'Alle', 'highlight' => 'low', 'place' => $place ) ),
			$this->event( array( 'type' => 'Gottesdienste', 'people' => 'Alle Zielgruppen', 'highlight' => 'low', 'place' => $place ) ),
		);
		$this->assertSame( array( 'et_q' ), $this->names( $same ) );
		// A filter in use keeps its field.
		$this->assertSame( array( 'et_highlight', 'et_type', 'et_q' ), $this->names( $same, array( 'et_type' => '4', 'et_highlight' => 'high' ) ) );
		$mixed   = $same;
		$mixed[] = $this->event( array( 'type' => 'Konzerte', 'people' => 'Senioren', 'highlight' => 'rhigh', 'place' => array( 'id' => '502', 'name' => 'Kirche', 'city' => '' ) ) );
		$this->assertSame( array( 'et_highlight', 'et_type', 'et_q', 'et_people', 'et_place' ), $this->names( $mixed ) );
		// Other dates than those of the scope: nothing is hidden.
		$this->assertSame( array( 'et_highlight', 'et_type', 'et_q', 'et_people', 'et_place' ), $this->names( $same, array( 'et_past' => '3' ) ) );
		// Nothing left: no fields, so no form.
		$this->assertSame( array(), $this->names( $same, array(), 2, array( 'type', 'highlight' ) ) );
	}

	public function test_every_field_stays_if_the_scope_is_large_or_unknown(): void {
		$all = array( 'et_highlight', 'et_type', 'et_q', 'et_people', 'et_place' );
		$this->assertSame( $all, $this->names( array(), array(), Evangtermine_Listview::MAX_SCOPE_EVENTS + 1 ) );
		$this->assertSame( $all, $this->names( array(), array(), null ) );
		$this->assertSame( array( 'et_q' ), $this->names( array(), array(), Evangtermine_Listview::MAX_SCOPE_EVENTS ) );
	}

	public function test_organiser_field_needs_two_organisers(): void {
		$organiser = function ( $id, $name ) {
			return $this->event( array( 'organiser' => array( 'id' => $id, 'name' => $name ) ) );
		};
		$two       = array( $organiser( '988', 'B' ), $organiser( '952', 'A' ), $organiser( '952', 'A' ) );
		$names     = function ( $events, $vid, $total = 3, $values = array() ) {
			return $this->names( $events, $values, $total, array( 'organiser' ), array( 'vid' => $vid ) );
		};
		$this->assertSame( array( 'et_organiser' ), $names( $two, 'all' ) );
		$this->assertSame( array(), $names( array( $two[0] ), 'all' ) );
		$this->assertSame( array(), $names( $two, '952' ) );
		// Large scope: only with a list of IDs in the shortcode, and only these.
		$this->assertSame( array(), $names( $two, 'all', 5000 ) );
		$this->assertSame( array( 'et_organiser' ), $names( $two, '952,988', 5000 ) );
		$this->assertSame( array(), $names( $two, '952,953' ) );
		$this->assertSame( array( 'et_organiser' ), $names( array( $two[0] ), 'all', 1, array( 'et_organiser' => '988' ) ) );
		$this->assertSame( array( '952' => 'A', '988' => 'B' ), Evangtermine_Listview::organisers( $this->layer( array(), $two, 3 ), array( 'vid' => 'all' ) ) );
	}

	public function test_channel_filter_needs_exactly_one_organiser_and_skips_the_all_entry(): void {
		$channels = array(
			array( 'id' => '0', 'name' => 'alle' ),
			array( 'id' => '7', 'name' => 'Gemeindebrief' ),
		);
		$layer    = $this->layer( array( 'channels' => $channels ) );
		$one      = Evangtermine_Listview::filter_fields( array( 'channel' ), array(), array( 'vid' => '952' ), $layer, null );
		$this->assertSame( array( '', '7' ), array_map( 'strval', array_keys( $this->field( $one, 'et_channel' )['options'] ) ) );
		$this->assertSame( array(), Evangtermine_Listview::filter_fields( array( 'channel' ), array(), array( 'vid' => '952,953' ), $layer, null ) );
		$this->assertSame( array(), Evangtermine_Listview::filter_fields( array( 'channel' ), array(), array( 'vid' => 'all' ), $layer, null ) );
	}

	public function test_a_lookup_list_that_is_not_available_gives_no_field(): void {
		$fields = Evangtermine_Listview::filter_fields( array( 'eventtype', 'people', 'q' ), array(), array( 'vid' => '952' ), $this->layer( array() ), null );
		$this->assertSame( array( 'et_q' ), array_column( $fields, 'name' ) );
	}

	public function test_education_filter_has_three_selects_with_fixed_lists(): void {
		$fields = Evangtermine_Listview::filter_fields( array( 'education' ), array( 'et_ctype' => '40' ), array( 'vid' => '952' ), $this->layer( array() ), null );
		$this->assertSame( array( 'et_prof', 'et_topic', 'et_ctype' ), array_column( $fields, 'name' ) );
		$this->assertSame( '40', $this->field( $fields, 'et_ctype' )['value'] );
		$this->assertArrayHasKey( '120', $this->field( $fields, 'et_prof' )['options'] );
	}

	public function test_month_options_come_from_the_count_request_and_keep_an_unknown_current_value(): void {
		$count  = array(
			'status' => Evangtermine_Datalayer::STATUS_OK,
			'data'   => array( 'months' => array( '11.26' => 'November 2026', '12.26' => 'Dezember 2026', 'all' => 'alle' ) ),
		);
		$fields = Evangtermine_Listview::filter_fields( array( 'month' ), array( 'et_month' => '3.27' ), array(), $this->layer( array() ), $count );
		$this->assertSame( array( '', '11.26', '12.26', '3.27' ), array_map( 'strval', array_keys( $fields[0]['options'] ) ) );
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
		$this->assertSame( 'https://example.test/termine/?q=Chor&etID=8160643#et_calendar', $link['url'] );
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

	public function test_event_pages_change_the_click_target(): void {
		$this->options['evangtermine_page_id'] = 7;
		Functions\when( 'absint' )->alias( 'intval' );
		Functions\when( 'sanitize_title' )->alias( fn( $t ) => strtolower( str_replace( ' ', '-', $t ) ) );
		Functions\when( 'remove_accents' )->returnArg();
		Functions\when( 'trailingslashit' )->alias( fn( $u ) => rtrim( $u, '/' ) . '/' );
		$context = array(
			'remote'    => 'https://www.evangelische-termine.de',
			'link_args' => array(),
			'base_url'  => 'https://example.test/termine/',
		);
		$event   = array_merge( $this->event(), array( 'start_date' => '2026-11-23' ) );
		foreach ( array( Evangtermine_Listview::KIND_VERANSTALTER, Evangtermine_Listview::KIND_TEASER, Evangtermine_Listview::KIND_PANELS ) as $kind ) {
			$link = Evangtermine_Listview::event_url( $event, array_merge( $context, array( 'kind' => $kind, 'link_target' => 'page' ) ) );
			$this->assertStringStartsWith( 'https://example.test/termine/2026-11-23-', $link['url'], $kind );
			$this->assertFalse( $link['new_window'], $kind );

			// Outside the scope: the remote page, also for et_veranstalter.
			$link = Evangtermine_Listview::event_url( $event, array_merge( $context, array( 'kind' => $kind, 'link_target' => 'remote' ) ) );
			$this->assertSame( 'https://www.evangelische-termine.de/veranstaltung_im_detail8160643.html', $link['url'], $kind );
			$this->assertTrue( $link['new_window'], $kind );
		}
	}

	public function test_teaser_link_carries_the_signed_popup_url(): void {
		Functions\when( 'wp_salt' )->justReturn( 'test-salt' );
		$context = array(
			'kind'      => Evangtermine_Listview::KIND_TEASER,
			'remote'    => 'https://www.evangelische-termine.de',
			'link_args' => array(),
			'base_url'  => 'https://example.test/termine/',
			'popup_url' => 'https://example.test/wp-json/evangtermine/v1/minical/detail',
		);
		$link    = Evangtermine_Listview::event_url( $this->event(), $context );
		$this->assertSame( 'https://www.evangelische-termine.de/veranstaltung_im_detail8160643.html', $link['url'] );
		$this->assertSame( 'https://example.test/wp-json/evangtermine/v1/minical/detail?ID=8160643&sig=' . Evangtermine_MinicalProxy::signEventId( 8160643 ), $link['popup'] );

		// No popup without the route (other host) or for et_veranstalter (detail view on the same page).
		$this->assertSame( '', Evangtermine_Listview::event_url( $this->event(), array_merge( $context, array( 'popup_url' => '' ) ) )['popup'] );
		$this->assertSame( '', Evangtermine_Listview::event_url( $this->event(), array_merge( $context, array( 'kind' => Evangtermine_Listview::KIND_VERANSTALTER ) ) )['popup'] );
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

	public function test_end_time_comes_from_end_uhrzeit_not_from_the_guessed_end_rfc(): void {
		// The calendar fills END_RFC with start + 1 hour when the event has no end time; END_UHRZEIT is empty then.
		$parts = Evangtermine_Listview::date_parts( $this->event( array( 'start' => '2026-11-12 19:30:00', 'end_rfc' => '2026-11-12T20:30:00.000+01:00', 'end_time' => '' ) ) );
		$this->assertSame( '19:30 Uhr', $parts['time'] );

		$parts = Evangtermine_Listview::date_parts( $this->event( array( 'start' => '2026-11-12 19:00:00', 'end_rfc' => '2026-11-12T22:00:00.000+01:00', 'end_time' => '22.00' ) ) );
		$this->assertSame( '19-22 Uhr', $parts['time'] );

		// Entries cached before the field existed (null) keep the end time of END_RFC.
		$parts = Evangtermine_Listview::date_parts( $this->event( array( 'end_time' => null ) ) );
		$this->assertSame( '14:30-16:30 Uhr', $parts['time'] );
	}

	public function test_several_days_use_the_short_text_of_the_calendar(): void {
		$multi = $this->event(
			array(
				'end_rfc'         => '2026-12-24T23:59:00.000+01:00',
				'date_text'       => 'Dienstag, 1.12. - Donnerstag, 24.12. 24 Uhr',
				'date_text_short' => 'Di, 1.12. - Do, 24.12. 24 Uhr',
			)
		);
		$this->assertSame( 'Di, 1.12. - Do, 24.12. 24 Uhr', Evangtermine_Listview::date_parts( $multi )['text'] );
		// Only the space between a time and "Uhr" does not break.
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		$time = static function ( $clock ) {
			return '<span class="et_time" style="white-space:nowrap">' . $clock . "\u{00A0}Uhr</span>";
		};
		$this->assertSame( 'Di, 1.12. - Do, 24.12. ' . $time( '24' ) . ', ' . $time( '9:30' ) . ', Die Uhr, 5 Uhren', Evangtermine_Listview::time_html( 'Di, 1.12. - Do, 24.12. 24 Uhr, 9:30 Uhr, Die Uhr, 5 Uhren' ) );
		$this->assertSame( 'Mo, 11.1.2027 ' . $time( '19:30-21:30' ), Evangtermine_Listview::time_html( 'Mo, 11.1.2027 19:30-21:30 Uhr' ) );
		$this->assertSame( $time( '18.00 - 20.30' ), Evangtermine_Listview::time_html( '18.00 - 20.30 Uhr' ) );
		$this->assertSame( 'So, 15.11. ' . $time( '10' ) . ' - Di, 17.11. ' . $time( '12' ), Evangtermine_Listview::time_html( 'So, 15.11. 10 Uhr - Di, 17.11. 12 Uhr' ) );
		$this->assertSame( '&lt;b&gt;' . $time( '18' ), Evangtermine_Listview::time_html( '<b>18 Uhr' ) );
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
				'esc_html_x'    => static function ( $v ) {
					return htmlspecialchars( (string) $v, ENT_QUOTES );
				},
				'_n'            => static function ( $single, $plural, $number ) {
					return 1 === $number ? $single : $plural;
				},
				'number_format_i18n' => 'strval',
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
				'show'      => Evangtermine_Listview::shown_fields( $events, array() ),
			)
		);
		$this->assertStringContainsString( 'Konzert &lt;script&gt;x&lt;/script&gt;', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( 'Eins<br>', $html );
		$this->assertStringContainsString( 'Zwei &lt;b&gt;x&lt;/b&gt;', $html );
		$this->assertSame( 2, substr_count( $html, 'class="monthbar"' ) );
		$this->assertStringContainsString( 'et_highlight', $html );
		$this->assertStringContainsString( 'href="https://example.test/termine/?et_page=2&etID=8160643#et_calendar"', $html );
		// 5 events on pages of 2: three pages, one pager below the list, page 2 is the current one.
		$this->assertSame( 1, substr_count( $html, 'aria-current="page"' ) );
		$this->assertSame( 1, substr_count( $html, '<nav' ) );
		$this->assertGreaterThan( strpos( $html, 'monthbar' ), strpos( $html, '<nav' ) );
		$this->assertStringContainsString( 'rel="prev" href="https://example.test/termine/#et_calendar"', $html );
		$this->assertStringContainsString( 'rel="next" href="https://example.test/termine/?et_page=3#et_calendar"', $html );
		$this->assertStringContainsString( '<p class="et_count" role="status">5 events</p>', $html );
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
