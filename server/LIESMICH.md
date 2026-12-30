# Server des Info-Terminals

PHP-Programm ohne fremde Bibliotheken. Es liefert die Seiten aus, beantwortet `/api/…` und
enthält unter `/verwaltung` die Seiten für die Rezeption (Hinweis, Termine, WLAN, Aufrufe) und die
Statusseite. Dieselben Dateien laufen auf dem Gerät (eingebauter PHP-Server) und auf dem
Webspace (Apache). Gebraucht wird PHP 8.1 oder neuer mit `curl`, `json` und `mbstring`.

Verbindlich für alle Antworten ist `web/src/lib/types.ts`, Teil 2.

## Aufbau

```
oeffentlich/            DocumentRoot, der Gesamtbau legt die Oberfläche dazu
  .htaccess             Regeln für Apache auf dem Webspace
  zugang.html           Hinweisseite, solange nur mit Zugangscode hineinkommt, wer hinein soll
  api/index.php         Einstieg der Schnittstelle, eine Zeile
  verwaltung/           Einstieg der Verwaltung, ihr Stylesheet und Skript
privat/                 nie im DocumentRoot; .htaccess darin sperrt alles, falls es doch einmal so ist
  pfade.php             lädt Klassen nach; jeder Einstieg bindet zuerst diese Datei ein
  bin/                  Befehle: kennwort, auffrischen, waechter, pruefen
  vorlagen/             Seiten der Verwaltung
  src/App.php           Ordner, Uhr, Einstellungen, Ablage, Zwischenspeicher
  src/Http/             Anfrage, Antwort und Routes.php: welche Klasse welchen Pfad bedient
  src/Api/              je Pfad der Schnittstelle eine Klasse
  src/Admin/            Verwaltung: Anmeldung, Formulare, Aufrufe, Statusseite
  src/House/            was das Haus selbst einträgt: Hinweis, eigene Termine, WLAN der Gäste
  src/Device/           was vom Gerät kommt: Lebenszeichen, Meldung, Webcam, Vorführ-WLAN; dazu der Wächter
  src/Television/       Relais für das Fernsehen
  src/Source/           je fremde Quelle eine Klasse: Adresse, Frist, Umwandlung
  src/Live/             Zwischenspeicher für die Quellen
  src/Fetch/            Abruf über das Netz oder aus Aufzeichnungen
  inhalte-server.json   vom Bau der Inhalte: Haltestellen, Kennungen der Bergbahnen, bekannte Orte
  nur-terminal/         vom Bau der Inhalte: was nur im Haus zu sehen ist
entwicklung/router.php  bildet .htaccess für den eingebauten PHP-Server nach
server.beispiel.ini     alle Einstellungen mit Standardwerten
tests/
```

## Starten

```
# mit den echten Quellen; als DocumentRoot genügt beim Entwickeln irgendein Ordner, denn fehlen
# darin api/ oder verwaltung/, nimmt der Router die aus dem Quellbaum
php -S 127.0.0.1:8085 -t dist/oeffentlich server/entwicklung/router.php

# mit aufgezeichneten Antworten, die Uhr steht auf dem 23.12.2026, 11:45 Uhr
INFOTERMINAL_AUFZEICHNUNG=$PWD/server/tests/aufzeichnungen \
  php -S 127.0.0.1:8085 -t dist/oeffentlich server/entwicklung/router.php
```

| Umgebungsvariable | Bedeutung | ohne Angabe |
|---|---|---|
| `INFOTERMINAL_KONFIG` | Ordner mit `server.ini` und `geheim.ini` | `konfig/` neben `privat/` |
| `INFOTERMINAL_DATEN` | Ordner für Laufzeitdaten, muss beschreibbar sein | `daten/` neben `privat/` |
| `INFOTERMINAL_AUFZEICHNUNG` | Ordner mit Antworten statt der echten Quellen | echte Quellen |
| `INFOTERMINAL_JETZT` | stellt die Uhr fest, z. B. `2026-12-23T11:45:00+01:00` | echte Uhr; mit Aufzeichnung deren `zeitpunkt.txt` |
| `PHP_CLI_SERVER_WORKERS` | Arbeitsprozesse des eingebauten Servers, im Betrieb 6 bis 8 | einer: Dann blockiert eine langsame Quelle alles |

Auch mit mehreren Arbeitsprozessen kann eine Anfrage hinter einer langsamen warten, obwohl
andere Prozesse frei sind: Der eingebaute Server nimmt Verbindungen an, bevor er weiß, ob er
Zeit hat. Auf dem Webspace gibt es das nicht.

### Befehle

Sie benutzen dieselben Umgebungsvariablen wie der Server und müssen als derselbe Benutzer laufen,
sonst kann er ihre Dateien nicht mehr ändern.

| Befehl | Zweck |
|---|---|
| `php privat/bin/kennwort.php` | setzt das Kennwort der Rezeption, mit dem Zusatz `status` das der Statusseite. Fragt verdeckt oder liest die erste Zeile von stdin. Am eingerichteten Gerät: `sudo infoterminal kennwort [status]`, mit dem Paket ohne Einrichtung ohne `sudo`, im Projektordner `./infoterminal kennwort [status]` |
| `php privat/bin/auffrischen.php` | holt alle Quellen, deren Stand fehlt oder zu alt ist. Nach dem Einschalten, damit nicht der erste Gast wartet. |
| `php privat/bin/waechter.php` | alle fünf Minuten: meldet Ausfälle, räumt auf. Exitcode 1: Im Datenordner lässt sich nichts speichern. |
| `php privat/bin/pruefen.php` | nennt, was in `server.ini` und `geheim.ini` nicht stimmt, ohne Werte aus `geheim.ini`. Der Server muss dafür nicht laufen. Exitcode 1: Es gibt etwas zu berichtigen. |

## Schnittstelle

