<?php
/**
 * Tests for the event series (issues #312 and #321): grouping, names, scope, address and page.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_basepage.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_kses.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_imageproxy.php';
require_once ET_BASE_PATH . '/application/models/class.evangtermine_eventfields.php';
require_once ET_BASE_PATH . '/application/views/class.evangtermine_eventdetail.php';
require_once ET_BASE_PATH . '/application/views/class.evangtermine_seriesview.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_jsonld.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_eventhead.php';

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

class SeriesTest extends Et_Data_Test_Case {

	/**
	 * Monday, 28 December 2026, noon.
	 *
	 * @var int
	 */
	private $now;

	protected function setUp(): void {
		parent::setUp();
		$this->now     = strtotime( '2026-12-28T12:00:00+01:00' );
		$this->options = array(
			'evangtermine_mode'                => 'json',
			'vid'                              => '3123',
			'permalink_structure'              => '/%postname%/',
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
		Functions\when( 'number_format_i18n' )->alias( 'strval' );
		Functions\when( 'date_i18n' )->alias(
			function ( $format, $time ) {
				return gmdate( $format, $time );
			}
		);
		Functions\stubEscapeFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		// The real wp_kses() of WordPress core, see EventdetailTest.
		if ( ! function_exists( 'wp_kses' ) ) {
			$dir  = getenv( 'WP_CORE_DIR' );
			$file = $dir ? rtrim( $dir, '/\\' ) . '/wp-includes/kses.php' : '';
			if ( '' === $file || ! is_readable( $file ) ) {
				$this->markTestSkipped( 'Set WP_CORE_DIR to a WordPress directory to run the template tests.' );
			}
			require_once $file;
		}
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Evangtermine_Sitemap::reset();
	}

	protected function tearDown(): void {
		unset( $_SERVER['REQUEST_URI'] );
		parent::tearDown();
	}

	/**
	 * A raw date.
	 */
	private function raw_date( string $id, string $day, array $more = array() ): array {
		return $this->raw_event(
			array_merge(
				array(
					'ID'        => $id,
					'_event_ID' => '77',
					'START'     => $day . ' 19:30:00',
					'END'       => '0000-00-00 21:30:00',
					'START_RFC' => $day . 'T19:30:00.000+01:00',
					'END_RFC'   => $day . 'T21:30:00.000+01:00',
				),
				$more
			)
		);
	}

	/**
	 * The stored fields of a date.
	 */
	private function date( string $id, string $day, array $more = array() ): array {
		return Evangtermine_Datalayer::date_fields( Evangtermine_Eventmodel::normalise( $this->raw_date( $id, $day, $more ) ) );
	}

	/**
	 * Layer with coming and past dates of the scope.
	 */
	private function layer( array $coming, array $past = array() ): Et_Test_Datalayer {
		$layer                    = $this->make_layer();
		$layer->answers['vid=']   = array( 200, $this->list_body( $coming ) );
		$layer->answers['past=2'] = array( 200, $this->list_body( $past ) );
		return $layer;
	}

	/**
	 * Series of these dates: lists of the date IDs.
	 */
	private function ids_of_groups( array $dates ): array {
		return array_map(
			static function ( $group ) {
				return array_column( $group, 'id' );
			},
			Evangtermine_Series::groups( $dates )
		);
	}

	public function test_detached_and_cancelled_dates_join_by_title_but_not_those_of_another_organizer(): void {
		$dates = array(
			$this->date( '1', '2027-01-11' ),
			$this->date( '2', '2027-02-08' ),
			$this->date( '3', '2027-01-18', array( '_event_ID' => '78', '_place_NAME' => 'Kirche' ) ),
			$this->date( '4', '2027-01-25', array( '_event_ID' => '79', '_event_TITLE' => 'ENTFÄLLT:  stammtisch' ) ),
			$this->date( '5', '2027-02-01', array( '_event_ID' => '80', '_event_TITLE' => 'Abgesagt: Stammtisch' ) ),
			$this->date( '6', '2027-01-12', array( '_event_ID' => '90', '_user_ID' => '555' ) ),
			$this->date( '7', '2027-01-13', array( '_event_ID' => '91', '_event_TITLE' => 'Stammtisch für alle' ) ),
			$this->date( '8', '2027-01-14', array( '_event_STATUS' => 'standby' ) ),
		);
		$this->assertSame( array( array( '1', '2', '3', '4', '5' ), array( '6' ), array( '7' ) ), $this->ids_of_groups( $dates ) );
	}

	public function test_internal_dates_are_a_group_of_their_own_unless_search_engines_may_index_them(): void {
		$dates = array(
			$this->date( '1', '2027-01-11' ),
			$this->date( '2', '2027-02-08' ),
			$this->date( '3', '2027-01-18', array( '_event_ID' => '78', '_event_DESTINATION' => 'intern' ) ),
		);
		$this->assertSame( array( array( '1', '2' ), array( '3' ) ), $this->ids_of_groups( $dates ) );
		$this->options[ Evangtermine_Seo::INTERNAL_OPTION ] = 'index';
		$this->assertSame( array( array( '1', '2', '3' ) ), $this->ids_of_groups( $dates ) );
	}

	public function test_a_series_needs_an_event_with_two_dates_and_has_the_number_with_the_most(): void {
		$single = array( $this->date( '1', '2027-01-11' ), $this->date( '2', '2027-01-18', array( '_event_ID' => '78' ) ) );
		$this->assertNull( Evangtermine_Series::from_group( $single, $this->now ), 'Entered one by one.' );

		$even = array_merge( $single, array( $this->date( '3', '2027-01-25' ), $this->date( '4', '2026-12-21', array( '_event_ID' => '78' ) ) ) );
		$this->assertSame( '77', Evangtermine_Series::from_group( $even, $this->now )['event_id'], 'The smaller number.' );

		$series = Evangtermine_Series::from_group( array_merge( $even, array( $this->date( '5', '2026-12-14', array( '_event_ID' => '78', '_event_TITLE' => 'stammtisch' ) ) ) ), $this->now );
		$this->assertSame( '78', $series['event_id'] );
		$this->assertSame( array( '1', '2', '3' ), array_column( $series['coming'], 'id' ) );
		$this->assertSame( array( '5', '4' ), array_column( $series['past'], 'id' ) );
		$this->assertSame( array( '77', '78' ), $series['event_ids'] );
		$this->assertSame( '2', Evangtermine_Series::main_date( $series )['id'] );
	}

	public function test_an_event_has_the_next_dates_of_its_series(): void {
		$coming = array();
		foreach ( array( '1' => '2027-01-11', '2' => '2027-02-08', '3' => '2027-01-25', '5' => '2027-02-22', '6' => '2027-03-08', '7' => '2027-03-22', '8' => '2027-04-12', '9' => '2027-01-12' ) as $id => $day ) { // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One date per entry.
			$coming[] = $this->raw_date( (string) $id, $day, 9 === $id ? array( '_event_ID' => '78', '_event_TITLE' => 'Konzert' ) : ( 8 === $id ? array( '_event_STATUS' => 'standby' ) : array() ) );
		}
		$layer = $this->layer( $coming, array( $this->raw_date( '4', '2026-12-14' ) ) );
		$event = Evangtermine_Eventmodel::normalise( $coming[0] );

		$none = array( 'dates' => array(), 'series' => null );
		$this->assertSame( $none, Evangtermine_Series::of_event( array( 'id' => '1' ), $layer, $this->now ) );
		$this->assertSame( $none, Evangtermine_Series::of_event( array_merge( $event, array( 'event_id' => '' ) ), $layer, $this->now ) );
		$this->assertCount( 0, $layer->rounds, 'No request without need.' );

		$found = Evangtermine_Series::of_event( $event, $layer, $this->now );
		// In order; not the event itself, no past, locked or other one.
		$this->assertSame( array( '3', '2', '5', '6', '7' ), array_column( $found['dates'], 'id' ) );
		$this->assertSame( '77', $found['series']['event_id'] );
		$this->assertSame( $none, Evangtermine_Series::of_event( array_merge( $event, array( 'event_id' => '99', 'title' => 'Basar' ) ), $layer, $this->now ) );
		$this->assertCount( 1, $layer->rounds, 'One round for all events of the organizer.' );
		$this->assertSame( 2, $layer->count_requests() );
		$this->assertSame( 0, $layer->count_requests( 'q=' ) );
	}

	public function test_a_single_event_has_no_series_even_if_another_one_has_its_title(): void {
		$layer = $this->layer( array( $this->raw_date( '1', '2027-01-11' ), $this->raw_date( '2', '2027-01-18', array( '_event_ID' => '78' ) ) ) );
		$found = Evangtermine_Series::of_event( Evangtermine_Eventmodel::normalise( $this->raw_date( '1', '2027-01-11' ) ), $layer, $this->now );
		$this->assertSame( array( 'dates' => array(), 'series' => null ), $found );
	}

	public function test_without_pages_an_event_keeps_its_further_dates_with_one_request(): void {
		$this->options[ Evangtermine_Series::OPTION ] = '0';
		$layer = $this->layer( array( $this->raw_date( '1', '2027-01-11' ), $this->raw_date( '2', '2027-01-18' ) ) );
		$found = Evangtermine_Series::of_event( Evangtermine_Eventmodel::normalise( $this->raw_date( '1', '2027-01-11' ) ), $layer, $this->now );
		$this->assertSame( array( '2' ), array_column( $found['dates'], 'id' ) );
		$this->assertNull( $found['series'] );
		$this->assertSame( 1, $layer->count_requests() );
	}

	public function test_an_event_keeps_the_known_dates_during_an_outage_without_waiting_again(): void {
		$event = Evangtermine_Eventmodel::normalise( $this->raw_date( '1', '2027-01-11' ) );
		$layer = $this->layer( array( $this->raw_date( '2', '2027-01-25' ) ) );
		$this->assertCount( 1, Evangtermine_Series::of_event( $event, $layer, $this->now )['dates'] );
		$this->expire_fresh();
		$layer->answers = array( 'vid=3123' => 'timeout' );
		$this->assertCount( 1, Evangtermine_Series::of_event( $event, $layer, $this->now )['dates'] );
		$this->assertCount( 2, $layer->rounds );
		$this->assertCount( 1, Evangtermine_Series::of_event( $event, $layer, $this->now )['dates'] );
		$this->assertCount( 2, $layer->rounds, 'The next page view does not wait again.' );
	}

	public function test_both_parts_are_left_out_if_the_calendar_does_not_answer(): void {
		$event = Evangtermine_Eventmodel::normalise( $this->raw_date( '1', '2027-01-11' ) );
		$layer = $this->make_layer();

		$layer->answers['vid=3123'] = 'timeout';
		$this->assertSame( array( 'dates' => array(), 'series' => null ), Evangtermine_Series::of_event( $event, $layer, $this->now ) );
		Evangtermine_Series::of_event( $event, $layer, $this->now );
		$this->assertCount( 1, $layer->rounds, 'The next page view does not wait again.' );
	}

	public function test_an_address_is_found_by_every_number_of_the_series(): void {
		$layer = $this->layer(
			array( $this->raw_date( '1', '2027-01-11' ), $this->raw_date( '3', '2027-01-18', array( '_event_ID' => '78', '_event_TITLE' => 'entfällt: Stammtisch' ) ), $this->raw_date( '9', '2027-01-12', array( '_event_ID' => '90', '_event_TITLE' => 'Konzert' ) ) ),
			array( $this->raw_date( '4', '2026-12-14' ) )
		);
		foreach ( array( '77', '78' ) as $id ) {
			$found = Evangtermine_Series::find( '3123', $id, $layer, $this->now );
			$this->assertSame( 200, $found['status'] );
			$this->assertSame( '77', $found['series']['event_id'] );
			$this->assertSame( 'Stammtisch', $found['series']['title'] );
		}
		$found = Evangtermine_Series::find( '3123', '90', $layer, $this->now );
		$this->assertSame( array( 301, '9' ), array( $found['status'], $found['date']['id'] ), 'Only one date is left.' );
		$this->assertSame( 404, Evangtermine_Series::find( '3123', '91', $layer, $this->now )['status'] );
		$this->assertSame( 2, $layer->count_requests(), 'One list for the coming and one for the past dates.' );
	}

	/**
	 * The organizer in the address is request data.
	 */
	public function test_the_address_never_widens_the_scope(): void {
		$layer = $this->layer( array( $this->raw_date( '1', '2027-01-11' ), $this->raw_date( '2', '2027-01-18' ) ) );
		$found = Evangtermine_Series::find( '999', '77', $layer, $this->now );
		$this->assertSame( array( 200, '3123' ), array( $found['status'], $found['series']['owner'] ), 'The caller redirects.' );
		$this->assertSame( 0, $layer->count_requests( '999' ) );

		$this->options['vid']                      = 'all';
		$this->options[ Evangtermine_Scope::OPTION ] = array( array( 'region' => '407' ) );
		$layer                                     = $this->layer( array() );
		Evangtermine_Series::find( '999', '77', $layer, $this->now );
		$this->assertSame( 2, $layer->count_requests() );
		$this->assertSame( 2, $layer->count_requests( 'vid=999' ) );
		$this->assertSame( 2, $layer->count_requests( 'region=407' ) );
		foreach ( array( '0', '-1', '1,2', 'all', '12345678901234', "5\n", '' ) as $owner ) {
			$count = count( $layer->rounds );
			$this->assertSame( 404, Evangtermine_Series::find( $owner, '77', $layer, $this->now )['status'] );
			$this->assertCount( $count, $layer->rounds );
		}
	}

	public function test_an_address_is_not_decided_with_a_part_of_the_dates(): void {
		$layer                    = $this->layer( array( $this->raw_date( '1', '2027-01-11' ) ) );
		$layer->answers['past=2'] = 'timeout';
		$this->assertSame( 503, Evangtermine_Series::find( '3123', '77', $layer, $this->now )['status'] );
	}

	public function test_long_lists_are_read_page_by_page(): void {
		$first = array();
		for ( $i = 1; $i <= Evangtermine_Datalayer::DATES_PER_PAGE; $i++ ) {
			$first[] = $this->raw_date( (string) $i, '2027-01-11', array( '_event_ID' => (string) ( 1000 + $i ), '_event_TITLE' => 'Termin ' . $i ) );
		}
		$layer = $this->layer( $first );
		$layer->answers['pageID=2'] = array( 200, $this->list_body( array( $this->raw_date( '901', '2027-03-11' ), $this->raw_date( '902', '2027-03-18' ) ) ) );
		$layer->answers['pageID=3'] = array( 200, '[]' );
		$layer->answers['pageID=4'] = array( 200, '[]' );
		$this->assertSame( 200, Evangtermine_Series::find( '3123', '77', $layer, $this->now )['status'] );
		$this->assertCount( 2, $layer->rounds );
		$this->assertSame( 5, $layer->count_requests() );
	}

	public function test_a_list_without_an_end_is_an_error(): void {
		$full = array();
		for ( $i = 1; $i <= Evangtermine_Datalayer::DATES_PER_PAGE; $i++ ) {
			$full[] = $this->raw_date( (string) $i, '2027-01-11' );
		}
		$this->assertSame( 503, Evangtermine_Series::find( '3123', '77', $this->layer( $full ), $this->now )['status'] );
	}

	public function test_a_complete_list_is_kept_if_the_time_is_over_for_another_one(): void {
		$full = array();
		for ( $i = 1; $i <= Evangtermine_Datalayer::DATES_PER_PAGE; $i++ ) {
			$full[] = $this->raw_date( (string) $i, '2027-01-11' );
		}
		$layer  = $this->layer( array( $this->raw_date( '1', '2027-01-11' ) ), $full );
		$result = $layer->get_date_lists(
			array(
				'coming' => array( 'vid' => '3123' ),
				'past'   => array( 'vid' => '3123' ) + Evangtermine_Series::past_range( $this->now ),
			),
			array( 'budget' => 0 )
		);
		$this->assertSame( array( 'coming', 'past' ), array_keys( $result ) );
		$this->assertSame( Evangtermine_Datalayer::STATUS_OK, $result['coming']['status'] );
		$this->assertSame( array( '1' ), array_column( $result['coming']['data'], 'id' ) );
		$this->assertSame( Evangtermine_Datalayer::STATUS_ERROR, $result['past']['status'] );
		$this->assertTrue( $result['past']['slow'] );
		$this->assertCount( 1, $layer->rounds );
	}

	/**
	 * Expiry of the stored lists: of the fresh or the stale copies.
	 */
	private function expiry_of_lists( string $prefix ): array {
		$found = array();
		foreach ( $this->expiry as $key => $seconds ) {
			if ( 0 === strpos( $key, $prefix ) && isset( $this->transients[ $key ]['data']['dates'] ) ) {
				$found[] = $seconds;
			}
		}
		sort( $found );
		return $found;
	}

	public function test_copies_of_the_lists_are_kept_as_long_as_they_are_of_use(): void {
		$dates = array( $this->raw_date( '1', '2027-01-11' ), $this->raw_date( '2', '2027-01-18' ) );
		$event = Evangtermine_Eventmodel::normalise( $dates[0] );
		Evangtermine_Series::of_event( $event, $this->layer( $dates ), $this->now );
		// The range of the past dates changes every day.
		$this->assertSame( array( 86400, 604800 ), $this->expiry_of_lists( Evangtermine_Datacache::TRANSIENT_STALE ) );
		$this->assertGreaterThan( 600, min( $this->expiry_of_lists( Evangtermine_Datacache::TRANSIENT_PREFIX ) ) );
	}

	public function test_copies_for_an_unknown_address_are_short(): void {
		$this->assertSame( 404, Evangtermine_Series::find( '3123', '5', $this->layer( array() ), $this->now )['status'] );
		$this->assertSame( array( 3600, 3600 ), $this->expiry_of_lists( Evangtermine_Datacache::TRANSIENT_STALE ) );
		$this->assertLessThanOrEqual( 330, max( $this->expiry_of_lists( Evangtermine_Datacache::TRANSIENT_PREFIX ) ) );
	}

	public function test_dates_are_in_order_also_with_the_same_start(): void {
		$dates  = array( $this->date( '10', '2027-02-01' ), $this->date( '9', '2027-02-01' ), $this->date( '11', '2027-01-04' ) );
		$series = Evangtermine_Series::from_group( $dates, $this->now );
		$this->assertSame( array( '11', '9', '10' ), array_column( $series['coming'], 'id' ) );
	}

	public function test_only_the_organizer_of_the_series_is_read_from_a_list_of_organizers(): void {
		$this->options['vid'] = '952,3123,988';
		$layer                = $this->layer( array( $this->raw_date( '1', '2027-01-11' ), $this->raw_date( '2', '2027-01-18' ) ) );
		$this->assertSame( 200, Evangtermine_Series::find( '3123', '77', $layer, $this->now )['status'] );
		$this->assertSame( 2, $layer->count_requests( 'vid=3123' ) );
		// Another one can have been taken over by any of them.
		$layer = $this->layer( array() );
		Evangtermine_Series::find( '5', '77', $layer, $this->now );
		$this->assertSame( 2, $layer->count_requests( '%2C' ) );
	}

	public function test_a_cancelled_date_is_never_shown_without_its_title(): void {
		$cancelled = $this->date( '3', '2027-01-04', array( '_event_ID' => '78', '_event_TITLE' => 'entfällt: Stammtisch', '_place_NAME' => 'Kirche' ) );
		$series    = Evangtermine_Series::from_group( array( $this->date( '1', '2027-01-11' ), $this->date( '2', '2027-01-18' ), $cancelled ), $this->now );
		$event     = Evangtermine_Eventmodel::normalise( $this->raw_date( '1', '2027-01-11' ) );
		$this->assertMatchesRegularExpression( '#et_series_next.*</time> · entfällt: Stammtisch · Kirche</p>#', Evangtermine_Seriesview::render( $series, $event ) );
		$this->assertStringContainsString( ' · entfällt: Stammtisch · in Kirche', Evangtermine_Eventhead::build_series( $series, $event )['description'] );

		$html = Evangtermine_Eventdetail::render( $event, array( 'dates' => array( $cancelled, $series['coming'][2] ) ) );
		$this->assertSame( 1, substr_count( $html, '</time> · entfällt: Stammtisch · Kirche</a>' ) );
		$this->assertSame( 1, substr_count( $html, '</time></a>' ), 'The same title and place are not repeated.' );
	}

	/**
	 * @dataProvider segments
	 */
	public function test_segment_pattern( string $segment, bool $matches ): void {
		$this->assertSame( $matches, 1 === preg_match( Evangtermine_Seriespage::SEGMENT_PATTERN, $segment ) );
	}

	public static function segments(): array {
		return array(
			'with title'        => array( 'stammtisch-3123-77', true ),
			'title with digits' => array( 'gruppe-60-3123-77', true ),
			'without title'     => array( '3123-77', true ),
			'one number'        => array( 'stammtisch-77', false ),
			'too long'          => array( 'x-3123-1234567890123', false ),
			'newline'           => array( "x-3123-77\n", false ),
			'html'              => array( '<b>-3123-77', false ),
		);
	}

	/**
	 * Dates around today: resolve() works with the current time.
	 */
	private function current_layer(): Et_Test_Datalayer {
		$day   = static function ( $days ) {
			return ( new DateTimeImmutable( 'today', new DateTimeZone( 'Europe/Berlin' ) ) )->modify( $days . ' days' )->format( 'Y-m-d' );
		};
		$first = $this->raw_date( '11', $day( '+5' ) );
		$layer = $this->layer(
			array( $first, $this->raw_date( '12', $day( '+12' ), array( '_event_ID' => '78', '_event_TITLE' => 'entfällt: Stammtisch', '_place_NAME' => 'Kirche' ) ), $this->raw_date( '19', $day( '+6' ), array( '_event_ID' => '90', '_event_TITLE' => 'Konzert' ) ) ),
			array( $this->raw_date( '9', $day( '-9' ) ) )
		);
		$layer->answers['json?ID=11'] = array( 200, $this->event_body( $first ) );
		return $layer;
	}

	public function test_the_page_has_one_address(): void {
		$layer     = $this->current_layer();
		$canonical = 'https://example.test/termine/reihe/stammtisch-3123-77/';
		foreach ( array(
			'stammtisch-3123-77' => 200,
			'3123-77'            => 301,
			'alt-3123-78'        => 301,
			'stammtisch-5-77'    => 301,
		) as $segment => $status ) {
			$_SERVER['REQUEST_URI'] = '/termine/reihe/' . $segment . '/?utm_source=x';
			$context                = Evangtermine_Seriespage::resolve( $segment, $layer );
			$this->assertSame( $status, $context['status'], $segment );
			$this->assertSame( $canonical, $context['url'] );
		}
		$_SERVER['REQUEST_URI'] = '/alt/reihe/stammtisch-3123-77/';
		$this->assertSame( 301, Evangtermine_Seriespage::resolve( 'stammtisch-3123-77', $layer )['status'], 'A previous address of the base page.' );
		$single = Evangtermine_Seriespage::resolve( 'konzert-3123-90', $layer );
		$this->assertSame( 301, $single['status'] );
		$this->assertStringEndsWith( '-konzert-19/', $single['url'] );
		$this->assertSame( 404, Evangtermine_Seriespage::resolve( 'stammtisch-3123-1', $layer )['status'] );

		$this->options[ Evangtermine_Series::OPTION ] = '0';
		$this->assertSame( 404, Evangtermine_Seriespage::resolve( 'stammtisch-3123-77', $layer )['status'] );
	}

	public function test_a_cold_page_needs_three_requests_and_a_known_one_none(): void {
		$layer                  = $this->current_layer();
		$_SERVER['REQUEST_URI'] = '/termine/reihe/stammtisch-3123-77/';
		$this->assertSame( 200, Evangtermine_Seriespage::resolve( 'stammtisch-3123-77', $layer )['status'] );
		$this->assertSame( 3, $layer->count_requests() );
		Evangtermine_Seriespage::resolve( 'stammtisch-3123-77', $layer );
		$this->assertSame( 3, $layer->count_requests() );
	}

	public function test_page_has_the_content_once_and_all_dates(): void {
		$layer                  = $this->current_layer();
		$_SERVER['REQUEST_URI'] = '/termine/reihe/stammtisch-3123-77/';
		$context                = Evangtermine_Seriespage::resolve( 'stammtisch-3123-77', $layer );
		$html                   = Evangtermine_Seriesview::render( $context['series'], $context['event'], array( 'show_title' => false ) );
		$this->assertSame( 3, substr_count( $html, '<li>' ) );
		$this->assertStringContainsString( 'Next date:', $html );
		$this->assertStringContainsString( '<span class="et_series_title">entfällt: Stammtisch</span>', $html );
		$this->assertStringContainsString( 'Kirche', $html );
		$this->assertStringContainsString( '<details class="et_series_past"><summary>', $html );
		$this->assertStringNotContainsString( 'no upcoming dates', $html );

		$context['series']['coming'] = array();
		$html                        = Evangtermine_Seriesview::render( $context['series'], $context['event'] );
		$this->assertStringContainsString( 'There are currently no upcoming dates in this series.', $html );
		$this->assertStringNotContainsString( 'Next date:', $html );
	}

	public function test_texts_of_the_calendar_are_escaped(): void {
		$dates  = array( $this->date( '1', '2027-01-11', array( '_event_TITLE' => '<b>x', '_place_NAME' => '<img src=x>', '_event_SUBTITLE' => '<i>' ) ), $this->date( '2', '2027-01-18', array( '_event_TITLE' => '<b>x' ) ), $this->date( '3', '2027-01-19', array( '_event_ID' => '78', '_event_TITLE' => 'entfällt: <b>x' ) ) );
		$series = Evangtermine_Series::from_group( $dates, $this->now );
		$html   = Evangtermine_Seriesview::render( $series, Evangtermine_Eventmodel::normalise( array( 'ID' => '1' ) ) );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertStringNotContainsString( '<img', $html );
		$this->assertStringNotContainsString( '<i>', $html );
	}

	public function test_the_dates_are_shown_without_the_content_if_the_event_is_missing(): void {
		$layer                        = $this->current_layer();
		$layer->answers['json?ID=11'] = 'timeout';
		$_SERVER['REQUEST_URI']       = '/termine/reihe/stammtisch-3123-77/';
		Functions\when( 'nocache_headers' )->justReturn( null );
		$context = Evangtermine_Seriespage::resolve( 'stammtisch-3123-77', $layer );
		$this->assertSame( 200, $context['status'] );
		$this->assertSame( 'Stammtisch', $context['event']['title'] );
		$this->assertSame( 3, substr_count( Evangtermine_Seriesview::render( $context['series'], $context['event'] ), '<li>' ) );
	}

	public function test_head_describes_the_series_without_an_event_node(): void {
		$series = Evangtermine_Series::from_group( array( $this->date( '1', '2027-01-11' ), $this->date( '2', '2027-01-18' ) ), $this->now );
		$event  = Evangtermine_Eventmodel::normalise( $this->raw_date( '1', '2027-01-11' ) );
		$head   = Evangtermine_Eventhead::build_series( $series, $event, array( 'url' => 'https://example.test/termine/reihe/stammtisch-3123-77/' ) );
		$this->assertSame( 'Stammtisch: all dates', $head['title'] );
		$this->assertStringStartsWith( 'Next date: ', $head['description'] );
		$this->assertStringContainsString( 'Gemeindehaus', $head['description'] );
		$this->assertSame( array(), $head['jsonld']['event'] );
		$this->assertStringNotContainsString( '"Event"', Evangtermine_Eventhead::html( $head ) );
		$this->assertStringContainsString( 'property="og:url" content="https://example.test/termine/reihe/stammtisch-3123-77/"', Evangtermine_Eventhead::html( $head ) );
	}
}
