# Evangelische Termine platform: background

Facts about the calendar platform behind the plugin, taken from the [handbook](https://handbuch.evangelische-termine.de) (read in November 2026; the handbook has no version date, so re-check before relying on a detail). The platform is run for the Evangelisch-Lutherische Kirche in Bayern; the same software runs on other church hosts (see [4.0-event-pages.md](https://github.com/habakuk007/evangtermine/blob/master/docs/specs/4.0-event-pages.md)). Measured behaviour of the JSON/XML interfaces (single event fetch, scope hole of `ID=`, caching headers) is in the [4.0 spec](https://github.com/habakuk007/evangtermine/blob/master/docs/specs/4.0-event-pages.md); where the handbook and a measurement differ, the measurement wins.

The user-facing value tables (categories, target groups, regions) are in German in [../de/parameter-werte.md](../de/parameter-werte.md).

## Concepts

- **Veranstalter** (organiser): one account per institution (parish, facility, office), no personal accounts. Has a numeric organiser ID (`vid`). Two parishes cannot share one account.
- **Roles**: Veranstalter (enters and exports own events), Gruppenadministrator (regional coordinator, usually Dekanat level; creates organisers, defines event types for them, checks regional highlights, saves export templates), Redakteur (read-only access to predefined exports; discouraged), Administrator.
- **Gruppenadministrator trick**: an organiser whose short description starts with a dot (for example `.Regionaler Admin`) is left out of the public output.
- **Event vs. date**: master data per event (title, place, person, descriptions) plus one or more dates. A single event has one date, a series (Reihe) has several dates with identical master data; only date, time and subtitle (`SUBTITLE`) vary per date. Detaching a date from a series makes it a single event with its own master data.
- **Date ID vs. event ID**: `ID` is the date, `_event_ID` the event or series.
- **Event types** (Veranstaltungstypen, input masks, `ipm`): forms with different fields; they also decide display and export. Nationwide (Bavaria) mask IDs: Standard 11, Solideo (church music) 36, Kirche und Tourismus 440, Erwachsenenbildung 808, Freizeiten 1186. Organisers and group administrators can define their own masks, but the handbook advises against many types.
- **Places and people**: a place is mandatory per event (purely digital events use "ohne Ort"). Required place fields: category, name, city. Category "Kirche/Kapelle des Veranstalters" is only for the organiser's own church and feeds offene-kirchen-bayern.de and the EKD church app. Other organisers' places can be used ("Fremde Orte") unless the owner blocks it. Regional places and people (group admin) are no longer recommended. Contact persons are only for frequent persons.
- **Highlights**: `_event_HIGHLIGHT` is `low`, `rhigh` (organiser highlight) or `high` (regional highlight). Dekanat pages show regional highlights first by default; organiser output shows everything.
- **Adopted events** (Veranstaltungen übernehmen): a reference to another organiser's single event, not a copy, not editable; disappears when the owner deletes it. Output and export can include or exclude them (`own`). The JSON names only the owner (`_user_*`), no field names the organiser who adopted the event.
- **Locked events** (`_event_STATUS` = `standby`, "gesperrt") do not appear on the internet.
- **Channels** (`cha`): fixed keywords to filter and bundle events. **Tags**: free keywords, not tied to permissions, across organisers. **Custom form fields** (`fieldNNN`) appear as XML tag `fieldNNN` with a label attribute and can be used as filter parameter.
- **Resources**: rooms, equipment, people; double-booking check, public booking request forms (`res`, `withblocked`, `grouped`). Not relevant for the plugin.
- **Media library**: per user; each image has alt text, credit and licence; four renditions (large up to 2000 px, scaled up to 600 px, square 500 x 500, thumbnail 80 x 80). Prefer free licences.
- **Web forms** (registrations, polls, reservations, PayPal) and **schedules** (automatic e-mail exports): out of scope for the plugin, except the button on the event page. The JSON names the form of an event in `_poll_ID` (UUID) and `_webform_LINKNAME` (label); its address is `/webformular/input/liste/<_poll_ID>` (checked 2026-12-26).

Limits and constraints to keep in mind: short description max. 200 characters, long description max. 2500 characters (CSV import page); place and contact person limit of 100 per organiser via SOAP.

## Interfaces for reading data

All on the calendar host (default `www.evangelische-termine.de`), public, no authentication.

| URL | Returns |
|-----|---------|
| `/veranstaltungen`, `/veranstaltungen-php`, `/detail-php`, `/teaser` | HTML (what the plugin fetches today) |
| `/json?<params>` | JSON list |
| `/xml?<params>` | compact XML |
| `/Veranstalter/xml.php?<params>` | detailed XML |
| `/ical-<ID>` and the iCal link from the link generator | iCal; subscribing programs decide the refresh rate, not the server |
| `/dekanate` (v1, optional `callback`), `/service/subregions.json\|xml` (v2) | list of Dekanate |
| `/userofdekanat?subregion=NNN` | organisers of a Dekanat (optional `callback`) |
| `/service/channels-<vid>.json\|xml` | channels of an organiser |
| `/service/eventtypes`, `/people`, `/placetype`, `/kat`, `/regions` (`.json` or `.xml`) | master data lists |

All list endpoints take the same filter parameters as the HTML output ([German value tables](../de/parameter-werte.md)). Further facts (scope hole of `ID=`, missing cache headers, timings, canonical URL, JSON-LD) are in the 4.0 spec.

Embedding options the handbook lists besides the plugin: Drupal module `evangelische_termine`, TYPO3 extension `evangtermine`, a JavaScript widget (one per page; with a PHP proxy script there is no direct connection from the visitor to the calendar, so no consent is needed), iFrame (own site needs HTTPS, otherwise the session cookie can be blocked), PHP script, digital signage, CleverReach newsletter, raw XML/JSON.

### Session state on the calendar host

The calendar host stores the filter selection in a server-side session; a later request without parameters re-uses the earlier selection. Parameters are reset with `all` or `none`. The plugin does not rely on this: it sends all values explicitly and keeps the filter state in the URL. A caching layer in front of the calendar must therefore not share one session across requests (the 4.0 spec describes the planned cache).

## SOAP API v2 (write interface)

`http://www.evangelische-termine.de/soap` (WSDL `?WSDL`), API key per organiser. Meant for creating and changing data (`saveEvent`, `savePlace`, `savePerson`, images, web form results, feedbacks), not for reading public event lists; the handbook itself points to XML/JSON for reading. Not usable for the plugin. Examples: `vernetztekirche/ET-Soap-Examples` on GitHub.

## CSV/XML import (field names)

Useful because the field names equal the JSON/XML keys of the output.

- Required: `START` (`YYYY-MM-DD HH:MM:SS`), `_event_TITLE`, `_event_PLACE_ID`. Update with `ID` and `_event_ID`, delete with column `action` = `DELETE`, external IDs `EXTERNAL_ID` and `_event_EXTERNAL_ID`.
- `MODE`: `vonbis` or `jeweils`. `END` for a same-day event is `0000-00-00 HH:MM:SS` (matches the raw value seen in JSON, use `END_RFC`).
- `_event_DESTINATION`: `extern` or `intern` (the JSON interface sends `öffentlich` for public events); `_event_STATUS`: `ok` or `standby`; `_event_LANG`: `deu eng fra ita spa pol rus fas mun zxx`; `_event_ACCESS`: 1 to 9 (same meaning as `bf` `v1`..`v9`); `_event_KOLLEKTE`: 0 neither, 1 export and calendar, 2 export only, 3 calendar only.
- Type dependent fields: `_event_EVENTTYPE`, `_event_PEOPLE` (comma lists), `_event_SUBREGION_ID` (Dekanat), `_event_REGION_2_ID` (Kirche und Tourismus regions), `_event_REGION_3_ID` and `_event_MUSIC_KAT_ID` (Solideo). The field mapping per type is at `/Admin/ipminfo` on the calendar host (login required).
- Not importable: places, people, resources, channels, web forms, images.

## Export placeholders

Placeholders equal XML tags or CSV columns (`{Name}` in web forms, `{elem:Name}` in templates). Groups: date (`ID`, `START`, `END`, `DATUM`, `WOCHENTAG_START_LANG`, `START_UHRZEIT`, ...), event (`_event_ID`, `_event_TITLE`, `SUBTITLE`, descriptions, `_event_LINK`, `TEXTLINE_n`, `TEXTBOX_n`, `CHANNELS`, ...), place (`_place_NAME`, `STREET_NR`, `ZIP`, `CITY`, `OPEN`, `EQUIP`, ...), person (`_person_NAME`, `_person_EMAIL`, ...), organiser (`_user_REALNAME`, `_user_URL`, ...). Many text fields mean different things per event type (`TEXTLINE_1` is the contributors in Standard, the parish office in Kirche und Tourismus), so a template must not assume one meaning.

## Privacy facts of the calendar host

From its privacy notice (no date given): legal basis DSG-EKD section 6, supervisory authority the EKD data protection officer (branch South, Ulm); server logs at most 30 days; a session cookie and a cookie-consent cookie (about one year); self-hosted Matomo with IP anonymisation; videos from YouTube, Vimeo and Facebook only after consent. Relevance for the plugin: an embedded calendar that is loaded in the visitor's browser (iFrame, JavaScript widget) makes the visitor connect to the calendar host. The plugin fetches server-side, which avoids that for the HTML; images and scripts are the open points, see the external resources audit.

## Handbook inconsistencies (checked November 2026)

- Place image size: 12 MB (places page) vs. 6 MB (quick start).
- Deleting a contact person: handbook says the person is removed from all events including past ones; the SOAP page says only unlinked persons can be deleted.
- The accessibility statement of the handbook is incomplete (placeholder text).
- `/sitemap.xml` and `/wp-sitemap.xml` return 404, there is no machine-readable page list.
