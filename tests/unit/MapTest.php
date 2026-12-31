<?php
/**
 * Tests for the map of the place that loads after a click (issue #128).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_ical.php';
require_once ET_BASE_PATH . '/application/views/class.evangtermine_eventdetail.php';
require_once ET_BASE_PATH . '/application/views/class.evangtermine_map.php';

class MapTest extends Et_Test_Case {

	const PLACE = array(
		'name' => 'Kirche "St. <b>Anna</b>"',
		'lat'  => '48.333697',
		'lng'  => '10.901513',
	);

	/**
	 * Values of the filters, by name.
	 *
	 * @var array
	 */
	private $filters = array();

	/**
	 * Data for the script.
	 *
	 * @var array
	 */
	private $script = array();

	protected function setUp(): void {
		parent::setUp();
		$this->filters = array();
		$this->script  = array();
		Functions\when( 'esc_html' )->alias(
			function ( $value ) {
				return htmlspecialchars( (string) $value, ENT_QUOTES );
			}
		);
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				return array_key_exists( $hook, $this->filters ) ? $this->filters[ $hook ] : $value;
			}
		);
		if ( ! function_exists( 'wp_kses' ) ) {
			$dir  = getenv( 'WP_CORE_DIR' );
			$file = $dir ? rtrim( $dir, '/\\' ) . '/wp-includes/kses.php' : '';
			if ( '' === $file || ! is_readable( $file ) ) {
				$this->markTestSkipped( 'Set WP_CORE_DIR to a WordPress directory to run the template tests.' );
			}
			require_once $file;
		}
		// Used by wp_kses().
		Functions\when( 'wp_allowed_protocols' )->justReturn( array( 'http', 'https' ) );
	}

	public function test_placeholder_says_what_happens_and_has_no_address(): void {
		$html = Evangtermine_Map::placeholder( self::PLACE, '8160643' );
		$this->assertStringContainsString( 'data-et-map="48.333697,10.901513"', $html );
		$this->assertStringContainsString( 'data-et-map-label="Map: Kirche &quot;St. &lt;b&gt;Anna&lt;/b&gt;&quot;"', $html );
		$this->assertStringContainsString( 'loaded from OpenStreetMap. OpenStreetMap then receives your IP address.', $html );
		$this->assertStringContainsString( '<button type="button" class="et_map_button" aria-describedby="et_map_note_8160643">Show map</button>', $html );
		$this->assertStringNotContainsString( 'http', $html );
		$this->assertStringNotContainsString( '<img', $html );
	}

	public function test_place_without_a_name(): void {
		$this->assertStringContainsString( 'data-et-map-label="Map"', Evangtermine_Map::placeholder( array_merge( self::PLACE, array( 'name' => '' ) ), '1' ) );
	}

	/**
	 * @dataProvider unusable_coordinates
	 * @param array $values Coordinates.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'unusable_coordinates' )]
	public function test_no_placeholder_without_valid_coordinates( array $values ): void {
		$place = array_diff_key( self::PLACE, array_flip( array( 'lat', 'lng' ) ) );
		$this->assertSame( '', Evangtermine_Map::placeholder( array_merge( $place, $values ), '1' ) );
	}

	public static function unusable_coordinates(): array {
		$pair = static function ( $lat, $lng ) {
			return array(
				array(
					'lat' => $lat,
					'lng' => $lng,
				),
			);
		};
		return array(
			'missing'       => array( array() ),
			'one missing'   => array( array( 'lat' => '48.1' ) ),
			'empty'         => $pair( '', '' ),
			'zero'          => $pair( '0', '0' ),
			'latitude zero' => $pair( '0.000000', '11.5' ),
			'length zero'   => $pair( '48.1', '0' ),
			'text'          => $pair( '48.1"><script>', '11.5' ),
			'out of range'  => $pair( '91', '11.5' ),
		);
	}

	public function test_switched_off_and_on_amp_pages(): void {
		$this->options = array( 'evangtermine_map' => '0' );
		$this->assertSame( '', Evangtermine_Map::placeholder( self::PLACE, '1' ) );
		Functions\expect( 'wp_enqueue_script' )->never();
		Evangtermine_Map::enqueue();

		$this->options = array( 'evangtermine_map' => '1' );
		$this->filters = array( 'evangtermine_is_amp' => true );
		$this->assertSame( '', Evangtermine_Map::placeholder( self::PLACE, '1' ) );
		Evangtermine_Map::enqueue();
	}

	/**
	 * Calls enqueue() twice and keeps the data for the script.
	 *
	 * @return int How often the script was enqueued.
	 */
	private function enqueue(): int {
		$enqueued = 0;
		Functions\when( 'wp_script_is' )->alias(
			function () use ( &$enqueued ) {
				return $enqueued > 0;
			}
		);
		Functions\when( 'wp_enqueue_script' )->alias(
			function () use ( &$enqueued ) {
				++$enqueued;
			}
		);
		Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
		Functions\when( 'wp_add_inline_script' )->alias(
			function ( $handle, $code ) {
				$this->script = json_decode( substr( $code, strlen( 'var etMapL10n = ' ), -1 ), true );
			}
		);
		Evangtermine_Map::enqueue();
		Evangtermine_Map::enqueue();
		return $enqueued;
	}

	public function test_script_gets_the_addresses_and_only_once(): void {
		$this->assertSame( 1, $this->enqueue() );
		// The usage policy of OpenStreetMap asks for this address and a visible attribution with a link.
		$this->assertSame( 'https://tile.openstreetmap.org/{z}/{x}/{y}.png', $this->script['tiles'] );
		$this->assertSame( '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>', $this->script['attribution'] );
		$this->assertSame( 19, $this->script['maxZoom'] );
		$this->assertSame( 'https://example.test/wp-content/plugins/evangtermine/assets/leaflet-1.9.4/', $this->script['library'] );
	}

	public function test_bundled_library_is_complete(): void {
		$dir = ET_BASE_PATH . '/assets/' . Evangtermine_Map::LIBRARY . '/';
		foreach ( array( 'leaflet.js', 'leaflet.css', 'LICENSE', 'images/marker-icon.png', 'images/marker-icon-2x.png', 'images/marker-shadow.png' ) as $file ) {
			$this->assertFileExists( $dir . $file );
		}
	}

	public function test_another_tile_server(): void {
		$this->filters = array(
			'evangtermine_map_tiles' => array(
				'url'         => 'https://tiles.example.org/{z}/{x}/{y}.png',
				'provider'    => 'Example & Co',
				'attribution' => '<a href="https://example.org" onclick="x()">Example</a><script>x</script> &lt;img src=x&gt;',
				'max_zoom'    => '17',
			),
		);
		$this->enqueue();
		$this->assertSame( 'https://tiles.example.org/{z}/{x}/{y}.png', $this->script['tiles'] );
		$this->assertSame( '<a href="https://example.org">Example</a>x &lt;img src=x&gt;', $this->script['attribution'] );
		$this->assertSame( 17, $this->script['maxZoom'] );
		$this->assertStringContainsString( 'loaded from Example &amp; Co. Example &amp; Co then receives', Evangtermine_Map::placeholder( self::PLACE, '1' ) );
	}

	public function test_only_another_address_does_not_name_openstreetmap(): void {
		$this->filters = array( 'evangtermine_map_tiles' => array( 'url' => 'https://{s}.tiles.example.org/{z}/{x}/{y}.png' ) );
		$this->assertStringContainsString( 'loaded from tiles.example.org. tiles.example.org then receives', Evangtermine_Map::placeholder( self::PLACE, '1' ) );
	}

	/**
	 * @dataProvider wrong_addresses
	 * @param mixed $value Value of the filter.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'wrong_addresses' )]
	public function test_wrong_address_shows_no_map( $value ): void {
		$this->filters = array( 'evangtermine_map_tiles' => $value );
		$this->assertSame( array(), Evangtermine_Map::tiles() );
		$this->assertSame( '', Evangtermine_Map::placeholder( self::PLACE, '1' ) );
	}

	public static function wrong_addresses(): array {
		return array(
			'no array'     => array( false ),
			'empty'        => array( array( 'url' => '' ) ),
			'no text'      => array( array( 'url' => array() ) ),
			'http'         => array( array( 'url' => 'http://tiles.example.org/{z}/{x}/{y}.png' ) ),
			'script'       => array( array( 'url' => 'javascript:alert(1)//{z}/{x}/{y}' ) ),
			'placeholders' => array( array( 'url' => 'https://tiles.example.org/{z}/{x}.png' ) ),
		);
	}
}
