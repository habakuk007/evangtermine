<?php
/**
 * Tests for the AMP link rewrite of Evangtermine_Query (#166): makeLinksAmpCompatible() (private) and isAmpRequest().
 *
 * @package evangtermine
 */

use Brain\Monkey\Filters;

class AmpLinksTest extends Et_Test_Case {

	const TEASER_LINK = '<a href="javascript:;" OnClick="ET_openWindow(\'https://www.evangelische-termine.de/veranstaltung_im_detail1001.html?PHPSESSID=&popup=1&css=none\',\'Detail\',\'toolbar=no,width=600\');" class="et_link_title">Offener Kreis</a>';

	const PANELS_HTML = '<div id="et_detailcontainer">
  	<div id="et_detailwrapper" class="panel panel-default center-block">
      <div class="panel-heading"><h3>Details</h3></div>
      <div class="panel-body" id="et_detailcontent"></div>
  	</div>
  </div>
  <p><a class="btn detailbutton" href="javascript:showDetail(1001);">Details</a></p>';

	private function rewrite( $html, $module ) {
		$query = $this->make_query( array( 'vid' => '1' ) );
		$query->setFilename( $module );
		return $this->call_private( $query, 'makeLinksAmpCompatible', array( $html ) );
	}

	public function test_teaser_link_becomes_a_plain_link_without_popup_parameters() {
		$result = $this->rewrite( self::TEASER_LINK, ET_TEASER_MODUL );

		$this->assertSame(
			'<a href="https://www.evangelische-termine.de/veranstaltung_im_detail1001.html" target="_blank" rel="noopener" class="et_link_title">Offener Kreis</a>',
			$result
		);
	}

	public function test_teaser_link_with_changed_markup_stays_unchanged() {
		// The rewrite depends on the current markup of the service; with a different one nothing is touched (no fatal, no half link).
		$html = '<a onclick="ET_openWindow(\'https://www.evangelische-termine.de/veranstaltung_im_detail1001.html\')" href="javascript:;">x</a>';
		$this->assertSame( $html, $this->rewrite( $html, ET_TEASER_MODUL ) );
	}

	public function test_teaser_link_to_a_non_http_address_stays_unchanged() {
		$html = str_replace( 'https://', 'javascript://', self::TEASER_LINK );
		$this->assertSame( $html, $this->rewrite( $html, ET_TEASER_MODUL ) );
	}

	public function test_panels_link_uses_the_configured_host_and_the_overlay_is_removed() {
		$result = $this->rewrite( self::PANELS_HTML, ET_PANEL_MODUL );

		$this->assertStringContainsString( 'href="https://www.evangelische-termine.de/veranstaltung_im_detail1001.html" target="_blank" rel="noopener"', $result );
		$this->assertStringNotContainsString( 'et_detailcontainer', $result );
		$this->assertStringNotContainsString( 'javascript:', $result );
		$this->assertStringContainsString( 'Details</a></p>', $result );
	}

	public function test_other_modules_are_not_touched() {
		$html = self::TEASER_LINK . self::PANELS_HTML;
		$this->assertSame( $html, $this->rewrite( $html, ET_VERANSTALTER_MODUL ) );
	}

	public function test_amp_request_is_false_without_the_amp_plugin() {
		$this->assertFalse( Evangtermine_Query::isAmpRequest() );
	}

	public function test_filter_can_switch_the_amp_mode_on() {
		Filters\expectApplied( 'evangtermine_is_amp' )->once()->with( false )->andReturn( true );
		$this->assertTrue( Evangtermine_Query::isAmpRequest() );
	}
}
