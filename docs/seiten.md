# Seiten und Bausteine der Oberfläche

Ergänzt [bauplan.md](bauplan.md). Hier steht, was jede Themenseite zeigt, am Terminal und auf dem
Handy, und welche Bausteine es dafür gibt. Musterseite ist „Unser Haus“:
`web/src/terminal/pages/HousePage.svelte` und `web/src/handy/pages/HousePage.svelte`.

## 1. Regeln für alle Seiten

1. **Oben schauen, unten tippen.** Inhalt steht auf dem Grund-Himmel, Auswahl liegt auf dem
   dunklen Boden (`strip`), Seitenschaltflächen in der Bodenleiste (`tools`). Im Himmel ist
   nichts antippbar, was es unten nicht auch gibt. Ausnahmen: Karte und Bilder.
2. **Inhalt ohne Kästen.** Text, Zahlen und Listen stehen frei auf Grund und werden durch
   Abstand und Haarlinien (`1px solid var(--linie)`) gegliedert. Weiß bleibt dem QR-Code und
   dem Hinweis des Hauses vorbehalten, abgerundete Flächen den Bildern und Schaltflächen.
3. **Eine große Aussage je Ansicht.** Was der Gast wissen will, steht groß und zuerst
   (nächste Abfahrt, Temperatur, Beginn). Alles andere ordnet sich unter.
4. **Größen am Terminal:** Titel der Seite steht im Kopf (macht der Rahmen). Darunter `h2` 2.5rem,
   Text 1.5rem, Nebenangaben 1.1875–1.25rem, nie unter 1.125rem (auf dem Tablet 1rem).
   Große Zahlen Inter mit Gewicht 300–500 und `font-variant-numeric: tabular-nums`.
   Playfair nur für Überschriften, nie für Zahlen in Tabellen. WLAN-Name und Passwort stehen in
   Source Code Pro (`--schrift-genau`), damit Null und O nicht zu verwechseln sind. Der Schnitt von Inter steht in
   `terminal/styles.css` fest (`opsz`), damit 4K und Full HD Zeile für Zeile gleich umbrechen.
5. **Passt ohne Blättern**, wenn es irgend geht: Auf 1920 × 1080 bleiben mit Auswahl
   84 × 36 rem, ohne 84 × 47 rem. Längeres steht in **einer** `ScrollArea` je Seite.
6. **Schmal heißt anders, nicht kleiner.** Auf 10 Zoll ist der Bildschirm 75 × 47 rem groß, auf 15 Zoll
   83 × 47, auf 20 Zoll 89 × 50.
   Umbruch über `@container seite (width < 92rem)`, hochkant über
   `@container seite (orientation: portrait)`. Die rechte Spalte wandert dort von selbst ans
   Ende des Lesebereichs.
7. **Alle Texte dreisprachig** in einer Tabelle `T` oben im Baustein. Italienisch und Englisch
   sind eigene Sätze, keine Wort-für-Wort-Übersetzung. Anrede „Sie“ und „Lei“.
   Einzahl und Mehrzahl stimmen („1 Tour“, „2 Touren“). Zahlen über `lib/format.ts`. Geschützte
   Leerzeichen und Bindestriche setzt bei den Inhalten der Bau (`scripts/hold-together.mjs`), in
   zusammengesetzten Texten der Baustein selbst.
8. **Live-Daten** über `useLive` mit `<Stand source={…} always />` an einer unauffälligen
   Stelle. Lädt noch (`loading`): nichts behaupten, keine Drehscheibe, keine Ausfallmeldung. Ein
   älterer Stand darf dabei schon dastehen. Nie Daten bekommen: ein Satz, der sagt, was los ist und wo
   es die Auskunft sonst gibt. Leere Liste ist kein Fehler, sondern eine Auskunft („Heute fährt hier
   kein Bus mehr“), aber erst, wenn nicht mehr geladen wird. Beim Sprachwechsel bleibt das Bisherige
   von selbst stehen, bis das Neue da ist.
9. **Offene Angaben:** `<OpenMark stand={…} />` neben Überschrift oder Angabe.
10. **Kein Verweis nach draußen am Terminal.** Adressen im Netz und Telefonnummern stehen dort
    als Text. Auf dem Handy sind sie Links (`tel:`, `mailto:`, neuer Tab). Nummern mit Landesvorwahl
    werden es dort von selbst, auch mitten im Text (`handy/phone-links.ts`); steht „SMS an“ davor, führt
    der Link zu einer Nachricht. Die Adresse zu einer Nummer baut nur `telHref` in `lib/phone.ts`.
11. **Farbe trägt nie allein die Bedeutung**: immer mit Wort, Zahl oder Symbol.
12. **Weiterschalten:** Zwischen Geschwistern (Karten im `strip`) mit `navigation.replace`, tiefer
    hinein mit `navigation.go`. So führt „Zurück“ dorthin, wo der Gast herkam, auch an dieselbe Stelle
    im Text oder in der Liste. Unbekannte `id`: die Übersicht zeigen, nie eine leere Seite.
13. **Handy:** eine lange, ruhige Seite; der über die Adresse verlangte Abschnitt steht oben,
    die übrigen folgen. Alles mit dem Daumen erreichbar, Ziele mindestens 44 px hoch. Ausgenommen sind
    Links mitten in einem Satz, die Quelle auf der Landkarte und die Nummern dort: In voller Größe
    verdeckten sie einander, und dieselben Touren und Orte stehen darunter als Liste. Auf Tablet und
    Notebook bleibt alles in einer Spalte von 46 rem (`--seitenbreite`), Bilder gehen dort nicht darüber
    hinaus (`--anschnitt`).