| Pfad | Klasse in `Api/` | Quellen (Frist) |
|---|---|---|
| `/api/gesund` | `Health` | – ; 503 und `"ok": false`, wenn sich im Datenordner nichts speichern lässt, weil die Platte voll ist oder die Rechte nicht stimmen |
| `/api/konfiguration` | `Configuration` | `server.ini` |
| `/api/terminal-inhalte` | `TerminalContent` | `nur-terminal/`, dazu das WLAN der Gäste, siehe unten; mit Geräteschlüssel |
| `/api/hinweis` | `Notice` | `hinweis.json` |
| `/api/wetter` | `Weather` | `Forecast`, `Bulletin`, `Avalanches` (30 min), `Station` (10 min) |
| `/api/veranstaltungen` | `Events` | `RegionEvents` (60 min), dazu `eigene-termine.json` (sofort) |
| `/api/kalender?id=&tag=` | `Calendar` | dieselben; ein Termin als `text/calendar`, siehe unten |
| `/api/abfahrten?halt=` | `DepartureBoard` | `Departures` (60 s je Haltestelle und Sprache) |
| `/api/bahnen` | `Lifts` | `LiftStatus` (15 min) |
| `/api/verkehr` | `Traffic` | `Traffic` (5 min) |
| `/api/webcam`, `/api/webcam/bild/….jpg` | `Webcam`, `WebcamPicture` | `webcam/` |
| `/api/webcams`, `/api/webcams/bild/….jpg` | `PublicCameras`, `PublicCameraPicture` | `PublicCameras` (10 min), Bilder in `webcams/` |
| `/api/fernsehen/<sprache>.m3u8` | `Television` | reicht den Sender durch, siehe unten; mit Geräteschlüssel |
| `/api/lebenszeichen` | `Heartbeat` | `{"alterSekunden": 42, "zustand": "ruhe"}`, `null` = noch keines; mit Geräteschlüssel |

| `POST` an | Klasse | nimmt an |
|---|---|---|
| `/api/lebenszeichen` | `Heartbeat` | `{pfad, sprache, zustand}` von der Anzeige, jede Minute; `zustand` ist `aktiv`, `ruhe`, `nacht` oder `verdeckt` (die Seite läuft, ist aber nicht zu sehen); mit Geräteschlüssel |
| `/api/meldung` | `DeviceReport` | Zustand des Geräts, alle fünf Minuten, Felder in `geraet/LIESMICH.md`; mit Geräteschlüssel |
| `/api/webcam` | `Webcam` | `bild` und `klein` (JPEG, je höchstens 8 MB), `aufgenommen`, `titel`, `fremde_quelle` (leer = Kamera des Hauses), `beispiel` (`1` = Foto statt der Kamera); mit Geräteschlüssel |
| `/api/zaehlung` | `Count` | `{"thema": "wandern"}`; Kennungen in `TopicCounter` |

`sprache` ist `de`, `it` oder `en`, ohne Angabe `de`. Der Geräteschlüssel steht in der Kopfzeile
`X-Geraeteschluessel`. Fehler kommen als `{"fehler": "…"}` mit dem passenden Status (400 bis 503)
und verraten nie Pfade; Einzelheiten stehen im Fehlerprotokoll.

**Webcam:** Der Server nimmt die Bilder, wie sie kommen, und verkleinert nichts; das Gerät schickt
`klein` in 1280 Pixeln Breite, damit auch der Tagesverlauf groß angetippt scharf ist. Alle zehn
Minuten kommt eines dazu, das sind rund 35 MB am Tag; nach Mitternacht räumt der Wächter sie weg.
Solange keine Kamera eingetragen ist, schickt das Gerät in der Vorführung Fotos mit `beispiel=1`; die
Antwort sagt dann `beispiel: true`, die Statusseite „Beispielbild“. Einen gemeinsamen Verlauf haben nur
Bilder mit gleichem `titel`, gleicher Quelle und gleicher Angabe zu `beispiel`: Mit der ersten echten
Aufnahme sind die Beispielbilder fort. Diese kommen reihum immer wieder und stehen deshalb nur einmal im
Verlauf.

**Webcams der Umgebung:** Welche Kameras von foto-webcam.eu vorkommen, steht in `inhalte/wetter.yaml`. Der
Server holt deren Liste alle zehn Minuten und jedes Bild erst, wenn es jemand sehen will, dann einmal für alle.
So erfährt der Anbieter nichts über die Gäste. Die beiden großen Fassungen kommen aus dem Archiv, weil dort die
Uhrzeit im Namen steht; die kleine gibt es nur als aktuelles Bild. Der Name eines Bilds enthält Kamera,
Zeitpunkt und Größe. Herausgegeben werden nur Bilder der letzten Stunde von Kameras aus den Inhalten: Sonst
bediente sich hier jeder am Archiv. Was der Anbieter verlangt, steht im Kopf von `Source/PublicCameras.php`.

**WLAN der Gäste:** In den Inhalten steht nur der Text (`nur-terminal.yaml`, Eintrag `wlan`). Name und
Passwort setzt `TerminalContent` ein: solange das Vorführ-WLAN des Geräts läuft, die aus
`hausnetz.json`, sonst die aus `wlan.json`. Gibt es beides nicht, fehlt der Eintrag; das Terminal
zeigt dann den gewöhnlichen Abschnitt, der an die Rezeption verweist.

**Kalender:** Die Handyseite öffnet die Adresse als gewöhnlichen Link. Die Datei kommt vom Server,
weil Safari auf dem iPhone mit einer im Browser erzeugten nichts anfangen kann. Es gibt nur
Veranstaltungen, die gerade in `/api/veranstaltungen` stehen, an ihren Tagen; alles andere ist 404.
Ohne bekanntes Ende dauert ein Termin zwei Stunden.

