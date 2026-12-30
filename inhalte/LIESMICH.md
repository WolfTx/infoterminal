# Inhalte pflegen

Alles, was Gäste am Terminal und am Handy lesen, steht in diesem Ordner, jeweils auf Deutsch,
Italienisch und Englisch. Ausgenommen sind die Live-Daten (Wetter, Abfahrten, Verkehr,
Veranstaltungen der Region); die holt der Server selbst.

**Was das Personal selbst ändert, steht nicht hier:** Den Hinweis des Hauses und eigene Termine
pflegt das Hotel im Browser unter `/verwaltung/`, Name und Passwort des WLANs unter
`/verwaltung/wlan`. Solange dort nichts eingetragen ist, schickt das Terminal die Gäste an die
Rezeption.

## Welche Datei wofür

| Datei | Seite |
|---|---|
| `haus.yaml` | Unser Haus: Frühstück, Restaurant, Rezeption, WLAN, Parken … |
| `zimmer.yaml` | Zimmer, Appartements, Almhaus |
| `touren/<name>.yaml` + `.gpx` | Wandern und Radfahren, je Tour ein Paar |
| `sehenswertes.yaml` | Sehenswürdigkeiten |
| `guestpass.yaml` | Vinschgau Guest Pass |
| `fahrplaene.yaml` | Haltestellen, letzte Busse, Hinweise zu Bus und Bahn, Seilbahn, Sessellift |
| `verkehr.yaml` | Wichtige Nummern, Panne und Unfall |
| `partner.yaml` | Alpenstudio, Reiterhof |
| `fernsehen.yaml` | Begleittexte zum Fernsehen |
| `wetter.yaml` | Begleittexte zu Webcam und Lawinenbericht, die Webcams der Umgebung |
| `nur-terminal.yaml` | nur am Bildschirm im Haus, nie auf den Handy-Seiten; beim WLAN nur der Text |
| `recht.yaml` | Impressum, Datenschutz, Datenquellen |
| `bilder.yaml` + `bilder/` | alle Fotos mit Bildbeschreibung, Urheber und Rechten |

## Etwas ändern

1. Datei öffnen und den Text in **allen drei Sprachen** ändern. Fehlt eine, bricht der Bau ab.
2. Prüfen: `cd web && npm run inhalte:pruefen`
   (nur eine Datei: `npm run inhalte:pruefen -- haus.yaml`)
3. Bauen: `werkzeuge/bauen.sh`. Das Terminal sieht alle zehn Minuten nach und übernimmt die
   Änderung von selbst, sobald niemand davorsteht.

Das Prüfskript meldet Tippfehler in Feldnamen, fehlende Übersetzungen und Bilder, Touren, deren
Angaben nicht zur Linie passen, und Wörter, die das Haus nicht verwendet. Die erlaubten Felder
stehen mit Erklärung in [content-schema.mjs](../web/scripts/content-schema.mjs).

## Regeln

- **Das Haus ist ein Beispiel.** Berghotel Muster, seine Zimmer, Preise und Partner sind erfunden. Touren,
  Sehenswertes, Fahrpläne und Guest Pass beschreiben das echte Martelltal, dort gilt die nächste Regel.
- **Nur, was belegt ist.** Jeder Eintrag nennt unter `quellen`, woher die Angabe stammt.
  Was das Hotel noch bestätigen muss, bekommt `stand: offen` und die Frage unter `intern`.
  Beides sehen Gäste nicht. Alle offenen Fragen auf einmal: `cd web && npm run inhalte:offen`
- **`tipp` bleibt leer,** bis das Hotel einen Tipp geliefert hat. Nichts erfinden.
- Gäste werden gesiezt: „Sie“, „Lei“. Kurze Sätze, keine Werbesprache.
- **Namen je Sprache,** wo Orte, Haltestellen, Hütten oder Adressen verschieden heißen:
  `name: { de: Lyfialm, it: Malga Lyfi, en: Lyfialm }`, nie beide mit Schrägstrich in einem Feld.
  Auf Englisch gilt im Tal der deutsche Name. Haltestellen heißen wie im Fahrplan und an der Tafel:
  Der Ort ist auf Italienisch Ganda, die Haltestelle Gand.
- **Koordinaten genau setzen.** Nach ihnen richtet sich nicht nur die Karte: Findet eine Veranstaltung der
  Region höchstens 100 m neben einer Einkehr, einer Bergbahn, einer Kirche, einer Burg, einem Museum oder dem
  Biathlonzentrum statt, steht dort dieser Name als Ort.
- Gewöhnliche Leerzeichen genügen. Was in eine Zeile gehört („12 km“, „31. Oktober“), hält der Bau
  zusammen.
