<?php
/**
 * Image proxy with local cache (issue #121).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Downloads event images once into wp-content/uploads/evangtermine/ and hands out the URL on the own domain, so that the
 * browser of a visitor never contacts the image host (issue #33).
 *
 * Browser URL: the plain uploads URL of the stored file (no rewrite rule, no REST route). Reasons: the web server serves
 * the file itself (cache headers, no PHP per image), it works for og:image and JSON-LD without a redirect, and there is
 * no public endpoint that takes a URL, so there is nothing to sign and nothing to abuse as an open proxy or a
 * DoS amplifier. The download happens on the server while a page is rendered (see MAX_DOWNLOADS_PER_REQUEST), never on a
 * visitor's request for the image.
 *
 * File name: sha1 of the remote URL plus the extension that belongs to the detected content type.
 * "Last used" is the modification time of the file: get_url() touches it at most once a day, the cleanup deletes files
 * that were not touched for 30 days.
 *
 * Nothing is hotlinked: if an image cannot be stored (host not allowed, wrong type, too large, error), the URL is empty
 * and the caller shows the copyright text and no image.
 */
class Evangtermine_Imageproxy {

	const DIRECTORY                 = 'evangtermine';
	const CRON_HOOK                 = 'evangtermine_image_cleanup';
	const MAX_BYTES                 = 5242880;
	const MAX_PIXELS_PER_SIDE       = 10000;
	const UNUSED_SECONDS            = 2592000;
	const TOUCH_INTERVAL            = 86400;
	const TMP_MAX_AGE               = 86400;
	const DOWNLOAD_TIMEOUT          = 4;
	const FAILURE_TTL               = 600;
	const REJECTED_TTL              = 86400;
	const FAILURE_PREFIX            = 'et_img_f_';
	const MAX_DOWNLOADS_PER_REQUEST = 4;

	/**
	 * Image hosts besides the calendar host itself, by calendar host. All other known calendar hosts serve their images
	 * from their own host.
	 */
	const EXTRA_IMAGE_HOSTS = array(
		'www.evangelische-termine.de' => array( 'et-live.obsv3.de-global-1.spacenet.cloud' ),
	);

	/**
	 * Content type (file extension) by IMAGETYPE_* constant. SVG and everything else is rejected.
	 */
	const TYPES = array(
		IMAGETYPE_JPEG => 'jpg',
		IMAGETYPE_PNG  => 'png',
		IMAGETYPE_WEBP => 'webp',
	);

	/**
	 * Remote variants per requested variant, in the order of preference. Keys of the "image" array of
	 * Evangtermine_Eventmodel: url (scaled, up to 600 px), thumbnail (80 px), big (up to 2000 px), square (500 x 500).
	 */
	const VARIANTS = array(
		'thumbnail' => array( 'thumbnail', 'square', 'url' ),
		'square'    => array( 'square', 'url', 'big' ),
		'scaled'    => array( 'url', 'big', 'square' ),
		'big'       => array( 'big', 'url', 'square' ),
	);

	/**
	 * Downloads in this request.
	 *
	 * @var int
	 */
	private static $downloads = 0;

	/**
	 * Allowlist of this request (null = not built yet).
	 *
	 * @var string[]|null
	 */
	private static $allowed_hosts = null;