14. **Fokusrahmen** immer mit `var(--fokus)`: Akzentfarbe auf hellem Grund. Ein Baustein mit dunklem Grund setzt
    die Variable bei sich auf Gold.

## 2. Bausteine

Benutzen, nicht nachbauen. Eine Änderung hier trifft fast alle Seiten.

| Baustein | Wofür |
|---|---|
| `terminal/ui/Page.svelte` | Rahmen: `children`, `side` (rechte Spalte über dem QR-Code), `strip` (Auswahl auf dem Boden), `tools` (Schaltflächen in der Leiste, Klasse `knopf`; nur übergeben, wenn es welche gibt; sind es mehrere lange, dazu `crowded`, dann bekommen sie hochkant eine eigene Zeile), `limit` (eigenes Zeitlimit in Sekunden), `qr={false}` (wenn die Seite selbst einen QR-Code zeigt). Ist die rechte Spalte einmal zu lang, lässt sie sich schieben; die Prüfung meldet es trotzdem, denn gedacht ist sie zum Lesen auf einen Blick. Der Rahmen meldet alles zusammen als `shell.page`; beim direkten Wechsel zwischen zwei Themen löscht so keines die Auswahl des anderen. |
| `terminal/ui/Strip.svelte` | Kartenreihe auf dem Boden, `label`, `current`, `rows={2}` für flache Karten ohne Foto. Zwei Reihen füllen sich Spalte für Spalte, mit `columns` zeilenweise. Am rechten Ende bleibt Platz frei, damit auch dort vorne eine ganze Karte steht. |
| `terminal/ui/Card.svelte` | Karte: `title`, `line`, `photo` oder `icon`, `tag` (mit `warn` steht ein Warnzeichen davor, bei `gefahr` rot, bei `vorsicht` orange), `number` (dieselbe wie auf der Landkarte; mit `quiet`, wenn sie dort zurücktritt), `current`, `compact`, `disabled` (nichts zu öffnen: blasser und nicht antippbar), `width`; `lang`, wenn der Titel in einer anderen Sprache ist |
| `terminal/ui/Detail.svelte` | Foto links, Titel und Text rechts zum Blättern |
| `terminal/ui/ScrollArea.svelte` | Lesebereich, meldet sich selbst bei der Bodenleiste. Die Stelle merkt sich `navigation` zur Adresse: Ein Sprachwechsel lässt sie stehen, eine neue Seite beginnt oben. |
| `terminal/ui/LiveSection.svelte` | Hauptbereich für laufende Daten: Titel, Stand, Inhalt zum Blättern |
| `terminal/ui/Gallery.svelte`, `handy/ui/PhotoRow.svelte` | mehrere Bilder: am Terminal groß mit Pfeilen, am Handy zum Wischen |
| `lib/Safe.svelte`, `lib/safe.ts` | fängt Fehler in einem Teil der Seite ab, der Rest läuft weiter; versucht es alle zehn Sekunden wieder, solange steht dort `failed` oder nichts. `safe(…)` dasselbe für einen einzelnen Wert, den die Seite selbst ausrechnet |
| `terminal/ui/Closing.svelte`, `terminal/start/Tap.svelte` | Hinweis vor dem Rücksprung, auf der Bergkette, wo er nichts verdeckt; steht der Start auf Italienisch oder Englisch, kündigt er Deutsch an. Unsichtbare Schaltfläche über einem Bereich der Startseite |
| `terminal/fit.ts` | für Texte des Hotels und fremder Quellen, deren Länge niemand kennt: `shrink` nimmt kleinere Schrift, wenn einer nicht in seinen Rahmen passt, und setzt die Klasse `knapp`, wenn auch das nicht reicht; `drop` lässt Teile der Reihe nach ganz weg, statt etwas anzuschneiden, neben einem langen Titel zum Beispiel zuerst die Gemeinde, dann den Ort. Ist der Titel allein zu lang, bekommt auch er kleinere Schrift |
| `terminal/taps.ts` | entscheidet für alle Schaltflächen, welche Berührung wirkt: Ein Doppeltipp zählt einmal, und neben einer aufliegenden Hand, mit leicht verrutschtem Finger oder nach langem Drücken zählt der Tipp trotzdem. Eine Schaltfläche braucht dafür nichts; nur was man absichtlich schnell hintereinander tippt (Lautstärke, Kartenzoom, Pfeile), bekommt `data-schnell`. |
| `handy/ui/Title.svelte` | Seitentitel, `kicker`, `stand`, `lang`; einmal je Seite, denn er setzt auch den Titel des Fensters und nimmt nach einem Seitenwechsel den Fokus |
| `handy/ui/DemoNote.svelte` | Streifen ganz oben, nur in der Vorführung |
| `handy/ui/Section.svelte` | Abschnitt mit Überschrift (`h2`). Gemeinsame Bausteine, deren Überschriften am Terminal eine Ebene tiefer stehen, bekommen am Handy `heading="h2"` |
| `handy/ui/LinkList.svelte`, `handy/ui/ExternalLinks.svelte` | Liste von Unterseiten mit Foto oder Symbol; Links nach draußen mit Adresse |
| `lib/Stand.svelte` | „Stand 12:15“ bzw. „Verbindung unterbrochen“, mit `by` dazu der Dienst, von dem die Daten stammen |
| `lib/Times.svelte`, `lib/Contact.svelte` | Zeiten, mit `large` die kurzen Angaben groß; Kontakt (`links` nur auf dem Handy, die Zeilen sind dann hoch genug für den Daumen) |
| `lib/OpenMark.svelte`, `lib/Photo.svelte`, `lib/QrCode.svelte` | Hinweis „zu bestätigen“; Bild nach Kennung; QR-Code |
| `lib/PictureCredits.svelte`, `lib/photos.ts` | Bildnachweis; Urheber und Lizenz, Bilder für den Ruhezustand nach Jahreszeit |
| `lib/NumberBadge.svelte`, `lib/host.ts` | Nummer über dem Foto wie auf der Karte; Adresse zum Lesen |
| `lib/radius.svelte.ts`, `terminal/ui/RadiusChoice.svelte`, `handy/ui/RadiusChoice.svelte` | Umkreis um das Haus für Termine (10 bis 40 km) und Webcams (25 bis 100 km). Ohne Wahl gilt der weiteste. Die Wahl reist im QR-Code mit (`umkreis=20`), und mit dem Zeitlimit beginnt der nächste Gast wieder mit allem |
| `lib/webcam.ts`, `lib/arrived.svelte.ts` | Schild am Webcam-Bild, Orte der fremden Webcams; das neueste Bild, das wirklich angekommen ist |
| `lib/weather/PictureFilm.svelte` | ein Bild groß und unbeschnitten, daneben oder darunter eine Auswahl als Filmstreifen: der Tag einer Kamera oder mehrere Orte |
| `lib/PoweredBy.svelte` | „Powered by“ mit dem Logo von T-Wolf.it samt Freiraum, für dunklen und hellen Grund; am Handy mit Link |
| `lib/icons/Icon.svelte`, `lib/icons/WeatherIcon.svelte` | Lucide-Symbol nach Kennung (`registry.ts`); Wettersymbol nach Buchstabe a–z |
| `lib/live.svelte.ts`, `lib/content.svelte.ts` | Live-Daten; Inhalte (`content.current!`) |
| `lib/format.ts`, `lib/events.ts`, `lib/season.ts` | Datum, Zahl, Dauer; Termine; Saison |
| `lib/validity.ts` | blendet Hinweise und Links außerhalb ihres Zeitraums (`gueltig` in den Inhalten) aus; `content` tut das schon |
| `lib/map/RouteMap.svelte`, `lib/map/ElevationProfile.svelte` | Karte und Höhenprofil (Aufruf steht im Kopf der Dateien). Bis die Karte da ist, steht dort eine beschriftete Skizze. Nach vier Sekunden weicht sie auch einer halben Karte, aber nie einer ohne Kacheln oder ohne Namen; kommt nichts, bleibt sie. |

