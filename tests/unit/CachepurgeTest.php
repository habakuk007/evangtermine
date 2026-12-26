<?php
/**
 * Clearing after an installation of the plugin (issue #305).
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

class CachepurgeTest extends Et_Data_Test_Case {

	/** @var array Site options: one value for the whole network. */
	private $network = array();

	protected function setUp(): void {
		parent::setUp();
		$this->network = array();
		// The clearing deletes the stored answers in the database.
		$GLOBALS['wpdb'] = new class() { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Stand-in for the database.
			/** @var string */
			public $options = 'wp_options';

			public function __call( $name, $arguments ) {
				return 'esc_like' === $name ? $arguments[0] : 0;
			}
		};
		Functions\when( 'plugin_basename' )->justReturn( 'evangtermine/evangtermine.php' );
		Functions\when( 'get_site_option' )->alias(
			function ( $name ) {
				return $this->network[ $name ] ?? false;
			}
		);
		Functions\when( 'update_site_option' )->alias(
			function ( $name, $value ) {
				$this->network[ $name ] = $value;
				return true;
			}
		);
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/** Whether the next request clears: it does so if the stored value changes. */
	private function request_clears(): bool {
		$before = $this->options[ Evangtermine_Cachepurge::OPTION_VERSION ] ?? null;
		Evangtermine_Cachepurge::check_version();
		return $before !== $this->options[ Evangtermine_Cachepurge::OPTION_VERSION ];
	}

	private function installed( string $folder ): object {
		return (object) array( 'result' => array( 'destination_name' => $folder ) );
	}

	public function test_an_installation_with_the_same_version_clears_once(): void {
		// The version before stored only its number: the first request of the new code clears.
		$this->options[ Evangtermine_Cachepurge::OPTION_VERSION ] = ET_VERSION;
		$this->assertTrue( $this->request_clears() );
		$this->assertFalse( $this->request_clears() );

		$install = array(
			'type'   => 'plugin',
			'action' => 'install',
		);
		Evangtermine_Cachepurge::on_install( $this->installed( 'evangtermine' ), $install );
		$this->assertTrue( $this->request_clears() );
		$this->assertFalse( $this->request_clears() );
	}

	public function test_updates_of_this_plugin_count_others_do_not(): void {
		$cases = array(
			array( 'evangtermine', array( 'type' => 'theme' ), false ),
			array( 'other', array( 'type' => 'plugin' ), false ),
			array( '', array( 'type' => 'plugin', 'plugins' => array( 'other/other.php' ) ), false ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One case per line.
			array( '', array( 'type' => 'plugin', 'plugins' => array( 'other/other.php', 'evangtermine/evangtermine.php' ) ), true ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One case per line.
			array( '', array( 'type' => 'plugin', 'plugin' => 'evangtermine/evangtermine.php' ), true ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One case per line.
			array( 'evangtermine', null, false ),
		);
		foreach ( $cases as $index => $case ) {
			$this->network = array();
			Evangtermine_Cachepurge::on_install( $this->installed( $case[0] ), $case[1] );
			$this->assertSame( $case[2], isset( $this->network[ Evangtermine_Cachepurge::OPTION_INSTALLED ] ), 'Case ' . $index );
		}
		Evangtermine_Cachepurge::on_install( null, array( 'type' => 'plugin' ) );
		// A failed installation: the result is an error or null.
		Evangtermine_Cachepurge::on_install( (object) array( 'result' => null ), array( 'type' => 'plugin' ) );
		$this->assertSame( array(), $this->network );
	}
}
