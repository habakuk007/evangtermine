<?php
/**
 * Settings page of the plugin.
 *
 * @package evangtermine
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/cache-settings.php';
require_once __DIR__ . '/scope-settings.php';
require_once __DIR__ . '/settings-page.php';

// TODO Thumbnail in der Detailansicht ja/nein integrieren.

/**
 * Optionsmenü hinzufügen.
 */
function evangtermine_menu() {
	add_options_page( __( 'Evangelische Termine – Settings', 'evangtermine' ), 'Evangelische Termine', 'manage_options', 'options.php', 'evangtermine_options' );
}
add_action( 'admin_menu', 'evangtermine_menu' );

/**
 * Gibt den Hilfetext unter einem Feld aus. Das Feld verweist mit aria-describedby auf die ID des Textes.
 *
 * @param string $id   ID des Feldes (der Hilfetext erhält die ID "<Feld>_description").
 * @param string $text Bereits übersetzter Hilfetext.
 */
function evangtermine_show_description( $id, $text ) {
	echo '<p class="description" id="' . esc_attr( $id . '_description' ) . '">' . esc_html( $text ) . '</p>';
}

/**
 * Gibt ein Auswahlfeld aus. Gespeichert wird der Wert, angezeigt wird die (übersetzte) Beschriftung.
 *
 * @param string $id      ID des Feldes.
 * @param string $name    Name der Option.
 * @param array  $items   Wert => Beschriftung.
 * @param string $current Gespeicherter Wert.
 * @param bool   $described Ob unter dem Feld ein Hilfetext steht.
 */
function evangtermine_show_select( $id, $name, $items, $current, $described = true ) {
	echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '"' . ( $described ? ' aria-describedby="' . esc_attr( $id . '_description' ) . '"' : '' ) . '>';
	foreach ( $items as $value => $label ) {
		echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
	}
	echo '</select>';
}

/**
 * Ausgabemodus: JSON-Modus oder Kompatibilitätsmodus (Remote-HTML wie in den Versionen bis 3.6).
 */
function evangtermine_show_mode() {
	$items = array(
		Evangtermine_Mode::JSON   => __( 'JSON (new)', 'evangtermine' ),
		Evangtermine_Mode::COMPAT => __( 'Compatibility mode (remote HTML, deprecated)', 'evangtermine' ),
	);
	evangtermine_show_select( 'et_option_mode', Evangtermine_Mode::OPTION, $items, Evangtermine_Mode::get_global() );
	evangtermine_show_description( 'et_option_mode', __( 'JSON is the right choice: the plugin builds the lists itself, and every event gets its own page. The compatibility mode shows the output of the earlier versions; it will be removed in version 5.0. For a single place use the shortcode attribute mode="json" or mode="compat" or the field of the widget.', 'evangtermine' ) );
}

/**
 * Seite für die Veranstaltungen (Basisseite mit dem Platzhalter [et_detail]).
 */
function evangtermine_show_page() {
	// A page that is not published stays selected, else saving another setting would lose it.
	$current = get_post_status( Evangtermine_Basepage::page_id() );
	echo wp_dropdown_pages( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes the markup of its own dropdown.
		array(
			'name'              => esc_attr( Evangtermine_Basepage::OPTION_PAGE ),
			'id'                => 'et_option_page',
			'selected'          => Evangtermine_Basepage::page_id(),
			'post_status'       => in_array( $current, array( 'draft', 'pending', 'private', 'future' ), true ) ? array( 'publish', $current ) : 'publish',
			'show_option_none'  => esc_html__( '— None —', 'evangtermine' ),
			'option_none_value' => '0',
			'echo'              => false,
		)
	);
	evangtermine_show_description( 'et_option_page', __( 'The plugin creates this page itself; every event gets an address below it. The page needs the placeholder [et_detail]. Text around it appears with every event, text between [et_detail] and [/et_detail] only without an event. If you rename the page, old addresses lead to the new ones.', 'evangtermine' ) );
}

/**
 * Inputfelder.
 * Veranstalter-ID(s): kommagetrennte Liste der Veranstalter-IDs der Evangelischen Termine.
 */