Eigene Teile eines Themas, die Terminal und Handy gemeinsam haben, liegen in
`web/src/lib/<thema>/`. Rechnen und Entscheiden gehört in eine `.ts`-Datei mit Test in
`web/tests/unit/`, nicht in den Baustein.

Svelte 5 in aktueller Schreibweise: Runes, `class={['a', { b: bedingung }]}` statt `class:b`,
`{const x = $derived(…)}` statt `{@const x = …}`, `{@attach …}` statt `use:`.

## 3. Die Seiten

### Startseite: `/`

Im Himmel, ohne etwas anzutippen: der Sender ohne Ton (falls einer eingetragen ist), Wetter, nächste Abfahrten, was heute los ist und
der Hinweis des Hauses. Fällt der Sender aus, steht dort das letzte Bild der Webcam, das wirklich
angekommen ist, höchstens eine halbe Stunde lang, sonst ein Foto. Ist der Hinweis nur auf Deutsch
eingetragen, steht in den anderen Sprachen neben der Überschrift „solo in tedesco“ oder “in German only”.
Auf kleinen Geräten quer entfallen oben die Termine; wie viele es sind, sagt die Kachel. „und 2 weitere
Termine“ neben der Überschrift zählt wie sie ohne das, was über Wochen läuft. Ist der Stand von Wetter,
Abfahrten oder Terminen alt, steht dort, von wann er ist. Fehlen die Termine der Region ganz, steht neben
denen des Hauses „nur Termine des Hauses“, und die Kachel nennt keinen nächsten Termin.

Termine und Hinweis behalten immer ihren Platz. Verspätete Busse brauchen je eine Zeile mehr; was dann nicht
mehr hineinpasst, bleibt weg, die nächste Abfahrt steht immer da. Auf kleinen Geräten quer weichen einem langen
Hinweis auch die nächsten Tage beim Wetter, solange dessen Stand alt ist.

Neben der Temperatur steht, wo und wann sie gemessen ist: „Hintermartell, 1.720 m, 11:40“. Die Station liegt
weit über dem Haus; ohne die Höhe passte der Wert nicht zur Vorhersage darunter. Gibt es keinen Messwert,
steht da die Temperatur aus der Vorhersage, dann ohne Ort.

Auf dem Boden zehn Kacheln und die Fußzeile mit Fernsehen, Impressum, Datenschutz und Quellen, rechts
„Powered by“ mit dem Logo von T-Wolf.it. Dessen Freiraum bestimmt die Höhe der Fußzeile, auch in kleinen
Fenstern; dort wird dafür das Bild oben etwas kleiner. Die Sprachwahl gibt es zweimal: oben, wo man sie sucht,
und in der Fußzeile, wo man sie auch vom Rollstuhl aus erreicht.

Die Zeile auf einer Kachel verspricht nichts, was die Seite dahinter nicht hält. Darum rechnet
`terminal/start/lines.ts` mit denselben Funktionen wie die Seiten:

- **Wetter & Webcam:** die höchste Lawinenstufe, ohne gültigen Bericht „Derzeit kein Lawinenbericht“, im
  Sommer die Temperaturen von morgen. Ob der Bericht fehlt, steht erst fest, wenn der erste Abruf da ist.
  Ein gemerkter Bericht, der noch gilt, zählt dagegen auf allen Seiten vom ersten Bild an.
