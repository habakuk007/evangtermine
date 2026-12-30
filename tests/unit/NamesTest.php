<?php
/**
 * Tests for the names of organizers and deaneries in the settings (issue #341).
 *
 * @package evangtermine
 */

class NamesTest extends Et_Data_Test_Case {

	public function test_organisers(): void {
		$layer                      = $this->make_layer();
		$layer->answers['vid=3123'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$layer->answers['vid=5']    = array( 200, '[]' );
		// Another organizer in the answer: its name would be wrong.
		$layer->answers['vid=6'] = array( 200, $this->list_body( array( $this->raw_event() ) ) );
		$layer->answers['vid=7'] = 'timeout';
		$value                   = '3123, 5,6,7, all,abc,3123';

		$unknown = array_fill_keys( array( 3123, 5, 6, 7 ), null );
		$this->assertSame( $unknown, Evangtermine_Names::known( 'vid', $value ) );
		$this->assertCount( 0, $layer->rounds );

		Evangtermine_Names::load( 'vid', $value, $layer );
		$expected = array(
			3123 => 'Kirchengemeinde',
			5    => '',
			6    => '',
			7    => null,
		);
		$this->assertSame( $expected, Evangtermine_Names::known( 'vid', $value ) );
		$this->assertCount( 1, $layer->rounds, 'All organizers at the same time.' );
		$this->assertStringContainsString( 'own=own', current( $layer->rounds[0] )['url'] );

		// Only the one without an answer is asked again.
		$layer->answers['vid=7'] = array( 200, '[]' );
		$before                  = $layer->count_requests( 'vid=3123' );
		Evangtermine_Names::load( 'vid', $value, $layer );
		$this->assertSame( '', Evangtermine_Names::known( 'vid', $value )[7] );
		$this->assertSame( $before, $layer->count_requests( 'vid=3123' ) );

		// The same number at another host is another organizer.
		$this->options['ethost'] = 'other.example.test';
		$this->assertSame( array( 3123 => null ), Evangtermine_Names::known( 'vid', '3123' ) );
	}

	public function test_deaneries(): void {
		$layer = $this->make_layer();
		Evangtermine_Names::load( 'region', '407,123', $layer );
		$this->assertSame( array_fill_keys( array( 407, 123 ), null ), Evangtermine_Names::known( 'region', '407,123' ), 'No answer: nothing is stored.' );
		Evangtermine_Names::load( 'region', '407,123', $layer );
		$this->assertCount( 1, $layer->rounds, 'A pause after an attempt.' );
		$this->transients = array();

		$layer                                = $this->make_layer();
		$layer->answers['subregions.json'] = array( 200, '[{"id":407,"name":"Weilheim"},{"id":19022,"name":"Bielefeld"}]' );
		Evangtermine_Names::load( 'region', '407,123', $layer );
		$this->assertSame(
			array(
				407 => 'Weilheim',
				123 => '',
			),
			Evangtermine_Names::known( 'region', '407,123' )
		);
		Evangtermine_Names::load( 'region', '19022', $layer );
		$this->assertSame( array( 19022 => 'Bielefeld' ), Evangtermine_Names::known( 'region', '19022' ) );
	}

	public function test_empty_values_and_many_ids(): void {
		$this->assertSame( array(), Evangtermine_Names::known( 'vid', '' ) );
		$this->assertSame( array(), Evangtermine_Names::known( 'vid', 'all' ) );
		$this->assertCount( Evangtermine_Names::MAX, Evangtermine_Names::known( 'vid', implode( ',', range( 1, 50 ) ) ) );
	}

	public function test_names_in_a_scope(): void {
		$rows  = array(
			array( 'vid' => '3123,5' ),
			array( 'region' => 'all' ),
		);
		$known = array(
			'vid' => array(
				3123 => 'Kirchengemeinde',
				5    => '',
			),
		);
		$this->assertSame( 'Organizer 3123 (Kirchengemeinde), 5; All deaneries', Evangtermine_Upgrade::describe( $rows, $known ) );
		$this->assertSame( 'Organizer 3123, 5; All deaneries', Evangtermine_Upgrade::describe( $rows ) );
	}
}
