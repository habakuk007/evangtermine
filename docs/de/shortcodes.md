# Shortcodes

Das Plugin bietet vier Shortcodes. Sie fügen sie in eine Seite oder einen Beitrag ein, im Block-Editor mit dem Block „Shortcode“.

| Shortcode | Zeigt |
|-----------|-------|
| `[et_veranstalter]` | Terminliste mit Filter- und Suchformular, Blätterfunktion und Detailansicht |
| `[et_teaser]` | Terminliste ohne Suchformular |
| `[et_panels]` | Termine als Kacheln (Panels) mit ihren Bildern |
| `[et_minical]` | Den Mini-Kalender von Evangelische Termine |

Dazu kommt der Platzhalter `[et_detail]`. Er wirkt nur auf der Seite „Veranstaltung“, die das Plugin anlegt, und zeigt dort den einzelnen Termin, siehe [Veranstaltungsseiten](veranstaltungsseiten.md#was-das-plugin-anlegt).

Alle vier Shortcodes verwenden die [Einstellungen](einstellungen.md) als Vorgabe. Mit Attributen überschreiben Sie einen Wert für diesen einen Shortcode, zum Beispiel `vid="952"`. Welche Attribute es gibt, steht in [Parameter](parameter.md).

Bitte beachten Sie:

- Ohne Veranstalter-ID (in den Einstellungen oder im Shortcode) erscheint eine Fehlermeldung statt der Termine. Ein leeres Attribut (`vid=""`) überschreibt die Einstellung ebenfalls mit „leer“.
- WordPress macht aus Attributnamen Kleinbuchstaben. Schreiben Sie deshalb `itemsperpage` (das Plugin kennt auch `itemsPerPage`).
- Die Beispiele auf dieser Seite verwenden die Veranstalter-IDs `952` und `988` und die Dekanats-ID `201` aus der Beschreibung des Plugins und aus dem Handbuch. Ersetzen Sie sie durch Ihre eigenen.

## `[et_veranstalter]`

![Terminliste mit den Filtern Monat, Suche, Kategorie, Zielgruppe und Highlights, darunter die Termine nach Monaten geordnet](../assets/screenshots/liste.png)

Die vollständige Terminliste mit Filterformular (Kategorie, Datum, Suche und weitere), Blätterfunktion und Detailansicht eines Termins. Die Auswahl der Besucher steht in der Adresse der Seite (zum Beispiel `?eventtype=1&pageID=2`, im JSON-Modus `?et_type=1&et_page=2`, siehe [Parameter](parameter.md)), ein Link auf die gefilterte Liste lässt sich also weitergeben. Der Link „Zurücksetzen“ im Filter führt zu den Vorgaben des Shortcodes zurück. Das Plugin verwendet keine PHP-Session.

```text
[et_veranstalter vid="952"]
```

Hinweise:

- Mit `region` ohne eigene Veranstalter-ID: `[et_veranstalter vid="all" region="201"]`. Die Liste enthält dann ein Feld zur Auswahl des Veranstalters.
- Verwenden Sie nur einen `[et_veranstalter]` je Seite: Filter und Blätterfunktion stehen in der Adresse der Seite und gelten damit für jede Liste auf dieser Seite.
- Im JSON-Modus führt ein Klick auf einen Termin zu seiner [Veranstaltungsseite](veranstaltungsseiten.md) oder öffnet sie im Pop-up. Alte Links mit `etID` in der Adresse werden dorthin weitergeleitet. Im Kompatibilitätsmodus erscheint die Detailansicht auf derselben Seite (Parameter `etID`); „Zurück“ führt zur Liste mit denselben Filtern und derselben Seite.
- Im JSON-Modus steht über der Liste die Zahl der Termine (Klasse `et_count`, mit `.et_count { display: none; }` blenden Sie sie aus) und unter der Liste eine Blätterfunktion mit „Zurück“ und „Weiter“.
- Blättern, Filtern, Detailansicht und „Zurück“ laden die Seite neu und springen zum Kalender (Anker `#et_calendar`), auch ohne JavaScript.

## `[et_teaser]`

![Kurze Terminliste mit Datum, Uhrzeit, Titel, Beschreibung und Ort von vier Terminen, ein Highlight hat einen goldenen Balken](../assets/screenshots/teaser.png)

Eine einfache Terminliste ohne Suchformular. Die Ausgabe wird zwischengespeichert (im JSON-Modus 15 Minuten, im Kompatibilitätsmodus 5), neue Termine erscheinen also mit etwas Verzögerung (siehe [FAQ](faq.md#neue-termine-erscheinen-im-widget-nicht-sofort)).

```text
[et_teaser vid="952,988" itemsperpage="5"]
```

Solange Sie in den Einstellungen keine eigene CSS-Datei eintragen, liefert der Teaser das Standard-Stylesheet von Evangelische Termine mit.

Im JSON-Modus führen die Links zur [Veranstaltungsseite](veranstaltungsseiten.md) des Termins, auf breiten Bildschirmen öffnet sie sich im Pop-up. Das Widget, `[et_panels]` und `[et_minical]` verhalten sich genauso.

Für Termine ohne eigene Seite gilt: Ein Klick auf einen Termin öffnet die Detailansicht in einem Pop-up auf der Seite (im JSON-Modus ein Dialog, den Esc oder „Schließen“ beendet; die Daten holt Ihr Server, nicht der Browser). In der Titelzeile des Dialogs stehen „In neuem Fenster öffnen“ und „Link kopieren“ (die Adresse der Detailseite). Mit Rechtsklick, mittlerer Maustaste oder ohne JavaScript öffnet sich die Detailseite des Kalenders in einem neuen Fenster.

## `[et_panels]`

![Sechs Termine als Kacheln mit Bild, Datum, Titel, Ort und dem Button „Details“, ein Highlight hat einen goldenen Rand](../assets/screenshots/kacheln.png)

Die Termine als Kacheln mit Bild. Die Gestaltung nutzt Bootstrap 3 (nur CSS) und Font Awesome 4.7, beides aus dem Plugin. Unter der Liste erscheint im Kompatibilitätsmodus ein Feld „Mehr laden“; wie Sie es ausblenden, steht in [Eigenes CSS](eigenes-css.md#das-feld-mehr-laden-ausblenden).

Im JSON-Modus baut das Plugin die Kacheln selbst auf: ohne Bootstrap, Font Awesome und Skripte des Kalenderservers, mit einem eigenen Stylesheet (`et_panels.css`). `itemsperpage` legt fest, wie viele Kacheln zuerst erscheinen. Gibt es weitere Termine, folgt unter den Kacheln die Schaltfläche „Weitere Veranstaltungen laden“: Sie lädt die nächsten Kacheln von Ihrer eigenen Website nach (der Browser fragt den Kalenderserver nie), setzt den Fokus auf die erste neue Kachel und kündigt die Zahl der neuen Kacheln an; nach der letzten Seite verschwindet sie. Ohne JavaScript ist die Schaltfläche ein Link auf die nächste Seite der Kacheln (`?et_page=2`), dort führt „Vorherige Termine“ zurück. Der Parameter `et_page` gilt für die ganze Seite; mehrere `[et_panels]` oder ein `[et_veranstalter]` auf derselben Seite blättern dann gemeinsam. „Details“ öffnet den Termin in einem Pop-up auf der Seite (wie beim Teaser, siehe unten); mit Rechtsklick, mittlerer Maustaste oder ohne JavaScript öffnet er sich in einem neuen Fenster. Die Bilder werden bei der ersten Ausgabe auf Ihren Server geladen (höchstens vier neue Bilder je Seitenaufruf, der Rest folgt beim nächsten Aufruf) und von dort ausgeliefert. Das Datum steht unter dem Bild. Urheber und Lizenz stehen im Pop-up und auf der Seite des Termins.

Hat ein Termin kein Bild, zeigt die Kachel im JSON-Modus das Bild des Orts. Fehlt auch das, erscheint ein Kalendersymbol in der Farbe Ihres Themes; ein eigenes Bild setzen Sie mit [CSS](eigenes-css.md#platzhalter-der-kacheln).

Alle Kacheln sind gleich groß: Jedes Bild steht vollständig in einem Quadrat, lange Titel, Untertitel und Orte enden mit „…“. Ein Klick irgendwo auf die Kachel wirkt wie ein Klick auf „Details“. Der Titel hat die Überschriften-Schrift Ihres Themes, alle anderen Texte haben dessen Textschrift.

```text
[et_panels vid="952"]
```

## `[et_minical]`

![Links der Mini-Kalender mit markierten Tagen und den Terminen des ausgewählten Tages, rechts das Pop-up mit den Angaben zu einem Termin](../assets/screenshots/kalender.png)

Der Mini-Kalender von Evangelische Termine: ein Monatskalender, in beiden Ausgabemodi gleich.

```text
[et_minical vid="952"]
```

- Während die Termine eines Monats geladen werden, dreht sich ein Ladering.
- **Kommende Tage** mit Terminen sind kräftig in der Akzentfarbe mit fetter Zahl markiert, **vergangene** blass. Heute hat einen Rahmen.
- **Mehrtägige Termine** erscheinen als durchgehendes Band, auch in den folgenden Monaten. Ein Tag mit einem weiteren Termin hebt sich darin ab.
- Fährt man mit der Maus über einen Tag, erscheinen seine Termine. Klick, Tippen oder die Eingabetaste öffnen die Liste dauerhaft; Esc, das Kreuz oder ein Klick daneben schließen sie.
- Ein Klick auf einen Termin öffnet ihn im Pop-up der Listen oder führt zu seiner [Veranstaltungsseite](veranstaltungsseiten.md). Bei einem vergangenen Termin steht dort, dass er bereits stattgefunden hat.

Der Kalender zeigt auch vergangene Termine, bis zu zwölf Monate zurück. `past="no"` schaltet sie ab; dann beginnt der Kalender mit dem heutigen Tag:

```text
[et_minical vid="952" past="no"]
```

Der Kalender zeigt bis zu 1000 Termine je Monat; `itemsperpage` kann diese Zahl nur erhöhen (höchstens 3000). Die Farben ändern Sie mit CSS, siehe [Eigenes CSS](eigenes-css.md#farben-des-mini-kalenders).

Der Mini-Kalender wird mit JavaScript aufgebaut. Der Browser des Besuchers fragt dafür nur **Ihre eigene Website** (REST-Route `/wp-json/evangtermine/v1/minical/…`); Ihr Server holt die Daten vom Host aus den Einstellungen und hält sie kurz im Zwischenspeicher. Der Server der Evangelischen Termine erfährt dadurch nicht die IP-Adresse der Besucher. Welche Server der Browser bei den einzelnen Shortcodes direkt kontaktiert (zum Beispiel Bilder), steht im Abschnitt „External service“ der `readme.txt` (auf der Seite des Plugins bei WordPress.org). Beachten Sie das in Ihrer Datenschutzerklärung.

Der Mini-Kalender funktioniert nur, wenn der Host in den Einstellungen zulässig ist (siehe [Einstellungen](einstellungen.md#host-des-kalenderbetreibers)); sonst bleibt die Fläche leer.

## Mehrere Shortcodes und Widgets

Sie können verschiedene Shortcodes auf derselben Seite und zusätzlich das Widget verwenden. Jede Ausgabe wird unabhängig abgerufen.

## Weiter

- [Parameter](parameter.md) für alle Attribute
- [Eigenes CSS](eigenes-css.md) für die Gestaltung
