# Suchmaschinen (SEO)

Seit Version 4.0 hat jeder Termin eine eigene Seite auf Ihrer Website. Diese Seite beschreibt, warum das für Suchmaschinen wichtig ist, was das Plugin von selbst erledigt und was Sie beitragen können.

## Was sich gegenüber früher ändert

| | Bis Version 3.x | Mit Veranstaltungsseiten |
|---|---|---|
| Seite des Termins | im Kalender; bei `[et_veranstalter]` auch als Detailansicht (`?etID=`) in Ihrer Terminliste | eigene Seite auf Ihrer Website |
| Wohin Besucher aus der Suche kommen | meist zum Kalender | zu Ihnen, mit Ihrem Menü und Ihren weiteren Angeboten |
| Titel und Beschreibung im Suchergebnis | die des Kalenders oder Ihrer Terminliste | eigene Angaben für jeden Termin |
| Geteilte Links | führen meist zum Kalender | führen zu Ihrer Website |

Die Detailansicht hat Suchmaschinen wenig geholfen: Für sie war jeder Termin nur eine Variante Ihrer Terminliste.

## Vorteile

- **Mehr Einstiege:** Wer nach „Orgelkonzert“ und Ihrem Ort sucht, kann direkt auf der Seite des Konzerts landen. Eine Liste mit vielen Terminen passt selten so genau zu einer Suche.
- **Verständliche Suchergebnisse:** Jede Seite hat einen eigenen Titel. Die Beschreibung beginnt mit Datum, Ort und Veranstalter.
- **Daten für Suchmaschinen:** Datum, Ort, Veranstalter und Bild stehen als strukturierte Daten (schema.org, Typ „Event“) auf der Seite. Suchmaschinen können den Termin damit als Veranstaltung erkennen und hervorgehoben anzeigen. Ob sie das tun, entscheiden sie selbst.
- **Schneller gefunden:** Kommende Termine stehen in der Sitemap Ihrer Website, und Ihre Listen verlinken auf sie.
- **Links zählen für Ihre Website:** Verweise aus der Zeitung, aus Newslettern oder von Partnern zeigen auf Ihre Adresse.
- **Links bleiben gültig:** Ändern sich Titel oder Datum, leitet die alte Adresse dauerhaft auf die neue weiter. Vergangene Termine bleiben erreichbar.
- **Vorschau beim Teilen:** Messenger und soziale Netzwerke erhalten Titel, Beschreibung und Bild des Termins.

## Was das Plugin von selbst erledigt

