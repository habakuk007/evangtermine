<?php
/**
 * Tests of the data layer cache (issue #108): jitter, negative cache, lock, cold-miss limit.
 *
 * @package evangtermine
 */

class DatacacheTest extends Et_Data_Test_Case {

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

	public function test_cold_miss_limit_is_30_per_client_and_minute(): void {
		for ( $i = 0; $i < 30; $i++ ) {
			$this->assertTrue( Evangtermine_Datacache::cold_miss_allowed( '203.0.113.5' ), 'Request ' . $i );
		}
		$this->assertFalse( Evangtermine_Datacache::cold_miss_allowed( '203.0.113.5' ) );
		$this->assertTrue( Evangtermine_Datacache::cold_miss_allowed( '203.0.113.6' ), 'Other clients are not affected.' );
	}

	public function test_cold_miss_window_starts_again_after_a_minute(): void {
		for ( $i = 0; $i < 30; $i++ ) {
			Evangtermine_Datacache::cold_miss_allowed( '203.0.113.5' );
		}
		$key = Evangtermine_Datacache::TRANSIENT_COLD . md5( '203.0.113.5' );
		$this->transients[ $key ]['start'] -= 61;
		$this->assertTrue( Evangtermine_Datacache::cold_miss_allowed( '203.0.113.5' ) );
	}

	public function test_client_id_uses_remote_addr_and_ignores_forwarding_headers(): void {
		$_SERVER['REMOTE_ADDR']          = '203.0.113.9';
		$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1';
		try {
			$this->assertSame( '203.0.113.9', Evangtermine_Datacache::client_id() );
		} finally {
			unset( $_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_X_FORWARDED_FOR'] );
		}
	}

	public function test_corrupt_transient_is_a_miss(): void {
		$key                      = Evangtermine_Datacache::key( Evangtermine_Datacache::TRANSIENT_PREFIX, 'event', 'x' );
		$this->transients[ $key ] = 'garbage';
		$this->assertNull( Evangtermine_Datacache::get_fresh( 'event', 'x' ) );
	}
}
