<?php
/**
 * Entry point of the plugin: constants, shortcodes, widget and CSS hook.
 *
 * @package evangtermine
 * @version 4.2.0
 */

/*
 * Plugin Name: Evangelische Termine
 * Plugin URI: https://github.com/habakuk007/evangtermine
 * Description: Shows the events of the German Protestant event calendar "Evangelische Termine" (www.evangelische-termine.de) with shortcodes and a widget.
 * Author: habakuk
 * Version: 4.2.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author URI: https://profiles.wordpress.org/habakuk/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: evangtermine
 * Domain Path: /languages
 */

/*
 * Originally developed by Norbert Räbiger (WordPress.org: regibaer).
 * Copyright (C) 2017-2022 Norbert Räbiger (E-Mail: mail@oisisi.de)
 * This program is free software; you can redistribute it and/or modify it under the terms
 * of the GNU General Public License as published by the Free Software Foundation; either
 * version 2 of the License, or (at your option) any later version.
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details.
 * You should have received a copy of the GNU General Public License along with this program;
 * if not, write to the Free Software Foundation, Inc., 51 Franklin Street, Fifth Floor,
 * Boston, MA 02110-1301, USA.
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ET_VERSION', '4.2.0' );

// Identifies the content of a ZIP: .github/scripts/build-release.sh fills it in. So two ZIPs with the same version number differ.
define( 'ET_BUILD', '' );

// Version of the scripts and stylesheets in their addresses.
define( 'ET_ASSET_VERSION', '' === ET_BUILD ? ET_VERSION : ET_VERSION . '.' . ET_BUILD );

define( 'ET_DEBUG', false );

/**
 * Main class of the plugin (the lower-case class name is kept for backwards compatibility).
 */
class evangtermine {

	/**
	 * Loads the defaults and the classes and registers shortcodes, widget and hooks.
	 */
	public function __construct() {

		// Defaulteinstellungen laden.
		require_once __DIR__ . '/application/configs/defaults.php';

		// Autoloader aufrufen - über diesen werden die einzelnen Klassen registriert.
		if ( ! defined( 'ET_BASE_PATH' ) ) {
			define( 'ET_BASE_PATH', __DIR__ );
			require_once ET_BASE_PATH . '/autoloader.php';
			Evangtermine_Autoloader::Register();
		}

		// No load_plugin_textdomain(): WordPress loads the language packs of WordPress.org itself. The class adds the
		// bundled translations behind them, for strings that a language pack does not have yet (issue #227).
		Evangtermine_Translations::register();

		// integrate the options menu if an admin ist logged in.
		if ( is_admin() ) {
			require_once __DIR__ . '/application/forms/options.php';
			// Einmaliger Hinweis auf den neuen Ausgabemodus nach dem Update.
			Evangtermine_ModeNotice::register();
		}
		// Options-Seite über das Backend-Menü Plugins aufrufen.
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( 'Evangtermine_PluginOptionsPage', 'etPluginActions' ) );

		// Vorschlagstext für die Datenschutzerklärung (Einstellungen > Datenschutz > Hilfe für die Datenschutzerklärung).
		Evangtermine_Privacy::register();

		// Eigene CSS-Datei aus den Einstellungen einbinden (nach den Stylesheets des Themes).
		add_action( 'wp_enqueue_scripts', array( 'Evangtermine_IncludeCSS', 'etIncludeCSS' ), 20 );

		// Skripte und Stylesheets des Mini-Kalenders registrieren.
		add_action( 'wp_enqueue_scripts', array( 'Evangtermine_ShortcodeMinical', 'registerAssets' ) );

		// Filter der Besucher im JSON-Modus: 3.x-Parameter weiterleiten.
		add_action( 'template_redirect', array( 'Evangtermine_Filters', 'maybe_redirect_legacy' ) );
		add_action( 'template_redirect', array( 'Evangtermine_Datacache', 'browsers_ask_again' ), 20 );

