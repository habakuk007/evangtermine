<?php
/**
 * Tests of "load more" of et_panels in the JSON mode (issue #206): signature of the route, page limits, button and links
 * of the template.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_imageproxy.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_panelsmore.php';
require_once __DIR__ . '/class-et-test-case.php';

class PanelsMoreTest extends Et_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'wp_salt' )->justReturn( 'test-salt' );
		Functions\when( 'rest_url' )->alias(
			function ( $path ) {
				return 'https://example.test/wp-json/' . $path;
			}
		);
		Functions\when( 'add_query_arg' )->alias(
			function ( $args, $url ) {
				return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
			}
		);
		Functions\when( 'esc_html' )->alias(
			function ( $text ) {
				return htmlspecialchars( (string) $text, ENT_QUOTES );
			}
		);
		Functions\when( 'esc_html__' )->returnArg();
		Functions\when( 'esc_attr__' )->returnArg();
	}

	private function request( array $params ) {
		return new class( $params ) {
			private $params;

			public function __construct( $params ) {
				$this->params = $params;
			}

			public function get_param( $name ) {
				return isset( $this->params[ $name ] ) ? $this->params[ $name ] : null;
			}
		};
	}

	private function assert_status( $status, $result ) {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( array( 'status' => $status ), $result->get_error_data() );
	}

	public function test_signature_ignores_order_and_page_and_depends_on_every_value(): void {
		$a = Evangtermine_Panelsmore::sign(
			array(
				'vid'    => 'all',
				'region' => '407',
			)
		);
		$this->assertSame(
			$a,
			Evangtermine_Panelsmore::sign(
				array(
					'region' => '407',
					'pageID' => '3',
					'vid'    => 'all',
				)
			)
		);
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $a );
		$this->assertNotSame(
			$a,
			Evangtermine_Panelsmore::sign(
				array(
					'vid'    => 'all',
					'region' => '408',
				)
			)
		);
	}

	public function test_signature_depends_on_the_salt(): void {
		$params = array( 'vid' => '952' );
		$before = Evangtermine_Panelsmore::sign( $params );
		Functions\when( 'wp_salt' )->justReturn( 'other-salt' );
		$this->assertNotSame( $before, Evangtermine_Panelsmore::sign( $params ) );
	}

	public function test_more_args_hold_signed_parameters_without_the_page(): void {
		$args = Evangtermine_Panelsmore::more_args(
			array(
				'vid'    => 'all',
				'pageID' => '2',
				'q'      => 'Chor & Orgel',
			),
			3
		);
		$this->assertSame( 3, $args['page'] );
		$this->assertStringStartsWith( 'https://example.test/wp-json/evangtermine/v1/panels?', $args['url'] );
		parse_str( (string) wp_parse_url_query( $args['url'] ), $query );
		parse_str( rawurldecode( $query['q'] ), $params );
		$this->assertSame(
			array(
				'q'   => 'Chor & Orgel',
				'vid' => 'all',
			),
			$params
		);
		$this->assertSame( Evangtermine_Panelsmore::sign( $params ), $query['sig'] );
	}

	public function test_route_rejects_missing_or_wrong_signature_before_any_fetch(): void {
		$query = 'vid=all&region=407';
		$this->assert_status(
			403,
			Evangtermine_Panelsmore::handle(
				$this->request(
					array(
						'q'    => $query,
						'page' => '2',
					)
				)
			)
		);
		$this->assert_status(
			403,
			Evangtermine_Panelsmore::handle(
				$this->request(
					array(
						'q'    => $query,
						'sig'  => str_repeat( 'a', 64 ),
						'page' => '2',
					)
				)
			)
		);
		// Signature of another parameter set: the scope cannot be changed.
		$sig = Evangtermine_Panelsmore::sign(
			array(
				'vid'    => 'all',
				'region' => '407',
			)
		);
		$this->assert_status(
			403,
			Evangtermine_Panelsmore::handle(
				$this->request(
					array(
						'q'    => 'vid=all&region=999',
						'sig'  => $sig,
						'page' => '2',
					)
				)
			)
		);
		// Nothing but a signature of an empty set.
		$this->assert_status(
			403,
			Evangtermine_Panelsmore::handle(
				$this->request(
					array(
						'q'    => '',
						'sig'  => Evangtermine_Panelsmore::sign( array() ),
						'page' => '2',
					)
				)
			)
		);
	}

	public function test_route_rejects_invalid_pages(): void {
		$params = array(
			'vid'    => 'all',
			'region' => '407',
		);
		foreach ( array( '0', '1', '-2', 'abc', '100000', '2.5', '' ) as $page ) {
			$this->assert_status(
				400,
				Evangtermine_Panelsmore::handle(
					$this->request(
						array(
							'q'    => http_build_query( $params ),
							'sig'  => Evangtermine_Panelsmore::sign( $params ),
							'page' => $page,
						)
					)
				)
			);
		}
	}

	private function context( array $overrides = array() ): array {
		return array_merge(
			array(
				'kind'      => Evangtermine_Listview::KIND_PANELS,
				'remote'    => 'https://www.evangelische-termine.de',
				'events'    => array(),
				'link_args' => array(),
				'base_url'  => 'https://example.test/panels/',
				'page'      => 1,
				'has_next'  => false,
				'more'      => array(),
			),
			$overrides
		);
	}

	private function event(): array {
		return Evangtermine_Eventmodel::normalise(
			array(
				'ID'           => '1001',
				'START'        => '2026-11-12 14:30:00',
				'START_RFC'    => '2026-11-12T14:30:00.000+01:00',
				'END_RFC'      => '2026-11-12T16:30:00.000+01:00',
				'DATUM'        => 'Donnerstag, 12.11. 14:30-16:30 Uhr',
				'_event_TITLE' => 'Offener Kreis',
			)
		);
	}

	public function test_first_page_with_next_page_has_a_real_link_and_the_route_data(): void {
		$html = Evangtermine_Listview::template(
			'panels',
			$this->context(
				array(
					'events'   => array( $this->event() ),
					'has_next' => true,
					'more'     => array(
						'url'  => 'https://example.test/wp-json/evangtermine/v1/panels?q=vid%3Dall&sig=abc',
						'page' => 2,
					),
				)
			)
		);
		$this->assertStringContainsString( 'class="btn btn-sm btn-default et_loadbutton" href="https://example.test/panels/?et_page=2"', $html );
		$this->assertStringContainsString( 'data-et-url="https://example.test/wp-json/evangtermine/v1/panels?q=vid%3Dall&sig=abc"', $html );
		$this->assertStringContainsString( 'data-et-page="2"', $html );
		$this->assertStringNotContainsString( 'et_loadprev', $html );
		$this->assertStringContainsString( 'et_loadstatus', $html );
	}

	public function test_single_page_has_no_button(): void {
		$html = Evangtermine_Listview::template( 'panels', $this->context( array( 'events' => array( $this->event() ) ) ) );
		$this->assertStringNotContainsString( 'et_loadbutton', $html );
		$this->assertStringNotContainsString( 'et_loadmore', $html );
	}

	public function test_last_page_links_back_and_has_no_load_button(): void {
		$html = Evangtermine_Listview::template(
			'panels',
			$this->context(
				array(
					'events' => array( $this->event() ),
					'page'   => 3,
				)
			)
		);
		$this->assertStringNotContainsString( 'et_loadbutton', $html );
		$this->assertStringContainsString( 'et_loadprev" href="https://example.test/panels/?et_page=2"', $html );
	}

	public function test_page_two_links_back_to_the_plain_address(): void {
		$html = Evangtermine_Listview::template(
			'panels',
			$this->context(
				array(
					'events'   => array( $this->event() ),
					'page'     => 2,
					'has_next' => true,
					'more'     => array(
						'url'  => 'https://example.test/x',
						'page' => 3,
					),
				)
			)
		);
		$this->assertStringContainsString( 'et_loadprev" href="https://example.test/panels/?"', $html );
		$this->assertStringContainsString( 'href="https://example.test/panels/?et_page=3"', $html );
	}

	public function test_tiles_template_renders_the_list_items_only(): void {
		$html = Evangtermine_Listview::template( 'panels-tiles', $this->context( array( 'events' => array( $this->event() ) ) ) );
		$this->assertStringStartsWith( '<li class="pan1">', trim( $html ) );
		$this->assertStringNotContainsString( 'et_container', $html );
	}
}

/**
 * Query string of a URL.
 *
 * @param string $url URL.
 * @return string
 */
function wp_parse_url_query( $url ) {
	return (string) parse_url( $url, PHP_URL_QUERY );
}