- **Wandern, Radfahren:** wie viele Touren jetzt passen; passt keine, „Wieder ab März“, und liegt das nur an
  den Lawinen, „Heute keine Tour: Lawinengefahr“.
- **Fahrpläne:** „Bus, Bahn und Seilbahnen“, außer die Seilbahn St. Martin ist geschlossen. Ob sie
  gerade fährt, sagt die Quelle nicht, also auch die Kachel nicht. Aus einem alten Stand steht auch
  „geschlossen“ nicht da.
- **Verkehr:** zuerst das Martelltal, sonst der Vinschgau, jeweils Sperren vor Behinderungen. Ist der Stand
  alt, gehört er dazu („Straße gesperrt, Stand 11:20“, von einem anderen Tag „Stand Di 22.12.“), und zur
  Entwarnung taugt er nicht. Als alt gilt auch ein gemerkter Stand, wenn der letzte Abruf über eine halbe
  Stunde her ist, also jeden Morgen, bis der nächste da ist; bei der Seilbahn ebenso.
- Ohne Daten steht da, was es auf der Seite gibt.

### Ruhezustand

Je nach Einstellung der Sender ohne Ton mit einer Spalte für Logo, Wetter, Hinweis und Termine, oder
Bilder der Jahreszeit und der Webcam über den ganzen Schirm, oder beides im Wechsel. Darunter immer die
Uhrzeit und „Berühren Sie den Bildschirm“ in drei Sprachen. Die erste Berührung weckt nur.

Der Hinweis des Hauses steht immer ganz da, auch mit allen 220 Zeichen, die die Verwaltung zulässt. Neben dem
Fernsehbild nimmt er, wenn nötig, kleinere Schrift, und die Termine darunter fallen weg, wenn für sie kein
Platz bleibt. Über den Bildern wechselt er sich im Streifen mit den Terminen ab; der Streifen ist so hoch, wie
der Hinweis ihn braucht, und bleibt es auch bei den Terminen, damit nichts springt.

Klein unter der Temperatur steht, wo sie gemessen ist, und nach mehr als einer Stunde auch, wann. Im Streifen
kleiner Geräte fehlt dafür quer der Platz.

Über den Bildern steht das Logo oben links auf Grund; eine helle Fassung für dunklen Grund gibt es nicht.
Bilder anderer Hotels gehören nicht in diese Reihe: Unter dem Logo hielte man sie für den Berghotel Muster.

### Wetter & Webcam: `/wetter`, `/wetter/berge`, `/wetter/lawinen`, `/wetter/webcam`, `/wetter/<kamera>`

Vier Karten auf dem Boden, jede mit dem wichtigsten Wert als Zeile: **Heute** („−1°, heiter“),
**Berge** („Nullgradgrenze 1.900 m“), **Lawinen** („Stufe 3, erheblich“; im Winter ohne
gültigen Bericht „kein gültiger Bericht“, im Sommer fehlt die Karte), **Webcams** („33 Orte
in der Umgebung“).

- **Heute:** links groß Himmel, Temperatur, Beschreibung, dazu Messwerte der Station (Wind,
  Böen, Feuchte, Schneehöhe; was fehlt, entfällt). Daneben der Verlauf der nächsten
  24–30 Stunden als Temperaturkurve mit Wettersymbolen und Niederschlag. Darunter fünf Tage
  mit Höchst- und Tiefstwert, Regenwahrscheinlichkeit, Sonnenstunden. Der Text des
  Landeswetterdienstes (Titel und Absatz) hat rechts Platz.
- **Berge:** die Ansicht, die man sonst nirgends bekommt. Die Silhouette der Ortlergruppe
  (`lib/skyline.json`) groß über die ganze Breite, mit Höhenachse, Temperaturen auf 1000, 2000, 3000
  und 4000 m an ihrer wirklichen Höhe, beschrifteten Gipfeln und dem Haus. Die große Aussage ist die
  Nullgradgrenze auf ihrer Linie: Darüber sind die Berge frostblau, darunter grün. Die
  Schneefallgrenze steht kleiner an einer gestrichelten Linie. Damit das Bild auch in einem hellen Raum
  aus drei Metern wirkt, heben sich hintere und vordere Kette jeweils etwa 1,8 : 1 von dem ab, was
  hinter ihnen steht. Maßstab, Ausschnitt und Plätze der Beschriftung rechnet
  `lib/weather/panorama.ts` aus der Größe des Rahmens, so dass sich nichts überdeckt und Königsspitze
  und Ortler links vom QR-Code stehen; wie viel dieser verdeckt, sagt `--verdeckt`. Heute/Morgen über
  `tools`. Text, Wind, Sonnenaufgang und -untergang dazu.
