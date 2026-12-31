# Pilot of 4.0.0: checklist

The pilot ended in December 2026. The page stays as a template for later pilots. The ZIP of 4.0.0 is in the [GitHub release](https://github.com/habakuk007/evangtermine/releases/tag/4.0.0); CI runs on `develop` build the next version.

For the pilot before the release ([#273](https://github.com/habakuk007/evangtermine/issues/273)): 2 to 3 real sites whose owners agree. Do not write down names or addresses of the sites here or in the issue unless the owner agrees.

**Choose sites with different setups:** organiser ID in the settings / only in a shortcode or widget (at least one of these); classic theme / block theme; Yoast SEO or Rank Math; a page cache; a proxy or CDN.

## Before the update

- [ ] Backup of files and database. It is also the simplest way back.
- [ ] Note the output mode in the settings, and whether the notice about the JSON mode was dismissed.
- [ ] Note the versions of WordPress, PHP, theme, SEO plugin and cache plugin.
- [ ] Take screenshots of all pages and widgets with events, on a wide screen and on a phone.
- [ ] Note the starting values of Google Search Console: indexed pages, clicks and impressions of the last 28 days.
- [ ] Permalinks are not set to "Plain".

## Update

Download the artifact `evangtermine-release-zip` of the job "Release files" of the newest CI run on `develop`. Unpack it once: the file inside, `evangtermine-4.0.0.zip`, is the plugin. Keep a copy, because GitHub deletes the artifact after 14 days. Then "Plugins" > "Add New" > "Upload Plugin" > "Replace current with uploaded".

- [ ] Note the commit of the CI run. Every candidate has the version 4.0.0, so only the commit tells them apart.

- [ ] No error, the plugin stays active.
- [ ] The result fits the site (do not dismiss the notice yet, the way back below needs it):

| Before the update | After the update |
|---|---|
| compatibility mode as the default, notice not dismissed | JSON mode, notice "New in version 4.0" with a link back |
| switched back to the compatibility mode, or notice dismissed | compatibility mode, notice says so, no page "Veranstaltung". The parts "Pages" and "Search engines" do not apply |
| JSON mode | JSON mode, notice about the new page "Veranstaltung", no link back |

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
- [ ] An event of another organiser under the own address (`/veranstaltung/2026-01-01-x-<ID>/`) gives "not found". Use a public event that is not locked. The path is the one of the page "Veranstaltung" and can differ.
- [ ] After a title or date change in the calendar and "Clear cache", the old address leads to the new one.
- [ ] A deleted or locked event shows the note after "Clear cache" (status 410).

## Search engines and statistics

- [ ] [Rich Results Test](https://search.google.com/test/rich-results) of one event page, and of one event without a place: no errors. A warning about `offers` or `performer` is expected.
- [ ] The page source has one title, one description and one canonical address, and the canonical address is the event page.
- [ ] The sitemap has the event pages one hour after the update (`/wp-sitemap.xml`, or the one of the SEO plugin).
- [ ] The statistics (Matomo, Google) count event pages; with the popup only if the setting "Statistics" (Matomo) is on or the event `evangtermine:pageview` is connected.

## After some days

- [ ] Settings > "Cache": no lasting errors, plausible hit rate.
- [ ] Server log: no 429 or 503 answers below the path of the event pages in normal operation.
- [ ] No PHP messages of the plugin in the log.

## Way back

- [ ] On one site: "Back to the compatibility mode" in the notice (or the setting "Output mode"), compare with the screenshots, then switch to the JSON mode again.

To return to 3.8.0 completely, restore the backup. If that is not possible, in this order:

1. Set the output mode that was noted before the update.
2. Install the ZIP of [3.8.0](https://github.com/habakuk007/evangtermine/releases/tag/3.8.0) the same way.
3. Delete the page "Veranstaltung", if it has no text of its own.
4. Delete the options `evangtermine_upgrade`, `evangtermine_pages_version` and `evangtermine_page_id`, for example with `wp option delete`. Without this a later update to 4.0.0 creates no page.

## Result

Write every problem into #273, with the commit of the candidate.

**After the release, install the final 4.0.0 by hand on every pilot site.** WordPress offers no update there, because the candidate has the same version number.

After the release, create the ticket for the measurement after 8 weeks (share of indexed event pages, impressions and clicks, "Duplicate, Google chose different canonical than user").
