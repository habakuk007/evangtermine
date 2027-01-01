# Veranstaltungsseiten

Seit Version 4.0 hat jeder Ihrer Termine eine eigene Seite auf Ihrer Website, zum Beispiel:

```text
https://www.example.org/veranstaltung/2026-11-23-orgelkonzert-8160643/
```

Suchmaschinen können den Termin damit auf Ihrer Website finden, und Besucher können den Link weitergeben.

![Seite einer Veranstaltung mit Bild, Datum im Kalenderblatt, Ort, Button „Zur Anmeldung“, Beschreibung und Angaben zu Eintritt, Ort und Kontakt](../assets/screenshots/veranstaltungsseite.png)

Diese Seiten gibt es nur im [JSON-Modus](einstellungen.md#ausgabemodus). Außerdem braucht WordPress „sprechende“ Permalinks: Unter „Einstellungen“ > „Permalinks“ darf nicht „Einfach“ ausgewählt sein.

## Kurze, feste Adresse

Jeder Termin hat auch eine kurze Adresse nur mit seiner Nummer, zum Beispiel für Flyer und QR-Codes:

```text
https://www.example.org/veranstaltung/8160643/
```

Sie leitet auf die vollständige Adresse weiter und bleibt gleich, wenn sich Titel oder Datum ändern. Auch ältere vollständige Adressen leiten dann auf die neue weiter. Wird ein Termin im Kalender gelöscht und neu angelegt, erhält er eine neue Nummer. Jeder Termin einer Reihe hat seine eigene Nummer.

## Was das Plugin anlegt

Das Plugin legt **eine** Seite an: „Veranstaltung“. Sie enthält den Platzhalter `[et_detail]`, an dessen Stelle der Termin erscheint.

- **Diese Seite können Sie bearbeiten.** Text vor oder nach dem Platzhalter erscheint auf jeder Veranstaltungsseite. Sie können die Seite umbenennen oder verschieben; alte Adressen werden weitergeleitet.
- **Tipp:** Wählen Sie bei „Veranstaltung“ Ihre Kalenderseite als übergeordnete Seite. Dann führen auch die Links zu allen Terminen dorthin, siehe unten. Am besten gleich nach der Installation, denn die Adressen der Termine ändern sich dadurch.
- **Die Seiten der einzelnen Termine können Sie nicht bearbeiten.** Sie stehen nicht in der Seitenübersicht von WordPress. Das Plugin erzeugt sie beim Aufruf aus den Daten der Evangelischen Termine. Änderungen nehmen Sie dort vor.

Eine andere Seite wählen Sie in den Einstellungen unter „Veranstaltungsseite“. Liegt die Seite im Papierkorb, sind die Adressen der Termine nicht erreichbar, bis Sie sie wiederherstellen. Beim Löschen des Plugins bleibt die Seite erhalten, weil sie eigenen Text enthalten kann; löschen Sie sie bei Bedarf von Hand.

### Aufruf ohne einen Termin

Manche Besucher öffnen `/veranstaltung/` direkt, zum Beispiel weil sie eine Adresse gekürzt haben. Sie sehen dann die nächsten zehn öffentlichen Termine. Das können Sie ändern:

**Eigener Inhalt:** Schreiben Sie auf der Seite „Veranstaltung“ zwischen einen öffnenden und einen schließenden Platzhalter, was Besucher sehen sollen:

```text
[et_detail]
Schön, dass Sie da sind! Das ist bei uns los:
[et_panels itemsperpage="6"]
[/et_detail]
```

- Dieser Inhalt erscheint **nur** ohne einen Termin. Auf den Seiten der Termine ist er nicht zu sehen.
- Möglich sind Texte, Bilder, Buttons und andere Shortcodes. Im Block-Editor fügen Sie `[et_detail]` und `[/et_detail]` als zwei Blöcke „Shortcode“ ein und Ihre Blöcke dazwischen. Beide Platzhalter müssen auf derselben Ebene stehen, also nicht einer davon in einer Spalte.
- Text **außerhalb** der Platzhalter erscheint weiterhin überall.
- Ohne schließenden Platzhalter, oder wenn nichts dazwischen steht, bleibt es bei der Liste.

**Weiterleitung:** Wählen Sie in den Einstellungen unter „Veranstaltungsseite ohne Termin“ die Weiterleitung. Besucher kommen dann auf die „Seite mit allen Terminen“, siehe unten. Die Seiten der Termine bleiben, wie sie sind. Die Weiterleitung hat Vorrang vor eigenen Inhalten zwischen den Platzhaltern.

### Seite mit allen Terminen

„Alle Termine anzeigen“ und „Die nächsten Veranstaltungen anzeigen“ führen zu Ihrer Seite mit der Terminliste. Das Plugin findet sie selbst: Es nimmt die übergeordnete Seite der Veranstaltungsseite, sonst die erste Seite mit `[et_veranstalter]` oder `[et_teaser]`, sonst die Startseite. Eine andere Seite wählen Sie in den Einstellungen unter „Seite mit allen Terminen“. Dort steht auch, wohin die Links gerade führen.

## Welche Termine eine Seite erhalten

Nur Termine, die zu Ihrer Website gehören. Sonst könnte jemand beliebige fremde Termine unter Ihrer Adresse anzeigen lassen. Ohne weitere Angaben gelten Veranstalter-ID und Dekanats-ID aus den Einstellungen.

Meist müssen Sie nichts weiter einstellen. Welche Termine gerade eine eigene Seite haben, steht in den Einstellungen unter „Termine mit eigener Seite“.

Zeigt eine Seite oder ein Widget auch andere Termine, nennt das Plugin dort die Stelle. Die Links dieser Termine führen wie bisher zum Kalender. Mit **Diese Termine auch aufnehmen** erhalten auch sie eine eigene Seite; die bisherigen behalten ihre. Der ganze Kalender lässt sich nicht aufnehmen.

### Selbst festlegen (für Experten)

Klappen Sie „Veranstalter und Dekanate selbst festlegen“ auf und füllen Sie die Tabelle aus (höchstens zehn Zeilen). Sie **ersetzt** die Veranstalter-ID und die Dekanats-ID von oben; tragen Sie diese deshalb auch in die Tabelle ein. Das gilt auch, wenn der Button die Tabelle ausgefüllt hat: Ändern Sie später die IDs oben, passen Sie auch die Tabelle an.

- Ein Termin erhält eine Seite, wenn **mindestens eine Zeile** auf ihn zutrifft.
- Die Werte **innerhalb einer Zeile** schränken sich gegenseitig ein.

| Zeile | Veranstalter-IDs | Dekanats-IDs | Kirchenkreise | Ergebnis |
|-------|------------------|--------------|---------------|----------|
| 1 | `952` | | | alle Termine des Veranstalters 952 |
| 2 | | `407` | | zusätzlich alle Termine des Dekanats 407 |

„Kirchenkreise“ (1 bis 6) entspricht dem Parameter `kk` der Shortcodes. Die meisten Websites brauchen das Feld nicht.

### Interne Termine

Auch Termine, die im Kalender als „intern“ erfasst sind, haben eine eigene Seite. Dort und im Pop-up steht bei Datum und Ort der Hinweis „Interner Termin“. Mit eigenem CSS blenden Sie ihn aus: `.et_event_internal { display: none; }` Suchmaschinen sollen diese Seiten nicht aufnehmen (`noindex`), und sie fehlen in der Sitemap. Das ändern Sie mit der Einstellung „Interne Termine“.

Die Seiten sind **nicht geschützt**: Wer die Adresse kennt, kann sie öffnen, so wie im Kalender von Evangelische Termine auch. Vertrauliches gehört nicht in einen Termin.

### Übernommene Termine

Termine, die Sie im Kalender von einem anderen Veranstalter [übernommen](https://handbuch.evangelische-termine.de/veranstaltungen/veranstaltungen-uebernehmen) haben, behandelt das Plugin wie Ihre eigenen: Sie haben eine eigene Seite. Unter „Veröffentlicht von“ steht zuerst der Veranstalter, der den Termin erfasst hat, danach Ihrer. Ihr Veranstalter fehlt dort, wenn die Website Termine mehrerer Veranstalter oder eines Dekanats zeigt, denn der Kalender teilt nicht mit, wer den Termin übernommen hat.

## Webformular

Hat ein Termin im Kalender ein Webformular, zum Beispiel für die Anmeldung, zeigen seine Seite und das Pop-up einen Button dazu. Die Beschriftung legen Sie im Kalender fest. Das Formular selbst öffnet sich bei den Evangelischen Terminen.

## Aufbau der Seite

![Dieselbe Veranstaltungsseite auf dem Smartphone: Datum, Ort und der Button „Zur Anmeldung“ stehen über dem Bild](../assets/screenshots/veranstaltungsseite-telefon.png)

Die Seite und das Pop-up zeigen den Termin in derselben Reihenfolge:

- **Oben** stehen Titel und Untertitel, das Datum mit einem Kalenderblatt, der Ort und das Bild mit Urheber und Lizenz. Bei einem Highlight leuchtet das Kalenderblatt golden. Auf breiten Bildschirmen fließt der Text um das Bild, auf dem Smartphone steht das Bild zwischen diesen Angaben und der Beschreibung.
- **Kurzbeschreibung:** Sie ist größer als der Text darunter. Bis 80 Zeichen in einer Zeile ist sie auch fett und wirkt wie eine kleine Überschrift.
- **Ausführliche Beschreibung** und weitere Angaben, siehe unten.
- **Weitere Termine:** Hat der Termin im Kalender mehrere Daten, stehen hier bis zu fünf kommende als Links. Vergangene erscheinen nicht. Darunter führt ein Link zur [Seite der Reihe](#seiten-der-veranstaltungsreihen).
- **Ort und Kontakt**, mit einer [Karte](#karte-des-ortes) und Links zu OpenStreetMap und Google Maps. Von dort wird nichts geladen, bevor Besucher klicken. Die Karte und den Link zu Google Maps schalten Sie in den [Einstellungen](einstellungen.md) bei „Karte des Ortes“ aus.
- **Veröffentlicht von:** der Veranstalter mit seinen Angaben aus dem Kalender.

Am Ende stehen kleine Schaltflächen:

| Schaltfläche | Wirkung |
|---|---|
| Zum Kalender hinzufügen (iCal) | lädt den Termin als Datei für den eigenen Kalender |
| Teilen | öffnet das Teilen-Menü des Geräts; nur auf Smartphones und Tablets, deren Browser es anbietet |
| Drucken | druckt den Termin; nicht auf dem Smartphone |

## Karte des Ortes

Hat der Ort im Kalender Koordinaten, steht auf der Seite und im Pop-up des Termins der Button „Karte anzeigen“. Der Text darüber sagt, dass OpenStreetMap nach dem Klick die IP-Adresse erhält.

- **Vor dem Klick** lädt der Browser nichts von OpenStreetMap.
- **Nach dem Klick** erscheint die Karte mit einer Markierung. Sie lässt sich verschieben und mit den Buttons, den Tasten `+` und `-` oder zwei Fingern vergrößern. Das Mausrad scrollt weiter die Seite.
- **Beim nächsten Termin** ist wieder ein Klick nötig: Das Plugin merkt sich die Entscheidung nicht und speichert nichts im Browser.
- **Kein Button** erscheint, wenn der Ort keine Koordinaten hat, auf AMP-Seiten, ohne JavaScript und in den Listen. Der Link zu OpenStreetMap bleibt.
- **Datenschutzerklärung:** Erwähnen Sie die Karte. Das Plugin schlägt einen Text vor, siehe [FAQ](faq.md#datenschutz-was-wird-an-den-kalender-gesendet).
- **„Die Karte konnte nicht geladen werden“:** Schränkt Ihre Website mit einer Content-Security-Policy ein, woher Bilder kommen dürfen, muss dort `https://tile.openstreetmap.org` erlaubt sein.

OpenStreetMap stellt die Karten kostenlos und ohne Garantie bereit. Einen anderen Kartenserver stellt ein [PHP-Filter](../dev/event-page-api.md#map-of-the-place) ein.

## RSS-Feed und Kalender

Besucher können allen öffentlichen Terminen folgen. Dafür gibt es zwei Adressen unterhalb der Veranstaltungsseite. Sie funktionieren immer und stehen in den [Einstellungen](einstellungen.md) bei „RSS-Feed und Kalender“ zum Kopieren:

| Adresse, zum Beispiel | Wofür |
|---|---|
| `https://www.example.org/veranstaltung/rss/` | RSS-Feed für Feedreader und andere Websites |
| `https://www.example.org/veranstaltung/ical/` | Kalender für Apple Kalender, Google Kalender, Outlook und andere |

- **Welche Termine:** die öffentlichen Termine mit eigener Seite, die nächsten 12 Monate, höchstens 300. Der Kalender enthält außerdem die Termine der letzten 30 Tage. Interne Termine sind nicht dabei.
- **Datum und Kategorien im RSS-Feed:** Das Datum eines Eintrags ist die letzte Änderung des Termins, so erscheinen neue und geänderte Termine im Feedreader oben. Wann der Termin stattfindet, steht im Titel. Die Kategorien des Termins (zum Beispiel „Gottesdienste“) stehen ebenfalls im Feed, damit Feedreader danach filtern können.
- **Bilder im RSS-Feed:** Hat ein Termin ein eigenes Bild, enthält der Eintrag einen Link darauf, mit Bildnachweis im Text. Das Bild liegt auf Ihrer Website. Bei vielen neuen Terminen kommen die Bilder nach und nach dazu, höchstens vier pro Abruf.
- **Termine ohne Endzeit:** Der Kalender enthält nur den Beginn. Manche Kalender-Apps, zum Beispiel Outlook, zeigen dann eine Stunde an.
- **Links unter den Listen:** Sie sind ausgeschaltet. Mit der Einstellung „RSS-Feed und Kalender“ erscheinen unter `[et_veranstalter]` und `[et_panels]` drei Links: „RSS-Feed“, „Kalender abonnieren“ und „Kalenderdatei herunterladen“.
- **Abonnieren oder herunterladen:** Ein abonnierter Kalender aktualisiert sich von selbst. Wie oft, bestimmt die Kalender-App, bei Google kann es einen Tag dauern. Die Datei enthält nur den heutigen Stand.
- **Google Kalender:** Dort fügt man die Adresse am Computer unter „Weitere Kalender“ > „Per URL“ ein.
- **Aktualität:** Das Plugin holt die Termine höchstens einmal pro Stunde vom Kalender, auch bei vielen Abonnenten. „Cache leeren“ holt sie sofort neu.

Suchmaschinen nehmen beide Adressen nicht auf. Feedreader finden den RSS-Feed auch über die Seite mit allen Terminen.

## Welche Angaben erscheinen

Je nach Eingabemaske hat ein Termin im Kalender weitere Felder. Seine Seite und das Pop-up ordnen sie so:

| Stelle | Felder, zum Beispiel |
|---|---|
| nach der Beschreibung | Mitwirkende, Referent:innen, Prediger/in, aufgeführte Werke |
| „Gut zu wissen“ | Eintritt, Kosten, Ausweichtermin, familienfreundlich, Altersgruppe; ein Ticketshop als Button |
| „Weitere Angaben“ | alle Felder, die das Plugin nicht kennt, auch Ihre eigenen |
| „Ort“ | Treffpunkt / Wegbeschreibung |
| „Kontakt“ | Verantwortlich, Pfarramt mit Telefon und E-Mail-Adresse |
| klein am Ende | Kategorie, Zielgruppe, Bereich, Region |

Nicht gezeigt werden Angaben für die Arbeit im Kalender (Handlungsfeld, Art der Veröffentlichung, Öffentlich oder Intern), „keine Angabe“, die Zielgruppen „Alle“ und „Alle Zielgruppen“ und Wiederholungen. Bei „familienfreundlich“, „Bergbahn“ und „Orgelreiseweg“ erscheint nur ein „Ja“.

Liegt ein Termin auf einem Sonntag, steht beim Datum dessen Name im Kirchenjahr, zum Beispiel „7. Sonntag nach Trinitatis“. Das gilt im JSON-Modus auch für Listen und Kacheln und in beiden Modi für die Tagesliste von `[et_minical]`, nicht aber für Termine über mehrere Tage. Der Name kommt aus den Evangelischen Terminen. Mit eigenem CSS blenden Sie ihn aus: `.et_sunday, .et_event_sunday, .et_minical_sunday { display: none; }`

## Pop-up

Ein Klick auf einen Termin öffnet ihn auf breiten Bildschirmen in einem Pop-up über der Liste. Auf dem Smartphone öffnet sich die Seite des Termins. Das ändern Sie mit der Einstellung „Klick auf einen Termin“:

| Wert | Wirkung |
|------|---------|
| Am Computer im Pop-up, am Smartphone als Seite (Standard) | Pop-up ab etwa 768 Pixel Breite, sonst die Seite |
| Immer im Pop-up | Pop-up auf jedem Gerät |
| Immer als Seite | Immer die Seite |

Die Adresszeile zeigt bei geöffnetem Pop-up die Adresse des Termins, und die Zurück-Taste schließt es. In der Titelzeile stehen „Als eigene Seite öffnen“ und „Link kopieren“. Rechtsklick und mittlere Maustaste öffnen wie gewohnt die Seite. Termine ohne eigene Seite öffnen auch auf dem Smartphone im Pop-up. Bei „Immer als Seite“ führt ihr Link direkt zum Kalender; der Browser der Besucher ruft dann den Kalenderserver auf.

## Seiten der Veranstaltungsreihen

Seit Version 4.2 hat auch jede Veranstaltungsreihe eine eigene Seite mit allen Terminen, zum Beispiel `/veranstaltung/reihe/stammtisch-3123-2567671/`. Beschreibung, Bild und Kontakt stehen dort einmal. Darunter folgen die kommenden Termine mit ihrem Ort. Die Termine der letzten zwölf Monate sind eingeklappt. Die Seite und das Pop-up eines Termins verlinken die Reihe.

**Was eine Reihe ist:** eine Veranstaltung, die im Kalender mindestens zwei Termine hat. Bekommt ein einzelner Termin einen anderen Ort oder fällt er aus, trennt der Kalender ihn ab. Das Plugin ordnet ihn der Reihe wieder zu, wenn Veranstalter und Titel gleich sind. „entfällt:“ oder „abgesagt:“ vor dem Titel stört dabei nicht; die Liste zeigt es am Termin an. Ändern Sie den Titel eines abgetrennten Termins sonst nicht, damit er in der Reihe bleibt.

Nicht zu einer Reihe gehören Veranstaltungen, die einzeln eingegeben wurden, auch wenn sie gleich heißen. Gleichnamige Reihen verschiedener Veranstalter haben getrennte Seiten. Auf einer Seite stehen nur die Termine, die [zu Ihrer Website gehören](#welche-termine-eine-seite-erhalten).

| Fall | Was Besucher sehen |
|------|--------------------|
| Kein kommender Termin mehr | die Seite mit einem Hinweis, bis der letzte Termin zwölf Monate her ist |
| Nur noch ein Termin | Weiterleitung auf die Seite dieses Termins |
| Titel geändert, andere Nummer der Reihe | Weiterleitung auf die aktuelle Adresse |
| Kein Termin mehr oder unbekannte Adresse | „Seite nicht gefunden“ |

Reihen, die nur aus [internen Terminen](#interne-termine) bestehen, werden Suchmaschinen wie diese nicht angeboten. Ein interner Termin in einer öffentlichen Reihe erscheint dort nicht.

Wenn Sie keine Seiten für Reihen möchten, schalten Sie die [Einstellung](einstellungen.md) „Veranstaltungsreihen“ aus. Die Links und die Einträge in der Sitemap verschwinden dann, und die Adressen melden „Seite nicht gefunden“.

## Vergangene, verschobene und gelöschte Termine

| Fall | Was Besucher sehen |
|------|--------------------|
| Der Termin ist vorbei | die Seite mit einem Hinweis |
| Titel oder Datum wurde geändert | Weiterleitung auf die neue Adresse |
| Der Termin wurde gelöscht oder gesperrt | einen Hinweis und den Link „Alle Termine anzeigen“ |
| Der Termin gehört nicht zu Ihrer Website | „Seite nicht gefunden“ |
| Der Kalenderserver ist nicht erreichbar | die zuletzt gespeicherte Fassung, sonst einen Hinweis |
| Sehr viele Aufrufe in einer Minute | gespeicherte Termine wie immer, sonst kurz einen Hinweis, siehe [FAQ](faq.md#die-suche-braucht-lange-oder-bricht-ab) |

## Suchmaschinen

Jede Veranstaltungsseite hat einen eigenen Titel, eine Beschreibung, Angaben für die Vorschau in sozialen Netzwerken und strukturierte Daten für Veranstaltungen (schema.org). Die Kontaktperson steht nicht in den strukturierten Daten. Die kommenden Termine stehen in der Sitemap Ihrer Website; das Plugin erneuert sie im Hintergrund etwa alle sechs Stunden.

Mit Yoast SEO und Rank Math laufen die Angaben über das SEO-Plugin. Mit einem anderen SEO-Plugin funktionieren die Seiten, werden Suchmaschinen aber nicht angeboten.

Welche Vorteile das bringt, was Sie selbst beitragen können und wo die Grenzen liegen, steht unter [Suchmaschinen (SEO)](suchmaschinen.md).

## Statistik mit Matomo und anderen Diensten

Veranstaltungsseiten sind normale Seiten Ihres Themes; Ihre Statistik zählt sie ohne weiteres Zutun. Das Pop-up lädt keine neue Seite, deshalb zählt eine Statistik es nicht von selbst.

**Matomo:** Schalten Sie unter „Einstellungen“ > „Evangelische Termine“ > „Für Experten“ die Einstellung „Aufrufe im Pop-up an Matomo melden“ ein. Matomo zählt dann jeden Termin mit eigener Seite, der im Pop-up geöffnet wird, unter seiner Adresse. Termine ohne eigene Seite zählt es dort nicht. Die Einstellung lädt kein Matomo: Ist es auf einer Seite nicht vorhanden, passiert nichts. Eine Einwilligung oder ein Widerspruch, den Matomo beachtet, gilt auch hier. Entfernen Sie ein eigenes Skript und einen Auslöser im Tag Manager, die dasselbe tun, sonst zählt jeder Aufruf doppelt.

**Andere Dienste:** Das Pop-up löst das Ereignis `evangtermine:pageview` aus, das Sie mit einem eigenen Skript weitergeben können. Beispiel für den Google Tag Manager:

```js
document.addEventListener( 'evangtermine:pageview', function ( event ) {
    // Beim Schließen wird die Liste gemeldet; sie ist schon gezählt.
    if ( 'open' === event.detail.type ) {
        window.dataLayer = window.dataLayer || [];
        window.dataLayer.push( {
            event: 'evangtermine_termin',
            termin_url: event.detail.url,
            termin_titel: event.detail.title
        } );
    }
} );
```

`event.detail` enthält `url`, `title` (ohne den Namen der Website), `id` und `type` (`open` oder `close`). Manche Dienste erkennen den Wechsel der Adresse selbst; prüfen Sie, dass kein Aufruf doppelt gezählt wird. Suchbegriffe der Besucher stehen im Parameter `et_q` der Adresse; tragen Sie ihn in Matomo als Suchparameter ein, wenn Sie die Suche auswerten möchten.

## Zurück zur bisherigen Ausgabe

Stellen Sie den [Ausgabemodus](einstellungen.md#ausgabemodus) auf „Kompatibilitätsmodus“. Die Listen sehen dann aus wie in 3.x, und die Adressen der Veranstaltungsseiten sind nicht mehr erreichbar. Der Kompatibilitätsmodus entfällt mit Version 5.0.