| Thema | Verhalten |
|-------|-----------|
| Adresse | lesbar, mit Datum und Titel: `/veranstaltung/2026-11-23-orgelkonzert-8160643/` |
| Titel, Beschreibung | eigene für jeden Termin |
| Maßgebliche Adresse (`canonical`) | die Seite auf Ihrer Website |
| Strukturierte Daten | Veranstaltung und Navigationspfad; die Kontaktperson steht nicht darin |
| Vorschau in sozialen Netzwerken | Open Graph und Twitter Card |
| Sitemap | kommende Termine, im Hintergrund etwa alle sechs Stunden erneuert |
| Vergangene Termine | bleiben erreichbar und dürfen in der Suche bleiben, stehen aber nicht mehr in der Sitemap |
| Veranstaltungsreihen (seit 4.2) | eine [Seite mit allen Terminen](veranstaltungsseiten.md#seiten-der-veranstaltungsreihen), eigener Titel und Beschreibung, in der Sitemap, solange ein Termin bevorsteht; strukturierte Daten für Veranstaltungen stehen nur auf den Seiten der Termine, wie es Suchmaschinen verlangen |
| Gelöschte Termine | melden, dass es sie nicht mehr gibt (Status 410) |
| Interne Termine | werden Suchmaschinen nicht angeboten; das ändern Sie mit der [Einstellung „Interne Termine“](einstellungen.md) |
| Gefilterte Listen und Suchergebnisse | werden Suchmaschinen nicht angeboten (`noindex`), damit keine fast gleichen Seiten entstehen |

## SEO-Plugins

| SEO-Plugin | Verhalten |
|------------|-----------|
| keines | Das Plugin gibt alle Angaben selbst aus. |
| Yoast SEO, Rank Math | Die Angaben und die Sitemap laufen über das SEO-Plugin. |
| Yoast SEO oder Rank Math ohne deren strukturierte Daten, zum Beispiel mit „Schema & Structured Data for WP“ | Wie oben; die strukturierten Daten der Veranstaltung gibt das Plugin selbst aus. |
| ein anderes, zum Beispiel All in One SEO | Die Veranstaltungsseiten funktionieren, werden Suchmaschinen aber nicht angeboten (`noindex`). Ein Hinweis in der Verwaltung nennt das Plugin. |

Der Grund für die letzte Zeile: Ein nicht unterstütztes SEO-Plugin würde jeden Termin als Kopie derselben Seite ausweisen.

## Sitemap-Plugins

Die kommenden Termine stehen in der Sitemap, die Ihre Website ausgibt. Einzustellen ist nichts. Unterstützt werden:

| Sitemap von | Adresse der Sitemap | Datei mit den Terminen |
|-------------|---------------------|------------------------|
| WordPress, ohne weiteres Plugin | `/wp-sitemap.xml` | `wp-sitemap-evangtermine-events-1.xml` |
| Yoast SEO, Rank Math | `/sitemap_index.xml` | `evangtermine-events-sitemap.xml` |
| XML Sitemap Generator for Google (seit 4.2) | `/sitemap.xml` | `evangtermine-events-sitemap.xml` |
| XML Sitemap & Google News, Sitemap-Server „WordPress“ (Voreinstellung) | `/wp-sitemap.xml` | `wp-sitemap-evangtermine-events-1.xml` |
| XML Sitemap & Google News, Sitemap-Server „Plugin“ (seit 4.2) | `/sitemap.xml` | `sitemap-custom-evangtermine-events.xml` |

Die Seiten der Veranstaltungsreihen stehen in eigenen Dateien mit `series` statt `events` im Namen.

Eine Datei enthält höchstens 2.000 Termine, weniger bei einer niedrigeren Grenze Ihrer Website oder Ihres Sitemap-Plugins. Weitere Termine stehen in zusätzlichen Dateien.

Ein anderes Sitemap-Plugin, das die Sitemap von WordPress ersetzt, enthält die Termine nicht. Ihre Seiten funktionieren trotzdem, und Suchmaschinen finden sie über Ihre Listen. Verwenden Sie nur ein Plugin, das eine Sitemap ausgibt.

## Was Sie beitragen können

1. **Aussagekräftige Titel** im Kalender: „Orgelkonzert mit Werken von Bach“ statt „Konzert“.
2. **Eine Beschreibung und ein Bild** zu jedem Termin. Wenige eigene Sätze sind besser als keine.
3. **Ort vollständig erfassen**, mit Straße, Postleitzahl und Stadt.
4. **Eigener Text auf der Seite „Veranstaltung“**, zum Beispiel ein Satz über Ihre Gemeinde. Er erscheint auf jeder Veranstaltungsseite und unterscheidet sie von der Fassung im Kalender. Wie das geht, steht unter [Veranstaltungsseiten](veranstaltungsseiten.md#was-das-plugin-anlegt).
5. **Auf Ihre eigene Adresse verlinken**, in Newsletter, Gemeindebrief und sozialen Netzwerken. Für Flyer und QR-Codes gibt es die [kurze Adresse](veranstaltungsseiten.md#kurze-feste-adresse).
6. **Die Sitemap anmelden**, einmalig in der Google Search Console und in den Bing Webmaster Tools. Ihre Adresse steht unter [Sitemap-Plugins](#sitemap-plugins).

## Grenzen

- **Kein Versprechen:** Das Plugin schafft gute Voraussetzungen. Ob und an welcher Stelle eine Seite erscheint, entscheidet die Suchmaschine.
- **Doppelte Inhalte:** Dieselben Termine stehen auch im Kalender der Evangelischen Termine und oft auf regionalen Portalen. Suchmaschinen wählen selbst, welche Fassung sie zeigen. Das Plugin kann das nicht erzwingen.
- **Nur im JSON-Modus:** Im [Kompatibilitätsmodus](einstellungen.md#ausgabemodus) gibt es keine Veranstaltungsseiten.
- **Nur Ihre Termine:** Andere Termine führen weiter zum Kalender, siehe [Welche Termine eine Seite erhalten](veranstaltungsseiten.md#welche-termine-eine-seite-erhalten).

## Erfolg prüfen

- **Google Search Console:** Achten Sie auf den Anteil der indexierten Adressen unter `/veranstaltung/`, auf Klicks und auf die Meldung „Duplikat – Google hat eine andere Seite als der Nutzer als kanonische Seite bestimmt“. Rechnen Sie mit einigen Wochen, bis neue Seiten erscheinen.
- **Strukturierte Daten:** Geben Sie die Adresse eines Termins in den [Test für Rich-Suchergebnisse](https://search.google.com/test/rich-results) von Google ein.
- **Besucherzahlen:** Wie Ihre Statistik auch das Pop-up zählt, steht unter [Statistik](veranstaltungsseiten.md#statistik-mit-matomo-und-anderen-diensten).
