<?php
/**
 * Base page of the event pages (issue #110): the page that holds the placeholder `[et_detail]`.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates, adopts and watches the base page, keeps its path for the rewrite rules and remembers the previous paths.
 *
 * Every event URL lives below the path of this page (`/<page-path>/YYYY-MM-DD-<title-slug>-<ID>/`), so the rewrite rules
 * must follow the page. The path is kept in an option, so registering the rules never queries the database. Rules are
 * flushed only after the path changed (flag `evangtermine_flush_rules`, handled once on `init`), on activation and on
 * an upgrade, never on every request.
 */
class Evangtermine_Basepage {

	const OPTION_PAGE      = 'evangtermine_page_id';
	const OPTION_CALENDAR  = 'evangtermine_calendar_page';
	const OPTION_FOUND     = 'evangtermine_calendar_found';
	const OPTION_PATH      = 'evangtermine_base_path';
	const OPTION_OLD       = 'evangtermine_old_paths';
	const OPTION_FLUSH     = 'evangtermine_flush_rules';
	const OPTION_VERSION   = 'evangtermine_pages_version';
	const OPTION_NOTICE    = 'evangtermine_page_notice';
	const OPTION_SIGNATURE = 'evangtermine_rules_signature';
	const OPTION_VIEW      = 'evangtermine_base_view';
	const VIEW_PAGE        = 'page';
	const VIEW_REDIRECT    = 'redirect';
	const SHORTCODE        = 'et_detail';
	const MAX_OLD_PATHS    = 5;
	const DEFAULT_SLUG     = 'veranstaltung';
	const DISMISS_ACTION   = 'et_dismiss_page_notice';
	const PLACEHOLDER_TAG  = '[et_detail]';

	/**
	 * Registers the hooks that keep path and rules in step (always, also while the event pages are inactive, so a
	 * rename is never missed).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'save_post_page', array( __CLASS__, 'sync' ) );
		add_action( 'deleted_post', array( __CLASS__, 'sync' ) );
		add_action( 'init', array( __CLASS__, 'flush_if_flagged' ), 99 );
		// A changed page can be the one with the list of events, or not any more: it is looked for again.
		foreach ( array( 'save_post_page', 'deleted_post', 'update_option_page_on_front', 'update_option_' . self::OPTION_PAGE, 'add_option_' . self::OPTION_PAGE ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget_calendar' ), 10, 0 );
		}
		add_action( 'update_option_' . self::OPTION_PAGE, array( __CLASS__, 'sync' ) );
		add_action( 'add_option_' . self::OPTION_PAGE, array( __CLASS__, 'sync' ) );
		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
			add_action( 'admin_notices', array( __CLASS__, 'show_notices' ) );
			add_action( 'admin_post_' . self::DISMISS_ACTION, array( __CLASS__, 'dismiss_notice' ) );
		}
	}

	/**
	 * The ID of the base page (0 if none is set).
	 *
	 * @return int
	 */
	public static function page_id() {
		return absint( get_option( self::OPTION_PAGE ) );
	}

	/**
	 * Current path of the base page without slashes at the start and the end, e.g. `veranstaltung` or `kalender/termin`.
	 * Empty while there is no usable base page.
	 *
	 * @return string
	 */
	public static function path() {
		$path = get_option( self::OPTION_PATH );
		return is_string( $path ) ? $path : '';
	}

	/**
	 * Previous base paths (newest first), at most MAX_OLD_PATHS.
	 *
	 * @return string[]
	 */
	public static function old_paths() {
		$paths = get_option( self::OPTION_OLD );
		if ( ! is_array( $paths ) ) {
			return array();
		}
		return array_slice( array_values( array_filter( $paths, 'is_string' ) ), 0, self::MAX_OLD_PATHS );
	}

	/**
	 * State of the base page for the admin notice: `ok`, `none` (not set), `missing`, `trash` or `unpublished`.
	 *
	 * @return string
	 */
	public static function state() {
		$id = self::page_id();
		if ( 0 === $id ) {
			return 'none';
		}
		$page = get_post( $id );
		if ( ! $page instanceof WP_Post || 'page' !== $page->post_type ) {
			return 'missing';
		}
		if ( 'trash' === $page->post_status ) {
			return 'trash';
		}
		return 'publish' === $page->post_status ? 'ok' : 'unpublished';
	}

	/**
	 * Whether a published page holds the placeholder.
	 *
	 * @param WP_Post $page Page.
	 * @return bool
	 */
	private static function has_placeholder( $page ) {
		return has_shortcode( (string) $page->post_content, self::SHORTCODE );
	}