function evangtermine_show_vid() {
	$vid = get_option( 'vid' );
	echo '<input id="et_option_vid" name="vid" type="text" value="' . esc_attr( $vid ) . '" aria-describedby="et_option_vid_names et_option_vid_description" />';
	evangtermine_show_names( 'vid' );
	evangtermine_show_description( 'et_option_vid', __( 'You find this number at the top right after you log in at Evangelische Termine. For several organizers separate the numbers with commas, for example 952,988.', 'evangtermine' ) );
}

/**
 * Namen zu den IDs einer Einstellung, als Zeilen unter dem Feld (#341). Ohne Antwort des Kalenders fehlt die Zeile.
 *
 * @param string $option Option: vid oder region.
 * @return string[]
 */
function evangtermine_name_lines( $option ) {
	$lines = array();
	foreach ( Evangtermine_Names::known( $option, (string) get_option( $option ) ) as $id => $name ) {
		if ( null === $name ) {
			continue;
		}
		if ( '' !== $name ) {
			$lines[] = $id . ' – ' . $name;
		} elseif ( 'region' === $option ) {
			/* translators: %s: number of a deanery */
			$lines[] = sprintf( __( '%s – The calendar does not know this number. Please check it.', 'evangtermine' ), $id );
		} else {
			/* translators: %s: number of an organizer */
			$lines[] = sprintf( __( '%s – No events found for this number. Please check it.', 'evangtermine' ), $id );
		}
	}
	return $lines;
}

/**
 * Gibt die Namen zu den IDs einer Einstellung aus. Das Skript der Seite ergänzt die Namen, die noch nicht gespeichert sind.
 *
 * @param string $option Option: vid oder region.
 * @return void
 */
function evangtermine_show_names( $option ) {
	echo '<p class="et_names" id="et_option_' . esc_attr( $option ) . '_names" aria-live="polite">';
	foreach ( evangtermine_name_lines( $option ) as $line ) {
		echo '<span>' . esc_html( $line ) . '</span>';
	}
	echo '</p>';
}

/**
 * Dekanats-ID: Dekanatsnummer. Wird als Parameter "region" an die Evangelischen Termine übergeben.
 */
function evangtermine_show_region() {
	$region = get_option( 'region' );
	echo '<input id="et_option_region" name="region" type="text" value="' . esc_attr( $region ) . '" aria-describedby="et_option_region_names et_option_region_description" />';
	evangtermine_show_names( 'region' );
	evangtermine_show_description( 'et_option_region', __( 'Only if you want to show the events of a whole deanery: enter its number here and the word all as organizer ID. Otherwise leave the field empty.', 'evangtermine' ) );
}

/**
 * Über diesen Schalter wird eingestellt, ob ein Termin bis zum Ablauf angezeigt wird oder mit Beginn
 * des Termins von der Anzeige ausgeschlossen wird.
 */
function evangtermine_show_until() {
	$until = (string) get_option( 'until' );
	if ( '' === $until ) {
		$until = ET_OPTION_UNTIL;
	}
	$items = array(
		'yes' => __( 'Show until they end (default)', 'evangtermine' ),
		'no'  => __( 'Hide as soon as they start', 'evangtermine' ),
	);
	evangtermine_show_select( 'et_option_until', 'until', $items, $until, false );
}

/**
 * Eigene CSS-Datei. Dadurch werden die CSS-Einstellungen der Evangelischen Termine überschrieben.
 */
function evangtermine_show_css() {
	$css = get_option( 'css' );
	echo '<input id="et_option_css" name="css" type="text" value="' . esc_attr( $css ) . '" size="40" aria-describedby="et_option_css_description" />';
	evangtermine_show_description( 'et_option_css', __( 'The address (URL) of your own CSS file. It replaces the stylesheet of Evangelische Termine. Empty: the normal stylesheet. With the value nocss no stylesheet is loaded.', 'evangtermine' ) );
}

/**
 * Encoding der Website einstellen.
 */
function evangtermine_show_encoding() {
	$encoding = (string) get_option( 'encoding' );
	if ( '' === $encoding ) {
		$encoding = ET_DEFAULT_CHARSET;
	}
	$items = array(
		'utf8'   => 'UTF-8',
		'latin1' => 'ISO-8859-1 (Latin-1)',
	);
	evangtermine_show_select( 'et_option_encoding', 'encoding', $items, $encoding );
	evangtermine_show_description( 'et_option_encoding', __( 'Only change this if umlauts are displayed incorrectly. Default: UTF-8.', 'evangtermine' ) );
}

