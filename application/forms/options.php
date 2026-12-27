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

// TODO Thumbnail in der Detailansicht ja/nein integrieren.

/**
 * Optionsmenü hinzufügen.
 */
function evangtermine_menu() {
	add_options_page( __( 'Evangelische Termine – Settings', 'evangtermine' ), 'Evangelische Termine', 'manage_options', 'options.php', 'evangtermine_options' );
}
add_action( 'admin_menu', 'evangtermine_menu' );

/**
 * Gibt die Beschreibung der Einstellungsseite aus.
 */
function evangtermine_show_section() {
	echo '<p>' . esc_html__( 'Here you set the basic settings for the plugin. They apply to all shortcodes and the widget unless a value is given there: the shortcode parameters and the widget settings take precedence.', 'evangtermine' ) . '</p>';
}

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
 */
function evangtermine_show_select( $id, $name, $items, $current ) {
	echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" aria-describedby="' . esc_attr( $id . '_description' ) . '">';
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
	evangtermine_show_description( 'et_option_mode', __( 'The JSON mode builds the lists from the data of Evangelische Termine with the templates of this plugin. The compatibility mode shows the HTML of the calendar server unchanged, as the earlier versions did. A shortcode attribute mode="json" or mode="compat" and the widget field “Output mode” override this setting for a single place.', 'evangtermine' ) );
}

/**
 * Seite für die Veranstaltungen (Basisseite mit dem Platzhalter [et_detail]).
 */
function evangtermine_show_page() {
	echo wp_dropdown_pages( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core escapes the markup of its own dropdown.
		array(
			'name'              => esc_attr( Evangtermine_Basepage::OPTION_PAGE ),
			'id'                => 'et_option_page',
			'selected'          => Evangtermine_Basepage::page_id(),
			'show_option_none'  => esc_html__( '— None —', 'evangtermine' ),
			'option_none_value' => '0',
			'echo'              => false,
		)
	);
	evangtermine_show_description( 'et_option_page', __( 'The page that shows every event under its own address, for example /event/2026-11-23-title-8160643/. It must contain the placeholder [et_detail]; text around it appears on every event page. Text between [et_detail] and [/et_detail] appears only when somebody opens the page without an event, instead of the next events. If you rename or move the page, the old addresses forward to the new ones.', 'evangtermine' ) );
}

/**
 * Inputfelder.
 * Veranstalter-ID(s): kommagetrennte Liste der Veranstalter-IDs der Evangelischen Termine.
 */
function evangtermine_show_vid() {
	$vid = get_option( 'vid' );
	echo '<input id="et_option_vid" name="vid" type="text" value="' . esc_attr( $vid ) . '" aria-describedby="et_option_vid_description" />';
	evangtermine_show_description( 'et_option_vid', __( 'The ID of your organizer at Evangelische Termine. It is shown at the top right after you log in there. Enter several IDs separated by commas and without spaces, for example 952,988. Without an organizer ID no events are shown.', 'evangtermine' ) );
}

/**
 * Dekanats-ID: Dekanatsnummer. Wird als Parameter "region" an die Evangelischen Termine übergeben.
 */
function evangtermine_show_region() {
	$region = get_option( 'region' );
	echo '<input id="et_option_region" name="region" type="text" value="' . esc_attr( $region ) . '" aria-describedby="et_option_region_description" />';
	evangtermine_show_description( 'et_option_region', __( 'The number of a deanery (Dekanat) at Evangelische Termine. The events of all organizers of this deanery are shown. Enter several numbers separated by commas. Leave the field empty if only the events of the organizers above should appear.', 'evangtermine' ) );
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
		'yes' => __( 'yes', 'evangtermine' ),
		'no'  => __( 'no', 'evangtermine' ),
	);
	evangtermine_show_select( 'et_option_until', 'until', $items, $until );
	evangtermine_show_description( 'et_option_until', __( 'With “yes” an event stays visible until it has ended. With “no” it disappears from the list as soon as it has started. Default: yes.', 'evangtermine' ) );
}

/**
 * Eigene CSS-Datei. Dadurch werden die CSS-Einstellungen der Evangelischen Termine überschrieben.
 */
