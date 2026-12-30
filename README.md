**Deutsch** · [English](README.en.md)

# Infoterminal

**Der Bildschirm in der Empfangshalle, der Gästen auch dann Auskunft gibt, wenn an der Rezeption gerade
niemand steht.**

Ein Fernseher mit Touchrahmen zeigt, was Gäste im Urlaub wissen wollen: Wetter, Webcams, Wanderungen, Busse,
Veranstaltungen, Frühstückszeiten. Jede Seite lässt sich per QR-Code aufs Handy mitnehmen, ohne App und ohne
Anmeldung. Ein Projekt von [T-Wolf.it](https://t-wolf.it), der Digitalwerkstatt aus Naturns in Südtirol.

**[Live ansehen: infoterminal.t-wolf.it](https://infoterminal.t-wolf.it)**, am besten am Laptop. Scannst du dort einen
QR-Code, siehst du dieselbe Seite so, wie deine Gäste sie am Handy bekommen.

[![Startseite am Fernseher](docs/bilder/start.jpg)](https://infoterminal.t-wolf.it)

> Das **Berghotel Muster** gibt es nicht. Name, Zimmer, Preise und Partner sind erfunden, die Fotos frei
> verfügbar. Echt sind das Martelltal, die Touren mit ihren Wegen und Höhen und alle Live-Daten.

## Was deine Gäste davon haben

- **14 Themen auf einen Blick:** Wetter und Webcams, Veranstaltungen, Wandern, Radfahren, Sehenswertes, Bus
  und Bahn, Gästekarte, Verkehr, Haus, Zimmer, Partner, auf Wunsch auch Fernsehen.
- **Immer aktuell:** Wetter, Lawinenlage, Abfahrten, Bergbahnen, Verkehrsmeldungen und Veranstaltungen kommen
  live aus den öffentlichen Quellen des Landes.
- **Die ganze Umgebung:** Veranstaltungen bis 40 km und 34 Webcams bis 100 km Entfernung. Wem das zu viel ist,
  der schränkt den Umkreis selbst ein.
- **15 geprüfte Touren** mit Karte, Höhenprofil, Einkehr, Anfahrt mit dem Bus und GPX-Datei. Im Winter sagt die
  Seite dazu, wenn eine Tour wegen Lawinengefahr heute nichts ist.
- **Drei Sprachen:** Deutsch, Italienisch und Englisch, umschaltbar mit einem Tippen.
- **Zum Mitnehmen:** Der QR-Code führt genau zu der Seite, die gerade zu sehen ist.

| Tour am Fernseher | Wetter am Fernseher |
|---|---|
| ![Tour mit Karte und Höhenprofil](docs/bilder/tour.jpg) | ![Wetter mit Bergansicht](docs/bilder/wetter.jpg) |

<p align="center">
  <img src="docs/bilder/handy-start.jpg" width="30%" alt="Startseite am Handy">
  <img src="docs/bilder/handy-tour.jpg" width="30%" alt="Tour am Handy">
  <img src="docs/bilder/handy-haus.jpg" width="30%" alt="Unser Haus am Handy">
</p>

## Was dein Betrieb davon hat

- **Entlastung an der Rezeption:** Busfahrplan, WLAN und Frühstückszeiten beantwortet der Bildschirm.
- **Pflege im Browser:** Hinweis des Tages, eigene Termine und das WLAN trägt dein Team selbst ein.
- **Datenschutz von Anfang an:** keine Cookies, kein Tracking, keine Eingabe persönlicher Daten. Gezählt wird
  nur, wie oft ein Thema geöffnet wurde.
- **Hardware von der Stange:** ein gewöhnlicher Fernseher, ein Touchrahmen und ein kleiner Linux-PC. Vom Tablet
  bis 65 Zoll passt sich die Anzeige von selbst an.
- **Läuft von allein:** schaltet sich morgens ein und abends aus, holt sich neue Fassungen selbst und zeigt die
  Seiten auch dann weiter, wenn das Internet ausfällt.

## So ein Terminal für dein Haus?

Name, Farben, Fotos, Touren und Themen richten wir für deinen Betrieb ein, ob Hotel, Campingplatz,
Tourismusbüro oder Museum. Erzähl uns, was deine Gäste am häufigsten fragen.

**[Unverbindlich anfragen](mailto:digitalwerkstatt@t-wolf.it?subject=Infoterminal)** ·
[digitalwerkstatt@t-wolf.it](mailto:digitalwerkstatt@t-wolf.it) · [+39 351 3642110](tel:+393513642110) ·
[+49 177 1481418](tel:+491771481418) · [t-wolf.it](https://t-wolf.it)

---

## Technik

| Ordner | Inhalt |
|---|---|
| `inhalte/` | alle Texte, Touren, Zimmer und Bilder als YAML-Dateien, geprüft beim Bauen: [Inhalte pflegen](inhalte/LIESMICH.md) |
| `web/` | Oberfläche in Svelte 5 und TypeScript, eine Ansicht fürs Terminal, eine fürs Handy, Karten mit MapLibre |
| `server/` | PHP ohne Datenbank und ohne fremde Bibliotheken, läuft auf gewöhnlichem Webspace: [Server](server/LIESMICH.md) |
| `geraet/` | das Programm auf dem Gerät in Python, nur Standardbibliothek: Vollbild, Webcam, Fernseher, Kiosk: [Gerät](geraet/LIESMICH.md) |
| `paket/` | Bau eines `.deb` für den Rechner am Bildschirm |
| `werkzeuge/` | Bauen, Prüfen, Hochladen, Karten |

Die Seiten laden nichts von fremden Servern: Karte, Schriften und Fotos liegen auf dem eigenen Webspace, die
Live-Daten holt der Server und hebt sie kurz auf. Einzige Ausnahme ist der Livestream eines Fernsehsenders. Er
ist von Haus aus abgeschaltet und braucht die schriftliche Erlaubnis des Senders.

### Ausprobieren

Ohne Einrichten geht es unter [infoterminal.t-wolf.it](https://infoterminal.t-wolf.it). Auf dem eigenen
Rechner werden Linux, Node 22, PHP 8.1 mit `curl` und `mbstring`, Python 3.11 und Chromium gebraucht, jeweils oder
neuer.

```
werkzeuge/bauen.sh                    # baut alles nach dist/, beim ersten Mal lädt npm die Pakete
./infoterminal start --fenster        # Server und Anzeige in einem Fenster, ohne --fenster im Vollbild
./infoterminal stopp                  # alles beenden
```

Danach steht die Ansicht für den großen Bildschirm unter `http://localhost:8085/`, eine Handyseite zum Beispiel
unter `http://localhost:8085/de/wandern`. Fehlt etwas, sagt es `./infoterminal diagnose`.

### Prüfen

```
werkzeuge/pruefen.sh                  # alles
werkzeuge/pruefen.sh --ohne-browser   # nur Inhalte, Oberfläche, Server und Gerät
```

Rund 900 automatische Tests prüfen Oberfläche, Server und Gerät, die Schnittstellen mit aufgezeichneten
Antworten. Dazu kommt ein Rundgang im Browser: jede Seite in drei Sprachen und zehn Bildschirmgrößen, mit
Blick auf Kontrast, Schriftgröße, Tippflächen und abgeschnittene Texte, und der Betrieb ganz ohne Netz.

### Dokumente

- [docs/anpassen.md](docs/anpassen.md): ein anderes Haus oder eine andere Region einrichten
- [docs/bauplan.md](docs/bauplan.md): Aufbau, Konventionen, Schnittstelle
- [docs/seiten.md](docs/seiten.md): Gestaltung und jede einzelne Seite

## Lizenz und Quellen

Der Code ist öffentlich zum Ansehen und Ausprobieren, alle Rechte bleiben bei T-Wolf.it. Für den Einsatz in
deinem Betrieb melde dich gerne: [LICENSE.md](LICENSE.md). Dort stehen auch die Lizenzen der Fotos, Karten
und Schriften.

Karte © OpenStreetMap-Mitwirkende · Wetter, Verkehr, Veranstaltungen und Wege: Autonome Provinz Bozen und
Open Data Hub Südtirol · Lawinenbericht: Lawinen.report · Webcams: foto-webcam.eu · Fotos: Wikimedia Commons,
Urheber in [inhalte/bilder.yaml](inhalte/bilder.yaml)
