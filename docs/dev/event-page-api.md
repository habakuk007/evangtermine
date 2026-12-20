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

Other filters: `evangtermine_event_pages_enabled`, `evangtermine_event_notice_html` (note of the placeholder), `evangtermine_event_fields` (sections of the detail template, #112).