function evangtermine_show_css() {
	$css = get_option( 'css' );
	echo '<input id="et_option_css" name="css" type="text" value="' . esc_attr( $css ) . '" size="40" aria-describedby="et_option_css_description" />';
	evangtermine_show_description( 'et_option_css', __( 'The address (URL) of your own CSS file. It is loaded instead of the Evangelische Termine stylesheet. Empty: the Evangelische Termine stylesheet is used. With the value nocss no stylesheet is loaded at all, for example if the styling is already part of your theme.', 'evangtermine' ) );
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
	evangtermine_show_description( 'et_option_encoding', __( 'The character encoding of your website. Evangelische Termine delivers the data in this encoding. UTF-8 is correct for almost all WordPress sites; only change the value if umlauts are displayed incorrectly. Default: UTF-8.', 'evangtermine' ) );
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
	evangtermine_show_description( 'et_option_protocol', __( 'The protocol your server uses to fetch the events from the calendar operator. Choose http:// only if the calendar operator does not offer https://; the connection is then unencrypted.', 'evangtermine' ) );
}

/**
 * Gibt das Eingabefeld für den Host der Evangelischen Termine aus.
 */
function evangtermine_show_ethost() {
	$ethost = get_option( 'ethost' );
	echo '<input id="et_option_ethost" name="ethost" type="text" value="' . esc_attr( $ethost ) . '" size="40" aria-describedby="et_option_ethost_description" />';
	/* translators: %s: host name, e.g. www.evangelische-termine.de */
	$description = __( 'The server the events are fetched from: the host name only, without http:// and without a path. Empty: %s. Another value is only needed if your regional church (Landeskirche) runs its own calendar.', 'evangtermine' );
	evangtermine_show_description( 'et_option_ethost', sprintf( $description, ET_DEFAULT_HOST ) );
}

/**
 * Aufbau der Optionen.
 */
function evangtermine_options() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'evangtermine' ) );
	}
	?>
