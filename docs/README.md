# Dokumentation: Evangelische Termine

Diese Dokumentation gehört zum WordPress-Plugin „Evangelische Termine“ (Version 3.6). Sie beschreibt den Stand der Version 3.6; spätere Versionen können davon abweichen. Die Texte für Anwender sind auf Deutsch, die Seiten für Entwickler auf Englisch.

Eine kurze Beschreibung steht auch in der [README](https://github.com/habakuk007/evangtermine/blob/master/README.md) und in der `readme.txt` (die Seite des Plugins auf [WordPress.org](https://de.wordpress.org/plugins/evangtermine/)). Fragen zur Nutzung beantwortet das [Support-Forum](https://de.wordpress.org/support/plugin/evangtermine/).

## Für Anwender (Deutsch)

| Seite | Inhalt |
|-------|--------|
| [Installation](de/installation.md) | Plugin installieren, aktivieren und die erste Einrichtung |
| [Einstellungen](de/einstellungen.md) | Die sieben Einstellungen mit Standardwerten und Einschränkungen |
| [Shortcodes](de/shortcodes.md) | `et_veranstalter`, `et_teaser`, `et_panels`, `et_minical` mit je einem Beispiel |
| [Widget](de/widget.md) | Die Felder des Widgets „Evangelische Termine“ |
| [Parameter](de/parameter.md) | Alle Parameter je Shortcode und Widget, mit Standardwert und Beispiel |
| [Werte der Parameter](de/parameter-werte.md) | Kategorien, Zielgruppen, Barrierefreiheit, Dekanatsnummern und weitere Werte des Kalenders |
| [Eigenes CSS](de/eigenes-css.md) | Eigene CSS-Datei, `nocss`, die `et_`-Klassen |
| [Häufige Fragen und Probleme](de/faq.md) | Fehlermeldungen, gesperrte Verbindungen, Cache, Suche |

## Für Entwickler (English)

| Page | Content |
|------|---------|
| [Architecture](dev/architecture.md) | Classes, autoloader, data flow, filter state, filters and constants, bundled libraries |
| [Security model](dev/security-model.md) | Trust boundaries and guarantees |
| [Release process](dev/release.md) | Branches, release and deploy to WordPress.org |
| [Platform background](dev/et-platform.md) | Concepts, roles, interfaces, import fields and privacy facts of the Evangelische Termine platform (from the handbook) |
| [Allowlist for remote HTML](dev/kses-allowlist.md) | The one `wp_kses()` allowlist for remote HTML fields (`Evangtermine_Kses`): what is allowed, what real data contains, what is stripped |

Wie man zum Plugin beiträgt und die Tests ausführt, steht in [CONTRIBUTING.md](https://github.com/habakuk007/evangtermine/blob/master/CONTRIBUTING.md) und in [tests/e2e/README.md](https://github.com/habakuk007/evangtermine/blob/master/tests/e2e/README.md). Sicherheitsprobleme bitte nach [SECURITY.md](https://github.com/habakuk007/evangtermine/blob/master/SECURITY.md) melden.

## Weitere Quellen

- [Handbuch von Evangelische Termine](https://handbuch.evangelische-termine.de/anzeige-im-internet/ausgabe-parameter): das Original zu den Parameterwerten; die Zusammenfassung steht in [Werte der Parameter](de/parameter-werte.md)
- [Fehler und Wünsche](https://github.com/habakuk007/evangtermine/issues)