/**
 * Protokoll und Host des jeweiligen Kalenderbetreibers
 * Optional: Ist das Feld leer, wird ET_DEFAULT_PROTOCOL (https://) verwendet.
 */
function evangtermine_show_etprotocol() {
	$etprotocol = (string) get_option( 'etprotocol' );
	$items      = array(
		/* translators: %s: protocol, e.g. https:// */
		''         => sprintf( __( 'Default (%s)', 'evangtermine' ), ET_DEFAULT_PROTOCOL ),
		'https://' => 'https://',
		'http://'  => 'http://',
	);
	evangtermine_show_select( 'et_option_protocol', 'etprotocol', $items, $etprotocol );
	evangtermine_show_description( 'et_option_protocol', __( 'How your server connects to the calendar. Choose http:// only if the calendar does not offer https://; the connection is then unencrypted.', 'evangtermine' ) );
}

/**
 * Gibt das Eingabefeld für den Host der Evangelischen Termine aus.
 */
function evangtermine_show_ethost() {
	$ethost = get_option( 'ethost' );
	echo '<input id="et_option_ethost" name="ethost" type="text" value="' . esc_attr( $ethost ) . '" size="40" aria-describedby="et_option_ethost_description" />';
	/* translators: %s: host name, e.g. www.evangelische-termine.de */
	$description = __( 'Only if your regional church (Landeskirche) runs its own calendar: the name of its server, without https:// and without a path. Empty: %s', 'evangtermine' );
	evangtermine_show_description( 'et_option_ethost', sprintf( $description, ET_DEFAULT_HOST ) );
}

/**
 * Version und Build-Nummer für den Hinweis am Ende der Einstellungsseite.
 *
 * @param string $version Version des Plugins.
 * @param string $build   Build-Nummer der ZIP-Datei, leer bei der Version von WordPress.org und bei einer Kopie aus Git.
 * @return string
 */
function evangtermine_version_text( $version, $build ) {
	if ( '' === $build ) {
		/* translators: %s: version number */
		return sprintf( __( 'Version %s', 'evangtermine' ), $version );
	}
	/* translators: 1: version number, 2: build number */
	return sprintf( __( 'Version %1$s (build %2$s)', 'evangtermine' ), $version, $build );
}

/**
 * Bereinigt die Eingabe für das Feld "CSS-Datei": leer, "nocss" oder eine URL.
 *
 * @param mixed $value Eingegebener Wert.
 * @return string
 */
function evangtermine_sanitize_css( $value ) {
	$value = trim( sanitize_text_field( (string) $value ) );
	if ( '' === $value || 'nocss' === $value ) {
		return $value;
	}
	return esc_url_raw( $value );
}

/**
 * Lässt nur einen der erlaubten Werte zu, sonst den Standardwert.
 *
 * @param mixed  $value   Eingegebener Wert.
 * @param array  $allowed Erlaubte Werte.
 * @param string $default Standardwert.
 * @return string
 */
function evangtermine_sanitize_choice( $value, $allowed, $default ) {
	$value = is_scalar( $value ) ? (string) $value : '';
	return in_array( $value, $allowed, true ) ? $value : $default;
}

/**
 * Bereinigt die Option until (yes oder no).
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_until( $value ) {
	return evangtermine_sanitize_choice( $value, array( 'yes', 'no' ), 'yes' );
}

/**
 * Bereinigt die Option encoding (utf8 oder latin1).
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_encoding( $value ) {
	// Im JSON-Modus ist das Feld ausgeblendet und wird nicht gesendet: Der gespeicherte Wert bleibt erhalten.
	if ( null === $value ) {
		$previous = get_option( 'encoding' );
		return in_array( $previous, array( 'utf8', 'latin1' ), true ) ? $previous : 'utf8';
	}
	return evangtermine_sanitize_choice( $value, array( 'utf8', 'latin1' ), 'utf8' );
}

/**
 * Bereinigt die Option evangtermine_mode (json oder compat). Ein ungültiger Wert lässt den bisherigen Modus bestehen.
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_mode( $value ) {
	return evangtermine_sanitize_choice( $value, array( Evangtermine_Mode::JSON, Evangtermine_Mode::COMPAT ), Evangtermine_Mode::get_global() );
}

/**
 * Auswahl: Wann ein Klick auf eine Veranstaltung das Popup öffnet (#118).
 *
 * @return void
 */
