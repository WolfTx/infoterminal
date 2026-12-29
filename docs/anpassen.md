# Ein anderes Haus einrichten

Das Berghotel Muster ist erfunden, das Tal darum herum ist echt. Für ein anderes Haus im selben Tal genügen
neue Inhalte, ein Logo und sechs Farben. Für eine andere Region kommen Karte, Datenquellen und einige Namen
im Code dazu. Diese Anleitung nennt beides, in der Reihenfolge, in der man es am besten macht.

## 1. Das Haus

| Was | Wo |
|---|---|
| Name, Anschrift, Telefon, Koordinaten, Höhe | `kontakt` in `inhalte/haus.yaml` |
| Frühstück, Rezeption, WLAN, Parken und alles andere über das Haus | `abschnitte` in `inhalte/haus.yaml` |
| Zimmer und Ausstattung | `inhalte/zimmer.yaml` |
| Partner des Hauses, zwei Seiten | `inhalte/partner.yaml` |
| Impressum und Datenschutz | `inhalte/recht.yaml` |

**Der Name steht nur an einer Stelle.** Aus `kontakt` holen ihn Kopfzeile, Fenstertitel, Kalendereintrag,
Karte und Bergansicht. Wer ihn im Code sucht, findet ihn nicht.

Jeder Text braucht Deutsch, Italienisch und Englisch, sonst bricht der Bau ab. Wie die Dateien aufgebaut
sind und welche Regeln gelten, steht in [inhalte/LIESMICH.md](../inhalte/LIESMICH.md). Was das Haus noch
bestätigen muss, bekommt `stand: offen`; `npm --prefix web run inhalte:offen` listet es auf.

**In der `server.ini` gehört `demo = nein`,** sobald das Haus echt ist. Sonst öffnet die Adresse ohne Pfad auch am
Handy die Ansicht für den großen Bildschirm, und auf den Handyseiten steht, das Hotel sei erfunden.

**Impressum und Datenschutz** gehören zum Betreiber der Seiten. Der Text im Repo ist der von T-Wolf.it für
diese Vorführung und gilt für niemanden sonst.

## 2. Logo, Farben und Schriften

**Logo:** eine SVG-Datei, doppelt so breit wie hoch, als `web/public/logo/haus.svg`. Dazu das Symbol für
Lesezeichen (`web/public/logo/symbol.svg`, `web/public/apple-touch-icon.png`) und für das Paket
(`paket/symbol.svg`). Ein einfaches Schriftlogo samt Symbolen zeichnet `werkzeuge/logo.py "Hotel" "Beispiel"`.

**Farben:** die sechs Werte unter „Marke“ in `web/src/lib/styles/tokens.css` und die daraus abgeleiteten
darunter. An drei Stellen stehen sie noch einmal, weil dort `tokens.css` nicht gilt:

| Datei | Warum |
|---|---|
| `server/oeffentlich/verwaltung/verwaltung.css` | Verwaltung und Statusseite |
| `server/oeffentlich/zugang.html` | Hinweisseite, wenn der Zugangscode fehlt |
| `web/index.html` und `werkzeuge/logo.py` | Farbe der Browserleiste, Symbole |

Die Karte übernimmt Akzent, Text und Grund von selbst. Neben den Textfarben steht ihr Kontrast; er soll auch
mit den neuen Farben mindestens 4,5 : 1 betragen. Der Rundgang durch alle Seiten misst ihn nach.

**Schriften** liegen in `web/public/schriften/`, eingebunden werden sie in `tokens.css` und `verwaltung.css`.
Von fremden Servern lädt die Seite nichts, auch keine Schrift.

## 3. Fotos

Alle Bilder stehen in `inhalte/bilder.yaml`, mit Bildbeschreibung, Urheber und Rechten. Die Fotos im Repo
stammen von Wikimedia Commons. Zimmer und Haus zeigen deshalb andere Häuser und müssen als Erstes durch eigene
ersetzt werden. Mit `ruhezustand: true` läuft ein Bild auch, wenn niemand am Bildschirm steht; dort sind in
jedem Monat mindestens acht nötig.

