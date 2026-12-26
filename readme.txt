=== Evangelische Termine ===

Contributors: habakuk
Tags: events, calendar, church, evangelische termine, elkb
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Donate link: https://trumpkin.de/donate

Shows the events of the German Protestant event calendar "Evangelische Termine" on your site, with shortcodes and a widget.

== Description ==

"Evangelische Termine" ([www.evangelische-termine.de](https://www.evangelische-termine.de/)) is the event calendar of the Protestant churches in Germany. This plugin fetches the events of one or more organisers, or of a whole region (Dekanat), from that calendar and shows them in WordPress.

The calendar and its output are in German.

= Shortcodes =

* `[et_veranstalter]`: event list with a filter form, pagination and detail view, for example `[et_veranstalter vid="952"]`
* `[et_teaser]`: event list without a search form, for example `[et_teaser vid="952,988" itemsperpage="5"]`
* `[et_panels]`: events as panels with their images, for example `[et_panels vid="952"]`
* `[et_minical]`: the mini calendar of Evangelische Termine, for example `[et_minical vid="952"]`

The widget "Evangelische Termine" shows the next events in a widget area. Shortcode and widget attributes override the settings. [Documentation (German)](https://habakuk007.github.io/evangtermine/)

To hide the "Mehr laden" (load more) panel of `[et_panels]`, use the CSS `#load1 { display: none; }`. In the JSON mode the "Load more events" button of `[et_panels]` has the class `et_loadbutton` (it loads the next tiles from your own site, and is a link to the next page without JavaScript).

= A page for every event =

Every event gets its own page on your site, for example `/veranstaltung/2026-11-23-orgelkonzert-8160643/`, with structured data for search engines and an entry in the sitemap. The plugin creates one page, "Veranstaltung", with the placeholder `[et_detail]`; you can add your own text to it. The pages of the events are generated from the calendar data and cannot be edited in WordPress.

* **Which events:** those of the organiser ID and deanery ID in the settings, or of the table "Events with their own page". Other events keep the link to the calendar.
* **Popup:** on wide screens an event opens in a popup above the list, on phones its page opens. The setting "Popup" changes that.
* **SEO plugins:** Yoast SEO and Rank Math are supported. With any other SEO plugin the event pages work but are `noindex`.
* **Requirements:** the JSON mode and pretty permalinks.

= Output mode =

In the JSON mode the plugin builds the lists, tiles and event pages itself from the data of the calendar. The compatibility mode shows the HTML of the calendar server, as in the versions up to 3.6; it has no event pages and will be removed in version 5.0. An update from 3.x switches to the JSON mode unless you chose the compatibility mode before; a notice leads back. The shortcode attribute `mode` and the widget field "Output mode" override the setting for one place.

== External service ==

This plugin fetches the events live from an external service: Evangelische Termine ([www.evangelische-termine.de](https://www.evangelische-termine.de)). The host can be changed in the settings.

* **When:** when a page shows events and the data stored by the plugin has expired. In the JSON mode lists are kept for 15 minutes and single events for 60 minutes (see "Cache" in the settings), in the compatibility mode `[et_teaser]` and the widget for 5 minutes. The data of `[et_minical]` and the popups of events without their own page are always kept for 5 minutes. A background job fetches the upcoming events for the sitemap about every six hours. `[et_minical]`, the event popups and "Load more events" call public REST routes of your own site (`/wp-json/evangtermine/v1/`); your server then asks the calendar.
* **What is sent:** the query parameters (organiser ID, region ID, filters, search term, page number, event ID) and the plugin version in the User-Agent. In the compatibility mode, and in the detail view (`?etID=`) of an event without its own page, also the URL of the requesting page as Referer. Your server makes the request, so it contains no visitor IP addresses.
* **Returned content:** in the JSON mode the data is escaped, and HTML in it is filtered. In the compatibility mode, and in the popup and the detail view (`?etID=`) of an event without its own page, the HTML of the service is shown as it is. Only use a host that you trust. Scripts and libraries are loaded from WordPress and from this plugin.
* **Images:** in the JSON mode your server downloads the images once and stores them in `wp-content/uploads/evangtermine/`, so visitors load them from your site. In the compatibility mode, and in the popup and the detail view of an event without its own page, the visitor's browser loads the images directly from a server of the calendar host, which receives the IP address and the user agent of the visitor.
* **Links:** an event page can link to the place on OpenStreetMap. Nothing is loaded from there before a visitor clicks the link.
* **Privacy policy text:** the plugin adds a suggested text about this data flow to the Privacy Policy Guide.
* **Privacy policy of the service:** [https://www.evangelische-termine.de/datenschutz](https://www.evangelische-termine.de/datenschutz)
* **Terms of use of the service:** [https://www.evangelische-termine.de/nutzungsbedingungen](https://www.evangelische-termine.de/nutzungsbedingungen) (announced, not yet published)

== Installation ==

1. Upload the folder `evangtermine` to `/wp-content/plugins/`, or install it from the "Plugins" screen.
2. Activate the plugin on the "Plugins" screen.
3. Enter your organiser ID under "Settings" > "Evangelische Termine".
4. Add a shortcode to a page or post, or add the widget "Evangelische Termine" to a widget area.

= Where do I find my organiser ID? =

Log in at [www.evangelische-termine.de](https://www.evangelische-termine.de/). The organiser ID (Veranstalter-ID) is shown at the top right.

= Calendar hosts =

Enter one of these domain names as "Calendar operator host" to show the calendar of another regional church. The list may change.

* Bavaria (ELKB, default): `www.evangelische-termine.de`
* Rhineland (EKiR): `termine.ekir.de`
* Berlin-Brandenburg (EKBO): `ekbo-termine.de`
* Hesse and Nassau (EKHN): `termine.ekhn.de`
* Saxony (EVLKS): `kalender.evlks.de`
* Westphalia (EKvW): `veranstaltungen-ekvw.de`
* Oldenburg (ELKiO): `termine.kirche-oldenburg.de`

== Frequently Asked Questions ==

= Can I show a list without the search form? =

Yes. Use `[et_teaser]` for a plain list. In the JSON mode `[et_veranstalter filters="none"]` hides the form too.

= My regional church runs its own calendar host. Can I use it? =

Yes. Enter its host name under "Settings" > "Evangelische Termine" > "Calendar operator host" (see "Calendar hosts" on the "Installation" tab). Addresses of your own computer or local network (for example `localhost` or `192.168.x.x`) are rejected.

= The page shows "The event calendar is currently unavailable". =

The request to the calendar failed or took too long. Check that your server may open outgoing HTTPS connections to the host and that the "Calendar operator host" setting is correct. The plugin waits up to 15 seconds; the filter `evangtermine_http_timeout` changes that (1 to 30).

= New events do not show up in the widget immediately. =

In the JSON mode, lists are cached for the duration set in the "Cache" section of "Settings" > "Evangelische Termine" (default 15 minutes). `[et_minical]`, and in the compatibility mode also `[et_teaser]` and the widget, are cached for 5 minutes; the filter `evangtermine_cache_ttl` changes that lifetime in seconds, 0 switches it off. "Clear cache" empties both.

= How do I clear the cache, for example after an update? =

Go to "Settings" > "Evangelische Termine", find the "Cache" section and click "Clear cache". It deletes the data the plugin has stored and empties the page cache of a detected caching plugin. Also clear the cache of your hoster or a CDN, which the plugin cannot reach.

= Why does an event link to the calendar and not to a page on my site? =

It is not one of the "Events with their own page" in the settings, or it was entered as internal in the calendar. The settings page names the pages and widgets with such events.

= Can I go back to the output of version 3? =

Yes. Choose "Compatibility mode" under "Settings" > "Evangelische Termine" > "Output mode". The event pages are then switched off.

= How do I use my own styles? =

Enter the URL of your CSS file under "CSS-Datei" in the settings. It replaces the stylesheet of Evangelische Termine; `nocss` loads none. The elements use class names starting with `et_`.

= Are there other plugins for this calendar? =

Yes. This plugin shows the live calendar and stores no events. Alternatives:

* The web widget of Evangelische Termine: JavaScript that runs in the visitor's browser and works in any CMS. Create it after logging in at [www.evangelische-termine.de/Admin/widgetlist](https://www.evangelische-termine.de/Admin/widgetlist).
* [Evangelische Termine für The Events Calendar](https://wordpress.org/plugins/evangelische-termine-for-the-events-calendar/): imports events into the plugin The Events Calendar, which is required. The free version imports 5 events, the import runs through a third-party service, last updated 2022.
* [Ev. Kirchen Termine](https://wordpress.org/plugins/ev-kirchen-termine/): imports events as its own post type, with a page per event and shortcodes for a list and a calendar. Images are stored locally. New in 2026.
* [Evangelische Termine / EKiR](https://github.com/Byggvir/evangelische_termine) (not on WordPress.org): shows the events live like this plugin, with a shortcode and a widget. Last updated 2019.

== Parameters ==

The parameters are described in the [manual of Evangelische Termine](https://handbuch.evangelische-termine.de/anzeige-im-internet/ausgabe-parameter) (German). The plugin supports:

**vid**: organiser ID or several IDs separated by commas, for example `[et_teaser vid="952,988"]`.

**region**: three-digit region number, or several separated by commas. `[et_veranstalter]` then shows a field to choose the organiser; set `vid` to `all` or to a preselected organiser.

**eventtype**: ID of the event category. A leading `-` excludes it. Several IDs can be separated by commas.

**highlight**: `all` or `high` (only highlighted events).

**people**, **person**, **place**, **ipm**, **cha**: comma-separated IDs of target groups, contact persons, venues, event types (input masks) and channels.

**itemsperpage**: number of events. For `[et_veranstalter]` use 5, 10, 20, 30, 40, 50 or 100. Default: 20.

**dest**: `extern` (public only, default), `intern` or `all`.

**until**: show an event until its end date (`yes`, default) or not (`no`).

**past**: `[et_minical]` shows past events by default, up to 12 months back; `past="no"` switches them off.

**q**: search terms, separated by spaces.

**auswahl**: `eb` for adult education events in Bavaria.

**filters**: filters of the visitor form of `[et_veranstalter]` in the JSON mode, separated by commas, in the order of the form: `month`, `q`, `eventtype` (or `type`), `people`, `highlight`, `organiser` (these six are the default), `place`, `bf`, `lang`, `zip`, `daterange`, `today`, `past`, `education`, `channel`; `none` hides the form. Fields without a choice are left out (checked for up to 300 events).

**mode**: `json` or `compat` (see "Output mode"): overrides the global setting "Output mode" for this one shortcode.

**show_organiser**, **show_city**: `auto`, `show` or `hide` the organiser and the city of each event in the lists of the JSON mode; `auto` (default) leaves them out if they are the same for all events of the page.

**show_person**: `show` or `hide` (default) the contact person of each event in the lists of the JSON mode.

**compact**: `1` for a compact list in the JSON mode: smaller text, no description, one line per event where it fits.

= Widget =

The widget form offers these parameters except `people` and `person`, plus a field for additional parameters in the form `param1=value1&param2=value2`.

= Filters for developers =

* `evangtermine_http_timeout`: request timeout in seconds (default 15, 1 to 30).
* `evangtermine_event_fields`: sections of the event page (add, remove, reorder).
* `evangtermine_event_head`: title, description, meta tags and structured data of the event page.
* `evangtermine_cold_miss_limit`, `evangtermine_known_event_limit`: page views per minute that may ask the calendar (default 120, and 600 for events the plugin already knows).
* `evangtermine_cache_cleared` (action): runs after "Clear cache".
* `evangtermine_cache_ttl`: cache lifetime of `[et_minical]`, and in the compatibility mode of `[et_teaser]` and the widget, in seconds (default 300, 0 = off).

= Credits =

Originally developed by Norbert Räbiger ([profiles.wordpress.org/regibaer](https://profiles.wordpress.org/regibaer)).

== Screenshots ==

1. Settings of the plugin
2. Output of the shortcode `[et_veranstalter]`
3. Output of the shortcode `[et_teaser]`
4. Widget settings
5. Output of the widget

== Changelog ==

= 3.8.0 =
* Fixed: the detail view of `[et_veranstalter]` is usable again and readable on phones. After a click on an event, a filter or a page number the page opens at the calendar, not at its top.
* Added: `[et_minical]` shows past events, up to 12 months back; `past="no"` switches them off. Every day of an event over several days is marked. The events of a day appear in a list that works with mouse, touch and keyboard. Months with more than 20 events are complete.
* Changed: `[et_minical]` opens events in the same popup as the lists. The Colorbox library is gone; your own CSS for `#colorbox` or `.ui-tooltip` no longer has an effect. The stylesheet of the mini calendar no longer changes other tables of the page.
* Added: "Copy link" in the event popup.
* Changed: in the JSON mode the lists show organiser and city only if they differ between the events, and no contact person. The attributes `show_organiser`, `show_city` and `show_person` and new widget fields change that.
* Changed: the lists of the JSON mode need less space. `compact="1"` and a widget field make them smaller still.
* Changed: in the JSON mode the whole tile of `[et_panels]` can be clicked, and all images are square. The subtitle is no longer inside an `h5`: use `.et_subtitle` instead of `h5 .et_subtitle` in your own CSS.
* Added: in the JSON mode `[et_veranstalter]` shows the number of events. The page numbers are only below the list, with "Previous" and "Next".
* Changed: buttons, links and month headings of the JSON mode follow the colours of the theme. The CSS variables `--et-accent` and `--et-accent-text` set your own accent colour (highlights, current page, focus).
* Added: a field for the organiser in the filter form of the JSON mode. `filters` now also sets the order of the fields; fields without a choice are left out.

= 3.7.2 =
* Fixed: on smartphones the event popup could be cut off at the top, and its close button moved to a second row. The "Open in a new window" link of the popup is also easier to tap.
* Fixed: on German sites parts of the interface were English when the language pack of WordPress.org was older than the plugin. Missing texts now come from the translations of the plugin.
* Fixed: the contact person was shown with the surname twice. Lists are corrected as soon as the cached data expires.
* Fixed: lists in the JSON mode showed blank lines between subtitle and description and for empty fields. The contact person now has its own line. If your own CSS uses `span.et_...` selectors, change them: subtitle, description, person and organiser are now `div` elements.
* Fixed: a stray comma before the town in the event popup when the place has no street.
* Fixed: the suggested privacy text now says that the event popups, like the mini calendar, send no address of the viewed page.
* Fixed: after "Clear cache" the notice no longer shows again when the settings page is reloaded or saved.
* Added: icons for the calendar, e-mail and "Open in a new window" links of the event popup.

= 3.7.1 =
* Fixed: in the JSON mode a click on an event of `[et_teaser]`, `[et_panels]` or the widget opened a new window. It now opens the detail view in a popup on the page; right click, middle click and visitors without JavaScript still get the page of the calendar in a new window. The suggested privacy text names these popups.
* Fixed: in the JSON mode events over several days showed a long date ("Dienstag, 1.12. - …") instead of the short form of the other events.
* Fixed: in the JSON mode events without an end time showed an end time one hour after the start.
* Changed: the settings page shows the "Cache" section after the basic settings.

= 3.7.0 =
* Added: the JSON mode. The plugin builds the lists of `[et_veranstalter]`, `[et_teaser]`, `[et_panels]` and the widget itself from the JSON data of the calendar, with a new mobile-first stylesheet. A new install starts in it; after an update your site stays in the compatibility mode until you switch under "Settings" > "Evangelische Termine" (or with the shortcode attribute `mode` and the widget field "Output mode"). The detail view and `[et_minical]` stay as they are.
* Added: a filter form and numbered paging for `[et_veranstalter]` in the JSON mode (attribute `filters`). The filters of a visitor are passed in the address as `et_` parameters; visitors cannot change the scope of the shortcode, and pages with a filter are not indexed.
* Added: the "Load more events" button of `[et_panels]` in the JSON mode loads the next tiles from your own site; without JavaScript it is a link to the next page.
* Added: in the JSON mode your server downloads the images of the lists once and stores them in `wp-content/uploads/evangtermine/`; visitors no longer load them from the calendar host.
* Added: a cache for the JSON data with a setting for its lifetime, a "Clear cache" button and diagnostics on the settings page.
* Added: German translations of the plugin (informal and formal address).
* Changed: the code of the event pages planned for version 4.0.0 is part of the plugin but switched off. This version creates no page, no address and no setting for it.

See changelog.txt for older entries.

== Upgrade Notice ==

= 3.8.0 =
JSON mode: lists no longer show the contact person, and organiser and city only if they differ. In your own CSS for [et_panels] use .et_subtitle instead of h5 .et_subtitle. The mini calendar shows past events (past="no" hides them); CSS for #colorbox and .ui-tooltip has no effect any more.

= 3.7.2 =
JSON mode lists: subtitle, description, contact person and organiser are now div elements. If your own CSS selects them with span.et_..., change these selectors.

= 3.7.0 =
New JSON mode with a new stylesheet. After updating, your site stays in the compatibility mode and looks as before; switch under "Settings" > "Evangelische Termine" when you are ready, and check your own CSS for the `.et_` classes first.

= 3.6.0 =
Mini calendar: stricter requests. After updating, clear the page cache (plugin, hoster, CDN), or cached pages show an empty mini calendar.

= 3.5.0 =
The mini calendar no longer contacts the calendar from the visitor's browser; your server fetches the data. Please check it after updating.
