# Einstellungen

Die Einstellungen finden Sie unter „Einstellungen“ > „Evangelische Termine“. Sie gelten für alle Shortcodes und das Widget, solange dort kein eigener Wert angegeben ist. Ein Shortcode-Attribut oder ein Widget-Feld hat immer Vorrang vor der Einstellung.

In einer Multisite-Installation hat jede Website ihre eigenen Einstellungen.

## Aufbau der Seite

![Einstellungsseite mit den drei Bereichen „Deine Termine“, „Termine auf einer Seite einfügen“ und „Anzeige anpassen“](../assets/screenshots/einstellungen.png)

Das Bild zeigt die Anrede mit „du“. Ist als Sprache der Website „Deutsch (Sie)“ eingestellt, erscheint die Seite mit „Sie“.

Oben steht, ob alles eingerichtet ist oder was noch fehlt. Darunter folgen:

1. **Ihre Termine (erforderlich):** die Veranstalter-ID. Mehr braucht das Plugin nicht.
2. **Termine auf einer Seite einfügen:** die wichtigsten [Shortcodes](shortcodes.md) zum Kopieren.
3. **Anzeige anpassen (optional):** laufende Termine, die Seite mit allen Terminen, die Karte des Ortes, RSS-Feed und Kalender.
4. **Fehlt noch eine Änderung?** Der Button „Cache leeren“ zeigt neue und geänderte Termine sofort.
5. **Für Experten:** alles andere, eingeklappt. Hier ist normalerweise nichts zu tun. Weicht ein Wert vom Standard ab, nennt die Zeile unter der Überschrift die Einstellung.

Ganz unten auf der Seite steht die Version des Plugins, nach einer Installation mit der ZIP-Datei von GitHub auch die Build-Nummer. Geben Sie diese Angaben an, wenn Sie einen Fehler melden.

## Übersicht

Für alle:

| Einstellung | Option | Standard | Zulässige Werte |
|-------------|--------|----------|-----------------|
| Veranstalter-ID | `vid` | leer | eine ID, mehrere IDs mit Komma getrennt, oder `all` zusammen mit einer Dekanats-ID |
| Dekanats-ID | `region` | leer | eine Dekanatsnummer mit drei bis sechs Ziffern, mehrere mit Komma getrennt |
| Laufende Termine | `until` | bis zum Ende anzeigen | `yes` (bis zum Ende anzeigen) oder `no` (ab dem Beginn ausblenden) |
| Seite mit allen Terminen | `evangtermine_calendar_page` | automatisch | eine veröffentlichte Seite |
| Karte des Ortes: Karte nach einem Klick anbieten | `evangtermine_map` | an | `1` (an) oder `0` (aus) |
| Karte des Ortes: Link zu Google Maps | `evangtermine_google_maps` | an | `1` (an) oder `0` (aus) |
| Veranstaltungsreihen: eine Seite für jede Reihe (seit 4.2) | `evangtermine_series` | an | `1` (an) oder `0` (aus) |
| RSS-Feed und Kalender: Links unter den Listen | `evangtermine_feed_links` | aus | `1` (an) oder `0` (aus) |

Für Experten:

| Einstellung | Option | Standard | Zulässige Werte |
|-------------|--------|----------|-----------------|
| Klick auf einen Termin | `evangtermine_popup` | am Computer im Pop-up, am Smartphone als Seite | `auto`, `always` (immer im Pop-up) oder `never` (immer als Seite) |
| Interne Termine | `evangtermine_internal_robots` | nicht in Suchmaschinen anzeigen | `noindex` oder `index` (anzeigen) |
| Statistik: Aufrufe im Pop-up an Matomo melden | `evangtermine_matomo` | aus | `1` (an) oder `0` (aus) |
| Veranstaltungsseite | `evangtermine_page_id` | die vom Plugin angelegte Seite „Veranstaltung“ | eine Seite mit dem Platzhalter `[et_detail]` |
| Veranstaltungsseite ohne Termin | `evangtermine_base_view` | die Seite anzeigen | `page` (anzeigen) oder `redirect` (zur Seite mit allen Terminen weiterleiten) |
| Termine mit eigener Seite | `evangtermine_scope` | leer, das heißt Veranstalter-ID und Dekanats-ID von oben | bis zu zehn Zeilen |
| CSS-Datei | `css` | leer | leer, eine Adresse (URL) oder `nocss` |
| Ausgabemodus | `evangtermine_mode` | JSON | `json` (JSON) oder `compat` (Kompatibilitätsmodus) |
| Zeichenkodierung | `encoding` | UTF-8 | `utf8` (UTF-8) oder `latin1` (ISO-8859-1) |
| Host des Kalenderbetreibers | `ethost` | leer, das heißt `www.evangelische-termine.de` | ein Hostname, optional mit Port |
| Protokoll | `etprotocol` | Standard (`https://`) | Standard, `https://` oder `http://` |
| Cache-Dauer der Terminlisten | `evangtermine_ttl_list` | 15 Minuten | 1 bis 1440 |
| Cache-Dauer der einzelnen Termine | `evangtermine_ttl_event` | 60 Minuten | 1 bis 1440 |