Solange keine eigene Webcam hängt, zeigt die Vorführung Bilder aus `geraet/beispielbilder/`, je drei für
Sommer und Winter. Sobald in `geraet.ini` eine Kamera eingetragen ist, sind sie fort.

## 4. Themen

Die 14 Themen, ihre Gruppen und ihre Reihenfolge stehen in `web/src/lib/topics.ts`. Dort lässt sich eines
umbenennen oder umstellen. Fällt eines ganz weg, gehören dazu auch die Seiten unter `web/src/terminal/pages/`
und `web/src/handy/pages/` und die Kennung in `server/privat/src/TopicCounter.php`.

## 5. Fernsehen

Der Livestream eines Senders ist eingebaut, aber ausgeschaltet. **Vor Gästen läuft er nur mit schriftlicher
Vereinbarung mit dem Sender.** Mit ihr sind es drei Schritte:

1. In der `server.ini` unter `[fernsehen]` `aktiv = ja` und die Adressen der Streams (HLS, `.m3u8`) eintragen.
2. In der `Content-Security-Policy` statt `https://sender.example` den Server des Senders nennen, und zwar in
   `server/oeffentlich/.htaccess` und in `server/entwicklung/router.php`. Ein Test vergleicht beide.
3. Den Begleittext in `inhalte/fernsehen.yaml` anpassen.

Ohne Fernsehen zeigt die Startseite dort die Webcam, und in Ruhe wechseln Fotos, Wetter und Veranstaltungen.

## 6. Eine andere Region

Touren, Sehenswertes, Fahrpläne und Gästekarte sind Inhalte und liegen in `inhalte/`. Dazu kommt:

| Was | Wo |
|---|---|
| Ausschnitt der Karte | `REGION`, `KERN` in `werkzeuge/karten/bauen.sh`; `REGION` in `web/src/lib/map/model.ts` |
| Bergkette auf der Startseite und beim Wetter | `werkzeuge/silhouette.py`, `web/src/lib/weather/panorama.ts` |
| Gemeinde der Wettervorhersage | `URL` in `server/privat/src/Source/Forecast.php` |
| Messstation | `URL` und `NAMES` in `server/privat/src/Source/Station.php` |
| Gebiete des Lawinenberichts | `REGIONS` in `server/privat/src/Source/Avalanches.php` |
| Tourismusverein der Veranstaltungen | `URL`, `TOURIST_OFFICE` in `server/privat/src/Source/RegionEvents.php` |
| Haltestellen und Bergbahnen | `inhalte/fahrplaene.yaml`; dazu `Catalog.php`, `Departures.php` in `Source/` |
| Gebiet der Verkehrsmeldungen | `server/privat/src/Source/Traffic.php` |
| Webcams der Umgebung | `kameras` in `inhalte/wetter.yaml` |
| Namen des Tals in Überschriften | Suche nach „Martell“ in `web/src` |

Danach die Karte neu bauen: `KARTEN_STAND=<Tag> werkzeuge/karten/bauen.sh --neu`. Protomaps hebt seine
Tagesstände nur kurz auf, deshalb einen Tag aus der laufenden Woche nehmen, etwa `20270301`.

Die Quellen für Wetter, Verkehr, Fahrpläne und Veranstaltungen gelten für ganz Südtirol. Außerhalb braucht es
für jede eine eigene Klasse in `server/privat/src/Source/`; was sie liefern muss, steht in
`web/src/lib/types.ts`. Fehlt eine Quelle, bleibt die Seite benutzbar und sagt, dass es gerade keine Daten gibt.

## 7. Prüfen und in Betrieb nehmen

```
npm --prefix web run inhalte:pruefen    nur die Inhalte
werkzeuge/bauen.sh                      alles bauen
werkzeuge/pruefen.sh                    alle Prüfungen, auch im Browser
```

Einige Tests nennen das Musterhaus, seine Zimmer oder das Tal beim Namen. Nach einem Wechsel schlagen genau
diese an; die Erwartung im Test gehört dann mit angepasst.

- **Webspace:** [server/LIESMICH.md](../server/LIESMICH.md)
- **Bildschirm in der Empfangshalle:** [geraet/kiosk/LIESMICH.md](../geraet/kiosk/LIESMICH.md)
