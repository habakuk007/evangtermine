<?php
/**
 * Tests for the sets of addresses and the sitemap plugins (issue #210).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_basepage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_seo.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_sitemapseo.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_sitemapgenerator.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_sitemapfeed.php';

if ( ! class_exists( 'WP_Sitemaps_Provider' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- Stand-in for the WordPress class.
	abstract class WP_Sitemaps_Provider {
		protected $name        = '';
		protected $object_type = '';
	}
}
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_sitemapcore.php';

/**
 * Stand-in for the generator of XML Sitemap Generator for Google.
 */
// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test double.
class Et_Test_Sitemap_Generator {
	public $limit    = 1000;
	public $sitemaps = array();
	public $urls     = array();

	public function get_entries_per_page() {
		return $this->limit;
	}

	public function add_sitemap( $type, $params = '', $last_mod = 0 ) {
		$this->sitemaps[] = array( $type, $params, $last_mod );
	}

	public function add_url( $loc, $last_mod = 0, $change_freq = 'monthly', $priority = 0.5, $post_id = 0 ) {
		$this->urls[] = array( $loc, $last_mod, $change_freq );
	}
}

// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test double.
class SitemapPluginsTest extends Et_Test_Case {

	/**
	 * Sets of the class before the test.
	 *
	 * @var array
	 */
	private $sets;

	/**
	 * Query variable `feed` of the request.
	 *
	 * @var string
	 */
	private $feed = '';

	/**
	 * Limit of the site for the entries per file.
	 *
	 * @var int
	 */
	private $limit = 2000;

	/**
	 * Active SEO plugins.
	 *
	 * @var string[]
	 */
	private $seo_plugins = array();