**Zählung:** je Tag und Thema eine Zahl, sonst nichts. Das Hotel sieht sie unter
`/verwaltung/aufrufe`. Mehr als 60 Aufrufe in einer Minute zählt der Server nicht; die Grenze gilt für
alle zusammen, weil eine je Gast dessen IP-Adresse bräuchte. Was von einer fremden Webseite kommt, lehnt
er ab und zählt es auch nicht in die Grenze.

**Relais für das Fernsehen:** Rückfallweg, falls das Hausnetz den Sender sperrt, und nur für das
Terminal. Stünde es allen offen, verbreitete das Hotel den Sender weiter. Es schreibt die
Wiedergabelisten um und reicht die Segmente durch, ohne sie zu speichern. Jede Adresse in einer
Liste ist unterschrieben, abrufbar sind also nur die drei Streams aus `server.ini` und was deren
Listen nennen, und nur vom Server des Senders. Höchstens zwei schauen gleichzeitig zu, der dritte
bekommt 503. Über das Relais läuft je Zuschauer der ganze Datenstrom, rund 5 Mbit/s.

## Verwaltung und Status

Hinweis, Termine, WLAN und Aufrufe öffnet das Kennwort der Rezeption, `/verwaltung/status` nur das
andere; das für den Status gilt auch für alle übrigen Seiten. In `geheim.ini` stehen nur Prüfsummen. Ohne
Kennwort bleibt die Seite zu.

- Eine Anmeldung gilt acht Stunden. Läuft sie beim Schreiben ab, bleiben die Eingaben erhalten, und nach
  dem Anmelden steht über dem Formular, dass sie noch nicht gespeichert sind.
  Ein neues Kennwort beendet alle Anmeldungen, die das alte benutzt haben.
- Unter der Anmeldung steht, wer hilft, wenn das Kennwort vergessen ist: `betreuung` unter `[allgemein]`,
  auf Wunsch mit Telefonnummer. Läuft der Server auf dem Gerät, steht der Befehl dabei.
- Ab dem fünften Fehlversuch wartet ein Internetanschluss 1, 5, 15, dann jeweils 60 Minuten.
  Gespeichert wird statt der IP-Adresse eine Prüfsumme mit zufälligem Zusatz, für einen Tag.
- Rezeption und Gäste haben oft denselben Anschluss. Damit niemand das Personal aussperrt, zählt ein
  Browser für sich, sobald sich darin jemand richtig angemeldet hat. Daran erinnert ein Jahr lang ein
  Cookie mit einer unterschriebenen Zufallsnummer (`KnownDevice`); angemeldet ist damit niemand. Ein
  neues Kennwort macht alle Browser wieder unbekannt.
- Alles funktioniert ohne JavaScript; `verwaltung.js` zählt Zeichen und zeigt die Vorschau beim
  Tippen, und „Zurück“ holt damit nach dem Speichern den neuen Stand und nach dem Abmelden die Anmeldung statt
  der Seite, die der Browser noch im Speicher hat. Ein Formular, aus dem noch nichts
  gespeichert ist, bleibt stehen, wie es war; hat inzwischen jemand im selben Tab gespeichert, heißt es
  darüber statt „Das steht gerade am Terminal“ nur noch „Das stand am Terminal, als Sie diese Seite
  geöffnet haben“. Was in einem anderen Tab oder an einem anderen Gerät gespeichert wird, erfährt eine
  offene Seite erst, wenn sie neu geladen wird.
  Die Vorschau bricht an denselben Stellen um wie der Zettel auf der Startseite des Terminals bei
  1920 × 1080 und wird wie er kleiner, wenn der Text nicht hineinpasst; gewarnt wird erst, wenn auch
  das nicht reicht. Bei 3840 × 2160 läuft Inter etwas schmaler, dort passt eher mehr hinein. Wer
  Maße in `web/src/terminal/start/TodayGlance.svelte` ändert, ändert sie bei `.zettel` in
  `verwaltung.css` mit.
- Nachgefragt wird einmal (`Form::ask()`): zu jeder Übersetzung, die noch die alte ist, obwohl der deutsche
  Text neu ist; wenn jemand den Hinweis oder Termin geändert oder den Termin gelöscht hat, während das
  Formular offen stand; und wenn es genau denselben Termin schon gibt. Das Formular kommt dann mit den
  Eingaben zurück, gespeichert ist nichts. Was es schon gefragt hat, steht im versteckten Feld `gefragt`; wer
  es damit noch einmal schickt, hat geantwortet. Was beim Öffnen gespeichert war, sagt das Feld `stand`
  (`Form::isOutdated()`).
- Ein neuer Termin bekommt seine Kennung schon mit dem leeren Formular, ein Doppeltipp auf „Speichern“ ergibt
  deshalb nur einen. Gehört sie inzwischen einem anderen Termin, weil „Zurück“ dasselbe Formular noch einmal
  gezeigt hat, bekommt der neue eine eigene (`EventPage::newKey()`), und beide bleiben.
- Ein Termin, von dem nichts mehr bevorsteht, lässt sich nicht speichern. Das gilt auch für heute, wenn die
  Uhrzeit vorbei ist (`OwnEvents::next()`); in der Liste steht er dann unter „Vergangene Termine“.
- Fällt ein Tag einer Reihe aus, nennt das Formular diesen Tag. Ein Doppeltipp oder ein Fenster von gestern
  sagt deshalb nicht den nächsten ab. Trifft der zweite Tipp schon die neue Seite, steht dort an derselben
  Stelle der Knopf für den nächsten Tag; er reagiert darum erst nach 0,6 Sekunden (`noch-taub` in
  `verwaltung.css`).
- Meldet sich die Anzeige nicht mehr, steht das nach jeder Änderung in der Rückmeldung
  (`Page::backIfSilent()`). Sonst wartet das Personal vor dem Terminal vergeblich.
- Die Statusseite rechnet mit der Uhr des Servers. Fehlt eine Angabe ganz, etwa weil sich das
  Gerät noch nie gemeldet hat, steht dort nicht „alles läuft“.