function evangtermine_show_popup() {
	$choices = array(
		Evangtermine_Eventpopup::AUTO   => __( 'In a pop-up on computers, as a page on phones (default)', 'evangtermine' ),
		Evangtermine_Eventpopup::ALWAYS => __( 'Always in a pop-up', 'evangtermine' ),
		Evangtermine_Eventpopup::NEVER  => __( 'Always as a page', 'evangtermine' ),
	);
	evangtermine_show_select( 'et_option_popup', Evangtermine_Eventpopup::OPTION, $choices, Evangtermine_Eventpopup::stored() );
	evangtermine_show_description( 'et_option_popup', __( 'In the pop-up visitors stay on the list. Every event also has its own page, for example for search engines and for sharing.', 'evangtermine' ) );
}

/**
 * Schalter: Aufrufe im Pop-up an Matomo melden (#340).
 *
 * @return void
 */
function evangtermine_show_matomo() {
	$name = Evangtermine_Eventpopup::OPTION_MATOMO;
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
	echo '<label for="et_option_matomo"><input id="et_option_matomo" name="' . esc_attr( $name ) . '" type="checkbox" value="1"' . checked( Evangtermine_Eventpopup::counts_in_matomo(), true, false ) . ' aria-describedby="et_option_matomo_description" /> ' . esc_html__( 'Report views in the pop-up to Matomo', 'evangtermine' ) . '</label>';
	evangtermine_show_description( 'et_option_matomo', __( 'Only if your website uses Matomo. Without this Matomo does not count events that are opened in the pop-up. This applies to events with their own page. Do not use it together with your own script for this purpose, otherwise every view counts twice.', 'evangtermine' ) );
}

/**
 * Bereinigt die Option evangtermine_matomo.
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_matomo( $value ) {
	return evangtermine_sanitize_choice( $value, array( '0', '1' ), '0' );
}

/**
 * Einstellungen zum Ort eines Termins: Karte nach einem Klick (#128) und Link zu Google Maps (#129).
 *
 * @return void
 */
function evangtermine_show_place() {
	echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Map of the place', 'evangtermine' ) . '</legend>';
	evangtermine_show_map();
	evangtermine_show_google_maps();
	echo '</fieldset>';
}

/**
 * Schalter: Karte beim Ort eines Termins, die nach einem Klick geladen wird (#128).
 *
 * @return void
 */
function evangtermine_show_map() {
	$name = Evangtermine_Map::OPTION;
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
	echo '<label for="et_option_map"><input id="et_option_map" name="' . esc_attr( $name ) . '" type="checkbox" value="1"' . checked( Evangtermine_Map::is_enabled(), true, false ) . ' aria-describedby="et_option_map_description" /> ' . esc_html__( 'Offer a map that loads after a click', 'evangtermine' ) . '</label>';
	evangtermine_show_description( 'et_option_map', __( 'Visitors first see a button. Only after a click their browser loads the map from OpenStreetMap, which then receives their IP address. Please mention this in your privacy policy; WordPress shows a suggested text under Settings > Privacy.', 'evangtermine' ) );
}

/**
 * Bereinigt die Option evangtermine_map.
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_map( $value ) {
	return evangtermine_sanitize_choice( $value, array( '0', '1' ), '1' );
}

/**
 * Schalter: Seite je Veranstaltungsreihe (#321).
 *
 * @return void
 */
function evangtermine_show_series() {
	$name = Evangtermine_Series::OPTION;
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
	echo '<label for="et_option_series"><input id="et_option_series" name="' . esc_attr( $name ) . '" type="checkbox" value="1"' . checked( Evangtermine_Series::is_enabled(), true, false ) . ' aria-describedby="et_option_series_description" /> ' . esc_html__( 'Show a page for each event series', 'evangtermine' ) . '</label>';
	evangtermine_show_description( 'et_option_series', __( 'The page has the description of the series and all its dates. The page and the popup of an event link to it, and it is in the XML sitemap. A series is an event with at least two dates.', 'evangtermine' ) );
}

