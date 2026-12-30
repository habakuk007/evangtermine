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

	/**
	 * Name of the stale copy of an event (ID) or of the day list of scope() (date).
	 */
	private function stale_key( string $type, string $id ): string {
		$base = 'https://calendar.example.test|';
		if ( 'day' === $type ) {
			$params = Evangtermine_Datalayer::build_day_params( array( 'vid' => '3123' ), $id );
			ksort( $params );
			$id = 'json?' . http_build_query( $params );
		}
		return Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_STALE, $type, $base . $id );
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
				array(
					'vid'    => '562,573',
					'region' => 'all',
					'kk'     => '1,3',
				),
			),
			$scope->alternatives()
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

	public function test_deanery_numbers_have_three_to_six_digits(): void {
		// Bavaria: 407. Westphalia: 19022.
		$this->options['vid']    = 'all';
		$this->options['region'] = '19022, 407,123456,20,1234567,19022x,190 22';
		$scope                   = Evangtermine_Scope::from_options();
		$this->assertSame( array( array( 'region' => '123456,19022,407' ) ), $scope->alternatives() );
		$this->assertTrue( $scope->covers( array( 'region' => '19022' ) ) );
		$this->assertFalse( $scope->covers( array( 'region' => '19023' ) ) );
	}

	public function test_scope_is_prefilled_from_the_global_settings(): void {
		$this->options['vid']    = '3123';
		$this->options['region'] = '201';
		$this->assertSame(
			array(
				array(
					'vid'    => '3123',
					'region' => '201',
				),
			),
			Evangtermine_Scope::from_options()->alternatives()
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
		$this->assertFalse( $scope->covers( array( 'vid' => 'all' ) ) );
		// A list may restrict more than the scope: the calendar combines the values with "and".
		$this->assertTrue(
			$scope->covers(
				array(
					'vid'    => '1',
					'region' => '201',
				)
			)
		);
		// A value that is not understood is never covered.
		$this->assertFalse( $scope->covers( array( 'vid' => '1,x' ) ) );
		$this->assertFalse( $scope->covers( array( 'vid' => '1,all' ) ) );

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
		$this->assertStringContainsString( 'vid=3123', $layer->rounds[0]['day0']['url'] );
		$this->assertStringContainsString( 'own=all', $layer->rounds[0]['day0']['url'] );
	}

	public function test_only_a_known_event_with_its_own_date_has_the_higher_limit(): void {
		$layer = $this->make_layer();
		$this->script( $layer, $this->raw_event(), array( '23.11.2026' => array( $this->raw_event() ) ) );
		// A list names the event; after that the strict limit is used up.
		$layer->answers['q=Chor'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$layer->get_list(
			array(
				'vid' => '3123',
				'q'   => 'Chor',
			)
		);
		$this->assertSame( '2026-11-23', $layer->known_event_date( '8160643' ) );
		Brain\Monkey\Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				return 'evangtermine_cold_miss_limit' === $hook ? 0 : $value;
			}
		);
		$decision = function ( $id, $date ) use ( $layer ) {
			Evangtermine_Datacache::reset_cold_miss();
			return $this->scope()->check_event( $id, $date, $layer )['decision'];
		};
		$this->assertSame( Evangtermine_Scope::RATE_LIMITED, $decision( '999', '2026-11-23' ), 'unknown event' );
		$this->assertSame( Evangtermine_Scope::RATE_LIMITED, $decision( '8160643', '2026-11-24' ), 'wrong date' );
		$this->assertSame( Evangtermine_Scope::ALLOW, $decision( '8160643', '' ), '3.x link without a date' );
		$this->assertSame( Evangtermine_Scope::ALLOW, $decision( '8160643', '2026-11-23' ), 'known event' );

		// Known only from the sitemap.
		$this->options[ Evangtermine_Sitemap::SET_OPTION ] = array(
			'name'    => md5( Evangtermine_Scope::from_options()->key() . '||extern' ),
			'entries' => array( 555 => array( '2026-11-25-fest-555', 0, PHP_INT_MAX ) ),
		);
		Evangtermine_Sitemap::reset();
		$this->script( $layer, $this->raw_event( array( 'ID' => '555' ) ), array( '25.11.2026' => array( $this->raw_event( array( 'ID' => '555' ) ) ) ) );
		$this->assertSame( Evangtermine_Scope::RATE_LIMITED, $decision( '555', '2026-11-26' ), 'sitemap, wrong date' );
		$this->assertSame( Evangtermine_Scope::ALLOW, $decision( '555', '2026-11-25' ), 'sitemap' );
		Evangtermine_Sitemap::reset();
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

	public function test_made_up_addresses_do_not_fill_the_database(): void {
		$stale = function () {
			$list = array();
			foreach ( $this->expiry as $key => $seconds ) {
				if ( 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_STALE ) && isset( $this->transients[ $key ] ) ) {
					$list[ preg_replace( '/^.*_(event|day)_.*$/', '$1', $key ) ] = $seconds;
				}
			}
			ksort( $list );
			return $list;
		};
		$layer = $this->make_layer();
		$this->script( $layer, $this->raw_event( array( 'ID' => '999' ) ), array( '23.11.2026' => array( $this->raw_event() ) ) );
		$this->scope()->check_event( '999', '2026-11-23', $layer );
		$this->assertSame( array( 'day' => 3600 ), $stale(), 'nothing of an event outside the scope is kept' );

		// An allowed event and the day list of its date are kept for 7 days from the first request on.
		$long = array(
			'day'   => 604800,
			'event' => 604800,
		);
		$this->script( $layer, $this->raw_event(), array( '23.11.2026' => array( $this->raw_event() ) ) );
		$this->transients = array();
		$this->expiry     = array();
		$this->scope()->check_event( '8160643', '2026-11-23', $layer );
		$this->assertSame( $long, $stale() );

		// Requests with a made-up ID or date do not shorten these copies.
		foreach ( array( array( '999', '2026-11-23' ), array( '8160643', '2020-01-01' ) ) as $request ) {
			foreach ( array_keys( $this->transients ) as $key ) {
				if ( 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_PREFIX ) ) {
					unset( $this->transients[ $key ] );
				}
			}
			$this->script(
				$layer,
				$this->raw_event( array( 'ID' => $request[0] ) ),
				array(
					'23.11.2026' => array( $this->raw_event() ),
					'01.01.2020' => array(),
				)
			);
			$this->scope()->check_event( $request[0], $request[1], $layer );
			$this->assertGreaterThan( 604000, $this->expiry[ $this->stale_key( 'day', '2026-11-23' ) ] );
			$this->assertGreaterThan( 604000, $this->expiry[ $this->stale_key( 'event', '8160643' ) ] );
		}
		// The list of the made-up date is not kept long.
		$this->assertSame( 3600, $this->expiry[ $this->stale_key( 'day', '2020-01-01' ) ] );
	}

	public function test_a_locked_event_is_not_known(): void {
		$layer = $this->make_layer();
		$event = $this->raw_event();
		$this->script( $layer, $event, array( '23.11.2026' => array( $event ) ) );
		$this->scope()->check_event( '8160643', '2026-11-23', $layer );
		$this->assertNotSame( '', $layer->known_event_date( '8160643' ) );

		$this->transients = array();
		$this->script( $layer, $this->raw_event( array( '_event_STATUS' => 'standby' ) ), array( '23.11.2026' => array() ) );
		$result = $this->scope()->check_event( '8160643', '2026-11-23', $layer );
		$this->assertSame( Evangtermine_Scope::GONE, $result['decision'] );
		$this->assertSame( '', $layer->known_event_date( '8160643' ) );
		$this->assertSame( 3600, $this->expiry[ $this->stale_key( 'event', '8160643' ) ] );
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
		$url = $layer->rounds[0]['day0']['url'];
		$this->assertStringContainsString( 'kk=2', $url );
		$this->assertStringContainsString( 'region=201', $url );
		$this->assertStringContainsString( 'vid=3123', $url );
	}

	public function test_covers_needs_every_dimension_of_the_scope(): void {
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

	/**
	 * Two alternatives: organiser 3 or region 201.
	 */
	private function two(): Evangtermine_Scope {
		return new Evangtermine_Scope( array( array( 'vid' => '3' ), array( 'region' => '201' ) ) );
	}

	public function test_alternatives_are_merged_and_capped(): void {
		$scope = new Evangtermine_Scope(
			array(
				array( 'vid' => '3' ),
				array( 'region' => '201' ),
				array( 'vid' => '5,3' ),
				array( 'region' => '202' ),
				array(
					'vid'    => '3',
					'region' => '407',
				),
				array(
					'vid'    => '3',
					'region' => '407',
				),
				array( 'vid' => 'x' ),
			)
		);
		$this->assertSame(
			array(
				array( 'vid' => '3,5' ),
				array( 'region' => '201,202' ),
				array(
					'vid'    => '3',
					'region' => '407',
				),
			),
			$scope->alternatives()
		);
		$this->assertFalse( $scope->is_truncated() );

		$rows = array();
		for ( $i = 1; $i <= 12; $i++ ) {
			$rows[] = array(
				'vid'    => (string) $i,
				'region' => '201',
			);
		}
		$many = new Evangtermine_Scope( $rows );
		$this->assertCount( Evangtermine_Scope::MAX_ALTERNATIVES, $many->alternatives() );
		$this->assertTrue( $many->is_truncated() );
	}

	public function test_key_does_not_depend_on_the_order(): void {
		$other = new Evangtermine_Scope( array( array( 'region' => '201' ), array( 'vid' => '3' ) ) );
		$this->assertSame( $this->two()->key(), $other->key() );
		$this->assertNotSame( $this->two()->key(), $this->scope()->key() );
	}

	public function test_the_setting_wins_over_the_global_values_and_an_empty_one_does_not(): void {
		$this->options['vid']                = '3123';
		$this->options['evangtermine_scope'] = array( array( 'region' => '201' ) );
		$this->assertSame( array( array( 'region' => '201' ) ), Evangtermine_Scope::from_options()->alternatives() );
		foreach ( array( array(), 'x', array( array( 'vid' => 'abc' ) ), array( 'vid' ) ) as $unusable ) {
			$this->options['evangtermine_scope'] = $unusable;
			$this->assertSame( array( array( 'vid' => '3123' ) ), Evangtermine_Scope::from_options()->alternatives() );
		}
	}

	public function test_one_alternative_covers_a_list(): void {
		$scope = $this->two();
		$this->assertTrue( $scope->covers( array( 'vid' => '3' ) ) );
		$this->assertTrue(
			$scope->covers(
				array(
					'vid'    => 'all',
					'region' => '201',
				)
			)
		);
		$this->assertTrue(
			$scope->covers(
				array(
					'vid'    => '9',
					'region' => '201',
				)
			)
		);
		$this->assertFalse( $scope->covers( array( 'vid' => '9' ) ) );
		$this->assertFalse( $scope->covers( array( 'region' => '202' ) ) );
	}

	public function test_an_event_of_any_alternative_is_allowed_with_one_parallel_round(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->answers['region=201']      = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$layer->answers['vid=3']           = array( 200, $this->list_body( array() ) );
		$this->assertSame( Evangtermine_Scope::ALLOW, $this->two()->check_event( '8160643', '2026-11-23', $layer )['decision'] );
		$this->assertCount( 1, $layer->rounds );
		$this->assertSame( array( 'event', 'day0', 'day1' ), array_keys( $layer->rounds[0] ) );
		$this->assertStringNotContainsString( 'region', $layer->rounds[0]['day0']['url'] );
	}

	public function test_an_event_of_no_alternative_is_not_found(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->answers['date=']           = array( 200, $this->list_body( array() ) );
		$this->assertSame( Evangtermine_Scope::NOT_FOUND, $this->two()->check_event( '8160643', '2026-11-23', $layer )['decision'] );
		$requests = $layer->count_requests();
		$this->two()->check_event( '8160643', '2026-11-23', $layer );
		$this->assertSame( $requests, $layer->count_requests(), 'negative cache' );
	}

	public function test_a_day_list_that_fails_only_matters_if_no_other_has_the_event(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->answers['vid=3']           = 'timeout';
		$layer->answers['region=201']      = array( 200, $this->list_body( array() ) );
		$this->assertSame( Evangtermine_Scope::UNAVAILABLE, $this->two()->check_event( '8160643', '2026-11-23', $layer )['decision'] );
		$this->assertSame( array(), array_filter( array_keys( $this->transients ), fn( $k ) => false !== strpos( $k, '_scope_' ) ), 'no negative entry' );

		$this->transients             = array();
		$layer->answers['region=201'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$this->assertSame( Evangtermine_Scope::ALLOW, $this->two()->check_event( '8160643', '2026-11-23', $layer )['decision'] );
	}

	public function test_a_long_list_is_never_cut_inside_an_id(): void {
		$ids    = array_map( fn( $i ) => (string) ( 1000000000 + $i ), range( 1, 250 ) );
		$params = $this->make_layer()->normalise_params( array( 'vid' => implode( ',', $ids ) ) );
		$this->assertLessThanOrEqual( Evangtermine_Datalayer::MAX_LIST_LENGTH, strlen( $params['vid'] ) );
		$this->assertSame( array(), array_diff( explode( ',', $params['vid'] ), $ids ) );
		$scope = new Evangtermine_Scope( array( 'vid' => implode( ',', array_slice( $ids, 0, 200 ) ) ) );
		$day   = Evangtermine_Datalayer::build_day_params( $scope->alternatives()[0], '2026-11-23' );
		$this->assertCount( 200, explode( ',', $this->make_layer()->normalise_params( $day )['vid'] ), 'the whole scope fits' );
	}

	public function test_public_and_internal_events_are_covered(): void {
		$scope = new Evangtermine_Scope( array( 'vid' => '952' ) );
		foreach ( array(
			''       => true,
			'extern' => true,
			'intern' => true,
			'all'    => true,
			'x'      => false,
		) as $dest => $covered ) {
			$this->assertSame(
				$covered,
				$scope->covers(
					array(
						'vid'  => '952',
						'dest' => $dest,
					)
				),
				'dest=' . $dest
			);
		}
		$this->assertSame( 'all', Evangtermine_Datalayer::build_day_params( array( 'vid' => '952' ), '2026-11-23' )['dest'] );
	}

	public function test_rows_with_too_many_ids_for_one_request_stay_apart(): void {
		$scope = new Evangtermine_Scope(
			array(
				array( 'vid' => implode( ',', range( 1000, 1149 ) ) ),
				array( 'vid' => implode( ',', range( 2000, 2149 ) ) ),
			)
		);
		$this->assertCount( 2, $scope->alternatives() );
		$this->assertTrue( $scope->covers( array( 'vid' => '1000' ) ) );
		$this->assertTrue( $scope->covers( array( 'vid' => '2149' ) ) );
	}

	/**
	 * List of the base page without an event (#296): all alternatives in one round, each event once, in order.
	 */
	public function test_upcoming_events_of_all_alternatives(): void {
		$this->options['evangtermine_scope'] = array( array( 'vid' => '3123' ), array( 'region' => '407' ) );
		$event = function ( $id, $start ) {
			return $this->raw_event(
				array(
					'ID'        => $id,
					'START'     => $start . ' 19:30:00',
					'START_RFC' => $start . 'T19:30:00.000+01:00',
				)
			);
		};
		$layer                        = $this->make_layer();
		$layer->answers['vid=3123']   = array( 200, $this->list_body( array( $event( '1', '2026-12-03' ), $event( '2', '2026-12-05' ) ) ) );
		$layer->answers['region=407'] = array( 200, $this->list_body( array( $event( '3', '2026-12-04' ), $event( '1', '2026-12-03' ) ) ) );
		$params                       = array(
			'vid'          => '99',
			'dest'         => 'extern',
			'itemsPerPage' => 2,
		);

		$result = Evangtermine_Listview::upcoming_events( $layer, $params, 2 );
		$this->assertSame( array( '1', '3' ), array_map( 'strval', array_column( $result['events'], 'id' ) ) );
		$this->assertFalse( $result['failed'] );
		$this->assertCount( 1, $layer->rounds, 'All lists at the same time.' );
		$this->assertCount( 2, $layer->rounds[0] );
		foreach ( $layer->rounds[0] as $request ) {
			$this->assertStringContainsString( 'dest=extern', $request['url'] );
			$this->assertStringNotContainsString( 'vid=99', $request['url'] );
		}

		$layer                        = $this->make_layer();
		$layer->answers['vid=3123']   = 'timeout';
		$layer->answers['region=407'] = 'timeout';
		$result                       = Evangtermine_Listview::upcoming_events( $layer, array( 'itemsPerPage' => 3 ), 3 );
		$this->assertSame( array(), $result['events'] );
		$this->assertTrue( $result['failed'] );
	}

	/**
	 * Taken-over event (#302): the calendar names only the owner, the plugin adds the organizer of the site.
	 */
	public function test_second_organiser_of_a_taken_over_event(): void {
		$layer = $this->make_layer();
		$own   = $this->raw_event(
			array(
				'_user_ID'       => '3123',
				'_user_REALNAME' => 'Eigene Gemeinde',
			)
		);
		$layer->answers['vid=3123'] = array( 200, $this->list_body( array( $own ) ) );
		$taken                      = array( 'organiser' => array( 'id' => '1982' ) );

		$this->assertSame( array(), $this->scope()->second_organiser( array( 'organiser' => array( 'id' => '3123' ) ), $layer ), 'An own event.' );
		$this->assertSame( array(), $this->scope()->second_organiser( array(), $layer ) );
		foreach ( array( array( 'vid' => '3123,5' ), array( 'region' => '407' ), array( 'vid' => '3123', 'region' => '407' ), array() ) as $params ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One case per entry.
			$this->assertSame( array(), ( new Evangtermine_Scope( $params ) )->second_organiser( $taken, $layer ), 'It is unknown who took it over.' );
		}
		$this->assertCount( 0, $layer->rounds, 'No request without need.' );

		$this->assertSame( 'Eigene Gemeinde', $this->scope()->second_organiser( $taken, $layer )['name'] );
		$this->assertStringContainsString( 'own=own', $layer->rounds[0]['list']['url'] );
		$this->scope()->second_organiser( $taken, $layer );
		$this->assertCount( 1, $layer->rounds, 'The answer is cached.' );
	}

	/**
	 * Further dates of a series (#312).
	 */
	public function test_series_has_the_coming_dates_of_the_same_event(): void {
		$layer = $this->make_layer();
		$items = array();
		foreach ( array( '1' => '2027-01-11', '2' => '2027-02-08', '3' => '2027-01-25', '4' => '2026-12-14', '5' => '2027-02-22', '6' => '2027-03-08', '7' => '2027-03-22', '8' => '2027-04-12', '9' => '2027-01-12' ) as $id => $day ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One date per entry.
			$items[] = $this->raw_event(
				array(
					'ID'            => (string) $id,
					'_event_ID'     => 9 === $id ? '78' : '77',
					'_event_STATUS' => 8 === $id ? 'standby' : 'ok',
					'_user_ID'      => '3123',
					'START'         => $day . ' 19:30:00',
					'START_RFC'     => $day . 'T19:30:00.000+01:00',
				)
			);
		}
		$layer->answers['vid=3123'] = array( 200, $this->list_body( $items ) );
		$event                      = array(
			'id'        => '1',
			'event_id'  => '77',
			'organiser' => array( 'id' => '3123' ),
		);
		$now                        = strtotime( '2026-12-27T12:00:00+01:00' );

		$this->assertSame( array(), Evangtermine_Series::dates( array( 'id' => '1' ), $layer, $now ) );
		$this->assertSame( array(), Evangtermine_Series::dates( array_merge( $event, array( 'event_id' => '' ) ), $layer, $now ) );
		$this->assertCount( 0, $layer->rounds, 'No request without need.' );
		// In order; not the event itself, no past, locked or other one.
		$this->assertSame( array( '3', '2', '5', '6', '7' ), array_column( Evangtermine_Series::dates( $event, $layer, $now ), 'id' ) );
		$this->assertSame( array(), Evangtermine_Series::dates( array_merge( $event, array( 'event_id' => '99' ) ), $layer, $now ) );
		$this->assertCount( 1, $layer->rounds, 'One request for all events of the organizer.' );
		$this->assertStringNotContainsString( 'q=', $layer->rounds[0]['dates']['url'] );
	}

	public function test_series_keeps_the_known_dates_during_an_outage_without_waiting_again(): void {
		$layer                      = $this->make_layer();
		$layer->answers['vid=3123'] = array(
			200,
			$this->list_body(
				array(
					$this->raw_event(
						array(
							'ID'        => '2',
							'_event_ID' => '77',
							'START'     => '2027-01-25 19:30:00',
							'START_RFC' => '2027-01-25T19:30:00.000+01:00',
						)
					),
				)
			),
		);
		$event                      = array(
			'id'        => '1',
			'event_id'  => '77',
			'organiser' => array( 'id' => '3123' ),
		);
		$now                        = strtotime( '2026-12-27T12:00:00+01:00' );
		$this->assertCount( 1, Evangtermine_Series::dates( $event, $layer, $now ) );
		$this->expire_fresh();
		$layer->answers['vid=3123'] = 'timeout';
		$this->assertCount( 1, Evangtermine_Series::dates( $event, $layer, $now ) );
		$this->assertCount( 2, $layer->rounds );
		$this->assertCount( 1, Evangtermine_Series::dates( $event, $layer, $now ) );
		$this->assertCount( 2, $layer->rounds, 'The next page view does not wait again.' );
	}

	public function test_series_is_left_out_if_the_calendar_does_not_answer(): void {
		$layer                      = $this->make_layer();
		$layer->answers['vid=3123'] = 'timeout';
		$event                      = array(
			'id'        => '1',
			'event_id'  => '77',
			'organiser' => array( 'id' => '3123' ),
		);
		$this->assertSame( array(), Evangtermine_Series::dates( $event, $layer ) );
		$this->assertSame( array(), Evangtermine_Series::dates( $event, $layer ) );
		$this->assertCount( 1, $layer->rounds, 'The next page view does not wait again.' );
	}

	public function test_second_organiser_is_left_out_if_the_calendar_does_not_answer(): void {
		$layer                      = $this->make_layer();
		$layer->answers['vid=3123'] = 'timeout';
		$taken                      = array( 'organiser' => array( 'id' => '1982' ) );
		$this->assertSame( array(), $this->scope()->second_organiser( $taken, $layer ) );
		$this->assertCount( 1, $layer->rounds );
		$this->assertSame( array(), $this->scope()->second_organiser( $taken, $layer ) );
		$this->assertCount( 1, $layer->rounds, 'The next page view does not wait again.' );
	}
}
