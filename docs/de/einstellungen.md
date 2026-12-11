# Einstellungen

Die Einstellungen finden Sie unter „Einstellungen“ > „Evangelische Termine“. Sie gelten für alle Shortcodes und das Widget, solange dort kein eigener Wert angegeben ist. Ein Shortcode-Attribut oder ein Widget-Feld hat immer Vorrang vor der Einstellung.

In einer Multisite-Installation hat jede Website ihre eigenen Einstellungen.

| Einstellung | Option | Standard | Zulässige Werte |
|-------------|--------|----------|-----------------|
| Ausgabemodus | `evangtermine_mode` | JSON bei einer Neuinstallation, Kompatibilitätsmodus nach einem Update | `json` (JSON) oder `compat` (Kompatibilitätsmodus) |
| Veranstalter-ID | `vid` | leer | eine ID, mehrere IDs mit Komma getrennt, oder `all` zusammen mit einer Dekanats-ID |
| Dekanats-ID | `region` | leer | eine dreistellige Dekanatsnummer, mehrere mit Komma getrennt |
| Termine bis zu ihrem Ende anzeigen | `until` | ja | `yes` (ja) oder `no` (nein) |
| CSS-Datei | `css` | leer | leer, eine Adresse (URL) oder `nocss` |
| Zeichenkodierung | `encoding` | UTF-8 | `utf8` (UTF-8) oder `latin1` (ISO-8859-1) |
| Protokoll | `etprotocol` | Standard (`https://`) | Standard, `https://` oder `http://` |
| Host des Kalenderbetreibers | `ethost` | leer, das heißt `www.evangelische-termine.de` | ein Hostname, optional mit Port |

Die Namen in der Spalte „Option“ sind die Namen, unter denen WordPress die Werte speichert. Die Optionen der früheren Versionen haben aus historischen Gründen kein Präfix; die neue Option `evangtermine_mode` hat eines.

## Ausgabemodus

Das Plugin kennt zwei Arten, die Termine auszugeben:

- **JSON (neu):** Die Listen werden aus den Daten der Evangelischen Termine mit den Vorlagen des Plugins aufgebaut. In Version 3.7.0 liefert dieser Modus noch dieselbe Ausgabe wie der Kompatibilitätsmodus; die JSON-Vorlagen folgen in späteren Versionen des 3.7-Zweigs.
- **Kompatibilitätsmodus (Remote-HTML, veraltet):** Das HTML des Kalenderservers wird unverändert übernommen, wie in den Versionen bis 3.6.

Eine **Neuinstallation** startet im JSON-Modus. Wenn Sie **von 3.6.x aktualisieren**, bleibt der Kompatibilitätsmodus eingestellt, bis Sie selbst wechseln; nach dem Update weist ein einmaliger Hinweis im Administrationsbereich darauf hin (er lässt sich schließen). Im JSON-Modus entfällt die Einstellung „Zeichenkodierung“, weil JSON immer UTF-8 ist; ihr Wert bleibt erhalten, wenn Sie zurückwechseln.

Für einzelne Stellen überschreiben Sie den Modus mit dem Shortcode-Attribut `mode="json"` oder `mode="compat"` und im Widget mit dem Feld „Ausgabemodus“ (global / JSON / Kompatibilität). Ein ungültiger Wert im Attribut gilt als nicht gesetzt.

## Veranstalter-ID

Die ID Ihres Veranstalters bei Evangelische Termine. Ohne ID zeigt das Plugin keine Termine, sondern eine Fehlermeldung. Das gilt auch, wenn nur eine Dekanats-ID eingetragen ist: Dann tragen Sie bei „Veranstalter-ID“ den Wert `all` ein.

Beispiel für mehrere Veranstalter: `952,988`

## Dekanats-ID

Die Nummer eines Dekanats. Es werden die Termine aller Veranstalter dieses Dekanats gezeigt. Die Liste der Nummern finden Sie im [Handbuch](https://handbuch.evangelische-termine.de/anzeige-im-internet/ausgabe-parameter) unter dem Parameter „region“. Lassen Sie das Feld leer, wenn nur die Termine der eingetragenen Veranstalter erscheinen sollen.

## Termine bis zu ihrem Ende anzeigen

Bei „ja“ bleibt ein Termin in der Liste, bis er zu Ende ist. Bei „nein“ verschwindet er, sobald er begonnen hat.

## CSS-Datei

Die Adresse einer eigenen CSS-Datei. Sie wird anstelle des Stylesheets von Evangelische Termine verwendet. Mit dem Wert `nocss` wird gar kein Stylesheet geladen, zum Beispiel wenn Ihr Theme die Gestaltung schon enthält. Mehr dazu in [Eigenes CSS](eigenes-css.md).

## Zeichenkodierung

Die Kodierung Ihrer Website. Die Evangelischen Termine liefern die Daten in dieser Kodierung. UTF-8 stimmt für fast alle WordPress-Websites; ändern Sie den Wert nur, wenn Umlaute falsch angezeigt werden.

## Protokoll

Das Protokoll, mit dem Ihr Server die Termine abruft. Standard ist `https://`, unabhängig davon, ob Ihre eigene Website verschlüsselt ist. Wählen Sie `http://` nur, wenn der Kalenderbetreiber kein `https://` anbietet. Die Verbindung ist dann unverschlüsselt, und beim Speichern erscheint eine Warnung.

## Host des Kalenderbetreibers

Der Server, von dem die Termine geladen werden: nur der Hostname, ohne `http://` und ohne Pfad (optional mit Port, zum Beispiel `kalender.example.org:8080`). Leer bedeutet `www.evangelische-termine.de`. Einen anderen Wert brauchen Sie nur, wenn Ihre Landeskirche einen eigenen Kalender betreibt.

### Bekannte Kalender-Hosts

Diese Landeskirchen betreiben die Software „Evangelische Termine“ der Vernetzten Kirche auf eigenen Servern (geprüft am 30.11.2026: alle Hosts sind erreichbar und beantworten die Schnittstelle `veranstaltungen-php`). Tragen Sie den Wert aus der mittleren Spalte als reinen Domainnamen ein, ohne `https://` und ohne Pfad.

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

Das HTML, das der Kalenderserver liefert, wird ungefiltert auf Ihrer Website ausgegeben. Tragen Sie deshalb nur einen Host ein, dem Sie vertrauen.
