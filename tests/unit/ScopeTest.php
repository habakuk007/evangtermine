<?php
/**
 * Tests of the scope check (issue #111).
 *
 * @package evangtermine
 */

class ScopeTest extends Et_Data_Test_Case {

	private function scope(): Evangtermine_Scope {
		return new Evangtermine_Scope( array( 'vid' => '3123' ) );
	}

	/**
	 * Scripts the remote host: the event and the day lists by date.
	 *
	 * @param Et_Test_Datalayer $layer  Layer.
	 * @param array             $event  Raw event of json?ID=.
	 * @param array             $days   Date (DD.MM.YYYY) => list of raw events.
	 */
	private function script( Et_Test_Datalayer $layer, array $event, array $days ): void {
		$layer->answers[ 'json?ID=' . $event['ID'] ] = array( 200, $this->event_body( $event ) );
		foreach ( $days as $date => $events ) {
			$layer->answers[ 'date=' . $date ] = array( 200, $this->list_body( $events ) );
		}
	}

	public function test_scope_is_normalised(): void {
		$scope = new Evangtermine_Scope(
			array(
				'vid'    => ' 562, 573,abc,562,5 5,1;2 ',
				'region' => '201,20,all,x',
				'kk'     => '7,3,1',
			)
		);
		$this->assertSame(
			array(
				'vid'    => '562,573',
				'region' => 'all',
				'kk'     => '1,3',
			),
			$scope->to_params()
		);
		$this->assertTrue(
			( new Evangtermine_Scope(
				array(
					'vid'    => array( '1' ),
					'region' => '20',
				)
			) )->is_empty()
		);
	}

	public function test_scope_is_prefilled_from_the_global_settings(): void {
		$this->options['vid']    = '3123';
		$this->options['region'] = '201';
		$this->assertSame(
			array(
				'vid'    => '3123',
				'region' => '201',
			),
			Evangtermine_Scope::from_options()->to_params()
		);
		$this->options = array();
		$this->assertTrue( Evangtermine_Scope::from_options()->is_empty() );
	}

	public function test_covers(): void {
		$scope = new Evangtermine_Scope( array( 'vid' => '1,2,3' ) );
		$this->assertTrue( $scope->covers( array( 'vid' => '2,1' ) ) );
		$this->assertFalse( $scope->covers( array( 'vid' => '2,9' ) ) );
		$this->assertFalse( $scope->covers( array( 'region' => '201' ) ) );
		$this->assertFalse( $scope->covers( array() ) );
		$this->assertFalse(
			$scope->covers(
				array(
					'vid'    => '1',
					'region' => '201',
				)
			)
		);

		$wide = new Evangtermine_Scope( array( 'region' => 'all' ) );
		$this->assertTrue( $wide->covers( array( 'region' => '201' ) ) );
		$this->assertFalse( $wide->covers( array( 'vid' => '201' ) ) );

		$this->assertFalse( ( new Evangtermine_Scope() )->covers( array( 'vid' => '1' ) ) );
	}

	public function test_event_in_the_day_list_is_allowed(): void {
		$layer = $this->make_layer();
		$this->script( $layer, $this->raw_event(), array( '23.11.2026' => array( $this->raw_event() ) ) );

		$result = $this->scope()->check_event( '8160643', '2026-11-23', $layer );
		$this->assertSame( Evangtermine_Scope::ALLOW, $result['decision'] );
		$this->assertTrue( $result['date_matches'] );
		$this->assertSame( '8160643', $result['event']['id'] );
		$this->assertCount( 1, $layer->rounds, 'event and day list in one parallel round' );
		$this->assertStringContainsString( 'vid=3123', $layer->rounds[0]['day']['url'] );
		$this->assertStringContainsString( 'own=all', $layer->rounds[0]['day']['url'] );
	}

	public function test_event_of_another_organiser_is_out_of_scope_and_remembered(): void {
		$layer = $this->make_layer();
		$other = $this->raw_event(
			array(
				'ID'       => '999',
				'_user_ID' => '1',
			)
		);
		$this->script( $layer, $other, array( '23.11.2026' => array( $this->raw_event() ) ) );

		$result = $this->scope()->check_event( '999', '2026-11-23', $layer );
		$this->assertSame( Evangtermine_Scope::NOT_FOUND, $result['decision'] );
		$this->assertNull( $result['event'], 'an out-of-scope event is never handed out' );
		$requests = $layer->count_requests();

		$again = $this->scope()->check_event( '999', '2026-11-23', $layer );
		$this->assertSame( Evangtermine_Scope::NOT_FOUND, $again['decision'] );
		$this->assertSame( $requests, $layer->count_requests(), 'negative cache: no remote call' );
		// The date does not matter for the negative entry.
		$this->scope()->check_event( '999', '2020-01-01', $layer );
		$this->assertSame( $requests, $layer->count_requests() );
	}

