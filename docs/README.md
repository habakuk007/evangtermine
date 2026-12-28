# Dokumentation: Evangelische Termine

Diese Dokumentation gehört zum WordPress-Plugin „Evangelische Termine“. Es zeigt die Termine des evangelischen Veranstaltungskalenders auf Ihrer Website an. Zu welcher Version diese Dokumentation gehört, steht ganz oben auf jeder Seite.

<a class="md-button md-button--primary" href="https://de.wordpress.org/plugins/evangtermine/">Plugin bei WordPress.org ansehen und herunterladen</a>

Die Texte für Anwender sind auf Deutsch, die Seiten für Entwickler auf Englisch.

Eine kurze Beschreibung steht auch in der [README](https://github.com/habakuk007/evangtermine/blob/master/README.md) und in der `readme.txt`. Fragen zur Nutzung beantwortet das [Support-Forum](https://de.wordpress.org/support/plugin/evangtermine/).

## Was ist Evangelische Termine?

[www.evangelische-termine.de](https://www.evangelische-termine.de) ist der evangelische Veranstaltungskalender der Evangelisch-Lutherischen Kirche in Bayern, betrieben von der „Vernetzten Kirche“. Kirchengemeinden und Einrichtungen tragen ihre Veranstaltungen dort ein; der Kalender zeigt sie auf seiner Website und stellt sie über Schnittstellen und Widgets für andere Websites bereit. Das Plugin ruft die Termine von dort ab, [speichert sie für kurze Zeit zwischen](de/einstellungen.md#cache) und zeigt sie auf Ihrer WordPress-Website an.

## Was Sie für den Zugang brauchen

- **Zum Anzeigen von Terminen** brauchen Sie keinen Zugang zum Kalender, nur eine ID: die **Veranstalter-ID** eines Veranstalters oder die Nummer eines **Dekanats**. Die ID eines fremden Veranstalters steht ganz unten auf der Detailseite eines seiner Termine.
- **Eigene Termine** pflegen Sie im Kalender selbst. Dafür brauchen Sie ein Veranstalter-Konto, in Bayern kostenlos: Gehört Ihre Einrichtung oder Kirchengemeinde zur Evangelisch-Lutherischen Kirche in Bayern, beantragen Sie den Zugang auf [www.evangelische-termine.de](https://www.evangelische-termine.de) („Zugang beantragen“). Ihre Veranstalter-ID steht nach der Anmeldung oben rechts. Gehören Sie zu einer anderen Landeskirche, wenden Sie sich an deren Kalender (siehe unten).
- Ihr Webserver muss sich mit dem Kalender verbinden dürfen (verschlüsselte Verbindung über https). Das ist bei fast allen Hostern der Fall. Einzelheiten stehen unter [Installation](de/installation.md).

## Alternative Kalender-Server und Landeskirchen

Mehrere Landeskirchen betreiben dieselbe Software auf eigenen Servern. Wenn Sie deren Termine anzeigen wollen, tragen Sie die Internetadresse ihres Kalenders (den „Host“) unter „Einstellungen“ > „Evangelische Termine“ > „Host des Kalenderbetreibers“ ein (geprüft am 09.12.2026: alle Hosts sind erreichbar und beantworten die Schnittstelle):

| Landeskirche | Host |
|--------------|------|
| Evangelisch-Lutherische Kirche in Bayern (ELKB), Standard | `www.evangelische-termine.de` |
| Evangelische Kirche im Rheinland (EKiR) | `termine.ekir.de` |
| Evangelische Kirche Berlin-Brandenburg-schlesische Oberlausitz (EKBO) | `ekbo-termine.de` |
| Evangelische Kirche in Hessen und Nassau (EKHN) | `termine.ekhn.de` |
| Evangelisch-Lutherische Landeskirche Sachsens (EVLKS) | `kalender.evlks.de` |
| Evangelische Kirche von Westfalen (EKvW) | `veranstaltungen-ekvw.de` |
| Evangelisch-Lutherische Kirche in Oldenburg (ELKiO) | `termine.kirche-oldenburg.de` |

Die Liste ist nicht vollständig und kann sich ändern. Für Westfalen ist nur `veranstaltungen-ekvw.de` gültig. Die Kalender von Baden, Württemberg, Braunschweig, Mitteldeutschland und der Konföderation in Niedersachsen laufen auf anderen Systemen und funktionieren mit dem Plugin nicht. Mehr dazu, auch zur Einstellung „Host des Kalenderbetreibers“, steht unter [Einstellungen](de/einstellungen.md#bekannte-kalender-hosts).

## Für Anwender (Deutsch)

| Seite | Inhalt |
|-------|--------|
| [Installation](de/installation.md) | Plugin installieren, aktivieren und die erste Einrichtung |
| [Einstellungen](de/einstellungen.md) | Alle Einstellungen mit Standardwerten und Einschränkungen |
| [Veranstaltungsseiten](de/veranstaltungsseiten.md) | Eigene Seite je Termin: Aufbau, eigener Inhalt, kurze Adresse, Popup, Statistik |
| [Suchmaschinen (SEO)](de/suchmaschinen.md) | Vorteile der Veranstaltungsseiten, SEO-Plugins, Tipps, Grenzen, Erfolg prüfen |
| [Shortcodes](de/shortcodes.md) | `et_veranstalter`, `et_teaser`, `et_panels`, `et_minical` mit je einem Beispiel |
| [Widget](de/widget.md) | Die Felder des Widgets „Evangelische Termine“ |
| [Parameter](de/parameter.md) | Alle Parameter je Shortcode und Widget, mit Standardwert und Beispiel |
| [Werte der Parameter](de/parameter-werte.md) | Kategorien, Zielgruppen, Barrierefreiheit, Dekanatsnummern und weitere Werte des Kalenders |
| [Eigenes CSS](de/eigenes-css.md) | Eigene CSS-Datei, `nocss`, die `et_`-Klassen |
| [Häufige Fragen und Probleme](de/faq.md) | Fehlermeldungen, gesperrte Verbindungen, Cache, Suche |

Die [Datenschutzerklärung](de/datenschutz.md) beschreibt die Reichweitenmessung dieser Dokumentationsseite. Das Plugin selbst misst nichts.

## Für Entwickler (English)

| Page | Content |
|------|---------|
| [Architecture](dev/architecture.md) | Classes, autoloader, data flow, filter state, filters and constants, bundled libraries |
| [Event pages API](dev/event-page-api.md) | Addresses, status codes, REST route, filters and actions of the event pages |
| [Security model](dev/security-model.md) | Trust boundaries and guarantees |
| [Release process](dev/release.md) | Branches, release and deploy to WordPress.org |
| [Platform background](dev/et-platform.md) | Concepts, roles, interfaces, import fields and privacy facts of the Evangelische Termine platform (from the handbook) |
| [Allowlist for remote HTML](dev/kses-allowlist.md) | The one `wp_kses()` allowlist for remote HTML fields (`Evangtermine_Kses`): what is allowed, what real data contains, what is stripped |

Wie man zum Plugin beiträgt und die Tests ausführt, steht in [CONTRIBUTING.md](https://github.com/habakuk007/evangtermine/blob/master/CONTRIBUTING.md) und in [tests/e2e/README.md](https://github.com/habakuk007/evangtermine/blob/master/tests/e2e/README.md). Sicherheitsprobleme bitte nach [SECURITY.md](https://github.com/habakuk007/evangtermine/blob/master/SECURITY.md) melden.

## Weitere Quellen

- [Handbuch von Evangelische Termine](https://handbuch.evangelische-termine.de/anzeige-im-internet/ausgabe-parameter): das Original zu den Parameterwerten; die Zusammenfassung steht in [Werte der Parameter](de/parameter-werte.md)
- [Fehler und Wünsche](https://github.com/habakuk007/evangtermine/issues)
