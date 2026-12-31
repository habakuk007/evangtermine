<?php
/**
 * Suggested text for the privacy policy of the site (Settings > Privacy > Policy Guide), issue #144.
 *
 * The text describes what the plugin does at the time of writing: what the server sends to the calendar host and what
 * the visitor's browser still loads directly. Keep it in line with the section "External service" of readme.txt and
 * with tests/e2e/specs/external-hosts.spec.js when that behaviour changes.
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Suggested privacy policy text of the plugin.
 */
class Evangtermine_Privacy {

	/**
	 * Hosting provider of the event images of the default host at the time of writing. Checked on 2026-12-02: the other
	 * known calendar hosts serve their images from their own host (EKBO and EKvW from its "www." variant), so the text
	 * names this provider for the default host only. The readme.txt ("External service") is deliberately more general
	 * and names no provider.
	 */
	const IMAGE_HOST = 'et-live.obsv3.de-global-1.spacenet.cloud';

	/**
	 * Path of the privacy policy on the calendar host (all known calendar hosts serve it there).
	 */
	const PRIVACY_PATH = '/datenschutz';

	/**
	 * Privacy policy of the OpenStreetMap Foundation, which runs the tile server of the map (#128).
	 */
	const MAP_PRIVACY_URL = 'https://osmfoundation.org/wiki/Privacy_Policy';

