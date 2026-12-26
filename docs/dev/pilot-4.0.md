# Pilot of 4.0.0: checklist

For the pilot before the release ([#273](https://github.com/habakuk007/evangtermine/issues/273)): 2 to 3 real sites whose owners agree. Do not write down names or addresses of the sites here or in the issue unless the owner agrees.

**Choose sites with different setups:** organiser ID in the settings / only in a shortcode or widget (at least one of these); classic theme / block theme; Yoast SEO or Rank Math; a page cache; a proxy or CDN.

## Before the update

- [ ] Backup of files and database.
- [ ] Note the versions of WordPress, PHP, theme, SEO plugin and cache plugin.
- [ ] Take screenshots of all pages and widgets with events, on a wide screen and on a phone.
- [ ] Note the starting values of Google Search Console: indexed pages, clicks and impressions of the last 28 days.
- [ ] Permalinks are not set to "Plain".

## Update

Download `evangtermine-4.0.0.zip` (artifact `evangtermine-release-zip` of the job "Release files"), then "Plugins" > "Add New" > "Upload Plugin" > "Replace current with uploaded".

- [ ] No error, the plugin stays active.
- [ ] The notice "New in version 4.0" is there and correct. A site that had chosen the compatibility mode keeps it.
- [ ] If the organiser was only in a shortcode or widget: the notice names the right values.
- [ ] The page "Veranstaltung" exists once.
- [ ] Settings: the places listed below "Events with their own page" are correct.

## Pages

- [ ] All pages with events and the widget look right, on a wide screen and on a phone (compare with the screenshots; own CSS).
- [ ] A click opens the popup on a wide screen, and the page of the event on a phone. The back button works.
- [ ] Open an event page directly: title, date, place, image, description, contact, calendar file (iCal).
- [ ] An old link with `?etID=` leads to the event page.
- [ ] Mini calendar: days, list, popup.
- [ ] Filter and page 2 of `[et_veranstalter]`.
- [ ] An event of another organiser under the own address (`/veranstaltung/2026-01-01-x-<ID>/`) gives "not found".
- [ ] After a title or date change in the calendar and "Clear cache", the old address leads to the new one.
- [ ] A deleted or locked event shows the note after "Clear cache" (status 410).

## Search engines and statistics

- [ ] [Rich Results Test](https://search.google.com/test/rich-results) of one event page, and of one event without a place: no errors. A warning about `offers` or `performer` is expected.
- [ ] The page source has one title, one description and one canonical address, and the canonical address is the event page.
- [ ] The sitemap has the event pages one hour after the update (`/wp-sitemap.xml`, or the one of the SEO plugin).
- [ ] The statistics (Matomo, Google) count event pages; with the popup only if the event `evangtermine:pageview` is connected.

## After some days

- [ ] Settings > "Cache": no lasting errors, plausible hit rate.
- [ ] Server log: no 429 or 503 answers below `/veranstaltung/` in normal operation.
- [ ] No PHP messages of the plugin in the log.

## Way back

- [ ] On one site: "Back to the compatibility mode" in the notice, compare with the screenshots, then switch to the JSON mode again.
- To return to 3.8.0 completely, install the ZIP of [3.8.0](https://github.com/habakuk007/evangtermine/releases/tag/3.8.0) the same way and delete the page "Veranstaltung".

## Result

Write every problem into #273. After the release, create the ticket for the measurement after 8 weeks (share of indexed event pages, impressions and clicks, "Duplicate, Google chose different canonical than user").
