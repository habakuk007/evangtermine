<?php
/**
 * Tests for the sitemap of the event pages (issue #115).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_basepage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_seo.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_sitemapseo.php';

if ( ! class_exists( 'WP_Post' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- Stand-in for the WordPress class.
	class WP_Post {
		public $ID;
		public $post_type    = 'page';
		public $post_status  = 'publish';
		public $post_parent  = 0;
		public $post_content = '';
	}
}

class SitemapTest extends Et_Data_Test_Case {

	/**
	 * Time of the planned cron job, 0 without one.
	 *
	 * @var int
	 */
	private $scheduled = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->scheduled = 0;
		$this->options   = array(
			'evangtermine_mode'           => 'json',
			'vid'                         => '952',
			'permalink_structure'         => '/%postname%/',
			Evangtermine_Basepage::OPTION_PAGE => 7,
		);
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				return 'evangtermine_event_pages_enabled' === $hook ? true : $value;
			}
		);
		Functions\when( 'absint' )->alias(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		Functions\when( 'get_post' )->justReturn( new WP_Post() );
		Functions\when( 'sanitize_title' )->alias(
			function ( $title ) {
				return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $title ) ), '-' );
			}
		);
		Functions\when( 'trailingslashit' )->alias(
			function ( $value ) {
				return rtrim( $value, '/' ) . '/';
			}
		);
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'wp_next_scheduled' )->alias(
			function () {
				return $this->scheduled > 0 ? $this->scheduled : false;
			}
		);
		Functions\when( 'wp_schedule_single_event' )->alias(
			function ( $time ) {
				$this->scheduled = $time;
				return true;
			}
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ) {
				unset( $this->options[ $name ] );
			}
		);
		Functions\when( 'wp_clear_scheduled_hook' )->alias(
			function () {
				$this->scheduled = 0;
			}
		);
		Evangtermine_Sitemap::reset();
	}

	/**
	 * Whether the job runs with the next cron call.
	 */
	private function job_is_due(): bool {
		return $this->scheduled > 0 && $this->scheduled <= time();
	}

	/**
	 * An event so many days from today.
	 */
	private function event_in( int $days, string $id, array $more = array() ): array {
		$date = ( new DateTimeImmutable( 'today', new DateTimeZone( 'Europe/Berlin' ) ) )->modify( $days . ' days' )->format( 'Y-m-d' );
		return $this->raw_event(
			array_merge(
				array(
					'ID'        => $id,
					'START'     => $date . ' 19:30:00',
					'START_RFC' => $date . 'T19:30:00.000+01:00',
					'END_RFC'   => $date . 'T21:30:00.000+01:00',
				),
				$more
			)
		);
	}

	/**
	 * Layer that answers the request of the horizon, the one for later highlights and the one for the past dates of the series.
	 */
	private function layer( array $near, array $far = array(), array $past = array() ): Et_Test_Datalayer {
		$layer = $this->make_layer();
		$start = function ( $days ) {
			return 'start=' . ( new DateTimeImmutable( 'today', new DateTimeZone( 'Europe/Berlin' ) ) )->modify( $days . ' days' )->format( 'Y-m-d' );
		};
		$layer->answers[ $start( '+0' ) ]   = array( 200, $this->list_body( $near ) );
		$layer->answers[ $start( '+366' ) ] = array( 200, $this->list_body( $far ) );
		$layer->answers['past=2']           = array( 200, $this->list_body( $past ) );
		return $layer;
	}

	public function test_the_set_has_upcoming_events_and_later_highlights_in_order(): void {
		$layer = $this->layer(
			array(
				$this->event_in( 20, '12' ),
				$this->event_in( 5, '11' ),
				$this->event_in( -2, '10' ),
				$this->event_in( 6, '13', array( '_event_STATUS' => 'locked' ) ),
			),
			array(
				$this->event_in( 400, '21' ),
				$this->event_in( 410, '22', array( '_event_HIGHLIGHT' => 'rhigh' ) ),
				$this->event_in( 420, '23', array( '_event_HIGHLIGHT' => 'high' ) ),
			)
		);
		$this->assertTrue( Evangtermine_Sitemap::build( $layer ) );
		$urls = Evangtermine_Sitemap::urls();
		$ids  = array_map(
			function ( $url ) {
				return preg_match( '#-(\d+)/$#', $url['loc'], $m ) ? $m[1] : '';
			},
			$urls
		);
		$this->assertSame( array( '11', '12', '22', '23' ), $ids );
		$this->assertStringStartsWith( 'https://example.test/termine/', $urls[0]['loc'] );
		$this->assertSame( '2026-07-16T13:49:00+00:00', gmdate( DATE_W3C, $urls[0]['time'] ), 'The calendar writes German time.' );

		foreach ( $layer->rounds as $round ) {
			$url = $round['list0']['url'];
			foreach ( array( 'vid=952', 'own=all', 'dest=extern', 'highlight=all', 'end=' ) as $part ) {
				$this->assertStringContainsString( $part, $url );
			}
		}
		$this->assertSame( 3, $layer->count_requests() );
		$this->assertSame( 1, $layer->count_requests( 'past=2' ), 'Only for the series.' );
	}

	public function test_internal_events_only_if_search_engines_may_index_them(): void {
		$this->assertTrue( Evangtermine_Sitemap::build( $this->layer( array( $this->event_in( 5, '11' ) ) ) ) );
		$this->assertCount( 1, Evangtermine_Sitemap::urls() );

		$this->options[ Evangtermine_Seo::INTERNAL_OPTION ] = 'index';
		Evangtermine_Sitemap::reset();
		$this->assertCount( 0, Evangtermine_Sitemap::urls(), 'The set was built for the other setting.' );
		$layer = $this->layer( array( $this->event_in( 5, '11' ) ) );
		$this->assertTrue( Evangtermine_Sitemap::build( $layer ) );
		foreach ( $layer->rounds as $round ) {
			$this->assertStringContainsString( 'dest=all', $round['list0']['url'] );
		}
	}

	public function test_an_internal_event_is_skipped_even_if_the_calendar_sends_it(): void {
		$internal = array( $this->event_in( 5, '11' ), $this->event_in( 6, '12', array( '_event_DESTINATION' => 'intern' ) ) );
		$this->assertTrue( Evangtermine_Sitemap::build( $this->layer( $internal ) ) );
		$this->assertCount( 1, Evangtermine_Sitemap::urls() );
		$this->options[ Evangtermine_Seo::INTERNAL_OPTION ] = 'index';
		$this->assertTrue( Evangtermine_Sitemap::build( $this->layer( $internal ) ) );
		$this->assertCount( 2, Evangtermine_Sitemap::urls() );
	}

	/**
	 * Rank Math serves its stored file without asking for the events: it must go with the setting, not with the next job.
	 */
	public function test_the_setting_clears_the_sitemaps_of_seo_plugins_at_once(): void {
		if ( ! class_exists( 'WPSEO_Sitemaps_Cache', false ) ) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- Stand-in for the class of Yoast SEO.
			eval( 'class WPSEO_Sitemaps_Cache { public static $cleared = 0; public static function clear( $types ) { self::$cleared++; } }' );
		}
		$before = WPSEO_Sitemaps_Cache::$cleared;
		Evangtermine_Sitemap::change_internal();
		$this->assertSame( $before + 1, WPSEO_Sitemaps_Cache::$cleared );
	}

	public function test_a_failed_request_keeps_the_old_set(): void {
		$this->assertTrue( Evangtermine_Sitemap::build( $this->layer( array( $this->event_in( 5, '11' ) ) ) ) );
		$this->assertEqualsWithDelta( time() + Evangtermine_Sitemap::REFRESH, $this->scheduled, 5, 'Every job plans the next one.' );
		$this->assertFalse( Evangtermine_Sitemap::build( $this->make_layer() ) );
		$this->assertEqualsWithDelta( time() + Evangtermine_Sitemap::RETRY, $this->scheduled, 5 );
		$this->assertCount( 1, Evangtermine_Sitemap::urls() );
	}

	public function test_a_sitemap_request_only_plans_the_job(): void {
		$this->assertSame( array(), Evangtermine_Sitemap::urls() );
		$this->assertTrue( $this->job_is_due() );

		Evangtermine_Sitemap::build( $this->layer( array( $this->event_in( 5, '11' ) ) ) );
		Evangtermine_Sitemap::urls();
		$this->assertFalse( $this->job_is_due(), 'The set is fresh.' );

		$this->options[ Evangtermine_Sitemap::STATE_OPTION ]['next'] = time() - 1;
		$this->assertCount( 1, Evangtermine_Sitemap::urls(), 'The old set is served.' );
		$this->assertTrue( $this->job_is_due() );
	}

	public function test_another_scope_makes_the_set_invalid(): void {
		Evangtermine_Sitemap::build( $this->layer( array( $this->event_in( 5, '11' ) ) ) );
		$this->options['vid'] = '777';
		Evangtermine_Sitemap::reset();
		$this->assertSame( array(), Evangtermine_Sitemap::urls() );
		$this->assertTrue( $this->job_is_due() );
	}

	public function test_clear_cache_keeps_the_set_until_the_next_job(): void {
		Evangtermine_Sitemap::build( $this->layer( array( $this->event_in( 5, '11' ) ) ) );
		$this->transients = array();
		Evangtermine_Sitemap::expire();
		Evangtermine_Sitemap::reset();
		$this->assertCount( 1, Evangtermine_Sitemap::urls() );
		$this->assertTrue( $this->job_is_due() );
	}

	public function test_an_event_without_title_is_left_out(): void {
		Evangtermine_Sitemap::build( $this->layer( array( $this->event_in( 5, '11' ), $this->event_in( 5, '12', array( '_event_TITLE' => '' ) ) ) ) );
		$this->assertCount( 1, Evangtermine_Sitemap::urls() );
	}

	public function test_an_unusable_entry_does_not_end_the_paging(): void {
		$first = array( $this->event_in( 5, '' ) );
		for ( $i = 1; $i < Evangtermine_Sitemap::PAGE_SIZE; $i++ ) {
			$first[] = $this->event_in( 5, (string) $i );
		}
		$layer = $this->make_layer();
		// The answers are matched in this order.
		$layer->answers['pageID=2'] = array( 200, $this->list_body( array( $this->event_in( 6, '5000' ) ) ) );
		$layer->answers['/json?']   = array( 200, $this->list_body( $first ) );
		Evangtermine_Sitemap::build( $layer );
		$this->assertNotSame( '', Evangtermine_Sitemap::known_event_date( '5000' ) );
	}

	public function test_end_of_a_jeweils_event_is_the_end_of_its_last_night(): void {
		$event = array( 'start_date' => '2026-12-14', 'mode' => 'jeweils', 'start_rfc' => '2026-12-14T22:00:00.000+01:00', 'end_rfc' => '2026-12-16T01:00:00.000+01:00', 'end_time' => '01.00' );
		$this->assertSame( strtotime( '2026-12-17T01:00:00+01:00' ), Evangtermine_Sitemap::end_time( $event ) );
		$this->assertSame( strtotime( '2026-12-16T01:00:00+01:00' ), Evangtermine_Sitemap::end_time( array( 'mode' => 'vonbis' ) + $event ) );
		$midnight = array( 'start_rfc' => '2026-12-14T20:00:00+01:00', 'end_rfc' => '2026-12-16T24:00:00+01:00', 'end_time' => '24.00' ) + $event;
		$this->assertSame( strtotime( '2026-12-17T00:00:00+01:00' ), Evangtermine_Sitemap::end_time( $midnight ) );
		$day = array( 'start_rfc' => '2026-12-14T19:00:00.000+01:00', 'end_rfc' => '2026-12-16T20:30:00.000+01:00', 'end_time' => '20.30' ) + $event;
		$this->assertSame( strtotime( '2026-12-16T20:30:00+01:00' ), Evangtermine_Sitemap::end_time( $day ) );
	}

	public function test_events_of_the_set_are_known(): void {
		Evangtermine_Sitemap::build( $this->layer( array( $this->event_in( 5, '11' ) ) ) );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2}$/', Evangtermine_Sitemap::known_event_date( '11' ) );
		$this->assertSame( '', Evangtermine_Sitemap::known_event_date( '12' ) );
	}

	public function test_series_with_an_upcoming_date_have_a_set_of_their_own(): void {
		$detached = array( '_event_ID' => '200', '_event_TITLE' => 'entfällt: Stammtisch', '_event_MODIFIED' => '01.12.2026 10:00' );
		$over     = array( '_event_ID' => '300', '_event_TITLE' => 'Kurs' );
		$internal = array( '_event_ID' => '400', '_event_TITLE' => 'Dienstbesprechung', '_event_DESTINATION' => 'intern' );
		$single   = array( '_event_ID' => '500', '_event_TITLE' => 'Konzert' );
		$near     = array( $this->event_in( 5, '11' ), $this->event_in( 12, '12' ), $this->event_in( 19, '13', $detached ), $this->event_in( 6, '41', $internal ), $this->event_in( 7, '42', $internal ), $this->event_in( 8, '51', $single ) );
		// One coming and one past date are a series too, two past ones are none for the sitemap.
		$mixed = array( '_event_ID' => '600', '_event_TITLE' => 'Chorprobe' );
		$layer = $this->layer( array_merge( $near, array( $this->event_in( 9, '61', $mixed ) ) ), array(), array( $this->event_in( -5, '31', $over ), $this->event_in( -12, '32', $over ), $this->event_in( -5, '62', $mixed ) ) );

		$this->assertTrue( Evangtermine_Sitemap::build( $layer ) );
		$urls = Evangtermine_Sitemap::series_urls();
		$this->assertSame( array( 'https://example.test/termine/reihe/stammtisch-3123-2567671/', 'https://example.test/termine/reihe/chorprobe-3123-600/' ), array_column( $urls, 'loc' ) );
		$this->assertSame( '2026-12-01T09:00:00+00:00', gmdate( DATE_W3C, $urls[0]['time'] ), 'The last change of all dates.' );
		$this->assertTrue( Evangtermine_Sitemap::is_known_series( '3123', '600' ) );
		$this->assertFalse( Evangtermine_Sitemap::is_known_series( '3123', '200' ) );
		$this->assertCount( 5, Evangtermine_Sitemap::urls() );

		$this->options[ Evangtermine_Series::OPTION ] = '0';
		Evangtermine_Sitemap::reset();
		$this->assertSame( array(), Evangtermine_Sitemap::series_urls() );
		$layer = $this->layer( $near );
		$this->assertTrue( Evangtermine_Sitemap::build( $layer ) );
		$this->assertSame( 2, $layer->count_requests(), 'Without the series nobody needs the past dates.' );
	}

	public function test_without_the_past_dates_the_events_are_stored_and_the_old_series_stay(): void {
		Evangtermine_Sitemap::build( $this->layer( array( $this->event_in( 5, '11' ), $this->event_in( 12, '12' ) ) ) );
		$layer                    = $this->layer( array( $this->event_in( 5, '21', array( '_event_ID' => '9' ) ) ) );
		$layer->answers['past=2'] = 'timeout';
		$this->assertFalse( Evangtermine_Sitemap::build( $layer ) );
		$this->assertCount( 1, Evangtermine_Sitemap::urls() );
		$this->assertCount( 1, Evangtermine_Sitemap::series_urls() );
		$this->assertEqualsWithDelta( time() + Evangtermine_Sitemap::RETRY, $this->scheduled, 5 );
	}

	public function test_files_of_the_seo_plugins(): void {
		$this->options[ Evangtermine_Series::OPTION ] = '0';
		$events = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$events[] = $this->event_in( $i, (string) $i );
		}
		Evangtermine_Sitemap::build( $this->layer( $events ) );
		$provider = new Evangtermine_Sitemapseo(
			function ( $file ) {
				return 'https://example.test/' . $file;
			}
		);
		$this->assertTrue( $provider->handles_type( 'evangtermine-events' ) );
		$this->assertFalse( $provider->handles_type( 'page' ) );
		$this->assertSame(
			array( 'https://example.test/evangtermine-events-sitemap.xml', 'https://example.test/evangtermine-events-sitemap2.xml', 'https://example.test/evangtermine-events-sitemap3.xml' ),
			array_column( $provider->get_index_links( 2 ), 'loc' )
		);
		$this->assertCount( 2, $provider->get_sitemap_links( 'evangtermine-events', 2, 1 ) );
		$this->assertCount( 1, $provider->get_sitemap_links( 'evangtermine-events', 2, 3 ) );
		$this->assertSame( array(), $provider->get_sitemap_links( 'evangtermine-events', 2, 4 ) );
	}

	public function test_the_base_page_is_left_out(): void {
		$this->assertSame( array( 3, 7 ), Evangtermine_Sitemap::exclude_core( array( 'post__not_in' => array( 3 ) ), 'page' )['post__not_in'] );
		$this->assertSame( array(), Evangtermine_Sitemap::exclude_core( array(), 'post' ) );
		$this->assertSame( array( 7 ), Evangtermine_Sitemap::exclude_yoast( array() ) );
		$url = array( 'loc' => 'x' );
		$this->assertFalse( Evangtermine_Sitemap::exclude_rank_math( $url, 'post', (object) array( 'ID' => '7' ) ) );
		$this->assertSame( $url, Evangtermine_Sitemap::exclude_rank_math( $url, 'post', (object) array( 'ID' => '8' ) ) );
		$this->assertSame( $url, Evangtermine_Sitemap::exclude_rank_math( $url, 'term', (object) array( 'ID' => '7' ) ) );
	}
}
