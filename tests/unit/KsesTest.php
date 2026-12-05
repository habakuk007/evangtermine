<?php
/**
 * Tests for the central wp_kses() allowlist (issue #141).
 *
 * The behaviour tests run the real wp_kses() from WordPress core (wp-includes/kses.php), because a stand-in would only
 * prove that the stand-in works. Point WP_CORE_DIR at a WordPress directory (the one that contains wp-includes) to
 * run them; without it they are skipped. The structure tests of the allowlist always run.
 *
 * @package evangtermine
 */

use Brain\Monkey\Filters;

require_once dirname( __DIR__, 2 ) . '/application/helper/class.evangtermine_kses.php';

class KsesTest extends Et_Test_Case {

	/**
	 * Loads the real wp_kses() or skips the test.
	 */
	private function require_real_kses() {
		if ( ! function_exists( 'wp_kses' ) ) {
			$dir  = getenv( 'WP_CORE_DIR' );
			$file = $dir ? rtrim( $dir, '/\\' ) . '/wp-includes/kses.php' : '';
			if ( '' === $file || ! is_readable( $file ) ) {
				$this->markTestSkipped( 'Set WP_CORE_DIR to a WordPress directory to run the wp_kses() behaviour tests.' );
			}
			require_once $file;
		}
	}

	/**
	 * Filters a string with the real wp_kses().
	 *
	 * @param string $html Input.
	 * @return string
	 */
	private function kses( $html ) {
		$this->require_real_kses();
		return Evangtermine_Kses::filter( $html );
	}

	// ── Structure of the allowlist (no WordPress needed) ───────────────────────────────────────────────────────────