		// shortcode für den Teaser einbinden.
		add_shortcode( 'et_teaser', array( 'Evangtermine_ShortcodeTeaser', 'etTeaser' ) );

		// shortcode für das Veranstaltermodul einbinden.
		add_shortcode( 'et_veranstalter', array( 'Evangtermine_ShortcodeVeranstalter', 'etVeranstalter' ) );

		// shortcode für das Panelsmodul einbinden.
		add_shortcode( 'et_panels', array( 'Evangtermine_ShortcodePanels', 'etPanels' ) );

		// Proxy für die Abrufe des Mini-Kalenders (der Browser der Besucher ruft die Evangelischen Termine nicht direkt ab).
		add_action( 'rest_api_init', array( 'Evangtermine_MinicalProxy', 'registerRoutes' ) );

		// "Mehr laden" von et_panels im JSON-Modus (Issue #206): Route, die die nächste Seite der Kacheln liefert.
		add_action( 'rest_api_init', array( 'Evangtermine_Panelsmore', 'register_routes' ) );

		// Bild-Proxy (Issue #121): täglicher Aufräum-Job für die lokal gespeicherten Bilder.
		Evangtermine_Imageproxy::registerHooks();

		// Einmaliges Upgrade auf 4.0: Modus, Basisseite, Auswahl der Veranstaltungen mit eigener Seite (#123).
		Evangtermine_Upgrade::register();
		// Caches leeren: nach einem Update und nach geänderten Einstellungen (#292).
		Evangtermine_Cachepurge::register();

		// Veranstaltungsseiten (4.0, Issue #110): Basisseite, Rewrite-Regeln, Statuscodes, Platzhalter [et_detail].
		Evangtermine_Basepage::register();
		Evangtermine_Eventpage::register();
		// Seiten der Veranstaltungsreihen (4.2, #321): Regeln, Statuscodes, Titel und Canonical.
		Evangtermine_Seriespage::register();
		// RSS-Feed und Kalender mit allen Terminen (#300, #301).
		Evangtermine_Feeds::register();
		// Popup der Veranstaltungsseiten (#118).
		Evangtermine_Eventpopup::register();
		// Meta-Angaben und strukturierte Daten der Veranstaltungsseiten, noindex (#113, #114).
		Evangtermine_Seo::register();
		// Sitemap der Veranstaltungsseiten (#115).
		Evangtermine_Sitemap::register();

		// shortcode für den Mini-Kalender.
		add_shortcode( 'et_minical', array( 'Evangtermine_ShortcodeMinical', 'etMinical' ) );

		// Widget einbinden.
		add_action( 'widgets_init', 'evangtermine_register_widget' );
	}
}

/**
 * Registers the widget. Declared at top level, not inside the constructor.
 *
 * @return void
 */
function evangtermine_register_widget() { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- Hook callback next to the entry class.
	register_widget( 'EtWidget' );
}

// Aufräum-Job der Bilder beim Deaktivieren entfernen (Issue #121).
register_deactivation_hook( __FILE__, array( 'Evangtermine_Imageproxy', 'unscheduleCleanup' ) );
register_deactivation_hook( __FILE__, array( 'Evangtermine_Basepage', 'on_deactivation' ) );
register_deactivation_hook( __FILE__, array( 'Evangtermine_Sitemap', 'unschedule' ) );

new evangtermine();

// Neue Installation: JSON-Modus als Standard. Ein Update löst den Hook nicht aus und bleibt im Kompatibilitätsmodus.
register_activation_hook( __FILE__, array( 'Evangtermine_Mode', 'on_activation' ) );

// Basisseite der Veranstaltungsseiten anlegen und die Rewrite-Regeln einmalig neu schreiben (nur wenn die Seiten aktiv sind).
register_activation_hook( __FILE__, array( 'Evangtermine_Basepage', 'on_activation' ) );
