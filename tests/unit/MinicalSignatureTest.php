<?php
/**
 * Tests for the signatures and limits of the REST proxy of the mini calendar (issue #147):
 * Evangtermine_MinicalProxy::buildEventsQuery(), signParameters(), signEventId(), isMonthInWindow(),
 * addEventSignatures() and the checks in handleEvents() / handleDetail() before any fetch.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

class MinicalSignatureTest extends Et_Test_Case {

	/**
	 * Salt returned by the mocked wp_salt().
	 *
	 * @var string
	 */
	private $salt = 'test-salt-1';

	/**
	 * 2026-12-01 12:00 UTC.
	 *
	 * @var int
	 */
	private $now;

	protected function setUp(): void {
		parent::setUp();
		$this->now  = gmmktime( 12, 0, 0, 12, 1, 2026 );
		$this->salt = 'test-salt-1';
		Functions\when( 'wp_salt' )->alias(
			function () {
				return $this->salt;
			}
		);
		Functions\when( 'wp_unslash' )->alias( 'stripslashes' );
		Functions\when( 'absint' )->alias(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		Functions\when( 'is_wp_error' )->alias(
			function ( $value ) {
				return $value instanceof WP_Error;
			}
		);
	}

	/**
	 * Parameters of a shortcode as the page passes them to the script, plus the signature.
	 *
	 * @param array $parameters Shortcode parameters.
	 * @param array $extra      Further request parameters (d, month, ...).
	 * @return array
	 */
	private function signed_request( array $parameters, array $extra = array() ) {
		$clean = Evangtermine_MinicalProxy::cleanFilterParameters( $parameters );
		return array_merge(
			$clean,
			array(
				'sig'   => Evangtermine_MinicalProxy::signParameters( $clean ),
				'd'     => '0',
				'month' => '12.26',
			),
			$extra
		);
	}

	private function assert_status( $status, $result ) {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( array( 'status' => $status ), $result->get_error_data() );
	}

	public function test_signed_request_of_the_shortcode_is_accepted() {
		$request = $this->signed_request(
			array(
				'vid'    => 'all',
				'region' => '407',
				'place'  => "St. Mary's",
				'tpl'    => '1',
				'until'  => false,
			)
		);
		$query   = Evangtermine_MinicalProxy::buildEventsQuery( $request, $this->now );

		$this->assertSame(
			array(
				'place'  => "St. Mary's",
				'region' => '407',
				'vid'    => 'all',
				'start'  => '2026-12-01',
				'end'    => '2026-12-31',
			),
			$query
		);
	}

	public function test_signature_ignores_order_and_dropped_parameters() {
		$a = Evangtermine_MinicalProxy::signParameters(
			array(
				'vid'    => 'all',
				'region' => '407',
			)
		);
		$b = Evangtermine_MinicalProxy::signParameters(
			array(
				'region' => '407',
				'evil'   => 'x',
				'vid'    => 'all',
				'q'      => '',
				'month'  => '1.27',
			)
		);
		$this->assertSame( $a, $b );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $a );
	}

	public function test_missing_or_invalid_signature_is_forbidden() {
		$request = $this->signed_request( array( 'vid' => 'all' ) );

		$without = $request;
		unset( $without['sig'] );
		$this->assert_status( 403, Evangtermine_MinicalProxy::buildEventsQuery( $without, $this->now ) );

		foreach ( array( '', 'abc', str_repeat( '0', 64 ), strtoupper( $request['sig'] ) ) as $sig ) {
			$this->assert_status( 403, Evangtermine_MinicalProxy::buildEventsQuery( array_merge( $request, array( 'sig' => $sig ) ), $this->now ) );
		}
		$this->assert_status( 403, Evangtermine_MinicalProxy::buildEventsQuery( array_merge( $request, array( 'sig' => array( $request['sig'] ) ) ), $this->now ) );
	}

	public function test_changed_parameters_invalidate_the_signature() {
		$request = $this->signed_request(
			array(
				'vid' => 'all',
				'q'   => 'Konzert',
			)
		);
		$this->assertIsArray( Evangtermine_MinicalProxy::buildEventsQuery( $request, $this->now ) );

		foreach ( array(
			array( 'q' => 'Orgel' ),
			array( 'vid' => '952' ),
			array( 'region' => '1' ),
			array( 'itemsPerPage' => '500' ),
		) as $change ) {
			$this->assert_status( 403, Evangtermine_MinicalProxy::buildEventsQuery( array_merge( $request, $change ), $this->now ) );
		}
		$removed = $request;
		unset( $removed['q'] );
		$this->assert_status( 403, Evangtermine_MinicalProxy::buildEventsQuery( $removed, $this->now ) );

		// Parameters outside the allowlist are dropped anyway and do not matter.
		$this->assertIsArray( Evangtermine_MinicalProxy::buildEventsQuery( array_merge( $request, array( 'evil' => '1' ) ), $this->now ) );
	}

	public function test_other_salt_invalidates_the_signature() {
		$request    = $this->signed_request( array( 'vid' => 'all' ) );
		$this->salt = 'test-salt-2';
		$this->assert_status( 403, Evangtermine_MinicalProxy::buildEventsQuery( $request, $this->now ) );
	}

	public function test_day_must_be_zero() {
		$this->assertIsArray( Evangtermine_MinicalProxy::buildEventsQuery( $this->signed_request( array( 'vid' => 'all' ), array( 'd' => '0' ) ), $this->now ) );
		foreach ( array( '1', '15', '00', 'x', '' ) as $day ) {
			$this->assert_status( 400, Evangtermine_MinicalProxy::buildEventsQuery( $this->signed_request( array( 'vid' => 'all' ), array( 'd' => $day ) ), $this->now ) );
		}
	}

	public function test_month_outside_the_window_is_rejected() {
		foreach ( array( '12.25', '1.26', '12.26', '01.27', '12.28' ) as $month ) {
			$this->assertIsArray( Evangtermine_MinicalProxy::buildEventsQuery( $this->signed_request( array(), array( 'month' => $month ) ), $this->now ), $month );
		}
		foreach ( array( '11.25', '1.29', '1.00', '12.99', '13.26', '0.26', '11.2026', 'abc', '' ) as $month ) {
			$this->assert_status( 400, Evangtermine_MinicalProxy::buildEventsQuery( $this->signed_request( array(), array( 'month' => $month ) ), $this->now ) );
		}
	}

	public function test_month_has_one_spelling() {
		$short = Evangtermine_MinicalProxy::buildEventsQuery( $this->signed_request( array(), array( 'month' => '1.27' ) ), $this->now );
		$long  = Evangtermine_MinicalProxy::buildEventsQuery( $this->signed_request( array(), array( 'month' => '01.27' ) ), $this->now );
		$this->assertSame( '2027-01-01', $short['start'] );
		$this->assertSame( $short, $long );
		$this->assertSame( '2027-10-31', Evangtermine_MinicalProxy::buildEventsQuery( $this->signed_request( array(), array( 'month' => '10.27' ) ), $this->now )['end'] );
	}

	public function test_past_is_signed_and_sent_only_if_wanted() {
		$yes = $this->signed_request( array( 'vid' => '952', 'past' => 'yes' ) );
		$no  = $this->signed_request( array( 'vid' => '952', 'past' => 'no' ) );
		$this->assertSame( '2', Evangtermine_MinicalProxy::buildEventsQuery( $yes, $this->now )['past'] );
		$this->assertArrayNotHasKey( 'past', Evangtermine_MinicalProxy::buildEventsQuery( $no, $this->now ) );
		// Page from a cache of an older version: no `past`, the signature is still valid.
		$this->assertArrayNotHasKey( 'past', Evangtermine_MinicalProxy::buildEventsQuery( $this->signed_request( array( 'vid' => '952' ) ), $this->now ) );
		$this->assert_status( 403, Evangtermine_MinicalProxy::buildEventsQuery( array_merge( $no, array( 'past' => 'yes' ) ), $this->now ) );
	}

	public function test_calendar_parameters_of_the_shortcode() {
		$params = array( 'vid' => '952', 'itemsPerPage' => '20' );
		$this->assertSame( array( 'vid' => '952', 'itemsPerPage' => '1000', 'past' => 'yes' ), Evangtermine_ShortcodeMinical::calendarParameters( $params, '' ) );
		$this->assertSame( '20', Evangtermine_ShortcodeMinical::calendarParameters( $params, array( 'itemsperpage' => '20' ) )['itemsPerPage'] );
		foreach ( array( 'no', 'No ', '0', 'false' ) as $value ) {
			$this->assertSame( 'no', Evangtermine_ShortcodeMinical::calendarParameters( array( 'past' => $value ), '' )['past'] );
		}
		foreach ( array( '', 'yes', '2', array( 'no' ) ) as $value ) {
			$this->assertSame( 'yes', Evangtermine_ShortcodeMinical::calendarParameters( array( 'past' => $value ), '' )['past'] );
		}
	}

	public function test_events_are_reduced_to_the_needed_fields() {
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		$body = '[{"Veranstaltung":{"ID":"7","START":"2026-12-05 18:00:00","_event_TITLE":"Chor","_person_EMAIL":"a@example.org"}},"x"]';
		$this->assertSame( '[{"Veranstaltung":{"ID":"7","START":"2026-12-05 18:00:00","_event_TITLE":"Chor"}}]', Evangtermine_MinicalProxy::reduceEvents( $body ) );
		$this->assertSame( '', Evangtermine_MinicalProxy::reduceEvents( '<html>' ) );
	}

	public function test_month_window_constants() {
		$this->assertTrue( Evangtermine_MinicalProxy::isMonthInWindow( '1.26', gmmktime( 0, 0, 0, 1, 15, 2026 ) ) );
		$this->assertTrue( Evangtermine_MinicalProxy::isMonthInWindow( '1.25', gmmktime( 0, 0, 0, 1, 15, 2026 ) ) );
		$this->assertFalse( Evangtermine_MinicalProxy::isMonthInWindow( '12.24', gmmktime( 0, 0, 0, 1, 15, 2026 ) ) );
		$this->assertTrue( Evangtermine_MinicalProxy::isMonthInWindow( '1.28', gmmktime( 0, 0, 0, 1, 15, 2026 ) ) );
		$this->assertFalse( Evangtermine_MinicalProxy::isMonthInWindow( '2.28', gmmktime( 0, 0, 0, 1, 15, 2026 ) ) );
		$this->assertSame( 12, Evangtermine_MinicalProxy::MONTH_WINDOW_PAST );
		$this->assertSame( 24, Evangtermine_MinicalProxy::MONTH_WINDOW_FUTURE );
		$this->assertFalse( Evangtermine_MinicalProxy::isMonthInWindow( 1226 ) );
	}

	public function test_event_signature() {
		$sig = Evangtermine_MinicalProxy::signEventId( 1001 );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{16}$/', $sig );
		$this->assertSame( $sig, Evangtermine_MinicalProxy::signEventId( '1001' ) );
		$this->assertNotSame( $sig, Evangtermine_MinicalProxy::signEventId( 1002 ) );
		// Separate key: the signature of a parameter set is no valid event signature and the other way round.
		$this->assertStringStartsNotWith( $sig, Evangtermine_MinicalProxy::signParameters( array() ) );
		$this->salt = 'test-salt-2';
		$this->assertNotSame( $sig, Evangtermine_MinicalProxy::signEventId( 1001 ) );
	}

	public function test_events_get_their_signature() {
		$data = Evangtermine_MinicalProxy::addEventSignatures(
			array(
				array(
					'Veranstaltung' => array(
						'ID'    => '1001',
						'START' => '2026-12-05 18:00:00',
					),
				),
				array( 'Veranstaltung' => array( 'ID' => 'abc' ) ),
				array( 'Veranstaltung' => 'x' ),
				'x',
			)
		);
		$this->assertSame( Evangtermine_MinicalProxy::signEventId( 1001 ), $data[0]['Veranstaltung']['sig'] );
		$this->assertSame( '2026-12-05 18:00:00', $data[0]['Veranstaltung']['START'] );
		$this->assertArrayNotHasKey( 'sig', $data[1]['Veranstaltung'] );
		$this->assertSame( 'x', $data[2]['Veranstaltung'] );
		$this->assertSame( 'x', $data[3] );
	}

	/**
	 * Request stand-in with get_query_params().
	 *
	 * @param array $params Query parameters.
	 * @return object
	 */
	private function request( array $params ) {
		return new class( $params ) {
			private $params;

			public function __construct( $params ) {
				$this->params = $params;
			}

			public function get_query_params() {
				return $this->params;
			}
		};
	}

	public function test_handlers_reject_invalid_signatures_before_any_fetch_or_cache_access() {
		Functions\expect( 'wp_remote_get' )->never();
		Functions\expect( 'get_transient' )->never();
		Functions\expect( 'set_transient' )->never();
		Functions\expect( 'get_option' )->never();

		$events = $this->signed_request( array( 'vid' => 'all' ) );
		$this->assert_status( 403, Evangtermine_MinicalProxy::handleEvents( $this->request( array_merge( $events, array( 'vid' => '952' ) ) ) ) );
		$this->assert_status( 403, Evangtermine_MinicalProxy::handleEvents( $this->request( array( 'month' => '12.26' ) ) ) );
		$this->assert_status( 400, Evangtermine_MinicalProxy::handleEvents( $this->request( array_merge( $events, array( 'd' => '5' ) ) ) ) );

		$this->assert_status( 403, Evangtermine_MinicalProxy::handleDetail( $this->request( array( 'ID' => '1001' ) ) ) );
		$this->assert_status(
			403,
			Evangtermine_MinicalProxy::handleDetail(
				$this->request(
					array(
						'ID'  => '1002',
						'sig' => Evangtermine_MinicalProxy::signEventId( 1001 ),
					)
				)
			)
		);
		$this->assert_status( 400, Evangtermine_MinicalProxy::handleDetail( $this->request( array( 'ID' => 'abc' ) ) ) );
	}
}
