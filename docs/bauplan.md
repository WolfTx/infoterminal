# Bauplan Infoterminal

Dieses Dokument legt fest, wie das Infoterminal gebaut ist: Aufbau, Konventionen, Schnittstelle und
Prüfungen. Was die einzelnen Seiten zeigen, steht in [seiten.md](seiten.md), wie man ein anderes Haus
einrichtet, in [anpassen.md](anpassen.md).

## 1. Ziel

Ein Fernseher mit Touchrahmen in der Empfangshalle zeigt Gästen, was sie für den Aufenthalt brauchen, und
jede Seite lässt sich per QR-Code aufs Handy mitnehmen. Optimiert für 65 Zoll, skaliert bis zum Tablet.

Zwei Betriebsarten, derselbe Code, nur die Einstellungen unterscheiden sich. Die Vorführung geht mit und
ohne Webserver; ohne ist sie der Ersatz, falls der Webspace ausfällt:

| | Vorführung mit Webserver | Vorführung ohne | Betrieb (später) |
|---|---|---|---|
| Server (PHP + statische Dateien) | Webspace, mit Zugangscode verschlossen oder offen | läuft auf dem Gerät selbst | Webspace, eigene Domain |
| Anzeige | Chromium im Vollbild auf einem Linux-PC | dasselbe | Kiosk-Modus auf dem Mini-PC |
| QR-Codes führen auf | `https://vorschau.example/…`, mit dem Code | Adresse des Geräts im Hausnetz (oder im eigenen Vorführ-WLAN) | `https://berghotel-muster.example/…` |
| Fernsehsender | nur mit schriftlicher Erlaubnis | nur mit schriftlicher Erlaubnis | nur mit schriftlicher Erlaubnis |

## 2. Verzeichnisse

```
infoterminal               Startbefehl (ruft geraet/infoterminal.py)
inhalte/                   Inhalte in YAML (DE/IT/EN), Bilder, Touren (GPX). Quelle der Wahrheit.
web/                       Web-App: Svelte 5, Vite, TypeScript
  scripts/                 Inhalte und Service Worker prüfen und bauen (Node, .mjs)
  src/lib/                 gemeinsam: Typen, Daten, Sprache, Zeit, Karte, QR, Symbole
  src/terminal/            Terminal-Ansicht
  src/handy/               Handy-Ansicht
  src/sw/                  Service Worker: Betrieb ohne Netz, Aktualisierung
  tests/                   unit/ (vitest), browser/ (Rundgang, Zustände, ohne Netz),
                           muster/ (Antworten der Schnittstelle, erzeugt mit browser/muster.mjs)
  lizenzen/                Lizenztexte, die ein Paket nicht selbst mitbringt
  public/                  feste Dateien: Schriften, Logos, Kartendaten
server/
  oeffentlich/api/index.php          Schnittstelle /api/…
  oeffentlich/verwaltung/index.php   Seiten für das Personal, Statusseite
  privat/                            Klassen, Quellen, Vorlagen (nie im DocumentRoot)
  entwicklung/router.php             nur für den eingebauten PHP-Server
  tests/                             Tests mit aufgezeichneten Antworten
geraet/                    Hülle für das Gerät: Startprogramm, Kiosk, CEC, Webcam-Brücke, Meldung, Fernwartung
paket/                     Bau des .deb
werkzeuge/                 Karten, Höhenmodell, Gesamtbau, Prüfungen, Hochladen
dist/                      Ergebnis des Gesamtbaus (nie von Hand ändern)
docs/
```

`dist/` sieht so aus und läuft ohne Änderung lokal und auf dem Webspace:

```
dist/oeffentlich/   DocumentRoot: index.html (Handy), terminal.html, assets/, inhalte/, bilder/,
                    karten/, touren/, sw-terminal.js, sw.js, api/, verwaltung/, .htaccess
dist/privat/        PHP-Klassen, Vorlagen, nur-terminal/<sprache>.json, version.txt
```

