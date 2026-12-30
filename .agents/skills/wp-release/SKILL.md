---
name: wp-release
description: Execute the full WordPress plugin release workflow for the evangtermine plugin. Use when asked to release a new version, cut a release, bump the version, tag a release, update the changelog, or prepare a new plugin version.
---

# WordPress Plugin Release — evangtermine

Complete release workflow: version bump → changelog → inactive-code check → commit → tag → GitHub release.

## When to Use

- Releasing a new plugin version
- Bumping version after a bug fix or feature
- Preparing a release for WordPress.org SVN submission

## Prerequisites

- `gh` CLI authenticated (`gh auth status`)
- Clean working tree (`git status`)
- All changes committed; features are merged into `develop`, the release PR `develop` -> `master` (open it with `gh-bot.sh pr develop "Release X.Y.Z" --body-file <path>`) is merged and you are on the updated `master` (tags are only created on `master`)

## Workflow

### Step 1: Determine the new version

Review recent commits to decide the version bump:

```bash
git log --oneline $(git describe --tags --abbrev=0)..HEAD
```

Version rules ([Semantic Versioning](https://semver.org/lang/de/), always three parts, no pre-release suffixes):
- **Patch** (`3.4.0` → `3.4.1`): bug fixes, no API changes
- **Minor** (`3.4.0` → `3.5.0`): new features, backwards-compatible
- **Major** (`3.4.0` → `4.0.0`): breaking changes (option key renames, class renames, shortcode changes)

### Step 2: Update version in `evangtermine.php`

Change the `Version:` header line:

```php
 * Version: X.Y.Z
```

### Step 3: Update `readme.txt`

Change the `Stable tag:` line:

```
Stable tag: X.Y.Z
```

Update `Tested up to:` if tested against a newer WordPress version.

### Step 4: Write the changelog entry

Run to see all commits since the last tag:

```bash
git log $(git describe --tags --abbrev=0)..HEAD --format="%s%n%b"
```

Add a new entry at the TOP of `== Changelog ==` in `readme.txt`:

```
= X.Y.Z =
* Fixed: <description of fix>
* Added: <description of addition>
```

Follow the rules in `.agents/instructions/readme-txt.instructions.md`:
- One bullet per logical change (not per file)
- Verb prefix: `Fixed`, `Added`, `Changed`, `Removed`, `Improved`
- Omit CI-only or formatting-only changes

Add `== Upgrade Notice ==` entry **only** if there are breaking changes.

### Step 4a: Check the translations

The WordPress.org language packs can be older than the release. The plugin then falls back to the bundled `languages/evangtermine-de_DE.mo` and `-de_DE_formal.mo` (`Evangtermine_Translations`), so both must cover every new string. The pack wins for the strings it has: a changed German text for an unchanged English original only reaches users through translate.wordpress.org.

1. Regenerate and compile (`composer make:pot`, `composer make:mo`), then check that every new `msgid` is translated in both `.po` files (the plugin header strings stay empty) and that the `.po` and `.mo` changes are committed.
2. Look at the version of the language packs:

```bash
curl -s "https://api.wordpress.org/translations/plugins/1.0/?slug=evangtermine"
```

3. After the release (maintainer, by hand): import both `.po` files on translate.wordpress.org (projects "stable" and "development"), and check with the command above that the packs are rebuilt. Until then step 1 is what keeps German sites German.

### Step 5: Run PHPCS one last time

```bash
phpcs --standard=WordPress --extensions=php evangtermine.php autoloader.php application/
```

Fix any violations before committing.

### Step 6: Check that code of later versions is inactive

> For releases below 4.0.0 only. From 4.0.0 on the event pages are active: use the upgrade tests (`tests/e2e/specs/upgrade.spec.js`) and [docs/dev/pilot-4.0.md](../../../docs/dev/pilot-4.0.md) instead, and still do check 2 (file list). An urgent fix for 3.8.x has to start from `master`.

`develop` can already hold code of a later version (for example the 4.0.0 event pages, gated so that they switch on only with JSON mode **and** `ET_VERSION` >= 4.0.0, see `docs/specs/4.0-event-pages.md`; the gate's class name may change, so rely on the checks below, not on a symbol). A release must ship such code without any visible change. Do this on the release branch after the version bump and changelog are committed (steps 2-4) and before the release PR is merged; the tag is created later on `master`, and again on the built ZIP if the file set changed. Record the result in the release PR description (one line per check, what you ran and what you saw).

**1. Version.** `Version:` in `evangtermine.php`, `ET_VERSION` and `Stable tag:` in `readme.txt` are all `X.Y.Z`, the version being released, and stay below `4.0.0` until the real 4.0.0 release. This guard is binding; the behavioural checks below are the second line of defence. Never bump to 4.0.0 early: that switches the event pages on.

```bash
grep -nE "^ \* Version:|'ET_VERSION'" evangtermine.php
grep -n "^Stable tag:" readme.txt
```

**2. File list.** Build the ZIP like the workflow does (`bash .github/scripts/build-release.sh` in WSL), or download the artifact `evangtermine-release-zip` of the job "Release files" of the release PR. The list must hold no dev files (`tests/`, `docs/`, `.agents/`, `.github/`, `node_modules/`, `vendor/`) and new classes only if intended (compare with the previous tag):

```powershell
Expand-Archive build\evangtermine-X.Y.Z.zip -DestinationPath $env:TEMP\et-new -Force
Get-ChildItem $env:TEMP\et-new\evangtermine -Recurse -File | Resolve-Path -Relative | Sort-Object   # relative file list
git diff --stat --diff-filter=A <prev-tag> HEAD -- application                                      # files added since the last release
```

**3. Install and upgrade in a clean WordPress.** Use WordPress Playground (the repo's tooling, see `tests/e2e/README.md`) or wp-env, with WP-CLI. Install the ZIP of the **previous** version, activate it, create one page without shortcodes and one page per shortcode (`et_veranstalter`, `et_teaser`, `et_panels`, `et_minical`) and the widget, and take a snapshot. Then replace the plugin with the new ZIP (upgrade, run the activation/update path: deactivate and activate, or let `wp plugin install <zip> --force` do it) and take the same snapshot again:

Run these in WP-CLI (bash; `wp` runs inside the Playground or wp-env site). Before each snapshot run `wp rewrite flush`, so that old and new rules are comparable:

```bash
wp post list --post_type=any --format=csv --fields=ID,post_title,post_name,post_status > pages.txt   # no new "Veranstaltung" base page
wp rewrite list --format=csv > rewrite.txt
wp option list --format=json > options.json                                                       # no new option the changelog does not name
curl -sL http://127.0.0.1:8881/<page-without-shortcodes>/ > plain.html                            # use a cookie jar for Playground (-c jar -b jar)
curl -sL http://127.0.0.1:8881/<page-with-shortcode>/ > shortcode.html
```

Diff old against new (`git diff --no-index old new`). Expected: no new page, no rewrite rule of the event pages, no new markup, script, style or request on a page without the plugin's shortcodes, no admin notice or setting that is not in the changelog, and the shortcodes render as before (the default is the behaviour per the changelog, for example compatibility mode on an upgrade). Look at the admin screens (Settings, Plugins) once for notices. Only differences that the changelog names are allowed.

**4. Record** the outcome in the release PR description, for example: "Inactive-code check: version 3.7.0 (< 4.0.0), ZIP list without dev files, upgrade 3.6.1 -> 3.7.0 in Playground: no new page, rewrite rules identical, front end identical (diff attached)." If a check fails, fix it before merging; do not tag.

Optional idea (not implemented): an E2E smoke test in `tests/e2e/` that upgrades from the previous version, diffs `wp rewrite list`, the pages and the front-end HTML of a shortcode-free page, and fails on any difference.

### Step 7: Commit and tag

```bash
git add evangtermine.php readme.txt languages/
git commit -m "chore: release X.Y.Z"
git tag X.Y.Z
git push && git push --tags
```

### Step 8: GitHub release and release ZIP

Pushing the tag also starts `.github/workflows/release-zip.yml` (no approval needed). It builds
`evangtermine-X.Y.Z.zip` with `.github/scripts/build-release.sh` (same file set as the WordPress.org
package, top-level folder `evangtermine/`), checks (via the GitHub API) that the tag is on `master` and equals the plugin
version, and creates the GitHub release with generated notes and the ZIP attached. Only plain `X.Y.Z` version tags are built (the legacy tag `3.4` still matches); there are no pre-release tags. Do **not** run `gh release create` yourself right after the push (the two would race).
Wait for the workflow, then replace the generated notes if you want:

```bash
gh release edit X.Y.Z --title "v X.Y.Z" --notes-file release-notes.md
```

Notes template (`release-notes.md`):

```markdown
## What's Changed
* Fixed: <description>
* Added: <description>

**Full Changelog:** https://github.com/habakuk007/evangtermine/compare/<prev-tag>...X.Y.Z
```

If the release already exists, the workflow only uploads the ZIP (`--clobber`). Check that the asset
`evangtermine-X.Y.Z.zip` is on the release page. To try the build before tagging, run
`bash .github/scripts/build-release.sh` (needs rsync, unzip and zip or python3; on Windows use WSL). The ZIP lands in
`build/`. CI builds and checks it on every PR (job "Release files", ZIP as workflow artifact).

### Step 9: Validate readme.txt (optional but recommended)

Open https://wordpress.org/plugins/developers/readme-validator/ and paste the contents of `readme.txt`. Fix any errors before SVN submission.

## Post-Release (WordPress.org SVN)

**Preferred: let the deploy workflow do it.** Pushing the version tag on `master` runs `.github/workflows/deploy.yml` (10up action, environment `Deploy`, reviewer required). It respects `.distignore` and publishes `.wordpress-org/` (screenshots, banner, icon) to the SVN root-level `assets/`. A manual run is a dry run. What ships: the plugin PHP code, `application/`, `assets/`, `languages/` (.po/.mo), `readme.txt`, `changelog.txt`, `LICENSE` and `composer.json` (kept on purpose: it documents the dev tooling and licence; `composer.lock` is excluded). `build/` (local build output), `tests/`, `vendor/`, `node_modules/`, zips and all AI/tool files are excluded via `.distignore`. Check with `rsync -rc --exclude-from=.distignore ./ <tmpdir>/` and confirm no zips/tests/vendor/build/AI files and a size below 10 MB. Read `.agents/instructions/wordpress-org-submission.instructions.md` first (§8 common rejections, §9 automated security review).

Before tagging:
- Run Plugin Check including the runtime checks (`wp plugin check evangtermine --require=./wp-content/plugins/plugin-check/cli.php`, see `wordpress-org-submission.instructions.md` §8) and fix everything in the "Plugin repo" category.
- Make sure the wordpress.org account that pushes to SVN has two-factor authentication enabled (human task, cannot be checked from here).
- Run `/wp-security-review` on the release diff. Since June 2026 every release goes through an automated AI/Jetpack Scan review, and a version above the blocking threshold is withheld from the update API (fix and release a new version).
- **Pushing to SVN makes the release live immediately.** The plugin is open on WordPress.org again, so a pushed tag reaches all users with the next update check.

If the deployment waits after the merge into `master` (the documentation site then already describes the new version), set `wporg_version` and `wporg_date` in `.github/docs-site/build.sh` on `develop`. After the version is live on WordPress.org, empty both, otherwise the site keeps naming the old version.

Only if the workflow cannot be used, manually (never copy dev files — respect `.distignore`):

```bash
# Check out SVN (first time)
svn co https://plugins.svn.wordpress.org/evangtermine/ svn-evangtermine
cd svn-evangtermine

# Copy the release files to trunk (excludes everything listed in .distignore)
rsync -r --delete --exclude-from=/path/to/evangtermine/.distignore /path/to/evangtermine/ trunk/
# Screenshots/banner/icon go to the root-level assets/ (not trunk/assets)
cp /path/to/evangtermine/.wordpress-org/* assets/

# Create a new tag
svn cp trunk tags/X.Y.Z

# Commit to SVN (a message is required)
svn add --force trunk/ tags/X.Y.Z/ assets/
svn commit -m "Release X.Y.Z"
```

## Troubleshooting

| Problem | Solution |
|---------|----------|
| Tag already exists | `git tag -d X.Y.Z && git push origin :X.Y.Z` then re-tag |
| `Stable tag` mismatch | `Version:` in PHP header and `Stable tag:` in readme.txt must be identical |
| readme.txt validator errors | Check short description ≤ 150 chars, `Tested up to` format (`6.7` not `6.7.1`) |