	/**
	 * Registers the clean-up job (hooked in evangtermine.php).
	 *
	 * @return void
	 */
	public static function registerHooks() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'cleanup' ) );
		add_action( 'init', array( __CLASS__, 'scheduleCleanup' ) );
	}

	/**
	 * Schedules the daily clean-up if it is not scheduled yet.
	 *
	 * @return void
	 */
	public static function scheduleCleanup() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Removes the clean-up job (deactivation hook in evangtermine.php).
	 *
	 * @return void
	 */
	public static function unscheduleCleanup() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Image data for a template: URL on the own domain, copyright, licence and alt text.
	 *
	 * Copyright and licence are always returned (the caller has to show them); the alt text falls back to the title.
	 *
	 * @param array  $image   The "image" array of Evangtermine_Eventmodel (url, thumbnail, big, square, copyright, license, alt).
	 * @param string $variant One of thumbnail, square, scaled, big.
	 * @param string $title   Title of the event, fallback for the alt text.
	 * @return array array( 'url' => string (empty if there is no usable image), 'copyright' => string, 'license' => string, 'alt' => string ).
	 */
	public static function getImage( array $image, $variant = 'scaled', $title = '' ) {
		$alt = isset( $image['alt'] ) ? trim( (string) $image['alt'] ) : '';
		return array(
			'url'       => self::getUrlForVariant( $image, $variant ),
			'copyright' => isset( $image['copyright'] ) ? (string) $image['copyright'] : '',
			'license'   => isset( $image['license'] ) ? (string) $image['license'] : '',
			'alt'       => '' !== $alt ? $alt : trim( (string) $title ),
		);
	}

	/**
	 * URL on the own domain for the best available remote variant, or an empty string.
	 *
	 * @param array  $image   The "image" array of Evangtermine_Eventmodel.
	 * @param string $variant One of thumbnail, square, scaled, big.
	 * @return string
	 */
	public static function getUrlForVariant( array $image, $variant = 'scaled' ) {
		$order = isset( self::VARIANTS[ $variant ] ) ? self::VARIANTS[ $variant ] : self::VARIANTS['scaled'];
		foreach ( $order as $key ) {
			if ( ! empty( $image[ $key ] ) && is_string( $image[ $key ] ) ) {
				$url = self::getUrl( $image[ $key ] );
				if ( '' !== $url ) {
					return $url;
				}
			}
		}
		return '';
	}

	/**
	 * URL on the own domain for a remote image URL. Downloads the image if it is not stored yet.
	 *
	 * @param string $remote_url Image URL from the data.
	 * @return string Empty if the image is not allowed or could not be stored.
	 */
	public static function getUrl( $remote_url ) {
		$remote_url = trim( (string) $remote_url );
		if ( '' === $remote_url || ! self::isAllowedUrl( $remote_url ) ) {
			return '';
		}
		$dir = self::getDirectory();
		if ( null === $dir ) {
			return '';
		}

		$hash   = self::hash( $remote_url );
		$stored = self::findStored( $dir['path'], $hash );
		if ( null === $stored ) {
			if ( false !== get_transient( self::FAILURE_PREFIX . $hash ) || self::$downloads >= self::MAX_DOWNLOADS_PER_REQUEST ) {
				return '';
			}
			++self::$downloads;
			$pause  = self::FAILURE_TTL;
			$stored = self::download( $remote_url, $dir['path'], $hash, $pause );
			if ( null === $stored ) {
				set_transient( self::FAILURE_PREFIX . $hash, 1, $pause );
				return '';
			}
		} else {
			self::touchFile( $dir['path'] . '/' . $stored );
		}
		return $dir['url'] . '/' . $stored;
	}

	/**
	 * Size of a stored image.
	 *
	 * @param string $url URL from getUrl().
	 * @return int[]|null Width and height.
	 */
	public static function getSize( $url ) {
		$file = self::getStoredFile( $url );
		$size = null === $file ? false : wp_getimagesize( $file );
		return is_array( $size ) && ! empty( $size[0] ) && ! empty( $size[1] ) ? array( (int) $size[0], (int) $size[1] ) : null;
	}

	/**
	 * Content type and length of a stored image, for the `enclosure` of a feed.
	 *
	 * @param string $url URL from getUrl().
	 * @return array|null array( 'type' => string, 'length' => int ).
	 */
	public static function getFileInfo( $url ) {
		$file = self::getStoredFile( $url );
		$type = null === $file ? false : array_search( pathinfo( $file, PATHINFO_EXTENSION ), self::TYPES, true );
		if ( false === $type ) {
			return null;
		}
		return array(
			'type'   => image_type_to_mime_type( $type ),
			'length' => (int) filesize( $file ),
		);
	}

	/**
	 * Path of the stored file that belongs to an address from getUrl().
	 *
	 * @param string $url URL from getUrl().
	 * @return string|null Null for any other address.
	 */
	private static function getStoredFile( $url ) {
		$dir  = self::getDirectory();
		$name = basename( (string) $url );
		if ( null === $dir || $dir['url'] . '/' . $name !== $url || ! is_readable( $dir['path'] . '/' . $name ) ) {
			return null;
		}
		return $dir['path'] . '/' . $name;
	}

	/**
	 * Copyright and licence of an image in one line, as plain text.
	 *
	 * @param array $image Image array of the model or from getImage().
	 * @return string
	 */
	public static function getCredit( array $image ) {
		$credit = array();
		if ( isset( $image['copyright'] ) && '' !== trim( (string) $image['copyright'] ) ) {
			$credit[] = '© ' . trim( (string) $image['copyright'] );
		}
		if ( isset( $image['license'] ) && '' !== trim( (string) $image['license'] ) ) {
			$credit[] = trim( (string) $image['license'] );
		}
		return implode( ' · ', $credit );
	}

	/**
	 * Whether the URL may be downloaded: https, no credentials, no port, host in the allowlist and safe.
	 *
	 * @param string $url Remote image URL.
	 * @return bool
	 */
	public static function isAllowedUrl( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) ) {
			return false;
		}
		if ( 'https' !== strtolower( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		if ( ! in_array( $host, self::getAllowedHosts(), true ) ) {
			return false;
		}
		return Evangtermine_Query::isSafeHost( $host );
	}

	/**
	 * Allowed image hosts: the calendar host from the settings (and its "www." variant) plus the built-in extra image
	 * hosts of that calendar host. Empty if the settings do not contain a permitted host.
	 *
	 * @return string[]
	 */
	public static function getAllowedHosts() {
		if ( null === self::$allowed_hosts ) {
			self::$allowed_hosts = self::buildAllowedHosts();
		}
		return self::$allowed_hosts;
	}

	/**
	 * Builds the allowlist (see getAllowedHosts()).
	 *
	 * @return string[]
	 */
	private static function buildAllowedHosts() {
		$query = new Evangtermine_Query();
		$base  = $query->getRemoteBaseUrl();
		$host  = '' === $base ? null : wp_parse_url( $base, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return array();
		}
		$host  = strtolower( $host );
		$other = 'www.' === substr( $host, 0, 4 ) ? substr( $host, 4 ) : 'www.' . $host;
		$hosts = array( $host, $other );
		foreach ( array( $host, $other ) as $calendar_host ) {
			if ( isset( self::EXTRA_IMAGE_HOSTS[ $calendar_host ] ) ) {
				$hosts = array_merge( $hosts, self::EXTRA_IMAGE_HOSTS[ $calendar_host ] );
			}
		}
		return array_values( array_unique( $hosts ) );
	}

	/**
	 * Detects the type of an image from its content (not from the extension or the Content-Type header).
	 *
	 * @param string $body File content.
	 * @return string|null "jpg", "png" or "webp"; null for everything else (SVG, GIF, HTML, ...).
	 */
	public static function detectType( $body ) {
		$body = (string) $body;
		if ( 'FFD8FF' === strtoupper( bin2hex( substr( $body, 0, 3 ) ) ) ) {
			$type = IMAGETYPE_JPEG;
		} elseif ( "\x89PNG\r\n\x1a\n" === substr( $body, 0, 8 ) ) {
			$type = IMAGETYPE_PNG;
		} elseif ( 'RIFF' === substr( $body, 0, 4 ) && 'WEBP' === substr( $body, 8, 4 ) ) {
			$type = IMAGETYPE_WEBP;
		} else {
			return null;
		}
		// The file must also parse as an image of that type with sane dimensions.
		$info = getimagesizefromstring( $body );
		if ( ! is_array( $info ) || $info[2] !== $type || $info[0] < 1 || $info[1] < 1
			|| $info[0] > self::MAX_PIXELS_PER_SIDE || $info[1] > self::MAX_PIXELS_PER_SIDE ) {
			return null;
		}
		return self::TYPES[ $type ];
	}

	/**
	 * Checks size and content of a downloaded file.
	 *
	 * @param string $body File content.
	 * @return string|null Extension of the accepted type, or null if the file is rejected.
	 */
	public static function validate( $body ) {
		$body = (string) $body;
		if ( '' === $body || strlen( $body ) > self::MAX_BYTES ) {
			return null;
		}
		return self::detectType( $body );
	}

	/**
	 * Deletes the files that were not used for 30 days (cron job).
	 *
	 * @return int Number of deleted files.
	 */
	public static function cleanup() {
		$dir = self::getDirectory( false );
		if ( null === $dir || ! is_dir( $dir['path'] ) ) {
			return 0;
		}
		clearstatcache();
		$now     = time();
		$deleted = 0;
		foreach ( (array) scandir( $dir['path'] ) as $name ) {
			$file = $dir['path'] . '/' . $name;
			if ( preg_match( '/^[a-f0-9]{40}\.(?:jpg|png|webp)$/', $name ) ) {
				$limit = self::UNUSED_SECONDS;
			} elseif ( preg_match( '/^[a-f0-9]{40}\.(?:[a-f0-9]{8}\.)?tmp$/', $name ) ) {
				$limit = self::TMP_MAX_AGE;
			} else {
				continue;
			}
			$time = is_file( $file ) ? filemtime( $file ) : false;
			if ( false !== $time && $now - $time > $limit ) {
				wp_delete_file( $file );
				++$deleted;
			}
		}
		return $deleted;
	}

	/**
	 * Downloads, validates and stores an image.
	 *
	 * @param string $remote_url Allowed remote URL.
	 * @param string $path       Target directory.
	 * @param string $hash       Hash of the URL.
	 * @param int    $pause      Set to the seconds until the next attempt after a failure.
	 * @return string|null File name or null on failure.
	 */
	private static function download( $remote_url, $path, $hash, &$pause ) {
		$response = wp_remote_get(
			$remote_url,
			array(
				'timeout'             => self::DOWNLOAD_TIMEOUT,
				'redirection'         => 0, // No redirects at all, so a redirect cannot lead to another host.
				'reject_unsafe_urls'  => true,
				'limit_response_size' => self::MAX_BYTES + 1,
				'user-agent'          => 'evangtermine/' . ET_VERSION . ' Wordpress-Plugin',
				'headers'             => array( 'Accept' => 'image/jpeg,image/png,image/webp' ),
			)
		);
		$code     = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			if ( 404 === $code || 410 === $code ) {
				$pause = self::REJECTED_TTL;
			}
			return null;
		}
		$body = wp_remote_retrieve_body( $response );
		$ext  = self::validate( $body );
		if ( null === $ext ) {
			// The next attempt gives the same. With a short pause a few such images would use up the downloads of every request
			// of the RSS feed, and the images of the later events would never be loaded.
			$pause = self::REJECTED_TTL;
			return null;
		}

		$name = $hash . '.' . $ext;
		$tmp  = $path . '/' . $hash . '.' . bin2hex( random_bytes( 4 ) ) . '.tmp';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Own folder, validated content, atomic rename below.
		if ( false === file_put_contents( $tmp, $body, LOCK_EX ) ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Atomic move inside the own folder.
		if ( ! rename( $tmp, $path . '/' . $name ) ) {
			wp_delete_file( $tmp );
			return null;
		}
		return $name;
	}

	/**
	 * Hash of the remote URL (file name without extension).
	 *
	 * @param string $remote_url Remote URL.
	 * @return string
	 */
	private static function hash( $remote_url ) {
		return sha1( $remote_url );
	}

	/**
	 * File name of an already stored image.
	 *
	 * @param string $path Directory.
	 * @param string $hash Hash of the URL.
	 * @return string|null
	 */
	private static function findStored( $path, $hash ) {
		foreach ( self::TYPES as $ext ) {
			if ( is_file( $path . '/' . $hash . '.' . $ext ) ) {
				return $hash . '.' . $ext;
			}
		}
		return null;
	}

	/**
	 * Marks a file as used (modification time), at most once a day.
	 *
	 * @param string $file Full path.
	 * @return void
	 */
	private static function touchFile( $file ) {
		clearstatcache( true, $file ); // Older PHP versions keep the stat of an earlier check.
		if ( ! is_file( $file ) ) {
			return; // Deleted in the meantime (daily cleanup, uninstall).
		}
		$time = filemtime( $file );
		if ( false !== $time && time() - $time > self::TOUCH_INTERVAL ) {
			touch( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- Own file, only the modification time.
		}
	}

	/**
	 * Folder of the images of the current site (a multisite has one uploads folder per site) and its URL. Creates and
	 * protects the folder unless $create is false.
	 *
	 * @param bool $create Create the folder if missing.
	 * @return array|null array( 'path' => string, 'url' => string ), null if the uploads folder is not usable.
	 */
	public static function getDirectory( $create = true ) {
		$upload = wp_upload_dir( null, false );
		if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
			return null;
		}
		$path = rtrim( $upload['basedir'], '/\\' ) . '/' . self::DIRECTORY;
		$url  = rtrim( $upload['baseurl'], '/' ) . '/' . self::DIRECTORY;
		if ( $create && ! self::prepareDirectory( $path ) ) {
			return null;
		}
		return array(
			'path' => $path,
			'url'  => $url,
		);
	}

	/**
	 * Creates the folder and protects it: no directory listing, no script execution (Apache, IIS), empty index.php.
	 * The web.config uses only sections that IIS unlocks by default (request filtering, custom headers). A
	 * <handlers> section is locked on a standard IIS and makes every request into the folder fail with HTTP 500.19.
	 *
	 * @param string $path Folder.
	 * @return bool
	 */
	private static function prepareDirectory( $path ) {
		if ( ! is_dir( $path ) && ! wp_mkdir_p( $path ) ) {
			return false;
		}
		$files = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "Options -Indexes\n<IfModule mod_headers.c>\n\tHeader set X-Content-Type-Options \"nosniff\"\n</IfModule>\n<FilesMatch \"\\.(?i:php|phtml|phar|pl|py|cgi|sh)\\d?$\">\n\t<IfModule mod_authz_core.c>\n\t\tRequire all denied\n\t</IfModule>\n\t<IfModule !mod_authz_core.c>\n\t\tOrder allow,deny\n\t\tDeny from all\n\t</IfModule>\n</FilesMatch>\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n\t\t<directoryBrowse enabled=\"false\" />\n\t\t<security>\n\t\t\t<requestFiltering>\n\t\t\t\t<fileExtensions allowUnlisted=\"false\">\n\t\t\t\t\t<add fileExtension=\".jpg\" allowed=\"true\" />\n\t\t\t\t\t<add fileExtension=\".png\" allowed=\"true\" />\n\t\t\t\t\t<add fileExtension=\".webp\" allowed=\"true\" />\n\t\t\t\t</fileExtensions>\n\t\t\t</requestFiltering>\n\t\t</security>\n\t\t<httpProtocol>\n\t\t\t<customHeaders>\n\t\t\t\t<add name=\"X-Content-Type-Options\" value=\"nosniff\" />\n\t\t\t</customHeaders>\n\t\t</httpProtocol>\n\t</system.webServer>\n</configuration>\n",
		);
		foreach ( $files as $name => $content ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Own folder, fixed content.
			if ( ! file_exists( $path . '/' . $name ) && false === file_put_contents( $path . '/' . $name, $content ) ) {
				// The folder cannot be protected: store nothing in it.
				return false;
			}
		}
		return true;
	}

	/**
	 * Resets the per-request download counter (tests).
	 *
	 * @return void
	 */
	public static function resetRequestState() {
		self::$downloads     = 0;
		self::$allowed_hosts = null;
	}
}
