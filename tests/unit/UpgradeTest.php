<?php
/**
 * Tests for the upgrade to 4.0 (issue #123): which mode a site gets and which scope is taken over.
 *
 * @package evangtermine
 */

use Brain\Monkey\Functions;

require_once ET_BASE_PATH . '/application/helper/class.evangtermine_basepage.php';
require_once ET_BASE_PATH . '/application/controllers/class.evangtermine_eventpage.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_places.php';
require_once ET_BASE_PATH . '/application/helper/class.evangtermine_upgrade.php';

class UpgradeTest extends Et_Data_Test_Case {

	/**
	 * Version the upgrade sees.
	 *
	 * @var string
	 */
	private $version = '4.0.0';

	/**
	 * Whether the user may manage options.
	 *
	 * @var bool
	 */
	private $admin = true;

	protected function setUp(): void {
		parent::setUp();
		Functions\when( 'delete_option' )->justReturn( true );
		$this->version = '4.0.0';
		$this->options = array();
		Functions\when( 'apply_filters' )->alias(
			function ( $hook, $value = null ) {
				if ( 'evangtermine_event_pages_enabled' === $hook ) {
					return false;
				}
				return 'evangtermine_upgrade_version' === $hook ? $this->version : $value;
			}
		);
		Functions\when( 'add_option' )->alias(
			function ( $name, $value ) {
				if ( array_key_exists( $name, $this->options ) ) {
					return false;
				}
				$this->options[ $name ] = $value;
				return true;
			}
		);
		Functions\when( 'admin_url' )->returnArg();
		Functions\when( 'wp_doing_cron' )->justReturn( false );
		Functions\when( 'current_user_can' )->alias(
			function () {
				return $this->admin;
			}
		);
		$GLOBALS['wpdb'] = new class() {
			public $posts = 'wp_posts';

			public function esc_like( $text ) {
				return $text;
			}

			public function prepare( $query ) {
				return $query;
			}

			public function get_results() {
				return array();
			}
		};
	}

	protected function tearDown(): void {
		unset( $GLOBALS['wpdb'] );
		parent::tearDown();
	}

	/**
	 * @dataProvider sites
	 */
	public function test_mode_of_the_site( array $options, string $mode, string $result ): void {
		$this->options = $options;
		Evangtermine_Upgrade::maybe_run();
		$this->assertSame( $mode, $this->options['evangtermine_mode'] );
		$this->assertSame( $result, $this->options[ Evangtermine_Upgrade::OPTION ]['mode'] );

		// Only once: a later choice of the admin stays.
		$this->options['evangtermine_mode'] = 'compat';
		Evangtermine_Upgrade::maybe_run();
		$this->assertSame( 'compat', $this->options['evangtermine_mode'] );
	}

	public static function sites(): array {
		return array(
			'3.x with settings'          => array( array( 'vid' => '952' ), 'json', Evangtermine_Upgrade::SWITCHED ),
			'compatibility mode stored'  => array(
				array(
					'vid'               => '952',
					'evangtermine_mode' => 'compat',
				),
				'compat',
				Evangtermine_Upgrade::KEPT,
			),
			'notice dismissed'           => array(
				array(
					'vid'                                => '952',
					'evangtermine_mode_notice_dismissed' => '1',
				),
				'compat',
				Evangtermine_Upgrade::KEPT,
			),
			'JSON mode since 3.7'        => array(
				array(
					'vid'               => '952',
					'evangtermine_mode' => 'json',
				),
				'json',
				Evangtermine_Upgrade::SILENT,
			),
			'empty option of the widget' => array( array( 'widget_etwidget' => array( '_multiwidget' => 1 ) ), 'json', Evangtermine_Upgrade::SILENT ),
			'new site without anything'  => array( array(), 'json', Evangtermine_Upgrade::SILENT ),
		);
	}

	public function test_nothing_happens_before_4_0(): void {
		$this->version = '3.9.0';
		$this->options = array( 'vid' => '952' );
		Evangtermine_Upgrade::maybe_run();
		$this->assertSame( array( 'vid' => '952' ), $this->options );
	}

	public function test_only_an_administrator_starts_it(): void {
		$this->admin   = false;
		$this->options = array( 'vid' => '952' );
		Evangtermine_Upgrade::maybe_run();
		$this->assertSame( array( 'vid' => '952' ), $this->options );

		// A cron job has no user.
		Functions\when( 'wp_doing_cron' )->justReturn( true );
		Evangtermine_Upgrade::maybe_run();
		$this->assertSame( 'json', $this->options['evangtermine_mode'] );
	}