**Ausfallmeldung** (`[ausfallmeldung]` in `server.ini`): Meldet sich die Anzeige in der
Betriebszeit länger als `nach_minuten` nicht, schickt der Wächter eine Mail, und eine zweite,
sobald sie wieder da ist. Nimmt der Mailserver sie nicht an, versucht er es einen Tag lang weiter.
Ist die Meldung abgeschaltet, stehen die Texte nur auf der Statusseite. Außerhalb der Betriebszeit
beginnt kein Ausfall, und auch nicht, solange sich noch nie eine Anzeige gemeldet hat. Kann der Server
nichts speichern, kommt kein Lebenszeichen mehr an, und er kann sich auch keine Meldung merken: Dann
nennt die Mail diesen Grund und kommt jeden Tag wieder, bis es behoben ist.

## Ordner für Laufzeitdaten

Alles in `INFOTERMINAL_DATEN` legt der Server selbst an. Angaben zu Gästen sind nicht dabei.

| Datei | Inhalt | bleibt |
|---|---|---|
| `hinweis.json`, `eigene-termine.json`, `wlan.json` | Einträge des Hauses, siehe unten | bis gelöscht; Termine bis 30 Tage nach dem letzten Tag |
| `quellen/` | Zwischenspeicher | 30 Tage ohne Abruf |
| `webcam/` | letztes Bild groß und klein, Tagesverlauf aus den kleinen, `aktuell.json` | Verlauf nur heute |
| `webcams/` | Bilder der fremden Webcams | eine Stunde |
| `lebenszeichen.json`, `geraet.json` | letzte Meldung von Anzeige und Gerät | bis zur nächsten |
| `waechter.json` | laufender Ausfall, die letzten zehn Meldungen | immer |
| `zaehlung.json` | QR-Aufrufe je Tag und Thema | 400 Tage |
| `sitzungen.json` | Anmeldungen, Prüfsumme statt Kennzeichen | acht Stunden |
| `anmeldeversuche.json` | Fehlversuche, ohne IP-Adresse | ein Tag |
| `fernsehen.json` | Relais: zufällige Nummern der Zuschauer, Schlüssel für die Unterschriften | immer |

`wlan.json` und `sitzungen.json` legt der Server mit den Rechten 0600 an, auch die Sicherungskopie
einer beschädigten. In den Sitzungen kann ein Passwort stehen, das noch nicht gespeichert ist.

Auf dem Gerät liegt daneben, was dessen eigenes Programm braucht. Gelesen wird davon nur
`hausnetz.json` (`Device/Hotspot.php`): Solange das Vorführ-WLAN läuft, führen die QR-Codes zu der
Adresse darin, und am Terminal stehen seine Zugangsdaten.

## Dateien des Hauses

Alle pflegt die Rezeption über `/verwaltung`. Der Server liefert eine Änderung sofort aus. Am Terminal
steht sie, sobald es das nächste Mal fragt: ein Hinweis nach höchstens einer Minute, ein Termin nach
zwei Minuten, das WLAN, sobald jemand „Unser Haus & Zimmer“ öffnet. Ist eine Datei beschädigt, bleibt
die Anzeige ohne sie. Leere Texte auf Italienisch oder Englisch fallen auf Deutsch zurück, die Antwort nennt die
tatsächliche Sprache in `textSprache`.

### `hinweis.json`

```json
{
  "text": { "de": "Heute kein Abendessen", "it": "Oggi niente cena", "en": "" },
  "bis": "2026-12-23T21:00"
}
```

`bis` ist ein Zeitpunkt (ohne Zeitzone gilt Südtiroler Zeit), ein Tag wie `"2026-12-23"`
(gilt bis Mitternacht) oder `null` (gilt, bis jemand den Hinweis löscht). Kein Hinweis: Datei
fehlt oder alle Texte sind leer.

### `wlan.json`

```json
{ "name": "Name des WLANs", "passwort": "sein Passwort", "art": "WPA" }
```

`art` ist `"WPA"` oder `"offen"`, dann ohne Passwort. Der Name hat höchstens 32 Byte, das Passwort 8
bis 63 Zeichen, nur solche, die es auf einer englischen Tastatur gibt. Stimmt etwas davon nicht, gilt
die Datei als leer: Lieber kein QR-Code als einer, mit dem sich niemand verbinden kann.

### `eigene-termine.json`

Eine Liste, auch mit nur einem Eintrag:

```json
[
  {
    "id": "grillabend",
    "titel": { "de": "Grillabend", "it": "Grigliata", "en": "" },
    "text": { "de": "Auf der Terrasse.\nBei Regen im Haus.", "it": "", "en": "" },
    "ort": "Terrasse",
    "datum": "2026-12-23",
    "von": "18:30",
    "bis": null,
    "wiederholung": "woechentlich",
    "wochentage": [3],
    "bisDatum": null,
    "faelltAus": ["2026-12-30"]
  }
]
```

| Feld | Bedeutung |
|---|---|
| `id` | Buchstaben, Ziffern, Bindestrich, höchstens 40 Zeichen. Steht mit vorangestelltem `h-` in der Adresse und darf sich nicht ändern. Fehlt sie, entsteht eine aus Titel und Datum. |
| `titel` | Pflicht, wenigstens auf Deutsch |
| `text` | darf leer sein; jede Zeile wird ein Absatz |
| `ort` | Text oder `null` |
| `datum` | Pflicht, `JJJJ-MM-TT`: Tag oder erster Tag der Reihe |
| `von`, `bis` | `HH:MM` oder `null`; ohne `von` gilt der Termin als ganztägig. Liegt `bis` vor `von`, endet er nach Mitternacht. |
| `wiederholung` | `null`, `"taeglich"` oder `"woechentlich"` |
| `wochentage` | nur bei `"woechentlich"`: 1 = Montag bis 7 = Sonntag. Leer: Wochentag von `datum`. |
| `bisDatum` | letzter Tag. Ohne Wiederholung: mit `von` an jedem dieser Tage zur selben Uhrzeit, ohne `von` ganztägig über alle Tage. Mit Wiederholung: das Ende der Reihe. `null` = eintägig bzw. ohne Ende |
| `faelltAus` | Tage, an denen eine Reihe ausfällt; darf fehlen. Eine Reihe ist alles, was an mehreren Tagen je einmal stattfindet, auch mehrere Tage mit Uhrzeit ohne Wiederholung. Es zählen nur Tage, die dazugehören; vergangene verschwinden von selbst. |

