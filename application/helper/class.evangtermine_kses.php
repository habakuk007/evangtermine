<?php
/**
 * The one wp_kses() allowlist for HTML that comes from the calendar host (issue #141).
 *
 * @package evangtermine
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central allowlist for remote HTML fields: the values of the `detail` block of an event (json?ID=).
 *
 * The long description of the list JSON (`_event_LONG_DESCRIPTION`) is plain text, not HTML: escape it with esc_html()
 * and add line breaks with nl2br() or wpautop(); do not pass it to filter().
 *
 * Every template that prints such a field (event page, event list, popup) calls
 * Evangtermine_Kses::filter() instead of building its own wp_kses() call. See docs/dev/kses-allowlist.md for the
 * reasoning and for what the allowlist removes from real data.
 */
class Evangtermine_Kses {

	/**
	 * Filter for the allowed tags and attributes (the array format of wp_kses()).
	 */
	const FILTER_ALLOWED_HTML = 'evangtermine_kses_allowed_html';

	/**
	 * Filter for the allowed URL protocols (a list of scheme names without the colon).
	 */
	const FILTER_ALLOWED_PROTOCOLS = 'evangtermine_kses_allowed_protocols';

	/**
	 * Allowed tags with their allowed attributes (wp_kses() format).
	 *
	 * Not allowed on purpose: script, style, iframe, object, embed, form and input elements, h1 (the page has its own),
	 * the attributes style, target and every on* event handler.
	 *
	 * @return array
	 */
	public static function default_allowed_html() {
		$common = array(
			'class' => true,
			'lang'  => true,
			'dir'   => true,
			'title' => true,
		);

		$tags = array(
			'a'          => array(
				'href' => true,
				'rel'  => true,
			),
			'abbr'       => array(),
			'b'          => array(),
			'blockquote' => array(
				'cite' => true,
			),
			'br'         => array(),
			'caption'    => array(),
			'cite'       => array(),
			'code'       => array(),
			'dd'         => array(),
			'del'        => array(),
			'div'        => array(
				'id' => true,
			),
			'dl'         => array(),
			'dt'         => array(),
			'em'         => array(),
			'h2'         => array(),
			'h3'         => array(),
			'h4'         => array(),
			'h5'         => array(),
			'h6'         => array(),
			'hr'         => array(),
			'i'          => array(),
			'img'        => array(
				'src'              => true,
				'alt'              => true,
				'width'            => true,
				'height'           => true,
				'loading'          => true,
				'aria-describedby' => true,
			),
			'ins'        => array(),
			'li'         => array(),
			'ol'         => array(
				'start' => true,
			),
			'p'          => array(),
			'pre'        => array(),
			'q'          => array(),
			's'          => array(),
			'small'      => array(),
			'span'       => array(
				'id' => true,
			),
			'strike'     => array(),
			'strong'     => array(),
			'sub'        => array(),
			'sup'        => array(),
			'table'      => array(),
			'tbody'      => array(),
			'td'         => array(
				'colspan' => true,
				'rowspan' => true,
			),
			'tfoot'      => array(),
			'th'         => array(
				'colspan' => true,
				'rowspan' => true,
				'scope'   => true,
			),
			'thead'      => array(),
			'tr'         => array(),
			'u'          => array(),
			'ul'         => array(),
		);

		foreach ( $tags as $tag => $attributes ) {
			$tags[ $tag ] = array_merge( $common, $attributes );
		}

		return $tags;
	}

	/**
	 * Allowed tags and attributes, after the filter `evangtermine_kses_allowed_html`.
	 *
	 * A filter that returns something other than an array is ignored.
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$allowed = apply_filters( self::FILTER_ALLOWED_HTML, self::default_allowed_html() );

		return is_array( $allowed ) ? $allowed : self::default_allowed_html();
	}

	/**
	 * Allowed URL protocols, after the filter `evangtermine_kses_allowed_protocols`.
	 *
	 * Relative and protocol-relative URLs (`//host/path`) have no scheme and are always accepted by wp_kses().
	 *
	 * @return string[]
	 */
	public static function allowed_protocols() {
		$protocols = apply_filters( self::FILTER_ALLOWED_PROTOCOLS, array( 'http', 'https', 'mailto', 'tel' ) );

		// An empty list would make wp_kses() fall back to wp_allowed_protocols() (ftp, sms, ...), which is wider: use the defaults.
		return ( is_array( $protocols ) && array() !== $protocols ) ? array_values( $protocols ) : array( 'http', 'https', 'mailto', 'tel' );
	}

	/**
	 * Filters one remote HTML string with the central allowlist.
	 *
	 * @param mixed $html Remote HTML (long description, value of the `detail` block). Anything but a string gives ''.
	 * @return string Filtered HTML, safe to print as it is.
	 */
	public static function filter( $html ) {
		if ( ! is_string( $html ) || '' === $html ) {
			return '';
		}

		return wp_kses( $html, self::allowed_html(), self::allowed_protocols() );
	}
}
