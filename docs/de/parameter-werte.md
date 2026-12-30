# Werte der Parameter

Diese Seite erklärt, welche Werte die Parameter des Kalenders annehmen und was sie bedeuten. Sie fasst das [Handbuch von Evangelische Termine](https://handbuch.evangelische-termine.de/anzeige-im-internet/ausgabe-parameter) zusammen (Stand: November 2026). Welche Parameter das Plugin selbst kennt, steht in [Parameter](parameter.md). Das Plugin prüft die Werte nicht; der Kalenderserver wertet sie aus.

Mehrere Werte eines Parameters trennen Sie mit Komma (ODER). Bei `eventtype` und `tags` bedeutet ein Punkt UND, bei `eventtype` ein vorangestelltes `-` „alle außer“.

## Wer zeigt welche Termine

| Parameter | Bedeutung | Werte |
|-----------|-----------|-------|
| `vid` | Veranstalter-ID | Ihre eigene steht nach der Anmeldung im Kalender rechts oben; die eines anderen Veranstalters ganz unten auf der Detailseite eines seiner Termine. Mehrere mit Komma: `562,573,654` |
| `region` | Dekanat | Dekanatsnummer, siehe unten |
| `kk` | Kirchenkreis | einstellig, 1 bis 6 |
| `own` | Termine, die der Veranstalter von anderen übernommen hat | `all` (mit) oder `own` (nur eigene) |
| `dest` | Sichtbarkeit | `extern`, `intern` oder `all`. Als „intern“ eingegebene Termine sind über `dest=intern` oder `dest=all` öffentlich abrufbar, zeigen Sie sie nur bewusst an. |

## Kategorien, Zielgruppen und weitere Filter

| Parameter | Bedeutung | Werte |
|-----------|-----------|-------|
| `eventtype` | Kategorie | 1 Gottesdienste, 2 Gruppen und Kreise, 3 Fortbildungen, Seminare, Vorträge, 4 Konzerte, Theater, Musik, 5 Freizeiten und Reisen, 6 Ausstellungen und Kunst, 7 Feste und Feiern, 8 Sport und Spiel, 9 Sonstiges, 10 Meditation und spirituelle Angebote |
| `people` | Zielgruppe | 0 alle, 5 Kinder, 10 Jugendliche, 15 junge Erwachsene, 16 Frauen, 17 Männer, 20 Familien, 25 Erwachsene, 30 Senioren, 35 besondere Zielgruppe, 40 Konfirmanden |
| `highlight` | Hervorhebung | `all` oder `high`; siehe „Highlights“ unten |
| `person` | Ansprechperson | ID; die IDs stehen im Kalender in der Personenliste des angemeldeten Veranstalters |
| `place` | Veranstaltungsort | ID; die IDs stehen in der Ortsliste |
| `ipm` | Veranstaltungstyp (Eingabeformular) | ID des Typs |
| `cha` | Kanal | ID des Kanals |
| `tags` | Schlagworte | bis zu drei; Komma ODER, Punkt UND: `tags=musterwebsite.schulung` |
| `auswahl` | Vordefinierte Auswahl | zum Beispiel `eb` (Erwachsenenbildung, als Typ oder Kanal) |
| `lang` | Sprache | `deu`, `eng`, `fra`, `ita`, `spa`, `pol`, `zxx` (weitere) |
| `zip` | Postleitzahl des Ortes | eine oder mehrere, mit Komma |
| `q` | Suche | durchsucht Titel, Untertitel, Beschreibungen, Textfelder, Ortsname, Stadt, Personenname und Kanalbezeichnung |
| `yesno1`, `yesno2` | Typabhängige Ja/Nein-Felder | `ja` oder `nein` |
| `menue1`, `menue2` | Typabhängige Auswahlfelder | frei definierter Zahlenwert; zusammen mit `ipm` verwenden, sonst gibt es unerwünschte Treffer bei gleichen Werten |

### Barrierefreiheit (`bf`)

Angaben zum Ort: `p1` rollstuhlgeeignet, `p2` Induktionsanlage, `p3` Behinderten-WC, `p4` Behindertenparkplatz.

Angaben zur Veranstaltung: `v1` Gebärdensprache anwesend, `v2` Predigt oder Liturgie schriftlich, `v3` Leichte Sprache, `v4` Gebärdensprachdolmetscher auf Bedarf, `v5` Abholung oder Fahrdienst auf Bedarf, `v6` induktive Höranlage, `v7` FM-Anlage, `v8` Punktschrift oder Großdruck auf Anfrage, `v9` Begleitservice auf Anfrage.

### Nur bei Fortbildungen

| Parameter | Bedeutung | Werte |
|-----------|-----------|-------|
| `prof` | Berufsgruppe | 999 alle Mitarbeitenden, 20 Diakon:innen, 30 Digitalisierung, IT, Marketing, 40 Ehrenamtliche, 50 Erzieher:innen, 60 Fortbildner:innen, 70 Führungskräfte, 80 Haustechnik, Mesner:innen, Hauswirtschaft, 90 Jugendreferent:innen, 100 Jurist:innen, 110 Kirchenmusiker:innen, 120 Pfarrer:innen, 130 Religionspädagog:innen, Katechet:innen, 140 Sozialpädagog:innen, 150 Verwaltungsangestellte, 160 Sonstige |
| `topic` | Thema | 1 Gesellschaft und Geschichte, 2 Pädagogik, Psychologie, Familie, 3 Religion, Spiritualität, Philosophie, 4 Integration, Migration, 5 Kunst, Kultur, 6 Medien, Internet, 7 Naturwissenschaft, Technik, 8 Ökologie, Nachhaltigkeit, 9 Sprachen, 10 Länder, Kulturen, 11 Gesundheit, Pflege, Haushalt, Ernährung, 12 Lebenspraktische Themen, 13 Schulabschlüsse, 14 Weiterbildung, Beruf |
| `ctype` | Form | 10 Präsenz, 20 online synchron, 30 online asynchron, 40 Hybrid, 50 Blended |

## Zeitraum

| Parameter | Bedeutung | Werte |
|-----------|-----------|-------|
| `date` | ein Tag | `TT.MM.JJJJ` |
| `d`, `month` | Tag und Monat | `d` 1 bis 31 (`0` = ganzer Monat), `month` 1 bis 12 |
| `year` | ganzes Jahr | `JJJJ` |
| `start`, `end` | Zeitraum | `JJJJ-MM-TT` |
| `exp-start`, `exp-period` | Zeitraum in Tagen ab dem Abruf | `exp-start=0&exp-period=90` zeigt die nächsten 90 Tage |
| `today` | nur heutige Termine | `true` |
| `past` | vergangene Termine | 1 nur kommende (Standard), 2 auch vergangene, 3 nur vergangene |
| `until` | Ende des Anzeigezeitraums | `no`: ein Termin verschwindet sofort nach dem Beginn |

## Darstellung

| Parameter | Bedeutung |
|-----------|-----------|
| `itemsPerPage` | Termine je Seite |
| `pageID` | aktuelle Seite der Blätterfunktion |
| `encoding` | `latin1` oder `utf8`, für Seiten, die per PHP eingebettet werden |

## Gespeicherte Auswahl auf dem Kalenderserver

Der Kalenderserver speichert die Auswahl in einer Sitzung: Ein späterer Abruf ohne Parameter übernimmt die Auswahl des vorherigen. Zurücksetzen lässt sich ein Parameter mit `all` oder `none` (zum Beispiel `d=all`, `q=none`, `people=0`). Das Plugin selbst speichert keine Filter, sie stehen nur in der Adresse, siehe [Parameter](parameter.md).

## Highlights

Jeder Termin ist `low` (normal), `rhigh` (Highlight des Veranstalters, wichtig in der eigenen Gemeinde) oder `high` (regionales Highlight, auch überregional wichtig). Auf Seiten eines Veranstalters sind standardmäßig alle Termine sichtbar. Auf Dekanatsseiten zeigt der Standardfilter zuerst nur regionale Highlights. Die Gruppenadministratoren prüfen die regionalen Highlights. Der Parameter `highlight` kennt nur `all` und `high`; `highlight=rhigh` ignoriert der Kalender und liefert alle Termine (geprüft am 2026-12-13). Das Filterformular des Plugins (JSON-Modus) bietet deshalb „Regionale Highlights“ (`high`, vom Kalender gefiltert) und „Highlights des Veranstalters“ (`rhigh`, einschließlich der regionalen; das Plugin schneidet sie aus der gesamten Liste des Umfangs).

## Dekanatsnummern (`region`)

Die Nummern gelten für den Kalender in Bayern. Andere Kalender haben eigene Nummern, zum Beispiel fünfstellige in Westfalen; `https://<Host>/service/subregions.json` listet sie auf.

In Bayern besteht die Dekanatsnummer aus den ersten drei Ziffern der KRO-Nummer. `999` steht für bayernweite Termine; der Filter `region=999` liefert nur Termine mit genau dieser Zuordnung, nicht die der anderen Dekanate.

| Kirchenkreis | Dekanate |
|--------------|----------|
| Kirchenkreis 1 | 101 Ansbach, 102 Aschaffenburg, 103 Bad Neustadt, 104 Bad Windsheim, 105 Castell, 106 Dinkelsbühl, 107 Feuchtwangen, 108 Gunzenhausen, 110 Kitzingen, 111 Leutershausen, 112 Lohr am Main, 113 Markt Einersheim, 114 Rothenburg o. T., 115 Schweinfurt, 116 Uffenheim, 117 Wassertrüdingen, 118 Windsbach, 119 Würzburg |
| Kirchenkreis 2 | 201 Augsburg, 203 Kempten, 204 Memmingen, 205 Neu-Ulm, 208 Donau-Ries |
| Kirchenkreis 3 | 302 Bamberg, 304 Coburg, 305 Forchheim, 306 Hof, 307 Kronach-Ludwigsstadt, 308 Kulmbach, 310 Michelau, 311 Münchberg, 312 Naila, 314 Rügheim, 315 Selb, 316 Thurnau, 317 Wunsiedel, 318 Bayreuth |
| Kirchenkreis 4 | 401 Bad Tölz, 402 Freising, 403 Fürstenfeldbruck, 404 München, 405 Rosenheim, 406 Traunstein, 407 Weilheim |
| Kirchenkreis 5 | 501 Altdorf, 502 Erlangen, 503 Fürth, 504 Gräfenberg, 505 Hersbruck, 506 Neustadt/Aisch, 507 Nürnberg, 508 Pappenheim, 509 Schwabach, 510 Weißenburg i. Bayern |
| Kirchenkreis 6 | 602 Ingolstadt, 603 Landshut, 604 Neumarkt (Opf.), 605 Passau, 606 Regensburg, 609 Cham, Sulzbach-Rosenberg, Weiden |

Die Gruppierung nach Kirchenkreis ergibt sich aus der ersten Ziffer der Nummer (Annahme, das Handbuch nennt sie nicht). Maßgeblich ist die [Liste im Handbuch](https://handbuch.evangelische-termine.de/dekanats-nummern).
