# Event pages: routing and integration API

Since 4.0.0 every event of the scope has its own page below the **base page** (issue #110, spec section 5 and 7). This page describes how the request is handled and the small API for other code (JSON-LD, SEO plugins, the popup).

## Switch

The event pages are inactive until the plugin is 4.0.0 or later **and** the JSON mode is active (`Evangtermine_Eventpage::is_enabled()`). Before that nothing is registered: no rewrite rule, no base page, no `?etID=` redirect (D29). A site or a test can switch them on early with the filter:

```php
add_filter( 'evangtermine_event_pages_enabled', '__return_true' );
```

Pretty permalinks are required (the admin notice says so).

## URLs and redirects

`/<base-page-path>/YYYY-MM-DD-<title-slug>-<ID>/`, iCal at `.../ical/`. The title slug is the title with German umlauts spelled out (`ä` becomes `ae`, `ß` becomes `ss`), at most 60 characters, cut at a hyphen; characters without an ASCII form are dropped (no title part if nothing is left).

The `ID` is authoritative. A different date, title, case, a missing trailing slash or an old base path gives a **301** to the current URL (the query string is kept, the internal variables are removed). A redirect is only sent for an event that is in scope; unknown, foreign and locked events never redirect.

| Case | Status |
|---|---|
| In scope, status `ok` (also past events) | 200 |
| Locked (`standby`), deleted at the source | 410, base page with a note and a link to the calendar |
| Out of scope, unknown or invalid ID, invalid URL | 404 (theme's 404 page, `is_404()` is true) |
| Cold-miss limit reached | 429 + `Retry-After` |
| Remote host down, no copy | 503 + `Retry-After` (a stale copy gives 200) |

While the base page is in the trash no rule is registered (the old addresses answer 404 until it is restored). The base page without an event shows its own content and, through the placeholder, a note; it is `noindex`.

## Pages of event series

`/<base-page-path>/reihe/<title-slug>-<organizer ID>-<_event_ID>/` (`Evangtermine_Seriespage`, decision D75) shows the content of a series once and all its dates. The calendar cannot be asked for an `_event_ID`, so the plugin reads the dates of the organizer in the address (`Evangtermine_Series`): one list from today on and one of the last 12 months for each alternative of the scope, in pages of 300 dates, cached like the lists. The organizer ID is request data. It must be a plain number. It fills `vid` in an alternative that has none, or picks this organizer from the `vid` list of the alternative, so it never widens the scope.

- **A series** is an `_event_ID` with at least two dates. Dates of the same organizer with the same title join it (without case and without "entfällt:" or "abgesagt:" in front): the calendar gives a date with another place, or a cancelled one, another `_event_ID`. The `_event_ID` with the most dates names the series, the smaller number if two have as many.
- **Internal dates** make series of their own, unless search engines may index internal events.
- **Status:** 301 for another title, `_event_ID`, organizer, case or old base path, and to the page of the event if only one date is left; 404 without a date in the scope or while the setting `evangtermine_series` is off; 429 and 503 as for an event. A list that cannot be read completely (also one with more than about 10,000 dates) is a 503, never a page with a part of the dates.
- **Requests** with one alternative: a cold page of a series needs three (coming dates, past dates, the event with the content). The page of an event reads the same two lists for its further dates and the link. While the lists are cached there is none.

```php
// Context of a 200 request for the page of a series, or null. Keys: status, series, event, url.
$context = Evangtermine_Seriespage::get_current();

// 0 if this is no request for a series, else 200, 404, 429 or 503.
$status = Evangtermine_Seriespage::get_status();

// Fires once for a 200 request, before the theme template is loaded.
add_action(
    'evangtermine_series_page',
    function ( $series, $context ) {
        // $series: owner, event_id, title, internal, event_ids, coming, past.
        // $context['event']: normalised event with the shared content.
    },
    10,
    2
);
```

`Evangtermine_Eventpage::get_current()` and `get_status()` stay `null` and `0` on these pages.

## Theme template and tracking

The request is a normal request for the base page (`pagename` plus the query variable `et_event`), rendered by the theme's page template. The plugin never prints a page itself and only calls `exit` for a redirect or the iCal file, so `wp_head()` and `wp_footer()` run and tracking and SEO plugins work (issue #198). A 200 event page is not a 404 (`is_404()` is false), `is_page()` is true. Heading, `<title>` and the canonical URL are the event's.

## Rewrite rules

Registered on `init` below the stored path of the base page (option `evangtermine_base_path`, so no database query), plus the last five previous paths (`evangtermine_old_paths`, redirect only). They are flushed **only** on activation, on an upgrade and after the path changed (flag `evangtermine_flush_rules`, handled once on the next `init`), never on every request.

## Integration API

Available from `template_redirect` on:

```php
// Context of a 200 event page request, or null. Keys: status, event, url, ical_url.
$context = Evangtermine_Eventpage::get_current();

// 0 if this is no event page request, else 200, 404, 410, 429 or 503.
$status = Evangtermine_Eventpage::get_status();

// Public URL of any normalised event (empty without a base page).
$url = Evangtermine_Eventpage::url_for( $event );

// Fires once for a 200 event page, before the theme template is loaded.
add_action(
    'evangtermine_event_page',
    function ( $event, $context ) {
        // $event: normalised event, see Evangtermine_Eventmodel::normalise().
    },
    10,
    2
);
```

`$context['event']` has the keys of `Evangtermine_Eventmodel::normalise()` (`id`, `title`, `start_rfc`, `start_date`, `place`, `organiser`, `image`, …). Hook `wp_head` and read `get_current()` for structured data; every filter must return its input unchanged when `get_current()` is `null`.

## Popup and REST route

`GET /wp-json/evangtermine/v1/event/<ID>?date=YYYY-MM-DD` answers with `{ "id", "title", "url", "html" }`. It is public and read only, and it takes the same decision as the event page (scope, negative cache, limits). `date` only helps to find the event faster; another value is ignored. Errors have the status of the event page (404, 410, 429, 503), a `message` and `Cache-Control: no-store`.

`assets/scripts/et_popup.js` dispatches `evangtermine:pageview` on `document` whenever the address changes: `detail: { url, title, id, type }`. `type` is `open` for the event and `close` for the list that is visible again, so a listener that counts both reports the list twice. `title` has no site name. With the setting `evangtermine_matomo` the script also pushes the view to an existing `window._paq` (D65); it has no bridge to other services.

## Map of the place

The section `place` has a placeholder for a map (`Evangtermine_Map`). `assets/scripts/et_map.js` loads the bundled Leaflet and the tiles after a click; before the click nothing is requested. The script is enqueued on event pages and on pages whose links open the popup, because the popup only gets the HTML of the event.

The filter `evangtermine_map_tiles` sets another tile server. `provider` is the name in the text of the placeholder and in the suggested privacy text; without it both name the host. `max_zoom` is the highest zoom level of the server (default 19; the map starts at 16 or at this level if it is lower). An address that is not `https` or has no `{z}`, `{x}` and `{y}` switches the map off.

```php
add_filter(
    'evangtermine_map_tiles',
    function ( $tiles ) {
        $tiles['url']         = 'https://tiles.example.org/{z}/{x}/{y}.png';
        $tiles['provider']    = 'Example Maps';
        $tiles['attribution'] = '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>, <a href="https://example.org/">Example Maps</a>';
        return $tiles;
    }
);
```

The default follows the [tile usage policy](https://operations.osmfoundation.org/policies/tiles/) of OpenStreetMap: this address, visible attribution, no prefetching. OpenStreetMap needs a `Referer`; the tile images set `referrerpolicy="strict-origin-when-cross-origin"`, which wins over a stricter policy of the site and sends only its origin.

## Limits

Requests that need uncached data from the calendar are counted per site and minute: 120 for data a visitor asked for (`evangtermine_cold_miss_limit`), 600 for events that a list or the sitemap already contained (`evangtermine_known_event_limit`). Above the limit the page answers 429 with `Retry-After`; cached data is always served.

## SEO

Without an SEO plugin the event page prints its own tags. With Yoast SEO or Rank Math the values go through their filters. With another SEO plugin the pages are `noindex` (robots tag and `X-Robots-Tag`) and there is no event sitemap. The sitemap set is built by WP-Cron every six hours and stored in the option `evangtermine_sitemap_set`. The page of a series has the same tags with the title "…: all dates", but no `Event` in the structured data.

## Sitemaps

`Evangtermine_Sitemap::$sets` is the one place that lists the sets of addresses: key => function that returns `array( 'loc' => URL, 'time' => Unix time of the last change, 0 if unknown )` entries. Every set gets its own files with every provider, split at 2,000 addresses (less if the site or its sitemap plugin has a lower limit). To add a set, add one entry there; its data must be stored, because a sitemap request never waits for the calendar. `set_urls()` checks `is_available()` for all sets: without event pages, or with an unsupported SEO plugin, every set is empty.

| Sitemap | Class | Files of the set `events` |
|---------|-------|---------------------------|
| WordPress core, also with XML Sitemap & Google News in its default mode | `Evangtermine_Sitemapcore` | `wp-sitemap-evangtermine-events-1.xml` |
| Yoast SEO, Rank Math | `Evangtermine_Sitemapyoast`, `Evangtermine_Sitemapseo` | `evangtermine-events-sitemap.xml`, `…-sitemap2.xml` |
| XML Sitemap Generator for Google | `Evangtermine_Sitemapgenerator` (`sm_build_index`, `sm_build_content`) | `evangtermine-events-sitemap.xml`, `…-sitemap2.xml` |
| XML Sitemap & Google News with its own server | `Evangtermine_Sitemapfeed` (`xmlsf_sitemap_index_after`, `xmlsf_custom_urls`) | `sitemap-custom-evangtermine-events.xml`, `…-events-2.xml` |

The set `series` has the pages of the series with an upcoming date, in files with `series` instead of `events` in the name. The same job stores it in the option `evangtermine_sitemap_series`; the coming dates are those of the events, so it only requests the past ones in addition. If that fails, the old set stays and the job runs again after 15 minutes. Events and series together have at most 10,000 addresses.

With its own server XML Sitemap & Google News replaces the sitemap of core; the provider for core is not registered then, because that would start the sitemap of core again. The two sitemap plugins store no finished sitemaps, so `clear_plugin_caches()` only covers Yoast SEO and Rank Math.

## Filters and actions

| Name | Type | Meaning |
|------|------|---------|
| `evangtermine_event_fields` | filter | Sections of the detail template: name => escaped HTML; also `$event`, `$args` |
| `evangtermine_map_tiles` | filter | Tile server of the map: `url`, `provider`, `attribution`, `max_zoom` ([Map of the place](#map-of-the-place)) |
| `evangtermine_event_head` | filter | `title`, `description`, `meta`, `jsonld`; also `$event`, `$context` |
| `evangtermine_series_head` | filter | The same for the page of a series, and `crumb` (last entry of the breadcrumb); also `$series`, `$context` |
| `evangtermine_event_notice_html` | filter | Shown instead of an event: the next events or the content between `[et_detail]` and `[/et_detail]` (status 0), or a note |
| `evangtermine_event_pages_enabled` | filter | Switches the event pages on or off |
| `evangtermine_seo_plugins` | filter | Detected SEO plugins; a key other than `yoast` and `rankmath` counts as not supported |
| `evangtermine_page_cache_purgers` | filter | Page-cache plugins that "Clear cache" also empties |
| `evangtermine_kses_allowed_html`, `evangtermine_kses_allowed_protocols` | filter | Allowlist for HTML in the calendar data |
| `evangtermine_event_page` | action | A 200 event page, before the template is loaded |
| `evangtermine_series_page` | action | A 200 page of a series, before the template is loaded ([Pages of event series](#pages-of-event-series)) |
| `evangtermine_cache_cleared` | action | "Clear cache" has finished |

The sections of `evangtermine_event_fields` in their order: `header`, `when`, `where`, `internal`, `past`, `form`, `image`, `description`, `programme`, `link`, `facts`, `details`, `dates`, `series`, `place`, `contact`, `organiser`, `meta`, `actions`, `back`. Neighbours get a common container: the first six `et_event_summary`, `description` to `series` `et_event_body`, `place` and `contact` `et_event_columns`, `organiser` and `meta` `et_event_about`, `actions` and `back` `et_event_footer`. With an image, `et_event_intro` holds the summary, the image and the body. A section that you insert between them splits the container. The page of a series uses the same sections: `series` has the list of dates there (on the page of an event the link to it), and the arguments have the key `series`.

```php
// The contact person is not shown.
add_filter(
    'evangtermine_event_fields',
    function ( $sections ) {
        unset( $sections['contact'] );
        return $sections;
    }
);
```
