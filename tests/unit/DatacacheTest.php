<?php
/**
 * Tests of the data layer cache (issue #108): jitter, negative cache, lock, cold-miss limit.
 *
 * @package evangtermine
 */

class DatacacheTest extends Et_Data_Test_Case {

	public function test_browsers_do_not_keep_answers_too_long(): void {
		$response = new class() {
			/** @var array */
			public $headers = array();

			public function header( $name, $value ) {
				$this->headers[ $name ] = $value;
			}
		};
		Evangtermine_Datacache::browser_cache( $response, 300 );
		$this->assertSame( 'public, max-age=300', $response->headers['Cache-Control'] );
		$this->assertEqualsWithDelta( time() + 300, strtotime( $response->headers['Expires'] ), 2 );
		// The time adds to the age of the data in the cache of the plugin (#345).
		Evangtermine_Datacache::browser_cache( $response, 86400 );
		$this->assertSame( 'public, max-age=900', $response->headers['Cache-Control'] );

		$before = Evangtermine_Datacache::versioned_url( 'https://example.org/wp-json/x' );
		$this->assertStringStartsWith( 'https://example.org/wp-json/x?et_v=', $before );
		$this->assertStringStartsWith( 'https://example.org/?rest_route=/x&et_v=', Evangtermine_Datacache::versioned_url( 'https://example.org/?rest_route=/x' ) );
		Evangtermine_Datacache::new_generation();
		$this->assertNotSame( $before, Evangtermine_Datacache::versioned_url( 'https://example.org/wp-json/x' ) );
	}

	public function test_jitter_stays_within_ten_percent(): void {
		$seen = array();
		for ( $i = 0; $i < 300; $i++ ) {
			$ttl = Evangtermine_Datacache::jitter( 900 );
			$this->assertGreaterThanOrEqual( 810, $ttl );
			$this->assertLessThanOrEqual( 990, $ttl );
			$seen[ $ttl ] = true;
		}
		$this->assertGreaterThan( 20, count( $seen ), 'The TTL must actually vary.' );
		$this->assertSame( 5, Evangtermine_Datacache::jitter( 5 ) );
	}

	public function test_store_writes_fresh_and_stale_copy(): void {
		Evangtermine_Datacache::store( 'event', 'x', array( 'a' => 1 ), 3600 );
		$fresh = Evangtermine_Datacache::get_fresh( 'event', 'x' );
		$stale = Evangtermine_Datacache::get_stale( 'event', 'x' );
		$this->assertSame( array( 'a' => 1 ), $fresh['data'] );
		$this->assertSame( array( 'a' => 1 ), $stale['data'] );

		$fresh_key = Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_PREFIX, 'event', 'x' );
		$stale_key = Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_STALE, 'event', 'x' );
		$this->assertGreaterThanOrEqual( 3240, $this->expiry[ $fresh_key ] );
		$this->assertLessThanOrEqual( 3960, $this->expiry[ $fresh_key ] );
		$this->assertSame( 604800, $this->expiry[ $stale_key ] );
	}

	public function test_negative_entry_lasts_ten_minutes_and_removes_the_stale_copy(): void {
		Evangtermine_Datacache::store( 'event', 'x', array( 'a' => 1 ), 3600 );
		Evangtermine_Datacache::store_negative( 'event', 'x' );

		$fresh = Evangtermine_Datacache::get_fresh( 'event', 'x' );
		$this->assertSame( 'not_found', $fresh['neg'] );
		$this->assertNull( Evangtermine_Datacache::get_stale( 'event', 'x' ) );
		$key = Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_PREFIX, 'event', 'x' );
		$this->assertGreaterThanOrEqual( 540, $this->expiry[ $key ] );
		$this->assertLessThanOrEqual( 660, $this->expiry[ $key ] );
	}

	public function test_lock_is_exclusive_and_can_be_released(): void {
		$this->assertTrue( Evangtermine_Datacache::acquire_lock( 'list', 'k' ) );
		$this->assertFalse( Evangtermine_Datacache::acquire_lock( 'list', 'k' ) );
		$this->assertTrue( Evangtermine_Datacache::acquire_lock( 'list', 'other' ) );
		Evangtermine_Datacache::release_lock( 'list', 'k' );
		$this->assertTrue( Evangtermine_Datacache::acquire_lock( 'list', 'k' ) );
	}

	/**
	 * One page view of a visitor.
	 */
	private function page_view( bool $known = false ): bool {
		Evangtermine_Datacache::reset_cold_miss();
		return Evangtermine_Datacache::cold_miss_allowed( $known );
	}

	public function test_the_limit_is_120_per_minute_for_the_whole_site(): void {
		for ( $i = 0; $i < 120; $i++ ) {
			$_SERVER['REMOTE_ADDR'] = '203.0.113.' . $i;
			$this->assertTrue( $this->page_view(), 'Page view ' . $i );
		}
		$this->assertFalse( $this->page_view() );
		unset( $_SERVER['REMOTE_ADDR'] );
		$this->assertTrue( $this->page_view( true ), 'Known events have their own limit.' );
	}

	public function test_known_events_are_limited_to_600_per_minute(): void {
		for ( $i = 0; $i < 600; $i++ ) {
			$this->assertTrue( $this->page_view( true ) );
		}
		$this->assertFalse( $this->page_view( true ) );
		$this->assertTrue( $this->page_view() );
	}

	public function test_a_page_view_counts_once(): void {
		for ( $i = 0; $i < 500; $i++ ) {
			$this->assertTrue( Evangtermine_Datacache::cold_miss_allowed() );
		}
		$this->assertSame( 1, $this->transients[ Evangtermine_Datacache::TRANSIENT_COLD . 'site' ]['count'] );
	}

	public function test_the_window_starts_again_after_a_minute(): void {
		for ( $i = 0; $i < 121; $i++ ) {
			$this->page_view();
		}
		$this->assertFalse( $this->page_view() );
		$this->transients[ Evangtermine_Datacache::TRANSIENT_COLD . 'site' ]['start'] -= 61;
		$this->assertTrue( $this->page_view() );
	}

	public function test_corrupt_transient_is_a_miss(): void {
		$key                      = Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_PREFIX, 'event', 'x' );
		$this->transients[ $key ] = 'garbage';
		$this->assertNull( Evangtermine_Datacache::get_fresh( 'event', 'x' ) );
	}
}