	public function test_negative_entry_depends_on_the_scope(): void {
		$layer = $this->make_layer();
		$other = $this->raw_event( array( 'ID' => '999' ) );
		$this->script( $layer, $other, array( '23.11.2026' => array() ) );
		$this->assertSame( Evangtermine_Scope::NOT_FOUND, $this->scope()->check_event( '999', '2026-11-23', $layer )['decision'] );

		$layer->answers['date=23.11.2026'] = array( 200, $this->list_body( array( $other ) ) );
		$wider                             = new Evangtermine_Scope( array( 'vid' => '3123,1' ) );
		$this->assertSame( Evangtermine_Scope::ALLOW, $wider->check_event( '999', '2026-11-23', $layer )['decision'] );
	}

	public function test_locked_event_is_gone_without_a_day_list_decision(): void {
		$layer  = $this->make_layer();
		$locked = $this->raw_event( array( '_event_STATUS' => 'standby' ) );
		// The locked event is in no list; even if the day list contained it, the status wins.
		$this->script( $layer, $locked, array( '23.11.2026' => array( $locked ) ) );

		$result = $this->scope()->check_event( '8160643', '2026-11-23', $layer );
		$this->assertSame( Evangtermine_Scope::GONE, $result['decision'] );
	}

	public function test_adopted_event_of_another_organiser_passes_because_it_is_in_the_list(): void {
		$layer   = $this->make_layer();
		$adopted = $this->raw_event( array( '_user_ID' => '1' ) );
		$this->script( $layer, $adopted, array( '23.11.2026' => array( $adopted ) ) );
		$this->assertSame( Evangtermine_Scope::ALLOW, $this->scope()->check_event( '8160643', '2026-11-23', $layer )['decision'] );
	}

	public function test_multi_day_event_is_found_in_the_list_of_a_later_day(): void {
		$layer = $this->make_layer();
		$this->script( $layer, $this->raw_event(), array( '24.11.2026' => array( $this->raw_event() ) ) );
		$result = $this->scope()->check_event( '8160643', '2026-11-24', $layer );
		$this->assertSame( Evangtermine_Scope::ALLOW, $result['decision'] );
		$this->assertFalse( $result['date_matches'], 'the caller redirects to the start date' );
	}

	public function test_wrong_url_date_falls_back_to_the_real_start_date(): void {
		$layer = $this->make_layer();
		$this->script(
			$layer,
			$this->raw_event(),
			array(
				'01.01.2020' => array(),
				'23.11.2026' => array( $this->raw_event() ),
			)
		);
		$result = $this->scope()->check_event( '8160643', '2020-01-01', $layer );
		$this->assertSame( Evangtermine_Scope::ALLOW, $result['decision'] );
		$this->assertFalse( $result['date_matches'] );
	}

	public function test_wrong_url_date_does_not_make_an_out_of_scope_event_pass(): void {
		$layer = $this->make_layer();
		$this->script(
			$layer,
			$this->raw_event(),
			array(
				'01.01.2020' => array(),
				'23.11.2026' => array(),
			)
		);
		$this->assertSame( Evangtermine_Scope::NOT_FOUND, $this->scope()->check_event( '8160643', '2020-01-01', $layer )['decision'] );
	}

	public function test_invalid_url_date_uses_the_start_date(): void {
		$layer = $this->make_layer();
		$this->script( $layer, $this->raw_event(), array( '23.11.2026' => array( $this->raw_event() ) ) );
		foreach ( array( '', '23.11.2026', '2026-02-30', "2026-11-23'" ) as $bad ) {
			$result = $this->scope()->check_event( '8160643', $bad, $layer );
			$this->assertSame( Evangtermine_Scope::ALLOW, $result['decision'], $bad );
			$this->assertFalse( $result['date_matches'], $bad );
		}
	}

	public function test_jeweils_event_of_the_scope_is_allowed(): void {
		$layer = $this->make_layer();
		$raw   = $this->raw_event( array( 'MODE' => 'jeweils' ) );
		$this->script( $layer, $raw, array( '23.11.2026' => array( $raw ) ) );
		$this->assertSame( Evangtermine_Scope::ALLOW, $this->scope()->check_event( '8160643', '2026-11-23', $layer )['decision'] );
	}

