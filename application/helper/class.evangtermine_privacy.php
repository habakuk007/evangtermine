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

class Evangtermine_Privacy {

	/**
	 * Privacy policy of the operator of the calendar.
	 */
	const OPERATOR_PRIVACY_URL = 'https://www.evangelische-termine.de/datenschutz';

	/**
	 * Hosting provider of the event images at the time of writing (see readme.txt, "External service").
	 */
	const IMAGE_HOST = 'et-live.obsv3.de-global-1.spacenet.cloud';

	/**
	 * Adds the suggested text (hooked on admin_init in evangtermine.php). Does nothing on a WordPress version without the function (before 4.9.6).
	 *
	 * @return void
	 */
	public static function addPolicyContent() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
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
		$query = new Evangtermine_Query();
		$url   = $query->getRemoteBaseUrl();
		if ( '' === $url ) {
			return '';
		}
		$host = wp_parse_url( $url, PHP_URL_HOST );
		return is_string( $host ) ? $host : '';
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

		$html  = '<h2>' . esc_html__( 'Evangelische Termine (event calendar)', 'evangtermine' ) . '</h2>';
		$html .= '<p class="privacy-policy-tutorial">' . esc_html__( 'This suggested text describes what the plugin "Evangelische Termine" transmits. Check it against your own set-up (for example a caching plugin, a CDN or your own stylesheet) and adapt it before you publish it.', 'evangtermine' ) . '</p>';
		$html .= '<strong class="privacy-policy-text">' . esc_html__( 'Suggested text:', 'evangtermine' ) . '</strong> ';

		$html .= '<p>' . sprintf(
			/* translators: %s: host name of the event calendar, for example www.evangelische-termine.de */
			esc_html__( 'This website shows events from the event calendar "Evangelische Termine". The events are fetched from the server %s. Our web server does this, not your browser. To get the events, it sends the settings of the calendar to that server (for example organiser, region, a search term you entered, the page number, the selected event) and the name and version of the plugin. Except for the mini calendar, it also sends the address of the page you are viewing (Referer). Your IP address is not passed on in these requests.', 'evangtermine' ),
			$host_html
		) . '</p>';

		$html .= '<p>' . sprintf(
			/* translators: 1: host name of the event calendar, 2: host name of the image hosting provider */
			esc_html__( 'Your browser loads the images of events directly from the servers of the calendar: in the detail view of an event, in the panel list and in the popup of the mini calendar. These images are stored on %1$s or at its hosting provider (at present %2$s). These servers receive your IP address and the technical data your browser sends with every request, for example the browser and the page address. The calendar lists, the teaser, the widget and the mini calendar itself load nothing from other servers: the mini calendar only calls this website, and scripts, stylesheets and fonts come from WordPress and from the plugin.', 'evangtermine' ),
			$host_html,
			'<code>' . esc_html( self::IMAGE_HOST ) . '</code>'
		) . '</p>';

		$html .= '<p>' . sprintf(
			/* translators: %s: link to the privacy policy of the operator of the event calendar */
			esc_html__( 'The operator of the event calendar processes data on its own servers. You find more information in its privacy policy: %s', 'evangtermine' ),
			'<a href="' . esc_url( self::OPERATOR_PRIVACY_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( self::OPERATOR_PRIVACY_URL ) . '</a>'
		) . '</p>';

		$html .= '<p>' . esc_html__( 'The plugin does not store personal data of visitors, sets no cookies and uses no session. The filters you choose in the calendar are only part of the page address. To limit the load on the calendar server, our web server keeps its answers (event data, no data about visitors) for a short time, by default 5 minutes.', 'evangtermine' ) . '</p>';

		return $html;
	}
}
