=== Evangelische Termine ===

Contributors: habakuk
Tags: events, calendar, church, evangelische termine, elkb
Requires at least: 5.8
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 4.2.0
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
* **Popup:** on wide screens an event opens in a popup above the list, on phones its page opens. The setting "Click on an event" changes that.
* **For visitors:** further dates of the same event, a button to the web form, buttons to share, print and add the event to a calendar, and a short permanent address for flyers and QR codes.
* **Event series:** an event with several dates also has a page with all its dates (setting "Event series", on by default).
* **Without an event:** the page "Veranstaltung" shows the next events, your own content between `[et_detail]` and `[/et_detail]`, or redirects to your list.
* **SEO plugins:** Yoast SEO and Rank Math are supported. With any other SEO plugin the event pages work but are `noindex`.
* **Requirements:** the JSON mode and pretty permalinks.

= Output mode =

In the JSON mode the plugin builds the lists, tiles and event pages itself from the data of the calendar. The compatibility mode shows the HTML of the calendar server, as in the versions up to 3.6; it has no event pages and will be removed in version 5.0. An update from 3.x switches to the JSON mode unless you chose the compatibility mode before; a notice leads back. The shortcode attribute `mode` and the widget field "Output mode" override the setting for one place.

== External service ==

This plugin fetches the events live from an external service: Evangelische Termine ([www.evangelische-termine.de](https://www.evangelische-termine.de)). The host can be changed in the settings.

* **When:** when a page shows events and the data stored by the plugin has expired. In the JSON mode lists are kept for 15 minutes and single events for 60 minutes (see "Cache" in the settings), in the compatibility mode `[et_teaser]` and the widget for 5 minutes. The data of `[et_minical]` and the popups of events without their own page are always kept for 5 minutes. A background job fetches the upcoming events, and the dates of the last 12 months for the event series, for the sitemap about every six hours. `[et_minical]`, the event popups and "Load more events" call public REST routes of your own site (`/wp-json/evangtermine/v1/`); your server then asks the calendar.
* **What is sent:** the query parameters (organiser ID, region ID, filters, search term, page number, event ID) and the plugin version in the User-Agent. In the compatibility mode, and in the detail view (`?etID=`) of an event without its own page, also the URL of the requesting page as Referer. Your server makes the request, so it contains no visitor IP addresses.
* **Returned content:** in the JSON mode the data is escaped, and HTML in it is filtered. In the compatibility mode, and in the popup and the detail view (`?etID=`) of an event without its own page, the HTML of the service is shown as it is. Only use a host that you trust. Scripts and libraries are loaded from WordPress and from this plugin.
* **Images:** in the JSON mode your server downloads the images once and stores them in `wp-content/uploads/evangtermine/`, so visitors load them from your site. In the compatibility mode, and in the popup and the detail view of an event without its own page, the visitor's browser loads the images directly from a server of the calendar host, which receives the IP address and the user agent of the visitor.
* **Map of the place:** the page and the popup of an event have a button "Show map" (setting "Map of the place", on by default). Only after a click the visitor's browser loads the map from OpenStreetMap (`tile.openstreetmap.org`, run by the OpenStreetMap Foundation), which then receives the IP address and the user agent of the visitor and the address of your site (without the page); the requested map section shows the area of the place. The plugin does not store the click. [Tile usage policy](https://operations.osmfoundation.org/policies/tiles/), [terms of use](https://osmfoundation.org/wiki/Terms_of_Use), [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy)
* **Links:** an event page can link to the place on OpenStreetMap and Google Maps (setting "Map of the place") and to the web form of the event on the calendar. Nothing is loaded from there before a visitor clicks the link.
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

= How do the event pages help my site in search engines? =

Without them an event links to the calendar, or to a detail view that search engines take for your list page. With them each event is a page of your own site:

* **More ways in:** a search for a concert in your town can lead straight to the page of that concert, with your menu and your other offers around it.
* **Own title and description** for every event; the description starts with date, place and organiser.
* **Structured data** (schema.org Event) with date, place, organiser and image, so search engines can recognise the event.
* **Sitemap:** upcoming events are listed automatically, in the sitemap of WordPress or of Yoast SEO, Rank Math, XML Sitemap Generator for Google or XML Sitemap & Google News.
* **Lasting links:** links from newspapers, newsletters and social media lead to your site, also after the title or the date has changed.
* **Preview:** messengers and social networks get the title, text and image of the event.

There is no guarantee: the same events are also in the calendar and often on regional portals, and search engines decide which version they show. Own text on the page "Veranstaltung" helps. [More about search engines (German)](https://habakuk007.github.io/evangtermine/de/suchmaschinen/)

= Why does an event link to the calendar and not to a page on my site? =

It is not one of the "Events with their own page" in the settings. The settings page names the pages and widgets with such events.

= Can I go back to the output of version 3? =

Yes. Choose "Compatibility mode" under "Settings" > "Evangelische Termine" > "Output mode". The event pages are then switched off.

= Does the map of the place send data of my visitors to OpenStreetMap? =

Only after a click. The page and the popup of an event first show a button and a note that says so. Mention the map in your privacy policy; the plugin suggests a text under "Settings" > "Privacy". To switch the map off, use the setting "Map of the place". The filter `evangtermine_map_tiles` sets another tile server.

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

**region**: region number with three to six digits (three in Bavaria, five in Westphalia), or several separated by commas. `[et_veranstalter]` then shows a field to choose the organiser; set `vid` to `all` or to a preselected organiser.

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

The map uses [Leaflet](https://leafletjs.com/) 1.9.4 (BSD 2-Clause License), [source code](https://github.com/Leaflet/Leaflet/tree/v1.9.4). Map data: © [OpenStreetMap contributors](https://www.openstreetmap.org/copyright).

== Screenshots ==

1. The page of an event on your site
2. Event list with filters: `[et_veranstalter]`
3. Events as tiles with images: `[et_panels]`
4. Small calendar, a click opens the event in a popup: `[et_minical]`
5. Short list of the next events: `[et_teaser]`
6. The page of an event on a phone
7. Settings of the plugin
8. Widget: settings and output

== Changelog ==

= 4.2.0 =
* Added: every event series has a page with all its dates, for example `/veranstaltung/reihe/stammtisch-3123-2567671/`. The page and the popup of an event link to it, and it is in the sitemap. The setting "Event series" switches it off.
* Changed: a date that got another place, or was cancelled ("entfällt: …"), is among the further dates of its series again.
* Added: a map of the place on the page and in the popup of an event. It loads from OpenStreetMap only after a click on "Show map"; a note next to the button says that OpenStreetMap then receives the IP address. The setting "Map of the place" switches it off.
* Changed: the suggested privacy text describes the map. Please update your privacy policy.
* Added: the event pages are in the sitemap of the plugins XML Sitemap Generator for Google and XML Sitemap & Google News too.
* Fixed: with XML Sitemap & Google News and its own sitemap, `robots.txt` also named the sitemap of WordPress, which that plugin replaces.

= 4.1.0 =
* Added: a link to Google Maps at the place of an event, next to the link to OpenStreetMap. Nothing is loaded from Google before a click. The setting "Map of the place" switches it off.
* Added: an RSS feed and a calendar to subscribe to (iCal) with all public events of the next 12 months. The addresses are in the settings; links below the lists can be switched on there.
* Added: the settings page shows the name of the organizer and the deanery next to the number, so that a typing mistake is noticed.
* Fixed: the deanery IDs of the calendar of Westphalia, which have five digits, are accepted. Events of these deaneries get their own page too. If the organizer ID is set as well, both apply.
* Fixed: calendar files (iCal) no longer contain an invented end for events without an end time, and daily events that last until after midnight have the right end. Each event has a new, worldwide unique ID in these files: a file that you imported before appears a second time if you import it again.
* Fixed: the structured data of the event pages no longer contain an invented end for events without an end time. During the last night of a daily event its page no longer says that the event has already taken place.

= 4.0.0 =
* Added: every event has its own page on your site, with structured data, meta tags and sitemap entries for search engines. The plugin creates one page, "Veranstaltung", that you can edit; the pages of the events are generated. Links with `etID` to these events lead to the new pages. Requires the JSON mode and pretty permalinks.
* Added: the setting "Events with their own page" for sites with several organisers or deaneries. Other events keep the link to the calendar; a button in the settings includes them.
* Added: events entered as internal have a page too. Search engines are asked not to list it (setting "Internal events").
* Added: the links to all events lead to the page with your list, found by the plugin or chosen in the setting "Page with all events".
* Added: after every update of the plugin, and after a change of its settings, the page cache of a detected caching plugin is emptied.
* Added: on wide screens events open in a popup above the list, on phones their page opens (setting "Click on an event"). The address bar shows the address of the event, and the event `evangtermine:pageview` lets your statistics count it.
* Added: support for Yoast SEO and Rank Math. With another SEO plugin the event pages are `noindex`, and a notice says so.
* Changed: an update from 3.x switches most sites to the JSON mode. Your site keeps the compatibility mode if you switched back to it or dismissed the notice about the new mode. A notice names the result and has a link back. The compatibility mode will be removed in version 5.0.
* Changed: `[et_minical]` links to the event pages. It fetches up to 1000 events per month (with `itemsperpage` up to 3000), and a failed request is not repeated for 45 seconds.
* Added: the page of an event taken over from another organizer names both organizers.
* Added: event pages also have their structured data if another plugin replaces those of Yoast SEO or Rank Math, for example Schema & Structured Data for WP.
* Added: `[et_minical]` shows a loading ring while the events of a month are fetched.
* Added: a button to the web form of an event, for example the registration, on its page and in the popup.
* Added: tiles of `[et_panels]` without an event image show the image of the place or a placeholder.
* Added: further dates of the same event on its page and in the popup.
* Added: a short permanent address for every event, for example `/veranstaltung/8160643/`. It stays the same when title or date change.
* Added: a share button for events on phones and tablets.
* Changed: screen readers announce the titles of `[et_panels]` as headings of level 2.
* Changed: tiles of `[et_panels]` show the date below the image; the credits are in the popup and on the event page.
* Added: the settings page shows the version of the plugin, and the build number if you installed the ZIP file from GitHub.
* Changed: the detail view of an event no longer shows its channels.
* Changed: the detail view of an event sorts the further fields of the calendar: price, bad weather and families under "Good to know", meeting point at the place, person in charge and parish office at the contact. Fields that are only for the work with the calendar are left out.
* Changed: on event pages the text flows around the image and uses the whole width below it.
* Added: own content for the event page without an event, between `[et_detail]` and `[/et_detail]`, or a redirect to the page with all events.
* Added: dates on a Sunday show its name in the church year, for example "7. Sonntag nach Trinitatis"; in the compatibility mode only in the mini calendar.
* Fixed: on some servers browsers kept the lists, redirects, the events of `[et_minical]` and the popup for up to 30 days.
* Fixed: with the plugin wp-typography, copied e-mail addresses of events contained special hyphens.
* Fixed: on pages of the AMP plugin the detail view of an event missed some of its styles.
* Fixed: a page cache no longer keeps the message "The event calendar is currently unavailable." after the calendar works again.
* Fixed: in the JSON mode the arrows of the page numbers had a box inside the button.
* Changed: in the JSON mode the subtitle and the short description of an event are easier to tell from the text.
* Changed: the settings page is sorted by what everybody needs, what is optional and what is only for experts, and says what is missing.
* Added: the setting "Statistics" reports events opened in the popup to Matomo. It is off by default.
* Added: the page and the popup of an event entered as internal say "Internal event".
* Added: in the JSON mode highlights are golden: the bar in lists, the edge of tiles, and the calendar leaf on the page of the event and in the popup.
* Fixed: the time of an event stays on one line, for example "18-20:30 Uhr".
* Changed: page views that need new data from the calendar (searches, filters, unknown events) are limited to 120 per minute for the whole site (filter `evangtermine_cold_miss_limit`).
* Changed: the suggested privacy text describes the event pages. Please update your privacy policy.
* Fixed: on servers without their own list of certificates, parallel requests to the calendar failed and were repeated one after the other.
* Changed: requires WordPress 5.8.
* Removed: the setting "Character encoding" in the JSON mode, which always uses UTF-8.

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

See changelog.txt for older entries.

== Upgrade Notice ==

= 4.2.0 =
New: the pages and popups of events offer a map of the place. It loads from OpenStreetMap only after a click. Please update your privacy policy; the plugin suggests a text. You can switch the map off under Settings > Evangelische Termine, "Map of the place".

= 4.1.0 =
New: the pages and popups of events have a link to Google Maps at the place. Nothing is loaded from Google before a visitor clicks it. You can switch it off under Settings > Evangelische Termine, "Map of the place".

= 4.0.0 =
Every event gets its own page on your site. Most sites switch to the JSON mode; a notice then has a link back. Check the pages with your events, above all if you use your own CSS, and update your privacy policy. Requires WordPress 5.8.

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