Die Namen in der Spalte „Option“ sind die Namen, unter denen WordPress die Werte speichert. Die Optionen der früheren Versionen haben aus historischen Gründen kein Präfix; die neueren beginnen mit `evangtermine_`.

## Veranstalter-ID

Die ID Ihres Veranstalters bei Evangelische Termine. Ohne ID zeigt das Plugin keine Termine, sondern eine Fehlermeldung. Das gilt auch, wenn nur eine Dekanats-ID eingetragen ist: Dann tragen Sie bei „Veranstalter-ID“ den Wert `all` ein.

Beispiel für mehrere Veranstalter: `952,988`

Unter dem Feld steht nach dem Speichern der Name zu jeder Nummer, zum Beispiel „952 – Evang.-Luth. Dekanat Weilheim“. So sehen Sie, ob die Nummer stimmt. Steht dort „Zu dieser Nummer gibt es keine Termine“, ist die Nummer falsch, oder der Veranstalter hat noch keinen Termin eingegeben. Speichern können Sie sie trotzdem. Antwortet der Kalender nicht, fehlt die Zeile; das Plugin fragt nach fünf Minuten wieder. Die Namen erscheinen für höchstens 20 Nummern.

Bei der Dekanats-ID steht ebenso der Name des Dekanats. „Der Kalender kennt diese Nummer nicht“ bedeutet dort, dass es kein Dekanat mit dieser Nummer gibt.

## Dekanats-ID

