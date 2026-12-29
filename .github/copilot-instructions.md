# Copilot Instructions — Evangelische Termine Plugin

## Project Overview

**Evangelische Termine** is a WordPress plugin (v4.0) that embeds the Protestant events database
from [www.evangelische-termine.de](https://www.evangelische-termine.de) into any WordPress site.
It provides shortcodes and a sidebar widget; the event HTML is fetched live from the remote host
with the WordPress HTTP API (`wp_remote_get()`).

The codebase is object-oriented PHP with an autoloader, no build tools, no runtime Composer dependencies (Composer and npm are dev tooling only: PHPCS and the end-to-end tests).
The plugin was closed on WordPress.org on 2025-05-01 (security issue); issues #1–#6 are fixed,
PHP 8 is supported and the plugin has been re-opened (version 3.4).
Further work is tracked in the GitHub issues (milestones 3.5.0 and 3.6.0).

## File Map

```
evangtermine.php            <- Plugin entry point, shortcode and widget registration
autoloader.php              <- Evangtermine_Autoloader (application/{controllers,models,views,helper,forms})
application/
  configs/defaults.php      <- ET_DEFAULT_HOST, ET_DEFAULT_PROTOCOL, ET_OPTION_* defaults
  controllers/              <- Evangtermine_ShortcodeVeranstalter/Teaser/Panels/Minical, EtWidget
  models/class.evangtermine_query.php  <- Evangtermine_Query: query string, wp_remote_get, HTML post-processing
  models/class.evangtermine_eventfields.php  <- Evangtermine_Eventfields: which field of the calendar stands where on the event page (by label)
  views/class.evangtermine_view.php    <- Evangtermine_View: <div> wrapper
  helper/                   <- Evangtermine_IncludeCSS, Evangtermine_Debugging
  forms/                    <- options.php (Settings API), widget form
assets/                     <- bundled Bootstrap, jQuery, Font Awesome, CSS
languages/readme-translations/     <- readme.txt translations (de, de formal) for translate.wordpress.org (not in the release)
tests/e2e/                  <- Playwright tests against WordPress Playground (not in the release)
tests/screenshots/                       ← script, made-up events and drawings for the screenshots (WordPress.org, docs); not in the release
docs/specs/                 <- design specs, e.g. 4.0-event-pages.md for epic #107 (not in the release)
readme.txt                  <- WordPress.org listing
```

## Platform Background

How the calendar platform works (roles, event/date model, highlights, interfaces, import fields, privacy facts) is summarised from the handbook in [docs/dev/et-platform.md](../docs/dev/et-platform.md); parameter value tables (German) are in [docs/de/parameter-werte.md](../docs/de/parameter-werte.md). Read them before changing query building or the 4.0 data model. The handbook has no version date; re-check details at https://handbuch.evangelische-termine.de.

## Branches and Releases

- `master` = released state (what is on WordPress.org). Protected: only via PR, CI must pass. Version tags are created on `master` and trigger the deploy workflow.
- `develop` = integration branch for further development. Protected like `master`.
- Work in short-lived branches (`fix/<issue>-<topic>`, `feat/<issue>-<topic>`, `chore/<issue>-<topic>`) and open PRs **against `develop`**.
- Release: PR `develop` -> `master`, then tag the merge commit (see `/wp-release`). Urgent security fixes may go to `master` first and are merged back into `develop`.
- Versioning follows [Semantic Versioning](https://semver.org/lang/de/) (`MAJOR.MINOR.PATCH`, always three parts, no pre-release suffixes): MAJOR = breaking changes, MINOR = new backward-compatible features or behaviour changes, PATCH = bug fixes and internal work (tests, docs, coding standard). GitHub milestones are named by the target version (3.5.0, 3.6.0, 3.6.1, 4.0.0, 4.1.0). The tag `3.4` predates this rule and stays as is.

## Key Conventions

| Item | Value |
|------|-------|
| Classes | CamelCase, one class per file `class.<lowercase name>.php` |
| Constants | `ET_` prefix |
| Text domain | `evangtermine` |
| Options names | `vid`, `region`, `until`, `css`, `encoding`, `etprotocol`, `ethost` (no prefix — legacy) |
| External API host | `www.evangelische-termine.de` (configurable via option `ethost`) |
| API transport | WordPress HTTP API (`wp_remote_get()`) |
| Filter state | In the URL only (request value -> `Evangtermine_Query::setEtParameter()`), no PHP session |
| Capability | `manage_options` (admin settings page) |
| Shortcodes | `[et_veranstalter]`, `[et_teaser]`, `[et_panels]`, `[et_minical]` |
| Widget | `EtWidget` class |

## Development Commands

This plugin has no build system. For local development:

```bash
# Lint PHP syntax
find . -name "*.php" -not -path "./.git/*" -not -path "./assets/*" -exec php -l {} \;

# Install the dev tooling (PHPCS, WPCS, PHPCompatibilityWP) - dev only, not part of the release
composer install

# PHP compatibility check for PHP 7.4+ (blocking in CI)
composer lint:compat

# WordPress Coding Standard, full ruleset from phpcs.xml (blocking in CI)
composer lint:php

# Auto-fix
composer fix:php

# Install the E2E tooling (Playwright, WordPress Playground) - dev only, not part of the release
npm ci && npx playwright install chromium

# E2E tests in a real WordPress (WordPress Playground) with a mocked calendar host, see tests/e2e/README.md
npm run test:e2e

# Optional E2E checks against the real www.evangelische-termine.de (not run in CI)
npm run test:e2e:live

# Start the test site for manual testing: http://127.0.0.1:8881
npm run playground

# Take the screenshots for WordPress.org and the docs with made-up events, see tests/screenshots/README.md
npm run screenshots

# Generate .pot translation file (requires WP-CLI)
composer make:pot   # -> languages/evangtermine.pot (WP-CLI i18n from Composer, no global wp)
composer make:mo    # compile languages/*.po to .mo

# Check plugin against WP.org guidelines (requires WP-CLI + plugin-check)
wp plugin check evangtermine
```

## When Adding Features

1. Add new parameters to `Evangtermine_Query` (defaults) and the relevant controller in `application/controllers/`
2. Sanitize request input and escape all output (see the WordPress instructions)
3. Add corresponding admin settings fields in `application/forms/options.php`
4. Register the setting with `register_setting()` and a sanitize callback
5. Update `readme.txt` changelog and bump `Version:` + `Stable tag:`

## Coding Standards Applied Automatically

| Instruction | Applies To |
|-------------|-----------|
| [WordPress](.agents/instructions/wordpress.instructions.md) | `**/*.php` |
| [Accessibility](.agents/instructions/a11y.instructions.md) | `**` |
| [HTML/CSS Colors](.agents/instructions/html-css-style-color-guide.instructions.md) | `**/*.css`, `**/*.html` |
| [readme.txt](.agents/instructions/readme-txt.instructions.md) | `readme.txt` |
| [WordPress.org Submission](.agents/instructions/wordpress-org-submission.instructions.md) | `readme.txt`, `changelog.txt`, `**/*.php` |
| [AI Tool Sync](.agents/instructions/ai-tool-sync.instructions.md) | `CLAUDE.md`, `AGENTS.md`, `.github/copilot-instructions.md`, `.agents/instructions/**`, `.mcp.json` |
| [Agent Files](.agents/instructions/agents.instructions.md) | `**/*.agent.md` |
| [Skill Files](.agents/instructions/agent-skills.instructions.md) | `**/.agents/skills/**/SKILL.md` |

## Available Agents

| Agent | Purpose |
|-------|---------|
| [WordPress Code Reviewer](.agents/agents/code-review.agent.md) | WPCS compliance, security, backwards compat |
| [WP Security Reviewer](.agents/agents/wp-security-review.agent.md) | XSS, CSRF, SQLi, privilege escalation audit |
| [Issue Refiner](.agents/agents/refine-issue.agent.md) | Add acceptance criteria, technical notes, edge cases |

## Important: Do Not Change

- `ET_DEFAULT_HOST` — external API hostname; users override via settings, not code
- `ET_DEFAULT_PROTOCOL` — default is `https://` (overridable by the `etprotocol` option); never default to plain HTTP
- Option key names (`vid`, `region`, `until`, `css`, `encoding`, `etprotocol`, `ethost`) — bare names without prefix; renaming breaks existing installs
- CSS class names prefixed with `.et_` — renaming breaks user custom CSS
- The `ET_Widget` class name — WordPress serializes it in the database
