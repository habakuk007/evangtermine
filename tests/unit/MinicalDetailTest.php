<?php
/**
 * Tests for Evangtermine_MinicalProxy::rewriteDetailHtml(): the popup of [et_minical] loads no stylesheet or script
 * from the calendar host (#143).
 *
 * @package evangtermine
 */

require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_minicalproxy.php';

class MinicalDetailTest extends Et_Test_Case {

	const BASE  = 'https://www.evangelische-termine.de';
	// Output of the plugins_url() stub and ET_VERSION from tests/unit/bootstrap.php; adjust both if the bootstrap changes.
	const STYLE = '<link rel="stylesheet" href="https://example.test/wp-content/plugins/evangtermine/assets/styles/et_minical_detail.css?ver=0.0.0-test">';

	private function rewrite( $html ) {
		return Evangtermine_MinicalProxy::rewriteDetailHtml( $html, self::BASE );
	}

	public function test_remote_assets_are_replaced_by_the_bundled_stylesheet() {
		$html = '<!DOCTYPE html><html><head lang="de"><meta charset="UTF-8" />'
			. '<link rel="icon" href="https://www.evangelische-termine.de/bundles/vket/images/favicon.ico" type="image/x-icon" />'
			. '<link rel="canonical" href="https://www.evangelische-termine.de/d-1"/>'
			. '<LINK rel="stylesheet" href="/bundles/vket/css/bt/bootstrap-et.min.css" />'
			. "<link\nrel='stylesheet' media='print' href='/bundles/vket/css/print.css'>"
			. '<style>@import url("//cdn.example/x.css"); body{}</style>'
			. '<script type="text/javascript" src="/bundles/vket/js/jquery/jquery.min.js"></script>'
			. "<script language=\"javascript\">\nfunction ET_openWindow(u){window.open(u);}\n</script>"
			. '<script src="//cdn.example/a.js"/>'
			. '</head><body><script type="application/ld+json">{"name":"x"}</script>'
			. '<h1>Titel</h1><a href="/ical-1">iCal</a></body></html>';

		$out = $this->rewrite( $html );

		$this->assertSame(
			'<!DOCTYPE html><html><head lang="de"><base href="https://www.evangelische-termine.de/">' . self::STYLE
			. '<meta charset="UTF-8" /></head><body><h1>Titel</h1><a href="/ical-1">iCal</a></body></html>',
			$out
		);
	}

	public function test_removing_a_tag_does_not_assemble_a_new_one() {
		$out = $this->rewrite( '<head></head><body><scr<script></script>ipt src="https://evil.example/a.js"></script><li<link>nk rel="stylesheet" href="//evil.example/a.css"><sty<style></style>le>@import "//evil.example/b.css";</style>ok</body>' );
		// Left-over text is harmless; no tag may reference the other host, and no <script> or <style> may remain.
		$this->assertDoesNotMatchRegularExpression( '#<[^>]*evil\.example#i', $out );
		$this->assertDoesNotMatchRegularExpression( '#<(script|style)\b#i', $out );
		$this->assertSame( 1, preg_match_all( '#<link\b#i', $out ) );
		$this->assertStringContainsString( 'ok</body>', $out );
	}

	public function test_a_meta_refresh_is_removed() {
		$out = $this->rewrite( '<head><meta http-equiv="refresh" content="0;url=\'/fehler\'" /><META HTTP-EQUIV=Refresh content="1"></head><body>x</body>' );
		$this->assertStringNotContainsStringIgnoringCase( 'refresh', $out );
		$this->assertStringContainsString( '<body>x</body>', $out );
	}

	public function test_without_head_the_base_and_the_stylesheet_come_first() {
		$this->assertSame(
			'<base href="https://www.evangelische-termine.de/">' . self::STYLE . '<header><p>x</p></header>',
			$this->rewrite( '<header><script src="/a.js"></script><p>x</p></header>' )
		);
	}

	public function test_dollar_signs_in_the_base_are_kept_literally() {
		$out = Evangtermine_MinicalProxy::rewriteDetailHtml( '<head></head>', 'https://cal.example/$1' );
		$this->assertStringContainsString( '<base href="https://cal.example/$1/">', $out );
	}

	// Markup of the module detail-bt of the calendar host (December 2026), with the raw address line.
	private function place_markup( $address_paragraph ) {
		return '<head></head><aside class="col-md-4"><h2 class="h4 fw-bold mb-4">Ort</h2>' . "\n" . '<div class="mb-4">' . "\n"
			. '<p class="fw-bold mb-1" data-cy="place_name">Digital, online</p>' . $address_paragraph . "\n\n"
			. '<p class="mb-2">, Hinweis,  zum Ort,</p>' . "\n" . '<p></p></div></aside>'
			. '<div class="detailttext"><p class="mb-3">,  Text der Beschreibung,</p></div>';
	}

	/**
	 * @dataProvider address_lines
	 */
	public function test_the_address_line_has_no_stray_commas( $raw, $expected ) {
		$before = "\n" . '<p class="mb-3">';
		$out    = $this->rewrite( $this->place_markup( $before . $raw . '</p>' ) );
		$clean  = '' === $expected ? '' : $before . $expected . '</p>';
		// Compares the whole page, so the texts around the address line must be unchanged as well.
		$this->assertStringEndsWith( substr( $this->place_markup( $clean ), strlen( '<head></head>' ) ), $out );
	}

	public static function address_lines() {
		return array(
			'town only'                 => array( ',  Fürth', 'Fürth' ),
			'zip and town'              => array( ', 92637 Weiden', '92637 Weiden' ),
			'street, zip and town'      => array( 'Lange Str. 81, 90762 Fürth', 'Lange Str. 81, 90762 Fürth' ),
			'street and town'           => array( 'Lange Str. 81,  Fürth', 'Lange Str. 81, Fürth' ),
			'street only'               => array( 'Lange Str. 81,  ', 'Lange Str. 81' ),
			'no address'                => array( ',  ', '' ),
			'comma inside the street'   => array( 'Hof 3, Haus à, 90762 Fürth', 'Hof 3, Haus à, 90762 Fürth' ),
			'dollar sign and backslash' => array( ', $1 \\1', '$1 \\1' ),
		);
	}

	public function test_an_unknown_address_markup_is_left_alone() {
		$markup = $this->place_markup( '<div>,  Fürth</div>' );
		$this->assertStringEndsWith( substr( $markup, strlen( '<head></head>' ) ), $this->rewrite( $markup ) );
	}
}
