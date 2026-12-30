<?php
/**
 * Base class for the data layer tests (issue #108): in-memory transients and a scripted HTTP transport.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

/**
 * Data layer whose HTTP rounds are scripted by the test.
 */
class Et_Test_Datalayer extends Evangtermine_Datalayer {

	/**
	 * Requests of all rounds (name => request), one entry per round.
	 *
	 * @var array
	 */
	public $rounds = array();

	/**
	 * Answers by URL substring; the longest match wins. Value: array( code, body ) or string error.
	 *
	 * @var array
	 */
	public $answers = array();

	protected function http_get_many( array $requests ) {
		$this->rounds[] = $requests;
		$responses      = array();
		foreach ( $requests as $name => $request ) {
			$responses[ $name ] = array(
				'code'  => 404,
				'body'  => '',
				'error' => '',
			);
			$answers            = $this->answers;
			uksort(
				$answers,
				function ( $a, $b ) {
					return strlen( $b ) - strlen( $a );
				}
			);
			// The most specific (longest) matching text wins.
			foreach ( $answers as $needle => $answer ) {
				if ( false !== strpos( $request['url'], (string) $needle ) ) {
					$responses[ $name ] = is_array( $answer ) ? array(
						'code'  => $answer[0],
						'body'  => $answer[1],
						'error' => '',
					) : array(
						'code'  => 0,
						'body'  => '',
						'error' => $answer,
					);
					break;
				}
			}
		}
		return $responses;
	}

	/**
	 * Number of requests to URLs that contain the text.
	 *
	 * @param string $needle Text.
	 * @return int
	 */
	public function count_requests( $needle = '' ) {
		$count = 0;
		foreach ( $this->rounds as $round ) {
			foreach ( $round as $request ) {
				if ( '' === $needle || false !== strpos( $request['url'], $needle ) ) {
					++$count;
				}
			}
		}
		return $count;
	}

	/**
	 * Calls the real transport selection (parallel with fallback) with the HTTP functions mocked.
	 *
	 * @param array $requests Requests.
	 * @return array
	 */
	public function real_http_get_many( array $requests ) {
		return parent::http_get_many( $requests );
	}
}

abstract class Et_Data_Test_Case extends Et_Test_Case {

	const HOST = 'calendar.example.test';

	/**
	 * Transient store.
	 *
	 * @var array
	 */
	protected $transients = array();

	/**
	 * Expiry of the transients (key => seconds).
	 *
	 * @var array
	 */
	protected $expiry = array();

	protected function setUp(): void {
		parent::setUp();
		$this->transients = array();
		$this->expiry     = array();
		Evangtermine_Datacache::reset_cold_miss();

		Functions\when( 'get_transient' )->alias(
			function ( $key ) {
				return array_key_exists( $key, $this->transients ) ? $this->transients[ $key ] : false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			function ( $key, $value, $ttl = 0 ) {
				$this->transients[ $key ] = $value;
				$this->expiry[ $key ]     = $ttl;
				return true;
			}
		);
		Functions\when( 'delete_transient' )->alias(
			function ( $key ) {
				unset( $this->transients[ $key ], $this->expiry[ $key ] );
				return true;
			}
		);
		Functions\when( 'wp_rand' )->alias( 'mt_rand' );
		Functions\when( 'maybe_serialize' )->alias( 'serialize' );
		Functions\when( 'add_action' )->justReturn( true );
		Functions\when( 'wp_using_ext_object_cache' )->justReturn( false );
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Evangtermine_Cachestats::reset_request();
		Evangtermine_Datacache::reset_generation();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'apply_filters' )->returnArg( 2 );
		Functions\when( 'do_action' )->justReturn( null );
		Functions\when( 'has_filter' )->justReturn( false );
	}

	/**
	 * Data layer for the test host.
	 *
	 * @return Et_Test_Datalayer
	 */
	protected function make_layer() {
		return new Et_Test_Datalayer( self::HOST, 'https://' );
	}

	/**
	 * Raw `Veranstaltung` fields as the JSON interface delivers them.
	 *
	 * @param array $overrides Fields to replace.
	 * @return array
	 */
	protected function raw_event( array $overrides = array() ) {
		return array_merge(
			array(
				'ID'               => '8160643',
				'START'            => '2026-11-23 19:30:00',
				'END'              => '0000-00-00 21:30:00',
				'MODE'             => 'vonbis',
				'START_RFC'        => '2026-11-23T19:30:00.000+01:00',
				'END_RFC'          => '2026-11-23T21:30:00.000+01:00',
				'allDay'           => '',
				'_event_ID'        => '2567671',
				'_event_TITLE'     => 'Stammtisch',
				'_event_STATUS'    => 'ok',
				'_event_HIGHLIGHT' => 'low',
				'_event_MODIFIED'  => '16.07.2026 15:49',
				'_place_NAME'      => 'Gemeindehaus',
				'_user_ID'         => '3123',
				'_user_REALNAME'   => 'Kirchengemeinde',
				'CHANNELS'         => 'Jugend, Familie',
				'TAGS'             => '',
			),
			$overrides
		);
	}

	/**
	 * JSON list body.
	 *
	 * @param array $events Raw events.
	 * @return string
	 */
	protected function list_body( array $events ) {
		return json_encode(
			array_map(
				function ( $raw ) {
					return array( 'Veranstaltung' => $raw );
				},
				$events
			)
		);
	}

	/**
	 * JSON body of `json?ID=`.
	 *
	 * @param array $raw Raw event.
	 * @return string
	 */
	protected function event_body( array $raw ) {
		return json_encode(
			array(
				'detail' => array( 'Ausführliche Beschreibung' => 'Text<br />' ),
				'0'      => array( 'Veranstaltung' => $raw ),
			)
		);
	}

	/**
	 * XML body of the count request.
	 *
	 * @param int $total Total items.
	 * @return string
	 */
	protected function count_body( $total ) {
		return '<?xml version="1.0" encoding="UTF-8"?><root><Export><meta><totalItems>' . (int) $total . '</totalItems><months><month key="all">alle Termine</month><month key="12.26">Dezember 2026</month></months></meta></Export></root>';
	}

	/**
	 * Expires all fresh entries but keeps the stale copies.
	 */
	protected function expire_fresh(): void {
		foreach ( array_keys( $this->transients ) as $key ) {
			if ( 0 === strpos( $key, Evangtermine_Datacache::TRANSIENT_PREFIX ) ) {
				unset( $this->transients[ $key ] );
			}
		}
	}
}