## 3. Konventionen

- **Sprache im Code:** Kommentare und Doku auf Deutsch. Bezeichner im Code (Funktionen,
  Variablen, Komponenten, Dateien) auf Englisch. **Alles, was Inhalt ist (YAML-Felder,
  JSON der Schnittstelle, Einstellungen), trägt deutsche Feldnamen.**
- Kommentare erklären das Warum, nicht das Was.
- TypeScript streng, keine `any`. PHP ≥ 8.1, `declare(strict_types=1)`, ohne Composer und
  ohne Pflicht auf gd, imagick, dom, simplexml oder sqlite. Python nur Standardbibliothek
  (Ausnahme: `werkzeuge/`). Shell-Skripte mit `set -euo pipefail`, geprüft mit `bash -n`.
- **Keine neue Abhängigkeit ohne guten Grund.** Nichts wird zur Laufzeit von fremden
  Servern geladen, einzige Ausnahme ist der Stream des Fernsehsenders, wenn einer eingetragen ist. Die Lizenztexte der eingebauten
  Bibliotheken sammelt der Bau in `lizenzen.txt`; fehlt einer, bricht er ab.
- **Browser:** Das Terminal läuft im Chromium des Geräts. Handys brauchen Safari 16.4 oder
  Chrome 117 (beide von 2023). Die Untergrenze von Vite ist Chrome 111; die Abfahrtstafel braucht
  `subgrid`, und das kann erst Chrome 117. Vor Safari 16.4 und Chrome 111 läuft das Programm gar nicht.
  Dort bleibt der feste Inhalt aus `web/index.html` stehen: Name, Telefonnummer und Webseite des Hotels
  und in drei Sprachen der Hinweis, dass der Browser zu alt ist.
- **Gäste werden gesiezt** (DE „Sie“, IT „Lei“), Texte in DE, IT, EN. Kurz, klar, ohne
  Werbesprache. Verboten: atemberaubend, unvergesslich, einzigartig, exklusiv, traumhaft,
  malerisch, idyllisch, „Südtiroler Charme“, „herzliche Gastfreundschaft“, „genießen Sie“,
  „erleben Sie“ (sinngemäß auch auf Italienisch und Englisch).
- **Fakten, die nicht belegt sind**, werden weggelassen oder mit `stand: offen` markiert.
  Nichts erfinden: keine Preise, Zeiten, Ausstattungen, Tipps.
- **Was das Haus nicht hat,** kommt in keinem Text vor. Im Beispiel sind das Pool, Sauna, Dampfbad und Spa;
  `web/scripts/build-content.mjs` warnt, wenn eines davon auftaucht (`NOT_AT_HOTEL`).
- „Powered by T-Wolf.it“, nie „Featured by“. Wo es steht, steht das Logo (`lib/PoweredBy.svelte`), nie schmaler
  als 200 Pixel und mit dem Freiraum aus dem Logohandbuch.
- Anfragen an fremde Dienste verraten nichts über Betreiber oder Hotel:
  neutraler User-Agent `Infoterminal/0.1`, neutraler Referer in der Entwicklung.
- **Testdienste stoppt, wer sie startet**, im selben Arbeitsgang, mit Gegenprobe (Port
  lauscht nicht mehr). Browser laufen dafür nur headless
  oder in Xvfb. Netzwerkgeräte des Rechners nicht verändern.

## 4. Themen und Adressen

Dieselben Pfade gelten am Terminal und auf dem Handy, in allen Sprachen:

| Pfad | Thema | Kachel |
|------|-------|--------|
| `/de` | Start | – |
| `/de/wetter`, `/de/wetter/<ansicht>`, `/de/wetter/<kamera>` | Wetter, Bergwetter, Lawinen, Webcams | 1 Wetter & Webcam |
| `/de/veranstaltungen`, `/de/veranstaltungen/<id>` | Veranstaltungen | 2 |
| `/de/wandern`, `/de/wandern/<tour>` | Wandern | 3 |
| `/de/radfahren`, `/de/radfahren/<tour>` | Radfahren | 4 |
| `/de/sehenswertes`, `/de/sehenswertes/<ort>` | Sehenswertes | 5 |
| `/de/fahrplaene` | Bus, Bahn, Seilbahnen | 6 Fahrpläne & Bahnen |
| `/de/guestpass` | Vinschgau Guest Pass | 7 |
| `/de/verkehr` | Verkehr & Panne | 8 |
| `/de/haus`, `/de/haus/<abschnitt>` | Unser Haus | 9 Unser Haus & Zimmer |
| `/de/zimmer`, `/de/zimmer/<nummer>` | Zimmer | (über Haus) |
| `/de/kosmetik` | Alpenstudio | 10 Alpenstudio · Reiterhof |
| `/de/reiterhof` | Reiterhof | (über Kachel 10) |
| `/de/fernsehen` | Fernsehen | (über das Bild oben links) |
| `/de/impressum`, `/de/datenschutz`, `/de/quellen` | Rechtliches | Fußzeile |