Die Nummer eines Dekanats. Es werden die Termine aller Veranstalter dieses Dekanats gezeigt. Die Liste der Nummern finden Sie im [Handbuch](https://handbuch.evangelische-termine.de/anzeige-im-internet/ausgabe-parameter) unter dem Parameter „region“. In Bayern haben die Nummern drei Ziffern, zum Beispiel `407`. Der [Kalender der Evangelischen Kirche von Westfalen](https://www.veranstaltungen-ekvw.de/service/subregions.json) hat fünfstellige Nummern für die Kirchenkreise, zum Beispiel `19022` für Bielefeld; tragen Sie dann auch den „Host des Kalenderbetreibers“ ein. Lassen Sie das Feld leer, wenn nur die Termine der eingetragenen Veranstalter erscheinen sollen.

## Laufende Termine

Mit „Bis zum Ende anzeigen“ bleibt ein Termin in der Liste, bis er zu Ende ist. Mit „Ab dem Beginn ausblenden“ verschwindet er, sobald er begonnen hat.

## Seiten der Termine

Diese Einstellungen gibt es nur im JSON-Modus: „Seite mit allen Terminen“, „Karte des Ortes“, „Veranstaltungsreihen“, „RSS-Feed und Kalender“ und im Bereich für Experten „Klick auf einen Termin“, „Interne Termine“, „Statistik“, „Veranstaltungsseite“, „Veranstaltungsseite ohne Termin“ und „Termine mit eigener Seite“. Sie sind auf der Seite [Veranstaltungsseiten](veranstaltungsseiten.md) beschrieben.

## CSS-Datei

Die Adresse einer eigenen CSS-Datei. Sie wird anstelle des Stylesheets von Evangelische Termine verwendet. Mit dem Wert `nocss` wird gar kein Stylesheet geladen, zum Beispiel wenn Ihr Theme die Gestaltung schon enthält. Mehr dazu in [Eigenes CSS](eigenes-css.md).

## Ausgabemodus

Das Plugin kennt zwei Arten, die Termine auszugeben:

- **JSON:** Das Plugin baut die Listen, Kacheln und Veranstaltungsseiten mit eigenen Vorlagen aus den Daten der Evangelischen Termine auf. Jeder Termin hat eine [eigene Seite](veranstaltungsseiten.md) auf Ihrer Website. Bilder lädt Ihr Server einmal herunter und liefert sie selbst aus.
- **Kompatibilitätsmodus (Remote-HTML, veraltet):** Das HTML des Kalenderservers wird unverändert übernommen, wie in den Versionen bis 3.6. Es gibt keine Veranstaltungsseiten. Dieser Modus entfällt mit Version 5.0.

Eine **Neuinstallation** startet im JSON-Modus. Beim **Update von 3.x auf 4.0** wechselt Ihre Website in den JSON-Modus, außer Sie haben den Kompatibilitätsmodus gespeichert oder den Hinweis auf den neuen Modus geschlossen. Einzelheiten: [Update auf 4.0](installation.md#update-von-3x-auf-40).

Für einzelne Stellen überschreiben Sie den Modus mit dem Shortcode-Attribut `mode="json"` oder `mode="compat"` und im Widget mit dem Feld „Ausgabemodus“ (global / JSON / Kompatibilität). Ein ungültiger Wert im Attribut gilt als nicht gesetzt.

## Zeichenkodierung

Nur im Kompatibilitätsmodus sichtbar; der JSON-Modus verwendet immer UTF-8. Die Kodierung Ihrer Website. Die Evangelischen Termine liefern die Daten in dieser Kodierung. UTF-8 stimmt für fast alle WordPress-Websites; ändern Sie den Wert nur, wenn Umlaute falsch angezeigt werden.

## Host des Kalenderbetreibers

Der Server, von dem die Termine geladen werden: nur der Hostname, ohne `http://` und ohne Pfad (optional mit Port, zum Beispiel `kalender.example.org:8080`). Leer bedeutet `www.evangelische-termine.de`. Einen anderen Wert brauchen Sie nur, wenn Ihre Landeskirche einen eigenen Kalender betreibt.

### Bekannte Kalender-Hosts

Diese Landeskirchen betreiben die Software „Evangelische Termine“ der Vernetzten Kirche auf eigenen Servern (geprüft am 09.12.2026: alle Hosts sind erreichbar und beantworten die Schnittstelle `veranstaltungen-php`). Tragen Sie den Wert aus der mittleren Spalte als reinen Domainnamen ein, ohne `https://` und ohne Pfad.

| Landeskirche | Host | Titel des Kalenders |
|--------------|------|---------------------|
| Evangelisch-Lutherische Kirche in Bayern (ELKB), Standard | `www.evangelische-termine.de` | Evangelische Termine – der bayerisch-evangelische Veranstaltungskalender |
| Evangelische Kirche im Rheinland (EKiR) | `termine.ekir.de` | Evangelische-Termine – der evangelische Veranstaltungskalender der EKIR |
| Evangelische Kirche Berlin-Brandenburg-schlesische Oberlausitz (EKBO) | `ekbo-termine.de` | EKBO-Termine – der evangelische Veranstaltungskalender |
| Evangelische Kirche in Hessen und Nassau (EKHN) | `termine.ekhn.de` | Veranstaltungs-Datenbank der EKHN |
| Evangelisch-Lutherische Landeskirche Sachsens (EVLKS) | `kalender.evlks.de` | Veranstaltungs-Datenbank der EVLKS |
| Evangelische Kirche von Westfalen (EKvW) | `veranstaltungen-ekvw.de` | Veranstaltungs-Datenbank der EKvW |
| Evangelisch-Lutherische Kirche in Oldenburg (ELKiO) | `termine.kirche-oldenburg.de` | Die Veranstaltungs-Datenbank – Ev.-Luth. Kirche in Oldenburg |

Die Liste ist nicht vollständig und kann sich ändern, wenn weitere Landeskirchen die Software einführen. Für Westfalen ist nur `veranstaltungen-ekvw.de` gültig; `evangelisch-in-westfalen.de/termine` ist eine eigene Website, die lediglich Daten daraus anzeigt. Die Kalender der Landeskirchen in Baden, Württemberg, Braunschweig und Mitteldeutschland und der Konföderation in Niedersachsen laufen auf anderen Systemen und funktionieren mit diesem Plugin nicht.

Aus Sicherheitsgründen gelten diese Einschränkungen:

- Der Wert darf nur aus einem Hostnamen (und optional einem Port) bestehen, ohne `http://` und ohne Pfad.
- Lokale und private Adressen werden abgelehnt: `localhost`, Namen mit der Endung `.localhost`, IP-Adressen in privaten oder reservierten Bereichen (zum Beispiel `192.168.…`, `127.0.0.1`, `169.254.…`) und Namen, die auf solche Adressen zeigen.
- Ports, die WordPress für Abrufe nicht zulässt (außer 80, 443 und 8080), werden abgelehnt.
- Bei einem ungültigen Wert zeigt die Einstellungsseite eine Fehlermeldung und behält den bisherigen Wert.

Die Prüfung wird bei jedem Abruf wiederholt. Wird ein unzulässiger Host erkannt, erscheint „Der Veranstaltungskalender ist derzeit nicht verfügbar.“ statt der Termine.

Im Kompatibilitätsmodus und bei Terminen ohne eigene Seite wird das HTML des Kalenderservers ungefiltert auf Ihrer Website ausgegeben; im JSON-Modus wird es gefiltert. Tragen Sie deshalb nur einen Host ein, dem Sie vertrauen.

## Protokoll

Das Protokoll, mit dem Ihr Server die Termine abruft. Standard ist `https://`, unabhängig davon, ob Ihre eigene Website verschlüsselt ist. Wählen Sie `http://` nur, wenn der Kalenderbetreiber kein `https://` anbietet. Die Verbindung ist dann unverschlüsselt, und beim Speichern erscheint eine Warnung.

## Cache

Das Plugin speichert die abgerufenen Termine für eine einstellbare Zeit auf Ihrer Website. Besucher warten so nicht auf den Kalenderserver, und der Kalenderserver wird geschont. Die Dauer wird in Minuten eingestellt (1 bis 1440):

- **Cache-Dauer der Terminlisten:** Standard 15 Minuten. Listen mit Eingaben von Besuchern (Filter, Suche) werden höchstens 5 Minuten gehalten.
- **Cache-Dauer der einzelnen Termine:** Standard 60 Minuten.

Diese beiden Werte gelten für die Daten, die das Plugin über die JSON-Schnittstelle abruft. Der Mini-Kalender und im Kompatibilitätsmodus auch Teaser und Widget werden immer 5 Minuten gespeichert (Filter `evangtermine_cache_ttl`, siehe [Häufige Fragen](faq.md)). „Cache leeren“ leert beides.

Fällt der Kalenderserver aus, zeigt das Plugin die zuletzt gespeicherten Daten (bis zu 7 Tage alt) weiter an.

Erkennt das Plugin ein Cache-Plugin für ganze Seiten (WP Rocket, LiteSpeed Cache, WP Super Cache, W3 Total Cache, WP Fastest Cache, Cache Enabler, SiteGround Speed Optimizer, Breeze), weist die Einstellungsseite darauf hin: Wie alt die Daten auf einer Seite höchstens sein können, ergibt sich aus der Cache-Dauer des Plugins plus der Lebensdauer des Seiten-Caches.

Nach jedem Update des Plugins leert es seinen eigenen Cache und den Seiten-Cache dieser Cache-Plugins, sobald WordPress das erste Mal wieder geladen wird, zum Beispiel beim nächsten Klick in der Verwaltung. Den Seiten-Cache leert es auch, wenn Sie eine Einstellung ändern, die die Ausgabe betrifft. Einen Cache Ihres Hosters oder eines CDN kann es nicht leeren; das erledigen Sie dort selbst.

### Cache-Diagnose und „Cache leeren“

Am Ende des Bereichs „Für Experten“ zeigt die Cache-Diagnose:

- die Anzahl der gespeicherten Einträge je Art (Terminlisten, Anzahlen, einzelne Termine, Tagesprüfungen, Auswahllisten) und ihre Größe,
- den ältesten und den neuesten Eintrag,
- Treffer und Fehlschläge seit dem letzten Zurücksetzen (ohne dauerhaften Objekt-Cache werden Treffer nur stichprobenartig gezählt und hochgerechnet; die Zähler werden alle 5 Minuten zusammengeführt),
- ob ein dauerhafter Objekt-Cache aktiv ist,
- „Cache wurde extern geleert“, wenn ein anderes Plugin oder der Server den Cache geleert hat,
- den Zeitpunkt des letzten Leerens, den letzten erfolgreichen Abruf und den letzten Fehler (HTTP-Status oder Zeitüberschreitung).

Der Knopf **Cache leeren** löscht die gespeicherten Daten des Plugins, setzt die Zähler zurück und leert den Seiten-Cache der erkannten Cache-Plugins. Danach löst das Plugin die Aktion `evangtermine_cache_cleared` aus. Das Leeren ist immer vollständig: Es erhöht eine Generationsnummer, die Teil jedes Cache-Schlüssels ist, sodass alte Einträge nie mehr gelesen werden (auch mit einem dauerhaften Objekt-Cache und bei sehr vielen Einträgen). Die gefundenen alten Einträge werden zusätzlich gelöscht, um Platz freizugeben; übrige laufen von selbst ab. Der Index der Diagnose ist auf 2000 Einträge begrenzt; wird er gekürzt, erscheint der Hinweis „Index gekürzt: mehr als 2000 Einträge“ und die Zahlen der Diagnose sind nur Näherungswerte. Der Knopf ist nur für Benutzer mit dem Recht `manage_options` verfügbar.

Ein Seiten-Cache kann die Antwort 200 einer Seite weiter ausliefern, nachdem der Termin verschoben oder gelöscht wurde, bis die gespeicherte Seite abläuft. „Cache leeren“ räumt auch das auf.