	/**
	 * Hooks the text on admin_init. It must be there: WordPress compares the collected texts with the stored ones on
	 * admin_init (priority 100, WP_Privacy_Policy_Content::text_change_check()) and would show a "text has changed" notice
	 * if this text were registered later, for example on a load-* hook.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_init', array( __CLASS__, 'addPolicyContent' ) );
	}

	/**
	 * Whether the request is one that never shows the privacy text: admin-ajax.php and admin-post.php also run
	 * admin_init, for logged-out visitors too, and building the text can resolve the calendar host (issue #174).
	 *
	 * @return bool
	 */
	public static function isBackgroundRequest() {
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return true;
		}
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) : '';
		return 'admin-post.php' === basename( $script );
	}

	/**
	 * Adds the suggested text (hooked by register()). Does nothing on a background request (see isBackgroundRequest())
	 * and on a WordPress version without the function (before 4.9.6).
	 *
	 * @return void
	 */
	public static function addPolicyContent() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) || self::isBackgroundRequest() ) {
			return;
		}
		wp_add_privacy_policy_content( 'Evangelische Termine', self::getContent() );
	}

	/**
	 * Host name of the calendar from the settings, or an empty string if the settings do not contain a permitted host
	 * (then the plugin does not contact any host). Uses the same check as the fetch.
	 *
	 * @return string
	 */
	public static function getHost() {
		$host = wp_parse_url( self::getBaseUrl(), PHP_URL_HOST );
		return is_string( $host ) ? $host : '';
	}

	/**
	 * Protocol and host of the calendar from the settings, or an empty string (see getHost()).
	 *
	 * @return string
	 */
	public static function getBaseUrl() {
		$query = new Evangtermine_Query();
		return $query->getRemoteBaseUrl();
	}

	/**
	 * Builds the suggested text (HTML). The host from the settings is escaped.
	 *
	 * @return string
	 */
	public static function getContent() {
		$host = self::getHost();
		if ( '' === $host ) {
			$host_html = '<em>' . esc_html__( '(no permitted host set)', 'evangtermine' ) . '</em>';
		} else {
			$host_html = '<code>' . esc_html( $host ) . '</code>';
		}

		$pages = Evangtermine_Eventpage::is_enabled();
		$html  = '<h2>' . esc_html__( 'Evangelische Termine (event calendar)', 'evangtermine' ) . '</h2>';
		$html .= '<p class="privacy-policy-tutorial">' . esc_html__( 'This suggested text describes what the plugin "Evangelische Termine" transmits. Check it against your own set-up (for example a caching plugin, a CDN, your own stylesheet, or shortcodes and widgets that use the compatibility mode) and adapt it before you publish it.', 'evangtermine' ) . '</p>';
		$html .= '<strong class="privacy-policy-text">' . esc_html__( 'Suggested text:', 'evangtermine' ) . '</strong> ';

		$html .= '<p>' . sprintf(
			/* translators: %s: host name of the event calendar, for example www.evangelische-termine.de */
			esc_html__( 'This website shows events from the event calendar "Evangelische Termine". The events are fetched from the server %s. Our web server does this, not your browser. To get the events, it sends the settings of the calendar to that server (for example organiser, region, a search term you entered, the page number, the selected event) and the name and version of the plugin.', 'evangtermine' ),
			$host_html
		);
		$html .= ' ' . (
			$pages
				? esc_html__( 'In the detail view of an event that has no page on this website, it also sends the address of the page you are viewing (Referer).', 'evangtermine' )
				: esc_html__( 'Except for the mini calendar and the event popups, it also sends the address of the page you are viewing (Referer).', 'evangtermine' )
		);
		$html .= ' ' . esc_html__( 'Your IP address is not passed on in these requests.', 'evangtermine' ) . '</p>';

		$html .= '<p>' . sprintf(
			$pages
				/* translators: %s: host name of the event calendar */
				? esc_html__( 'Our web server stores the images of the events and delivers them itself. In the popup and the detail view of an event that has no page on this website, your browser loads images directly from the servers of the calendar. These images are stored on %s (or its "www." variant) or at its hosting provider.', 'evangtermine' )
				/* translators: %s: host name of the event calendar */
				: esc_html__( 'Your browser loads the images of events directly from the servers of the calendar: in the detail view of an event, in the panel list and in the event popups (mini calendar, teaser, widget and panels). These images are stored on %s (or its "www." variant) or at its hosting provider.', 'evangtermine' ),
			$host_html
		);
		if ( ET_DEFAULT_HOST === $host ) {
			$html .= ' ' . sprintf(
				/* translators: %s: host name of the image hosting provider */
				esc_html__( 'At present, the hosting provider is %s.', 'evangtermine' ),
				'<code>' . esc_html( self::IMAGE_HOST ) . '</code>'
			);
		}
		$html .= ' ' . esc_html__( 'These servers receive your IP address and the technical data your browser sends with every request, for example the browser and the page address. The calendar lists, the teaser, the widget and the mini calendar itself load nothing from other servers: the mini calendar only calls this website, and scripts, stylesheets and fonts come from WordPress and from the plugin.', 'evangtermine' ) . '</p>';

		$tiles = $pages && Evangtermine_Map::is_enabled() ? Evangtermine_Map::tiles() : array();
		if ( $tiles ) {
			$html .= '<p>' . sprintf(
				/* translators: 1: name of the map service, for example OpenStreetMap, 2: host name of its server */
				esc_html__( 'The page and the popup of an event can show a map of the place. It is loaded only after you click the button for the map. Your browser then loads the map directly from the server of %1$s (%2$s). This server receives your IP address, the technical data your browser sends with every request, and the address of this website, but not of the page you are viewing. The map section it delivers shows which area you are looking at. Your click is not stored.', 'evangtermine' ),
				esc_html( $tiles['provider'] ),
				'<code>' . esc_html( $tiles['host'] ) . '</code>'
			);
			if ( Evangtermine_Map::TILE_URL === $tiles['url'] ) {
				$html .= ' ' . sprintf(
					/* translators: %s: link to the privacy policy of the OpenStreetMap Foundation */
					esc_html__( 'The server is run by the OpenStreetMap Foundation. You can find more information in its privacy policy: %s', 'evangtermine' ),
					'<a href="' . esc_url( self::MAP_PRIVACY_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( self::MAP_PRIVACY_URL ) . '</a>'
				);
			}
			$html .= '</p>';
		}

		$base_url = self::getBaseUrl();
		if ( '' !== $base_url ) {
			$privacy_url = $base_url . self::PRIVACY_PATH;
			$html       .= '<p>' . sprintf(
				/* translators: %s: link to the privacy policy of the operator of the event calendar */
				esc_html__( 'The operator of the event calendar processes data on its own servers. You can find more information in its privacy policy: %s', 'evangtermine' ),
				'<a href="' . esc_url( $privacy_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $privacy_url ) . '</a>'
			) . '</p>';
		}

		$html .= '<p>' . esc_html__( 'The plugin does not store personal data of visitors, sets no cookies and uses no session. The filters you choose in the calendar are only part of the page address. To limit the load on the calendar server, our web server keeps its answers (event data, no data about visitors) for a limited time.', 'evangtermine' ) . '</p>';

		return $html;
	}
}
