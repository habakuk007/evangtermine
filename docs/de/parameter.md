# Parameter

Diese Seite listet die Parameter, die das Plugin kennt. Was die Werte bedeuten (zum Beispiel welche Nummer welche Kategorie oder Zielgruppe ist), steht in [Werte der Parameter](parameter-werte.md) und im [Handbuch von Evangelische Termine](https://handbuch.evangelische-termine.de/anzeige-im-internet/ausgabe-parameter).

Die Angaben auf dieser Seite wurden gegen den Code des Plugins geprüft (Version 3.5; laut Änderungsprotokoll haben sich die Parameter bis Version 3.6.1 nicht geändert; das Attribut `filters` und die `et_`-Parameter des JSON-Modus gibt es seit Version 3.7.0). Seit Version 3.8.0 gibt es `past` für `[et_minical]`, `show_organiser`, `show_city`, `show_person`, `compact` und den Filter `organiser`; `filters` legt seitdem auch die Reihenfolge der Felder fest, und Felder ohne Auswahlmöglichkeit entfallen.. Wie der Kalenderserver einen Wert auswertet, entscheidet der Server.

## Shortcode-Attribute

Diese Attribute gelten, wo nichts anderes steht, für alle vier Shortcodes: `[et_veranstalter]`, `[et_teaser]`, `[et_panels]` und `[et_minical]`. Das Plugin nimmt die Attribute des Shortcodes, ergänzt sie um die [Einstellungen](einstellungen.md) und die Standardwerte aus der Tabelle und sendet sie an den Kalender. Ein Attribut überschreibt die Einstellung.

| Attribut | Bedeutung | Standard | Beispiel |
|----------|-----------|----------|----------|
| `vid` | Veranstalter-ID; mehrere IDs mit Komma getrennt; `all` zusammen mit `region` | Einstellung „Veranstalter-ID“ | `vid="952,988"` |
| `region` | Dekanats-Nummer (drei bis sechs Ziffern); mehrere mit Komma getrennt | Einstellung „Dekanats-ID“ | `region="201"` |
| `eventtype` | Kategorie; ein vorangestelltes `-` schließt sie aus; mehrere mit Komma getrennt | leer | `eventtype="-1"` |
| `highlight` | `all` (alle Termine) oder `high` (nur Highlights) | `all` | `highlight="high"` |
| `people` | Zielgruppen; mehrere mit Komma getrennt | `0` (alle) | `people="5"` |
| `person` | Ansprechpartner; mehrere mit Komma getrennt; `all` setzt zurück | nicht gesetzt | `person="574,568"` |
| `place` | Veranstaltungsorte; mehrere mit Komma getrennt; `all` setzt zurück | `all` | `place="45,32"` |
| `ipm` | Veranstaltungstypen (Eingabemasken); mehrere mit Komma getrennt | `all` | `ipm="60"` |
| `cha` | Kanäle; mehrere mit Komma getrennt | `all` | `cha="2"` |
| `itemsperpage` | Anzahl der Termine je Seite. Bei `[et_veranstalter]` sind 5, 10, 20, 30, 40, 50 und 100 vorgesehen. `[et_minical]` zeigt immer mindestens 1000 je Monat | `20` | `itemsperpage="5"` |
| `dest` | `extern` (öffentliche Termine), `intern` oder `all` | `extern` | `dest="all"` |
| `until` | `yes`: Termin bis zu seinem Ende anzeigen; `no`: nur bis zum Beginn | Einstellung „Termine bis zu ihrem Ende anzeigen“ (`yes`) | `until="no"` |
| `q` | Suchbegriffe, durch Leerzeichen getrennt (nicht durch Komma); durchsucht unter anderem Titel, Beschreibung, Ort und Person | leer | `q="Senioren Konzert"` |
| `past` | Nur `[et_minical]`: `no` blendet vergangene Termine aus. Bei den anderen Shortcodes gelten die Werte des Kalenders (siehe [Parameterwerte](parameter-werte.md)) | vergangene Termine sichtbar | `past="no"` |
| `mode` | Ausgabemodus nur für diesen Shortcode: `json` oder `compat` (siehe [Ausgabemodus](einstellungen.md#ausgabemodus)). Wird nicht an den Kalender gesendet | Einstellung „Ausgabemodus“ | `mode="compat"` |
| `show_organiser` | Veranstalter an jedem Termin: `auto` (nur wenn sich die Veranstalter auf der angezeigten Seite unterscheiden), `show` oder `hide`. Nur Listen im JSON-Modus, siehe [Felder anzeigen oder ausblenden](#felder-anzeigen-oder-ausblenden) | `auto` | `show_organiser="show"` |
| `show_city` | Ort (Stadt) an jedem Termin: `auto`, `show` oder `hide`. Nur Listen im JSON-Modus | `auto` | `show_city="hide"` |
| `show_person` | Ansprechpartner an jedem Termin: `show` oder `hide`. Nur Listen im JSON-Modus | `hide` | `show_person="show"` |
| `compact` | `1`: kompakte Liste mit kleinerer Schrift, ohne Beschreibung und, wo der Platz reicht, mit einer Zeile je Termin. Nur Listen im JSON-Modus, siehe [Felder anzeigen oder ausblenden](#felder-anzeigen-oder-ausblenden) | aus | `compact="1"` |
| `auswahl` | Vordefinierte Auswahl; `eb` zeigt die Termine der Erwachsenenbildung in Bayern (Veranstaltungstyp oder Kanal „Erwachsenenbildung“) | nicht gesetzt | `auswahl="eb"` |

Beispiel mit mehreren Attributen:

```text
[et_teaser vid="952,988" eventtype="1" highlight="high" itemsperpage="5"]
```

### Felder anzeigen oder ausblenden

`show_organiser`, `show_city` und `show_person` gelten im JSON-Modus für `[et_veranstalter]`, `[et_teaser]` und das Widget (seit Version 3.8.0). Mit `auto` fehlt die Angabe, wenn sie bei allen Terminen der angezeigten Seite gleich ist; Termine ohne Ort zählen dabei nicht mit. Was nicht angezeigt wird, steht auch nicht im HTML. Verwechseln Sie `show_person` nicht mit `person`: `person` wählt Termine nach dem Ansprechpartner aus.

```text
[et_teaser vid="952,988" show_organiser="show" show_city="hide"]
```

`compact="1"` (seit Version 3.8.0) macht die Listen des JSON-Modus kompakt, gedacht für Seitenleisten und kurze Listen „Nächste Termine“. Datum, Uhrzeit, Titel, Untertitel und Ort bleiben, die Beschreibung fehlt. Der Container der Liste hat dann die Klasse `et_compact`. Mit einer eigenen CSS-Datei (oder `nocss` in den Einstellungen) fehlt nur die Beschreibung; die Gestaltung bestimmt dann Ihr CSS.

```text
[et_teaser vid="952" itemsperpage="5" compact="1"]
```

### Weitere Parameter des Kalenders

Das Plugin gibt **jedes andere** Attribut eines Shortcodes unverändert an den Kalender weiter. Sie können deshalb auch Parameter verwenden, die die Tabelle nicht aufführt, zum Beispiel `kk`, `bf`, `tags`, `lang`, `prof`, `topic`, `ctype`, `d`, `month`, `year` oder `date`. Sie sind im Handbuch beschrieben. Das Plugin prüft sie nicht; ob ein Modul (Liste, Teaser, Panels, Mini-Kalender) sie berücksichtigt, bestimmt der Kalender. Schreiben Sie die Namen klein, weil WordPress Attributnamen in Kleinbuchstaben umwandelt (`itemsPerPage` wird vom Plugin erkannt, `pageID` nicht).

```text
[et_teaser vid="952" lang="deu" itemsperpage="5"]
```

## Widget

Das Widget hat ein Formular mit festen Feldern. Welche Felder es gibt, steht in [Widget](widget.md). Sie entsprechen den Attributen `vid`, `region`, `eventtype`, `highlight`, `place`, `ipm`, `auswahl`, `cha`, `itemsperpage` (im Formular `itemsPerPage`), `dest`, `until`, `q`, `mode`, `show_organiser`, `show_city`, `show_person` und `compact`. `people` und `person` gibt es im Widget nur über das Feld „Weitere Parameter“ (`additionalParameters`), das eine Zeichenkette der Form `param1=wert1&param2=wert2` annimmt.

## Parameter in der Adresse der Seite (`[et_veranstalter]`)

`[et_veranstalter]` liest diese Parameter aus der Adresse der Seite (GET) und aus abgeschickten Formularen (POST). Sie kommen aus den Links und dem Formular der Terminliste selbst; Sie müssen sie nicht von Hand schreiben.

| Parameter | Bedeutung |
|-----------|-----------|
| `vid`, `region`, `eventtype`, `highlight`, `people`, `aid`, `date` | Werte des Filterformulars, sie ersetzen die Werte des Shortcodes |
| `itemsPerPage` | Termine je Seite (ganze Zahl) |
| `pageID` | Aktuelle Seite der Blätterfunktion (ganze Zahl) |
| `et_q` | Suchbegriff aus dem Suchformular; hat Vorrang vor `q` |
| `q` | Suchbegriff aus den Links der Terminliste (zum Beispiel „nächste Seite“) |
| `etID` | Die Detailansicht des Termins mit dieser ID anzeigen (ganze Zahl) |
| `reset` | `reset=1` ignoriert die übrigen Werte aus der Adresse und kehrt zu den Vorgaben des Shortcodes zurück |

Alle anderen Parameter in der Adresse der Seite werden nicht an den Kalender weitergegeben. Zusätzliche Parameter setzen Sie über Attribute des Shortcodes.

Die Parameter `place`, `person`, `ipm`, `cha`, `until` und `dest` kommen nicht aus der Adresse, sie sind nur über Attribute oder Einstellungen einstellbar.

### Im JSON-Modus: Filter der Besucher (`et_`-Parameter)

Im JSON-Modus gilt für `[et_veranstalter]` etwas anderes: **Besucher können den Umfang nie ändern.** `vid`, `region`, `kk`, `own`, `dest`, `auswahl`, die Vorfilter (`ipm`, `cha`, `tags`, `itemsPerPage` und weitere) und alle übrigen Parameter aus der Adresse werden ignoriert. Nur die Filter, die der Shortcode im Attribut `filters` freigibt, werden aus der Adresse gelesen, geprüft (ein ungültiger Wert wird verworfen) und an den Kalender gesendet. Ihre Namen beginnen mit `et_`, weil `date`, `year`, `month` und `q` von WordPress selbst verwendet werden.

```text
[et_veranstalter vid="952,953" filters="organiser,month,type,q"]
```

`filters` legt fest, welche Felder das Formular zeigt und in welcher Reihenfolge. Unbekannte Namen werden ignoriert. Ohne das Attribut gelten die ersten sechs Filter der Tabelle, ausgenommen die, die der Shortcode selbst festlegt (mit `eventtype="5"` im Shortcode gibt es keinen Kategorie-Filter, Besucher können die Vorgabe nicht aufweiten); `filters="none"` blendet das Formular aus. Wer ein Attribut als Vorgabe setzen und den Filter trotzdem anbieten will, nennt ihn in `filters`.

Felder ohne Auswahl erscheinen nicht: Kategorie, Zielgruppe und Ort brauchen mindestens zwei verschiedene Werte in den Terminen des Shortcodes, „Highlights“ mindestens ein Highlight, „Veranstalter“ mindestens zwei Veranstalter. Ein Filter, der gerade verwendet wird, behält sein Feld. Bleibt kein Feld übrig, entfällt das Formular. Das Plugin prüft das nur bei höchstens 300 Terminen; bei mehr Terminen zeigt es alle Felder. Das Feld „Veranstalter“ gibt es dann nur, wenn `vid` mehrere Nummern nennt (`vid="952,953"`), und es enthält die Veranstalter der nächsten 300 Termine. Ein Link mit einem Veranstalter, der nicht (mehr) zum Umfang gehört, zeigt die Liste ohne diesen Filter.

| Filter (`filters=`) | Parameter in der Adresse | Wert |
|---------------------|--------------------------|------|
| `month` (Standard) | `et_month` | Monat der Liste des Kalenders, `M.JJ` (`11.26`) |
| `q` (Standard) | `et_q` | Suchbegriff, höchstens 100 Zeichen |
| `eventtype` oder `type` (Standard) | `et_type` | Nummer der Kategorie |
| `people` (Standard) | `et_people` | Nummer der Zielgruppe |
| `highlight` (Standard) | `et_highlight` | `high`: regionale Highlights, `rhigh`: Highlights des Veranstalters (einschließlich der regionalen) |
| `organiser` (Standard) | `et_organiser` | Nummer eines Veranstalters aus dem Umfang des Shortcodes; jeder andere Wert wird verworfen |
| `place` | `et_place` | ID des Ortes (die Orte stammen aus den Terminen des Umfangs) |
| `bf` | `et_bf[]` | Barrierefreiheit: `p1` bis `p4`, `v1` bis `v9` |
| `lang` | `et_lang` | `deu`, `eng`, `fra`, `ita`, `spa`, `pol`, `zxx` |
| `zip` | `et_zip` | Postleitzahl(en), mit Komma |
| `daterange` | `et_start`, `et_end` | `JJJJ-MM-TT` |
| `today` | `et_today` | `1`: nur heute |
| `past` | `et_past` | `2`: auch vergangene, `3`: nur vergangene |
| `education` | `et_prof`, `et_topic`, `et_ctype` | Berufsgruppe, Thema, Form (Fortbildungen) |
| `channel` | `et_channel` | Nummer des Kanals (nur bei genau einem Veranstalter) |

Die Seite der Blätterfunktion steht in `et_page`. Die Parameter des 3.x-Formulars (`date`, `eventtype`, `people`, `highlight`, `q`, `pageID`) werden mit einer dauerhaften Weiterleitung (301) auf die neuen Namen umgeleitet; `vid`, `region`, `itemsPerPage` und andere Umfangswerte entfallen dabei. Eine Seite mit aktivem Filter oder Suchbegriff bekommt `noindex, follow`, das Blättern ohne Filter bleibt indexierbar. Im Kompatibilitätsmodus ändert sich nichts.

## Interne Parameter

Diese Werte setzt das Plugin selbst. Sie sind keine Parameter für Seitenautoren:

| Parameter | Bedeutung |
|-----------|-----------|
| `aid` | Wird vom Plugin leer vorbelegt und ist im Handbuch nicht beschrieben. Nicht verwenden. |
| `css` | Das Plugin sendet standardmäßig `nocss`; bei `[et_teaser]` ohne eigene CSS-Datei wird der Parameter weggelassen. Als Attribut ist nur der Wert `nocss` erlaubt, jeder andere Wert wird verworfen. Eine eigene CSS-Datei tragen Sie in den Einstellungen ein, siehe [Eigenes CSS](eigenes-css.md). |
| `encoding` | Stammt aus der Einstellung „Zeichenkodierung“. Ändern Sie sie dort, nicht im Shortcode. |
| `tpl` | Wählt das Teaser-Template (1 für `[et_teaser]`, 2 für das Widget). |
| `title` | Nur die Überschrift des Widgets; wird nicht an den Kalender gesendet. |
| `additionalParameters` | Das Feld „Weitere Parameter“ des Widgets, siehe oben. |
| `pageID` | Als Attribut nicht sinnvoll (WordPress schreibt den Namen klein); die Seite der Blätterfunktion steht in der Adresse. |
