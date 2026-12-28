<?php
/**
 * Tests for the event page routing (issue #110): slugs, URL segments, the 4.0 gate and the old base paths.
 *
 * @package evangtermine
 */

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_basepage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';

if ( ! class_exists( 'WP_Post' ) ) {
	// phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound, Universal.Files.SeparateFunctionsFromOO.Mixed -- Stand-in for the WordPress class.
	class WP_Post {
		public $ID;
		public $post_type    = 'page';
		public $post_status  = 'publish';
		public $post_parent  = 0;
		public $post_content = '';
	}
}

class EventpageTest extends Et_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'sanitize_title' )->alias(
			function ( $title ) {
				$title = strtolower( (string) $title );
				$title = preg_replace( '/[^a-z0-9%]+/', '-', $title );
				return trim( $title, '-' );
			}
		);
		Functions\when( 'update_option' )->alias(
			function ( $name, $value ) {
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'trailingslashit' )->alias(
			function ( $value ) {
				return rtrim( $value, '/' ) . '/';
			}
		);
	}

	public function test_slug_spells_out_umlauts_independent_of_the_site_language() {
		$this->assertSame( 'gottesdienst-fuer-gross-und-klein', Evangtermine_Eventpage::slug( 'Gottesdienst für Groß und Klein' ) );
		$this->assertSame( 'aepfel-oel-uebermut', Evangtermine_Eventpage::slug( 'Äpfel, Öl & Übermut' ) );
	}

	public function test_slug_is_cut_at_a_hyphen_within_sixty_characters() {
		$slug = Evangtermine_Eventpage::slug( 'Ein außergewöhnlich langer Titel für den Gemeindeabend im Advent mit Kaffee und Kuchen' );
		$this->assertLessThanOrEqual( 60, strlen( $slug ) );
		$this->assertMatchesRegularExpression( '/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug );
		$this->assertStringStartsWith( 'ein-ausserge', $slug );
		// The cut falls on a word boundary: the last word is complete.
		$this->assertStringEndsWith( 'gemeindeabend-im', $slug );
	}

	public function test_slug_drops_what_has_no_ascii_form() {
		$this->assertSame( '', Evangtermine_Eventpage::slug( 'Лобзанье' ) );
		$this->assertSame( 'konzert', Evangtermine_Eventpage::slug( 'Konzert 🎵' ) );
		$this->assertSame( '', Evangtermine_Eventpage::slug( '' ) );
	}

	public function test_segment_is_date_title_and_id() {
		$event = array(
			'id'         => '8160643',
			'title'      => 'Stammtisch der Glaubenden und Zweifelnden',
			'start_date' => '2026-11-23',
		);
		$this->assertSame( '2026-11-23-stammtisch-der-glaubenden-und-zweifelnden-8160643', Evangtermine_Eventpage::segment( $event ) );
		$this->assertSame( '2026-11-23-8160643', Evangtermine_Eventpage::segment( array_merge( $event, array( 'title' => '' ) ) ) );
	}

	public function test_segment_needs_date_and_id() {
		$this->assertSame( '', Evangtermine_Eventpage::segment( array( 'id' => '1', 'title' => 'x', 'start_date' => '' ) ) );
		$this->assertSame( '', Evangtermine_Eventpage::segment( array( 'id' => 'a1', 'title' => 'x', 'start_date' => '2026-01-01' ) ) );
		$this->assertSame( '', Evangtermine_Eventpage::segment( array( 'id' => '1', 'title' => 'x', 'start_date' => "2026-01-01\n" ) ) );
	}

	/**
	 * @dataProvider segments
	 */
	public function test_segment_pattern( $segment, $matches ) {
		$this->assertSame( $matches, 1 === preg_match( Evangtermine_Eventpage::SEGMENT_PATTERN, $segment ), $segment );
	}

	public static function segments() {
		return array(
			'with title'          => array( '2026-11-23-stammtisch-8160643', true ),
			'title with digits'   => array( '2026-11-23-konzert-2026-8160643', true ),
			'without title'       => array( '2026-11-23-8160643', true ),
			'upper case'          => array( '2026-11-23-STAMMTISCH-8160643', true ),
			'no id'               => array( '2026-11-23-stammtisch', false ),
			'id too long'         => array( '2026-11-23-x-1234567890123', false ),
			'no date'             => array( 'stammtisch-8160643', false ),
			'newline'             => array( "2026-11-23-x-1\n", false ),
			'path traversal'      => array( '2026-11-23-../x-1', false ),
			'html in title part'  => array( '2026-11-23-<b>-1', false ),
		);
	}

	public function test_inactive_below_4_0_0_in_every_mode() {
		$this->options['permalink_structure'] = '/%postname%/';
		$this->options['evangtermine_mode']   = 'json';
		Filters\expectApplied( 'evangtermine_event_pages_enabled' )->andReturnUsing(
			function ( $enabled ) {
				return $enabled;
			}
		);
		$this->assertFalse( Evangtermine_Eventpage::is_enabled() );
		$this->options['evangtermine_mode'] = 'compat';
		$this->assertFalse( Evangtermine_Eventpage::is_enabled() );
	}

	public function test_the_filter_switches_the_pages_on_but_the_permalink_structure_still_counts() {
		Filters\expectApplied( 'evangtermine_event_pages_enabled' )->andReturn( true );
		$this->options['permalink_structure'] = '';
		$this->assertFalse( Evangtermine_Eventpage::is_enabled() );
		$this->assertTrue( Evangtermine_Eventpage::is_enabled( true ) );
		$this->options['permalink_structure'] = '/%postname%/';
		$this->assertTrue( Evangtermine_Eventpage::is_enabled() );
	}

	public function test_url_is_the_permalink_of_the_base_page_plus_the_segment() {
		$this->options['evangtermine_page_id'] = '12';
		Functions\when( 'get_permalink' )->justReturn( 'https://example.test/kalender/veranstaltung/' );
		$event = array(
			'id'         => '5',
			'title'      => 'Kirchenführung',
			'start_date' => '2026-12-01',
		);
		$this->assertSame( 'https://example.test/kalender/veranstaltung/2026-12-01-kirchenfuehrung-5/', Evangtermine_Eventpage::url_for( $event ) );
		// The short address needs five digits: /<page>/5/ is the fifth part of a page, /<page>/2026/ can be a year archive.
		$this->assertSame( '', Evangtermine_Eventpage::short_url_for( array( 'id' => '2026' ) ) );
		$this->assertSame( '', Evangtermine_Eventpage::short_url_for( $event ) );
		$this->assertSame( 'https://example.test/kalender/veranstaltung/8160643/', Evangtermine_Eventpage::short_url_for( array( 'id' => '8160643' ) ) );
		$this->assertSame( '', Evangtermine_Eventpage::short_url_for( array( 'id' => '8160643/x' ) ) );
		$this->options['evangtermine_page_id'] = '';
		$this->assertSame( '', Evangtermine_Eventpage::url_for( $event ) );
		$this->assertSame( '', Evangtermine_Eventpage::short_url_for( array( 'id' => '8160643' ) ) );
	}

	public function test_new_rules_are_flushed_after_an_update(): void {
		$this->options['permalink_structure'] = '/%postname%/';
		$old = md5( wp_json_encode( array( Evangtermine_Eventpage::is_enabled(), Evangtermine_Basepage::path(), Evangtermine_Basepage::old_paths() ) ) );
		$this->assertNotSame( $old, Evangtermine_Basepage::rules_signature() );
	}

	public function test_other_pages_keep_their_short_link(): void {
		$this->assertSame( 'https://example.test/?p=7', Evangtermine_Eventpage::shortlink( 'https://example.test/?p=7', 7 ) );
	}

	private function page( $id, $status = 'publish', $uri = 'veranstaltung' ) {
		$page         = new WP_Post();
		$page->ID     = $id;
		$page->post_status = $status;
		Functions\when( 'get_post' )->justReturn( $page );
		Functions\when( 'get_page_uri' )->justReturn( $uri );
		return $page;
	}

	public function test_basepage_remembers_the_previous_paths_up_to_five() {
		$this->options['evangtermine_page_id'] = '7';
		foreach ( array( 'a', 'b', 'c', 'd', 'e', 'f', 'g' ) as $path ) {
			$this->page( 7, 'publish', $path );
			Evangtermine_Basepage::sync();
		}
		$this->assertSame( 'g', Evangtermine_Basepage::path() );
		$this->assertSame( array( 'f', 'e', 'd', 'c', 'b' ), Evangtermine_Basepage::old_paths() );
		$this->assertSame( '1', $this->options['evangtermine_flush_rules'] );
	}

	public function test_basepage_does_not_flag_a_flush_when_nothing_changed() {
		$this->options['evangtermine_page_id']   = '7';
		$this->options['evangtermine_base_path'] = 'veranstaltung';
		$this->page( 7 );
		Evangtermine_Basepage::sync();
		$this->assertArrayNotHasKey( 'evangtermine_flush_rules', $this->options );
	}

	public function test_basepage_going_back_to_an_old_path_removes_it_from_the_old_list() {
		$this->options['evangtermine_page_id']   = '7';
		$this->options['evangtermine_base_path'] = 'neu';
		$this->options['evangtermine_old_paths'] = array( 'veranstaltung', 'x' );
		$this->page( 7, 'publish', 'veranstaltung' );
		Evangtermine_Basepage::sync();
		$this->assertSame( 'veranstaltung', Evangtermine_Basepage::path() );
		$this->assertSame( array( 'neu', 'x' ), Evangtermine_Basepage::old_paths() );
	}

	public function test_basepage_in_the_trash_has_no_path_and_keeps_the_old_ones() {
		$this->options['evangtermine_page_id']   = '7';
		$this->options['evangtermine_base_path'] = 'veranstaltung';
		$this->page( 7, 'trash', 'veranstaltung__trashed' );
		Evangtermine_Basepage::sync();
		$this->assertSame( '', Evangtermine_Basepage::path() );
		$this->assertSame( array( 'veranstaltung' ), Evangtermine_Basepage::old_paths() );
		$this->assertSame( 'trash', Evangtermine_Basepage::state() );
	}

	public function test_basepage_states() {
		$this->assertSame( 'none', Evangtermine_Basepage::state() );
		$this->options['evangtermine_page_id'] = '7';
		$this->page( 7, 'draft' );
		$this->assertSame( 'unpublished', Evangtermine_Basepage::state() );
		$this->page( 7, 'publish' );
		$this->assertSame( 'ok', Evangtermine_Basepage::state() );
		Functions\when( 'get_post' )->justReturn( null );
		$this->assertSame( 'missing', Evangtermine_Basepage::state() );
	}

	/**
	 * Links to all events (#296): setting, parent page, page with a list, home page.
	 */
	public function test_calendar_url() {
		$this->options['evangtermine_page_id'] = '7';
		$this->options['page_on_front']        = '3';
		$base              = $this->page( 7 );
		$base->post_parent = 0;
		$published         = array( 3, 5, 6, 7, 8, 9 );
		$searches          = 0;
		$pages             = array(
			array( 3, '[et_teaser]' ),
			array( 5, '[et_teaser dest="intern"]' ),
			array( 6, 'Text [[et_teaser]]' ),
			array( 8, '[et_teaser dest="intern"] [et_teaser vid="1"]' ),
		);
		Functions\when( 'delete_option' )->alias(
			function ( $name ) {
				unset( $this->options[ $name ] );
				return true;
			}
		);
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		Functions\when( 'get_permalink' )->alias( fn( $id ) => 'https://example.test/' . $id . '/' );
		Functions\when( 'get_post_type' )->justReturn( 'page' );
		Functions\when( 'get_post_status' )->alias(
			function ( $id ) use ( &$published ) {
				return in_array( $id, $published, true ) ? 'publish' : 'draft';
			}
		);
		Functions\when( 'get_shortcode_regex' )->alias( fn( $tags ) => '(\\[?)\\[(' . implode( '|', $tags ) . ')\\b([^\\]]*)()()\\](\\]?)' );
		Functions\when( 'shortcode_parse_atts' )->alias(
			function ( $text ) {
				preg_match_all( '/(\w+)="([^"]*)"/', $text, $m );
				return array_combine( $m[1], $m[2] );
			}
		);
		Functions\when( 'get_posts' )->alias(
			function ( $args ) use ( &$pages, &$searches ) {
				++$searches;
				$found = array();
				foreach ( $pages as $entry ) {
					if ( false !== strpos( $entry[1], $args['s'] ) ) {
						$page               = new WP_Post();
						$page->ID           = $entry[0];
						$page->post_content = $entry[1];
						$found[]            = $page;
					}
				}
				return $found;
			}
		);

		$this->assertSame( 'https://example.test/8/', Evangtermine_Basepage::calendar_url(), 'Not the home page, no internal list, no escaped shortcode.' );
		$count = $searches;
		Evangtermine_Basepage::calendar_url();
		$this->assertSame( $count, $searches, 'The result is stored.' );

		$pages[] = array( 9, '[et_veranstalter]' );
		Evangtermine_Basepage::forget_calendar();
		$this->assertSame( 'https://example.test/9/', Evangtermine_Basepage::calendar_url(), 'The full list goes first.' );

		$base->post_parent = 5;
		$this->assertSame( 'https://example.test/5/', Evangtermine_Basepage::calendar_url() );
		$this->options['evangtermine_calendar_page'] = '6';
		$this->assertSame( 'https://example.test/6/', Evangtermine_Basepage::calendar_url() );
		$published = array( 7 );
		$this->assertSame( 'https://example.test/', Evangtermine_Basepage::calendar_url(), 'Drafts are never linked.' );

		$this->options['evangtermine_calendar_page'] = '7';
		$this->assertSame( 'https://example.test/', Evangtermine_Basepage::calendar_url(), 'Not the event page itself.' );
		$this->assertSame( 0, Evangtermine_Basepage::sanitize_calendar( '7' ), 'Not the event page itself.' );
		$this->assertSame( 0, Evangtermine_Basepage::sanitize_calendar( '6' ) );
		$published = array( 6 );
		$this->assertSame( 6, Evangtermine_Basepage::sanitize_calendar( '6' ) );
	}

	/**
	 * @dataProvider own_contents
	 */
	public function test_own_content_has_no_halves_of_paragraphs( $content, string $expected ): void {
		Functions\when( 'force_balance_tags' )->alias( fn( $html ) => 'balanced:' . $html );
		$this->assertSame( $expected, Evangtermine_Eventpage::own_content( $content ) );
	}

	public static function own_contents(): array {
		return array(
			'plain placeholder'     => array( null, '' ),
			'nothing in between'    => array( "</p>\n<p>", '' ),
			'only line breaks'      => array( "<br />\n", '' ),
			'blocks'                => array( "</p>\n<p class=\"a\">Text</p>\n<ul><li>x</li></ul>\n<p>", "<p class=\"a\">Text</p>\n<ul><li>x</li></ul>" ),
			'same line'             => array( 'Text', 'Text' ),
			'pre is no paragraph'   => array( '<pre>x</pre>', '<pre>x</pre>' ),
			'only a hard space'     => array( "</p>\n<p>&nbsp;</p>\n<p>", '' ),
			'hard space as character' => array( "</p>\n<p>\u{00A0}</p>\n<p>", '' ),
			'first half missing'    => array( "<br />\nText</p>\n<p>More</p>\n<p>", "<p>Text</p>\n<p>More</p>" ),
			'last half missing'     => array( "</p>\n<p>Text</p>\n<p>More<br />\n", "<p>Text</p>\n<p>More</p>" ),
			'both halves missing'   => array( "<br />\nText</p>\n<p>More<br />\n", "<p>Text</p>\n<p>More</p>" ),
			'broken in the middle'  => array( '<p>a<p>b</p>', 'balanced:<p>a<p>b</p>' ),
		);
	}

	public function test_redirect_of_the_base_page(): void {
		$base                                  = $this->page( 7, 'publish' );
		$this->options['evangtermine_page_id'] = '7';
		$this->options['evangtermine_calendar_found'] = '0';
		Functions\when( 'get_post_type' )->justReturn( 'page' );
		Functions\when( 'get_post_status' )->justReturn( 'publish' );
		Functions\when( 'untrailingslashit' )->alias( fn( $url ) => rtrim( $url, '/' ) );
		Functions\when( 'wp_validate_redirect' )->alias( fn( $url, $fallback ) => 0 === strpos( $url, 'https://example.test/' ) ? $url : $fallback );
		Functions\when( 'home_url' )->justReturn( 'https://example.test/' );
		$front = false;
		Functions\when( 'get_permalink' )->alias(
			function ( $id ) use ( &$front ) {
				return $front && 7 === $id ? 'https://example.test/' : 'https://example.test/' . $id . '/';
			}
		);

		$this->options['evangtermine_calendar_page'] = '6';
		$this->assertSame( '', Evangtermine_Basepage::redirect_url(), 'Off by default.' );
		$this->options['evangtermine_base_view'] = 'redirect';
		$this->assertSame( 'https://example.test/6/', Evangtermine_Basepage::redirect_url() );
		unset( $this->options['evangtermine_calendar_page'] );
		$this->assertSame( 'https://example.test/', Evangtermine_Basepage::redirect_url() );
		$front = true;
		$this->assertSame( '', Evangtermine_Basepage::redirect_url(), 'The base page is the home page: no loop.' );
	}

	public function test_setting_only_accepts_an_existing_page() {
		Functions\when( 'add_settings_error' )->justReturn( null );
		$this->options['evangtermine_page_id'] = '7';
		$this->assertSame( 0, Evangtermine_Basepage::sanitize_setting( '0' ) );
		$this->page( 9, 'publish' );
		$this->assertSame( 9, Evangtermine_Basepage::sanitize_setting( '9' ) );
		$this->page( 9, 'trash' );
		$this->assertSame( 7, Evangtermine_Basepage::sanitize_setting( '9' ) );
		$this->assertSame( 0, Evangtermine_Basepage::sanitize_setting( array( '9' ) ) );
	}

	public function test_the_heading_is_escaped() {
		$this->options['evangtermine_page_id'] = '7';
		Functions\when( 'esc_html' )->alias(
			function ( $value ) {
				return htmlspecialchars( (string) $value, ENT_QUOTES );
			}
		);
		Functions\when( 'in_the_loop' )->justReturn( true );
		Functions\when( 'is_main_query' )->justReturn( true );
		$property = new ReflectionProperty( Evangtermine_Eventpage::class, 'context' );
		if ( PHP_VERSION_ID < 80100 ) {
			$property->setAccessible( true );
		}
		$property->setValue(
			null,
			array(
				'status' => 200,
				'event'  => array( 'title' => 'Konzert <script>alert(1)</script>' ),
				'url'    => 'https://example.test/x/',
			)
		);
		try {
			$this->assertSame( 'Konzert &lt;script&gt;alert(1)&lt;/script&gt;', Evangtermine_Eventpage::the_title( 'Veranstaltung', 7 ) );
			$this->assertSame( 'Other', Evangtermine_Eventpage::the_title( 'Other', 8 ) );
		} finally {
			$property->setValue( null, null );
		}
	}
}