Einträge ohne Titel oder ohne gültiges `datum` werden übergangen. Wer die Dateien aus einem
Programm ändert, nimmt `Storage::update()`: Es sperrt, schreibt in einem Zug und hebt eine
beschädigte Datei als `….defekt` auf.

## Zwischenspeicher

Geholt wird nur, wenn jemand fragt und der Stand älter ist als seine Frist. Je Quelle liegt
eine Datei in `INFOTERMINAL_DATEN/quellen/`:

```json
{
  "format": 1,
  "geholt": "2026-12-23T11:45:00+01:00",
  "versuch": "2026-12-23T12:20:00+01:00",
  "fehlerInFolge": 1,
  "naechsterVersuch": "2026-12-23T12:21:00+01:00",
  "fehler": [{ "zeit": "2026-12-23T12:20:00+01:00", "meldung": "HTTP 503" }],
  "umwandlung": "9f3c01aa",
  "etag": "\"abc\"", "geaendert": null,
  "daten": {}
}
```

- Fragen mehrere gleichzeitig, holt einer. Die anderen bekommen den alten Stand sofort; nur
  wenn es keinen gibt oder er älter ist als die doppelte Frist, warten sie auf den einen.
- Nach einem Fehler bleibt der letzte Stand erhalten und gilt als `veraltet`. Der nächste
  Versuch folgt nach 1, 2, 5 und dann alle 10 Minuten. Lässt sich schon der Name der Quelle
  nicht auflösen (kein Internet), bleibt es bei einer Minute: Das belastet niemanden. Ist das
  Netz wieder da, zählen diese Versuche nicht mit. Ebenso, wenn der Namensdienst gar nicht
  antwortet, etwa weil der Router läuft, aber selbst keine Verbindung hat.
- Lawinenbericht, Wetterbericht und Verkehrsmeldungen antworten oft nur mit „unverändert“. Das gilt nur,
  solange dasselbe Programm fragt, das den Stand umgewandelt hat: `umwandlung` ist eine Prüfsumme über
  `src/Source/`, `Text.php` und `Clock.php`. Ändert eine Aktualisierung daran etwas, wird jede Quelle bei der
  nächsten Frage einmal ganz geholt; bis das gelingt, bleibt der alte Stand.
- Ein Fehler ist auch eine Antwort, die ankommt, aber nichts Verständliches enthält, etwa weil die
  Quelle Felder umbenannt hat. Sonst läse der Gast „keine Meldung“, wo es keine Auskunft gibt.
- `LiveCache::report()` liefert für die Statusseite alles außer den Daten; das Protokoll
  enthält die letzten 20 Fehler je Quelle. Was an `server.ini` und `geheim.ini` nicht stimmt,
  sagt `App::settingsProblems()`, ohne Werte aus `geheim.ini` zu nennen.
- „Alle Quellen neu holen“ auf der Statusseite fragt auch Quellen, die nach einem Fehler gerade
  warten, aber jede höchstens einmal in der Minute.
- Die Dateien darf man jederzeit löschen. Mit Aufzeichnungen heißt der Ordner
  `quellen-aufzeichnung/`, damit sie nie als echte Daten erscheinen.

## Auf dem Webspace

`konfig/` und `daten/` liegen dort neben `privat/`, also außerhalb des DocumentRoot. Variablen
braucht es nicht. Nach dem ersten Hochladen ist die Seite für alle zu, bis Schritt 3 sie öffnet. Die Domain darf
deshalb auch schon vorher auf den Ordner zeigen, selbst wenn die Verwaltung des Webspace ihn dabei leer anlegt.

1. Einstellungen auf dem eigenen Rechner anlegen, außerhalb des Projekts. Für die Vorführung macht das
   `werkzeuge/vorfuehrung.sh <neuer Ordner>`, samt Zugangscode, Kennwörtern und Dateien für den Laptop. Für den
   Betrieb von Hand: Kennwörter setzt `INFOTERMINAL_KONFIG=<Ordner> php server/privat/bin/kennwort.php [status]`,
   der `geraeteschluessel` ist derselbe wie in der `geheim.ini` des Geräts, und `pruefen.php` daneben nennt
   Tippfehler, bevor etwas hochgeladen ist.
2. `werkzeuge/bauen.sh`, dann `werkzeuge/hochladen.sh`. Der Ordner für die Vorführung ist eingetragen, ein
   anderer kommt mit `--ziel <Ordner>` dazu. Das zeigt nur, was es täte; `--wirklich --erstmals` überträgt zum
   ersten Mal, später genügt `--wirklich`. Danach steht da, ob die Seite verschlossen oder für alle offen ist.
