<?php
/**
 * Tests for the SEO output with core, Yoast SEO and Rank Math and for noindex (issues #113, #114).
 *
 * @package evangtermine
 */

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_basepage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_imageproxy.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_ical.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_jsonld.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_eventhead.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_seo.php';

class SeoTest extends Et_Test_Case {

	const URL  = 'https://example.test/veranstaltung/2026-12-13-konzert-1/';
	const BASE = 'https://example.test/veranstaltung/';

	/**
	 * Sets the values of the current event page.
	 */
	private function head( array $values = array() ): void {
		$this->set(
			Evangtermine_Seo::class,
			'head',
			array_merge(
				array(
					'title'       => 'Konzert',
					'crumb'       => isset( $values['title'] ) ? $values['title'] : 'Konzert',
					'description' => 'Musik im Advent',
					'url'         => self::URL,
					'base'        => self::BASE,
					'meta'        => array(),
					'jsonld'      => array(
						'event'      => array(
							'@type' => 'Event',
							'name'  => 'Konzert',
						),
						'breadcrumb' => array( '@type' => 'BreadcrumbList' ),
					),
				),
				$values
			)
		);
	}

	private function set( string $class_name, string $property, $value ): void {
		$reflection = new ReflectionProperty( $class_name, $property );
		if ( PHP_VERSION_ID < 80100 ) {
			$reflection->setAccessible( true );
		}
		$reflection->setValue( null, $value );
	}

	/**
	 * Makes the current request an event page that answers 200.
	 */
	private function on_event_page( string $title = 'Konzert' ): void {
		$this->set(
			Evangtermine_Eventpage::class,
			'context',
			array(
				'status' => 200,
				'event'  => array( 'title' => $title ),
			)
		);
	}

