# Readme translations (translate.wordpress.org)

Translations of the `readme.txt` (plugin directory page). They are **not** part of the plugin: WordPress never loads a readme translation from a file, and this folder is excluded from the release (`.distignore`). It is a subfolder of `languages/`; `composer make:mo` does not descend into it, so these files are not compiled.

| File | Locale | Address | GlotPress page |
|------|--------|---------|----------------|
| `readme-de_DE.po` | German (`de`) | informal (du) | https://translate.wordpress.org/projects/wp-plugins/evangtermine/stable-readme/de/default/ |
| `readme-de_DE_formal.po` | German (Formal) (`de/formal`) | formal (Sie) | https://translate.wordpress.org/projects/wp-plugins/evangtermine/stable-readme/de/formal/ |

Both files are exports of the project "Stable Readme (latest release)" with the `msgstr` filled in. Keep the `msgid`s and the GlotPress header unchanged.

Only `.po` files are kept here. The import accepts PO and MO, but a `.mo` carries no comments or context and can be generated from the `.po` at any time, so there is no reason to store one.

## Workflow after a release

The readme strings change with every release (new `readme.txt`, new changelog entries). Then:

1. **Export the untranslated strings** (once per locale)
   1. Log in at translate.wordpress.org and open the locale page, for example [German](https://translate.wordpress.org/projects/wp-plugins/evangtermine/stable-readme/de/default/).
   2. At the bottom of the string list choose **Export**. Format: **Portable Object Message Catalog (.po)**. Select "all current" to get every string with its existing translation (recommended, so nothing is lost), or "only matching the filter" after you filtered the list (for example for "Untranslated").
   3. Save the file (for example `wp-plugins-evangtermine-stable-readme-de.po`). Do the same on the `.../de/formal/` page for the formal locale; the formal export starts from the same strings but keeps the formal translations.
2. **Translate**
   1. Fill in the empty `msgstr` entries, and check the existing ones whose `msgid` changed (the skill `/translate-de` applies the style guide and glossary; informal = du, formal = Sie).
   2. Save the results here as `readme-de_DE.po` and `readme-de_DE_formal.po`. Keep the order, comments and `msgid`s of the export; drop strings that are no longer in the export.
3. **Import** (once per locale)
   1. Log in with an account that may import: General Translation Editor (GTE) of the locale or Project Translation Editor (PTE) of the plugin. The plugin author can request PTE status in the Polyglots team.
   2. Open the locale page (table above) and choose **Import Translations** at the bottom. Format: Gettext PO. Status: "current" to approve the strings directly, "waiting" to let an editor approve them.
   3. Check the page: the imported strings are listed as current (or waiting) and the "Untranslated" count drops.
4. **Sync:** the import is propagated to the dev-readme project (the Polyglots FAQ describes the sync of dev and stable). Readme strings reach the plugin page almost immediately; the 90 % rule for language packs applies to the plugin strings only.