- **Was es im Haus nicht gibt,** kommt in keinem Text vor. Im Beispiel sind das Pool, Sauna und Dampfbad; das
  Prüfskript warnt, wenn eines davon auftaucht (`NOT_AT_HOTEL` in `web/scripts/build-content.mjs`).
- **Passwörter nie in diesen Ordner.** Die Dateien sind im Betrieb öffentlich abrufbar.

## Häufige Fälle

**Ein Hinweis, der nur bis zu einem Tag gilt** verschwindet von selbst, wenn er `gueltig`
bekommt. `von` und `bis` sind einzeln möglich, beide Tage zählen mit:

```yaml
hinweise:
  - gueltig: { bis: "2027-02-13" }
    de: Der Radweg zwischen Vetzan und Goldrain ist bis 13. Februar 2027 gesperrt.
    it: La ciclabile tra Vezzano e Coldrano è chiusa fino al 13 febbraio 2027.
    en: The cycle path between Vetzan and Goldrain is closed until 13 February 2027.
```

Dasselbe geht bei jedem Eintrag unter `links`, etwa bei einem Fahrplan als PDF. Löst ein Satz einen
anderen ab, sind es zwei Hinweise: der alte mit `bis`, der neue mit `von` am Tag danach (Beispiel: der
Bus nach Hintermartell in `fahrplaene.yaml`). Ein Datum gehört deshalb in einen Hinweis und nicht in
den Text.

**Ein Ziel hat nur einen Teil des Jahres offen:** in `sehenswertes.yaml` die Zeiträume unter `offen`
eintragen, als Monat und Tag. Sie gelten jedes Jahr und dürfen über Neujahr laufen. In der übrigen Zeit
rückt das Ziel nach hinten und trägt „Wieder ab April“; ohne die Angabe gilt es immer als offen.

```yaml
offen: [{ von: "04-01", bis: "10-31" }]
```

**Ein Ziel erkundet man auf einer unserer Touren,** etwa die Plimaschlucht: in `sehenswertes.yaml` unter
`tour` die Tour nennen, mit ihrem Dateinamen ohne Endung (`tour: plimaschlucht`). Dann führt vom Ziel eine
Schaltfläche zur Tour. Außerhalb ihrer Saison rückt das Ziel nach hinten, trägt „Geeignet ab Juni“ und
sagt auf seiner Seite dasselbe wie die Tour.

**Tipp des Hauses zu einer Tour:** in `touren/<name>.yaml` das Feld `tipp` mit drei Sprachen
anlegen. Er bekommt auf der Tourseite eine eigene Überschrift.

**Ein Weg ist gesperrt oder umgeleitet:** in `touren/<name>.yaml` das Feld `achtung` mit drei Sprachen
anlegen, ein bis zwei kurze Sätze. Sie stehen gleich unter dem Namen der Tour. Ist der Weg wieder
frei, das Feld löschen.

**Eine Wintertour führt durch steiles Gelände:** `steileHaenge: true` eintragen, wenn sie steile Hänge
quert oder darunter vorbeiführt. Dann steht „heute nicht“ schon da, wenn irgendwo im Gebiet Lawinenstufe 3
gilt, nicht erst, wenn sie auf der Höhe der Tour gilt, und „erst nachfragen“, solange kein gültiger
Lawinenbericht vorliegt. Ob das passt, sagt ein Bergführer.

**Der Bus fährt nicht jeden Tag bis zum Start:** Unter `start.haltestelle` sagt `nur`, wann er fährt,
etwa „im Winter nur Sa, So, feiertags und in den Ferien“. Nach jedem Fahrplanwechsel nachsehen.

**Neue Tour:** ein vorhandenes Paar kopieren und umbenennen. Der Dateiname ist auch die `id`.
Zum Herunterladen baut die Seite je Sprache eine GPX-Datei und schreibt den Titel der Tour hinein.
Die GPX-Datei braucht Höhen (`<ele>`) an jedem Punkt, und zwar aus dem Geländemodell des Landes:

```
werkzeuge/tourhoehen.py EIN.gpx AUS.gpx
```

Das Modell kennt nur den Boden. Auf Brücken, in Tunneln und auf der Krone der Staumauer die Höhen
danach von Hand anpassen. Länge und Höhenmeter im Text prüft das Prüfskript gegen die Linie, die Dauer
nur grob: Zu Fuß rechnet es mit 4 km, 300 Höhenmetern bergauf und 500 bergab in der Stunde (DIN 33466) und
gibt einen Hinweis, wenn `dauerMinuten` weit davon abweicht. Pausen zählen nicht mit.
`reihe` bestimmt den Platz in der Liste. Danach die Karte neu bauen, damit das Kartenbild der Tour
entsteht: `werkzeuge/karten/bauen.sh`.