	public function test_an_interrupted_upgrade_is_repeated(): void {
		$this->options = array(
			'vid'                        => '952',
			'evangtermine_mode'          => 'json',
			Evangtermine_Upgrade::OPTION => array(
				'mode'    => Evangtermine_Upgrade::SWITCHED,
				'scope'   => array(),
				'started' => time(),
			),
		);
		Evangtermine_Upgrade::maybe_run();
		$this->assertArrayHasKey( 'started', $this->options[ Evangtermine_Upgrade::OPTION ], 'another request may still be busy' );

		$this->options[ Evangtermine_Upgrade::OPTION ]['started'] = time() - 3600;
		Evangtermine_Upgrade::maybe_run();
		$this->assertArrayNotHasKey( 'started', $this->options[ Evangtermine_Upgrade::OPTION ] );
		$this->assertSame( Evangtermine_Upgrade::SWITCHED, $this->options[ Evangtermine_Upgrade::OPTION ]['mode'] );
	}

	public function test_places_in_the_compatibility_mode_do_not_count(): void {
		$place = array(
			'params'     => array( 'vid' => '952' ),
			'attributes' => array( 'mode' => 'compat' ),
		);
		$this->assertSame( array(), Evangtermine_Upgrade::scope_of( array( $place ) ) );
	}

	public function test_scope_from_the_places(): void {
		$place = static function ( array $params ) {
			return array( 'params' => $params );
		};
		$this->assertSame(
			array( array( 'vid' => '555,777,952' ), array( 'region' => '407' ) ),
			Evangtermine_Upgrade::scope_of(
				array(
					$place( array( 'vid' => '952' ) ),
					$place(
						array(
							'vid'    => 'all',
							'region' => '407',
						)
					),
					$place( array( 'vid' => 'all' ) ),
					$place( array( 'region' => 'all' ) ),
					$place(
						array(
							'vid'    => '777',
							'region' => 'all',
						)
					),
					$place(
						array(
							'vid'  => '555',
							'dest' => 'intern',
						)
					),
				)
			)
		);
		$this->assertSame( array(), Evangtermine_Upgrade::scope_of( array( $place( array( 'vid' => 'all' ) ) ) ) );
	}

	/**
	 * Settings: the button "Include these events" (issue #291).
	 */
	public function test_extend_keeps_the_scope_and_names_what_cannot_be_added(): void {
		$place  = static function ( $label, array $params ) {
			return array(
				'label'  => $label,
				'params' => $params,
			);
		};
		$result = Evangtermine_Places::extend(
			new Evangtermine_Scope( array( 'vid' => '952' ) ),
			array(
				$place( 'other', array( 'vid' => '777' ) ),
				$place(
					'both',
					array(
						'vid'    => '555',
						'region' => '407',
					)
				),
				$place( 'whole', array( 'vid' => 'all' ) ),
				$place(
					'internal',
					array(
						'vid'  => '777',
						'dest' => 'all',
					)
				),
				$place( 'broken', array( 'vid' => '777,x' ) ),
			)
		);
		$both   = array(
			'vid'    => '555',
			'region' => '407',
		);
		$this->assertSame( array( array( 'vid' => '777,952' ), $both ), $result['scope']->alternatives() );
		$this->assertSame( array( array( 'vid' => '777' ), $both ), $result['added'] );
		$this->assertSame( array( 'whole', 'broken' ), array_column( $result['left'], 'label' ) );
	}

	public function test_extend_adds_no_row_for_a_place_that_a_wider_one_covers(): void {
		$narrow = array(
			'params' => array(
				'vid'    => '777',
				'region' => '407',
			),
		);
		$wide   = array( 'params' => array( 'vid' => '777' ) );
		$result = Evangtermine_Places::extend( new Evangtermine_Scope( array( 'vid' => '952' ) ), array( $narrow, $wide ) );
		$this->assertSame( array( array( 'vid' => '777,952' ) ), $result['scope']->alternatives() );
		$this->assertSame( array(), $result['left'] );
	}

	public function test_extend_does_not_drop_a_row_of_a_full_table(): void {
		$rows = array();
		for ( $i = 1; $i <= Evangtermine_Scope::MAX_ALTERNATIVES; $i++ ) {
			$rows[] = array(
				'vid'    => (string) $i,
				'region' => '407',
			);
		}
		$scope  = new Evangtermine_Scope( $rows );
		$result = Evangtermine_Places::extend( $scope, array( array( 'params' => array( 'vid' => '777' ) ) ) );
		$this->assertSame( $scope->alternatives(), $result['scope']->alternatives() );
		$this->assertSame( array(), $result['added'] );
		$this->assertCount( 1, $result['left'] );
	}
}