Am Terminal steht der Pfad hinter dem Rautezeichen: `/terminal#/de/wandern/zufrittsee`. Davor gibt der
Starter mit, was nur er weiß (`terminal/device.ts`): die Bilddiagonale (`?zoll=65`) und im Kiosk `kiosk=1`.
In der Vorführung führt die Adresse ohne Pfad zum Terminal ([Handy: Rahmen](seiten.md#handy-rahmen-start-und-schlechtes-netz)).
QR-Codes tragen die Handy-Adresse mit dem Zusatz `?q` (Zeichen für „kam über den QR-Code“). Ist die Seite
verschlossen, steht der Zugangscode in der Adresse des Terminals (`?zugang=…`) und kommt in jeden QR-Code
([Zugangsschutz](../server/LIESMICH.md#zugangsschutz)).

## 5. Datenformate

Verbindlich sind die Dateien, nicht dieser Text:

- **Inhalte (YAML):** Schema in `web/scripts/content-schema.mjs`, Anleitung in
  `inhalte/LIESMICH.md`. Prüfen: `cd web && npm run inhalte:pruefen` (einzelne Dateien:
  `npm run inhalte:pruefen -- touren/zufrittsee.yaml`).
- **Gebaute Inhalte und Antworten der Schnittstelle:** Typen in `web/src/lib/types.ts`.
  Der PHP-Server liefert genau diese Form.

### Schnittstelle

`sprache` ist `de`, `it` oder `en`. Alle Zeiten sind ISO 8601 mit Zeitzone (Europe/Rome).

| Methode und Pfad | Antwort | Zwischenspeicher |
|---|---|---|
| `GET /api/konfiguration` | `TerminalConfig` | – |
| `GET /api/wetter?sprache=` | `Live<Wetter>` | 30 min, Messstation 10 min |
| `GET /api/veranstaltungen?sprache=` | `Live<Veranstaltung[]>` | 60 min; eigene Termine sofort |
| `GET /api/abfahrten?halt=gand&sprache=` | `Live<Abfahrten>` | 60 s, nur auf Abruf |
| `GET /api/bahnen?sprache=` | `Live<BahnStatus[]>` | 15 min |
| `GET /api/verkehr?sprache=` | `Live<Verkehrsmeldung[]>` | 5 min |
| `GET /api/webcam` | `Live<Webcam>`, in allen Sprachen gleich | – |
| `GET /api/webcam/bild/<datei>.jpg` | JPEG | – |
| `GET /api/webcams` | `Live<OffeneWebcam[]>`: fremde Kameras mit einem Bild von jetzt, in allen Sprachen gleich | 10 min |
| `GET /api/webcams/bild/<datei>.jpg` | JPEG, vom Server einmal geholt | eine Stunde |
| `GET /api/hinweis?sprache=` | `Live<Hinweis \| null>` | – |
| `GET /api/terminal-inhalte?sprache=` | `TerminalInhalt[]`, nur mit Geräteschlüssel | – |
| `GET /api/fernsehen/<sprache>.m3u8` und Segmente | Relais für den Fernsehsender, nur Rückfallweg, mit Geräteschlüssel | – |
| `GET /api/kalender?id=&tag=&sprache=` | ein Termin als `text/calendar`, für „In den Kalender“ | – |
| `POST /api/zaehlung` | `{thema}`; zählt je Thema und Tag, ohne IP und Cookie, zu sehen unter `/verwaltung/aufrufe`. Von fremden Webseiten 403 | – |
| `POST /api/lebenszeichen` | Anzeige lebt: `{pfad, sprache, zustand}`, `zustand` ist `aktiv`, `ruhe`, `nacht` oder `verdeckt`; mit Geräteschlüssel | – |
| `GET /api/lebenszeichen` | `{alterSekunden, zustand}` für den Wächter des Geräts, mit Geräteschlüssel | – |
| `POST /api/meldung` | Gerät meldet Fassung, Laufzeit, freien Platz, Fernseher, Alter des Webcam-Bilds und Fehler, mit Geräteschlüssel | – |
| `POST /api/webcam` | Bild der Kamera hochladen, mit Geräteschlüssel | – |
| `GET /api/gesund` | `{ok:true, version}`; Status 503 mit `ok:false`, wenn der Server nichts speichern kann | – |

Geräteschlüssel: Kopfzeile `X-Geraeteschluessel`. Der Starter übergibt ihn der
Terminal-Ansicht einmalig im Rautenteil der Adresse, sie merkt ihn sich im localStorage
und entfernt ihn aus der Adresse.

**Ausfall einer Quelle:** letzter Stand mit `veraltet: true`, nie ein Fehler, solange es
irgendeinen Stand gibt. Gab es noch nie einen: `daten: null`, HTTP 200.

### Einstellungen

INI-Dateien mit deutschen Schlüsseln, Kommentare erlaubt, Wahrheitswerte `ja`/`nein`:

- `server.ini` (Server), `geraet.ini` (Gerät), `geheim.ini` (Schlüssel und Kennwort-Hashes,
  Rechte 0600 bzw. 0640). Vorlagen mit allen Schlüsseln: `server/server.beispiel.ini`,
  `geraet/geraet.beispiel.ini`.
- Was an `server.ini` und `geheim.ini` nicht stimmt, nennt `php privat/bin/pruefen.php`, ohne Werte aus
  `geheim.ini`. Am Gerät geben es `start`, `status`, `diagnose` und `kiosk-einrichten` weiter, auf der
  Statusseite steht es auch.
- Ort der Einstellungen: Umgebungsvariable `INFOTERMINAL_KONFIG`, Ort der Laufzeitdaten:
  `INFOTERMINAL_DATEN`. Ohne Variablen: `konfig/` und `daten/` neben `privat/`.
- Vorführung als normaler Benutzer: `~/.config/infoterminal/` und
  `~/.local/share/infoterminal/`. Kiosk: `/etc/infoterminal/`
  und `/var/lib/infoterminal/`.
- Der lokale Server lauscht auf Port **8085**.

## 6. Gestaltung am Terminal

**Leitgedanke: oben schauen, unten tippen.** Oben ist Himmel (Grund): Bild, Fernsehen,
Text, Karte. Unten ist Boden (dunkles Nachtblau): alles, was man antippt. Die Kante
zwischen beiden ist die echte Silhouette der Ortlergruppe, berechnet aus dem Höhenmodell.
Beim Öffnen eines Themas sinkt der Boden zur Leiste herab und gibt den Inhalt frei. So lässt
sich alles aus der Zone bedienen, die man auch vom Rollstuhl aus erreicht: Was oben antippbar
ist, etwa das Fernsehbild oder die Flaggen der Startseite, gibt es unten noch einmal.

- **Maßstab:** 1rem entspricht 1/120 der Breite bzw. 1/67,5 der Höhe eines
  16:9-Bildschirms (bei 1920 × 1080 also 16 px, bei 3840 × 2160 32 px). Auf 65 Zoll sind
  das 1,2 cm. Bildschirme unter etwa 21 Zoll bekommen größere Elemente, dafür weniger
  gleichzeitig (`terminal/scale.ts`): Aus 120 × 67,5 rem werden 75 bis 91 × mindestens 47 rem.
  Dazwischen liegt mit Absicht nichts, denn dafür gibt es keine Aufteilung; hochkant bleibt es
  immer bei 67,5 × 120 rem. **Alle Maße in rem**, nie in px (Ausnahme: Haarlinien). Dieselbe Rechnung
  steht für große Bildschirme noch einmal in `terminal/styles.css`: Der Maßstab muss stimmen, bevor das
  Programm läuft, sonst bleibt bei 4K unter Last einzelner Text halb so groß.
- **Umbrüche über Container-Abfragen in rem** (`@container seite (width < 92rem)`), nicht
  über `@media`, weil nur sie mit dem Maßstab rechnen.
- **Schaltflächen** mindestens 3rem hoch (3,6 cm auf 65 Zoll), Abstand mindestens 0.75rem.
- **Schrift:** Inter für Information, Playfair Display für Überschriften. Fließtext 1.5rem,
  nie unter 1.125rem. Inter ist auf lateinische Schrift beschnitten (106 statt 351 KB, das Handy
  lädt so ein Drittel weniger); Playfair bleibt ganz, weil seine Lizenz den Namen schützt.
  WLAN-Name und Passwort stehen in Source Code Pro (`--schrift-genau`), unverändert aus dem npm-Paket
  `@fontsource/source-code-pro`.
  Neue Fassung von Inter, mit `pyftsubset` aus den fontTools:

  ```
  pyftsubset Inter.woff2 --flavor=woff2 --output-file=web/public/schriften/inter.woff2 \
    --name-IDs='*' --notdef-outline \
    --layout-features=kern,mark,mkmk,ccmp,locl,calt,case,liga,tnum,pnum,lnum,frac,numr,dnom,sups,subs,sinf,ordn \
    --unicodes=U+0020-017F,U+0218-021B,U+02C6-02DD,U+0300-030C,U+1E80-1E85,U+1E9E,U+1EF2-1EF3,U+2000-209F,U+20AC,U+2116,U+2122,U+2150-215E,U+2190-2199,U+2212,U+2215,U+2248,U+2260,U+2264-2265,U+2713
  ```
- **Farben** nur über die Variablen in `web/src/lib/styles/tokens.css`. Gold nie als
  Textfarbe. Keine Information nur über Farbe.
- **Bewegung** ruhig und kurz (200–350 ms), `prefers-reduced-motion` beachten.
- **Kein Link führt am Terminal nach draußen**, keine Texteingabe, keine Wischgeste als
  einziger Weg. Lange Inhalte blättert man über Schaltflächen in der Bodenleiste.
- **Berührungen** wertet `terminal/taps.ts` für alle Schaltflächen an einer Stelle aus; sie selbst
  reagieren nur auf `onclick`. Nach einem Tipp, der etwas ausgelöst hat, bleibt eine halbe Sekunde lang
  jede weitere Berührung ohne Wirkung, sonst träfe die zweite Hälfte eines Doppeltipps die nächste Seite.
  Ausgenommen ist, was `data-schnell` trägt: Lautstärke, Kartenzoom, Pfeile. Ein Tipp zählt auch, wenn der
  Browser keinen Klick meldet, weil der Finger bis zu 1rem gerutscht ist, lange gedrückt hat oder daneben
  eine Hand aufliegt. Vom Doppelklick einer Maus zählt ebenfalls nur der erste Klick, falls sich ein
  Touchrahmen als Maus ausgibt; die Tastatur geht an alldem vorbei.

Bausteine für Seiten liegen in `web/src/terminal/ui/`; neue Seiten benutzen sie, statt
eigene Varianten zu bauen.

## 7. Ohne Netz, Aktualisierung, Überwachung

**Terminal (`/sw-terminal.js`).** Der Service Worker kennt jede Datei des Baus mit ihrer
Prüfsumme und hält alle vor. Danach kommt am Gerät nichts mehr über das Netz außer `/api/…`
und dem Fernsehbild.

- *Neue Fassung:* Alle zehn Minuten fragt das Terminal nach einem neuen Worker. Er holt nur,
  was sich geändert hat, prüft die Summen und wartet. Übernommen wird er als Ganzes, sobald
  niemand davorsteht (Ruhezustand, Nacht oder seit dem Laden unberührt). Ein halb geladener
  Stand kommt so nie auf den Schirm. Weckt jemand den Bildschirm genau in diesem Augenblick, lädt die Seite
  erst im nächsten Ruhezustand neu. Nachts bleibt es dabei schwarz: Eine neue Fassung vergisst die gemerkten
  Einstellungen, deshalb reicht die Seite sich beim Neuladen auch die Betriebszeiten weiter. Wer Inhalte
  ändert, muss am Gerät nichts tun.
- *Fünf Sekunden Pause nach dem Laden:* Übernimmt der neue Worker, während die Seite noch lädt,
  aktiviert Chromium ihn bis zu fünf Minuten lang nicht. `SETTLED` in `update.svelte.ts`.
- *Zwei Sekunden Pause vor der Übernahme:* Verlangt wird diese oft genau dann, wenn der Ruhezustand
  beginnt und seine Bilder beim alten Worker holt. Auch dann zögert Chromium bis zu fünf Minuten.
  `QUIET` in `sw/terminal.ts`. Aus demselben Grund ruht der Vorrat für die anderen Sprachen, solange eine
  neue Fassung wartet.

**Handy (`/sw.js`).** Behält, was der Gast geöffnet hat, samt Kartenausschnitt der Tour. Seiten
und Inhalte kommen zuerst aus dem Netz; ohne Netz oder nach vier Sekunden Warten springt der letzte Stand
ein. Eine neue Fassung der Seite merkt sich der Worker erst, wenn alle Programmteile da sind, die sie
nennt; so lange bleibt die vorige ganz. Danach holt er von jedem schon geöffneten Programmteil den neuen
und löscht erst dann den alten. Service Worker gibt es nur
über HTTPS: **Läuft der Server auf dem Gerät selbst, haben Handys deshalb keinen
Speicher ohne Netz**, über den Webspace schon. Die GPX-Datei zum Herunterladen braucht immer das Netz,
weil Browser Downloads nicht aus dem Service Worker bedienen.

**Stylesheets der Handyansicht** bleiben im Kopf von `index.html`, auch wenn der feste Inhalt dadurch auf
langsamem Netz eine halbe Sekunde später erscheint. Stehen sie im Rumpf, lässt Chromium nach dem Laden
einer Themenseite manchmal Teile davon in der Schriftgröße des Browsers stehen statt in der eigenen.

**Live-Daten (`lib/live.svelte.ts`).** Bausteine mit derselben Adresse teilen sich einen Abruf. Eine Quelle
lädt, ist da oder ist ausgefallen; „lässt sich gerade nicht abrufen“ und „Verbindung unterbrochen“ stehen
nur nach einem wirklichen Fehler da. Eine Seite zu verlassen bricht keinen Abruf ab. Nach 20 Sekunden
gilt der Server als nicht erreichbar (`lib/fetch-json.ts`), sonst hielte ein hängender Abruf für immer eine
der sechs Verbindungen des Browsers besetzt. Ein Bild der Webcam darf eine Minute brauchen; darauf achtet der
Service Worker, denn er holt es.

- *Letzter Stand:* Live-Daten und Einstellungen liegen im localStorage (`lib/stored.ts`) und gelten nach
  einem Neustart ohne Netz weiter, Live-Daten mit Uhrzeit. Im Schlüssel steht die Fassung, nämlich der
  Dateiname des Einstiegsskripts; seine Prüfsumme ändert sich mit jeder Datei der Ansicht. Was eine
  andere Fassung hinterlassen hat, verschwindet beim Start. Inhalte nur fürs Terminal, darunter das
  WLAN-Passwort, liegen dort nie.
- *Sprachwechsel:* Das Bisherige bleibt stehen, bis das Neue da ist, aber nur, wenn sich allein die
  Sprache ändert. Abfahrten einer anderen Haltestelle stehen nie unter der neuen Überschrift.
- *Vorrat in den anderen Sprachen* (`terminal/other-languages.ts`): Was die Startseite zeigt, holt das
  Terminal alle 15 Minuten auch in den beiden anderen Sprachen, eines nach dem anderen und nur, wenn
  niemand davorsteht, nicht nachts. So ist ein Wechsel sofort da, und ohne Netz hat jede Sprache ihren
  letzten Stand. Die Abfahrten ab Goldrain und Latsch gehören nicht dazu. Das sind zwölf Anfragen je
  Viertelstunde an den eigenen Server und höchstens zwölf in der Stunde (rund 200 am Tag) bei den
  Quellen: je vier für den Wetterbericht und den Lawinenbericht auf Italienisch und Englisch, vier für
  die Abfahrten auf Italienisch. Alles andere holt der Server ohnehin für alle Sprachen gemeinsam.

**Nacht.** Außerhalb der Betriebszeiten ist der Bildschirm schwarz und ohne Fernsehbild. Eine Berührung macht
ihn hell, drei Minuten nach der letzten ist er wieder schwarz. Startet das Gerät nachts neu, bleibt er im
Kiosk (`kiosk=1`) von Anfang an schwarz; von Hand gestartet, etwa zum Vorführen am Abend, zeigt das Terminal
erst die Startseite. Was wann gilt, entscheidet `decide()` in `terminal/idle.svelte.ts`.

**Lebenszeichen.** Mit Geräteschlüssel meldet die Anzeige jede Minute, dass sie lebt. Bleibt das
aus, startet der Wächter auf dem Gerät den Browser neu (`geraet/LIESMICH.md`). Im Kiosk tut er das auch,
wenn die Seite länger `verdeckt` meldet, weil etwas über ihr liegt.

**Fehler in einem Baustein** bleiben dort: `lib/Safe.svelte` fängt sie ab und versucht es alle zehn Sekunden
wieder, ohne den gemerkten Stand, falls es an dem lag. Auch jede Themenseite steht in `Safe`, dort erscheint
solange ein Hinweis. Ihre Auswahl auf dem Boden und ihre Schaltflächen haben je einen eigenen; er wechselt mit
der Seite, damit die nächste ihre sofort zeigt. „Zurück“, „Start“ und die Sprachen liegen außerhalb. Neue
Bausteine der Startseite und des Ruhezustands gehören in `Safe`. Auf den Themenseiten steht jeder Teil mit
Live-Daten einzeln darin, damit Notruf, Fahrpläne und alles andere Feste daneben stehen bleibt. Rechnet eine
Seite selbst mit Live-Daten, dann über `safe(…)` aus `lib/safe.ts`: Ein Fehler in einem `$derived` der Seite
geht an den `Safe` in ihr vorbei und nähme die ganze Seite mit.

## 8. Bauen und prüfen

```
werkzeuge/bauen.sh                 prüft die Inhalte, baut alles nach dist/
werkzeuge/pruefen.sh               alles auf einmal, baut vorher neu
werkzeuge/pruefen.sh --schnell     Rundgang nur auf Deutsch, Fernseher und Handy
paket/bauen.sh                     macht aus dist/ das .deb
werkzeuge/hochladen.sh             überträgt dist/ auf den Webspace; ohne --wirklich zeigt es nur, was es täte
werkzeuge/vorfuehrung.sh <Ordner>  legt die Einstellungen für Webspace und Laptop an, mit neuem Zugangscode und
                                   neuen Kennwörtern; der Ordner liegt außerhalb des Projekts
```

Die Fassung steht an zwei Stellen, `web/package.json` und `geraet/infoterminal/__init__.py`;
`bauen.sh` bricht ab, wenn sie sich unterscheiden.

Einheitstests (`web/tests/unit/`) laufen in Node. Das Wenige, was die Module vom Browser brauchen, stellt
`tests/unit/browser.ts`; `fake-server.ts` vertritt den eigenen Server, und die Uhr stellt der Test.

Bildschirmtests laufen headless mit dem Chromium des Systems und dem echten PHP-Server, aber mit
aufgezeichneten Antworten (`server/tests/aufzeichnungen/`), nie gegen die echten Quellen. Das
Fernsehbild ist ein Testbild.

| Test in `web/tests/browser/` | prüft |
|---|---|
| `seiten.mjs` | jede Seite in drei Sprachen und zehn Größen: abgeschnittener Text, zu kleine Schrift und Schaltflächen, Fehler, fremde Server; liest am Fernseher jeden QR-Code; am Handy dazu Ziele unter 44 px, Nummern, die sich nicht wählen lassen, und Überschriften außer der Reihe |
| `zustaende.mjs` | Rücksprung mit Hinweis, Ruhezustand und Wecken, der längste Hinweis des Hauses dort und auf der Startseite, auch neben altem Stand und verspäteten Bussen, Nacht, Neustart und neue Fassung in der Nacht, Fernsehen im ganzen Bildschirm, Ton und Sprache nach schnellem Wechsel, Ton nach 90 Sekunden aus, Berührungen (Doppeltipp, langer Druck, aufliegende Hand, verrutschter Finger), die Stelle im Text nach Sprachwechsel und „Zurück“, neue Fassung ohne den Gast zu stören, alte und unbrauchbare Antworten, auch wenn sie es erst werden, während die Seite offen ist, fehlender Lawinenbericht, Wege von einem Thema zum anderen, beim Laden verlorene Stile und Schriften, der Zugangscode im QR-Code und daneben; am Handy der feste Inhalt vor dem Start, Titel, Fokus und Rollposition nach dem Seitenwechsel, Sprachwechsel ohne Netz, doppelte Schriftgröße und die Karte auf langsamer Leitung; in der Verwaltung ein Skript, das spät kommt, „Zurück“ nach dem Speichern und nach dem Abmelden, der Doppeltipp auf „Dieses Mal fällt aus“, jede Seite am schmalsten Handy und die Reiter am Tablet |
| `offline.mjs` | Start ohne Server, letzter Stand mit Uhrzeit auch in einer nie gewählten Sprache, eine Tour mit Karte und Foto ohne Server am Terminal und am Handy, Aktualisierung ohne den Gast zu stören; am Handy auch ein erster Besuch auf langsamem Netz und eine neue Fassung, die zu spät kommt |
| `dauerlauf.mjs` | viele Runden durch alle Seiten und daneben, mit gestellter Uhr, zwölf Tage mit Ruhezustand, Nacht und Wecken: Speicher, Elemente, Zeitgeber und Karten wachsen nicht mit; im Ruhezustand kommen alle Live-Daten weiter, nachts nur Einstellungen, Lebenszeichen und Geräteinhalte |
| `aufnahme.mjs` | Werkzeug: Bildschirmfotos einzelner Seiten beim Entwickeln |
| `muster.mjs` | Werkzeug: erzeugt die Musterantworten für die Entwicklung und die Tests ohne Server neu |

Tests, die zweimal hintereinander tippen, warten dazwischen mit `settled(page)` oder klicken mit der Maus
(`.click()`), sonst fällt der zweite Tipp in die Pause aus `terminal/taps.ts`. Rohe Berührungen (zwei Finger,
Rutschen, langer Druck) macht `fingers` in `harness.mjs`.