	public function test_empty_scope_and_bad_ids_allow_nothing_without_a_remote_call(): void {
		$layer = $this->make_layer();
		$this->assertSame( Evangtermine_Scope::NOT_FOUND, ( new Evangtermine_Scope() )->check_event( '8160643', '2026-11-23', $layer )['decision'] );
		foreach ( array( '', 'abc', '8160643&vid=1', '1234567890123', '-1' ) as $id ) {
			$this->assertSame( Evangtermine_Scope::NOT_FOUND, $this->scope()->check_event( $id, '2026-11-23', $layer )['decision'], $id );
		}
		$this->assertSame( 0, $layer->count_requests() );
	}

	public function test_remote_errors_never_allow_an_event(): void {
		// Day list down.
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->answers['date=23.11.2026'] = 'timeout';
		$this->assertSame( Evangtermine_Scope::UNAVAILABLE, $this->scope()->check_event( '8160643', '2026-11-23', $layer )['decision'] );

		// Event down (nothing cached from the first case).
		$this->transients                  = array();
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 500, '' );
		$layer->answers['date=23.11.2026'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$this->assertSame( Evangtermine_Scope::UNAVAILABLE, $this->scope()->check_event( '8160643', '2026-11-23', $layer )['decision'] );
	}

	public function test_an_error_is_not_remembered_as_out_of_scope(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->answers['date=23.11.2026'] = 'timeout';
		$this->scope()->check_event( '8160643', '2026-11-23', $layer );

		$layer->answers['date=23.11.2026'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$this->assertSame( Evangtermine_Scope::ALLOW, $this->scope()->check_event( '8160643', '2026-11-23', $layer )['decision'] );
	}

	public function test_deleted_event(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, 'Diese Veranstaltung existiert nicht.' );
		$layer->answers['date=23.11.2026'] = array( 200, $this->list_body( array() ) );
		$this->assertSame( Evangtermine_Scope::DELETED, $this->scope()->check_event( '8160643', '2026-11-23', $layer )['decision'] );
	}

	public function test_scope_parameters_reach_the_day_list_unchanged(): void {
		$layer = $this->make_layer();
		$this->script( $layer, $this->raw_event(), array( '23.11.2026' => array() ) );
		( new Evangtermine_Scope(
			array(
				'vid'    => '3123',
				'region' => '201',
				'kk'     => '2',
			)
		) )->check_event( '8160643', '2026-11-23', $layer );
		$url = $layer->rounds[0]['day']['url'];
		$this->assertStringContainsString( 'kk=2', $url );
		$this->assertStringContainsString( 'region=201', $url );
		$this->assertStringContainsString( 'vid=3123', $url );
	}

	public function test_covers_needs_the_same_dimensions_as_the_scope(): void {
		$scope = new Evangtermine_Scope(
			array(
				'vid'    => '3123',
				'region' => '201',
				'kk'     => '2',
			)
		);
		$this->assertTrue(
			$scope->covers(
				array(
					'vid'    => '3123',
					'region' => '201',
					'kk'     => '2',
				)
			)
		);
		$this->assertFalse(
			$scope->covers(
				array(
					'vid'    => '3123',
					'region' => '201',
				)
			)
		);
		$this->assertFalse(
			$scope->covers(
				array(
					'vid'    => '3123',
					'region' => '202',
					'kk'     => '2',
				)
			)
		);
		$this->assertFalse(
			$scope->covers(
				array(
					'vid'    => '3123',
					'region' => '201',
					'kk'     => '3',
				)
			)
		);
	}

	public function test_an_error_in_the_second_day_list_never_allows_the_event(): void {
		$layer = $this->make_layer();
		$this->script( $layer, $this->raw_event(), array( '01.01.2020' => array() ) );
		$layer->answers['date=23.11.2026'] = 'timeout';
		$this->assertSame( Evangtermine_Scope::UNAVAILABLE, $this->scope()->check_event( '8160643', '2020-01-01', $layer )['decision'] );
		// Not remembered as out of scope.
		$layer->answers['date=23.11.2026'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$this->assertSame( Evangtermine_Scope::ALLOW, $this->scope()->check_event( '8160643', '2020-01-01', $layer )['decision'] );
	}

	public function test_no_negative_entry_when_no_day_list_could_be_asked(): void {
		$layer = $this->make_layer();
		$raw   = $this->raw_event(
			array(
				'START'     => '',
				'START_RFC' => '',
			)
		);
		$this->script( $layer, $raw, array() );
		$this->assertSame( Evangtermine_Scope::NOT_FOUND, $this->scope()->check_event( '8160643', 'bad', $layer )['decision'] );
		$this->assertSame( Evangtermine_Scope::NOT_FOUND, $this->scope()->check_event( '8160643', 'bad', $layer )['decision'] );
		$this->assertSame( 0, $layer->count_requests( 'date=' ) );
		$this->assertSame( array(), array_filter( array_keys( $this->transients ), fn( $k ) => false !== strpos( $k, 'scope' ) ) );
	}
}
