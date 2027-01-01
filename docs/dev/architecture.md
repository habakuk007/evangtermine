# Architecture

The plugin has no runtime dependencies and no build step. It fetches HTML from the calendar host with the WordPress HTTP API and puts it into the page. Composer (PHPCS) and npm (end-to-end tests) are used for development only.

## Files

```text
evangtermine.php                    entry point: constants, shortcodes, widget, hooks
autoloader.php                      Evangtermine_Autoloader
uninstall.php                       removes options, widget settings and cache
application/
  configs/defaults.php              ET_DEFAULT_*, ET_OPTION_*, module names, template ids
  controllers/                      shortcodes (Evangtermine_Shortcode*) and the widget (EtWidget)
  models/class.evangtermine_query.php   builds the query, fetches and post-processes the HTML
  views/class.evangtermine_view.php     wraps the content in a <div>
  helper/                           custom CSS hook, debug output
  forms/                            settings page (wp-admin only), plugin row link, widget form
assets/                             bundled CSS, scripts and fonts (shipped)
languages/                          de_DE and de_DE_formal translations
tests/e2e/                          Playwright tests against WordPress Playground (not shipped)
docs/                               this documentation (not shipped)
```

Everything that is not needed at runtime is listed in `.distignore` and stays out of the WordPress.org package.

## Autoloader

`Evangtermine_Autoloader` maps the class `Foo_Bar` to `class.foo_bar.php` (lower case) in `application/controllers/`, `models/`, `views/`, `helper/` and `forms/`. One class per file. The constant `ET_BASE_PATH` is the plugin folder.

## Classes

