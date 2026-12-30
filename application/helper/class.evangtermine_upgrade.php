<?php
/**
 * One-time upgrade of a site to 4.0 (issue #123).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Switches an updated site to the JSON mode, unless it chose the compatibility mode (D31), creates the base page and fills
 * in an empty scope from the shortcodes and widgets of the site (D32). Then a notice says what happened and leads back.
 *
 * Runs once per site, in the administration or in a background job (automatic updates), never on a page of the site. Until
 * then the site keeps its output: without a stored mode the compatibility mode applies.
 */
class Evangtermine_Upgrade {

	/**
	 * Option: result of the upgrade. Its existence is also the lock that keeps two requests from doing it twice; the key
	 * `started` is there until the upgrade has ended.
	 */
	const OPTION = 'evangtermine_upgrade';

	const ACTION_BACK    = 'et_upgrade_back';
	const ACTION_DISMISS = 'et_upgrade_dismiss';

	/**
	 * Results: the mode was switched, the compatibility mode was kept, nothing to say about the mode.
	 */
	const SWITCHED = 'switched';
	const KEPT     = 'kept';
	const SILENT   = 'silent';

	// Seconds after which an upgrade that did not end (time or memory limit) is tried again.
	const RETRY_AFTER = 600;

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function register() {
		// Before the base page looks at the mode (admin_init, default priority).
		add_action( 'admin_init', array( __CLASS__, 'maybe_run' ), 1 );
		if ( self::is_background() ) {
			add_action( 'init', array( __CLASS__, 'maybe_run' ), 20 );
		}
		if ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'show_notice' ) );
			add_action( 'admin_post_' . self::ACTION_BACK, array( __CLASS__, 'go_back' ) );
			add_action( 'admin_post_' . self::ACTION_DISMISS, array( __CLASS__, 'dismiss' ) );
		}
	}

	/**
	 * Does the upgrade if this version has event pages and the site was not upgraded yet.
	 *
	 * @return void
	 */
	public static function maybe_run() {
		/**
		 * Filters the version that decides about the upgrade to 4.0. Internal: the tests of the versions before 4.0.0 use it.
		 *
		 * @param string $version Version of the plugin.
		 */
		$version = (string) apply_filters( 'evangtermine_upgrade_version', ET_VERSION );
		if ( version_compare( $version, '4.0.0', '<' ) ) {
			return;
		}
		$last = get_option( self::OPTION );
		if ( false !== $last && ( empty( $last['started'] ) || time() - (int) $last['started'] < self::RETRY_AFTER ) ) {
			return;
		}
		// In the administration not for a visitor's AJAX request or for an editor: it creates a page and reads all content.
		if ( ! self::is_background() && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$lock = array(
			'mode'    => self::SILENT,
			'started' => time(),
		);
		// False if another request was faster.
		if ( false === $last && ! add_option( self::OPTION, $lock ) ) {
			return;
		}
		update_option( self::OPTION, self::run( is_array( $last ) && isset( $last['mode'] ) && self::SWITCHED === $last['mode'] ) );
		// Also if no setting has changed: a site that already used the JSON mode now links to the event pages.
		// Not at the end of the request: some page cache plugins purge with a header.
		Evangtermine_Cachepurge::purge_page_caches();
	}

	/**
	 * Whether this is a cron job or WP-CLI.
	 *
	 * @return bool
	 */
	private static function is_background() {
		return wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
	}

	/**
	 * The upgrade. Every step can be repeated.
	 *
	 * @param bool $switched Whether an earlier attempt that did not end has already switched the mode.
	 * @return array Keys: `mode` (see the constants), `scope` (alternatives that were taken from the site), `incomplete`
	 *               (bool, not every page was read), `truncated` (bool, not every alternative fits).
	 */
	private static function run( $switched ) {
		$result = array(
			'mode'  => $switched ? self::SWITCHED : self::SILENT,
			'scope' => array(),
		);
		$stored = Evangtermine_Mode::normalize( get_option( Evangtermine_Mode::OPTION ) );
		$chosen = Evangtermine_Mode::COMPAT === $stored || ( null === $stored && get_option( Evangtermine_Mode::NOTICE_OPTION ) );
		if ( $chosen ) {
			self::store_mode( Evangtermine_Mode::COMPAT );
			$result['mode'] = self::KEPT;
			return $result;
		}

		$scope  = Evangtermine_Scope::from_options();
		$places = $scope->is_empty() || null === $stored ? Evangtermine_Places::find() : array();
		if ( null === $stored ) {
			// A site of a network that was created after the activation has nothing of 3.x: nothing changes for it.
			$result['mode'] = empty( $places ) && ! self::has_settings() ? self::SILENT : self::SWITCHED;
			// Stored before the mode: an attempt that ends here must not take "json" for an earlier choice.
			update_option( self::OPTION, array_merge( $result, array( 'started' => time() ) ) );
			self::store_mode( Evangtermine_Mode::JSON );
		}
		if ( $scope->is_empty() ) {
			$found = self::scope_of( $places, $result['truncated'] );
			// Nothing usable: the notice of the base page asks for the scope (Evangtermine_Basepage::show_notices()).
			if ( ! empty( $found ) ) {
				update_option( Evangtermine_Scope::OPTION, $found );
				$result['scope']      = $found;
				$result['incomplete'] = Evangtermine_Places::is_incomplete();
			}
		}
		Evangtermine_Basepage::on_activation();
		// WP-CLI and cron: `init` has already registered the rules, without a base page. Another plugin may build and
		// store the rules later in this request, and the flag for the flush is gone by then.
		Evangtermine_Eventpage::add_rules();
		return $result;
	}

	/**
	 * Whether the site has stored settings of 3.x. WordPress itself stores an empty option for every registered widget, so
	 * the widget does not count here; one that is in use is among the places.
	 *
	 * @return bool
	 */
	private static function has_settings() {
		foreach ( array_diff( Evangtermine_Mode::LEGACY_OPTIONS, array( 'widget_etwidget' ) ) as $name ) {
			if ( false !== get_option( $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Stores the mode. Not with update_option() alone: the settings page does not store the compatibility mode as long as
	 * none was stored (evangtermine_keep_mode_unset()).
	 *
	 * @param string $mode Mode.
	 * @return void
	 */
	private static function store_mode( $mode ) {
		if ( ! add_option( Evangtermine_Mode::OPTION, $mode ) ) {
			update_option( Evangtermine_Mode::OPTION, $mode );
		}
	}

	/**
	 * The scope that covers the places of the site: one alternative per place. The whole calendar is never taken over, and
	 * neither are places that stay in the compatibility mode, which do not link to pages.
	 *
	 * @param array[] $places    See Evangtermine_Places::find().
	 * @param bool    $truncated Set to true if not every alternative fits into the scope.
	 * @return array[] Alternatives, empty if there is nothing usable.
	 */
	public static function scope_of( array $places, &$truncated = false ) {
		$rows = array();
		foreach ( $places as $place ) {
			$params = $place['params'];
			if ( isset( $place['attributes'] ) && Evangtermine_Mode::COMPAT === Evangtermine_Mode::normalize( Evangtermine_Mode::override_from( $place['attributes'] ) ) ) {
				continue;
			}
			$row = Evangtermine_Scope::normalise( $params );
			if ( isset( $row['region'] ) && 'all' === $row['region'] ) {
				unset( $row['region'] );
			}
			if ( ! empty( $row ) ) {
				$rows[] = $row;
			}
		}
		$scope     = new Evangtermine_Scope( $rows );
		$truncated = $scope->is_truncated();
		return $scope->alternatives();
	}

	/**
	 * Prints the notice until it is dismissed.
	 *
	 * @return void
	 */
	public static function show_notice() {
		$result = get_option( self::OPTION );
		if ( ! is_array( $result ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$result = array_merge(
			array(
				'mode'  => self::SILENT,
				'scope' => array(),
			),
			$result
		);
		$texts  = array();
		$links  = array();
		$page   = admin_url( 'options-general.php?page=options.php' );
		if ( self::KEPT === $result['mode'] ) {
			$texts[] = __( 'New in version 4.0: every event can have its own page on your website. This needs the JSON mode. Your website keeps the compatibility mode, because you chose it. It will be removed in version 5.0.', 'evangtermine' );
			$links[] = array( $page . '#et_option_mode', __( 'Open the setting', 'evangtermine' ) );
		} elseif ( self::SWITCHED === $result['mode'] ) {
			// Without a scope no event has a page; the notice of the base page then asks for it.
			$texts[] = Evangtermine_Scope::from_options()->is_empty()
				? __( 'New in version 4.0: the lists use the templates of the plugin (JSON mode). Please check the pages with your events.', 'evangtermine' )
				: __( 'New in version 4.0: the lists use the templates of the plugin (JSON mode), and every event has its own page on your website. Please check the pages with your events.', 'evangtermine' );
		}
		if ( ! empty( $result['scope'] ) ) {
			/* translators: %s: list such as "Organizer 952; Deanery 407" */
			$texts[] = sprintf( __( 'Events with their own page, taken from your shortcodes and widgets: %s. Please check this in the settings.', 'evangtermine' ), self::describe( $result['scope'] ) );
			if ( ! empty( $result['incomplete'] ) ) {
				/* translators: %d: number of pages */
				$texts[] = sprintf( __( 'Only the first %d pages with a shortcode were checked.', 'evangtermine' ), Evangtermine_Places::MAX_POSTS );
			}
			if ( ! empty( $result['truncated'] ) ) {
				/* translators: %d: number of rows */
				$texts[] = sprintf( __( 'Only the first %d rows are used.', 'evangtermine' ), Evangtermine_Scope::MAX_ALTERNATIVES );
			}
			$links[] = array( $page . '#et_scope', __( 'Check the events with their own page', 'evangtermine' ) );
		}
		if ( empty( $texts ) ) {
			return;
		}
		if ( self::SWITCHED === $result['mode'] && Evangtermine_Mode::is_json() ) {
			$links[] = array( self::action_url( self::ACTION_BACK ), __( 'Back to the compatibility mode', 'evangtermine' ) );
		}
		$links[] = array( self::action_url( self::ACTION_DISMISS ), __( 'Dismiss this notice', 'evangtermine' ) );

		echo '<div class="notice notice-info" id="evangtermine_upgrade_notice"><p><strong>Evangelische Termine:</strong> ' . esc_html( implode( ' ', $texts ) ) . '</p><p>';
		foreach ( $links as $number => $link ) {
			echo ( $number > 0 ? ' | ' : '' ) . '<a href="' . esc_url( $link[0] ) . '">' . esc_html( $link[1] ) . '</a>';
		}
		echo '</p></div>';
	}

	/**
	 * Names the alternatives of a scope.
	 *
	 * @param array[] $rows  Alternatives.
	 * @param array   $known Names of IDs by dimension, see Evangtermine_Names::known().
	 * @return string
	 */
	public static function describe( array $rows, array $known = array() ) {
		$names = array(
			/* translators: %s: organizer IDs */
			'vid'    => __( 'Organizer %s', 'evangtermine' ),
			/* translators: %s: deanery IDs */
			'region' => __( 'Deanery %s', 'evangtermine' ),
			/* translators: %s: number of a church district */
			'kk'     => __( 'Church district %s', 'evangtermine' ),
		);
		$list  = array();
		foreach ( $rows as $row ) {
			$parts = array();
			foreach ( $names as $name => $text ) {
				if ( isset( $row[ $name ] ) ) {
					$ids = array();
					foreach ( explode( ',', $row[ $name ] ) as $id ) {
						$ids[] = empty( $known[ $name ][ $id ] ) ? $id : $id . ' (' . $known[ $name ][ $id ] . ')';
					}
					$parts[] = 'region' === $name && 'all' === $row[ $name ] ? __( 'All deaneries', 'evangtermine' ) : sprintf( $text, implode( ', ', $ids ) );
				}
			}
			$list[] = implode( ' + ', $parts );
		}
		return implode( '; ', $list );
	}

	/**
	 * Address of an action with its nonce.
	 *
	 * @param string $action Action.
	 * @return string
	 */
	private static function action_url( $action ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action ), $action );
	}

	/**
	 * Link "Back to the compatibility mode": the output of 3.x again.
	 *
	 * @return void
	 */
	public static function go_back() {
		self::check( self::ACTION_BACK );
		self::store_mode( Evangtermine_Mode::COMPAT );
		self::finish();
	}

	/**
	 * Link "Dismiss this notice".
	 *
	 * @return void
	 */
	public static function dismiss() {
		self::check( self::ACTION_DISMISS );
		self::finish();
	}

	/**
	 * Capability and nonce.
	 *
	 * @param string $action Action.
	 * @return void
	 */
	private static function check( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'evangtermine' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * The notice does not come back; return to the page of the link.
	 *
	 * @return void
	 */
	private static function finish() {
		update_option( self::OPTION, array( 'mode' => self::SILENT ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}
}