/**
 * Bereinigt die Option evangtermine_series.
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_series( $value ) {
	return evangtermine_sanitize_choice( $value, array( '0', '1' ), '1' );
}

/**
 * Schalter: Link zu Google Maps beim Ort eines Termins (#129).
 *
 * @return void
 */
function evangtermine_show_google_maps() {
	$name = Evangtermine_Eventdetail::OPTION_GOOGLE_MAPS;
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
	echo '<label for="et_option_google_maps"><input id="et_option_google_maps" name="' . esc_attr( $name ) . '" type="checkbox" value="1"' . checked( Evangtermine_Eventdetail::shows_google_maps(), true, false ) . ' aria-describedby="et_option_google_maps_description" /> ' . esc_html__( 'Show a link to Google Maps', 'evangtermine' ) . '</label>';
	evangtermine_show_description( 'et_option_google_maps', __( 'At the place of an event, in addition to the link to OpenStreetMap. Nothing is loaded from Google before a visitor clicks the link.', 'evangtermine' ) );
}

/**
 * Bereinigt die Option evangtermine_google_maps.
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_google_maps( $value ) {
	return evangtermine_sanitize_choice( $value, array( '0', '1' ), '1' );
}

/**
 * Schalter: Links zum RSS-Feed und zum Kalender unter den Listen, mit den Adressen (#300, #301).
 *
 * @return void
 */
function evangtermine_show_feeds() {
	$name = Evangtermine_Feeds::OPTION_LINKS;
	echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
	echo '<label for="et_option_feed_links"><input id="et_option_feed_links" name="' . esc_attr( $name ) . '" type="checkbox" value="1"' . checked( '1' === (string) get_option( $name ), true, false ) . ' aria-describedby="et_option_feed_links_description" /> ' . esc_html__( 'Show links below the lists', 'evangtermine' ) . '</label>';
	evangtermine_show_description( 'et_option_feed_links', __( 'Visitors can follow all public events of the next 12 months, with a feed reader or in their own calendar. The addresses always work, also without the links.', 'evangtermine' ) );
	if ( ! Evangtermine_Feeds::is_available() ) {
		return;
	}
	foreach ( array(
		__( 'RSS feed', 'evangtermine' )        => Evangtermine_Feeds::url( Evangtermine_Feeds::RSS ),
		__( 'Calendar (iCal)', 'evangtermine' ) => Evangtermine_Feeds::url( Evangtermine_Feeds::ICAL ),
	) as $label => $url ) {
		echo '<p class="et_feed_address">' . esc_html( $label ) . ': <code>' . esc_html( $url ) . '</code> <button type="button" class="button button-small" data-et-copy="' . esc_attr( $url ) . '" hidden>' . esc_html__( 'Copy', 'evangtermine' ) . '</button></p>';
	}
}

/**
 * Bereinigt die Option evangtermine_feed_links.
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_feed_links( $value ) {
	return evangtermine_sanitize_choice( $value, array( '0', '1' ), '0' );
}

/**
 * Seite mit allen Terminen: Ziel der Links „Alle Termine anzeigen“ (#296).
 *
 * @return void
 */