| Class | Role |
|-------|------|
| `evangtermine` | Registers the shortcodes `et_veranstalter`, `et_teaser`, `et_panels`, `et_minical`, the widget, the options page (only in wp-admin), the custom CSS and the mini calendar assets |
| `Evangtermine_Query` | Merges settings, defaults and attributes; builds the query string; fetches and filters the remote HTML; host check; timeout and cache filters |
| `Evangtermine_ShortcodeVeranstalter` | List with filter form: reads the allowed request parameters |
| `Evangtermine_ShortcodeTeaser`, `Evangtermine_ShortcodePanels` | Teaser and panels: no request parameters |
| `Evangtermine_ShortcodeMinical` | Registers and enqueues scripts and styles; hands the parameters and the URLs of the two REST routes to the script |
| `Evangtermine_MinicalProxy` | REST routes `evangtermine/v1/minical/events` (JSON) and `…/detail` (HTML without the host's scripts and stylesheets, with the bundled `et_minical_detail.css`, sent with a CSP `sandbox` without scripts and `frame-ancestors 'self'`): allowlisted parameters, the month sent as `start`/`end`, answer reduced to the needed fields, fetch with `wp_remote_get()`, short transient cache |
| `Evangtermine_Sitemap`, `Evangtermine_Sitemap*` | Set of the upcoming events, built by WP-Cron, and one class per kind of sitemap: WordPress core, Yoast SEO, Rank Math, XML Sitemap Generator for Google, XML Sitemap & Google News; see [event page API](event-page-api.md#sitemaps) |
| `Evangtermine_Series`, `Evangtermine_Seriespage`, `Evangtermine_Seriesview` | Event series: which dates belong together, the page of a series (address, status, title) and its template; see [event page API](event-page-api.md#pages-of-event-series) |
| `EtWidget` | `WP_Widget`; the class name is stored by WordPress in the database and must not change |
| `Evangtermine_View` | Wraps the output in a `<div>` with the class `et_veranstalter`, `et_teaser`, `et_panel` or `et_sidebar` |
| `Evangtermine_IncludeCSS` | Enqueues the custom CSS file from the settings |
| `Evangtermine_Map` | Map of the place on the event page and in the popup: setting, placeholder, tile server (filter `evangtermine_map_tiles`) and script `et_map.js`, which loads Leaflet and the tiles after a click |
| `Evangtermine_Debugging` | Console output, only if `ET_DEBUG` is true |
| `Evangtermine_PluginOptionsPage` | Settings link in the plugin row |

## Data flow

```text
shortcode attributes / widget instance
        |
        v
Evangtermine_Query::__construct   settings (get_option) + defaults
Evangtermine_Query::setEtParameters   attributes override
        |
(et_veranstalter only)  request values: vid, region, aid, date, eventtype, highlight, people,
        |               itemsPerPage, pageID, et_q / q  (reset=1 skips them)
        v
Evangtermine_Query::getQuerystring    names cleaned, values urlencode()d
        |
        v
Evangtermine_Query::retrieveStream
   - no vid                          -> error message
   - etID > 0 and detail allowed     -> module detail-php
   - host check (isSafeHost)         -> "calendar unavailable" on failure
   - cache (teaser module only)      -> transient et_stream_<md5>
   - wp_remote_get({protocol}{host}/{module}?{query})
   - filterStream()                  -> string replacements
   - localizeLibraries()             -> jQuery and the datepicker from WordPress
        |
        v
Evangtermine_View::buildView          wraps in <div class="...">
```

Modules (`application/configs/defaults.php`): `veranstaltungen-php` (list), `teaser`, `detail-php`, `panels`. The widget and `[et_teaser]` use the `teaser` module with the template ids 2 and 1 (`ET_TEMPLATE_TEASER_WIDGET`, `ET_TEMPLATE_TEASER_SHORTCODE`).

`[et_minical]` is the exception: the shortcode itself does not fetch anything. It outputs `<div id="et_minicalendar">` and a script with the parameters (`etMinicalData`); `assets/scripts/et_minical.js` loads the data from the same-origin REST routes of `Evangtermine_MinicalProxy`, which fetch it from the calendar host on the server.

### Parameter handling

- `Evangtermine_Query::setEtParameters()` takes every attribute and passes it on. Only `itemsperpage` is mapped to `itemsPerPage`, and the attribute `css` is accepted only with the value `nocss`.
- `getQuerystring()` skips `title`, cleans the parameter names (`cleanParameterName()`), URL-encodes every value and appends `additionalParameters` after removing every character that is not URL safe.
- Request parameters other than the ones above are not passed to the host.

### Filter state

The state of the filter and the pagination of `[et_veranstalter]` lives only in the URL. There is no PHP session. `filterStream()` rewrites the links in the remote HTML to the permalink of the current page plus the current query string. `reset=1` returns to the defaults of the shortcode.

### Output post-processing (`filterStream()`)

Replaces bundled libraries (Bootstrap, Font Awesome, jQuery UI CSS) with the copies in `assets/`, removes the host stylesheet if a custom CSS is set, rewrites `/Upload/` paths and the `_HOST_` placeholder links, turns `<h1>` into `<h2>` and removes obsolete attributes. The HTML itself is returned unfiltered by design (see [security-model.md](security-model.md)).

## Settings

`application/forms/options.php` registers the options in the group `et_group` (the layout of the page is in `settings-page.php`), each with a sanitize callback: `vid`, `region`, `until`, `css`, `encoding` (compatibility mode only), `etprotocol`, `ethost`, `evangtermine_mode` and, while event pages are possible, `evangtermine_page_id`, `evangtermine_calendar_page`, `evangtermine_base_view`, `evangtermine_popup`, `evangtermine_internal_robots`, `evangtermine_matomo`, `evangtermine_google_maps`, `evangtermine_map`, `evangtermine_series`, `evangtermine_feed_links` and `evangtermine_scope`. `application/forms/cache-settings.php` adds `evangtermine_ttl_list` and `evangtermine_ttl_event`. The first seven names have no prefix for historical reasons and must not be renamed. Values are per site in a multisite. The names next to the organizer and deanery IDs come from `Evangtermine_Names`: the page prints the stored ones and never waits for the calendar, `et_settings.js` asks for the missing ones (`admin-ajax.php`, action `evangtermine_names`).

## Filters and constants

| Name | Type | Meaning |
|------|------|---------|
| `evangtermine_http_timeout` | filter | Timeout of the request in seconds, default 15, limited to 1 to 30 |
| `evangtermine_cache_ttl` | filter | Lifetime of the teaser, widget and mini calendar cache in seconds, default 300, `0` switches it off (a failed request of the mini calendar is still remembered for 45 seconds) |
| `ET_DEFAULT_HOST`, `ET_DEFAULT_PROTOCOL`, `ET_OPTION_UNTIL`, `ET_DEFAULT_CHARSET` | constants | Defaults. They can be defined before the plugin loads (for example in `wp-config.php`); users override the host and protocol in the settings. Do not change the defaults in the plugin |
| `evangtermine_cold_miss_limit` | filter | Data layer (4.0): page views per minute of the whole site that may fetch uncached data a visitor asked for (searches, filters, event pages), default 120 |
| `evangtermine_known_event_limit` | filter | Data layer (4.0): the same limit for events the plugin knows from a list or the sitemap, default 600 |
| `evangtermine_parallel_requests` | filter | Data layer: `false` sends all requests through `wp_remote_get()`; the parallel round is also skipped when external requests are blocked, a proxy is set or `pre_http_request`, `http_request_args` or `http_api_curl` have callbacks |
| `evangtermine_remote_error` | action | Data layer: a remote fetch failed (type, HTTP code, message), also when the stale copy is served |
| `ET_DEBUG` | constant | Console output in `Evangtermine_Debugging`, default `false` |

The filters and actions of the event pages are listed in [event-page-api.md](event-page-api.md#filters-and-actions).

With `WP_DEBUG` on, a failed fetch writes one line to the debug log (host and reason, no query string).

## Bundled libraries

The libraries the browser needs are shipped in `assets/` (no CDN). jQuery, the date picker and moment come from WordPress. The list used to be in `readme.txt`; it is kept here.

| Library | Version | License | Used by | Notes |
|---------|---------|---------|---------|-------|
| [Bootstrap](https://getbootstrap.com/) | 3.4.1 | MIT | `[et_panels]` | CSS only, no Bootstrap JS. Last 3.x release, fixes the known CVEs. The files are named `3.3.7`, the CSS header says 3.4.1. |
| [Font Awesome](https://fontawesome.com/v4/) | 4.7.0 | OFL 1.1 (fonts), MIT (CSS) | `[et_panels]` | CSS and woff/woff2 fonts, no JavaScript, no known CVE. |
| [jQuery UI](https://jqueryui.com/) | 1.12.1 | MIT | `[et_minical]`, date filter of `[et_veranstalter]` | Base theme (CSS) only. |
| [Leaflet](https://leafletjs.com/) | 1.9.4 | BSD 2-Clause | map of the place | Unchanged files of the npm package [leaflet 1.9.4](https://www.npmjs.com/package/leaflet/v/1.9.4); the SHA-256 values of `leaflet.js` and `leaflet.css` are those on [leafletjs.com](https://leafletjs.com/). Loaded after a click. For an update put the new version in its own folder `assets/leaflet-<version>/` and change `Evangtermine_Map::LIBRARY`. Version 2.0 is a beta. |

## Conventions that must not change

- Option names (`vid`, `region`, `until`, `css`, `encoding`, `etprotocol`, `ethost`)
- CSS class names starting with `et_`
- The class name `EtWidget`
- The shortcode names
- Text domain `evangtermine`, source strings in English, German in `languages/`

## Tests and tooling

- PHP syntax and compatibility (PHP 7.4 to 8.5) and the WordPress Coding Standard run in CI (`composer lint:compat`, `composer lint:php`).
- End-to-end tests run in WordPress Playground with a mocked calendar host: see [tests/e2e/README.md](https://github.com/habakuk007/evangtermine/blob/master/tests/e2e/README.md).

## RSS feed and calendar

`Evangtermine_Feeds` serves `<event page>/rss/` and `<event page>/ical/` (rewrite rules, also below the previous addresses of the event page). Both use one set of events: `Evangtermine_Datalayer::fetch_lists()` makes three requests for each alternative of the scope (the next 365 days, the last week, the three weeks before), and up to four more rounds for the past if a list is full (300 events, the oldest first), as long as less than 20 seconds have passed; the set keeps only the needed fields and is stored for an hour. The calendar is asked at most once in five minutes, also after a failure or if the cache cannot store the set; meanwhile the old set is served, or 503 without one. If no event has changed, the set keeps its time and `ETag` saves the transfer of an unchanged feed. The `UID` of the calendar and the `guid` of the feed are the same as in the file of a single event (`Evangtermine_Ical::uid()`, a UUID made from the calendar host and the event ID; rules of the calendar files: D74 in the [spec](https://github.com/habakuk007/evangtermine/blob/master/docs/specs/4.0-event-pages.md)). In the RSS feed `pubDate` is the last change of the event (reasons: D71 in the [spec](https://github.com/habakuk007/evangtermine/blob/master/docs/specs/4.0-event-pages.md)) and each event type is a `category`. The image of the event is an `enclosure` with the address from `Evangtermine_Imageproxy` (D73); images that are not stored yet follow with the next requests, so the `ETag` changes until all are there. The proxy tries a missing or rejected image again after a day, after other failures after ten minutes.