- **Lawinen:** Gefahrenstufe als große Zahl mit Wort, amtliche Farben der europäischen Skala
  (1 #ccff66, 2 #ffff00, 3 #ff9900, 4 #ff0000, 5 #ff0000 mit Schwarz), getrennt nach
  Höhenlage, Probleme, Text, Gültigkeit. Dazu der Satz aus `wetter.lawinen.text`. Fehlt im Winter
  ein gültiger Bericht, steht genau das da (`lib/weather/NoReport.svelte`), wie bei den Touren:
  Gar nichts zu zeigen läse sich wie Entwarnung.
- **Webcams:** ein Ort groß, die anderen daneben im Filmstreifen, dazu unten „Voriger Ort“,
  „Nächster Ort“ und der Umkreis. Liegt der gezeigte Ort nicht mehr darin, beginnt die Auswahl von vorn.
  Sind es mehr als vier, ist das letzte Vorschaubild angeschnitten: So sieht man, dass der Streifen weitergeht;
  hochkant stehen vier nebeneinander. Welche fremden Kameras es gibt, steht unter `kameras` in `inhalte/wetter.yaml`. Jede
  hat ihre Adresse, der QR-Code führt also zum selben Ort. Wessen Bild älter als drei Stunden ist, der fehlt.
  Der Anbieter foto-webcam.eu verlangt: das Bild immer ganz und in 16:9, seine Adresse gut lesbar im Bild, am
  Handy ein Link zur Kamera.
- **Kamera des Hauses:** Sie steht unter den Orten an erster Stelle, mit der Uhrzeit der Aufnahme; „Früher“ und
  „Später“ blättern durch den Tag. Solange sie nicht hängt, schickt das Gerät in der Vorführung Fotos
  (`beispiel`). Dann kommt sie zuletzt, damit die Auswahl mit einem Bild von jetzt beginnt, und statt der Uhrzeit
  steht „Beispielbild, die Kamera des Hauses folgt“ am Bild. Springt eine fremde Kamera ein (`fremdeQuelle`),
  steht auch das dabei. Gar kein Bild, auch von keinem anderen Ort: ein kurzer Satz, was los ist.

Handy: Heute, Webcam des Hauses mit ihrem Tag, „Webcams in der Umgebung“ mit dem Umkreis, Berge, Lawinen, Landeswetter
untereinander, dazu Links aus `wetter.links`.

### Veranstaltungen: `/veranstaltungen`, `/veranstaltungen/<JJJJ-MM-TT>`, `/veranstaltungen/<id>`

Auf dem Boden die nächsten neun Kalendertage („Heute“, „Morgen“, „Samstag 26.12.“) mit der Zahl der
Termine, dahinter „Später“ (`/veranstaltungen/spaeter`) mit allem, was an diesen Tagen nicht
vorkommt. Tage ohne Eintrag bleiben stehen, damit keiner ohne Erklärung fehlt: blasser, mit „nichts
eingetragen“ und nicht antippbar. „Nichts los“ steht nirgends, denn eingetragen wird nicht alles. Die
Seite öffnet beim ersten Tag mit Eintrag und sagt dazu, wenn das nicht heute ist. Steht an keinem der
neun Tage etwas, sagt sie auch das und zeigt „Später“. Die Adresse eines leeren Tages führt zu einem
Satz und an die Rezeption. Fehlen die Termine der Region (`stand` ist `null`), bleiben nur Tage mit
Terminen des Hauses übrig; über leere Tage lässt sich dann nichts sagen.

Oben links ein Kalenderblatt des gewählten Tages, daneben seine Termine nach
Uhrzeit: Zeit groß, Titel, Ort, eine Zeile Beschreibung, Hinweis auf Anmeldung. Nennt die Quelle nur
den Ortsteil, steht der bekannte Ort da, bei dem die Koordinaten liegen („Hotel Waldheim“ statt
„Waldberg“). Was über Wochen täglich läuft (`reihe`), etwa ein Markt oder eine Ausstellung, steht
getrennt unter „Läuft in diesen Tagen“, damit es das Tagesprogramm nicht verdeckt. Antippen öffnet die
Einzelansicht mit allen Absätzen und rechts Tag, Zeit, Treffpunkt, Anmeldung, Preis, Veranstalter;
„Einzelheiten“ in der Leiste öffnet den obersten Termin, der gerade ganz zu sehen ist. Fehlt die
Beschreibung, steht da, wo es mehr gibt: auf der Webseite, beim Veranstalter oder an der Rezeption.
Gibt es mehr Termine, als der Server einzeln liefert, schließt die Aufzählung mit „und weitere bis
1. April“ (`termineBis`). Termine des Hauses sind mit „bei uns im Haus“ hervorgehoben. Mehrtägiges
zeigt „bis 6. Jänner“. Weicht `textSprache` von der gewählten Sprache ab, steht „Text auf Deutsch“
dabei, und das Element trägt das passende `lang`.

Gezeigt wird alles in 40 km Umkreis, das sind an vollen Tagen fünfzig Termine und mehr. In der Leiste schränkt der
Gast auf 10, 20 oder 30 km ein; die Karten der Tage zählen mit. Jede Zeile nennt die Entfernung vom Haus
(Luftlinie, „· 9 km“). Zur selben Uhrzeit steht das Nähere vorn. Was heute schon begonnen hat, folgt unter
„Hat schon begonnen“. Startseite und Ruhezustand nennen zuerst, was höchstens 15 km weit weg ist und noch
bevorsteht.

Was der Guest Pass an Geführtem bietet, steht nicht immer im Kalender der Region, und dort fehlen
Anmeldung und Ausrüstung. Deshalb führt eine Karte am Ende der Tage zu dessen Extras und bei jedem
Termin der Region die Schaltfläche „Angebote mit Guest Pass“, nicht bei denen des Hauses und nur, solange es Extras gibt.
Auf schmalen Bildschirmen ist neben Umkreis und Blättern kein Platz mehr, dort fehlt „Einzelheiten“; die Liste selbst liegt da in Reichweite. Am Handy steht derselbe Link nach den neun
Tagen und auf der Einzelseite nach dem Veranstalter.

Handy: oben der Umkreis, dann die Liste nach Tagen, von vollen Tagen zuerst acht Termine und darunter „Alle 47
Termine zeigen“, danach ein Satz, für welche der neun Tage nichts eingetragen ist, dann
„Später“. Einzelseite mit „In den Kalender“, „Mehr dazu“ (`web`) und Kartenlink, wenn
es Koordinaten gibt. Die Kalenderdatei kommt vom Server (`/api/kalender`): Safari auf dem iPhone kann
mit einer im Browser erzeugten Datei nichts anfangen, eine ausgelieferte öffnet gleich den Kalender.

### Wandern und Radfahren: `/wandern`, `/wandern/<tour>`, `/radfahren`, `/radfahren/<tour>`

- **Übersicht:** Karte mit allen Touren, nummeriert. Auf dem Boden Karten mit Foto, Nummer, Titel
  und „7,2 km · 2 h 30 min · 340 m ↑“, dazu die Schwierigkeit. Vorne steht, was jetzt passt, dann,
  was nur wegen der Lawinen ausfällt, zuletzt der Rest mit „Juni bis Oktober“. „heute nicht“ heißt es,
  wenn die Gefahr zu groß ist, „erst nachfragen“ bei Wintertouren durch steiles Gelände (`steileHaenge`),
  wenn ein gültiger Bericht fehlt; davor steht ein Warnzeichen (`warn` an `Card`). Wird der Bericht noch
  geholt, zählen sie nicht als passend, und es steht auch nichts gegen sie da; passt sonst keine, heißt es
  so lange „Der Lawinenbericht wird geladen“. Rot gefüllt sind nur
  die Nummern der Touren, die passen; die übrigen sind weiß mit Rand. Beim Wandern steht im Winter die
  Lawinengefahr dabei.
- **Tour:** Oben der Name, darunter eine Zeile mit dem, was man vor dem Losgehen wissen muss, sonst
  der Satz `kurz`. Beides ist bei jeder Tour gleich hoch, damit beim Blättern nichts springt. Dann die
  Karte mit der Strecke und das Höhenprofil; Berühren des Profils zeigt die Stelle auf der Karte.
  Daneben Beschreibung zum Blättern (Text, Tipp des Hauses, Einkehr, Hinweise). Rechts die Eckdaten:
  Dauer, Länge, Auf- und Abstieg, höchster Punkt, Schwierigkeit, Start mit Bushaltestelle und Linie,
  Parkplatz, Wegnummern.
- **Hinweis:** Was in der Zeile steht, entscheidet `notice()` in `lib/tours/notice.ts`:

  | Wann | Was |
  |---|---|
  | außerhalb der Saison | „Passt jetzt nicht, geeignet von Juni bis Oktober.“ Rot nur, wo Lawinen drohen |
  | Wintertour, auf deren Höhe Stufe 3 gilt; in steilem Gelände (`steileHaenge`) schon, wenn sie irgendwo gilt; ab Stufe 4 jede | rot: „Heute nicht: Lawinengefahr Stufe 3, erheblich, oberhalb der Waldgrenze. Die Tour führt bis auf 2.261 m.“ |
  | Wintertour, Stufe 3 nur in anderer Höhe | Stufe und Höhenlage, „Gehen Sie nur auf geräumten oder gespurten Wegen.“ |
  | Wintertour, Stufe 1 oder 2 | Stufe auf der Höhe der Tour und wie lange der Bericht gilt |
  | Wintertour, kein gültiger Bericht | genau das, mit dem Rat, an der Rezeption zu fragen; in steilem Gelände steht dieser Grund dabei |
  | andere Wanderung ab Stufe 4 | rot: Stufe und Höhenlage, „Lawinen können bis ins Tal reichen.“ |
  | sonst | `achtung` aus den Inhalten, etwa ein gesperrter Weg |

  Begründung und Rat sind der erste Absatz der Beschreibung, der ganze Bericht liegt hinter
  „Lawinenbericht“ in der Leiste. Auf den Radseiten steht nichts von Lawinen.
- Handy: der Name, der Hinweis samt Begründung, dann das Übrige untereinander, dazu GPX-Datei zum
  Herunterladen, Komoot-Link (wenn vorhanden) und „Startpunkt in Google Maps“. Unter der Übersicht
  führt ein Link zu weiteren Touren der Ferienregion auf Komoot. Funktioniert nach dem ersten Öffnen
  ohne Netz.

### Sehenswertes: `/sehenswertes`, `/sehenswertes/<ort>`

Übersicht: Karte mit nummerierten Orten, auf dem Boden Karten mit Foto und Entfernung vom Hotel.
Zuerst kommt, was heute offen ist und zur Jahreszeit passt, danach das Übrige mit weißer Nummer:
„Wieder ab April“, wo geschlossen ist, „Geeignet ab Juni“, wo die Jahreszeit dagegen spricht. In beiden
Gruppen steht das Nächste vorne. Wann ein Ort offen ist, sagt `offen` in den Inhalten (Monat und
Tag, jedes Jahr gleich); ohne die Angabe gilt er immer als offen. Erkundet man ihn auf einer Tour (`tour`
in den Inhalten), passt er dann, wenn sie passt.
Einzelansicht: Foto, daneben Anreise ab Hotel und Hinweise, die gerade gelten, dann der Text; rechts
Öffnung, Eintritt, Kontakt. Die Auswahl bleibt auf dem Boden liegen. Gehört eine Tour dazu, steht unter dem
Namen derselbe Hinweis wie dort (`notice()`), mit seiner Begründung, und „Zur Tour“ führt hin, am Terminal
in der Leiste, am Handy unter dem Text. Der Lawinenbericht des Tages steht erst bei der Tour.

### Fahrpläne & Bahnen: `/fahrplaene`, `/fahrplaene/<halt>`, `/fahrplaene/hinweise`, `/fahrplaene/<bahn>`

Auf dem Boden Haltestellen, „Hinweise zu Bus und Bahn“ und Seilbahnen. Vorgabe ist die Haltestelle
am Hotel.

- **Haltestelle:** eine Abfahrtstafel wie am Bahnhof: Linie, Ziel, Zeit, „in 12 min“, Verspätung in
  Worten, Ausfall durchgestrichen, Steig; rechts der Weg zur Haltestelle. Wer in Gand nach „Goldrain“
  sucht, findet es auch beim Bus nach Schlanders („Schlanders über Goldrain“). Meldungen der
  Verkehrsbetriebe stehen über der Tafel.
- **Hinweise zu Bus und Bahn:** oben als Tafel „Letzter Bus zurück“ mit Ort, Montag bis Samstag, Sonn-
  und Feiertag, darunter die übrigen Hinweise, jeder mit Überschrift. Was in der Tafel steht, steht
  nicht noch einmal darunter.
- **Seilbahn, Sessellift:** groß unter dem Namen, was gerade gilt, ausgerechnet aus den Fahrzeiten in
  den Inhalten (`lib/transit/lift.ts`): „Heute ab 7:00 Uhr“, „Fährt heute laut Fahrplan bis 18:00 Uhr“,
  „Pause bis 14:00 Uhr“, „Heute keine Fahrt mehr, morgen ab 7:00 Uhr“. Klein darunter der Vorbehalt zu
  Wind und Wartung, auf der Karte dieselbe Aussage in kurz. Die Quelle kennt nur die Saison: Ihr
  „geschlossen“ geht vor, ihr „offen“ sagt nichts über den Augenblick. Schweigen beide, rät die Seite,
  vorher anzurufen. Dazu Betriebszeiten, Preise, Kontakt.

### Guest Pass: `/guestpass`

Als großer Satz voran, was der Pass bringt (`kurz`), dann was er ist und was er abdeckt (Liste mit
Symbolen), Extras der laufenden Saison, häufige Fragen. Auf dem Boden: „Was gilt“, „Extras“,
„Fragen“. Saisonen außerhalb ihres Datums erscheinen nicht; gibt es keine laufende, entfällt die
Karte „Extras“.

Handy: die gewählte Ansicht oben, die anderen als Liste darunter, zuletzt die Links, darunter der Flyer der
Saison als PDF.

### Verkehr & Panne: `/verkehr`, `/verkehr/weitere`, `/verkehr/panne`

Auf dem Boden „Verkehrsmeldungen“, „Übriges Südtirol und A22“ und „Panne & Notruf“. Meldungen nach
Gebiet geordnet: zuerst Martell, Vinschgau und Pässe, der Rest des Landes auf der eigenen Karte; die
Brennerautobahn meldet die Quelle bis Modena, das nützt auf der Heimreise. Schwere mit Symbol und
Wort (gesperrt, Behinderung, Hinweis); betrifft eine Meldung nur einen Radweg, sagen das Symbol und
Wort. Gibt es für das Martelltal keine, steht das als erster Satz da. Die 112 steht in jeder Ansicht
sehr groß rechts, aber nur einmal. Panne & Notruf: rechts dazu, was man am Telefon sagt, links die
übrigen Nummern groß und die Schritte bei einer Panne; auf schmalen Bildschirmen und hochkant führt
die 112 die Liste an. Auf dem Handy sind die Nummern und die Webadressen in den Meldungen zum Antippen.

### Unser Haus: `/haus`, `/haus/<abschnitt>`

Auf dem Boden, zweireihig, die Zimmer und alle Themen im Haus. Oben Foto oder, wo es keines gibt, der
Kernsatz mit Symbol; daneben Titel und Text, rechts Zeiten und Kontakt. Die Uhrzeit ist das, wonach man
sucht: Sie steht groß, auf schmalen Bildschirmen und hochkant gleich unter dem Titel. Kernsatz und Text
stehen nebeneinander und sagen deshalb Verschiedenes.

„Zurück“ führt von einem Thema zur Übersicht des Hauses, von dort zum Start.

**WLAN:** Name und Passwort kommen nur am Gerät dazu (`/api/terminal-inhalte`), nie auf den
Handyseiten. Dann steht statt des Fotos der QR-Code zum Verbinden, Netz und Passwort stehen groß an der
Stelle der Zeiten; der QR-Code für das Handy entfällt hier, damit niemand den falschen erwischt. Hat das
Hotel noch nichts eingetragen, verweist die Seite auf die Rezeption.

### Zimmer: `/zimmer`, `/zimmer/<nummer>`

Auf dem Boden alle Zimmer, Appartements und das Ferienhaus, in zwei Zeilen nach Nummer. Oben große
Bilder zum Durchblättern, Name, Art, Personen, Größe, Stockwerk, rechts die Ausstattung mit Symbolen.
Gibt es von einem Zimmer kein Foto, stehen Name, Personen und Größe groß an dessen Stelle.
Ohne Auswahl: Einleitung, was alle Zimmer gemeinsam haben, und die Bilder, die in `zimmer.yaml` unter
`bilder` dafür ausgesucht sind. Am Handy stehen die Zimmer nach Art geordnet untereinander.

### Alpenstudio und Reiterhof: `/kosmetik`, `/reiterhof`, dazu je `/angebote`

Auf dem Boden vier Karten: jeder Partner und seine Angebote. Beim Partner Bilder und Text, rechts
Zeiten und Kontakt. Bei den Angeboten Name, Dauer und Preis, wenn belegt, und der Tag, von dem die
Preise stammen. Am Handy steht beides auf einer Seite.

### Fernsehen: `/fernsehen`

Der Sender groß, in der Sprache des Terminals und als einzige Seite mit Ton. Rechts, was er zeigt
und wann es Nachrichten gibt, darunter der QR-Code; hochkant steht der Text gleich unter dem Bild. In der
Fußleiste leiser, lauter, Ton aus und ganzer Bildschirm; lauter als in `server.ini` erlaubt geht es nicht.
Verbietet der Browser den Ton bis zur ersten Berührung, läuft das Bild stumm, und der Knopf sagt „Ton an“.

Nach 90 Sekunden ohne Berührung (`ton_sekunden` in `server.ini`) geht der Ton aus, damit er nicht in der
leeren Halle weiterläuft. Das Bild bleibt, denn wer fernsieht, tippt nichts an: Unten darin steht „Ton wieder
an“, auch im ganzen Bildschirm. Wer den Ton selbst ausschaltet, bekommt die Schaltfläche nicht zu sehen. Der
Rücksprung kommt hier erst nach zehn Minuten. Ist der Sender nicht erreichbar, steht das da, und das Terminal
versucht es von selbst weiter.

Handy: was das für ein Sender ist und Links zu ihm, kein eigener Stream. Ist das Fernsehen in `server.ini`
abgeschaltet, fehlt das Thema am Terminal und in der Liste am Handy.

### Impressum, Datenschutz, Quellen

Reiner Text zum Blättern; auf dem Boden drei Karten zum Wechseln. Quellen: Liste mit Name, wofür und
Lizenz, wo eine belegt ist, danach der Bildnachweis. Auf dem Handy führt ein Link zu den Lizenzen der
verwendeten Programme (`/lizenzen.txt`, vom Bau erzeugt).

### Handy: Rahmen, Start und schlechtes Netz

In der Vorführung (`demo = ja`) steht ganz oben ein Streifen, der sagt, dass es das Hotel nicht gibt. In breiten
Fenstern führt er auch zur Ansicht für den großen Bildschirm.

Die Adresse ohne Pfad öffnet in der Vorführung auf jedem Gerät gleich die Ansicht für den großen Bildschirm, in
breiten Fenstern auch `/de`, `/it` und `/en` (`handy/big-screen.ts`). Am Handy erscheint sie als Ganzes verkleinert
und lässt sich mit zwei Fingern vergrößern (`terminal/phone-view.ts`). Alle anderen Adressen, also die aus den
QR-Codes, bleiben Handyseiten. Im echten Haus (`demo = nein`) gehört auch die Startadresse den Handys.

Oben Logo und Sprachen, unten Kontakt, Impressum, Datenschutz und Quellen. Die Startseite zeigt Datum,
Temperatur (wie am Terminal mit Ort, Höhe und Uhrzeit der Messung), den Hinweis des Hauses und darunter alle
Themen als Liste. Gibt es den Hinweis nur auf Deutsch, steht in den anderen Sprachen „solo in tedesco“ oder
„in German only“ unter seiner Überschrift.

- **Titel des Fensters:** Überschrift, Thema, Hotel, z. B. „Plima-Schluchtenweg · Wandern · Berghotel
  Muster“, in der Sprache des Gastes. Daran erkennt er die Seite unter seinen Tabs und Lesezeichen.
- **Seitenwechsel:** Danach liegt der Fokus auf der Hauptüberschrift, damit ein Vorleseprogramm die neue Seite
  ansagt. Zu sehen ist davon nichts, und „Zurück“ führt an die alte Stelle.
- **Bis das Programm da ist,** stehen Logo, Name, Telefonnummer und Webseite des Hotels fest in
  `web/index.html`. Zu sehen sind sie erst nach einer Sekunde, damit auf schnellem Netz nichts aufblitzt. Ist
  der Browser zu alt, bleiben sie stehen, mit einem Satz dazu in drei Sprachen.
- **Etwas lässt sich nicht laden:** Alles bleibt in der bisherigen Sprache, darüber steht „Die Seite lässt sich
  gerade nicht laden“ mit „Noch einmal versuchen“. Kommt das Netz zurück, geht es von selbst weiter.
- **Große Schrift:** Wer sie am Gerät eingestellt hat, bekommt sie, solange in eine Zeile noch 14 rem passen
  (`handy/styles.css`). So schmal muss jede Seite noch in die Breite passen: Reihen brechen um, der Text steht
  dann unter seinem Bild. Symbole haben `flex: none`, lange Wörter trennt der Browser nach Silben.

## 4. Prüfen

```
cd web
INFOTERMINAL_PORT=8141 node node_modules/vite/bin/vite.js      # eigener Port, danach stoppen
node scripts/build-content.mjs --teilweise                     # Inhalte einlesen, soweit vorhanden
INFOTERMINAL_PORT=8141 node tests/browser/aufnahme.mjs /de/wetter /it/wetter/berge \
    --groessen tv,4k,zoll15,tablet,hoch,handy,handyklein --ziel <Ordner>
npm run pruefen && npm test
```

`aufnahme.mjs` meldet abgeschnittenen Text, zu kleine Schrift und zu kleine Schaltflächen. Die
Bilder selbst ansehen: Das Werkzeug erkennt keine schlechte Gestaltung. Die Musterantworten der
Schnittstelle liegen je Sprache in `web/tests/muster/`, Zeitpunkt 23.12.2026, 11:45 Uhr; andere Fälle
über `--api`. Ändert sich die Schnittstelle, erzeugt `node tests/browser/muster.mjs` sie neu: Der echte
Server beantwortet dafür jede Anfrage aus seinen Aufzeichnungen.
