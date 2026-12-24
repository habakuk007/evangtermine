<?php
/**
 * Tests of the visitor filters (issue #117): which request values are accepted, what reaches the calendar host,
 * the redirect of the 3.x parameters.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once __DIR__ . '/class-et-test-case.php';

class FiltersTest extends Et_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'wp_list_pluck' )->alias(
			function ( $list, $field ) {
				return array_map(
					function ( $item ) use ( $field ) {
						return $item[ $field ];
					},
					$list
				);
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			function ( $args, $url ) {
				return $url . '?' . http_build_query( $args );
			}
		);
	}

	public function test_default_set_without_attribute_and_none(): void {
		$this->assertSame( array( 'month', 'q', 'eventtype', 'people', 'highlight', 'organiser' ), Evangtermine_Filters::enabled( null ) );
		$this->assertSame( array(), Evangtermine_Filters::enabled( '' ) );
		$this->assertSame( array(), Evangtermine_Filters::enabled( 'none' ) );
	}

	public function test_the_attribute_sets_the_order_and_unknown_names_are_ignored(): void {
		$this->assertSame( array( 'zip', 'q', 'month' ), Evangtermine_Filters::enabled( ' zip, bogus, Q ,month, q' ) );
		// `type` is the short form of `eventtype`.
		$this->assertSame( array( 'eventtype', 'q' ), Evangtermine_Filters::enabled( 'type,q,eventtype' ) );
	}

	public function test_only_enabled_filters_are_read(): void {
		$request = Evangtermine_Filters::read_request(
			array( 'q' ),
			array(
				'et_q'    => 'Chor',
				'et_type' => '4',
			)
		);
		$this->assertSame( array( 'et_q' => 'Chor' ), $request['values'] );
	}

	public function test_scope_and_pre_filter_parameters_are_never_read(): void {
		$request = Evangtermine_Filters::read_request(
			array_keys( Evangtermine_Filters::FILTERS ),
			array(
				'vid'          => '9',
				'region'       => '101',
				'kk'           => '3',
				'own'          => 'all',
				'dest'         => 'intern',
				'auswahl'      => 'eb',
				'cha'          => '4',
				'ipm'          => '2',
				'itemsPerPage' => '3000',
				'tags'         => 'x',
				'q'            => 'Chor',
			)
		);
		$this->assertSame( array(), $request['values'] );
		$this->assertSame( array(), Evangtermine_Filters::remote_params( $request['values'] ) );
	}

	/**
	 * @dataProvider invalid_values
	 */
	public function test_invalid_values_are_dropped( string $field, $value ): void {
		$this->assertNull( Evangtermine_Filters::validate( $field, $value ) );
	}

	public static function invalid_values(): array {
		return array(
			'month with extra'   => array( 'et_month', '1&vid=5' ),
			'month 13'           => array( 'et_month', '13.26' ),
			'month text'         => array( 'et_month', 'all' ),
			'type list'          => array( 'et_type', '4,1' ),
			'type sql'           => array( 'et_type', '4 OR 1' ),
			'people zero'        => array( 'et_people', '0' ),
			'people text'        => array( 'et_people', 'abc' ),
			'highlight other'    => array( 'et_highlight', 'all' ),
			'highlight old'      => array( 'et_highlight', '1' ),
			'highlight low'      => array( 'et_highlight', 'low' ),
			'language'           => array( 'et_lang', 'xx' ),
			'zip quote'          => array( 'et_zip', "1'2" ),
			'zip short'          => array( 'et_zip', '123' ),
			'date no day'        => array( 'et_start', '2026-02-31' ),
			'date format'        => array( 'et_end', '31.01.2026' ),
			'past upcoming'      => array( 'et_past', '1' ),
			'past text'          => array( 'et_past', 'all' ),
			'prof unknown'       => array( 'et_prof', '5' ),
			'ctype unknown'      => array( 'et_ctype', '99' ),
			'channel text'       => array( 'et_channel', 'x' ),
			'array for a scalar' => array( 'et_q', array( 'a' ) ),
			'bf codes'           => array( 'et_bf', array( 'x1', 'p10', '<b>' ) ),
			'empty'              => array( 'et_q', '   ' ),
		);
	}

	public function test_valid_values_become_remote_parameters(): void {
		$request = Evangtermine_Filters::read_request(
			array_keys( Evangtermine_Filters::FILTERS ),
			array(
				'et_month'     => '01.27',
				'et_q'         => '  Chor <b>heute</b> ',
				'et_type'      => '4',
				'et_people'    => '30',
				'et_highlight' => 'high',
				'et_place'     => '77',
				'et_bf'        => array( 'p1', 'v3', 'p1', 'zz' ),
				'et_lang'      => 'eng',
				'et_zip'       => '80331,80333',
				'et_start'     => '2026-11-01',
				'et_end'       => '2026-11-30',
				'et_today'     => '1',
				'et_past'      => '3',
				'et_prof'      => '120',
				'et_topic'     => '3',
				'et_ctype'     => '40',
				'et_channel'   => '12',
				'et_page'      => '3',
			)
		);
		$this->assertSame( 3, $request['page'] );
		$this->assertSame(
			array(
				'q'         => 'Chor heute',
				'eventtype' => '4',
				'people'    => '30',
				'place'     => '77',
				'lang'      => 'eng',
				'zip'       => '80331,80333',
				'start'     => '2026-11-01',
				'end'       => '2026-11-30',
				'past'      => '3',
				'prof'      => '120',
				'topic'     => '3',
				'ctype'     => '40',
				'cha'       => '12',
				'd'         => '0',
				'month'     => '1.27',
				'highlight' => 'high',
				'today'     => 'true',
				'bf'        => 'p1,v3',
			),
			Evangtermine_Filters::remote_params( $request['values'] )
		);
	}

	public function test_organizer_highlights_are_not_sent_to_the_calendar(): void {
		$request = Evangtermine_Filters::read_request( array( 'highlight' ), array( 'et_highlight' => 'rhigh' ) );
		$this->assertSame( array( 'et_highlight' => 'rhigh' ), $request['values'] );
		$this->assertSame( array(), Evangtermine_Filters::remote_params( $request['values'] ) );
	}

	public function test_only_known_remote_keys_can_ever_be_produced(): void {
		$request = Evangtermine_Filters::read_request( array_keys( Evangtermine_Filters::FILTERS ), array_fill_keys( Evangtermine_Filters::url_parameters(), '1' ) );
		foreach ( array_keys( Evangtermine_Filters::remote_params( $request['values'] ) ) as $key ) {
			// `vid` only comes from the organiser filter, see the next tests.
			$this->assertContains( $key, array_merge( array( 'vid' ), ...array_values( Evangtermine_Filters::REMOTE_KEYS ) ) );
		}
		foreach ( array( 'vid', 'region', 'kk', 'own', 'dest', 'auswahl', 'itemsPerPage', 'pageID' ) as $scope ) {
			$this->assertNotContains( $scope, array_merge( ...array_values( Evangtermine_Filters::REMOTE_KEYS ) ) );
		}
	}

	public function test_an_organiser_can_only_narrow_the_scope(): void {
		$names = array( '952' => 'A', '988' => 'B' );
		// List of the shortcode: only its own IDs, whatever the events say.
		$this->assertTrue( Evangtermine_Filters::organiser_in_scope( '953', array( 'vid' => '952, 953' ), array() ) );
		$this->assertFalse( Evangtermine_Filters::organiser_in_scope( '988', array( 'vid' => '952,953' ), $names ) );
		// All organisers of a region: only those with an event in the scope.
		$this->assertTrue( Evangtermine_Filters::organiser_in_scope( '988', array( 'vid' => 'all', 'region' => '407' ), $names ) );
		$this->assertFalse( Evangtermine_Filters::organiser_in_scope( '9999', array( 'vid' => 'all', 'region' => '407' ), $names ) );
		// A single organiser or no `vid` at all: nothing to choose.
		$this->assertFalse( Evangtermine_Filters::organiser_in_scope( '988', array( 'vid' => '952' ), $names ) );
		$this->assertFalse( Evangtermine_Filters::organiser_in_scope( '988', array(), $names ) );
	}

	public function test_the_organiser_value_is_one_id(): void {
		foreach ( array( '952,953', 'all', '0x1', '-1', array( '952' ) ) as $value ) {
			$this->assertSame( array(), Evangtermine_Filters::read_request( array( 'organiser' ), array( 'et_organiser' => $value ) )['values'] );
		}
		$this->assertSame( array( 'et_organiser' => '952' ), Evangtermine_Filters::read_request( array( 'organiser' ), array( 'et_organiser' => '952' ) )['values'] );
	}

	public function test_scope_keeps_the_presets_of_filters_that_are_off(): void {
		$params = array( 'vid' => '952', 'eventtype' => '5', 'people' => '3', 'pageID' => '2', 'itemsPerPage' => '5' );
		$this->assertSame( array( 'vid' => '952', 'eventtype' => '5', 'itemsPerPage' => '3000' ), Evangtermine_Filters::scope_params( $params, array( 'people', 'organiser' ) ) );
		// The dates of the shortcode and neutral defaults stay, the month goes.
		$params = array( 'past' => '3', 'start' => '2026-01-01', 'people' => '0', 'place' => 'all', 'd' => '0', 'month' => '1.27', 'itemsPerPage' => '3000' );
		$this->assertSame( array( 'past' => '3', 'start' => '2026-01-01', 'people' => '0', 'place' => 'all', 'itemsPerPage' => '3000' ), Evangtermine_Filters::scope_params( $params, array( 'past', 'daterange', 'people', 'place', 'month' ) ) );
	}

	public function test_page_number(): void {
		$this->assertSame( 1, Evangtermine_Filters::read_request( array(), array( 'et_page' => '0' ) )['page'] );
		$this->assertSame( 1, Evangtermine_Filters::read_request( array(), array( 'et_page' => '-4' ) )['page'] );
		$this->assertSame( 1, Evangtermine_Filters::read_request( array(), array( 'et_page' => array( '2' ) ) )['page'] );
		$this->assertSame( 12, Evangtermine_Filters::read_request( array(), array( 'et_page' => '12' ) )['page'] );
	}

	public function test_is_active_ignores_the_page_number(): void {
		$this->assertFalse( Evangtermine_Filters::is_active( array( 'et_page' => '2' ) ) );
		$this->assertFalse( Evangtermine_Filters::is_active( array( 'et_q' => '  ' ) ) );
		$this->assertTrue( Evangtermine_Filters::is_active( array( 'et_q' => 'Chor' ) ) );
	}

	public function test_legacy_parameters_are_mapped_and_the_scope_is_dropped(): void {
		$url = Evangtermine_Filters::legacy_redirect_url(
			array(
				'date'      => '12.26',
				'eventtype' => '4',
				'people'    => '30',
				'highlight' => 'high',
				'q'         => 'Chor',
				'pageID'    => '2',
				'vid'       => '9',
				'region'    => '101',
				'etID'      => '55',
				'page_id'   => '7',
			),
			'https://example.test/termine/'
		);
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $args );
		$this->assertSame(
			array(
				'etID'         => '55',
				'page_id'      => '7',
				'et_month'     => '12.26',
				'et_type'      => '4',
				'et_people'    => '30',
				'et_highlight' => 'high',
				'et_q'         => 'Chor',
				'et_page'      => '2',
			),
			$args
		);
		$this->assertStringStartsWith( 'https://example.test/termine/?', $url );
	}

	public function test_legacy_values_that_mean_all_are_dropped_and_a_day_becomes_a_range(): void {
		$url = Evangtermine_Filters::legacy_redirect_url(
			array(
				'date'      => '5.11.2026',
				'eventtype' => 'all',
				'people'    => '0',
				'highlight' => 'all',
			),
			'https://example.test/termine/'
		);
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $args );
		$this->assertSame(
			array(
				'et_start' => '2026-11-05',
				'et_end'   => '2026-11-05',
			),
			$args
		);
	}

	public function test_nothing_to_redirect_without_legacy_parameters(): void {
		$this->assertNull(
			Evangtermine_Filters::legacy_redirect_url(
				array(
					'et_q' => 'Chor',
					'etID' => '5',
				),
				'https://example.test/termine/'
			)
		);
	}

	public function test_a_default_filter_that_the_shortcode_presets_is_not_offered(): void {
		$this->assertSame(
			array( 'month', 'q', 'people', 'organiser' ),
			Evangtermine_Filters::enabled(
				null,
				array(
					'eventtype' => '5',
					'highlight' => 'high',
					'people'    => '',
				)
			)
		);
		// An explicit list is the author's decision, whatever the shortcode presets.
		$this->assertSame( array( 'eventtype' ), Evangtermine_Filters::enabled( 'eventtype', array( 'eventtype' => '5' ) ) );
	}

	public function test_the_search_term_is_cut_by_characters_not_bytes(): void {
		$value = Evangtermine_Filters::validate( 'et_q', str_repeat( 'ä', 150 ) );
		$this->assertSame( 100, mb_strlen( $value, 'UTF-8' ) );
		$this->assertTrue( mb_check_encoding( $value, 'UTF-8' ) );
	}
}