	protected function setUp(): void {
		parent::setUp();
		$this->options = array(
			'evangtermine_mode'                => 'json',
			'vid'                              => '952',
			'permalink_structure'              => '/%postname%/',
			Evangtermine_Basepage::OPTION_PAGE => 7,
		);
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				if ( 'evangtermine_seo_plugins' === $hook ) {
					return $this->seo_plugins;
				}
				return 'evangtermine_event_pages_enabled' === $hook ? true : $value;
			}
		);
		Functions\when( 'absint' )->alias(
			function ( $value ) {
				return abs( (int) $value );
			}
		);
		Functions\when( 'esc_html' )->returnArg();
		Functions\when( 'is_admin' )->justReturn( false );
		Functions\when( 'get_post' )->justReturn( new WP_Post() );
		Functions\when( 'get_query_var' )->alias(
			function () {
				return $this->feed;
			}
		);
		Functions\when( 'wp_sitemaps_get_max_urls' )->alias(
			function () {
				return $this->limit;
			}
		);
		$this->feed  = '';
		$this->limit = 2000;
		$this->sets  = $this->sets_property()->getValue();
		// Two sets with their own last change: three events and one page of a series.
		$this->sets_property()->setValue(
			null,
			array(
				'events' => function () {
					return array( $this->url( 'e1', 100 ), $this->url( 'e2', 300 ), $this->url( 'e3', 0 ) );
				},
				'series' => function () {
					return array( $this->url( 's1', 500 ) );
				},
			)
		);
	}

	protected function tearDown(): void {
		$this->sets_property()->setValue( null, $this->sets );
		unset( $GLOBALS['et_test_xmlsf'] );
		parent::tearDown();
	}

	private function sets_property(): ReflectionProperty {
		$property = new ReflectionProperty( Evangtermine_Sitemap::class, 'sets' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		return $property;
	}

	private function url( string $name, int $time ): array {
		return array(
			'loc'  => 'https://example.test/termine/' . $name . '/',
			'time' => $time,
		);
	}

	/**
	 * XML Sitemap & Google News is active with one of its two servers.
	 */
	private function activate_feed_plugin( string $server ): void {
		$GLOBALS['et_test_xmlsf'] = (object) array( 'sitemap' => new Et_Test_Sitemap_Server( $server ) );
		if ( ! function_exists( 'xmlsf' ) ) {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- Stand-in for the function of the plugin; null while it is not active.
			eval( 'function xmlsf() { return isset( $GLOBALS["et_test_xmlsf"] ) ? $GLOBALS["et_test_xmlsf"] : null; }' );
		}
	}

	public function test_the_plugin_itself_has_the_sets_of_events_and_series(): void {
		$this->assertSame( array( 'events', 'series' ), array_keys( $this->sets ) );
		$this->assertTrue( is_callable( $this->sets['events'] ) );
		$this->assertTrue( is_callable( $this->sets['series'] ) );
	}

	public function test_files_are_split_per_set(): void {
		$this->assertSame(
			array(
				array(
					'type' => 'evangtermine-events',
					'page' => 1,
					'time' => 300,
				),
				array(
					'type' => 'evangtermine-events',
					'page' => 2,
					'time' => 0,
				),
				array(
					'type' => 'evangtermine-series',
					'page' => 1,
					'time' => 500,
				),
			),
			Evangtermine_Sitemap::files( 2 )
		);
		$this->assertSame( array( $this->url( 'e3', 0 ) ), Evangtermine_Sitemap::file_urls( 'events', 2, 2 ) );
		$this->assertSame( array(), Evangtermine_Sitemap::file_urls( 'other', 1, 2 ) );
		$this->assertSame( array(), Evangtermine_Sitemap::file_urls( 'events', PHP_INT_MAX, 2000 ), 'A huge number is no error.' );
		$this->assertSame( 2000, Evangtermine_Sitemap::per_file( 50000 ) );
		$this->assertSame( 1, Evangtermine_Sitemap::per_file( 0 ) );
		$this->assertSame( 'series', Evangtermine_Sitemap::key_of( 'evangtermine-series' ) );
		$this->assertSame( '', Evangtermine_Sitemap::key_of( 'series' ) );
	}

	public function test_core_has_one_sitemap_per_set(): void {
		$provider = new Evangtermine_Sitemapcore();
		$this->assertSame( array( 'events', 'series' ), array_keys( $provider->get_object_subtypes() ) );
		$this->assertSame( 1, $provider->get_max_num_pages( 'events' ) );
		$this->limit = 2;
		$this->assertSame( 2, $provider->get_max_num_pages( 'events' ) );
		$this->assertSame( 1, $provider->get_max_num_pages( 'series' ) );
		$this->assertSame( 0, $provider->get_max_num_pages( 'other' ) );
		$this->assertSame( array( array( 'loc' => 'https://example.test/termine/e3/' ) ), $provider->get_url_list( 2, 'events' ) );
		$this->assertSame(
			array(
				array(
					'loc'     => 'https://example.test/termine/s1/',
					'lastmod' => '1970-01-01T00:08:20+00:00',
				),
			),
			$provider->get_url_list( 1, 'series' )
		);
		$this->assertSame( array(), $provider->get_url_list( 1 ) );
	}

	public function test_seo_plugins_have_one_sitemap_per_set(): void {
		$provider = new Evangtermine_Sitemapseo(
			function ( $file ) {
				return $file;
			}
		);
		$this->assertTrue( $provider->handles_type( 'evangtermine-series' ) );
		$this->assertSame( array( 'evangtermine-events-sitemap.xml', 'evangtermine-series-sitemap.xml' ), array_column( $provider->get_index_links( 1000 ), 'loc' ) );
		$this->assertSame( array( 'https://example.test/termine/s1/' ), array_column( $provider->get_sitemap_links( 'evangtermine-series', 1000, 1 ), 'loc' ) );
	}

	public function test_generator_index_and_files(): void {
		$generator        = new Et_Test_Sitemap_Generator();
		$generator->limit = 2;
		Evangtermine_Sitemapgenerator::add_files( $generator );
		$this->assertSame(
			array(
				array( 'pt', 'evangtermine-events-sitemap', 300 ),
				array( 'pt', 'evangtermine-events-sitemap2', 0 ),
				array( 'pt', 'evangtermine-series-sitemap', 500 ),
			),
			$generator->sitemaps
		);

		// The parameters of a request, and those of the test mode of the plugin.
		foreach ( array( 'evangtermine-events-p1-2023-11', 'evangtermine-events-sitemap' ) as $params ) {
			$generator->urls = array();
			Evangtermine_Sitemapgenerator::add_urls( $generator, 'pt', $params );
			$this->assertSame( array( array( 'https://example.test/termine/e1/', 100, '' ), array( 'https://example.test/termine/e2/', 300, '' ) ), $generator->urls, $params );
		}
		foreach ( array( 'evangtermine-events-p2-2023-11', 'evangtermine-events-sitemap2' ) as $params ) {
			$generator->urls = array();
			Evangtermine_Sitemapgenerator::add_urls( $generator, 'pt', $params );
			$this->assertSame( array( 'https://example.test/termine/e3/' ), array_column( $generator->urls, 0 ), $params );
		}
	}

	public function test_generator_leaves_other_files_alone(): void {
		$generator = new Et_Test_Sitemap_Generator();
		foreach ( array( array( 'pt', 'page-p1-2023-11' ), array( 'pt', 'evangtermine-other-p1-2023-11' ), array( 'misc', null ), array( 'tax', 'evangtermine-events-1' ), array( 'pt', '' ) ) as $request ) {
			Evangtermine_Sitemapgenerator::add_urls( $generator, $request[0], $request[1] );
		}
		$this->assertSame( array(), $generator->urls );
		// Another object than expected, for example after a change of the plugin.
		Evangtermine_Sitemapgenerator::add_files( null );
		Evangtermine_Sitemapgenerator::add_urls( new stdClass(), 'pt', 'evangtermine-events-p1-2023-11' );
	}

	public function test_feed_plugin_prints_the_files_of_its_own_sitemap(): void {
		$this->activate_feed_plugin( 'plugin' );
		$this->assertTrue( Evangtermine_Sitemapfeed::replaces_core() );
		$this->limit = 2;
		ob_start();
		Evangtermine_Sitemapfeed::print_files();
		$this->assertSame(
			"<sitemap><loc>https://example.test/sitemap-custom-evangtermine-events.xml</loc><lastmod>1970-01-01T00:05:00+00:00</lastmod></sitemap>\n"
			. "<sitemap><loc>https://example.test/sitemap-custom-evangtermine-events-2.xml</loc></sitemap>\n"
			. "<sitemap><loc>https://example.test/sitemap-custom-evangtermine-series.xml</loc><lastmod>1970-01-01T00:08:20+00:00</lastmod></sitemap>\n",
			ob_get_clean()
		);

		$own        = array( array( 'https://example.test/own/', '0.5' ) );
		$this->feed = 'sitemap-custom-evangtermine-events-2';
		$this->assertSame( array( array( 'https://example.test/termine/e3/', '', 0 ) ), Evangtermine_Sitemapfeed::custom_urls( $own ) );
		$this->feed = 'sitemap-custom-evangtermine-series';
		$this->assertSame( array( array( 'https://example.test/termine/s1/', '', 500 ) ), Evangtermine_Sitemapfeed::custom_urls( $own ) );
		// The index and the file with the additional addresses of the site.
		foreach ( array( '', 'sitemap', 'sitemap-custom', 'sitemap-custom-other', 'sitemap-posttype-page' ) as $feed ) {
			$this->feed = $feed;
			$this->assertSame( $own, Evangtermine_Sitemapfeed::custom_urls( $own ), $feed );
		}
	}

	public function test_feed_plugin_with_the_sitemap_of_core_gets_nothing_more(): void {
		$this->activate_feed_plugin( 'core' );
		$this->assertFalse( Evangtermine_Sitemapfeed::replaces_core() );
		ob_start();
		Evangtermine_Sitemapfeed::print_files();
		$this->assertSame( '', ob_get_clean() );
		$this->feed = 'sitemap-custom-evangtermine-events';
		$this->assertSame( '', Evangtermine_Sitemapfeed::custom_urls( '' ) );
	}

	public function test_core_provider_is_not_registered_if_core_is_replaced(): void {
		$this->activate_feed_plugin( 'plugin' );
		Functions\expect( 'wp_register_sitemap_provider' )->never();
		Evangtermine_Sitemap::register_provider();
		$this->addToAssertionCount( 1 );
	}

	public function test_last_change_only_for_own_entries(): void {
		ob_start();
		Evangtermine_Sitemapfeed::print_lastmod( 'custom', array( 'https://example.test/a/', '', 300 ) );
		Evangtermine_Sitemapfeed::print_lastmod( 'custom', array( 'https://example.test/a/', '', 0 ) );
		Evangtermine_Sitemapfeed::print_lastmod( 'custom', array( 'https://example.test/own/', '0.5' ) );
		Evangtermine_Sitemapfeed::print_lastmod( 'custom', 'https://example.test/own/' );
		Evangtermine_Sitemapfeed::print_lastmod( 'post_type', (object) array( 'ID' => 3 ) );
		$this->assertSame( '<lastmod>1970-01-01T00:05:00+00:00</lastmod>', ob_get_clean() );
	}

	public function test_nothing_is_listed_with_an_unsupported_seo_plugin(): void {
		// The pages are noindex then, also those of a set that does not check this itself.
		$this->seo_plugins = array( 'aioseo' => 'All in One SEO' );
		$this->assertSame( array(), Evangtermine_Sitemap::files( 2000 ) );
		$core = new Evangtermine_Sitemapcore();
		$this->assertSame( 0, $core->get_max_num_pages( 'series' ) );

		$generator = new Et_Test_Sitemap_Generator();
		Evangtermine_Sitemapgenerator::add_files( $generator );
		Evangtermine_Sitemapgenerator::add_urls( $generator, 'pt', 'evangtermine-series-p1-2023-11' );
		$this->assertSame( array(), $generator->sitemaps );
		$this->assertSame( array(), $generator->urls );

		$this->activate_feed_plugin( 'plugin' );
		$this->feed = 'sitemap-custom-evangtermine-series';
		ob_start();
		Evangtermine_Sitemapfeed::print_files();
		$this->assertSame( '', ob_get_clean() );
		$this->assertSame( array(), Evangtermine_Sitemapfeed::custom_urls( array() ) );
	}

	public function test_the_base_page_is_left_out(): void {
		$url = 'https://example.test/termine/';
		$this->assertSame( '', Evangtermine_Sitemapgenerator::exclude_page( $url, (object) array( 'ID' => '7' ) ) );
		$this->assertSame( $url, Evangtermine_Sitemapgenerator::exclude_page( $url, (object) array( 'ID' => '8' ) ) );
		$this->assertTrue( Evangtermine_Sitemapfeed::exclude_page( '', 7 ) );
		$this->assertSame( '', Evangtermine_Sitemapfeed::exclude_page( '', 8 ) );
		$this->assertSame( '1', Evangtermine_Sitemapfeed::exclude_page( '1', 8 ) );
	}
}

/**
 * Stand-in for the sitemap server of XML Sitemap & Google News.
 */
// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test double.
class Et_Test_Sitemap_Server {
	public $server_type;

	public function __construct( $type ) {
		$this->server_type = $type;
	}

	public function get_sitemap_url( $sitemap = 'index', $args = array() ) {
		return 'https://example.test/sitemap-' . $sitemap . '-' . $args['type'] . '.xml';
	}
}
