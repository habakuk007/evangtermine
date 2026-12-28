# Eigenes CSS

Das Aussehen der Termine bestimmt ein Stylesheet. Sie haben drei Möglichkeiten.

| Einstellung „CSS-Datei“ | Wirkung |
|-------------------------|---------|
| leer | Es gilt das Stylesheet von Evangelische Termine. |
| Adresse einer CSS-Datei | Das Plugin bindet Ihre Datei ein. Sie ersetzt das Stylesheet von Evangelische Termine. |
| `nocss` | Es wird gar kein Stylesheet geladen. Das ist richtig, wenn Ihr Theme die Gestaltung schon enthält. |

## Eigene CSS-Datei einbinden

1. Legen Sie eine CSS-Datei an einer Stelle ab, die im Netz erreichbar ist, zum Beispiel in der Mediathek Ihrer Website oder im Ordner Ihres Child-Themes.
2. Tragen Sie die vollständige Adresse unter „Einstellungen“ > „Evangelische Termine“ > „CSS-Datei“ ein, zum Beispiel `https://www.example.org/wp-content/uploads/termine.css`.
3. Speichern Sie die Einstellungen.

Das Plugin bindet die Datei im Kopf jeder Seite Ihrer Website ein, nach den Stylesheets des Themes. Das Standard-Stylesheet von Evangelische Termine entfällt dann bei `[et_veranstalter]`, `[et_teaser]` und dem Widget. `[et_panels]` und `[et_minical]` bringen eigene Stylesheets mit (das der Kacheln wird auch dann geladen, wenn Sie eine eigene Datei eintragen); Ihre Datei ergänzt sie.

Die Adresse wird beim Speichern bereinigt; ungültige Zeichen werden entfernt. Das Shortcode-Attribut `css` können Sie nicht für eine Adresse verwenden, es akzeptiert nur den Wert `nocss`.

## Die Klassen

Die Elemente der Ausgabe haben Klassen und IDs, die mit `et_` beginnen. Die Container-Klassen unten stammen vom Plugin und bleiben erhalten. Alle anderen Namen liefert der Kalender.

Jede Ausgabe steckt in einem Container mit der Klasse des Moduls:

| Ausgabe von | Klasse des Containers |
|-------------|-----------------------|
| `[et_veranstalter]` | `et_veranstalter` |
| `[et_teaser]` | `et_teaser` |
| `[et_panels]` | `et_panel` |
| Widget | `et_sidebar` |
| `[et_minical]` | `et_minical`, darin `#et_minicalendar` (eine ID) |

Die Elemente innerhalb des Containers liefert der Kalender. Häufige Klassen sind `et_content_row` (eine Zeile der Liste, abwechselnd mit `et_even` und `et_odd`), `et_content_title`, `et_content_date`, `et_placename`, `et_personname` und `et_description`. Die Namen kommen von Evangelische Termine; das Plugin kann sie nicht ändern. Welche Klassen es genau gibt, sehen Sie in den Entwicklerwerkzeugen Ihres Browsers (Rechtsklick auf ein Element, „Untersuchen“).

Beispiel: die Zeilen der Liste hervorheben.

```css
.et_teaser .et_content_row {
    padding: 0.5em;
    border-bottom: 1px solid #ccc;
}
```

