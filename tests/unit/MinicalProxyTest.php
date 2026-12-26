<?php
/**
 * Tests for the limits and the failure cache of the proxy of the mini calendar (issue #270) and the addresses of the
 * event pages in its answer (issue #119).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_basepage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';

defined( 'MINUTE_IN_SECONDS' ) || define( 'MINUTE_IN_SECONDS', 60 );

class MinicalProxyTest extends Et_Data_Test_Case {

	/**
	 * Requests to the calendar: array( url, args ).
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Answer of the calendar: array( code, body ).
	 *
	 * @var array
	 */
	private $answer = array( 200, '[]' );

	/**
	 * Value of the filter evangtermine_cache_ttl.
	 *
	 * @var int
	 */
	private $ttl = 300;

	protected function setUp(): void {
		parent::setUp();
		require_once __DIR__ . '/stubs/class-wp-rest-response.php';
		$this->requests = array();
		$this->ttl      = 300;
		$this->answer   = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		Functions\when( 'wp_salt' )->justReturn( 'salt' );
		Functions\when( 'is_wp_error' )->alias(
			function ( $value ) {
				return $value instanceof WP_Error;
			}
		);
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				return 'evangtermine_cache_ttl' === $hook ? $this->ttl : $value;
			}
		);
		Functions\when( 'wp_remote_get' )->alias(
			function ( $url, $args ) {
				$this->requests[] = array( $url, $args );
				return $this->answer;
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			function ( $response ) {
				return $response[0];
			}
		);
		Functions\when( 'wp_remote_retrieve_body' )->alias(
			function ( $response ) {
				return $response[1];
			}
		);
		Functions\when( 'wp_remote_retrieve_header' )->justReturn( 'application/json' );
	}

	/**
	 * Answer of the events route for this month.
	 */
	private function events( array $parameters = array( 'vid' => '952' ) ): WP_REST_Response {
		$clean = Evangtermine_MinicalProxy::cleanFilterParameters( $parameters );
		$query = array_merge(
			$clean,
			array(
				'sig'   => Evangtermine_MinicalProxy::signParameters( $clean ),
				'd'     => '0',
				'month' => gmdate( 'n.y' ),
			)
		);
		return Evangtermine_MinicalProxy::handleEvents(
			new class( $query ) {
				private $query;

				public function __construct( $query ) {
					$this->query = $query;
				}

				public function get_query_params() {
					return $this->query;
				}
			}
		);
	}

	public function test_number_of_events_and_size_are_limited(): void {
		$this->assertSame( '3000', Evangtermine_ShortcodeMinical::calendarParameters( array( 'itemsPerPage' => '99999' ) )['itemsPerPage'] );
		// A page from a cache still sends the old number with its valid signature.
		$this->assertSame( 200, $this->events( array( 'itemsPerPage' => '99999' ) )->get_status() );
		$this->assertStringContainsString( 'itemsPerPage=3000', $this->requests[0][0] );
		$this->events( array( 'itemsPerPage' => 'many' ) );
		$this->assertStringContainsString( 'itemsPerPage=1000', $this->requests[1][0], 'not a number' );
		$this->assertSame( Evangtermine_Datalayer::MAX_RESPONSE_BYTES, $this->requests[0][1]['limit_response_size'] );
	}

	/**
	 * @dataProvider failures
	 */
	public function test_a_failure_is_remembered_for_a_short_time( array $answer, int $ttl ): void {
		$this->ttl    = $ttl;
		$good         = $this->answer;
		$this->answer = $answer;
		$first        = $this->events();
		$this->answer = $good;
		$second       = $this->events();
		foreach ( array( $first, $second ) as $response ) {
			$this->assertSame( 502, $response->get_status() );
			$this->assertSame( 'no-store', $response->headers['Cache-Control'] );
			$this->assertSame( $first->get_data(), $response->get_data() );
		}
		$this->assertCount( 1, $this->requests );
		$key = array_values( preg_grep( '/_f$/', array_keys( $this->transients ) ) )[0];
		$this->assertStringStartsWith( 'et_stream_', $key );
		$this->assertSame( Evangtermine_MinicalProxy::FAILURE_TTL, $this->expiry[ $key ] );

		// The time is over.
		$this->transients = array();
		$this->assertSame( 200, $this->events()->get_status() );
		$this->assertCount( 2, $this->requests );
	}

	public static function failures(): array {
		return array(
			'HTTP error'             => array( array( 500, '' ), 300 ),
			'answer that was cut'    => array( array( 200, '[{"Veranstaltung":{"ID":"1"' ), 300 ),
			'empty answer'           => array( array( 200, '' ), 300 ),
			'cache is switched off'  => array( array( 500, '' ), 0 ),
		);
	}

	public function test_without_event_pages_the_answer_has_no_addresses(): void {
		$event = $this->events()->get_data()[0]['Veranstaltung'];
		$this->assertArrayHasKey( 'sig', $event );
		$this->assertArrayNotHasKey( 'url', $event );
	}
}
