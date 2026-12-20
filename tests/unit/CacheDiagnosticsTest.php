<?php
/**
 * Tests of the cache settings, index, counters, "Clear cache" and the diagnostics (issue #109).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

class CacheDiagnosticsTest extends Et_Data_Test_Case {

	/**
	 * Actions fired during the test (name => number of calls).
	 *
	 * @var array
	 */
	private $actions = array();

	/**
	 * Writes of update_option() (option name => number of calls).
	 *
	 * @var array
	 */
	private $writes = array();

	protected function setUp(): void {
		parent::setUp();
		$this->actions = array();
		$this->writes  = array();
		Functions\when( 'do_action' )->alias(
			function ( $name ) {
				$this->actions[ $name ] = ( isset( $this->actions[ $name ] ) ? $this->actions[ $name ] : 0 ) + 1;
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->options[ $name ] = $value;
				$this->writes[ $name ]  = ( isset( $this->writes[ $name ] ) ? $this->writes[ $name ] : 0 ) + 1;
				return true;
			}
		);
		Functions\when( 'has_action' )->justReturn( false );
		Functions\when( 'wp_date' )->alias(
			function ( $format, $time ) {
				return gmdate( 'Y-m-d H:i', $time );
			}
		);
		Functions\when( 'human_time_diff' )->justReturn( '1 min' );
		$GLOBALS['wpdb'] = new class() {
			public $options = 'wp_options';
			public $queries = array();
			public function esc_like( $text ) {
				return addcslashes( $text, '_%\\' );
			}
			public function prepare( $query, ...$args ) {
				return $query . ' ' . implode( ' ', $args );
			}
			public function query( $query ) {
				$this->queries[] = $query;
				return 0;
			}
		};
		require_once ET_BASE_PATH . '/application/forms/cache-settings.php';
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	private function layer() {
		$layer                    = new Et_Test_Datalayer( self::HOST, 'https://' );
		$layer->answers['/json?'] = array( 200, '[{"Veranstaltung":{"ID":"1","START":"2026-11-23 18:00:00","_event_TITLE":"A"}}]' );
		return $layer;
	}

	public function test_ttl_defaults_and_settings(): void {
		$this->assertSame( 900, Evangtermine_Datacache::ttl_list() );
		$this->assertSame( 3600, Evangtermine_Datacache::ttl_event() );
		$this->assertSame( 300, Evangtermine_Datacache::ttl_list_visitor() );

		$this->options = array(
			'evangtermine_ttl_list'  => '2',
			'evangtermine_ttl_event' => '120',
		);
		$this->assertSame( 120, Evangtermine_Datacache::ttl_list() );
		$this->assertSame( 7200, Evangtermine_Datacache::ttl_event() );
		$this->assertSame( 120, Evangtermine_Datacache::ttl_list_visitor(), 'The visitor TTL is never longer than the list TTL.' );
	}

	public function test_invalid_stored_ttl_falls_back_and_range_is_enforced(): void {
		$this->options = array(
			'evangtermine_ttl_list'  => 'abc',
			'evangtermine_ttl_event' => '99999',
		);
		$this->assertSame( 900, Evangtermine_Datacache::ttl_list() );
		$this->assertSame( 86400, Evangtermine_Datacache::ttl_event() );
		$this->options['evangtermine_ttl_list'] = '0';
		$this->assertSame( 60, Evangtermine_Datacache::ttl_list() );
		$this->options['evangtermine_ttl_list'] = array( '5' );
		$this->assertSame( 900, Evangtermine_Datacache::ttl_list() );
	}

	public function test_data_layer_uses_the_ttl_settings(): void {
		$this->options = array(
			'evangtermine_ttl_list'  => '10',
			'evangtermine_ttl_event' => '30',
		);
		$layer         = $this->layer();
		$layer->get_list( array( 'vid' => '1' ) );

		$list_key  = null;
		$event_key = null;
		foreach ( array_keys( $this->expiry ) as $key ) {
			if ( 0 === strpos( $key, 'evangtermine_dl_1_list_' ) ) {
				$list_key = $key;
			}
			if ( 0 === strpos( $key, 'evangtermine_dl_1_event_' ) ) {
				$event_key = $key;
			}
		}
		$this->assertGreaterThanOrEqual( 540, $this->expiry[ $list_key ] );
		$this->assertLessThanOrEqual( 660, $this->expiry[ $list_key ] );
		$this->assertGreaterThanOrEqual( 1620, $this->expiry[ $event_key ] );
		$this->assertLessThanOrEqual( 1980, $this->expiry[ $event_key ] );
	}

	public function test_sanitize_minutes(): void {
		Functions\expect( 'add_settings_error' )->never();
		$this->assertSame( '15', evangtermine_sanitize_ttl_list( '' ) );
		$this->assertSame( '60', evangtermine_sanitize_ttl_event( '' ) );
		$this->assertSame( '45', evangtermine_sanitize_ttl_list( ' 45 ' ) );
	}

	public function test_sanitize_minutes_clamps_with_a_warning(): void {
		Functions\expect( 'add_settings_error' )->twice();
		$this->assertSame( '1440', evangtermine_sanitize_ttl_list( '5000' ) );
		$this->assertSame( '1', evangtermine_sanitize_ttl_event( '0' ) );
	}

	public function test_sanitize_minutes_keeps_the_previous_value_for_text(): void {
		$this->options = array( 'evangtermine_ttl_event' => '90' );
		Functions\expect( 'add_settings_error' )->twice();
		$this->assertSame( '90', evangtermine_sanitize_ttl_event( 'soon' ) );
		$this->assertSame( '15', evangtermine_sanitize_ttl_list( '1.5' ) );
	}

	public function test_index_is_written_once_per_request_and_only_when_data_was_stored(): void {
		$layer = $this->layer();
		$layer->get_list( array( 'vid' => '1' ) );
		$layer->get_event( '1', array( 'need_detail' => false ) );
		Evangtermine_Cachestats::flush();

		$this->assertSame( 1, $this->writes['evangtermine_cache_index'] );
		$index = $this->options['evangtermine_cache_index'];
		$this->assertCount( 2, $index['entries'], 'The list and the event filled from it.' );
		$this->assertGreaterThan( 0, $index['last_ok'] );
	}

	public function test_cache_hits_never_write_the_index(): void {
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( true );
		$layer = $this->layer();
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();
		$this->writes = array();

		$layer->get_list( array( 'vid' => '1' ) );
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();

		$this->assertSame( array(), $this->writes );
		$this->assertSame( 2, $this->transients['evangtermine_dg_stats']['hits'] );
	}

	public function test_hit_only_requests_are_sampled_without_a_persistent_object_cache(): void {
		$layer = $this->layer();
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();
		$stats = Evangtermine_Cachestats::diagnostics()['hits'];

		// Not in the sample: no write at all.
		Functions\when( 'wp_rand' )->justReturn( 2 );
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();
		$this->assertSame( $stats, Evangtermine_Cachestats::diagnostics()['hits'] );

		// In the sample: counted ten times.
		Functions\when( 'wp_rand' )->justReturn( 1 );
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();
		$this->assertSame( $stats + 10, Evangtermine_Cachestats::diagnostics()['hits'] );
	}

	public function test_requests_with_a_miss_are_counted_exactly_without_a_persistent_object_cache(): void {
		Functions\when( 'wp_rand' )->justReturn( 2 );
		$layer = $this->layer();
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();
		$data = Evangtermine_Cachestats::diagnostics();
		$this->assertSame( 1, $data['misses'] );
	}

	public function test_counters_are_merged_into_the_index_at_most_every_five_minutes(): void {
		$layer = $this->layer();
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();
		$index = $this->options['evangtermine_cache_index'];
		$this->assertSame( 1, $index['misses'], 'The first write merges (nothing was merged before).' );

		// Within five minutes a new store does not merge the counters, they stay in the transient.
		$layer->get_list( array( 'vid' => '1' ) );
		$layer->get_list( array( 'vid' => '2' ) );
		Evangtermine_Cachestats::flush();
		$index = $this->options['evangtermine_cache_index'];
		$this->assertSame( 1, $index['misses'] );
		$this->assertSame( 1, $index['hits'] + $this->transients['evangtermine_dg_stats']['hits'] );
		$this->assertSame( 1, $this->transients['evangtermine_dg_stats']['misses'] );

		// The diagnostics add both parts.
		$data = Evangtermine_Cachestats::diagnostics();
		$this->assertSame( 1, $data['hits'] );
		$this->assertSame( 2, $data['misses'] );

		// After five minutes the next store merges.
		$this->options['evangtermine_cache_index']['merged'] = time() - 301;
		$layer->get_list( array( 'vid' => '3' ) );
		Evangtermine_Cachestats::flush();
		$index = $this->options['evangtermine_cache_index'];
		$this->assertSame( 3, $index['misses'] );
		$this->assertArrayNotHasKey( 'evangtermine_dg_stats', $this->transients );
	}

	public function test_diagnostics_count_entries_per_type_and_size(): void {
		$layer = $this->layer();
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();

		$data = Evangtermine_Cachestats::diagnostics();
		$this->assertSame( 1, $data['types']['list']['count'] );
		$this->assertSame( 1, $data['types']['event']['count'] );
		$this->assertSame( 0, $data['types']['lookup']['count'] );
		$this->assertSame( 2, $data['count'] );
		$this->assertGreaterThan( 0, $data['size'] );
		$this->assertSame( $data['types']['list']['size'] + $data['types']['event']['size'], $data['size'] );
		$this->assertGreaterThan( 0, $data['newest'] );
		$this->assertLessThanOrEqual( $data['newest'], $data['oldest'] );
		$this->assertFalse( $data['ext'] );
	}

	public function test_diagnostics_report_a_persistent_object_cache(): void {
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( true );
		$this->assertTrue( Evangtermine_Cachestats::diagnostics()['ext'] );
	}

	public function test_last_remote_error_is_recorded_for_http_status_and_timeout(): void {
		$layer                    = $this->layer();
		$layer->answers['/json?'] = array( 503, 'down' );
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();
		$error = Evangtermine_Cachestats::diagnostics()['error'];
		$this->assertSame( 503, $error['code'] );
		$this->assertSame( 'list', $error['type'] );
		$this->assertSame( 'HTTP status 503', explode( ', ', evangtermine_describe_error( $error ) )[1] );

		$layer->answers['/json?'] = 'cURL error 28: Operation timed out';
		$layer->get_list( array( 'vid' => '2' ) );
		Evangtermine_Cachestats::flush();
		$error = Evangtermine_Cachestats::diagnostics()['error'];
		$this->assertSame( 0, $error['code'] );
		$this->assertStringEndsWith( 'timeout', evangtermine_describe_error( $error ) );
		$this->assertSame( 'none', evangtermine_describe_error( null ) );
	}

	public function test_external_flush_is_detected_when_the_marker_is_gone(): void {
		$layer = $this->layer();
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();
		$this->assertArrayHasKey( 'evangtermine_dg_marker', $this->transients );
		$this->assertSame( 0, Evangtermine_Cachestats::diagnostics()['external'] );

		// Another plugin flushes the object cache: transients are gone, the option stays.
		$this->transients = array();
		Evangtermine_Cachestats::detect_external_flush();

		$data = Evangtermine_Cachestats::diagnostics();
		$this->assertGreaterThan( 0, $data['external'] );
		$this->assertSame( 0, $data['count'], 'The index forgot the entries that no longer exist.' );
		$this->assertArrayHasKey( 'evangtermine_dg_marker', $this->transients, 'The marker is set again.' );
	}

	public function test_no_external_flush_is_reported_without_entries(): void {
		Evangtermine_Cachestats::detect_external_flush();
		$this->assertSame( 0, Evangtermine_Cachestats::diagnostics()['external'] );
	}

	public function test_clear_deletes_data_fires_the_action_and_purges_detected_page_caches(): void {
		$purged = array();
		Functions\when( 'rocket_clean_domain' )->alias(
			function () use ( &$purged ) {
				$purged[] = 'rocket';
			}
		);
		Functions\when( 'w3tc_flush_all' )->alias(
			function () use ( &$purged ) {
				$purged[] = 'w3tc';
			}
		);
		Functions\when( 'apply_filters' )->returnArg( 2 );

		$layer = $this->layer();
		$layer->get_list( array( 'vid' => '1' ) );
		Evangtermine_Cachestats::flush();
		$this->assertNotEmpty( preg_grep( '/^evangtermine_d[ls]_/', array_keys( $this->transients ) ) );

		$this->assertSame( array( 'WP Rocket', 'W3 Total Cache' ), Evangtermine_Cachepurge::detected() );
		$result = Evangtermine_Cachepurge::clear_all();

		$this->assertSame( array( 'WP Rocket', 'W3 Total Cache' ), $result );
		$this->assertSame( array( 'rocket', 'w3tc' ), $purged );
		$this->assertSame( 1, $this->actions['evangtermine_cache_cleared'] );
		$this->assertCount( 5, $GLOBALS['wpdb']->queries, 'Orphaned entries, locks, counters and the remote HTML cache are removed from the options table.' );
		$this->assertNotEmpty( preg_grep( '/et\\\\_stream\\\\_%/', $GLOBALS['wpdb']->queries ), 'The cache of the remote HTML (et_stream_) is cleared too.' );
		$this->assertSame( array(), preg_grep( '/^evangtermine_d[ls]_/', array_keys( $this->transients ) ) );
		$data = Evangtermine_Cachestats::diagnostics();
		$this->assertSame( 0, $data['count'] );
		$this->assertSame( 0, $data['hits'] + $data['misses'] );
		$this->assertSame( array( 'WP Rocket', 'W3 Total Cache' ), $data['cleared']['purged'] );
		$this->assertArrayHasKey( 'evangtermine_dg_marker', $this->transients, 'A clear is not an external flush.' );
	}

	public function test_clear_is_complete_with_a_persistent_object_cache_and_an_index_above_the_cap(): void {
		// With a persistent object cache there are no options rows to find by LIKE: only the index and the
		// generation can make the clearing complete.
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( true );
		$total = Evangtermine_Cachestats::MAX_ENTRIES + 25;
		for ( $i = 0; $i < $total; $i++ ) {
			Evangtermine_Datacache::store( 'event', 'e' . $i, array( 'i' => $i ), 3600 );
		}
		Evangtermine_Cachestats::flush();
		$data = Evangtermine_Cachestats::diagnostics();
		$this->assertSame( Evangtermine_Cachestats::MAX_ENTRIES, $data['count'], 'The index is capped.' );
		$this->assertTrue( $data['truncated'] );
		$this->assertNotNull( Evangtermine_Datacache::get_fresh( 'event', 'e0' ) );

		Evangtermine_Cachepurge::clear_all();

		for ( $i = 0; $i < $total; $i++ ) {
			$this->assertNull( Evangtermine_Datacache::get_fresh( 'event', 'e' . $i ), "Entry $i survived the clearing." );
			$this->assertNull( Evangtermine_Datacache::get_stale( 'event', 'e' . $i ), "Stale copy $i survived the clearing." );
		}
		$this->assertFalse( Evangtermine_Cachestats::diagnostics()['truncated'], 'A clear resets the note.' );
	}

	public function test_clear_changes_the_generation_and_with_it_every_key(): void {
		$before = Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_PREFIX, 'event', 'x' );
		$lock   = Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_LOCK, 'event', 'x' );
		$this->assertSame( $before, Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_PREFIX, 'event', 'x' ), 'The generation is stable within a request.' );

		Evangtermine_Cachepurge::clear_all();

		$this->assertNotSame( $before, Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_PREFIX, 'event', 'x' ) );
		$this->assertNotSame( $lock, Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_LOCK, 'event', 'x' ) );
		$this->assertGreaterThan( 1, (int) $this->options['evangtermine_cache_gen'] );
		$this->assertLessThanOrEqual( 172, strlen( Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_STALE, 'lookup', 'x' ) ) );
	}

	public function test_clear_without_page_cache_plugin_still_clears(): void {
		$result = Evangtermine_Cachepurge::clear_all();
		$this->assertSame( array(), $result );
		$this->assertSame( 1, $this->actions['evangtermine_cache_cleared'] );
	}

	public function test_a_failing_page_cache_purge_does_not_stop_the_others(): void {
		Functions\when( 'apply_filters' )->alias(
			function ( $name, $value ) {
				if ( 'evangtermine_page_cache_purgers' === $name ) {
					$value['Broken'] = array(
						function () {
							return true;
						},
						function () {
							throw new RuntimeException( 'broken' );
						},
					);
					$value['Works']  = array(
						function () {
							return true;
						},
						function () {},
					);
				}
				return $value;
			}
		);
		$this->assertSame( array( 'Works' ), Evangtermine_Cachepurge::purge_page_caches() );
	}

	public function test_clear_handler_checks_capability_and_nonce(): void {
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'current_user_can' )->justReturn( false );
		Functions\when( 'wp_die' )->alias(
			function () {
				throw new RuntimeException( 'wp_die' );
			}
		);
		$this->expectException( RuntimeException::class );
		try {
			evangtermine_handle_clear_cache();
		} finally {
			$this->assertArrayNotHasKey( 'evangtermine_cache_cleared', $this->actions );
		}
	}

	public function test_clear_handler_stops_on_a_bad_nonce(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		Functions\when( 'check_admin_referer' )->alias(
			function () {
				throw new RuntimeException( 'bad nonce' );
			}
		);
		try {
			evangtermine_handle_clear_cache();
			$this->fail( 'The handler must stop.' );
		} catch ( RuntimeException $e ) {
			$this->assertSame( 'bad nonce', $e->getMessage() );
		}
		$this->assertArrayNotHasKey( 'evangtermine_cache_cleared', $this->actions );
	}
}