	private function plugins( array $plugins ): void {
		Filters\expectApplied( 'evangtermine_seo_plugins' )->andReturn( $plugins );
	}

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'wp_unslash' )->returnArg();
		Functions\when( 'esc_html' )->alias(
			function ( $text ) {
				return htmlspecialchars( (string) $text, ENT_QUOTES );
			}
		);
	}

	protected function tearDown(): void {
		$this->set( Evangtermine_Eventpage::class, 'context', null );
		$this->set( Evangtermine_Seo::class, 'head', null );
		$this->set( Evangtermine_Seo::class, 'has_graph', false );
		parent::tearDown();
	}

	public function test_only_unsupported_plugins_make_event_pages_noindex() {
		$this->on_event_page();
		Functions\when( 'is_singular' )->justReturn( false );
		Functions\when( 'get_post' )->justReturn( null );

		Filters\expectApplied( 'evangtermine_seo_plugins' )->andReturn(
			array(),
			array(
				'yoast'    => 'Yoast SEO',
				'rankmath' => 'Rank Math SEO',
			),
			array( 'aioseo' => 'All in One SEO' )
		);
		$this->assertFalse( Evangtermine_Seo::is_noindex() );
		$this->assertFalse( Evangtermine_Seo::is_noindex() );
		$this->assertTrue( Evangtermine_Seo::is_noindex() );
	}

	public function test_robots_formats_of_the_plugins() {
		$this->on_event_page();
		Functions\when( 'is_singular' )->justReturn( false );
		Functions\when( 'get_post' )->justReturn( null );
		$this->plugins( array( 'aioseo' => 'All in One SEO' ) );

		$this->assertSame(
			array(
				'noindex' => true,
				'follow'  => true,
			),
			Evangtermine_Seo::robots(
				array(
					'index'             => true,
					'max-image-preview' => 'large',
				)
			)
		);
		$this->assertSame(
			array(
				'index'  => 'noindex',
				'follow' => 'nofollow',
			),
			Evangtermine_Seo::robots_yoast(
				array(
					'index'  => 'index',
					'follow' => 'nofollow',
				)
			)
		);
		$this->assertSame( array( 'noindex', 'follow' ), array_values( Evangtermine_Seo::robots_values( array( 'index' => 'index' ) ) ) );
		$this->assertSame( array( 'noindex', 'nofollow' ), Evangtermine_Seo::robots_list( array( 'nofollow' ) ) );
		// A value of an unexpected type is passed on.
		$this->assertSame( 'index', Evangtermine_Seo::robots_values( 'index' ) );
	}

	public function test_an_unsupported_plugin_gets_no_second_set_of_tags() {
		$this->plugins( array( 'aioseo' => 'All in One SEO' ) );
		Functions\expect( 'add_action' )->never();
		Functions\expect( 'add_filter' )->never();
		Evangtermine_Seo::on_event_page(
			array(
				'id'    => '1',
				'title' => 'Konzert',
			),
			array( 'url' => self::URL )
		);
		$this->addToAssertionCount( 1 );
	}

	public function test_schema_graph_describes_the_event_instead_of_the_base_page() {
		$this->head();
		Functions\when( 'doing_filter' )->justReturn( true );
		$graph = Evangtermine_Seo::schema_graph(
			array(
				array(
					'@type' => 'Article',
					'@id'   => self::BASE . '#article',
				),
				array(
					'@type'         => 'WebPage',
					'@id'           => self::BASE,
					'url'           => self::BASE,
					'name'          => 'Veranstaltung',
					'datePublished' => '2026-01-01',
					'breadcrumb'    => array( '@id' => self::BASE . '#breadcrumb' ),
				),
				array(
					'@type' => 'WebSite',
					'@id'   => 'https://example.test/#website',
				),
			)
		);

		$this->assertSame( array( 0, 1, 2, 3 ), array_keys( $graph ), 'Yoast SEO needs a list' );
		$this->assertSame( array( 'WebPage', 'WebSite', 'Event', 'BreadcrumbList' ), array_column( $graph, '@type' ) );
		$this->assertSame( self::URL, $graph[0]['@id'] );
		$this->assertSame( self::URL, $graph[0]['url'] );
		$this->assertSame( 'Konzert', $graph[0]['name'] );
		$this->assertArrayNotHasKey( 'datePublished', $graph[0] );
		$this->assertSame( self::URL . '#breadcrumb', $graph[0]['breadcrumb']['@id'] );
		$this->assertSame( 'https://example.test/#website', $graph[1]['@id'] );
		$this->assertSame( self::URL . '#event', $graph[2]['@id'] );
	}

	public function test_remote_text_cannot_leave_the_script_block_of_an_seo_plugin() {
		$evil = 'x</script><script>alert(1)</script><!--';
		$this->head(
			array(
				'title'       => $evil,
				'description' => $evil,
				'jsonld'      => array(
					'event'      => array(
						'@type'    => 'Event',
						'name'     => $evil,
						'location' => array( array( 'name' => $evil ) ),
					),
					'breadcrumb' => array( 'itemListElement' => array( array( 'name' => $evil ) ) ),
				),
			)
		);
		Functions\when( 'doing_filter' )->justReturn( true );
		$graphs = array(
			Evangtermine_Seo::schema_graph( array( array( '@type' => 'WebPage' ) ) ),
		);
		foreach ( array( array( 'name' => 'a' ), array( 'item' => array( 'name' => 'a' ) ) ) as $crumb ) {
			$list     = array(
				'@type'           => 'BreadcrumbList',
				'itemListElement' => array( $crumb ),
			);
			$graphs[] = Evangtermine_Seo::schema_graph( array( $list ) );
		}
		foreach ( $graphs as $graph ) {
			$this->assertNotEmpty( $graph );
		}
		// Encoded as in Yoast SEO before 27.3.
		$json = json_encode( $graphs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$this->assertStringContainsString( 'alert(1)', $json );
		$this->assertStringContainsString( '"location"', $json, 'nested values keep their keys' );
		$this->assertStringNotContainsString( '<', $json );
	}

	public function test_a_breadcrumb_of_the_seo_plugin_is_not_doubled() {
		$this->head();
		Functions\when( 'doing_filter' )->justReturn( false );
		$graph = Evangtermine_Seo::schema_graph( array( 'crumbs' => array( '@type' => 'BreadcrumbList' ) ) );
		$this->assertSame( array( 'crumbs', 'evangtermine_event' ), array_keys( $graph ) );
	}

	public function test_breadcrumbs_end_with_the_event() {
		$this->head();
		$yoast = Evangtermine_Seo::yoast_breadcrumb(
			array(
				array(
					'url'  => 'https://example.test/',
					'text' => 'Start',
				),
				array(
					'url'  => self::BASE,
					'text' => 'Veranstaltung',
				),
			)
		);
		$this->assertSame( array( 'Start', 'Konzert' ), array_column( $yoast, 'text' ) );
		$this->assertSame( self::URL, $yoast[1]['url'] );

		$rank_math = Evangtermine_Seo::rank_math_breadcrumb( array( array( 'Start', 'https://example.test/' ), array( 'Veranstaltung', self::BASE ) ) );
		$this->assertSame( array( 'Konzert', self::URL ), $rank_math[1] );
		$this->assertCount( 2, $rank_math );
	}

	/**
	 * Schema & Structured Data for WP switches off the graph of Yoast SEO (#303): the event must not get lost.
	 */
	public function test_the_event_is_printed_if_the_seo_plugin_prints_no_graph() {
		$this->head(
			array(
				'jsonld' => array(
					'event'      => array(
						'@type' => 'Event',
						'name'  => 'Konzert',
					),
					'breadcrumb' => array(),
				),
			)
		);
		$print = static function () {
			ob_start();
			Evangtermine_Seo::print_missing_schema();
			return ob_get_clean();
		};
		Functions\when( 'doing_filter' )->justReturn( false );
		$in_head = false;
		Functions\when( 'doing_action' )->alias(
			static function () use ( &$in_head ) {
				return $in_head;
			}
		);
		$this->assertSame( 1, substr_count( $print(), '<script type="application/ld+json"' ) );

		// The graph was asked for outside the head, for example by a REST request: it is not on the page.
		Evangtermine_Seo::schema_graph( array() );
		$this->assertStringContainsString( 'Konzert', $print() );

		$in_head = true;
		Evangtermine_Seo::schema_graph( array() );
		$this->assertSame( '', $print() );
	}

	public function test_other_plugins_do_not_describe_the_base_page() {
		$removed = array();
		Functions\when( 'remove_action' )->alias(
			static function ( $hook, $callback ) use ( &$removed ) {
				$removed[] = $hook . ':' . $callback;
				return true;
			}
		);
		$method = new ReflectionMethod( Evangtermine_Seo::class, 'quiet_other_plugins' );
		if ( PHP_VERSION_ID < 80100 ) {
			$method->setAccessible( true );
		}
		$this->assertFalse( has_filter( 'jetpack_enable_open_graph' ) );
		$method->invoke( null );
		$this->assertNotFalse( has_filter( 'jetpack_enable_open_graph', '__return_false' ) );
		$this->assertNotFalse( has_filter( 'saswp_modify_breadcrumb_output', '__return_empty_array' ) );
		$this->assertSame( array( 'wp_head:jetpack_og_tags' ), $removed );
	}

	public function test_an_event_without_title_is_not_indexed() {
		Functions\when( 'is_singular' )->justReturn( false );
		$this->plugins( array( 'yoast' => 'Yoast SEO' ) );
		$this->on_event_page();
		$this->assertFalse( Evangtermine_Seo::is_noindex() );
		$this->on_event_page( '' );
		$this->assertTrue( Evangtermine_Seo::is_noindex() );
	}

	public function test_internal_events_are_not_indexed_unless_the_setting_allows_it() {
		Functions\when( 'is_singular' )->justReturn( false );
		$this->plugins( array() );
		$this->set(
			Evangtermine_Eventpage::class,
			'context',
			array(
				'status' => 200,
				'event'  => array(
					'title'    => 'Konzert',
					'internal' => true,
				),
			)
		);
		$this->assertTrue( Evangtermine_Seo::is_noindex() );
		$this->options[ Evangtermine_Seo::INTERNAL_OPTION ] = 'broken';
		$this->assertTrue( Evangtermine_Seo::is_noindex() );
		$this->options[ Evangtermine_Seo::INTERNAL_OPTION ] = 'index';
		$this->assertFalse( Evangtermine_Seo::is_noindex() );
	}

	public function test_a_title_with_markup_is_text_in_the_breadcrumb_and_in_the_structured_data() {
		$title = 'Kaffee & Kuchen <img src=x onerror=alert(1)>';
		$this->head( array( 'title' => $title ) );
		$links = Evangtermine_Seo::yoast_breadcrumb(
			array(
				array(
					'url'  => self::BASE,
					'text' => 'Veranstaltung',
				),
			)
		);
		$this->assertStringNotContainsString( '<', $links[0]['text'] );
		$this->assertStringContainsString( '&amp;', $links[0]['text'] );

		Functions\when( 'doing_filter' )->justReturn( false );
		$graph = Evangtermine_Seo::schema_graph(
			array(
				'yoast'        => array(
					'@type'           => 'BreadcrumbList',
					'itemListElement' => array( array( 'name' => 'Start' ), array( 'name' => 'Kaffee &amp; Kuchen' ) ),
				),
				'rank_math'    => array(
					'@type'           => 'BreadcrumbList',
					'itemListElement' => array( array( 'item' => array( 'name' => 'x' ) ) ),
				),
				'primaryImage' => array( '@type' => 'ImageObject' ),
				'image'        => array(
					'@type' => 'ImageObject',
					'@id'   => self::BASE . '#primaryimage',
				),
			)
		);
		$this->assertSame( 'Start', $graph['yoast']['itemListElement'][0]['name'] );
		$text = 'Kaffee & Kuchen &lt;img src=x onerror=alert(1)&gt;';
		$this->assertSame( $text, $graph['yoast']['itemListElement'][1]['name'] );
		$this->assertSame( $text, $graph['rank_math']['itemListElement'][0]['item']['name'] );
		$this->assertArrayNotHasKey( 'primaryImage', $graph );
		$this->assertArrayNotHasKey( 'image', $graph );
	}

	public function test_the_images_and_dates_of_the_base_page_are_removed() {
		$this->head();
		$presentation = (object) array(
			'open_graph_images'                 => array( 'base.jpg' ),
			'open_graph_article_published_time' => 'x',
			'open_graph_article_modified_time'  => 'x',
		);
		Evangtermine_Seo::yoast_presentation( $presentation );
		$this->assertSame( array(), $presentation->open_graph_images );
		$this->assertSame( '', $presentation->open_graph_article_modified_time );
	}
}
