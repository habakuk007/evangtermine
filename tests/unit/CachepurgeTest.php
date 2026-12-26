<?php
/**
 * Clearing after an installation of the plugin (issue #305).
 *
 * @package evangtermine
 */

use Brain\Monkey\Actions;

class CachepurgeTest extends Et_Data_Test_Case {

	protected function setUp(): void {
		parent::setUp();
		// The clearing deletes the stored answers in the database.
		$GLOBALS['wpdb'] = new class() { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Stand-in for the database.
			/** @var string */
			public $options = 'wp_options';

			public function __call( $name, $arguments ) {
				return 'esc_like' === $name ? $arguments[0] : 0;
			}
		};
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	public static function stored_values(): array {
		return array(
			'before the option existed'       => array( null ),
			'older version'                   => array( '3.8.0' ),
			'same version, without a build'   => array( ET_VERSION ),
			'same version, build of a ZIP'    => array( ET_VERSION . '|0123456789ab' ),
			'same version from WordPress.org' => array( ET_VERSION . '|' ),
		);
	}

	/**
	 * @dataProvider stored_values
	 */
	public function test_other_code_clears_once( $stored ): void {
		if ( null !== $stored ) {
			$this->options[ Evangtermine_Cachepurge::OPTION_VERSION ] = $stored;
		}
		Actions\expectDone( 'evangtermine_cache_cleared' )->once();
		Evangtermine_Cachepurge::check_version();
		Evangtermine_Cachepurge::check_version();
		$this->assertSame( ET_VERSION . '|' . ET_BUILD, $this->options[ Evangtermine_Cachepurge::OPTION_VERSION ] );
	}

	public function test_the_same_code_does_not_clear(): void {
		$this->options[ Evangtermine_Cachepurge::OPTION_VERSION ] = ET_VERSION . '|' . ET_BUILD;
		Actions\expectDone( 'evangtermine_cache_cleared' )->never();
		Evangtermine_Cachepurge::check_version();
		$this->assertSame( ET_VERSION . '|' . ET_BUILD, $this->options[ Evangtermine_Cachepurge::OPTION_VERSION ] );
	}
}