<div class="wrap">
	<h1>Evangelische Termine</h1>
	<p><a href="<?php echo esc_url( ET_DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'evangtermine' ); ?></a></p>
	<?php if ( isset( $_GET['et_cache_cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message. ?>
	<div class="notice notice-success is-dismissible" role="status"><p><?php esc_html_e( 'The cache was cleared.', 'evangtermine' ); ?></p></div>
	<?php endif; ?>
	<?php if ( isset( $_GET['et_scope_added'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message. ?>
	<div class="notice notice-success is-dismissible" role="status"><p><?php esc_html_e( 'The events were included. They now have their own page on this site.', 'evangtermine' ); ?></p></div>
	<?php endif; ?>
	<?php
	// Das Formular merkt sich die Adresse für den Rücksprung (_wp_http_referer): ohne den Parameter der Meldung,
	// sonst erscheint sie nach "Änderungen speichern" erneut.
	$_SERVER['REQUEST_URI'] = remove_query_arg( array( 'et_cache_cleared', 'et_scope_added' ) );
	?>
	<form method="post" action="options.php">
		<?php settings_fields( 'et_group' ); ?>
		<?php do_settings_sections( 'et_menu_slug' ); ?>
		<?php submit_button(); ?>
	</form>
	<?php evangtermine_show_scope_form(); ?>
	<?php evangtermine_show_diagnostics(); ?>
	<p class="description" id="et_version"><?php echo esc_html( evangtermine_version_text( ET_VERSION, ET_BUILD ) ); ?></p>
</div>
	<?php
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
		Evangtermine_Eventpopup::AUTO   => __( 'On wide screens only (default)', 'evangtermine' ),
		Evangtermine_Eventpopup::ALWAYS => __( 'Always', 'evangtermine' ),
		Evangtermine_Eventpopup::NEVER  => __( 'Never', 'evangtermine' ),
	);
	evangtermine_show_select( 'et_option_popup', Evangtermine_Eventpopup::OPTION, $choices, Evangtermine_Eventpopup::stored() );
	evangtermine_show_description( 'et_option_popup', __( 'A click on an event opens it in a popup above the list. Otherwise the page of the event opens. The links always lead to the page, for example in a new tab or from a search engine.', 'evangtermine' ) );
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
			'exclude'           => array( Evangtermine_Basepage::page_id() ),
			'show_option_none'  => esc_html__( '— Automatic —', 'evangtermine' ),
			'option_none_value' => '0',
			'echo'              => false,
		)
	);
	/* translators: %s: address of a page */
	evangtermine_show_description( 'et_option_calendar_page', sprintf( __( 'The links to all events lead here. “Automatic” takes the parent page of the event page or the first page with a list of events. At the moment: %s', 'evangtermine' ), Evangtermine_Basepage::calendar_url() ) );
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
	evangtermine_show_description( 'et_option_base_view', __( 'What visitors get who open the event page without an event. The page shows the next events, or your own content between [et_detail] and [/et_detail]. The pages of the events stay as they are.', 'evangtermine' ) );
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
	evangtermine_show_description( 'et_option_internal', __( 'Events that were entered as internal in the calendar have a page too. Anyone who knows the address can open it. This setting only tells search engines not to list these pages (noindex).', 'evangtermine' ) );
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
	add_settings_section( 'et_section', __( 'Basic settings', 'evangtermine' ), 'evangtermine_show_section', 'et_menu_slug' );

	add_settings_field( Evangtermine_Mode::OPTION, __( 'Output mode', 'evangtermine' ), 'evangtermine_show_mode', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_mode' ) );
	add_settings_field( 'vid', __( 'Organizer ID', 'evangtermine' ), 'evangtermine_show_vid', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_vid' ) );
	add_settings_field( 'region', __( 'Deanery ID', 'evangtermine' ), 'evangtermine_show_region', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_region' ) );
	add_settings_field( 'until', __( 'Show events until they end', 'evangtermine' ), 'evangtermine_show_until', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_until' ) );
	add_settings_field( 'css', __( 'CSS file', 'evangtermine' ), 'evangtermine_show_css', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_css' ) );
	// The JSON interface always delivers UTF-8. The stored value stays for single places with mode="compat"; a registered
	// setting without a field in the form would be emptied on saving, so the registration goes with the field.
	if ( ! Evangtermine_Mode::is_json() ) {
		add_settings_field( 'encoding', __( 'Character encoding', 'evangtermine' ), 'evangtermine_show_encoding', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_encoding' ) );
		register_setting( 'et_group', 'encoding', array( 'sanitize_callback' => 'evangtermine_sanitize_encoding' ) );
	}
	add_settings_field( 'etprotocol', __( 'Protocol', 'evangtermine' ), 'evangtermine_show_etprotocol', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_protocol' ) );
	add_settings_field( 'ethost', __( 'Calendar operator host', 'evangtermine' ), 'evangtermine_show_ethost', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_ethost' ) );

	if ( Evangtermine_Eventpage::is_enabled( true ) ) {
		add_settings_field( Evangtermine_Basepage::OPTION_PAGE, __( 'Event page', 'evangtermine' ), 'evangtermine_show_page', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_page' ) );
		register_setting( 'et_group', Evangtermine_Basepage::OPTION_PAGE, array( 'sanitize_callback' => array( 'Evangtermine_Basepage', 'sanitize_setting' ) ) );
		add_settings_field( Evangtermine_Basepage::OPTION_CALENDAR, __( 'Page with all events', 'evangtermine' ), 'evangtermine_show_calendar_page', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_calendar_page' ) );
		register_setting( 'et_group', Evangtermine_Basepage::OPTION_CALENDAR, array( 'sanitize_callback' => array( 'Evangtermine_Basepage', 'sanitize_calendar' ) ) );
		add_settings_field( Evangtermine_Basepage::OPTION_VIEW, __( 'Event page without an event', 'evangtermine' ), 'evangtermine_show_base_view', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_base_view' ) );
		register_setting( 'et_group', Evangtermine_Basepage::OPTION_VIEW, array( 'sanitize_callback' => 'evangtermine_sanitize_base_view' ) );
		add_settings_field( Evangtermine_Scope::OPTION, __( 'Events with their own page', 'evangtermine' ), 'evangtermine_show_scope', 'et_menu_slug', 'et_section' );
		add_settings_field( Evangtermine_Seo::INTERNAL_OPTION, __( 'Internal events', 'evangtermine' ), 'evangtermine_show_internal', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_internal' ) );
		register_setting( 'et_group', Evangtermine_Seo::INTERNAL_OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_internal' ) );
		add_settings_field( Evangtermine_Eventpopup::OPTION, __( 'Popup', 'evangtermine' ), 'evangtermine_show_popup', 'et_menu_slug', 'et_section', array( 'label_for' => 'et_option_popup' ) );
		register_setting( 'et_group', Evangtermine_Eventpopup::OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_popup' ) );
		register_setting( 'et_group', Evangtermine_Scope::OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_scope' ) );
	}
	register_setting( 'et_group', Evangtermine_Mode::OPTION, array( 'sanitize_callback' => 'evangtermine_sanitize_mode' ) );
	register_setting( 'et_group', 'vid', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'et_group', 'region', array( 'sanitize_callback' => 'sanitize_text_field' ) );
	register_setting( 'et_group', 'until', array( 'sanitize_callback' => 'evangtermine_sanitize_until' ) );
	register_setting( 'et_group', 'css', array( 'sanitize_callback' => 'evangtermine_sanitize_css' ) );
	register_setting( 'et_group', 'etprotocol', array( 'sanitize_callback' => 'evangtermine_sanitize_etprotocol' ) );
	register_setting( 'et_group', 'ethost', array( 'sanitize_callback' => 'evangtermine_sanitize_ethost' ) );
}
add_action( 'admin_init', 'evangtermine_admin_init' );

?>