function evangtermine_show_calendar_page() {
	echo wp_dropdown_pages( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes the markup of its own dropdown.
		array(
			'name'              => esc_attr( Evangtermine_Basepage::OPTION_CALENDAR ),
			'id'                => 'et_option_calendar_page',
			'selected'          => absint( get_option( Evangtermine_Basepage::OPTION_CALENDAR ) ),
			'exclude'           => array( Evangtermine_Basepage::page_id() ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- One page, on the settings page only.
			'show_option_none'  => esc_html__( '— Automatic —', 'evangtermine' ),
			'option_none_value' => '0',
			'echo'              => false,
		)
	);
	/* translators: %s: address of a page */
	evangtermine_show_description( 'et_option_calendar_page', sprintf( __( 'The link “Show all events” leads to this page. At the moment: %s', 'evangtermine' ), Evangtermine_Basepage::calendar_url() ) );
}

/**
 * Auswahl: was geschieht, wenn jemand die Veranstaltungsseite ohne einen Termin aufruft (#324).
 *
 * @return void
 */
function evangtermine_show_base_view() {
	$choices = array(
		Evangtermine_Basepage::VIEW_PAGE     => __( 'Show the page (default)', 'evangtermine' ),
		Evangtermine_Basepage::VIEW_REDIRECT => __( 'Redirect to the page with all events', 'evangtermine' ),
	);
	evangtermine_show_select( 'et_option_base_view', Evangtermine_Basepage::OPTION_VIEW, $choices, evangtermine_sanitize_base_view( get_option( Evangtermine_Basepage::OPTION_VIEW ) ) );
	evangtermine_show_description( 'et_option_base_view', __( 'What visitors see who open the event page without an event: the next events (or your own text), or the page with all events.', 'evangtermine' ) );
}

/**
 * Bereinigt die Option evangtermine_base_view.
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_base_view( $value ) {
	return evangtermine_sanitize_choice( $value, array( Evangtermine_Basepage::VIEW_PAGE, Evangtermine_Basepage::VIEW_REDIRECT ), Evangtermine_Basepage::VIEW_PAGE );
}

/**
 * Auswahl: ob Suchmaschinen die Seiten interner Termine aufnehmen dürfen (#297).
 *
 * @return void
 */
function evangtermine_show_internal() {
	$choices = array(
		Evangtermine_Seo::INTERNAL_NOINDEX => __( 'Do not show in search engines (default)', 'evangtermine' ),
		Evangtermine_Seo::INTERNAL_INDEX   => __( 'Show in search engines', 'evangtermine' ),
	);
	evangtermine_show_select( 'et_option_internal', Evangtermine_Seo::INTERNAL_OPTION, $choices, Evangtermine_Seo::index_internal() ? Evangtermine_Seo::INTERNAL_INDEX : Evangtermine_Seo::INTERNAL_NOINDEX );
	evangtermine_show_description( 'et_option_internal', __( 'Events that are entered as internal in the calendar have a page too. Anyone who knows the address can open it. This setting only decides whether search engines may list it.', 'evangtermine' ) );
}

/**
 * Bereinigt die Option evangtermine_internal_robots.
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_internal( $value ) {
	return evangtermine_sanitize_choice( $value, array( Evangtermine_Seo::INTERNAL_NOINDEX, Evangtermine_Seo::INTERNAL_INDEX ), Evangtermine_Seo::INTERNAL_NOINDEX );
}

/**
 * Bereinigt die Option evangtermine_popup.
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_popup( $value ) {
	return evangtermine_sanitize_choice( $value, array( Evangtermine_Eventpopup::AUTO, Evangtermine_Eventpopup::ALWAYS, Evangtermine_Eventpopup::NEVER ), Evangtermine_Eventpopup::AUTO );
}

/**
 * Legt evangtermine_mode nicht an, wenn die Einstellungen nur gespeichert werden und der Modus der bisherige
 * Standard bleibt. Ein fehlender Wert heißt "nicht gewählt": Der Hinweis nach dem Update bleibt, und der
 * Wechsel des Standards beim Upgrade auf 4.0 (#123) erreicht auch Sites, die nur andere Felder gespeichert haben.
 *
 * @param mixed $value     Neuer Wert (bereinigt).
 * @param mixed $old_value Bisheriger Wert, false wenn die Option fehlt.
 * @return mixed Der bisherige Wert (false) bricht update_option() ohne Schreiben ab.
 */
function evangtermine_keep_mode_unset( $value, $old_value ) {
	if ( false === $old_value && Evangtermine_Mode::COMPAT === $value ) {
		return $old_value;
	}
	return $value;
}
add_filter( 'pre_update_option_' . Evangtermine_Mode::OPTION, 'evangtermine_keep_mode_unset', 10, 2 );

/**
 * Bereinigt die Option etprotocol (leer, https:// oder http://).
 *
 * @param mixed $value Wert aus dem Formular.
 * @return string
 */
function evangtermine_sanitize_etprotocol( $value ) {
	$value = evangtermine_sanitize_choice( $value, array( '', 'https://', 'http://' ), '' );
	if ( 'http://' === $value ) {
		add_settings_error(
			'et_group',
			'et_http_protocol',
			__( 'Warning: With http:// the connection to the calendar operator is unencrypted. A third party on the network could change the events that are shown on your site. Use https:// if the calendar operator offers it.', 'evangtermine' ),
			'warning'
		);
	}
	return $value;
}

/**
 * Prüft den Host des Kalenderbetreibers: nur ein Hostname (optional mit Port), kein Protokoll, kein Pfad,
 * und das Ziel muss von WordPress als sicher eingestuft werden (keine privaten oder lokalen Adressen).
 * Bei einem ungültigen Wert bleibt der bisherige Wert erhalten.
 *
 * @param mixed $value Eingegebener Wert.
 * @return string
 */
function evangtermine_sanitize_ethost( $value ) {
	$value = strtolower( trim( sanitize_text_field( (string) $value ) ) );
	if ( '' === $value ) {
		return '';
	}
	$previous = (string) get_option( 'ethost' );
	if ( ! preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?(:[0-9]{1,5})?$/', $value ) ) {
		add_settings_error( 'ethost', 'et_ethost_invalid', __( 'The host must consist of a domain name only (without http://, without a path). The previous value was kept.', 'evangtermine' ) );
		return $previous;
	}
	if ( ! wp_http_validate_url( 'https://' . $value . '/' ) || ! Evangtermine_Query::isSafeHost( $value ) ) {
		add_settings_error( 'ethost', 'et_ethost_unsafe', __( 'This host is not allowed (local or private address, or unreachable port). The previous value was kept.', 'evangtermine' ) );
		return $previous;
	}
	return $value;
}

/**
 * Optionsseite initialisieren.
 */
function evangtermine_admin_init() {
	$field = static function ( $page, $section, $option, $title, $callback, $id ) {
		add_settings_field( $option, $title, $callback, $page, $section, '' === $id ? array() : array( 'label_for' => $id ) );
	};

	// 1. Required.
	add_settings_section( 'et_section', '', '__return_null', EVANGTERMINE_PAGE_REQUIRED );
	$field( EVANGTERMINE_PAGE_REQUIRED, 'et_section', 'vid', __( 'Organizer ID', 'evangtermine' ), 'evangtermine_show_vid', 'et_option_vid' );
	$field( EVANGTERMINE_PAGE_REQUIRED, 'et_section', 'region', __( 'Deanery ID', 'evangtermine' ), 'evangtermine_show_region', 'et_option_region' );

	// 3. Optional.
	add_settings_section( 'et_section_display', '', '__return_null', EVANGTERMINE_PAGE_DISPLAY );
	$field( EVANGTERMINE_PAGE_DISPLAY, 'et_section_display', 'until', __( 'Events that have started', 'evangtermine' ), 'evangtermine_show_until', 'et_option_until' );

	// For experts.
	if ( Evangtermine_Eventpage::is_enabled( true ) ) {
		$field( EVANGTERMINE_PAGE_DISPLAY, 'et_section_display', Evangtermine_Basepage::OPTION_CALENDAR, __( 'Page with all events', 'evangtermine' ), 'evangtermine_show_calendar_page', 'et_option_calendar_page' );
		register_setting( 'et_group', Evangtermine_Basepage::OPTION_CALENDAR, array( 'sanitize_callback' => array( 'Evangtermine_Basepage', 'sanitize_calendar' ) ) );
		$field( EVANGTERMINE_PAGE_DISPLAY, 'et_section_display', Evangtermine_Map::OPTION, __( 'Map of the place', 'evangtermine' ), 'evangtermine_show_place', '' );
		register_setting( 'et_group', Evangtermine_Map::OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_map' ) );
		$field( EVANGTERMINE_PAGE_DISPLAY, 'et_section_display', Evangtermine_Series::OPTION, __( 'Event series', 'evangtermine' ), 'evangtermine_show_series', '' );
		register_setting( 'et_group', Evangtermine_Series::OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_series' ) );
		register_setting( 'et_group', Evangtermine_Eventdetail::OPTION_GOOGLE_MAPS, array( 'sanitize_callback' => 'evangtermine_sanitize_google_maps' ) );
		$field( EVANGTERMINE_PAGE_DISPLAY, 'et_section_display', Evangtermine_Feeds::OPTION_LINKS, __( 'RSS feed and calendar', 'evangtermine' ), 'evangtermine_show_feeds', '' );
		register_setting( 'et_group', Evangtermine_Feeds::OPTION_LINKS, array( 'sanitize_callback' => 'evangtermine_sanitize_feed_links' ) );

		add_settings_section( 'et_section_events', __( 'Pages of the events', 'evangtermine' ), '__return_null', EVANGTERMINE_PAGE_EXPERT );
		$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_events', Evangtermine_Eventpopup::OPTION, __( 'Click on an event', 'evangtermine' ), 'evangtermine_show_popup', 'et_option_popup' );
		register_setting( 'et_group', Evangtermine_Eventpopup::OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_popup' ) );
		$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_events', Evangtermine_Seo::INTERNAL_OPTION, __( 'Internal events', 'evangtermine' ), 'evangtermine_show_internal', 'et_option_internal' );
		register_setting( 'et_group', Evangtermine_Seo::INTERNAL_OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_internal' ) );
		$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_events', Evangtermine_Eventpopup::OPTION_MATOMO, __( 'Statistics', 'evangtermine' ), 'evangtermine_show_matomo', '' );
		register_setting( 'et_group', Evangtermine_Eventpopup::OPTION_MATOMO, array( 'sanitize_callback' => 'evangtermine_sanitize_matomo' ) );
		$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_events', Evangtermine_Basepage::OPTION_PAGE, __( 'Event page', 'evangtermine' ), 'evangtermine_show_page', 'et_option_page' );
		register_setting( 'et_group', Evangtermine_Basepage::OPTION_PAGE, array( 'sanitize_callback' => array( 'Evangtermine_Basepage', 'sanitize_setting' ) ) );
		$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_events', Evangtermine_Basepage::OPTION_VIEW, __( 'Event page without an event', 'evangtermine' ), 'evangtermine_show_base_view', 'et_option_base_view' );
		register_setting( 'et_group', Evangtermine_Basepage::OPTION_VIEW, array( 'sanitize_callback' => 'evangtermine_sanitize_base_view' ) );
		$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_events', Evangtermine_Scope::OPTION, __( 'Events with their own page', 'evangtermine' ), 'evangtermine_show_scope', '' );
		register_setting( 'et_group', Evangtermine_Scope::OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_scope' ) );
	}

	add_settings_section( 'et_section_design', __( 'Design', 'evangtermine' ), '__return_null', EVANGTERMINE_PAGE_EXPERT );
	$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_design', 'css', __( 'CSS file', 'evangtermine' ), 'evangtermine_show_css', 'et_option_css' );

	add_settings_section( 'et_section_server', __( 'Connection to the calendar', 'evangtermine' ), '__return_null', EVANGTERMINE_PAGE_EXPERT );
	$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_server', Evangtermine_Mode::OPTION, __( 'Output mode', 'evangtermine' ), 'evangtermine_show_mode', 'et_option_mode' );
	// The JSON interface always delivers UTF-8. The stored value stays for single places with mode="compat"; a registered
	// setting without a field in the form would be emptied on saving, so the registration goes with the field.
	if ( ! Evangtermine_Mode::is_json() ) {
		$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_server', 'encoding', __( 'Character encoding', 'evangtermine' ), 'evangtermine_show_encoding', 'et_option_encoding' );
		register_setting( 'et_group', 'encoding', array( 'sanitize_callback' => 'evangtermine_sanitize_encoding' ) );
	}
	$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_server', 'ethost', __( 'Calendar operator host', 'evangtermine' ), 'evangtermine_show_ethost', 'et_option_ethost' );
	$field( EVANGTERMINE_PAGE_EXPERT, 'et_section_server', 'etprotocol', __( 'Protocol', 'evangtermine' ), 'evangtermine_show_etprotocol', 'et_option_protocol' );

	register_setting( 'et_group', Evangtermine_Mode::OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_mode' ) );
	register_setting( 'et_group', 'vid', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'et_group', 'region', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'et_group', 'until', array( 'sanitize_callback' => 'evangtermine_sanitize_until' ) );
	register_setting( 'et_group', 'css', array( 'sanitize_callback' => 'evangtermine_sanitize_css' ) );
	register_setting( 'et_group', 'etprotocol', array( 'sanitize_callback' => 'evangtermine_sanitize_etprotocol' ) );
	register_setting( 'et_group', 'ethost', array( 'sanitize_callback' => 'evangtermine_sanitize_ethost' ) );
}
add_action( 'admin_init', 'evangtermine_admin_init' );
