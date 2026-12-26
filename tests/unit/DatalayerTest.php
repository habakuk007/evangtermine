<?php
/**
 * Tests of the data layer (issue #108).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

class DatalayerTest extends Et_Data_Test_Case {

	public function test_params_get_highlight_all_and_an_explicit_items_per_page(): void {
		$layer  = $this->make_layer();
		$params = $layer->normalise_params(
			array(
				'vid'    => '3123',
				'empty'  => '',
				'bad key' => 'x',
				'array'  => array( 'x' ),
			)
		);
		$this->assertSame(
			array(
				'highlight'    => 'all',
				'itemsPerPage' => '20',
				'vid'          => '3123',
			),
			$params
		);
	}

	public function test_explicit_highlight_filter_is_kept_and_items_per_page_is_capped(): void {
		$layer  = $this->make_layer();
		$params = $layer->normalise_params(
			array(
				'highlight'    => 'high',
				'itemsPerPage' => '999999',
			)
		);
		$this->assertSame( 'high', $params['highlight'] );
		$this->assertSame( '3000', $params['itemsPerPage'] );
		$this->assertSame( '20', $layer->normalise_params( array( 'itemsPerPage' => '0' ) )['itemsPerPage'] );
	}

	public function test_list_is_fetched_with_explicit_items_per_page_and_cached(): void {
		$layer                                  = $this->make_layer();
		$layer->answers['/json?']               = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$first                                  = $layer->get_list( array( 'vid' => '3123' ) );
		$second                                 = $layer->get_list( array( 'vid' => '3123' ) );

		$this->assertSame( 'ok', $first['status'] );
		$this->assertFalse( $first['cached'] );
		$this->assertSame( '8160643', $first['data'][0]['id'] );
		$this->assertSame( '2026-11-23', $first['data'][0]['start_date'] );
		$this->assertTrue( $second['cached'] );
		$this->assertSame( 1, $layer->count_requests() );
		$url = $layer->rounds[0]['list']['url'];
		$this->assertSame( 'https://calendar.example.test/json?highlight=all&itemsPerPage=20&vid=3123', $url );
		$this->assertSame( 5, $layer->rounds[0]['list']['timeout'] );
	}

	public function test_cache_key_does_not_depend_on_parameter_order(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array() ) );
		$layer->get_list(
			array(
				'vid'    => '1',
				'region' => '2',
			)
		);
		$layer->get_list(
			array(
				'region' => '2',
				'vid'    => '1',
			)
		);
		$this->assertSame( 1, $layer->count_requests() );
	}

	public function test_list_with_visitor_input_is_cached_for_5_minutes(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array() ) );
		$layer->get_list( array( 'q' => 'Taufe' ), array( 'visitor_input' => true ) );
		$layer->get_list( array( 'q' => 'Taufe' ) );

		$fresh_ttls = array();
		foreach ( $this->expiry as $key => $ttl ) {
			if ( 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_PREFIX ) ) {
				$fresh_ttls[] = $ttl;
			}
		}
		$this->assertCount( 1, $fresh_ttls );
		$this->assertGreaterThanOrEqual( 270, $fresh_ttls[0] );
		$this->assertLessThanOrEqual( 330, $fresh_ttls[0] );
	}

	public function test_list_items_fill_the_event_cache_without_detail(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$layer->get_list( array( 'vid' => '1' ) );

		$lite = $layer->get_event( '8160643', array( 'need_detail' => false ) );
		$this->assertSame( 'ok', $lite['status'] );
		$this->assertTrue( $lite['cached'] );
		$this->assertNull( $lite['data']['detail'] );
		$this->assertSame( 1, $layer->count_requests() );

		// The page needs the detail block: json?ID= is requested once and then cached with the detail.
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$full                              = $layer->get_event( '8160643' );
		$this->assertFalse( $full['cached'] );
		$this->assertSame( array( 'Ausführliche Beschreibung' => 'Text<br />' ), $full['data']['detail'] );
		$again = $layer->get_event( '8160643' );
		$this->assertTrue( $again['cached'] );
		$this->assertSame( 2, $layer->count_requests() );
		$this->assertSame( 3, $layer->rounds[1]['event']['timeout'] );
	}

	public function test_list_does_not_overwrite_a_cached_event_with_detail(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->get_event( '8160643' );
		$layer->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event( array( '_event_TITLE' => 'Neu' ) ) ) ) );
		$layer->get_list( array( 'vid' => '1' ) );

		$event = $layer->get_event( '8160643' );
		$this->assertSame( 'Stammtisch', $event['data']['title'] );
		$this->assertNotNull( $event['data']['detail'] );
	}

	public function test_unknown_id_is_deleted_and_negatively_cached(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=999']     = array( 200, 'Diese Veranstaltung existiert nicht.' );
		$first                             = $layer->get_event( '999' );
		$second                            = $layer->get_event( '999' );

		$this->assertSame( 'deleted', $first['status'] );
		$this->assertSame( 'deleted', $second['status'] );
		$this->assertTrue( $second['cached'] );
		$this->assertSame( 1, $layer->count_requests(), 'Repeated requests for a wrong ID cause no remote call.' );
	}

	public function test_deleted_event_does_not_come_back_from_the_stale_copy(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->get_event( '8160643' );
		$this->expire_fresh();
		$layer->answers['json?ID=8160643'] = array( 200, 'Diese Veranstaltung existiert nicht.' );
		$this->assertSame( 'deleted', $layer->get_event( '8160643' )['status'] );
	}

	public function test_invalid_ids_and_lookup_names_cause_no_request(): void {
		$layer = $this->make_layer();
		$this->assertSame( 'invalid', $layer->get_event( '12; DROP' )['status'] );
		$this->assertSame( 'invalid', $layer->get_event( '' )['status'] );
		$this->assertSame( 'invalid', $layer->get_lookup( '../etc/passwd' )['status'] );
		$this->assertSame( 'invalid', $layer->get_lookup( 'channels' )['status'] );
		$this->assertSame( 'invalid', $layer->get_lookup( 'channels', 'abc' )['status'] );
		$this->assertSame( 0, $layer->count_requests() );
	}

	public function test_count_and_months_come_from_the_xml_with_items_per_page_1(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/xml?']  = array( 200, $this->count_body( 4572 ) );
		$count                    = $layer->get_count(
			array(
				'region' => '201',
				'pageID' => '3',
			)
		);
		$this->assertSame( 'ok', $count['status'] );
		$this->assertSame( 4572, $count['data']['total'] );
		$this->assertSame( 'Dezember 2026', $count['data']['months']['12.26'] );
		$this->assertSame( 'https://calendar.example.test/xml?highlight=all&itemsPerPage=1&region=201', $layer->rounds[0]['count']['url'] );
	}

	public function test_xml_with_doctype_is_rejected(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/xml?']  = array( 200, '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "b">]><root><Export><meta><totalItems>&a;</totalItems></meta></Export></root>' );
		$this->assertSame( 'error', $layer->get_count( array( 'region' => '1' ) )['status'] );
	}

	public function test_list_and_count_are_requested_in_one_parallel_round(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$layer->answers['/xml?']  = array( 200, $this->count_body( 42 ) );
		$results                  = $layer->get_list_and_count( array( 'region' => '201' ) );

		$this->assertCount( 1, $layer->rounds );
		$this->assertCount( 2, $layer->rounds[0] );
		$this->assertSame( 1, count( $results['list']['data'] ) );
		$this->assertSame( 42, $results['count']['data']['total'] );
	}

	public function test_event_and_day_list_are_requested_in_parallel_and_the_day_list_is_shared(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->answers['date=23.11.2026'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$day                               = Evangtermine_Datalayer::build_day_params( array( 'vid' => '3123' ), '2026-11-23' );
		$results                           = $layer->get_event_and_days( '8160643', array( $day ) );

		$this->assertCount( 1, $layer->rounds );
		$this->assertSame( 'ok', $results['event']['status'] );
		$this->assertSame( 'ok', $results['days'][0]['status'] );
		$this->assertSame( array( array( 'id' => '8160643' ) ), $results['days'][0]['data'], 'only the IDs are stored' );
		$this->assertSame(
			'https://calendar.example.test/json?date=23.11.2026&dest=extern&highlight=all&itemsPerPage=3000&own=all&past=2&vid=3123',
			$layer->rounds[0]['day0']['url']
		);
		$this->assertSame( 3, $layer->rounds[0]['day0']['timeout'] );

		// A second event of the same day only needs its own json?ID=.
		$layer->answers['json?ID=8160644'] = array( 200, $this->event_body( $this->raw_event( array( 'ID' => '8160644' ) ) ) );
		$layer->get_event_and_days( '8160644', array( $day ) );
		$this->assertSame( 1, $layer->count_requests( 'date=23.11.2026' ) );
		$this->assertSame( 2, $layer->count_requests( 'json?ID=' ) );
	}

	public function test_day_params_are_empty_for_an_invalid_date(): void {
		$this->assertSame( array(), Evangtermine_Datalayer::build_day_params( array(), '23.11.2026' ) );
		$this->assertSame( array(), Evangtermine_Datalayer::build_day_params( array(), '2026-02-30' ) );
	}

	public function test_lookup_lists_are_parsed_and_cached_for_24_hours(): void {
		$layer = $this->make_layer();
		$layer->answers['/service/eventtypes.json']  = array( 200, '[{"id":1,"name":"Gottesdienste"},{"id":2,"name":"Gruppen / Kreise"}]' );
		$layer->answers['/service/channels-3123.json'] = array( 200, '[{"id":1526,"name":"Jugend","description":"Vorschläge"}]' );

		$types = $layer->get_lookup( 'eventtypes' );
		$this->assertSame(
			array(
				'id'          => '1',
				'name'        => 'Gottesdienste',
				'description' => '',
			),
			$types['data'][0]
		);
		$channels = $layer->get_lookup( 'channels', '3123' );
		$this->assertSame( 'Vorschläge', $channels['data'][0]['description'] );
		$layer->get_lookup( 'eventtypes' );
		$this->assertSame( 2, $layer->count_requests() );

		$ttls = array_filter(
			$this->expiry,
			function ( $key ) {
				return 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_PREFIX );
			},
			ARRAY_FILTER_USE_KEY
		);
		foreach ( $ttls as $ttl ) {
			$this->assertGreaterThanOrEqual( 77760, $ttl );
			$this->assertLessThanOrEqual( 95040, $ttl );
		}
		$stale = array_filter(
			$this->expiry,
			function ( $key ) {
				return 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_STALE );
			},
			ARRAY_FILTER_USE_KEY
		);
		$this->assertContains( 2592000, $stale );
	}

	public function test_error_without_stale_copy_gives_a_defined_error_result(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 500, 'oops' );
		$result                   = $layer->get_list( array( 'vid' => '1' ) );
		$this->assertSame( 'error', $result['status'] );
		$this->assertNull( $result['data'] );
		$this->assertSame( 500, $result['http'] );

		$layer->answers = array( '/json?' => 'cURL error 28: timeout' );
		$this->assertSame( 'error', $layer->get_list( array( 'vid' => '2' ) )['status'] );

		$layer->answers = array( '/json?' => array( 200, 'not json' ) );
		$this->assertSame( 'error', $layer->get_list( array( 'vid' => '3' ) )['status'] );

		$layer->answers = array( '/json?' => array( 200, '[{"foo":1}]' ) );
		$this->assertSame( 'error', $layer->get_list( array( 'vid' => '4' ) )['status'] );
	}

	public function test_errors_are_not_cached(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 500, 'oops' );
		$layer->get_list( array( 'vid' => '1' ) );
		$layer->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$this->assertSame( 'ok', $layer->get_list( array( 'vid' => '1' ) )['status'] );
	}

	public function test_error_or_timeout_returns_the_stale_copy(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$layer->get_list( array( 'vid' => '1' ) );
		$this->expire_fresh();

		foreach ( array( array( 503, 'down' ), 'cURL error 28: timeout' ) as $failure ) {
			$layer->answers['/json?'] = $failure;
			$result                   = $layer->get_list( array( 'vid' => '1' ) );
			$this->assertSame( 'ok', $result['status'] );
			$this->assertTrue( $result['stale'] );
			$this->assertSame( '8160643', $result['data'][0]['id'] );
		}
	}

	public function test_failed_event_with_stale_copy_gives_stale_event(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->get_event( '8160643' );
		$this->expire_fresh();
		$layer->answers['json?ID=8160643'] = 'timeout';
		$result                            = $layer->get_event( '8160643' );
		$this->assertTrue( $result['stale'] );
		$this->assertSame( 'Stammtisch', $result['data']['title'] );
	}

	public function test_a_parallel_visitor_gets_the_stale_copy_while_a_refresh_is_running(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$layer->get_list( array( 'vid' => '1' ) );
		$this->expire_fresh();

		// Another request holds the refresh lock.
		$job = $layer->normalise_params( array( 'vid' => '1' ) );
		$this->assertTrue( $this->lock_list_entry( $layer ) );
		$before = $layer->count_requests();

		$result = $layer->get_list( array( 'vid' => '1' ) );
		$this->assertTrue( $result['stale'] );
		$this->assertSame( $before, $layer->count_requests(), 'No second remote call while the lock is held.' );
		$this->assertNotEmpty( $job );
	}

	public function test_the_lock_is_released_after_the_refresh(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array() ) );
		$layer->get_list( array( 'vid' => '1' ) );
		$this->expire_fresh();
		$layer->get_list( array( 'vid' => '1' ) );
		$locks = array_filter(
			array_keys( $this->transients ),
			function ( $key ) {
				return 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_LOCK );
			}
		);
		$this->assertSame( array(), array_values( $locks ) );
	}

	public function test_without_stale_copy_a_locked_entry_is_still_fetched(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$this->assertTrue( $this->lock_list_entry( $layer ) );
		$result = $layer->get_list( array( 'vid' => '1' ) );
		$this->assertSame( 'ok', $result['status'] );
		$this->assertFalse( $result['stale'] );
		$this->assertSame( 1, $layer->count_requests() );
	}

	/**
	 * Uses up the limit of the site; the next call of the data layer is another page view.
	 */
	private function use_up_the_limit(): void {
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				return 'evangtermine_cold_miss_limit' === $hook ? 0 : $value;
			}
		);
		Evangtermine_Datacache::reset_cold_miss();
	}

	public function test_above_the_limit_there_is_no_remote_call(): void {
		$layer = $this->make_layer();
		$layer->answers['json?ID=5'] = array( 200, 'Diese Veranstaltung existiert nicht.' );
		$this->assertSame( 'deleted', $layer->get_event( '5', array( 'limit_cold' => true ) )['status'] );
		$this->use_up_the_limit();

		$this->assertSame( 'rate_limited', $layer->get_event( '31', array( 'limit_cold' => true ) )['status'] );
		$this->assertSame( 'rate_limited', $layer->get_list( array( 'q' => 'x' ), array( 'limit_cold' => true ) )['status'] );
		$this->assertSame( 1, $layer->count_requests() );

		// Cached entries, known events and callers without the option are not limited.
		$this->assertSame( 'deleted', $layer->get_event( '5', array( 'limit_cold' => true ) )['status'] );
		$layer->answers['json?ID=3'] = array( 200, 'Diese Veranstaltung existiert nicht.' );
		$this->assertSame(
			'deleted',
			$layer->get_event(
				'31',
				array(
					'limit_cold'  => true,
					'known_event' => true,
				)
			)['status']
		);
		$this->assertSame( 'deleted', $layer->get_event( '32' )['status'] );
	}

	public function test_above_the_limit_a_stale_copy_is_served_without_a_refresh(): void {
		$layer                             = $this->make_layer();
		$layer->answers['json?ID=8160643'] = array( 200, $this->event_body( $this->raw_event() ) );
		$layer->get_event( '8160643' );
		$this->expire_fresh();
		$this->use_up_the_limit();
		$result = $layer->get_event( '8160643', array( 'limit_cold' => true ) );
		$this->assertSame( 'ok', $result['status'] );
		$this->assertTrue( $result['stale'] );
		$this->assertSame( 1, $layer->count_requests() );
	}

	public function test_the_stale_copy_of_a_visitor_search_lasts_one_hour(): void {
		foreach ( array( array( false, 604800 ), array( true, 3600 ) ) as $case ) {
			$this->expiry             = array();
			$layer                    = $this->make_layer();
			$layer->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
			$layer->get_list( array( 'q' => $case[0] ? 'a' : 'b' ), array( 'visitor_input' => $case[0] ) );
			$stale = array_filter(
				$this->expiry,
				function ( $key ) {
					return 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_STALE );
				},
				ARRAY_FILTER_USE_KEY
			);
			$this->assertSame( array( $case[1] ), array_values( $stale ) );
		}
	}

	public function test_events_of_a_list_are_known(): void {
		$layer                    = $this->make_layer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$this->assertSame( '', $layer->known_event_date( '8160643' ) );
		$layer->get_list( array( 'vid' => '1' ) );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}$/', $layer->known_event_date( '8160643' ) );
		$this->assertSame( 1, $layer->count_requests() );
	}

	public function test_unsafe_host_makes_no_request(): void {
		$layer = new Et_Test_Datalayer( 'localhost', 'https://' );
		$this->assertSame( 'unsafe_host', $layer->get_list( array( 'vid' => '1' ) )['status'] );
		$this->assertSame( 'unsafe_host', $layer->get_event( '1' )['status'] );
		$layer = new Et_Test_Datalayer( '127.0.0.1', 'https://' );
		$this->assertSame( 'unsafe_host', $layer->get_count( array() )['status'] );
		$layer = new Et_Test_Datalayer( '10.0.0.5', 'https://' );
		$this->assertSame( 'unsafe_host', $layer->get_lookup( 'people' )['status'] );
		$layer = new Et_Test_Datalayer( 'evil.example/path?x', 'https://' );
		$this->assertSame( 'unsafe_host', $layer->get_list( array() )['status'] );
		$this->assertSame( 0, $layer->count_requests() );
	}

	public function test_host_and_protocol_come_from_the_settings(): void {
		$this->options = array(
			'ethost'     => 'termine.ekir.de',
			'etprotocol' => 'https://',
		);
		$layer         = new Et_Test_Datalayer();
		$layer->answers['/json?'] = array( 200, $this->list_body( array() ) );
		$layer->get_list( array( 'vid' => '1' ) );
		$this->assertStringStartsWith( 'https://termine.ekir.de/json?', $layer->rounds[0]['list']['url'] );
	}

	public function test_cache_is_separate_per_host(): void {
		$a                    = new Et_Test_Datalayer( 'a.example.test', 'https://' );
		$b                    = new Et_Test_Datalayer( 'b.example.test', 'https://' );
		$a->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$b->answers['/json?'] = array( 200, $this->list_body( array( $this->raw_event( array( 'ID' => '5' ) ) ) ) );
		$this->assertSame( '8160643', $a->get_list( array( 'vid' => '1' ) )['data'][0]['id'] );
		$this->assertSame( '5', $b->get_list( array( 'vid' => '1' ) )['data'][0]['id'] );
	}

	public function test_parallel_transport_is_used_and_all_requests_are_validated(): void {
		Functions\when( 'wp_http_validate_url' )->alias(
			function ( $url ) {
				return false === strpos( $url, 'unsafe' );
			}
		);
		Functions\expect( 'wp_remote_get' )->never();
		$layer            = $this->make_layer();
		Requests::$answer = array(
			'a' => (object) array(
				'status_code' => 200,
				'body'        => 'A',
			),
			'b' => (object) array(
				'status_code' => 200,
				'body'        => 'B',
			),
		);
		Requests::$batches = array();

		$responses = $layer->real_http_get_many(
			array(
				'a' => array(
					'url'     => 'https://calendar.example.test/json?a=1',
					'timeout' => 5,
				),
				'b' => array(
					'url'     => 'https://calendar.example.test/xml?b=1',
					'timeout' => 3,
				),
			)
		);
		// Every request has its own hooks (Requests adds callbacks to them) with the certificates of WordPress.
		$hooks = array_column( array_column( Requests::$batches[0], 'options' ), 'hooks' );
		$this->assertCount( 2, $hooks );
		$this->assertNotSame( $hooks[0], $hooks[1] );
		$this->assertCount( 1, $hooks[1]->hooks['curl.before_multi_add'] );
		$this->assertSame( 'A', $responses['a']['body'] );
		$this->assertSame( 'B', $responses['b']['body'] );
		$this->assertCount( 1, Requests::$batches );
		$this->assertSame( 3, Requests::$batches[0]['b']['options']['timeout'] );
		$this->assertSame( 0, Requests::$batches[0]['a']['options']['redirects'] );
	}

	public function test_sequential_fallback_when_the_parallel_transport_throws(): void {
		Functions\when( 'wp_http_validate_url' )->justReturn( true );
		Functions\when( 'is_wp_error' )->alias(
			function ( $thing ) {
				return $thing instanceof WP_Error;
			}
		);
		$calls = array();
		Functions\when( 'wp_remote_get' )->alias(
			function ( $url, $args ) use ( &$calls ) {
				$calls[] = array( $url, $args );
				return array( 'body' => 'S:' . $url );
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->alias(
			function ( $response ) {
				return $response['body'];
			}
		);

		Requests::$answer = new RuntimeException( 'curl_multi failed' );
		$layer            = $this->make_layer();
		$responses        = $layer->real_http_get_many(
			array(
				'a' => array(
					'url'     => 'https://calendar.example.test/json?a=1',
					'timeout' => 5,
				),
				'b' => array(
					'url'     => 'https://calendar.example.test/xml?b=1',
					'timeout' => 3,
				),
			)
		);
		$this->assertCount( 2, $calls );
		$this->assertSame( 'S:https://calendar.example.test/json?a=1', $responses['a']['body'] );
		$this->assertTrue( $calls[0][1]['reject_unsafe_urls'] );
		$this->assertSame( 3, $calls[1][1]['timeout'] );
		Requests::$answer = array();
	}

	public function test_only_failed_parallel_requests_are_repeated_sequentially(): void {
		Functions\when( 'wp_http_validate_url' )->justReturn( true );
		Functions\when( 'is_wp_error' )->alias(
			function ( $thing ) {
				return $thing instanceof WP_Error;
			}
		);
		$calls = array();
		Functions\when( 'wp_remote_get' )->alias(
			function ( $url ) use ( &$calls ) {
				$calls[] = $url;
				return new WP_Error( 'http_request_failed', 'timeout' );
			}
		);
		Requests::$answer = array(
			'a' => (object) array(
				'status_code' => 200,
				'body'        => 'A',
			),
			'b' => new RuntimeException( 'timeout' ),
		);
		$layer            = $this->make_layer();
		$responses        = $layer->real_http_get_many(
			array(
				'a' => array(
					'url'     => 'https://calendar.example.test/json?a=1',
					'timeout' => 5,
				),
				'b' => array(
					'url'     => 'https://calendar.example.test/xml?b=1',
					'timeout' => 3,
				),
			)
		);
		$this->assertSame( array( 'https://calendar.example.test/xml?b=1' ), $calls );
		$this->assertSame( 'A', $responses['a']['body'] );
		$this->assertSame( 'timeout', $responses['b']['error'] );
		Requests::$answer = array();
	}
	public function test_a_timeout_in_the_parallel_round_is_not_repeated(): void {
		Functions\when( 'wp_http_validate_url' )->justReturn( true );
		Functions\when( 'is_wp_error' )->alias(
			function ( $thing ) {
				return $thing instanceof WP_Error;
			}
		);
		$calls = array();
		Functions\when( 'wp_remote_get' )->alias(
			function ( $url ) use ( &$calls ) {
				$calls[] = $url;
				return new WP_Error( 'http_request_failed', 'timeout' );
			}
		);
		Requests::$answer = array(
			'a' => (object) array(
				'status_code' => 200,
				'body'        => 'A',
			),
			'b' => new RuntimeException( 'cURL error 28: Operation timed out' ),
		);
		$layer            = $this->make_layer();
		$responses        = $layer->real_http_get_many(
			array(
				'a' => array(
					'url'     => 'https://calendar.example.test/json?a=1',
					'timeout' => 5,
				),
				'b' => array(
					'url'     => 'https://calendar.example.test/xml?b=1',
					'timeout' => 3,
				),
			)
		);
		$this->assertSame( array(), $calls );
		$this->assertSame( 'A', $responses['a']['body'] );
		$this->assertStringContainsString( 'timed out', $responses['b']['error'] );
		Requests::$answer = array();
	}

	public function test_unsafe_url_is_not_sent_in_parallel_and_the_redirect_is_retried_sequentially(): void {
		Functions\when( 'wp_http_validate_url' )->alias(
			function ( $url ) {
				return false === strpos( $url, 'unsafe' );
			}
		);
		Functions\when( 'is_wp_error' )->justReturn( false );
		$calls = array();
		Functions\when( 'wp_remote_get' )->alias(
			function ( $url ) use ( &$calls ) {
				$calls[] = $url;
				return array( 'body' => 'S' );
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn( 'S' );
		Requests::$answer  = array(
			'a' => (object) array(
				'status_code' => 301,
				'body'        => '',
			),
		);
		Requests::$batches = array();
		$layer             = $this->make_layer();
		$layer->real_http_get_many(
			array(
				'a' => array(
					'url'     => 'https://calendar.example.test/json?a=1',
					'timeout' => 5,
				),
				'b' => array(
					'url'     => 'https://unsafe.example.test/xml?b=1',
					'timeout' => 3,
				),
			)
		);
		$this->assertArrayNotHasKey( 'b', Requests::$batches[0] );
		// Both go to wp_remote_get, which applies reject_unsafe_urls itself.
		$this->assertCount( 2, $calls );
		Requests::$answer = array();
	}

	public function test_parallel_round_is_skipped_when_the_site_relies_on_http_api_filters(): void {
		Functions\when( 'wp_http_validate_url' )->justReturn( true );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'has_filter' )->alias(
			function ( $hook ) {
				return 'pre_http_request' === $hook;
			}
		);
		$calls = array();
		Functions\when( 'wp_remote_get' )->alias(
			function ( $url ) use ( &$calls ) {
				$calls[] = $url;
				return array( 'body' => 'S' );
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn( 'S' );
		Requests::$batches = array();
		Requests::$answer  = array();

		$this->make_layer()->real_http_get_many(
			array(
				'a' => array(
					'url'     => 'https://calendar.example.test/json?a=1',
					'timeout' => 5,
				),
				'b' => array(
					'url'     => 'https://calendar.example.test/xml?b=1',
					'timeout' => 3,
				),
			)
		);
		$this->assertSame( array(), Requests::$batches, 'Requests must not be used directly.' );
		$this->assertCount( 2, $calls );
	}

	public function test_parallel_round_can_be_switched_off_with_a_filter(): void {
		Functions\when( 'wp_http_validate_url' )->justReturn( true );
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value ) {
				return 'evangtermine_parallel_requests' === $hook ? false : $value;
			}
		);
		Functions\when( 'wp_remote_get' )->justReturn( array( 'body' => 'S' ) );
		Functions\when( 'wp_remote_retrieve_response_code' )->justReturn( 200 );
		Functions\when( 'wp_remote_retrieve_body' )->justReturn( 'S' );
		Requests::$batches = array();

		$responses = $this->make_layer()->real_http_get_many(
			array(
				'a' => array(
					'url'     => 'https://calendar.example.test/json?a=1',
					'timeout' => 5,
				),
				'b' => array(
					'url'     => 'https://calendar.example.test/xml?b=1',
					'timeout' => 3,
				),
			)
		);
		$this->assertSame( array(), Requests::$batches );
		$this->assertSame( 'S', $responses['b']['body'] );
	}

	/**
	 * Expires all fresh entries but keeps the stale copies.
	 */
	private function expire_fresh(): void {
		foreach ( array_keys( $this->transients ) as $key ) {
			if ( 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_PREFIX ) ) {
				unset( $this->transients[ $key ] );
			}
		}
	}

	/**
	 * Takes the refresh lock of the entry `list` for vid=1, as another request would.
	 *
	 * @param Evangtermine_Datalayer $layer Layer.
	 * @return boolean
	 */
	private function lock_list_entry( $layer ): bool {
		$params   = $layer->normalise_params( array( 'vid' => '1' ) );
		$cache_id = 'https://' . self::HOST . '|json?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
		return Evangtermine_Datacache::acquire_lock( 'list', $cache_id );
	}
}
