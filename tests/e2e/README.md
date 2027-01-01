# End-to-end tests

These tests run the plugin in a real WordPress and check it with a real browser.

- **WordPress**: [WordPress Playground](https://wordpress.github.io/wordpress-playground/) (`@wp-playground/cli`). It needs only Node.js, no Docker, no PHP, no database.
- **Browser**: [Playwright](https://playwright.dev/) with Chromium.
- **Calendar host**: replaced by a mock. The tests do not need `www.evangelische-termine.de`.

Nothing in this folder is part of the release (`tests`, `package.json` and `package-lock.json` are listed in `.distignore`).

## Requirements

- Node.js 20.18 or newer (tested with Node 24 and 26)
- Internet access for the first start (Playground downloads WordPress and the theme)

## Commands

Run all commands in the root folder of the repository.

```bash
# Install the tools (one time, and after package-lock.json changed)
npm ci
```

```bash
# Install the browser for Playwright (one time)
npx playwright install chromium
```

```bash
# Run the tests with the mocked calendar host (this is what CI runs)
npm run test:e2e
```

```bash
# The same tests in several test sites at the same time (faster; logs in tests/e2e/.tmp/partN.log)
# ET_E2E_PARTS sets the number of sites (default 3), ET_E2E_PORT the first port (default 8881)
npm run test:e2e:parallel
```

```bash
# Open the HTML report of the last run
npm run test:e2e:report
```

```bash
# Uninstall in a multisite (starts a separate test site as a network on port 80, see below)
npm run test:e2e:multisite

# Event pages with Yoast SEO, Rank Math and All in One SEO, two sitemap plugins (XML Sitemap Generator for Google,
# XML Sitemap & Google News), a page cache plugin (Cache Enabler) and a block theme (Twenty Twenty-Five); own site, installs them from WordPress.org
npm run test:e2e:seo
```

```bash
# Optional: a few checks against the real www.evangelische-termine.de (or another host, see below)
npm run test:e2e:live
```

```bash
# Start only the test site, for manual testing: http://127.0.0.1:8881
npm run playground
```

`npm run test:e2e` starts Playground by itself and stops it at the end. If a test site is already running on the port (for example from `npm run playground`), the tests use it. This saves the start time of about 2 minutes.

Useful variations:

```bash
# Only one file, or only tests with a matching title
npm run test:e2e -- security.spec.js
npm run test:e2e -- -g "pagination"
```

```bash
# Other PHP or WordPress version (bash syntax; in PowerShell: $env:ET_E2E_PHP = '7.4')
ET_E2E_PHP=7.4 ET_E2E_WP=6.8 npm run test:e2e
```

| Variable | Default | Meaning |
|----------|---------|---------|
| `ET_E2E_PHP` | `8.3` | PHP version of Playground (`7.4`, `8.0` … `8.5`) |
| `ET_E2E_WP` | `latest` | WordPress version of Playground |
| `ET_E2E_PORT` | `8881` | Port of the test site |

Variables of the optional live checks (`npm run test:e2e:live`, read by `specs/live.spec.js`; they are not used by the default run):

| Variable | Default | Meaning |
|----------|---------|---------|
| `ET_E2E_LIVE_HOST` | `www.evangelische-termine.de` | Calendar host (option `ethost`) for the structure checks |
| `ET_E2E_LIVE_VID` | `1474` | Organiser of the check with the filter form |
| `ET_E2E_LIVE_REGION` | `407` | Region of the list checks |
| `ET_E2E_LIVE_ALT_HOST` | `termine.ekir.de` | Host of the two alternate-host tests ("the plugin queries the host from the option" and "serves list, detail, teaser and panels") |

```bash
# Live checks against another calendar host (bash; in PowerShell: $env:ET_E2E_LIVE_HOST = '...')
ET_E2E_LIVE_HOST=termine.ekir.de ET_E2E_LIVE_VID=all ET_E2E_LIVE_REGION=1 npm run test:e2e:live
```

The live checks are not run in CI: a third-party host can be slow or unavailable. The host must be public, because the plugin refuses `localhost` and private addresses. With another host the test of `et_teaser`, `et_panels` and the widget is skipped (the test pages have region 407 in their shortcodes).

The variables for PHP, WordPress and the port are used only when the tests start Playground themselves, not when a test site is already running. The tests stop with an error if the running site has another PHP version than `ET_E2E_PHP`.

Playground CLI 3.1 ignores `--php` and `--wp` when the blueprint is a file; only `preferredVersions` in the blueprint counts. So `playwright.config.js` writes a copy of `blueprint.json` with the wanted versions to `tests/e2e/.tmp/` and starts Playground with this copy. `npm run playground` uses `blueprint.json` itself (PHP 8.3, latest WordPress).

## Files

| File | Purpose |
|------|---------|
| `blueprint.json` | Sets up the test site: debug output on, theme Twenty Twenty-One, option `vid` = `1474`, one page per shortcode, the widget in the footer, and a small must-use plugin that loads the mock. |
| `mock/et-e2e-mock.php` | Test helper inside WordPress: mock of the calendar host and control interface for the tests. |
| `fixtures/*.html` | Answers of the mocked calendar host. The markup is copied from real answers (November 2026), the events are invented. |
| `playwright.config.js` | Playwright configuration: starts Playground, projects `mock` and `live`. |
| `global-setup.js` | Waits until the plugin is active and saves the login cookies of the administrator. |
| `helpers.js` | Shared code of the tests: `site` (control interface), `visit()`, check for PHP messages. |
| `specs/*.spec.js` | The tests. `live.spec.js` belongs to the project `live`; `seo-plugins`, `page-cache` and `block-theme` to `seo`; `multisite` to its own run; all other files to `mock`. |

## What CI runs

| Job | Content |
|-----|---------|
| `E2E (PHP …)` | all tests of `mock`, in two parts: PHP 7.4 to 8.5 with the current WordPress |
| `E2E (PHP 7.4, WP 5.8)` | the same tests on the oldest supported WordPress |
| `E2E with SEO and cache plugins` | `npm run test:e2e:seo` |
| multisite step | `npm run test:e2e:multisite`, once, with the current WordPress |

## How the mock works

`mock/et-e2e-mock.php` uses the WordPress filter `pre_http_request`. When the plugin calls `wp_remote_get()` for `/veranstaltungen-php`, `/detail-php`, `/teaser` or `/panels`, the helper

1. records the request (URL, headers, number of cookies, user agent, timeout), and
2. in mock mode answers with a file from `fixtures/` instead of asking the real host.

Which fixture is used:

| Request | Fixture |
|---------|---------|
| `veranstaltungen-php` | `list-page1.html`; with `pageID` > 1: `list-page2.html`; with a search term `q`: `list-search.html`; with `vid=1474` or the search term `nichts`: `list-empty.html` |
| `detail-php` | `detail.html` for `ID=1001`, else `detail-error.html` |
| `teaser` | `teaser-tpl1-css.html` (et_teaser with the default styles), `teaser-tpl1-nocss.html` (with `css=nocss`), `teaser-tpl2.html` (widget) |
| `panels` | `panels.html` |

A host check with a local HTTP server is not possible: the plugin refuses `localhost` and private addresses as calendar host (`Evangtermine_Query::isSafeHost()`, `evangtermine_sanitize_ethost()`). This is why the mock is a filter inside WordPress.

The helper is switched off after the start of the test site (the plugin talks to the real host, good for manual testing). Every test switches it on with a reset.

### Control interface

The tests talk to the helper with `POST /?et_e2e=<action>` and a JSON body. In the tests use the fixture `site` from `helpers.js`.

| Action | In the tests | Meaning |
|--------|--------------|---------|
| `uninstall` | `site.call( 'uninstall' )` | Sets the plugin data, runs `uninstall_plugin()`, returns the data `before` and `after`, restores the widget option. The plugin files are not deleted (the folder is mounted from the host). |
| `reset` | `site.reset( setup )` (runs before every test) | Mock on, empty request log, empty teaser cache, default options (`vid` = `1474`), empty `debug.log`. `setup` can change the mock (`mode`, `fail`, `ttl`, `session`) and write plugin options directly into the database (`options`). |
| `config` | `site.config( { fail: '' } )` | Change settings of the mock without a reset. |
| `state` | `site.phpMessages()` | Request log and content of `wp-content/debug.log`. |
| `info` | `site.info()` | Versions of PHP, WordPress and the plugin. |
| `widget-form`, `widget-update` | see `render.spec.js` | Output of `EtWidget::form()` and result of `EtWidget::update()`. |
| `minical-sign` | see `minical.spec.js` | Signature of a parameter set (`parameters`) and of event IDs (`ids`) for the minical proxy, as the shortcode and the events route create them (issue #147). |
| `language-pack` | see `translations.spec.js` | Writes a language pack of the plugin (`locale`, `messages`, `format` `mo` or `php`) into `wp-content/languages/plugins/`. `reset` empties the packs (it does not delete them: a Playground worker cannot re-create a file that another one deleted). |
| `translate` | see `translations.spec.js` | Translations of `originals` as PHP code gets them, also after switching the locale (`switch`). |

Settings of the mock:

- `mode`: `mock` (fixtures) or `live` (real host)
- `fail`: `error` (connection error) or `http500` (HTTP status 500), empty = normal answer
- `ttl`: value for the filter `evangtermine_cache_ttl` (`0` = no cache)
- `session`: `true` starts a PHP session on every request
- `locale`: language of the site, for example `de_DE` (through the filter of `get_locale()`; the core language files are not installed)

The helper also prints its state (request log, `debug.log`) into a hidden `<script id="et-e2e-state">` at the end of every page. The tests read it from there (`site.requests( page, filter )`). This saves one request per check: a request to Playground is slow because WordPress starts again every time.

The control interface has no access check. Never copy the helper to a real website.

## What the tests check

| File | Content |
|------|---------|
| `render.spec.js` | The four shortcodes and the widget show the calendar; widget form and saving; scripts come from WordPress and the plugin, not from the calendar host. |
| `veranstalter.spec.js` | `et_veranstalter`: pagination, search, filter, reset, detail view. Every test runs without and with an active PHP session. |
| `security.spec.js` | XSS probes (`et_q`, unknown parameters, `etID`), cookies are not forwarded, https by default, unsafe hosts are not requested, `et_minical` with an apostrophe. |
| `translations.spec.js` | German site with an outdated or a current language pack of WordPress.org: the bundled translations fill the gaps, the pack wins (issue #227). |
| `minical.spec.js` | `et_minical` and its same-origin proxy (REST routes `evangtermine/v1/minical/events` and `/detail`): the browser only talks to the own site, only allowlisted and cleaned parameters reach the calendar host, invalid values are rejected, short cache, host and protocol from the settings, unsafe hosts are not requested. |
| `options.spec.js` | Options page: escaping, select fields, `ethost` is rejected for local addresses, output of the `css` option in the page head. |
| `cache.spec.js` | Teaser and widget cache, `evangtermine_cache_ttl`, errors are not cached, default CSS of `et_teaser`. |
| `privacy.spec.js` | Suggested privacy policy text (issue #144) on Settings > Privacy > Policy Guide: it names the default and the configured host and links to the privacy policy of the operator. |
| `external-hosts.spec.js` | Guard for issue #33: every shortcode page and the detail view contact only hosts of an explicit allowlist (requests and `src`/`href`/`srcset` in the markup, no external JavaScript). Each allowlist entry names the PR that removes it. |
| `multisite.spec.js` | Only in the project `multisite` (`npm run test:e2e:multisite`): `uninstall.php` in a network with two sites removes the data of every site. |
| `uninstall.spec.js` | Deleting the plugin (`uninstall.php`, run by `uninstall_plugin()` of WordPress) removes the seven options, `widget_etwidget` and the cached `et_stream_*` transients, and leaves other data alone. |
| `live.spec.js` | Structure of the output with the real calendar host (default: organiser `1474` and region `407`; configurable, see above). A test with `ET_E2E_LIVE_ALT_HOST` checks in the request log that the plugin asks the host from the option `ethost`. A second one fetches list, detail, teaser and panels from that host. |

PHP messages: the test site runs with `WP_DEBUG`, `WP_DEBUG_DISPLAY` and `WP_DEBUG_LOG`. `visit()` and `site.requests()` fail when the page shows a PHP warning, notice, deprecation or error, or when `debug.log` has one.

The browser is not allowed to load anything from other hosts (see the fixture `page` in `helpers.js`). The blocked addresses are in `page.externalRequests`.

## Writing a test

```js
const { test, expect, visit } = require( '../helpers' );

test( 'the teaser shows five events', async ( { page, site } ) => {
	await visit( page, '/et-teaser/' );
	await expect( page.locator( '.et_teaser .et_content_row' ) ).toHaveCount( 5 );

	const requests = await site.requests( page, { module: 'teaser', tpl: '1' } );
	expect( requests ).toHaveLength( 1 );
} );
```

- Check what a visitor sees and what the plugin sends to the calendar host. Do not check internal details like `$_SESSION`.
- The tests share one WordPress site, so they run one after another (`workers: 1`).
- A new page for the tests: add it to the list `$pages` in `blueprint.json` and start the test site again.
- If a test shows a bug in the plugin that is not fixed yet, mark it with `test.fail()` and a comment. Do not delete the test. In the output such a test has an `x`, but it counts as passed. When the bug is fixed, the test fails with "Expected to fail, but passed": then remove `test.fail()`.

Known bugs that have such a test today: the widget form does not show the saved title (`render.spec.js`); the search term is lost on page 2, "Zurücksetzen" keeps a term that is still in the search field, and the `<h1>` of the detail view is not changed to `<h2>` (`veranstalter.spec.js`, group "known bugs").

## CI

The job `e2e` in `.github/workflows/ci.yml` runs `npm run test:e2e` for PHP 7.4 and 8.0 to 8.5 with the latest WordPress. The Playwright report of every run is uploaded as an artifact (`playwright-report-php<version>-wp<version>`). The live tests do not run in CI.

## Problems and solutions

- **Multisite test**: Playground refuses a multisite on a custom port, so `npm run test:e2e:multisite` uses port 80 and `--site-url=http://127.0.0.1`. Port 80 must be free (stop other test sites) and on Linux needs `sudo sysctl -w net.ipv4.ip_unprivileged_port_start=80` for a normal user. The test site is a separate start (about 3 minutes) and is not part of `npm run test:e2e`.

- **The port is in use or reserved** (Windows): the default port of Playground, 9400, is inside a reserved range on some Windows machines (`netsh interface ipv4 show excludedportrange protocol=tcp`). The tests use 8881. Use `ET_E2E_PORT` for another port.
- **`npx @wp-playground/cli` fails with `ECONNRESET`**: use the installed version (`npm ci`, then `npm run playground`), not `npx` with a download.
- **The first start is slow**: Playground downloads WordPress (1 to 3 minutes). Later starts take about 2 minutes on Windows.
- **The tests are slow**: every request starts WordPress inside WebAssembly (2 to 3 seconds per request on a Windows laptop, much faster on Linux). Keep the number of page loads per test small.
- **A test site keeps running after a stopped test run** (Windows): find the process with `netstat -ano | findstr :8881` and stop it with `taskkill /PID <pid> /F`.
- **`curl` shows redirect loops**: Playground logs in automatically with a redirect. Use a cookie jar: `curl -L -c jar -b jar http://127.0.0.1:8881/`.
- **Changed `blueprint.json`**: stop the test site and start it again. Changes in the plugin code, the mock and the fixtures are used at once (the folder is mounted).