	public function test_allowlist_has_no_dangerous_tags(): void {
		$tags = array_keys( Evangtermine_Kses::allowed_html() );
		foreach ( array( 'script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'link', 'meta', 'svg', 'math', 'base', 'h1' ) as $tag ) {
			$this->assertNotContains( $tag, $tags, "<$tag> must not be allowed" );
		}
	}

	public function test_allowlist_has_no_event_handlers_style_or_target(): void {
		foreach ( Evangtermine_Kses::allowed_html() as $tag => $attributes ) {
			foreach ( array_keys( $attributes ) as $name ) {
				$this->assertStringStartsNotWith( 'on', $name, "$tag: $name looks like an event handler" );
				$this->assertNotContains( $name, array( 'style', 'target', 'srcdoc', 'formaction' ), "$tag: $name must not be allowed" );
			}
		}
	}

	public function test_allowlist_keeps_formatting_links_lists_and_images(): void {
		$allowed = Evangtermine_Kses::allowed_html();
		foreach ( array( 'a', 'br', 'p', 'strong', 'em', 'ul', 'ol', 'li', 'h2', 'table', 'img' ) as $tag ) {
			$this->assertArrayHasKey( $tag, $allowed );
		}
		$this->assertArrayHasKey( 'href', $allowed['a'] );
		$this->assertArrayHasKey( 'src', $allowed['img'] );
	}

	public function test_default_protocols_are_http_https_mailto_tel(): void {
		$this->assertSame( array( 'http', 'https', 'mailto', 'tel' ), Evangtermine_Kses::allowed_protocols() );
	}

	public function test_allowlist_is_filterable(): void {
		Filters\expectApplied( Evangtermine_Kses::FILTER_ALLOWED_HTML )->once()->andReturn( array( 'b' => array() ) );
		$this->assertSame( array( 'b' => array() ), Evangtermine_Kses::allowed_html() );
	}

	public function test_protocols_are_filterable(): void {
		Filters\expectApplied( Evangtermine_Kses::FILTER_ALLOWED_PROTOCOLS )->once()->andReturn( array( 'https' ) );
		$this->assertSame( array( 'https' ), Evangtermine_Kses::allowed_protocols() );
	}

	public function test_a_filter_that_breaks_the_type_falls_back_to_the_defaults(): void {
		Filters\expectApplied( Evangtermine_Kses::FILTER_ALLOWED_HTML )->once()->andReturn( 'nonsense' );
		Filters\expectApplied( Evangtermine_Kses::FILTER_ALLOWED_PROTOCOLS )->once()->andReturn( null );
		$this->assertSame( Evangtermine_Kses::default_allowed_html(), Evangtermine_Kses::allowed_html() );
		$this->assertSame( array( 'http', 'https', 'mailto', 'tel' ), Evangtermine_Kses::allowed_protocols() );
	}

	public function test_an_empty_protocol_list_falls_back_to_the_defaults(): void {
		Filters\expectApplied( Evangtermine_Kses::FILTER_ALLOWED_PROTOCOLS )->once()->andReturn( array() );
		$this->assertSame( array( 'http', 'https', 'mailto', 'tel' ), Evangtermine_Kses::allowed_protocols() );
	}

	public function test_filter_returns_an_empty_string_for_non_strings(): void {
		$this->assertSame( '', Evangtermine_Kses::filter( null ) );
		$this->assertSame( '', Evangtermine_Kses::filter( array( '<b>x</b>' ) ) );
		$this->assertSame( '', Evangtermine_Kses::filter( '' ) );
	}

	// ── Behaviour with the real wp_kses() ─────────────────────────────────────────────────────────────────────────

	public function test_scripts_are_removed(): void {
		$out = $this->kses( 'Hallo<script>alert(1)</script><SCRIPT SRC="//evil.test/x.js"></SCRIPT> Welt' );
		$this->assertStringNotContainsStringIgnoringCase( '<script', $out );
		$this->assertStringNotContainsString( '</script', $out );
		$this->assertStringContainsString( 'Hallo', $out );
		$this->assertStringContainsString( 'Welt', $out );
	}

	public function test_event_handlers_are_removed(): void {
		$out = $this->kses( '<a href="https://example.org/" onclick="alert(1)" onmouseover=alert(2)>x</a><img src="//h.test/a.png" alt="" onerror="alert(3)"><p onload="alert(4)">t</p>' );
		$this->assertStringNotContainsStringIgnoringCase( 'onclick', $out );
		$this->assertStringNotContainsStringIgnoringCase( 'onmouseover', $out );
		$this->assertStringNotContainsStringIgnoringCase( 'onerror', $out );
		$this->assertStringNotContainsStringIgnoringCase( 'onload', $out );
		$this->assertStringContainsString( 'href="https://example.org/"', $out );
	}

	public function test_javascript_and_other_bad_urls_are_removed(): void {
		foreach ( array( 'javascript:alert(1)', 'JaVaScRiPt:alert(1)', ' javascript:alert(1)', 'java&#09;script:alert(1)', 'java&#x73;cript:alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:msgbox(1)' ) as $url ) {
			$out = $this->kses( '<a href="' . $url . '">klick</a>' );
			$this->assertStringNotContainsStringIgnoringCase( 'script:', $out, $url );
			$this->assertStringNotContainsStringIgnoringCase( 'data:', $out, $url );
			$this->assertStringContainsString( 'klick', $out, $url );
		}
		$out = $this->kses( '<img src="javascript:alert(1)" alt="x">' );
		$this->assertStringNotContainsString( 'javascript', $out );
	}

	public function test_iframes_and_embeds_are_removed(): void {
		$out = $this->kses( 'a<iframe src="https://evil.test/"></iframe><object data="x"></object><embed src="x"><form action="/x"><input name="a"></form>b' );
		foreach ( array( '<iframe', '<object', '<embed', '<form', '<input' ) as $needle ) {
			$this->assertStringNotContainsStringIgnoringCase( $needle, $out );
		}
	}

	public function test_style_and_target_attributes_and_style_elements_are_removed(): void {
		$out = $this->kses( '<p style="position:fixed;top:0">a</p><a href="https://example.org/" target="_blank">b</a><style>body{display:none}</style>' );
		$this->assertStringNotContainsStringIgnoringCase( '<style', $out );
		$this->assertStringNotContainsStringIgnoringCase( ' style=', $out );
		$this->assertStringNotContainsStringIgnoringCase( ' target=', $out );
	}

	public function test_normal_formatting_survives(): void {
		$html = '<p>Ein <strong>wichtiger</strong> und <em>kursiver</em> Text<br />mit Zeilenumbruch.</p><h2>Titel</h2><blockquote>Zitat</blockquote>';
		$this->assertSame( $html, $this->kses( $html ) );
	}

	public function test_lists_survive(): void {
		$html = '<ul><li>eins</li><li>zwei <b>fett</b></li></ul><ol start="3"><li>drei</li></ol>';
		$this->assertSame( $html, $this->kses( $html ) );
	}

	public function test_links_survive(): void {
		foreach ( array( 'https://example.org/a?b=1&#038;c=2', 'http://example.org/', 'mailto:info@example.org', 'tel:+4989123456', '/relativ/pfad', '//example.org/pfad' ) as $url ) {
			$html = '<a href="' . $url . '" title="Titel">Link</a>';
			$this->assertSame( $html, $this->kses( $html ), $url );
		}
	}

	public function test_markup_of_the_detail_block_survives(): void {
		// Taken from real json?ID= responses: line breaks with a newline, the equipment icon, the place image block.
		$html = "Kirche Deutschenbora<br />\nMahlitzscher Straße 4<br />\n01683 Nossen OT Deutschenbora";
		$this->assertSame( $html, $this->kses( $html ) );

		$html = '<img class="equipicon" title="Rollstuhlgeeignet" alt="Rollstuhlgeeignet" src="//kalender.evlks.de/bundles/vket/images/pictogramme/rollstuhlgerecht.png" />';
		$this->assertSame( $html, $this->kses( $html ) );

		$html = '<div id="et_place_image"><img aria-describedby="pl1703" src="//h.test/a.jpg" alt="Kirche" /><span id="pl1703" class="et_caption">Foto: X</span></div>';
		$this->assertSame( $html, $this->kses( $html ) );
	}

	public function test_plain_text_is_not_changed(): void {
		$text = "Zeile 1\r\nZeile 2 – „Zitat“ & mehr";
		$this->assertSame( "Zeile 1\r\nZeile 2 – „Zitat“ &amp; mehr", $this->kses( $text ) );
	}

	public function test_unknown_tags_lose_the_tag_but_keep_the_text(): void {
		$this->assertSame( 'Text', $this->kses( '<marquee>Text</marquee>' ) );
	}

	public function test_a_widened_allowlist_is_used(): void {
		$this->require_real_kses();
		Filters\expectApplied( Evangtermine_Kses::FILTER_ALLOWED_HTML )->once()->andReturn( array( 'mark' => array() ) );
		$this->assertSame( '<mark>x</mark>b', Evangtermine_Kses::filter( '<mark>x</mark><b>b</b>' ) );
	}
}