	/**
	 * Makes sure there is a base page: keeps the chosen one, otherwise adopts a published page that already holds
	 * `[et_detail]`, otherwise creates one (WordPress picks a unique slug if `veranstaltung` is taken).
	 *
	 * @return int ID of the page, 0 if it could not be created.
	 */
	public static function ensure() {
		if ( in_array( self::state(), array( 'ok', 'unpublished' ), true ) ) {
			self::sync();
			return self::page_id();
		}

		$id      = 0;
		$created = false;
		$found   = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				's'              => self::PLACEHOLDER_TAG,
				'posts_per_page' => 20,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		foreach ( $found as $page ) {
			if ( self::has_placeholder( $page ) ) {
				$id = (int) $page->ID;
				break;
			}
		}
		if ( 0 === $id ) {
			$new = wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => _x( 'Event', 'title of the base page', 'evangtermine' ),
					'post_name'    => self::DEFAULT_SLUG,
					'post_content' => '<!-- wp:shortcode -->' . self::PLACEHOLDER_TAG . '<!-- /wp:shortcode -->',
				),
				true
			);
			if ( is_wp_error( $new ) || 0 === (int) $new ) {
				return 0;
			}
			$id      = (int) $new;
			$created = true;
		}
		update_option( self::OPTION_PAGE, $id );
		self::sync();
		update_option( self::OPTION_NOTICE, $created ? 'created' : 'adopted' );
		return $id;
	}

	/**
	 * Brings the stored path in step with the page and remembers the previous path. Called when pages are saved.
	 *
	 * @return void
	 */
	public static function sync() {
		$id   = self::page_id();
		$page = $id > 0 ? get_post( $id ) : null;
		$path = '';
		if ( $page instanceof WP_Post && 'page' === $page->post_type && 'trash' !== $page->post_status ) {
			$path = trim( (string) get_page_uri( $page ), '/' );
		}
		$stored = self::path();
		if ( $path === $stored ) {
			return;
		}
		if ( '' !== $stored ) {
			$old = array_values( array_diff( self::old_paths(), array( $stored, $path ) ) );
			array_unshift( $old, $stored );
			update_option( self::OPTION_OLD, array_slice( $old, 0, self::MAX_OLD_PATHS ), false );
		} elseif ( '' !== $path ) {
			update_option( self::OPTION_OLD, array_values( array_diff( self::old_paths(), array( $path ) ) ), false );
		}
		update_option( self::OPTION_PATH, $path );
		self::flag_flush();
	}

	/**
	 * Asks for one flush of the rewrite rules, done on the next `init` (after the rules are registered).
	 *
	 * @return void
	 */
	public static function flag_flush() {
		update_option( self::OPTION_FLUSH, '1' );
	}

	/**
	 * Signature of the rules the plugin registers: whether the event pages are active, the base path and the old paths.
	 *
	 * @return string
	 */
	public static function rules_signature() {
		return md5( wp_json_encode( array( Evangtermine_Eventpage::RULES_VERSION, Evangtermine_Eventpage::is_enabled(), self::path(), self::old_paths() ) ) );
	}

	/**
	 * Flushes the rewrite rules once if a flush was asked for (activation, upgrade) or if the rules the plugin registers
	 * are not the ones that were flushed last (event pages switched on or off, path changed). A site that never had
	 * the event pages active is left alone. Runs after the rules are registered; a request without a change does not flush.
	 *
	 * @return void
	 */
	public static function flush_if_flagged() {
		$flagged = '1' === get_option( self::OPTION_FLUSH );
		$stored  = get_option( self::OPTION_SIGNATURE );
		$current = self::rules_signature();
		if ( ! $flagged && $stored === $current ) {
			return;
		}
		if ( ! $flagged && false === $stored && ! Evangtermine_Eventpage::is_enabled() ) {
			return;
		}
		delete_option( self::OPTION_FLUSH );
		update_option( self::OPTION_SIGNATURE, $current );
		// What a soft flush does, without its deferral to wp_loaded: WordPress builds the rules again from the registered ones.
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Activation hook: creates or adopts the base page (only while the event pages are active) and flushes the rules once.
	 *
	 * @return void
	 */
	public static function on_activation() {
		// Pages can have changed while the plugin was off.
		self::forget_calendar();
		if ( Evangtermine_Eventpage::is_enabled() ) {
			self::ensure();
			update_option( self::OPTION_VERSION, ET_VERSION );
		}
		self::flag_flush();
	}

	/**
	 * Deactivation hook: the rules are dropped, WordPress builds them again without ours on the next request.
	 *
	 * @return void
	 */
	public static function on_deactivation() {
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Upgrade routine (administration only): once per plugin version, creates the base page when the event pages are
	 * active and no page is set, and asks for a flush. Does nothing while the event pages are inactive.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( ! Evangtermine_Eventpage::is_enabled() || get_option( self::OPTION_VERSION ) === ET_VERSION ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! in_array( self::state(), array( 'ok', 'unpublished' ), true ) ) {
			self::ensure();
		}
		update_option( self::OPTION_VERSION, ET_VERSION );
		self::flag_flush();
	}

	/**
	 * Page where the visitor finds all events (D50): the page of the setting, else the parent page of the base page, else a
	 * page with a list of events, else the home page.
	 *
	 * @return string URL.
	 */
	public static function calendar_url() {
		$url = self::calendar_link();
		return '' !== $url ? $url : home_url( '/' );
	}

	/**
	 * Like calendar_url(), but without the home page as the last resort.
	 *
	 * @return string URL, empty if there is no page with a list of events.
	 */
	public static function calendar_link() {
		$page = self::page_id() > 0 ? get_post( self::page_id() ) : null;
		$ids  = array( absint( get_option( self::OPTION_CALENDAR ) ), $page instanceof WP_Post ? (int) $page->post_parent : 0 );
		foreach ( $ids as $id ) {
			$url = self::public_url( $id );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return self::public_url( self::found_calendar() );
	}

	/**
	 * Target for visitors who open the base page without an event (D62): the page with all events, if the setting says so.
	 *
	 * @return string URL; empty = the base page is shown.
	 */
	public static function redirect_url() {
		if ( self::VIEW_REDIRECT !== get_option( self::OPTION_VIEW ) ) {
			return '';
		}
		$url = wp_validate_redirect( self::calendar_url(), '' );
		// The base page can be the home page, which is the last resort of calendar_url(): that would be a loop.
		return untrailingslashit( $url ) === untrailingslashit( (string) get_permalink( self::page_id() ) ) ? '' : $url;
	}

	/**
	 * Address of a page that visitors can open. Never the base page itself: the link would lead to where the visitor is.
	 *
	 * @param int $id Page ID.
	 * @return string Empty if there is no such page, or it is not published.
	 */
	private static function public_url( $id ) {
		if ( $id <= 0 || self::page_id() === $id || 'publish' !== get_post_status( $id ) ) {
			return '';
		}
		$url = get_permalink( $id );
		return is_string( $url ) ? $url : '';
	}

	/**
	 * Page with a list of events, found by its shortcode. The result is stored until a page changes, because this runs on
	 * every event page.
	 *
	 * @return int Page ID, 0 if there is none.
	 */
	private static function found_calendar() {
		$stored = get_option( self::OPTION_FOUND );
		if ( false === $stored ) {
			$stored = self::find_calendar();
			update_option( self::OPTION_FOUND, $stored );
		}
		return absint( $stored );
	}

	/**
	 * Looks for a published page with a public list: first `[et_veranstalter]`, then `[et_teaser]`, the oldest page first.
	 * A teaser on the home page is only an extract, so another page goes first.
	 *
	 * @return int Page ID, 0 if there is none.
	 */
	private static function find_calendar() {
		foreach ( array( 'et_veranstalter', 'et_teaser' ) as $name ) {
			$pages = get_posts(
				array(
					'post_type'      => 'page',
					'post_status'    => 'publish',
					'has_password'   => false,
					's'              => '[' . $name,
					'posts_per_page' => 50,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);
			foreach ( $pages as $page ) {
				if ( self::page_id() === (int) $page->ID || ( 'et_teaser' === $name && (int) get_option( 'page_on_front' ) === (int) $page->ID ) ) {
					continue;
				}
				foreach ( Evangtermine_Places::shortcodes_in( $page->post_content ) as $found ) {
					if ( $name === $found['source'] && ( ! isset( $found['attributes']['dest'] ) || 'intern' !== $found['attributes']['dest'] ) ) {
						return (int) $page->ID;
					}
				}
			}
		}
		return 0;
	}

	/**
	 * A page was changed: the page with the list of events is looked for again when it is needed.
	 *
	 * @return void
	 */
	public static function forget_calendar() {
		delete_option( self::OPTION_FOUND );
	}

	/**
	 * Admin notices: base page missing, in the trash or not published; one-time note naming the URL after the page was
	 * created or adopted; plain permalinks.
	 *
	 * @return void
	 */
	public static function show_notices() {
		if ( ! current_user_can( 'manage_options' ) || ! Evangtermine_Eventpage::is_enabled( true ) ) {
			return;
		}
		$settings = admin_url( 'options-general.php?page=options.php#et_option_page' );
		$state    = self::state();
		if ( ! get_option( 'permalink_structure' ) ) {
			echo '<div class="notice notice-warning"><p><strong>Evangelische Termine:</strong> '
				. esc_html__( 'The event pages need pretty permalinks. Choose any structure other than “Plain” under Settings > Permalinks.', 'evangtermine' ) . '</p></div>';
		}
		if ( 'ok' !== $state ) {
			$messages = array(
				'none'        => __( 'No page is set for the events yet. Without it the events get no pages of their own.', 'evangtermine' ),
				'missing'     => __( 'The page for the events does not exist any more. Without it the events get no pages of their own.', 'evangtermine' ),
				'trash'       => __( 'The page for the events is in the trash. Without it the events get no pages of their own.', 'evangtermine' ),
				'unpublished' => __( 'The page for the events is not published. Without it the events get no pages of their own.', 'evangtermine' ),
			);
			echo '<div class="notice notice-warning"><p><strong>Evangelische Termine:</strong> ' . esc_html( $messages[ $state ] )
				. ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Open the setting', 'evangtermine' ) . '</a></p></div>';
			return;
		}
		if ( Evangtermine_Scope::from_options()->is_empty() ) {
			echo '<div class="notice notice-warning" id="et_scope_empty"><p><strong>Evangelische Termine:</strong> '
				. esc_html__( 'No event gets its own page yet, because it is not set which events belong to this site. The lists link to the calendar of Evangelische Termine. Enter your organizer ID or deanery ID.', 'evangtermine' )
				. ' <a href="' . esc_url( admin_url( 'options-general.php?page=options.php#et_option_vid' ) ) . '">' . esc_html__( 'Open the setting', 'evangtermine' ) . '</a></p></div>';
		}
		$kind = get_option( self::OPTION_NOTICE );
		if ( 'created' === $kind || 'adopted' === $kind ) {
			$url     = get_permalink( self::page_id() );
			$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
			$text    = 'created' === $kind
				? __( 'The page for the events was created. Every event now has an address below it:', 'evangtermine' )
				: __( 'An existing page with the placeholder [et_detail] is used for the events. Every event now has an address below it:', 'evangtermine' );
			echo '<div class="notice notice-info"><p><strong>Evangelische Termine:</strong> ' . esc_html( $text )
				. ' <code>' . esc_html( (string) $url ) . '</code></p><p><a href="' . esc_url( $dismiss ) . '">'
				. esc_html__( 'Dismiss this notice', 'evangtermine' ) . '</a></p></div>';
		}
	}

	/**
	 * "Dismiss" link of the one-time note: capability and nonce are checked.
	 *
	 * @return void
	 */
	public static function dismiss_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'evangtermine' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::DISMISS_ACTION );
		delete_option( self::OPTION_NOTICE );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	/**
	 * Sanitises the setting of the page with all events: a page that visitors can open, else 0 (automatic).
	 *
	 * @param mixed $value Value from the form.
	 * @return int
	 */
	public static function sanitize_calendar( $value ) {
		$id = is_scalar( $value ) ? absint( $value ) : 0;
		return 'page' === get_post_type( $id ) && '' !== self::public_url( $id ) ? $id : 0;
	}

	/**
	 * Sanitises the setting: only an existing page that is not in the trash can be chosen, anything else keeps the
	 * previous value. 0 (empty choice) is allowed and means "no page".
	 *
	 * @param mixed $value Value from the form.
	 * @return int
	 */
	public static function sanitize_setting( $value ) {
		$id = is_scalar( $value ) ? absint( $value ) : 0;
		if ( 0 === $id ) {
			return 0;
		}
		$page = get_post( $id );
		if ( ! $page instanceof WP_Post || 'page' !== $page->post_type || 'trash' === $page->post_status ) {
			add_settings_error( self::OPTION_PAGE, 'et_page_invalid', __( 'This page cannot be used for the events. The previous page was kept.', 'evangtermine' ) );
			return self::page_id();
		}
		return $id;
	}
}
