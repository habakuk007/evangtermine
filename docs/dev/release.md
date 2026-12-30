# Release process

This page describes how a version gets from a branch to WordPress.org. The step-by-step checklist for the person who releases is the `/wp-release` skill ([.agents/skills/wp-release/SKILL.md](https://github.com/habakuk007/evangtermine/blob/master/.agents/skills/wp-release/SKILL.md)); this page explains the process behind it.

## Branches

| Branch | Role |
|--------|------|
| `master` | The released state, normally what is on WordPress.org (a deployment can wait for its approval, see `wporg_version` below). Protected: changes only through a pull request, CI must pass. Version tags are created on `master` |
| `develop` | Integration branch for further development. Protected like `master` |
| `fix/<issue>-<topic>`, `feat/<issue>-<topic>`, `chore/<issue>-<topic>`, `docs/<issue>-<topic>` | Short-lived work branches. Pull requests go against `develop` |

Urgent security fixes may go to `master` first (branch `hotfix/*`) and are merged back into `develop`. See [CONTRIBUTING.md](https://github.com/habakuk007/evangtermine/blob/master/CONTRIBUTING.md) for the workflow and the commit identity.

## Release

1. **Prepare on `develop`:** all changes are merged and CI is green. Run the Plugin Check including the runtime checks, and run `/wp-security-review` on the release diff.
2. **Version and changelog:** in a pull request, set `Version:` in `evangtermine.php`, `ET_VERSION`, `Stable tag:` in `readme.txt` (all identical), update `Tested up to`, and add the changelog entry (and an Upgrade Notice only for breaking changes).
   Also check that code of a later version on `develop` (the 4.0.0 event pages) stays inactive and invisible: version below 4.0.0, upgrade test with the built ZIP, result recorded in the release pull request (step 6 of the skill). Follow [.agents/instructions/readme-txt.instructions.md](https://github.com/habakuk007/evangtermine/blob/master/.agents/instructions/readme-txt.instructions.md); the WordPress.org readme parser cuts sections above 2500 words (FAQ and changelog 5000), there is no byte limit.
3. **Release pull request:** `develop` into `master`. Open it with `bash .agents/skills/gh-bot/gh-bot.sh pr develop "Release X.Y.Z" --body-file <path>` (as the bot, so the developer can approve). CI must pass, including the job "Release files" that builds the file set and the ZIP.
4. **Tag:** create the tag (`X.Y` or `X.Y.Z`) on the merge commit on `master` and push it.

## What the tag starts

| Workflow | What it does |
|----------|--------------|
| `.github/workflows/deploy.yml` | Deploys to the WordPress.org SVN with the 10up action. The tagged commit must be contained in `master`. The job waits for the approval of the environment `Deploy`, which holds the SVN secrets. **Pushing to SVN makes the release live** for all users with their next update check |
| `.github/workflows/release-zip.yml` | Builds `evangtermine-X.Y.Z.zip` and attaches it to the GitHub release. It needs no approval and never touches the SVN |

A manual start of `deploy.yml` is a dry run: it does everything except the commit to the SVN.

## What is shipped

The package contains the plugin code, `application/`, `assets/`, `languages/` (`.po` and `.mo`), `readme.txt`, `changelog.txt`, `LICENSE` and `composer.json`. Everything in `.distignore` is excluded: tests, tooling, AI and editor files, `.github`, `docs/`, `README.md`, `CONTRIBUTING.md`, `SECURITY.md`, the readme translations and the `.pot` template. CI checks the file set on every pull request (`.github/scripts/build-release.sh`). The script also writes a build ID (`ET_BUILD`, a hash of the files) into `evangtermine.php` of the ZIP; in the repository and on WordPress.org it is empty. Screenshots, banner and icon come from `.wordpress-org/` and go to the SVN `assets/` folder, not into the plugin.

## Documentation

`docs/` is not part of the release. It is published with GitHub Pages at <https://habakuk007.github.io/evangtermine/>, built with MkDocs Material from `mkdocs.yml`. The root shows the released state (`master`), [`/next/`](https://habakuk007.github.io/evangtermine/next/) the next version (`develop`) with `noindex`; the bar at the top of each page names the version and links to the same page of the other one. The site is deployed when a change to the docs lands on one of the two branches. Pull requests that change behaviour should update the pages in `docs/de/` and `readme.txt` together. CI checks the Markdown (markdownlint) and the relative links in `docs/` and `README.md`.

### Build the docs

Needs Python 3.12 or newer. The versions are pinned in `docs/requirements.txt`.

```bash
pip install -r docs/requirements.txt
mkdocs serve          # live preview at http://127.0.0.1:8000
mkdocs build --strict # the check CI runs; warnings (broken links, pages missing from the nav) fail it
```

- `docs/specs/` is excluded from the site (`exclude_docs`). Links from published pages to files outside `docs/` and to `docs/specs/` are absolute GitHub URLs, otherwise the strict build fails.
- A new page must be added to `nav` in `mkdocs.yml`.
- Workflow `.github/workflows/docs.yml`: on pull requests that touch `docs/**`, `mkdocs.yml`, `.github/docs-site/**` or the workflow it runs the strict build; on a push to `master` or `develop` it builds both versions and deploys them together. Two repository settings are needed: Settings -> Pages -> Source is "GitHub Actions", and Settings -> Environments -> `github-pages` allows the branches `master` and `develop`.
- Start the workflow "Docs" by hand on `develop` after a release without a change to the docs (the bar shows the version from `evangtermine.php` on `master`), and, until this workflow is on `master`, after every push to `master` that changes the docs (the old workflow there deploys only the root).
- `.github/docs-site/` holds the build script and the version bar. They come from `develop` for both versions, so a fix does not wait for a release. Both versions are also built with the `docs/requirements.txt` of `develop`; if an update breaks the docs of `master`, nothing is deployed until that is fixed. `mkdocs serve` shows the docs without the bar. Build the whole site: `bash .github/docs-site/build.sh <checkout of master> . <output folder>`.
- If a version is on `master` but not on WordPress.org yet, set `wporg_version` and `wporg_date` in `.github/docs-site/build.sh`: the version bar then names the version WordPress.org offers and when the new one follows. Empty both as soon as the version is live there.
- `mkdocs.yml` and `docs/requirements.txt` are not shipped: `.distignore` excludes `mkdocs.yml` and the whole `docs/` folder (the release file check in CI fails if `mkdocs.yml` gets in).
