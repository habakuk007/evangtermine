# Häufige Fragen und Probleme

## Wo finde ich meine Veranstalter-ID?

Melden Sie sich bei [www.evangelische-termine.de](https://www.evangelische-termine.de/) an. Die Veranstalter-ID steht auf jeder Seite oben rechts im Eingabebereich.

## Die Seite zeigt „Fehler: Plugin „Evangelische Termine“: Die Veranstalter-ID ist nicht gesetzt.“

Es ist weder in den [Einstellungen](einstellungen.md) noch im Shortcode oder Widget eine Veranstalter-ID eingetragen. Tragen Sie sie ein.

Das gilt auch, wenn Sie nur eine Dekanats-ID (`region`) angeben: Das Plugin braucht immer einen Wert bei `vid`. Verwenden Sie dann `vid="all"`, zum Beispiel `[et_teaser vid="all" region="201"]`.

Auch ein leeres Attribut (`vid=""`) oder ein geleertes Widget-Feld überschreibt die Einstellung mit „leer“.

## Die Seite zeigt „Der Veranstaltungskalender ist derzeit nicht verfügbar.“

Der Abruf beim Kalender ist fehlgeschlagen. Mögliche Gründe:

1. **Der Kalender antwortet nicht oder zu langsam.** Das Plugin wartet im JSON-Modus 5 Sekunden auf eine Liste, im Kompatibilitätsmodus bis zu 15. Versuchen Sie es später noch einmal. Im Kompatibilitätsmodus stellen Sie eine längere Wartezeit (1 bis 30 Sekunden) mit dem Filter `evangtermine_http_timeout` ein, zum Beispiel in der `functions.php` Ihres Child-Themes:

   ```php
   add_filter( 'evangtermine_http_timeout', function () {
       return 25;
   } );
   ```

2. **Ihr Server darf keine Verbindung nach außen öffnen.** Manche Hoster sperren ausgehende Verbindungen. Fragen Sie Ihren Hoster, ob Ihr Server `www.evangelische-termine.de` über HTTPS (Port 443) erreichen darf.
3. **WordPress selbst blockiert externe Zugriffe.** Steht in der `wp-config.php` die Zeile `define( 'WP_HTTP_BLOCK_EXTERNAL', true );`, darf WordPress nur Hosts erreichen, die in `WP_ACCESSIBLE_HOSTS` aufgeführt sind. Tragen Sie den Host des Kalenders dort ein, und den Host aus den Einstellungen, falls Sie einen anderen verwenden:

   ```php
   define( 'WP_HTTP_BLOCK_EXTERNAL', true );
   define( 'WP_ACCESSIBLE_HOSTS', 'api.wordpress.org,*.wordpress.org,www.evangelische-termine.de' );
   ```

4. **Der Host in den Einstellungen ist nicht zulässig** (lokale oder private Adresse), siehe [Einstellungen](einstellungen.md#host-des-kalenderbetreibers).
5. **Das Protokoll passt nicht.** Prüfen Sie die Einstellung „Protokoll“. Mit „Standard“ wird `https://` verwendet.

Die Besucher sehen in allen diesen Fällen nur die kurze Meldung. Den genauen Grund schreibt das Plugin ins Debug-Log von WordPress, wenn dort `WP_DEBUG` und `WP_DEBUG_LOG` eingeschaltet sind (Datei `wp-content/debug.log`). Die Zeile beginnt mit `evangtermine: fetch failed for host`.

Die Meldung wird nicht zwischengespeichert, seit Version 4.0 auch nicht von den üblichen Cache-Plugins: Sobald der Kalender wieder erreichbar ist, erscheinen die Termine wieder. Bleibt sie trotzdem stehen, leeren Sie den Cache Ihrer Website, Ihres Hosters oder CDN.

## Neue Termine erscheinen im Widget nicht sofort

Das Plugin speichert die Termine für kurze Zeit, damit nicht jeder Seitenaufruf den Kalender abfragt. Ein neuer Termin erscheint deshalb mit Verzögerung:

- **Im JSON-Modus** nach spätestens 15 Minuten, Änderungen an einem einzelnen Termin nach 60 Minuten. Beide Zeiten ändern Sie in den [Einstellungen](einstellungen.md#cache). Nur `[et_minical]` bleibt bei 5 Minuten.
- **Im Kompatibilitätsmodus** bei Widget und `[et_teaser]` nach spätestens 5 Minuten; `[et_veranstalter]` und `[et_panels]` werden dort nicht zwischengespeichert.

Die 5 Minuten ändern Sie, in Sekunden, mit dem Filter `evangtermine_cache_ttl`; `0` schaltet den Zwischenspeicher aus:

```php
add_filter( 'evangtermine_cache_ttl', '__return_zero' );
```

Wenn Sie zusätzlich ein Cache-Plugin oder einen Cache Ihres Hosters verwenden, wird die ganze Seite oft noch länger zwischengespeichert. Leeren Sie dann auch diesen Cache.

## Zwischenspeicher leeren, zum Beispiel nach einem Update

Was zwischengespeichert wird und wie Sie es leeren:

| Zwischenspeicher | Was | Leeren |
| --- | --- | --- |
| Plugin | Ausgabe von Widget und `[et_teaser]`, Daten und Pop-up von `[et_minical]` (5 Minuten) | Läuft nach 5 Minuten ab. Nach einem Update des Plugins wird er automatisch neu aufgebaut. Sofort: siehe unten. |
| Cache-Plugin, Hoster, CDN | ganze Seiten | Im Cache-Plugin („Cache leeren“), in der Verwaltung des Hosters oder des CDN |
| Browser | Stylesheets, Antworten des Mini-Kalenders (bis 5 Minuten), Inhalt des Pop-ups und nachgeladene Kacheln (bis 15 Minuten); Veranstaltungsseiten und Seiten mit einem Shortcode des Plugins im Inhalt fragt der Browser seit Version 4.0 bei jedem Besuch neu ab (nicht Seiten, die Termine nur im Widget zeigen) | Seite neu laden (Strg+F5, auf dem Mac Cmd+Umschalt+R) |

Den Zwischenspeicher des Plugins leeren Sie sofort mit [WP-CLI](https://wp-cli.org/):

```bash
wp transient delete --all
```

Das löscht auch die Transients anderer Plugins; WordPress und die Plugins bauen sie bei Bedarf neu auf. Verwendet Ihre Website einen dauerhaften Objekt-Cache (Redis, Memcached), leeren Sie stattdessen diesen:

```bash
wp cache flush
```

Ohne WP-CLI warten Sie die 5 Minuten ab oder schalten den Zwischenspeicher mit dem Filter `evangtermine_cache_ttl` vorübergehend ab (siehe oben).

## Meine Auswahl im Filter geht verloren oder die Liste blättert nicht

Der Filter und die Blätterfunktion von `[et_veranstalter]` stehen in der Adresse der Seite (zum Beispiel `?eventtype=1&pageID=2`, im JSON-Modus `?et_type=1&et_page=2`). Das Plugin verwendet keine PHP-Session. Ein Cache-Plugin, das Adressen mit Parametern gleich behandelt wie die Adresse ohne Parameter, liefert dann immer dieselbe Seite aus. Stellen Sie das Cache-Plugin so ein, dass Seiten mit `?`-Parametern nicht oder getrennt zwischengespeichert werden.

## Die Suche braucht lange oder bricht ab

Die Suche beim Kalender dauert oft länger als eine normale Abfrage. Das Plugin wartet im JSON-Modus 5 Sekunden darauf, im Kompatibilitätsmodus bis zu 15. Reicht das im Kompatibilitätsmodus nicht, erhöhen Sie die Wartezeit mit dem Filter `evangtermine_http_timeout` (siehe oben).

Im JSON-Modus fragt das Plugin den Kalender höchstens 120-mal je Minute nach Daten, die noch nicht gespeichert sind (Suchen, Filter, unbekannte Termine). So können automatische Aufrufe Ihre Website nicht lahmlegen. Darüber erscheint kurz ein Hinweis; gespeicherte Termine sind nicht betroffen. Entwickler ändern den Wert mit dem Filter `evangtermine_cold_miss_limit`.

## Die Umlaute sehen falsch aus

Im JSON-Modus kann das nicht an den Einstellungen liegen: Er verwendet immer UTF-8. Im Kompatibilitätsmodus prüfen Sie die Einstellung „Zeichenkodierung“. Fast alle WordPress-Websites verwenden UTF-8.

## Mein eigenes CSS wirkt nicht

- Ist die Adresse in der Einstellung „CSS-Datei“ vollständig (mit `https://`) und im Browser erreichbar?
- Hat der Browser die Datei neu geladen? Leeren Sie den Cache des Browsers und eines Cache-Plugins.
- Sind Ihre Regeln spezifisch genug? Verwenden Sie die Container-Klassen als Vorspann, zum Beispiel `.et_teaser .et_content_row`.

Mehr dazu in [Eigenes CSS](eigenes-css.md).

## Der Mini-Kalender bleibt leer

Der Mini-Kalender wird im Browser der Besucher aufgebaut, seine Daten holt Ihr Server. Er bleibt leer, wenn

- der Host in den Einstellungen nicht zulässig ist (lokale oder private Adresse),
- Ihr Server den Kalender nicht erreicht (die Route antwortet dann mit einem Fehler),
- die REST-API Ihrer Website gesperrt ist (zum Beispiel durch ein Sicherheits-Plugin) oder
- JavaScript ausgeschaltet ist.

Öffnen Sie die Entwicklerwerkzeuge des Browsers (Taste F12), Reiter „Netzwerk“, und prüfen Sie die Abfragen an `/wp-json/evangtermine/v1/minical/`.

## Die Termine lassen sich auf AMP-Seiten nicht anklicken

AMP entfernt JavaScript aus der Seite. Auf AMP-Seiten (Plugin „AMP“) öffnen die Termin-Links von `[et_teaser]`, Widget und `[et_panels]` deshalb die Detailseite der Evangelischen Termine in einem neuen Tab, statt eines Pop-up-Fensters. Auf normalen Seiten ändert sich nichts. Termine mit eigener Seite öffnen auf AMP-Seiten diese Seite. Nicht verfügbar sind auf AMP-Seiten das Pop-up, die Schaltflächen „Teilen“ und „Drucken“, der Datumsauswahl-Kalender im Filter von `[et_veranstalter]` und der Mini-Kalender `[et_minical]`, weil sie JavaScript brauchen. Leitet das Plugin „AMP“ Smartphones auf AMP-Seiten um, können Sie das in seinen Einstellungen ausschalten („Mobile Redirect“). Setzen Sie bei einer anderen AMP-Lösung den Filter `evangtermine_is_amp` auf `true`:

```php
add_filter( 'evangtermine_is_amp', function ( $is_amp ) {
    return $is_amp || my_is_amp_page();
} );
```

## Kann ich den Kalender einer anderen Landeskirche verwenden?

Ja, wenn die Landeskirche einen eigenen Kalender-Server mit derselben Schnittstelle betreibt. Tragen Sie den Hostnamen unter „Host des Kalenderbetreibers“ ein, die bekannten Hosts stehen unter [Bekannte Kalender-Hosts](einstellungen.md#bekannte-kalender-hosts).

## Wie kann ich eine Liste ohne Suchformular anzeigen?

Verwenden Sie `[et_teaser]` statt `[et_veranstalter]`. `[et_veranstalter]` zeigt immer das Filterformular.

## Welche Vorteile haben die Veranstaltungsseiten für Suchmaschinen?

Suchmaschinen können jeden Termin auf Ihrer Website finden statt nur im Kalender. Einzelheiten und Tipps stehen unter [Suchmaschinen (SEO)](suchmaschinen.md).

## Ein Termin hat keine eigene Seite, der Link führt zum Kalender

Der Termin gehört nicht zu den „Terminen mit eigener Seite“. Die Einstellung nennt die betroffenen Seiten und Widgets und nimmt deren Termine auf Knopfdruck auf. Mehr dazu: [Welche Termine eine Seite erhalten](veranstaltungsseiten.md#welche-termine-eine-seite-erhalten).

## Die Veranstaltungsseiten melden „Seite nicht gefunden“

- Stehen die Permalinks auf „Einfach“? Wählen Sie unter „Einstellungen“ > „Permalinks“ eine andere Struktur.
- Liegt die Seite „Veranstaltung“ im Papierkorb? Stellen Sie sie wieder her.
- Speichern Sie die Permalinks einmal neu. Das hilft, wenn ein anderes Plugin die Adressregeln verändert hat.

## Datenschutz: Was wird an den Kalender gesendet?

Welche Daten Ihr Server und der Browser der Besucher an den Kalender senden, steht im Abschnitt „External service“ der `readme.txt` (auf der [Seite des Plugins bei WordPress.org](https://de.wordpress.org/plugins/evangtermine/)). Die Datenschutzerklärung des Kalenders finden Sie unter [www.evangelische-termine.de/datenschutz](https://www.evangelische-termine.de/datenschutz).

An OpenStreetMap wird nur etwas gesendet, wenn Besucher auf „Karte anzeigen“ klicken: ihre IP-Adresse, die üblichen Angaben des Browsers, die Adresse Ihrer Website und der Kartenausschnitt. Mehr dazu unter [Karte des Ortes](veranstaltungsseiten.md#karte-des-ortes).

Für Ihre eigene Datenschutzerklärung schlägt das Plugin einen Text vor, seit Version 4.0 auch mit den Veranstaltungsseiten und seit Version 4.2 mit der Karte: im Leitfaden zur Datenschutzerklärung von WordPress (unter „Einstellungen“ > „Datenschutz“).

## Wo melde ich einen Fehler?

Als [Issue auf GitHub](https://github.com/habakuk007/evangtermine/issues). Sicherheitsprobleme melden Sie bitte nicht öffentlich, sondern wie in [SECURITY.md](https://github.com/habakuk007/evangtermine/blob/master/SECURITY.md) beschrieben.