**Neues Foto:** Datei quer, längste Kante höchstens 2880 Pixel (für den Ruhezustand 3840), nach
`bilder/` legen und in `bilder.yaml` eintragen. `alt` beschreibt, was zu sehen ist, und nennt den
Ort, wenn er ein anderer ist als im Text daneben. `rechte` sagt, ob das Foto öffentlich gezeigt
werden darf. Ausgeliefert wird ein Bild erst, wenn eine Seite es nennt oder es im Ruhezustand läuft;
die übrigen liegen hier auf Vorrat, und der Bau zählt sie auf.

Mit `ruhezustand: true` läuft es auch im Bildwechsel, wenn niemand am Terminal steht. Dort nur
Bilder ohne erkennbare Personen, mindestens 1900 Pixel breit und mit dem Motiv nicht ganz unten; auf
einem 4K-Fernseher ist erst eines mit 3840 Pixeln ganz scharf. Keine anderen Hotels: Das Logo des
Hauses steht oben links über dem Bild.
`saison: { von: 12, bis: 3 }` nennt die Monate, in denen es passt, damit sich Schnee und Sommer nicht
mischen; ohne Angabe läuft es das ganze Jahr. In jedem Monat sollen es mindestens acht Bilder sein.

**Neue Webcam der Umgebung:** in `wetter.yaml` unter `kameras`. `id` ist der Name der Kamera in der Adresse bei
foto-webcam.eu (`www.foto-webcam.eu/webcam/meran/` → `meran`). Andere Anbieter gehen nur mit deren Erlaubnis und
eigenem Code. Keine Kamera, die im Bild oder im Namen für ein anderes Hotel wirbt. `text` sagt, was man sieht;
`hoehe` und `blick` nennt die Seite der Kamera, `lat` und `lon` die Karte dort; daraus rechnet der Bau die Entfernung.
Weiter als 100 km weg erscheint keine.

## Wann nachsehen

Was ein Ablaufdatum hat (`gueltig`), verschwindet von selbst. Hier steht, was danach neu hineingehört
und was sich ändert, obwohl niemand etwas tut:

| Wann | Was | Wo |
|---|---|---|
| Jänner 2027 | Preise der Seilbahn St. Martin, Mobilcard, Tageskarte für das Rad | `fahrplaene.yaml`, `guestpass.yaml`, `touren/` (Rad) |
| 13.2.2027 | Radwegsperre Vetzan–Goldrain endet; führt der Radweg über die neue Brücke anders? | `touren/radweg-laas.yaml` |
| 20.3.2027 | Fahrpläne von Bahn (250) und Ersatzbus (B250) laufen aus: neue PDFs, letzter Anschluss nach Gand, Fahrzeiten | `fahrplaene.yaml`, `sehenswertes.yaml`, `touren/` (Rad) |
| März 2027 | Sommerprogramm des Guest Pass und sein Flyer (Winter endet am 1.4., das letzte Angebot und der Link zum Winterflyer am 27.4.) | `guestpass.yaml` |
| März/April 2027 | Termine und Preise: Schloss Juval, Kastelbell, St. Stephan, Laas (Führungen ab 21.3.), Latsch (Spitalkirche wieder offen?), dazu die Zeiträume unter `offen` | `sehenswertes.yaml` |
| April 2027 | Sessellift Tarscher Alm: Zeiten und Preise 2027 statt der Angaben zu 2026; „Geschlossen“ steht dort bis 5.5. | `fahrplaene.yaml`, Nachlass in `guestpass.yaml` |
| 17.4.2027 | Radbus BikeLiner: Der Satz zu 2026 endet, Termine 2027 eintragen; dazu Radmitnahme und Verleih | `touren/` (Rad) |
| Mai 2027 | Öffnungszeiten der Hütten und Almen, Besucherzentrum, Erdbeerwelt, Bus 258 nach Stallwies, Schießen im Biathlonzentrum | `touren/`, `sehenswertes.yaml` |
| 15.5., 21.6. und 6.9.2027 | Bus nach Hintermartell fährt täglich, im Hochsommer öfter; Hinweis und `letzteBusse` wechseln von selbst, nur prüfen | `fahrplaene.yaml` |
| 7.11.2027 | danach fährt der Bus nach Hintermartell nur noch am Wochenende und an Feiertagen: Hinweis und `letzteBusse` neu eintragen | `fahrplaene.yaml` |
| November 2027 | Winterprogramm des Guest Pass und sein Flyer, Wintertage der Hütten | `guestpass.yaml`, `touren/` (Winter) |
| Dezember 2027 | Fahrplanwechsel: Zeiten und PDF der Linie 262; Wettkämpfe im Biathlonzentrum | `fahrplaene.yaml`, `sehenswertes.yaml` |
| einmal im Jahr | wichtige Nummern, vor allem 116117; alle Links nach draußen, auch zu Komoot | `verkehr.yaml`, alle Dateien |

Genauere Notizen stehen am Anfang der Dateien.
