<?php
/**
 * Tests for the RSS feed and the calendar with all events (issues #300 and #301) and the calendar with the internal events (#370).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_basepage.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_ical.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_imageproxy.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_feeds.php';

class FeedsTest extends Et_Data_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
			define( 'MINUTE_IN_SECONDS', 60 );
		}
		$this->options = array(
			'vid'                              => '952',
			Evangtermine_Basepage::OPTION_PAGE => 7,
			Evangtermine_Basepage::OPTION_FOUND => 0,
		);
		Functions\when( 'absint' )->alias( 'intval' );
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		Functions\when( 'get_bloginfo' )->alias(
			function ( $name ) {
				return 'name' === $name ? 'Kirche &amp; Co' : 'de-DE';
			}
		);
		Functions\when( 'wp_specialchars_decode' )->alias( 'htmlspecialchars_decode' );
		Functions\when( 'get_post' )->justReturn( null );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/termine/' );
		Functions\when( 'user_trailingslashit' )->alias(
			function ( $value ) {
				return rtrim( $value, '/' ) . '/';
			}
		);
		Functions\when( 'trailingslashit' )->alias(
			function ( $value ) {
				return rtrim( $value, '/' ) . '/';
			}
		);
		Functions\when( 'sanitize_title' )->alias(
			function ( $title ) {
				return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $title ) ), '-' );
			}
		);
	}

	private function day( int $days ): string {
		return ( new DateTimeImmutable( 'today', new DateTimeZone( 'Europe/Berlin' ) ) )->modify( $days . ' days' )->format( 'Y-m-d' );
	}

	private function event_in( int $days, string $id, array $more = array() ): array {
		$date = $this->day( $days );
		return $this->raw_event(
			array_merge(
				array(
					'ID'        => $id,
					'DATUM'     => 'Montag, ' . gmdate( 'j.n.', (int) strtotime( $date ) ) . ' 19:30 Uhr',
					'START'     => $date . ' 19:30:00',
					'START_RFC' => $date . 'T19:30:00.000+01:00',
					'END_RFC'   => $date . 'T21:30:00.000+01:00',
				),
				$more
			)
		);
	}

	private function layer(): Et_Test_Datalayer {
		$layer = $this->make_layer();
		$layer->answers[ 'start=' . $this->day( 0 ) ]   = array(
			200,
			$this->list_body(
				array(
					$this->event_in( 9, '12', array( '_event_EVENTTYPE' => 'keine Angabe' ) ),
					$this->event_in( 3, '11', array( '_event_TITLE' => "Brot & <b>Wein</b>\x07", '_event_SHORT_DESCRIPTION' => 'Mit <i>Musik</i>', '_event_EVENTTYPE' => 'Gruppen / Kreise, Feste & Feiern' ) ),
					$this->event_in( 4, '13', array( '_event_STATUS' => 'locked' ) ),
				)
			),
		);
		$layer->answers[ 'start=' . $this->day( -7 ) ]  = array( 200, $this->list_body( array( $this->event_in( -2, '9' ), $this->event_in( 0, '10', array( 'START_RFC' => $this->day( 0 ) . 'T00:00:00.000+01:00', 'END_RFC' => $this->day( 0 ) . 'T00:01:00.000+01:00' ) ) ) ) );
		$layer->answers[ 'start=' . $this->day( -30 ) ] = array( 200, $this->list_body( array( $this->event_in( -20, '8' ) ) ) );
		return $layer;
	}

	public function test_the_set_is_built_once_and_survives_an_outage(): void {
		$layer = $this->layer();
		$set   = Evangtermine_Feeds::events( $layer );
		$this->assertSame( array( '8', '9', '10' ), array_column( $set['past'], 'id' ), 'Also an event of today that is over.' );
		$this->assertSame( array( '11', '12' ), array_column( $set['coming'], 'id' ) );
		$this->assertCount( 1, $layer->rounds, 'All requests at the same time.' );
		$this->assertCount( 3, $layer->rounds[0] );
		foreach ( $layer->rounds[0] as $request ) {
			$this->assertStringContainsString( 'dest=extern', $request['url'] );
			$this->assertStringContainsString( 'itemsPerPage=300', $request['url'] );
		}
		$this->assertArrayNotHasKey( 'organiser', $set['coming'][0], 'Only what the feeds need.' );
		$this->assertSame( $set, Evangtermine_Feeds::events( $layer ) );
		$this->assertCount( 1, $layer->rounds, 'From the cache.' );

		// Expired, and the calendar does not answer: the old events, and only one more try.
		foreach ( array_keys( $this->transients ) as $key ) {
			if ( 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_PREFIX ) ) {
				unset( $this->transients[ $key ] );
			}
		}
		$down = $this->make_layer();
		$this->assertSame( $set, Evangtermine_Feeds::events( $down ) );
		$this->assertSame( $set, Evangtermine_Feeds::events( $down ) );
		$this->assertCount( 1, $down->rounds );

		// The calendar answers again with the same events: the text, and so the ETag, stays the same.
		$this->transients = array_filter(
			$this->transients,
			static function ( $entry, $key ) use ( $set ) {
				return 0 !== strpos( $key, Evangtermine_Datacache::TRANSIENT_PREFIX ) || ( isset( $entry['data']['coming'] ) && $entry['data'] === $set );
			},
			ARRAY_FILTER_USE_BOTH
		);
		foreach ( $this->transients as $key => $entry ) {
			if ( isset( $entry['data']['time'] ) ) {
				$this->transients[ $key ]['data']['time'] = 1000;
			}
		}
		$again = $this->layer();
		$this->assertSame( array( 'time' => 1000 ), array_diff_key( Evangtermine_Feeds::events( $again ), array_flip( array( 'past', 'coming' ) ) ) );
		$this->assertCount( 1, $again->rounds );
	}

	public function test_internal_events_have_their_own_set(): void {
		$internal = array( '_event_DESTINATION' => 'intern' );
		$layer    = $this->layer();
		$layer->answers[ 'start=' . $this->day( 0 ) ]  = array( 200, $this->list_body( array( $this->event_in( 3, '11' ), $this->event_in( 4, '21', $internal ) ) ) );
		$layer->answers[ 'start=' . $this->day( -7 ) ] = array( 200, $this->list_body( array( $this->event_in( -2, '9' ), $this->event_in( -3, '20', $internal ) ) ) );

		$set = Evangtermine_Feeds::events( $layer, true );
		$this->assertSame( array( '20' ), array_column( $set['past'], 'id' ) );
		$this->assertSame( array( '21' ), array_column( $set['coming'], 'id' ) );
		$this->assertCount( 3, $layer->rounds[0] );
		foreach ( $layer->rounds[0] as $request ) {
			$this->assertStringContainsString( 'dest=intern', $request['url'] );
		}

		// The public set is another one and is read although the internal one was just read.
		$public = Evangtermine_Feeds::events( $layer );
		$this->assertSame( array( '8', '9' ), array_column( $public['past'], 'id' ) );
		$this->assertSame( array( '11' ), array_column( $public['coming'], 'id' ) );
		$this->assertSame( $set, Evangtermine_Feeds::events( $layer, true ) );
		$this->assertCount( 2, $layer->rounds );

		$this->assertStringContainsString( "X-WR-CALNAME:Internal events – Kirche & Co\r\n", Evangtermine_Feeds::ical( $set, true ) );
	}

	public function test_address_of_the_internal_calendar_has_the_name_of_the_website(): void {
		$this->assertSame( 'https://example.test/termine/ical/interne-termine-kirche-co.ics', Evangtermine_Feeds::url( Evangtermine_Feeds::INTERNAL ) );
		Functions\when( 'get_bloginfo' )->justReturn( 'Церковь' );
		Functions\when( 'sanitize_title' )->justReturn( '%d1%86' );
		$this->assertSame( 'https://example.test/termine/ical/interne-termine.ics', Evangtermine_Feeds::url( Evangtermine_Feeds::INTERNAL ), 'A name without an ASCII form.' );
		$this->assertSame( 'https://example.test/termine/ical/', Evangtermine_Feeds::url( Evangtermine_Feeds::ICAL ) );
	}

	public function test_full_pages_of_the_past_are_followed_by_the_next(): void {
		$layer = $this->layer();
		$week  = 'start=' . $this->day( -7 );
		$first = array();
		for ( $id = 1000; $id < 1300; $id++ ) {
			$first[] = $this->event_in( -6, (string) $id );
		}
		$layer->answers[ $week ]                 = array( 200, $this->list_body( $first ) );
		$layer->answers[ $this->second_page() ] = array( 200, $this->list_body( array( $this->event_in( -1, '2001' ), $this->event_in( -1, '2000' ) ) ) );
		$set = Evangtermine_Feeds::events( $layer );
		$ids = array_column( $set['past'], 'id' );
		$this->assertCount( 300, $ids );
		$this->assertSame( array( '1299', '2000', '2001' ), array_slice( $ids, -3 ), 'The latest events, equal starts by ID.' );
		$this->assertCount( 2, $layer->rounds );
		$this->assertCount( 1, $layer->rounds[1], 'Only the full list goes on.' );
	}

	public function test_a_failed_further_page_is_a_failure(): void {
		$layer = $this->layer();
		$layer->answers[ 'start=' . $this->day( -7 ) ]     = array( 200, $this->list_body( array_fill( 0, 300, $this->event_in( -6, '1000' ) ) ) );
		$layer->answers[ $this->second_page() ] = array( 500, '' );
		$this->assertNull( Evangtermine_Feeds::events( $layer ) );
	}

	public function test_a_full_page_of_coming_events_is_enough(): void {
		$layer = $this->layer();
		$layer->answers[ 'start=' . $this->day( 0 ) ] = array( 200, $this->list_body( array_fill( 0, 300, $this->event_in( 3, '11' ) ) ) );
		$this->assertNotNull( Evangtermine_Feeds::events( $layer ) );
		$this->assertCount( 1, $layer->rounds );
	}

	/**
	 * Part of the address of the second page of the last week; longer than the text for the first page, so that it wins.
	 */
	private function second_page(): string {
		return 'pageID=2&past=2&start=' . $this->day( -7 );
	}

	public function test_calendar_without_end_time_and_with_start_only(): void {
		$layer = $this->layer();
		$date  = $this->day( 5 );
		$layer->answers[ 'start=' . $this->day( 0 ) ] = array(
			200,
			$this->list_body(
				array(
					$this->event_in( 4, '21', array( 'END_UHRZEIT' => '', 'END_RFC' => $this->day( 4 ) . 'T20:30:00.000+01:00' ) ),
					$this->event_in( 5, '22', array( 'START_RFC' => '', 'END_RFC' => '' ) ),
				)
			),
		);
		$set = Evangtermine_Feeds::events( $layer );
		$this->assertSame( array( '21', '22' ), array_column( $set['coming'], 'id' ) );
		$ics = Evangtermine_Ical::build_all( array( array( $set['coming'][0], '' ), array( $set['coming'][1], '' ) ), 'X', 1 );
		$this->assertStringNotContainsString( 'DTEND', $ics );
		$start = ( new DateTimeImmutable( $date . ' 19:30:00', new DateTimeZone( 'Europe/Berlin' ) ) )->setTimezone( new DateTimeZone( 'UTC' ) );
		$this->assertStringContainsString( 'DTSTART:' . $start->format( 'Ymd\THis\Z' ), $ics );
	}

	public function test_without_an_answer_there_is_no_set(): void {
		$down = $this->make_layer();
		$this->assertNull( Evangtermine_Feeds::events( $down ) );
		$this->assertNull( Evangtermine_Feeds::events( $down ) );
		$this->assertCount( 1, $down->rounds, 'Not every reader tries again.' );
	}

	public function test_rss_is_valid_and_escaped(): void {
		$set = Evangtermine_Feeds::events( $this->layer() );
		// An event that ended since the set was built.
		array_unshift( $set['coming'], $set['past'][0] );
		$xml  = Evangtermine_Feeds::rss( $set );
		$feed = simplexml_load_string( $xml );
		$this->assertNotFalse( $feed );
		$this->assertSame( 'Events – Kirche & Co', (string) $feed->channel->title );
		$this->assertCount( 2, $feed->channel->item );
		$item = $feed->channel->item[0];
		$this->assertStringStartsWith( 'Brot & <b>Wein</b> – Montag, ', (string) $item->title );
		$this->assertStringContainsString( substr( $this->day( 3 ), 0, 4 ), (string) $item->title );
		$this->assertSame( '44c0f164-3f80-5928-b5ac-27ffb0dd5de6', (string) $item->guid );
		$this->assertSame( 'false', (string) $item->guid['isPermaLink'] );
		$this->assertSame( 'Thu, 16 Jul 2026 15:49:00 +0200', (string) $item->pubDate ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Name in RSS.
		$this->assertStringContainsString( '<p>Mit &lt;i&gt;Musik&lt;/i&gt;</p>', (string) $item->description );
		$this->assertStringContainsString( '<p>Gemeindehaus</p>', (string) $item->description );
		$this->assertStringStartsWith( 'https://example.test/termine/' . $this->day( 3 ), (string) $item->link );
	}

	public function test_rss_has_the_event_types_as_categories(): void {
		$set  = Evangtermine_Feeds::events( $this->layer() );
		$feed = simplexml_load_string( Evangtermine_Feeds::rss( $set ) );
		$this->assertSame( array( 'Gruppen / Kreise', 'Feste & Feiern' ), array_map( 'strval', $feed->xpath( '//item[1]/category' ) ) );
		$this->assertSame( array(), $feed->xpath( '//item[2]/category' ), '"keine Angabe" is no category.' );

		// A set that an earlier version has stored.
		unset( $set['coming'][0]['type'], $set['coming'][0]['image'] );
		$feed = simplexml_load_string( Evangtermine_Feeds::rss( $set ) );
		$this->assertCount( 2, $feed->channel->item );
		$this->assertSame( array(), $feed->xpath( '//category' ) );
	}

	public function test_rss_has_the_stored_image_of_the_event(): void {
		$dir = sys_get_temp_dir() . '/et-feed-test-' . uniqid();
		mkdir( $dir . '/evangtermine', 0777, true );
		Functions\when( 'wp_upload_dir' )->justReturn( array( 'basedir' => $dir, 'baseurl' => 'https://example.test/uploads', 'error' => false ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		$remote = 'https://www.evangelische-termine.de/Upload/a.png';
		$file   = $dir . '/evangtermine/' . sha1( $remote ) . '.png';
		file_put_contents( $file, 'image' );
		Evangtermine_Imageproxy::resetRequestState();
		$layer = $this->make_layer();
		$image = array( '_event_IMAGE' => $remote, '_event_IMAGE_COPYRIGHTS' => 'A & B', '_event_IMAGE_LICENSE' => 'CC0' ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		$layer->answers[ 'start=' . $this->day( 0 ) ]   = array( 200, $this->list_body( array( $this->event_in( 3, '11', $image ), $this->event_in( 4, '12', array( '_event_IMAGE' => 'https://evil.example/b.png' ) + $image ) ) ) );
		$layer->answers[ 'start=' . $this->day( -7 ) ]  = array( 200, '[]' );
		$layer->answers[ 'start=' . $this->day( -30 ) ] = array( 200, '[]' );
		$feed = simplexml_load_string( Evangtermine_Feeds::rss( Evangtermine_Feeds::events( $layer ) ) );
		$this->remove_images( $dir );

		$item = $feed->channel->item[0];
		$this->assertSame( 'https://example.test/uploads/evangtermine/' . basename( $file ), (string) $item->enclosure['url'] );
		$this->assertSame( '5', (string) $item->enclosure['length'] );
		$this->assertSame( 'image/png', (string) $item->enclosure['type'] );
		$this->assertStringEndsWith( '<p>Image: © A &amp; B · CC0</p>', (string) $item->description );
		$this->assertCount( 0, $feed->channel->item[1]->enclosure, 'Never a link to another host.' );
		$this->assertStringNotContainsString( 'Image:', (string) $feed->channel->item[1]->description );
	}

	public function test_images_follow_with_the_next_requests_also_after_broken_ones(): void {
		$dir = sys_get_temp_dir() . '/et-feed-test-' . uniqid();
		mkdir( $dir . '/evangtermine', 0777, true );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'wp_upload_dir' )->justReturn( array( 'basedir' => $dir, 'baseurl' => 'https://example.test/uploads', 'error' => false ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		$failures = array();
		Functions\when( 'get_transient' )->alias(
			function ( $name ) use ( &$failures ) {
				return isset( $failures[ $name ] ) ? 1 : false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			function ( $name, $value, $ttl ) use ( &$failures ) {
				$failures[ $name ] = $ttl;
				return true;
			}
		);
		Functions\when( 'wp_remote_get' )->returnArg();
		Functions\when( 'is_wp_error' )->justReturn( false );
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			function ( $url ) {
				return false === strpos( $url, 'broken' ) ? 200 : 404;
			}
		);
		Functions\when( 'wp_remote_retrieve_body' )->justReturn( base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Test image.
		$set = array( 'time' => time(), 'past' => array(), 'coming' => array() ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		foreach ( array( 'broken-1', 'broken-2', 'a', 'b', 'c' ) as $index => $name ) {
			$base  = 'https://www.evangelische-termine.de/Upload/' . $name;
			$event = Evangtermine_Eventmodel::normalise( $this->event_in( 3 + $index, (string) ( 20 + $index ), array( '_event_IMAGE' => $base . '.png', '_event_IMAGE_BIG' => $base . '-big.png', '_event_IMAGE_QUAD' => $base . '-quad.png', '_event_IMAGE_COPYRIGHTS' => 'Foto' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
			$set['coming'][] = $event;
		}
		$counts = array();
		for ( $request = 0; $request < 3; $request++ ) {
			// An hour later: the short pauses are over.
			$failures = array_filter(
				$failures,
				static function ( $ttl ) {
					return $ttl > 3600;
				}
			);
			Evangtermine_Imageproxy::resetRequestState();
			$feed     = simplexml_load_string( Evangtermine_Feeds::rss( $set ) );
			$counts[] = count( $feed->xpath( '//enclosure' ) );
			$this->assertSame( end( $counts ), substr_count( $feed->asXML(), 'Image: © Foto' ), 'The credit only with the image.' );
		}
		$this->remove_images( $dir );
		$this->assertSame( array( 0, 2, 3 ), $counts );
	}

	private function remove_images( string $dir ): void {
		foreach ( array_diff( scandir( $dir . '/evangtermine' ), array( '.', '..' ) ) as $name ) {
			unlink( $dir . '/evangtermine/' . $name );
		}
		rmdir( $dir . '/evangtermine' );
		rmdir( $dir );
	}

	public function test_calendar_has_past_events_and_the_uid_of_the_single_file(): void {
		$set = Evangtermine_Feeds::events( $this->layer() );
		$ics = Evangtermine_Feeds::ical( $set );
		$this->assertSame( 1, substr_count( $ics, 'BEGIN:VCALENDAR' ) );
		$this->assertSame( 5, substr_count( $ics, 'BEGIN:VEVENT' ) );
		$this->assertStringContainsString( "X-WR-CALNAME:Events – Kirche & Co\r\n", $ics );
		$this->assertStringNotContainsString( 'VTIMEZONE', $ics );
		preg_match( '/BEGIN:VEVENT.*?END:VEVENT/s', Evangtermine_Ical::build( $set['coming'][0], Evangtermine_Eventpage::url_for( $set['coming'][0] ), $set['time'] ), $single );
		$this->assertStringContainsString( $single[0], $ics );

		$each = array_merge( $set['coming'][0], array( 'mode' => 'jeweils', 'end_rfc' => $this->day( 6 ) . 'T21:30:00.000+01:00' ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short.
		$this->assertSame( 1, substr_count( Evangtermine_Ical::build_all( array( array( $each, '' ), array( $each, '' ) ), 'X', 1 ), 'BEGIN:VTIMEZONE' ) );
		$this->assertStringContainsString( "END:VCALENDAR\r\n", Evangtermine_Ical::build_all( array(), 'X', 1 ), 'A calendar without events stays valid.' );
	}
}
