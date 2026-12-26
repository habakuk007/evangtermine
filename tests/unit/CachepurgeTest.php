<?php
/**
 * Clearing after an installation of the plugin (issue #305).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

class CachepurgeTest extends Et_Data_Test_Case {

	/** @var int Number of clearings. */
	private $cleared = 0;

	protected function setUp(): void {
		parent::setUp();
		$this->cleared = 0;
		Functions\when( 'do_action' )->alias(
			function ( $hook ) {
				$this->cleared += 'evangtermine_cache_cleared' === $hook ? 1 : 0;
			}
		);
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
		Evangtermine_Cachepurge::check_version();
		Evangtermine_Cachepurge::check_version();
		$this->assertSame( 1, $this->cleared );
		$this->assertSame( ET_VERSION . '|' . ET_BUILD, $this->options[ Evangtermine_Cachepurge::OPTION_VERSION ] );
	}

	public function test_the_same_code_does_not_clear(): void {
		$this->options[ Evangtermine_Cachepurge::OPTION_VERSION ] = ET_VERSION . '|' . ET_BUILD;
		Evangtermine_Cachepurge::check_version();
		$this->assertSame( 0, $this->cleared );
		$this->assertSame( ET_VERSION . '|' . ET_BUILD, $this->options[ Evangtermine_Cachepurge::OPTION_VERSION ] );
	}
}
