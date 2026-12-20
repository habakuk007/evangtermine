<?php
/**
 * Tests for the image proxy (issue #121): host allowlist, content type and size checks, storage, clean-up.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_imageproxy.php';

class ImageproxyTest extends Et_Test_Case {

	const PNG  = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
	const WEBP = 'UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==';
	const JPEG = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';
	const DAY  = 86400;

	private $dir;
	private $transients;
	private $requests;
	private $response;

	protected function setUp(): void {
		parent::setUp();
		Evangtermine_Imageproxy::resetRequestState();
		$this->dir        = sys_get_temp_dir() . '/et-img-test-' . uniqid();
		$this->transients = array();
		$this->requests   = array();
		$this->response   = array(
			'code' => 200,
			'body' => base64_decode( self::PNG ),
		);

		mkdir( $this->dir );
		Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
		Functions\when( 'wp_upload_dir' )->alias(
			function () {
				return array(
					'basedir' => $this->dir,
					'baseurl' => 'https://example.test/wp-content/uploads',
					'error'   => false,
				);
			}
		);
		Functions\when( 'wp_mkdir_p' )->alias(
			function ( $path ) {
				return is_dir( $path ) || mkdir( $path, 0777, true );
			}
		);
		Functions\when( 'wp_delete_file' )->alias(
			function ( $file ) {
				unlink( $file );
			}
		);
		Functions\when( 'get_transient' )->alias(
			function ( $name ) {
				return $this->transients[ $name ] ?? false;
			}
		);
		Functions\when( 'set_transient' )->alias(
			function ( $name, $value ) {
				$this->transients[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'is_wp_error' )->alias(
			function ( $thing ) {
				return $thing instanceof WP_Error;
			}
		);
		Functions\when( 'wp_remote_get' )->alias(
			function ( $url, $args ) {
				$this->requests[] = array( $url, $args );
				return $this->response;
			}
		);
		Functions\when( 'wp_remote_retrieve_response_code' )->alias(
			function ( $response ) {
				return $response['code'];
			}
		);
		Functions\when( 'wp_remote_retrieve_body' )->alias(
			function ( $response ) {
				return $response['body'];
			}
		);
	}

	protected function tearDown(): void {
		$folder = $this->dir . '/evangtermine';
		if ( is_dir( $folder ) ) {
			foreach ( scandir( $folder ) as $name ) {
				if ( is_file( $folder . '/' . $name ) ) {
					unlink( $folder . '/' . $name );
				}
			}
			rmdir( $folder );
		}
		rmdir( $this->dir );
		parent::tearDown();
	}

	public function test_default_host_allows_calendar_host_and_bavarian_image_host_only() {
		$hosts = Evangtermine_Imageproxy::getAllowedHosts();
		$this->assertContains( 'www.evangelische-termine.de', $hosts );
		$this->assertContains( 'et-live.obsv3.de-global-1.spacenet.cloud', $hosts );
		$this->assertNotContains( 'evil.example', $hosts );
	}

	public function test_extra_image_host_is_not_allowed_for_other_calendar_hosts() {
		$this->options = array( 'ethost' => 'termine.ekir.de' );
		$hosts         = Evangtermine_Imageproxy::getAllowedHosts();
		$this->assertContains( 'termine.ekir.de', $hosts );
		$this->assertNotContains( 'et-live.obsv3.de-global-1.spacenet.cloud', $hosts );
	}

	public function test_no_allowed_hosts_for_a_rejected_setting() {
		$this->options = array( 'ethost' => '127.0.0.1' );
		$this->assertSame( array(), Evangtermine_Imageproxy::getAllowedHosts() );
	}

	/**
	 * @dataProvider rejected_urls
	 */
	public function test_rejects_url( $url ) {
		$this->assertFalse( Evangtermine_Imageproxy::isAllowedUrl( $url ) );
		$this->assertSame( '', Evangtermine_Imageproxy::getUrl( $url ) );
		$this->assertSame( array(), $this->requests );
	}

	public static function rejected_urls() {
		return array(
			'other host'        => array( 'https://evil.example/a.jpg' ),
			'look-alike suffix' => array( 'https://www.evangelische-termine.de.evil.example/a.jpg' ),
			'look-alike prefix' => array( 'https://evil-www.evangelische-termine.de/a.jpg' ),
			'userinfo trick'    => array( 'https://www.evangelische-termine.de@evil.example/a.jpg' ),
			'credentials'       => array( 'https://user:pw@www.evangelische-termine.de/a.jpg' ),
			'http'              => array( 'http://www.evangelische-termine.de/a.jpg' ),
			'protocol-relative' => array( '//www.evangelische-termine.de/a.jpg' ),
			'port'              => array( 'https://www.evangelische-termine.de:8443/a.jpg' ),
			'file scheme'       => array( 'file:///etc/passwd' ),
			'ip address'        => array( 'https://127.0.0.1/a.jpg' ),
			'empty'             => array( '' ),
		);
	}

	public function test_accepts_allowed_hosts() {
		$this->assertTrue( Evangtermine_Imageproxy::isAllowedUrl( 'https://www.evangelische-termine.de/media/a.jpg' ) );
		$this->assertTrue( Evangtermine_Imageproxy::isAllowedUrl( 'https://ET-LIVE.obsv3.de-global-1.spacenet.cloud/a.png' ) );
	}

	public function test_detects_type_from_content() {
		$this->assertSame( 'png', Evangtermine_Imageproxy::detectType( base64_decode( self::PNG ) ) );
		$this->assertSame( 'webp', Evangtermine_Imageproxy::detectType( base64_decode( self::WEBP ) ) );
		$this->assertSame( 'jpg', Evangtermine_Imageproxy::detectType( base64_decode( self::JPEG ) ) );
	}

	/**
	 * @dataProvider rejected_content
	 */
	public function test_rejects_other_content( $body ) {
		$this->assertNull( Evangtermine_Imageproxy::validate( $body ) );
	}

	public static function rejected_content() {
		return array(
			'svg'            => array( '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>' ),
			'svg with xml'   => array( '<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"/>' ),
			'html'           => array( '<html><body>x</body></html>' ),
			'php'            => array( '<?php echo 1;' ),
			'gif'            => array( 'GIF89a' . str_repeat( "\0", 20 ) ),
			'png magic only' => array( "\x89PNG\r\n\x1a\n" . str_repeat( 'x', 30 ) ),
			'empty'          => array( '' ),
		);
	}

	public function test_rejects_oversized_file() {
		$body = base64_decode( self::PNG ) . str_repeat( "\0", Evangtermine_Imageproxy::MAX_BYTES );
		$this->assertNull( Evangtermine_Imageproxy::validate( $body ) );
	}

	public function test_downloads_once_and_serves_from_the_own_domain() {
		$remote = 'https://www.evangelische-termine.de/media/a.jpg';
		$url    = Evangtermine_Imageproxy::getUrl( $remote );

		// The extension comes from the content, not from the remote name.
		$this->assertSame( 'https://example.test/wp-content/uploads/evangtermine/' . sha1( $remote ) . '.png', $url );
		$this->assertFileExists( $this->dir . '/evangtermine/' . sha1( $remote ) . '.png' );
		$this->assertCount( 1, $this->requests );

		$args = $this->requests[0][1];
		$this->assertTrue( $args['reject_unsafe_urls'] );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertGreaterThan( Evangtermine_Imageproxy::MAX_BYTES, $args['limit_response_size'] );

		// Second call: from disk.
		$this->assertSame( $url, Evangtermine_Imageproxy::getUrl( $remote ) );
		$this->assertCount( 1, $this->requests );
	}

	public function test_folder_is_protected() {
		Evangtermine_Imageproxy::getUrl( 'https://www.evangelische-termine.de/media/a.jpg' );
		$this->assertFileExists( $this->dir . '/evangtermine/index.php' );
		$htaccess = file_get_contents( $this->dir . '/evangtermine/.htaccess' );
		$this->assertStringContainsString( 'Options -Indexes', $htaccess );
		$this->assertStringContainsString( 'nosniff', $htaccess );
		$this->assertStringContainsString( 'php', $htaccess );
		$this->assertFileExists( $this->dir . '/evangtermine/web.config' );
	}

	/**
	 * @dataProvider failing_responses
	 */
	public function test_failed_download_stores_nothing_and_is_not_retried( $response ) {
		$this->response = $response;
		$remote         = 'https://www.evangelische-termine.de/media/a.jpg';
		$this->assertSame( '', Evangtermine_Imageproxy::getUrl( $remote ) );
		$this->assertSame( array(), glob( $this->dir . '/evangtermine/*.{jpg,png,webp,tmp}', GLOB_BRACE ) );

		$this->assertSame( '', Evangtermine_Imageproxy::getUrl( $remote ) );
		$this->assertCount( 1, $this->requests );
	}

	public static function failing_responses() {
		return array(
			'redirect'  => array(
				array(
					'code' => 302,
					'body' => '',
				),
			),
			'not found' => array(
				array(
					'code' => 404,
					'body' => 'x',
				),
			),
			'svg'       => array(
				array(
					'code' => 200,
					'body' => '<svg xmlns="http://www.w3.org/2000/svg"/>',
				),
			),
			'too large' => array(
				array(
					'code' => 200,
					'body' => "\x89PNG\r\n\x1a\n" . str_repeat( 'x', Evangtermine_Imageproxy::MAX_BYTES + 1 ),
				),
			),
			'error'     => array( new WP_Error() ),
		);
	}

	public function test_limits_downloads_per_request() {
		for ( $i = 0; $i < 10; $i++ ) {
			Evangtermine_Imageproxy::getUrl( 'https://www.evangelische-termine.de/media/' . $i . '.jpg' );
		}
		$this->assertCount( Evangtermine_Imageproxy::MAX_DOWNLOADS_PER_REQUEST, $this->requests );
	}

	public function test_variant_skips_rejected_host_and_falls_back() {
		$image = array(
			'url'       => 'https://www.evangelische-termine.de/media/scaled.jpg',
			'thumbnail' => 'https://evil.example/thumb.jpg',
			'big'       => '',
			'square'    => '',
		);
		// The thumbnail host is not allowed: nothing is requested from it, the next variant is used.
		$this->assertStringContainsString( sha1( $image['url'] ), Evangtermine_Imageproxy::getUrlForVariant( $image, 'thumbnail' ) );
		$this->assertSame( array( $image['url'] ), array_column( $this->requests, 0 ) );

		// Only a rejected variant: no image and no request.
		$this->requests = array();
		$this->assertSame( '', Evangtermine_Imageproxy::getUrlForVariant( array( 'thumbnail' => 'https://evil.example/t.jpg' ), 'thumbnail' ) );
		$this->assertSame( array(), $this->requests );
	}

	public function test_extra_image_host_applies_to_the_calendar_host_without_www() {
		$this->options = array( 'ethost' => 'evangelische-termine.de' );
		$this->assertContains( 'et-live.obsv3.de-global-1.spacenet.cloud', Evangtermine_Imageproxy::getAllowedHosts() );
	}

	public function test_get_image_keeps_credits_and_falls_back_to_title_for_alt() {
		$image  = array(
			'url'       => '',
			'copyright' => '© Foto Müller',
			'license'   => 'CC BY 4.0',
			'alt'       => '',
		);
		$result = Evangtermine_Imageproxy::getImage( $image, 'scaled', 'Konzert' );
		$this->assertSame( '', $result['url'] );
		$this->assertSame( '© Foto Müller', $result['copyright'] );
		$this->assertSame( 'CC BY 4.0', $result['license'] );
		$this->assertSame( 'Konzert', $result['alt'] );

		$image['alt'] = 'Chor auf der Bühne';
		$result       = Evangtermine_Imageproxy::getImage( $image, 'scaled', 'Konzert' );
		$this->assertSame( 'Chor auf der Bühne', $result['alt'] );
	}

	public function test_cleanup_deletes_only_old_image_files() {
		$dir = $this->dir . '/evangtermine';
		mkdir( $dir );
		$old     = $dir . '/' . str_repeat( 'a', 40 ) . '.png';
		$fresh   = $dir . '/' . str_repeat( 'b', 40 ) . '.jpg';
		$tmp     = $dir . '/' . str_repeat( 'c', 40 ) . '.1a2b3c4d.tmp';
		$other   = $dir . '/index.php';
		$foreign = $dir . '/readme.png';
		foreach ( array( $old, $fresh, $tmp, $other, $foreign ) as $file ) {
			file_put_contents( $file, 'x' );
		}
		touch( $old, time() - 31 * self::DAY );
		touch( $tmp, time() - 2 * self::DAY );
		touch( $other, time() - 100 * self::DAY );
		touch( $foreign, time() - 100 * self::DAY );

		$this->assertSame( 2, Evangtermine_Imageproxy::cleanup() );
		$this->assertFileDoesNotExist( $old );
		$this->assertFileDoesNotExist( $tmp );
		$this->assertFileExists( $fresh );
		$this->assertFileExists( $other );
		$this->assertFileExists( $foreign );
	}

	public function test_use_refreshes_the_modification_time() {
		$remote = 'https://www.evangelische-termine.de/media/a.jpg';
		Evangtermine_Imageproxy::getUrl( $remote );
		$file = $this->dir . '/evangtermine/' . sha1( $remote ) . '.png';
		touch( $file, time() - 20 * self::DAY );
		clearstatcache();

		Evangtermine_Imageproxy::getUrl( $remote );
		clearstatcache();
		$this->assertGreaterThan( time() - 60, filemtime( $file ) );
	}
}
