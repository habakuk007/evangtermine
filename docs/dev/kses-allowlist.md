# Allowlist for remote HTML (`Evangtermine_Kses`)

Part of the 4.0 work (epic #107, issue #141). In 4.0 the plugin prints data from the JSON interface itself. Most values are plain text and are escaped (`esc_html`, `esc_attr`, `esc_url`). A few fields carry HTML from the calendar host. Those go through **one** `wp_kses()` call with **one** allowlist, so that the event page, the list templates and the popup cannot drift apart (escaping rule in [4.0-event-pages.md](https://github.com/habakuk007/evangtermine/blob/master/docs/specs/4.0-event-pages.md)).

## Usage

```php
echo Evangtermine_Kses::filter( $remote_html ); // safe to print as it is
```

| Method | Purpose |
|--------|---------|
| `Evangtermine_Kses::filter( $html )` | Filters one string. Anything that is not a string gives `''`. |
| `Evangtermine_Kses::allowed_html()` | The allowlist in `wp_kses()` format, after the filter `evangtermine_kses_allowed_html`. |
| `Evangtermine_Kses::allowed_protocols()` | `http`, `https`, `mailto`, `tel`, after the filter `evangtermine_kses_allowed_protocols`. |
| `Evangtermine_Kses::default_allowed_html()` | The allowlist without the filter. |

A filter that returns the wrong type is ignored and the default is used. A site owner who widens the list with the filters is responsible for the result; the plugin itself never adds `script`, `style`, `iframe` or event handlers.

Never call `wp_kses()` with another list for remote fields, and never print a remote HTML field without `filter()`.

## What is allowed

- Tags: `a abbr b blockquote br caption cite code dd del div dl dt em h2–h6 hr i img ins li ol p pre q s small span strike strong sub sup table tbody td tfoot th thead tr u ul`.
- Attributes on every tag: `class lang dir title`. Per tag: `a`: `href rel`; `img`: `src alt width height loading aria-describedby`; `div`, `span`: `id`; `blockquote`: `cite`; `ol`: `start`; `td`, `th`: `colspan rowspan` (`th` also `scope`).
- URL protocols: `http https mailto tel`. Relative and protocol-relative URLs (`//host/path`, which the calendar hosts use for images) have no scheme and pass.

## What is removed, and why

| Removed | Why |
|---------|-----|
| `script`, `style`, `iframe`, `object`, `embed`, `form`, `input`, `button`, `link`, `meta`, `svg`, `math` (the tag; see below for the text inside) | Code execution, third-party content, clickjacking, form injection. |
| every `on*` attribute (`onclick`, `onerror`, …) | Code execution. |
| `style` attribute | Overlays and tracking via CSS; also not needed, the plugin CSS styles the output. |
| `target` | Not needed, the theme decides how links open. |
| `javascript:`, `vbscript:`, `data:` and every other scheme than the list above (also with entity or whitespace tricks) | Code execution in links and images. |
| `h1` | The page has its own `h1` (the event title). The text stays. |
| unknown tags (`marquee`, …) | The tag goes, the text stays. |

`wp_kses()` removes a disallowed tag but keeps its text. For `script` and `style` the code stays behind as visible text (`a<script>alert(1)</script>b` becomes `aalert(1)b`); it is no longer executed, and it does not occur in real data.

Side effects of `wp_kses()` worth knowing: a bare `&` becomes `&amp;`, and malformed markup is repaired or cut (see the measurement below).

## Measurement against real data (2026-12-06)

Read-only requests to the seven hosts that run the software (see #62): `www.evangelische-termine.de`, `termine.ekir.de`, `ekbo-termine.de`, `termine.ekhn.de`, `kalender.evlks.de`, `veranstaltungen-ekvw.de`, `termine.kirche-oldenburg.de`, with a generic User-Agent.

**Where HTML appears.**

- List (`/json?list=full`, 249 events from the 7 hosts): in no field is there any markup or entity-escaped markup. The long description `_event_LONG_DESCRIPTION` is **plain text** with `\r\n` line breaks (and sometimes soft hyphens like `Hö-\r\nfe`). It must be escaped and its line breaks turned into `<br>` or paragraphs by the template (`esc_html()` plus `nl2br()` or `wpautop()`); it must **not** be run through `Evangtermine_Kses::filter()` as if it were HTML, because plain text such as `a < b` would be damaged.
- Single event (`/json?ID=<date ID>`, 36 events, 222 values in the `detail` block, keys are German labels that depend on the input mask): HTML only in `Ausführliche Beschreibung`, `Veranstaltungsort`, `Ort`, `Ansprechperson`, `Ansprechpartner`, `Zusätzliche Zeitangaben`, `Inhalte der Veranstaltung`, `Weitere Informationen`, `Referent:innen`. Labels and plain values are plain text.
- Not every mask fills the same labels, so the template must filter every value of the `detail` block, not only fixed keys.

**Tags and attributes seen in those values:** `br` (460×, written `<br />\n`), `img` (19×; `class alt src title aria-describedby`), `div` (`id`), `span` (`id class`). No `a`, no `script`, no `style`, no event handler, no `javascript:` URL, no named entity. The `img` elements are the accessibility pictograms (`class="equipicon"`) and the place image (`class="img-fluid"`, caption span); their `src` is protocol-relative (`//host/...`) on the calendar host.

**Effect of the allowlist.** 15 of 222 `detail` values changed; nothing of substance was removed:

- bare `&` became `&amp;` (4 values);
- in 11 values the place image is written with a malformed end `class="img-fluid"/ >`; `wp_kses()` drops that last attribute and closes the tag (`class="img-fluid"` is lost, the image stays). The plugin CSS must therefore not depend on `img-fluid` from remote HTML.

The allowlist is wider than today's real data (links, lists, headings, tables) on purpose: the fields are free text maintained by many organisers, and the sample is small (36 events). Widening later is easy; a missed tag only costs formatting.

## Decisions to know

- `class` is allowed on every tag because the place image and pictograms use it (`equipicon`, `et_caption`). A remote class can pick up theme or Bootstrap classes (`sr-only`, `hidden`); restrict it with the filter if that matters for a site.
- An empty list from the protocols filter is treated like a wrong type (defaults), because `wp_kses()` would otherwise fall back to the wider `wp_allowed_protocols()`.

- `id` on `div` and `span` is allowed because the place image block uses it together with `aria-describedby` (caption). A remote `id` could clash with an id on the page; for the same reason templates should render the block once per page, or rewrite the ids.
- `img` is allowed because the hosts deliver the pictograms and the place image as `<img>`. The event detail replaces them with their alternative text after filtering, so that a visitor's browser does not contact the calendar host (D44).
- `a` has no `target`; the template may add `rel="noopener"` and `target` itself.

## Tests

`tests/unit/KsesTest.php` (PHPUnit with Brain Monkey) checks the structure of the allowlist and, with the real `wp_kses()`, that scripts, event handlers, `javascript:` URLs and iframes are removed while formatting, links and lists survive. The behaviour tests need `wp-includes/kses.php` of WordPress core: set `WP_CORE_DIR` to a WordPress directory (CI downloads the file from the `6.9` tag); without it they are skipped.

```powershell
$env:WP_CORE_DIR = 'C:\path\to\wordpress'; composer test:unit
```