Das Standard-Stylesheet des Teasers blendet einige Angaben aus, zum Beispiel den Ort (`.et_city`). Im Kompatibilitätsmodus blenden Sie sie in Ihrem CSS ein (im JSON-Modus mit dem Attribut [`show_city`](parameter.md#felder-anzeigen-oder-ausblenden)):

```css
.et_teaser .et_city {
    display: inline;
}
```

## Farben im JSON-Modus

Die Listen des JSON-Modus übernehmen Schrift und Farben Ihres Themes. Die Schaltfläche „Veranstaltungen anzeigen“ sieht aus wie die anderen Schaltflächen des Themes. Die übrigen Farben sind CSS-Variablen, die Sie am Container `#et_container` ändern:

| Variable | Verwendung | Standard |
|----------|------------|----------|
| `--et-accent` | Aktuelle Seite der Blätterfunktion, Fokusrahmen, Links beim Überfahren | Farbe `primary` aus der Farbpalette des Themes, falls vorhanden (`--wp--preset--color--primary`), sonst Blau (`#0b5cad`) |
| `--et-accent-text` | Schrift auf der Akzentfarbe | Weiß |
| `--et-gold` | Highlights: Balken in der Liste, Rand der Kachel (dort am Container `.et_panel`), Kalenderblatt beim einzelnen Termin | Gold (`#ad7b00`) |
| `--et-border` | Rahmen der Felder und Schaltflächen | aus der Schriftfarbe abgeleitet |
| `--et-surface` | Hintergrund der ungeraden Zeilen, der Monatszeile und des Filters | aus der Schriftfarbe abgeleitet |
| `--et-muted` | Nebenangaben, zum Beispiel der Veranstalter | aus der Schriftfarbe abgeleitet |
| `--et-tap` | Mindestgröße der Schaltflächen und Seitenzahlen | `2.75rem` (44 px) |
| `--et-gap` | Abstände im Filter | `0.75rem` |
| `--et-radius` | Rundung der Ecken | `4px`, beim einzelnen Termin `6px` |

```css
#et_container {
    --et-accent: #6a1b7a;
}
```

Achten Sie auf den Kontrast: Die Akzentfarbe braucht zum Hintergrund mindestens 3:1, als Schriftfarbe und mit der Schrift darauf 4,5:1 (WCAG AA). Das Blau des Plugins erfüllt das auf hellem Grund; für die Farbe Ihres Themes und eigene Werte sind Sie verantwortlich. Hat Ihr Theme eine helle Farbe `primary`, setzen Sie `--et-accent` oder `--et-accent-text`. Prüfen Sie beide Werte immer zusammen. Für Besucher, die im Betriebssystem mehr Kontrast eingestellt haben, verwendet das Plugin eigene Farben (Dunkelblau mit weißer Schrift).

## Veranstaltungsseite und Pop-up

Der einzelne Termin hat ein eigenes Stylesheet (`et_event.css`), das auf der Veranstaltungsseite und im Pop-up gilt. Er verwendet dieselben Variablen, dazu `--et-line` für Trennlinien und Rahmen und `--et-note` für den Hintergrund der Hinweise. Sie ändern sie am Container `.et_event`:

```css
.et_event {
    --et-accent: #6a1b7a;
}
```

Teile blenden Sie über ihre Klasse aus, zum Beispiel die Kontaktperson mit `.et_event_contact { display: none; }`. Den Untertitel gestalten Sie mit `.et_event_subtitle`, die Kurzbeschreibung mit `.et_event_lead` (bis 80 Zeichen in einer Zeile hat sie zusätzlich `.et_event_lead_line` und ist fett; den Abstand zum Text darunter vergrößern Sie mit der Variable `--et-lead-gap`, zum Beispiel `1.5rem`), die Überschriften der Abschnitte (Ort, Kontakt) mit `.et_event .et_event_heading`.

## Farben des Mini-Kalenders

`[et_minical]` verwendet in beiden Ausgabemodi dieselben Variablen `--et-accent` und `--et-accent-text` am Container `.et_minical`, dazu `--et-past` für vergangene Tage (Standard: die Akzentfarbe, stark aufgehellt):

```css
.et_minical {
    --et-accent: #6a1b7a;
    --et-past: #eee0f1;
}
```

## Das Feld „Mehr laden“ ausblenden

Im Kompatibilitätsmodus zeigt `[et_panels]` unter den Kacheln ein Feld „Mehr laden“. Es hat die ID `load1`. (Im JSON-Modus gibt es stattdessen die Schaltfläche mit der Klasse `et_loadbutton` im Block `et_loadmore`; sie lässt sich genauso ausblenden, die Kacheln zeigen dann nur die erste Seite.) Zum Ausblenden fügen Sie in Ihr CSS ein:

```css
#load1 {
    display: none;
}
```

Wenn Sie keine eigene CSS-Datei eingebunden haben, tragen Sie die Regel in „Design“ > „Customizer“ > „Zusätzliches CSS“ ein (bei Block-Themes: „Design“ > „Editor“ > „Stile“ > „Zusätzliches CSS“).

## Hinweise

- Eine geänderte CSS-Datei sehen Besucher erst, wenn ihr Browser sie neu lädt. Der Zwischenspeicher des Plugins betrifft nur die Termine, nicht die CSS-Datei.
- Ob und von welchem Server der Browser der Besucher ein Stylesheet direkt lädt, steht im Abschnitt „External service“ der `readme.txt`. Mit einer eigenen CSS-Datei oder mit `nocss` in den Einstellungen wird das Standard-Stylesheet von Evangelische Termine nicht mehr eingebunden.

## Platzhalter der Kacheln

`[et_panels]` zeigt im JSON-Modus ein Kalendersymbol, wenn weder der Termin noch der Ort ein Bild hat. So verwenden Sie stattdessen ein eigenes Bild:

```css
.et_panel .imagecontainer .et_placeholder {
    background-image: url("/wp-content/uploads/mein-bild.jpg");
}
.et_panel .imagecontainer .et_placeholder::before {
    content: none;
}
```
