=== Evangelische Termine ===

Contributors: habakuk
Tags: events, calendar, church, evangelische termine, elkb
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Donate link: https://trumpkin.de/donate

Shows the events of the German Protestant event calendar "Evangelische Termine" on your site, with shortcodes and a widget.

== Description ==

"Evangelische Termine" ([www.evangelische-termine.de](https://www.evangelische-termine.de/)) is the event calendar of the Protestant churches in Germany. This plugin fetches the events of one or more organisers, or of a whole region (Dekanat), from that calendar and shows them in WordPress. Shortcodes and a widget control what is shown.

The calendar itself is in German, so its output is in German.

= Shortcodes =

* `[et_veranstalter]`: event list with a filter form, pagination and detail view, for example `[et_veranstalter vid="952"]`
* `[et_teaser]`: event list without a search form, for example `[et_teaser vid="952,988" itemsperpage="5"]`
* `[et_panels]`: events as panels with their images, for example `[et_panels vid="952"]`
* `[et_minical]`: the mini calendar of Evangelische Termine, for example `[et_minical vid="952"]`

The widget "Evangelische Termine" shows the next events in a widget area. Every default from the settings can be overridden per shortcode and per widget. [Documentation (German)](https://github.com/habakuk007/evangtermine/tree/master/docs)

To hide the "Mehr laden" (load more) panel of `[et_panels]`, add `#load1 { display: none; }` to your CSS.

== External service ==

This plugin fetches the events live from an external service: Evangelische Termine ([www.evangelische-termine.de](https://www.evangelische-termine.de)). The host can be changed in the settings, for example for the calendar of another regional church.

* **When:** every time `[et_veranstalter]`, `[et_teaser]`, `[et_panels]` or the widget is shown. The output of `[et_teaser]` and of the widget is cached for 5 minutes. `[et_minical]` loads its data from your own site: its JavaScript calls two public REST routes of this plugin (`/wp-json/evangtermine/v1/minical/events` and `/detail`), and your server fetches the data from the host in the settings. These answers are cached for 5 minutes too.
* **What is sent:** the query parameters (organiser ID, region ID, filters, a visitor's search term and page number, the ID of an event), the URL of the requesting page as Referer and the plugin version in the User-Agent. This request is made by your server, so it does not contain the IP addresses of your visitors. For `[et_minical]` only known filter parameters are passed on (organiser, region, filters, search term), the month and the ID of an event.
* **Returned content:** the HTML delivered by the service is shown on your site as it is, without filtering. Only use a host that you trust. Scripts and libraries (jQuery, jQuery UI, Bootstrap, Font Awesome) are loaded from WordPress and from this plugin, not from the service.
* **What the visitor's browser loads directly:** the images of events in `[et_panels]` and in the detail view, which are stored at the service's hosting provider (currently `et-live.obsv3.de-global-1.spacenet.cloud`) or at the service itself, also in the popup of `[et_minical]` (shown after a click on an event). These servers receive the IP address and the user agent of the visitor. The popup loads no stylesheets, scripts or fonts of the service; its stylesheet comes from this plugin. The calendar and the list of events of `[et_minical]`, `[et_teaser]` and the widget load nothing from other servers.
* **Privacy policy text:** the plugin adds a suggested text about this data flow to the WordPress Privacy Policy Guide ("Settings" > "Privacy" > "Policy Guide"). It names the host from your settings.
* **Privacy policy of the service:** [https://www.evangelische-termine.de/datenschutz](https://www.evangelische-termine.de/datenschutz)
* **Terms of use of the service:** [https://www.evangelische-termine.de/nutzungsbedingungen](https://www.evangelische-termine.de/nutzungsbedingungen) (announced, not yet published)

== Installation ==

1. Upload the folder `evangtermine` to `/wp-content/plugins/`, or install the plugin from the "Plugins" screen in WordPress.
2. Activate the plugin on the "Plugins" screen.
3. Enter your organiser ID under "Settings" > "Evangelische Termine".
4. Add a shortcode to a page or post, or add the widget "Evangelische Termine" to a widget area.

= Where do I find my organiser ID? =

Log in at [www.evangelische-termine.de](https://www.evangelische-termine.de/). The organiser ID (Veranstalter-ID) is shown at the top right.

= Settings =

The settings are under "Settings" > "Evangelische Termine". The encoding is `utf8` (default) or `latin1`, the protocol `http://` or `https://` (default). The calendar operator host (Host des Kalenderbetreibers) defaults to `www.evangelische-termine.de`.

= Calendar hosts =

Enter one of these bare domain names as "Calendar operator host" to show the calendar of another regional church. The list is not exhaustive and may change.

* Bavaria (ELKB, default): `www.evangelische-termine.de`
* Rhineland (EKiR): `termine.ekir.de`
* Berlin-Brandenburg (EKBO): `ekbo-termine.de`
* Hesse and Nassau (EKHN): `termine.ekhn.de`
* Saxony (EVLKS): `kalender.evlks.de`
* Westphalia (EKvW): `veranstaltungen-ekvw.de`
* Oldenburg (ELKiO): `termine.kirche-oldenburg.de`

== Frequently Asked Questions ==

= Can I show a list without the search form? =

Yes. `[et_veranstalter]` always shows the filter form. Use `[et_teaser]` for a plain list.

= My regional church runs its own calendar host. Can I use it? =

Yes. Enter the host name under "Settings" > "Evangelische Termine" > "Calendar operator host". Local and private addresses are rejected. The known hosts are listed under "Calendar hosts".

= The page shows "The event calendar is currently unavailable". =

The request to the calendar failed or took too long. Check that your server may open outgoing HTTPS connections to the calendar host and that the "Calendar operator host" setting is correct. The plugin waits up to 15 seconds for an answer; the filter `evangtermine_http_timeout` changes that (1 to 30 seconds).

= New events do not show up in the widget immediately. =

The output of the widget and of `[et_teaser]` is cached for 5 minutes. The filter `evangtermine_cache_ttl` changes the lifetime in seconds; 0 switches the cache off.

= How do I clear the cache, for example after an update? =

The plugin's own cache (widget, `[et_teaser]`, `[et_minical]`) expires after 5 minutes and is renewed automatically after an update of the plugin. With WP-CLI you can clear it at once with `wp transient delete --all` (also clears the transients of other plugins; they are rebuilt). If your site uses a persistent object cache (Redis, Memcached), use `wp cache flush`. Also clear the cache of a caching plugin, of your hoster or of a CDN, then reload the page in the browser.

= How do I use my own styles? =

Enter the URL of your CSS file under "CSS-Datei" in the settings. It replaces the stylesheet of Evangelische Termine. Enter `nocss` if your theme already contains the styles. The elements use class names starting with `et_`.

= Are there other plugins for this calendar? =

Yes. The service has its own widget for any CMS (after login: "Information" > "Widgets"). This plugin stores no events and always shows the live calendar. These plugins import the events instead:

* [Evangelische Termine für The Events Calendar](https://wordpress.org/plugins/evangelische-termine-for-the-events-calendar/): events in The Events Calendar
* [Ev. Kirchen Termine](https://wordpress.org/plugins/ev-kirchen-termine/): events as posts
* [Evangelische Termine / EKiR](https://github.com/Byggvir/evangelische_termine): not on WordPress.org

== Parameters ==

The parameters are described in the [manual of Evangelische Termine](https://handbuch.evangelische-termine.de/anzeige-im-internet/ausgabe-parameter) (German). The plugin supports:

**vid**: organiser ID or several IDs separated by commas, for example `[et_teaser vid="952,988"]`.

**region**: three-digit region number, or several numbers separated by commas. `[et_veranstalter]` then shows a field to choose the organiser. Set `vid` to `all` or to a preselected organiser.

**eventtype**: ID of the event category. A leading `-` excludes it. Several IDs can be separated by commas.

**highlight**: `all` or `high` (only highlighted events).

**people**, **person**, **place**, **ipm**, **cha**: comma-separated IDs of target groups, contact persons, venues, event types (input masks) and channels.

**itemsperpage**: number of events. For `[et_veranstalter]` use 5, 10, 20, 30, 40, 50 or 100. Default: 20.

**dest**: `extern` (public only, default), `intern` or `all`.

**until**: show an event until its end date (`yes`, default) or not (`no`).

**q**: search terms, separated by spaces.

**auswahl**: `eb` for adult education events in Bavaria.

= Widget =

The widget form offers these parameters except `people` and `person`, plus a field for additional parameters in the form `param1=value1&param2=value2`.

= Filters for developers =

* `evangtermine_http_timeout`: request timeout in seconds (default 15, 1 to 30).
* `evangtermine_cache_ttl`: cache lifetime of `[et_teaser]` and the widget in seconds (default 300, 0 = off).

= Credits =

Originally developed by Norbert Räbiger ([profiles.wordpress.org/regibaer](https://profiles.wordpress.org/regibaer)).

== Screenshots ==

1. Settings of the plugin
2. Output of the shortcode `[et_veranstalter]`
3. Output of the shortcode `[et_teaser]`
4. Widget settings
5. Output of the widget

== Changelog ==

= 3.5.1 =
* Security: the popup of `[et_minical]` no longer loads stylesheets and scripts of the service; it uses a stylesheet bundled with the plugin, runs no scripts and can only be shown inside your own site.
* Security: the REST routes of `[et_minical]` only answer requests created by the shortcode (signed parameters and event IDs, months near today), so visitors can no longer use them for other calendar queries or fill the cache. Clear the page cache after updating, otherwise cached pages keep the mini calendar without a signature.
* Fixed: on AMP pages the event links of `[et_teaser]`, the widget and `[et_panels]` did nothing. AMP removes the JavaScript they relied on; there they are now plain links that open the event page of the calendar in a new tab. Normal pages are unchanged. Filter `evangtermine_is_amp` for other AMP solutions.
* Added: suggested text for your privacy policy under "Settings" > "Privacy" > "Policy Guide".
* Updated: tested with WordPress 7.2.

= 3.5.0 =
* Changed: the default stylesheet and the placeholder image come from the plugin, not from the service.
* Changed: `[et_minical]` no longer calls the service from the visitor's browser. Data and detail view come through two public read-only REST routes of this plugin, cached for 5 minutes.
* Changed: the settings page explains every setting; English source strings, German translations included.
* Security: unknown request parameters are no longer passed on, the `css` shortcode attribute only accepts `nocss`, and the settings page warns about `http://`.
* Fixed: search term on page 2 and reset in `[et_veranstalter]`; the widget keeps a custom title; heading tags in the detail view.
* Added: "Documentation" link on the settings page and plugin row; the `docs/` folder.

See changelog.txt for older entries.

== Upgrade Notice ==

= 3.5.1 =
The mini calendar popup now uses a stylesheet of the plugin, and the mini calendar only accepts requests signed by the page. After updating, clear the cache of your caching plugin, hoster or CDN, or the mini calendar stays empty on cached pages. Then open a popup to check it.

= 3.5.0 =
The mini calendar no longer contacts the calendar from the visitor's browser; your server fetches the data. Please check it after updating.