3. Die Einstellungen von Hand übertragen, mit `sftp` in einer einzigen Anmeldung. Die Rechte bringen die Dateien
   mit, `geheim.ini` liest nur der Besitzer:

   ```
   put webspace/konfig/server.ini <Ordner>/konfig/
   put webspace/konfig/geheim.ini <Ordner>/konfig/
   put webspace/zugang/* <Ordner>/zugang/
   ```

   Die letzte Zeile öffnet die Seite für alle mit dem Code. Im Betrieb stattdessen `<Ordner>/zugang/` samt
   Inhalt löschen, dann ist sie für alle offen, siehe [Zugangsschutz](#zugangsschutz). Darin liegt auch eine
   `.htaccess`, die `ls` nicht zeigt; `sftp` braucht deshalb drei Zeilen:

   ```
   rm <Ordner>/zugang/*
   rm <Ordner>/zugang/.htaccess
   rmdir <Ordner>/zugang
   ```
4. Domain oder Subdomain auf `<Ordner>/oeffentlich` zeigen lassen, PHP 8.1 oder neuer, dann das
   Zertifikat holen. Ohne geht nichts: `.htaccess` leitet alles auf HTTPS um. Dazu sagt sie jedem Browser
   mit `Strict-Transport-Security`, dass er 30 Tage lang nur noch verschlüsselt kommen darf; ist das
   Zertifikat in dieser Zeit ungültig, sieht der Gast eine Warnung, die er nicht übergehen kann. Hat es
   sich ein paar Mal von selbst erneuert, die Dauer auf ein Jahr erhöhen (`max-age=31536000`).
   Nimmt die Verwaltung des Webspace keinen Ordner im Ordner als Ziel an, per SFTP daneben eine Verknüpfung
   anlegen und diese als Ziel eintragen, etwa
   `symlink infoterminal/oeffentlich public_html/infoterminal-web`. Mit Apache 2.4 am 25.12.2026
   nachgestellt: Alles läuft, auch der Zugangsschutz.
5. Cronjob in der Verwaltung des Webspace, alle fünf Minuten:
   `/usr/bin/php84 <Heimatordner>/<Ordner>/privat/bin/waechter.php`. Er gibt nur etwas aus, wenn
   etwas geschehen ist. So heißt PHP 8.4 dort auf der Kommandozeile, Stand 25.08.2026.
6. Prüfen: `/api/gesund` nennt die Fassung, `/verwaltung/status` alles Übrige, auch ob das
   Fernsehen eingeschaltet ist. Ist die Seite verschlossen, muss die Startseite ohne Code mit 403 antworten.

In `server.ini` gehört mindestens:

| | Vorführung | Betrieb |
|---|---|---|
| `oeffentliche_adresse` | die Subdomain für die Vorführung | die eigene Domain |
| `demo` | `ja` | `nein` |
| `aktiv` unter `[fernsehen]` | ohne Eintrag, also aus | `ja` erst mit der schriftlichen Erlaubnis des Senders, dazu seine Adressen |
| `betrieb_von`, `betrieb_bis` | beide leer: Sonst bleibt der Schirm schwarz, wenn jemand spät am Abend probiert | wie mit dem Hotel vereinbart |
| `referer` unter `[quellen]` | ohne Eintrag | die eigene Adresse |
| `[ausfallmeldung]` und Cronjob | ohne: Der Laptop ist meistens aus | eingeschaltet, `absender` mit einer Adresse der eigenen Domain |

### Zugangsschutz

Solange nur das Hotel die Seite sehen soll, liegt neben `oeffentlich/` ein Ordner `zugang/`. Jede leere Datei
darin ist ein Code und heißt so wie er, z. B. `zugang/abcd-efgh`. Die Regeln dazu stehen in der `.htaccess`. Das
erste Hochladen legt den Ordner ohne Code an, dann kommt niemand hinein.

- Ohne Code antwortet der Server auf alles mit 403 und der Hinweisseite `zugang.html`, auch auf Bilder und
  Inhalte. Ausgenommen sind `/api/` und `/verwaltung`, die selbst prüfen, wer etwas darf, dazu Logo und
  Schriften, die auch die Verwaltung braucht, und `/.well-known/`, damit sich das Zertifikat erneuern kann.
  Offen bleibt damit, was die Schnittstelle jedem sagt: Wetter, Busse, Verkehr, Termine, der Hinweis des Hauses
  und die Einstellungen der Anzeige. Die Bilder aller Webcams gibt es nur mit Code; hochladen darf das Gerät
  seines ohne.
- Wer `?zugang=<Code>` mitbringt oder ihn auf der Hinweisseite eintippt, bekommt ein Cookie und kommt ein Jahr
  lang ohne herein. Das Terminal nimmt den Code aus seiner eigenen Adresse (`adresse` in `geraet.ini`), gibt ihn
  in jedem QR-Code weiter und zeigt ihn daneben zum Abtippen.
- Kleinbuchstaben und Ziffern, vier und vier mit Bindestrich, ohne die verwechselbaren `i`, `l`, `o`, `0` und
  `1`: Mehr passt neben den QR-Code nicht hinein. Mehrere Codes gelten nebeneinander.
- Eine Datei löschen heißt: Dieser Code gilt sofort nicht mehr, auch nicht für Handys, die schon drin waren.
  Den Ordner löschen heißt: Die Seite ist öffentlich.
- Code wechseln: neue Datei anlegen, am Gerät in `geraet.ini` eintragen und neu starten, dann die alte löschen.
  Das Cookie zum neuen Code holt sich die Anzeige selbst. Bliebe am Gerät der alte stehen, liefe der Bildschirm
  aus seinem Vorrat weiter, bekäme aber keine neue Fassung mehr, und die QR-Codes führten auf die Hinweisseite.
  `infoterminal status` und `diagnose` melden das.
- Ein Kennwort ist der Code nicht. Er steht am Bildschirm und in den Protokollen des Webspace und hält
  Neugierige und Suchmaschinen ab.
- Der Ordner liegt nicht in `konfig/`, weil Apache dort womöglich nicht hineinsieht: Er läuft auf dem Webspace
  unter einem anderen Benutzer. Dann stünde die Seite offen, ohne dass es jemand merkt. Kann er `zugang/` zwar
  sehen, aber nicht lesen, bleibt sie zu.
- Die Seite gibt es nur unter ihrer eigenen Domain. Führt noch eine andere Adresse auf den Ordner, etwa weil sie
  auf `public_html` zeigt, antwortet `oeffentlich/` dort auf alles mit 403, auch wenn es kein `zugang/` gibt.
- Der eingebaute Server in der Vorführung auf dem Gerät kennt den Schutz nicht.

### Was `hochladen.sh` in Ruhe lässt

Es überschreibt und löscht nie etwas in `konfig/`, `daten/` und `zugang/`, bis auf die `.htaccess` aus
`privat/`, die es dort hineinlegt: Zeigt die Domain einmal auf den falschen Ordner, bleiben Kennwörter, Codes
und das WLAN der Gäste trotzdem zu. Ist `zugang/` gelöscht, legt es ihn nicht wieder an. Reißt eine
Übertragung ab, wiederholen, wie das Skript es sagt: Ein Schloss, das schon liegt, bleibt dabei liegen. Strg-C
hält sie nicht an, sonst läge oben womöglich eine halbe Datei.

## Erweitern

**Neuer Pfad:** Klasse in `src/Api/` mit der Schnittstelle `Http\Handler` anlegen und in
`Http/Routes.php` eintragen. Platzhalter: `/api/webcam/bild/{datei}.jpg`, zu lesen mit
`$request->param('datei')` und immer selbst zu prüfen. Nur für das Gerät:
`$app->requireDevice($request)` in der ersten Zeile. Absagen mit `throw new HttpError(400, '…')`;
dieser Text geht nach außen. Live-Daten antworten mit `Response::live()`, alles andere mit
`Response::json()`.

**Neue Quelle:** Klasse in `src/Source/`, die `Live\Source` erweitert, und ein Eintrag in
`Source/Catalog.php`, sonst fehlt sie auf der Statusseite und beim Auffrischen. `parse()` macht aus
der Antwort eine Zwischenform mit allen Sprachen, `present()` wählt beim Ausliefern Sprache und
Zeitraum. Ändert sich die Zwischenform, `FORMAT` erhöhen, sonst liest der neue Code alte Stände. Sind
Einträge da, aber keiner ist lesbar, wirft `parse()` ein `UnusableAnswer`, ebenso, wenn überall ein Feld
fehlt, ohne das etwas Falsches am Bildschirm stünde (ohne Beginn hieße jede Veranstaltung „ganztägig“).
`tests/faelle/formatwechsel.php` prüft das für jede Quelle.

**Neue Seite der Verwaltung:** Klasse in `src/Admin/`, die `Page` erweitert, Vorlage in
`vorlagen/`. Anmeldung und Schutz vor fremden Formularen erledigt `Page`; das Formular braucht dafür
das Feld `schutz`. Damit die Eingaben eine abgelaufene Anmeldung überstehen, heißt der Knopf
`name="aktion" value="speichern"`. In Vorlagen geht jede Ausgabe durch `$e()`. Die Content-Security-Policy
setzt `View`, sie erlaubt weder eingebettete Skripte noch `style="…"`.

**Regeln in `.htaccess`:** immer auch in `entwicklung/router.php` ändern, außer denen für HTTPS, den
Zugangsschutz und den falschen Ordner. `tests/faelle/auslieferung.php` stellt beiden dieselben Fragen.
Einstellungen für PHP selbst, etwa die Grenzen für Uploads, stehen in `oeffentlich/api/.user.ini` und
`oeffentlich/verwaltung/.user.ini`; auf dem Gerät gibt `infoterminal` sie beim Start mit.

Die Uhrzeit kommt immer aus `$app->clock`, nie aus `time()` oder `new DateTime()`. Sonst
stimmen Tests und Bildschirmtests nicht.

## Eigenheiten der Quellen

- **Vorhersage (Open Data Hub):** Tageswerte tragen Mitternacht in Weltzeit, im Winter also
  23:00 Uhr des Vortags. Ein Drei-Stunden-Wert beschreibt die drei Stunden *bis* zu seinem
  Zeitpunkt. Die Kopfzeile `Referer` ist laut Dokumentation des Dienstes Pflicht (`[quellen] referer`).
- **Wettercodes:** `v` bis `z` sind Gewitter mit starken Schauern, Schneeregen und Schneefall,
  belegt durch die amtlichen Symbolbilder. Bezeichnungen in `Source/WeatherCodes.php`.
- **Landeswetter:** „morgen“ des Berichts ist nach Mitternacht schon heute; gewählt wird nach Datum.
- **Lawinen:** Die Grenze zwischen Ortlergruppe (IT-32-BZ-14) und Ultental (IT-32-BZ-15) läuft
  durchs Tal. Gezeigt wird die Region mit der höheren Stufe, bei Gleichstand die Ortlergruppe.
  Ohne Bericht antwortet der Dienst mit 404. Von Mai bis Oktober ist das kein Ausfall, von November bis
  April schon: In diesen Monaten rechnet auch die Oberfläche mit Schnee. Vor dem ersten und nach dem
  letzten Bericht des Winters steht deshalb eine Störung auf der Statusseite, die keine ist; der Satz
  dabei sagt das.
- **Umkreis der Veranstaltungen:** Zwei Listen werden zusammengelegt: das ganze Programm des Tourismusvereins
  Latsch-Martell und alles in 40 km Umkreis (`RADIUS` in `RegionEvents`), das in den nächsten 30 Tagen läuft.
  Gefragt wird nur nach den nötigen Feldern (`fields`), das hält die Antworten klein. `entfernung` nennt ganze Kilometer
  Luftlinie vom Haus (Lage aus `inhalte/haus.yaml`), `null` heißt unbekannt oder im Haus. Einschränken tut erst
  die Oberfläche.
- **Veranstaltungen (Open Data Hub):** Die offenen Daten sind gekürzt. Beschreibung, Preis und
  Treffpunkt fehlen fast immer; sie erscheinen von selbst, sobald sie freigegeben sind. `web` ist die
  Seite zu genau dieser Veranstaltung, `veranstalter.web` die allgemeine Adresse des Veranstalters.
  Auf Englisch mischt die Quelle deutsche und italienische Adressen und nennt die Orte im Text meist auf
  Italienisch. Geliefert werden die Namen der übrigen englischen Seiten: die Orte auf Deutsch, das Tal als
  „Martell Valley“ (`ENGLISH` in `RegionEvents`).
- **Ort einer Veranstaltung:** Oft nennt die Quelle nur den Ortsteil. „Waldberg“ sagt keinem Gast, dass es beim
  Hotel Waldheim losgeht; das verraten nur die Koordinaten. Liegen sie höchstens 100 m neben einem bekannten Ort,
  ist er der `ort`, sonst bleibt der Ortsteil. Die bekannten Orte stehen in `inhalte-server.json` und kommen aus
  den Inhalten (`web/scripts/venues.mjs`). Nennt der Ort schon die Gemeinde („Biathlonzentrum Martell“), ist
  `gemeinde` `null`.
- **Reihen:** `reihe` nennt den ersten und letzten Tag, an dem eine Veranstaltung jeden Tag am Stück
  läuft, sonst `null`. Gebildet wird sie beim Einlesen aus allen Terminen, auch den vergangenen; in
  `termine` stehen nur künftige, und höchstens zwölf je Veranstaltung. Gibt es mehr, nennt `termineBis`
  den letzten Tag, bei eigenen Terminen ohne Ende steht dort `offen`; sonst `null`. Steht bei einem
  eigenen Termin noch ein Tag bevor, an dem er ausfällt, ist `reihe` ebenfalls `null`.
- **Fahrplan (EFA):** Auf Englisch liefert die Auskunft italienische Namen und keine Meldungen.
  Englisch bekommt deshalb die deutschen Daten, nur Meran und Bozen heißen wie in den Inhalten Merano
  und Bolzano. Nach der letzten Fahrt nennt die Auskunft die ersten des nächsten Tages; eine leere Antwort
  heißt also nie „heute fährt nichts mehr“, sondern gilt als Ausfall.
- **Bus in Gand:** Einzelne Fahrten halten zweimal, vor und nach dem Umweg über Martell Dorf. Die
  Quelle nennt beide Male das Endziel; der erste Halt bekommt deshalb das Dorf als Ziel (`LOOPS` in
  `Departures`). Der Bus nach Schlanders hält immer am Bahnhof Goldrain, nur steht das nicht im
  Endziel; in Gand heißt es deshalb „Schlanders über Goldrain“ (`VIA`).
- **Bergbahnen (Open Data Hub, `IsOpen`):** Das Feld pflegt der Tourismusverein von Hand. Es
  sagt, ob die Bahn in dieser Saison fährt, nicht, ob sie gerade in der Pause ist oder wegen Wind
  steht. Die Oberfläche richtet sich deshalb nach dem Fahrplan in den Inhalten und nimmt von hier nur
  „geschlossen“.
- **Verkehr:** `messageStatus` heißt nur „soeben aktualisiert“ und taugt nicht als Filter; es
  zählen Beginn und Ende. Wann eine Meldung entstand, verrät die Quelle nicht, `gemeldet` ist
  deshalb immer `null`. Englisch gibt es nicht, geliefert wird der deutsche Text. Irgendwo im Land ist
  immer etwas gesperrt, eine leere Liste gilt deshalb als Ausfall. Ob gesperrt ist, sagt `messageGradId`;
  eine unbekannte Kennung darin gilt als Hinweis und steht im Fehlerprotokoll.
- **Verkehr, was fehlt:** Pässe mit „Keine Beschränkungen.“, Verbote nur für Lastwagen und Regeln, die
  seit über zwei Jahren ohne Ende dastehen. Ist irgendetwas gesperrt, bleibt die Meldung immer
  (`concernsGuests()`). Meldungen zu Radwegen tragen `art: "radweg"`.

## Tests

```
php server/tests/run.php              # alles, etwa 20 Sekunden
php server/tests/run.php wetter       # nur Dateien, deren Name „wetter“ enthält
INFOTERMINAL_TESTPORT=9101 php server/tests/run.php
```

Exitcode 0 heißt bestanden. Die Tests brauchen kein Netz. Sie starten eigene Dienste auf
127.0.0.1, Ports 8101 bis 8104, und beenden sie wieder. Ist Apache mit PHP-Modul installiert,
prüfen sie die `.htaccess` an einem eigenen Apache ohne besondere Rechte; sind Node und
`web/node_modules` da, prüft TypeScript alle Antworten gegen `types.ts`. Fehlt eines davon,
steht der Fall als übersprungen da.

| Hilfe in `tests/` | wofür |
|---|---|
| `Bench` (`pruefstand.php`) | Server im selben Prozess mit eigenem Datenordner, Cookies und gestellter Uhr. Für fast alles das Richtige. |
| `Site` (`probebau.php`) | vollständiger kleiner Bau hinter dem echten Router und Apache |
| `source()` (`quelle.php`) | nachgestellter fremder Dienst und Fernsehsender |
| `onFullDisk()` (`hilfen.php`) | führt einen Befehl aus, als wäre die Platte voll |

`tests/faelle/hochladen.php` prüft `werkzeuge/hochladen.sh` gegen einen Ordner, der den Webspace
spielt, mit erfundenem Zugang.

**Neue Aufzeichnung:** Antwort der Quelle unter dem Namen der Anfrage ablegen, z. B.
`abfahrten-gand-de.json` (Name und Adresse stehen in `requests()` der Klasse), und den
Zeitpunkt in `zeitpunkt.txt` eintragen. Bilder enden auf `.jpg` (`webcam-meran.jpg`). Die Erwartungen in `tests/faelle/` gehören zum Stand
vom 23.12.2026; für einen anderen Zeitpunkt besser einen eigenen Ordner anlegen. Was an dem Tag nicht
vorkam, aber vorkommt, liegt gekürzt in `aufzeichnungen/sonderfaelle/`.
