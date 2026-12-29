# Gerät des Info-Terminals

Der Befehl `infoterminal`: startet Server und Browser, hält beide am Laufen und erledigt, was
nur vor Ort geht (Webcam im Hausnetz, Fernseher über CEC, Meldung an den Server). Mit
`kiosk-einrichten` macht er aus einem Rechner das Gerät für die Empfangshalle; Schritt für Schritt steht
das in [kiosk/LIESMICH.md](kiosk/LIESMICH.md).
Python 3.11 oder neuer, nur Standardbibliothek. Alle Befehle: `infoterminal --hilfe`.

**Mit oder ohne `sudo`:**

| | |
|---|---|
| Vorführung auf einem gewöhnlichen PC | immer ohne; im Projektordner `./infoterminal …` |
| eingerichtetes Gerät (Kiosk) | immer mit, auch `sudo infoterminal status` |
| `kiosk-einrichten`, `kiosk-entfernen`, `fernwartung` | überall mit, denn sie ändern den Rechner |

Falsch herum tut der Befehl nichts und sagt, wie er heißen muss. In allen Meldungen steht er so, wie man ihn
an dieser Stelle tippt (`COMMAND` in `paths.py`).

## Aufbau

```
infoterminal.py          Einstieg, prüft die Python-Version
infoterminal/
  cli.py                 Befehle, Hilfe, Meldungen
  launcher.py            startet, überwacht und beendet Server, Dienste und Anzeige
  server.py              PHP mit eingebautem Webserver
  browser.py             Chromium, Chrome, Brave, Edge finden; Schalter fürs Vollbild
  display.py             Bilddiagonale aus EDID oder xrandr
  services.py            Rahmen für die Dienste, je einer in einem Thread:
    webcam.py            Standbild holen (Basic, Digest) und hochladen
    images.py            JPEG prüfen, Metadaten entfernen, verkleinern
    tv.py                Fernseher über cec-client, Zeitplan
    report.py            Meldung an den Server
  watchdog.py            startet den Browser neu, wenn die Anzeige verstummt oder verdeckt ist
  hotspot.py             eigenes WLAN für die Vorführung (nmcli)
  diagnose.py            Bericht für die Fernhilfe
  process.py running.py  Prozesse, die nichts übrig lassen; was gerade läuft
  settings.py paths.py   Einstellungen und Ordner
  kiosk.py               den Rechner einrichten und alles wieder zurücknehmen
    policies.py          Richtlinien für den Browser: was er öffnen darf und was nicht
    firewall.py          Regeln für nftables
    system.py            Befehle mit root-Rechten, Dienste und Benutzer
  kiosk_display.py       vor jedem Start der Anzeige: Geheimnisse trennen, Zeiger verstecken; Bildschirmfoto
  remote.py              Fernwartung über WireGuard, SSH nur noch darüber
  supervision.py         Lebenszeichen an systemd
kiosk/dateien/           was die Einrichtung unverändert nach / kopiert: Dienste, udev, GRUB, apt …
beispielbilder/          Fotos für die Webcam, solange keine Kamera hängt
werkzeuge/kamera_nachbilden.py   nachgestellte Kamera für Tests und Vorführung
tests/                   unittest; tests/nachbau/ stellt cec-client, nmcli, Browser und Server nach
```

## Ordner und Dateien

| | Vorführung | Kiosk (sobald `/etc/…/geraet.ini` da ist) |
|---|---|---|
| Einstellungen, `INFOTERMINAL_KONFIG` | `~/.config/infoterminal/` | `/etc/infoterminal/` |
| Laufzeitdaten, `INFOTERMINAL_DATEN` | `~/.local/share/infoterminal/` | `/var/lib/infoterminal/` |

Die Umgebungsvariablen gehen vor. Das Programm selbst liegt immer so beieinander:
`dist/`, `server/entwicklung/router.php`, `server/server.beispiel.ini`, `geraet/`. Liegt es
woanders als die Python-Dateien, sagt es `INFOTERMINAL_WURZEL`.

In den Laufzeitdaten, neben den Dateien des Servers:

| Datei | Inhalt |
|---|---|
| `hausnetz.json` | nur mit Vorführ-WLAN: `{"adresse": "http://10.42.0.1:8085", "wlan": {"name": "…", "passwort": "…"}}` |
| `hotspot.json` | was vor dem Vorführ-WLAN war, für `hotspot aus` |
| `lauf/` | Sperren, Prozessnummern, letzter Stand von Webcam und Fernseher |
| `protokoll/` | `geraet.log`, `server.log`, `browser.log`, je höchstens rund 1 MB und ältere Teile |
| `browser/` | Profil des Browsers (bei Snap und Flatpak in deren eigenem Ordner) |

## Was das Gerät vom Server braucht

Alle mit der Kopfzeile `X-Geraeteschluessel`, außer den ersten beiden.

| Anfrage | Zweck |
|---|---|
| `GET /api/gesund` | Der Browser öffnet erst, wenn hier jemand antwortet, im Kiosk spätestens nach 30 Sekunden. Steht da `ok: false`, kann der Server nichts speichern, etwa weil die Platte voll ist: Die Seiten laufen trotzdem, `status` und `diagnose` melden es, und der Wächter lässt den Browser in Ruhe. |
| `GET /api/konfiguration` | `basisAdresse` für `status` und `adresse`, `betriebszeiten` für den Wächter, `fernsehen` für `diagnose` |
| `GET /api/lebenszeichen` | `{"alterSekunden": 42, "zustand": "ruhe"}`: Alter des letzten Lebenszeichens der Anzeige und was sie dabei tat, `null` = noch keines. Der Server rechnet, damit falsch gehende Uhren nicht stören. Zugleich die Probe auf den Geräteschlüssel: Weist der Server ihn ab, melden es `status`, `diagnose` und `kiosk-einrichten`, und `start` benutzt einen Server, der schon auf dem Port läuft, nicht mit. |
| `POST /api/meldung` | JSON, siehe unten |
| `POST /api/webcam` | `multipart/form-data`: `bild` (JPEG, höchstens 1920 breit), `klein` (höchstens 1280, füllt am Fernseher das Bildfenster der Startseite), `aufgenommen` (ISO 8601), `fremde_quelle` (leer = Kamera des Hauses), `titel`, bei einem Beispielbild `beispiel=1` |

```json
{
  "geraet": "terminal-1", "version": "0.1.0", "zeit": "2026-12-23T11:45:00+01:00",
  "laufzeitSekunden": 86400, "last": [0.2, 0.3, 0.3],
  "speicherFreiMb": 5120, "platteFreiMb": 80000, "temperatur": 48.5,
  "adressen": ["192.168.1.20"],
  "fernseher": "an", "webcamAlterMinuten": 4, "fehler": []
}
```

`fernseher` ist `an`, `aus`, `unbekannt` oder `null` (keine Steuerung), `webcamAlterMinuten` und
`temperatur` dürfen `null` sein, `fehler` nennt in Worten, was gerade nicht geht. Lehnt der
Server etwas ab, steht der Grund aus `{"fehler": "…"}` im Protokoll. Wie alt Wetter, Busse und die anderen
Quellen sind, weiß der Server selbst, es steht deshalb nicht in der Meldung.

`infoterminal start` stößt außerdem einmal `dist/privat/bin/auffrischen.php` an, im Hintergrund. Sonst
wartete die erste Seite, bis alle Quellen geantwortet haben. Im Kiosk ist das ein eigener Dienst.

Was in `server.ini` nicht stimmt, weiß nur der Server: `start`, `status`, `diagnose` und `kiosk-einrichten`
fragen dazu `dist/privat/bin/pruefen.php`.

## Beispielbilder der Webcam

Damit sich die Webcam auch ohne Kamera zeigen lässt, schickt der Dienst Fotos aus `beispielbilder/`: beim
Start das erste, dann alle zehn Minuten das nächste (`alle_minuten`). Ab dem zweiten zeigen die Seiten auch
die Reihe zum Durchblättern, jedes Foto einmal. Von Dezember bis März nimmt er die aus `winter/`, sonst die
aus `sommer/`. „Beispielbild“ steht dabei, eine Uhrzeit nicht.

- Von selbst gilt das nur, solange der Server auf dem Gerät läuft. Liegt er für die Vorführung auf dem Webspace,
  braucht es `beispielbilder = ja` unter `[webcam]` in `geraet.ini`; `nein` schaltet sie überall ab. Ist
  `adresse` oder `fremde_quelle` eingetragen, kommen nie welche, und mit der ersten Aufnahme der Kamera sind
  sie samt Verlauf weg.
- Auf dem Webspace bleibt das letzte Beispielbild stehen, wenn das Gerät aus ist. Handys zeigen es weiter.
- Beim Tauschen: JPEG, höchstens 1920 breit, keine Menschen, keine Kennzeichen, und nur Fotos, die man
  zeigen darf. Alle einer Jahreszeit brauchen denselben Urheber, denn sein Name steht am Bild, und nur
  gleiche Titel ergeben einen Verlauf. Er steht in `webcam.py` (`SamplePictures`).
- Die jetzigen stammen von Wikimedia Commons und stehen unter CC BY-SA 4.0: im Winter zwei Bilder von Syrio, im
  Sommer drei vom Zufrittsee von Whgler. Die Fundstellen nennt `paket/copyright`.

## Im Kiosk

Zwei Benutzer ohne Kennwort und Rechte: `kiosk` für Cage und den Browser, `infoterminal` für den Rest. Der
Browser zeigt auch Fremdes (den Fernsehstream); über eine Lücke darin kämen so weder Kennwörter noch die Dateien des
Servers in fremde Hände.

| Dienst | Benutzer | Was er tut |
|---|---|---|
| `infoterminal-anzeige` | `kiosk` | Cage und darin `infoterminal anzeige` |
| `infoterminal-dienste` | `infoterminal` | `infoterminal dienste`: Webcam, Fernseher, Meldung |
| `infoterminal-firewall` | root | lädt die Regeln für nftables |
| `infoterminal-neustart.timer` | root | startet um 03:30 Uhr neu |
| `infoterminal-server` * | `infoterminal` | `infoterminal server` |
| `infoterminal-auffrischen` * | `infoterminal` | holt nach dem Einschalten einmal alle Live-Daten |
| `infoterminal-waechter.timer` * | `infoterminal` | alle fünf Minuten: Ausfälle melden, aufräumen |

\* entfällt, wenn der Server auf dem Webspace steht.

- **Jeder Befehl braucht dort `sudo`.** Was mit Webcam und Fernseher zu tun hat, läuft dann als `infoterminal`
  weiter, sonst gehörten Sperren und Bilder root und die Dienste kämen nicht mehr heran.
- **Vor jedem Start der Anzeige** legt `infoterminal anzeige --vorbereiten` (als root) in
  `/run/infoterminal-anzeige/` ab, was der Browser wissen darf: Verweise auf die Einstellungen und von den
  Geheimnissen nur den Geräteschlüssel. Dorthin kommt auch das Zeigerthema aus durchsichtigen Bildpunkten.
- **Beendet wird von innen nach außen** (`ExecStop=… infoterminal stopp`): erst der Browser, dann Cage. Verlöre
  der Browser sein Fenster zuerst, sähe das wie ein Absturz aus, und sein Profil käme in Verdacht. Fährt der
  ganze Rechner herunter, enden beide zugleich. Das hält das Profil aus wie einen Stromausfall; verloren ist
  höchstens, was sich der Browser in der letzten Minute gemerkt hat.
- **Nach einem Absturz gleich beim Laden** verwirft die Anzeige das Profil des Browsers, sofern der Server
  antwortet. Beschädigte Profile heilen so von selbst.
- **Der Wächter** (`watchdog.py`) läuft in der Anzeige selbst. Bleibt das Lebenszeichen der Seite 150 Sekunden
  aus, startet er den Browser neu; hat es nach dem Öffnen noch gar keines gegeben, schon nach 75. Vorher
  fragt er, ob der Server gesund ist: Kann der nichts ablegen, fehlt das Zeichen auch bei einer gesunden
  Anzeige. Hängt PHP, bekommt systemd vom Server kein Zeichen mehr (`WatchdogSec`) und startet ihn neu.
- **Meldet sich die Seite 150 Sekunden lang als `verdeckt`**, startet er den Browser auch neu, aber nur im
  Kiosk. Dort liegt sonst nie etwas über ihr, doch bei fast voller Platte bietet Chromium an, aufzuräumen, und
  öffnet dafür einen zweiten Reiter. Abschalten lässt sich das nicht. Ein abgezogener oder ausgeschalteter
  Fernseher verdeckt nichts.
- **Ohne Fernseher** wartet die Anzeige, bis sich einer meldet.
- **Nach dem Einschalten** wartet sie bis zu einer halben Minute auf Server und Netz. Eine Seite, die vorher
  nach Bussen und Wetter fragt, zeigte eine Minute lang „Verbindung unterbrochen“.
- **Beim allerersten Start** wartet sie außerdem, bis fünf Sekunden lang keine Adresse dazugekommen ist: Ändert
  sich das Netz, bricht Chromium alles ab, was gerade lädt.

Was sich am Rechner ändert, steht in `kiosk.py` als Liste von Schritten; jeder sieht erst nach, was fehlt. Was
hinzugekommen ist, merkt sich `/etc/infoterminal/kiosk.json`, danach räumt `kiosk-entfernen` auf.
Eine neue Datei in `kiosk/dateien/` braucht keinen Code.

Außerhalb des Kiosks braucht das Programm `chromium`, `php-cli`, `php-curl`, `php-mbstring`, `util-linux`
(setpriv) und `iproute2`; dazu `python3-pil` (Webcam-Bild verkleinern), `cec-utils`, `mesa-va-drivers` oder
den VA-API-Treiber der Grafik, unter X11 `x11-xserver-utils`, für das Vorführ-WLAN `network-manager` und
`dnsmasq-base`. Was fehlt, sagt `infoterminal diagnose`.

## Bildschirm

- Die Terminal-Ansicht bekommt die Bilddiagonale als `?zoll=65`. Fernseher melden sie oft
  falsch; erkennt das Programm den Unsinn, bleibt `?zoll=` leer. Festlegen mit `--zoll 65` oder
  in `geraet.ini`. Leer statt weggelassen, weil sich die Seite die letzte Angabe merkt.
- Im Kiosk kommt `&kiosk=1` dazu: Startet das Gerät außerhalb der Betriebszeit neu, bleibt der Schirm von
  Anfang an dunkel. In der Vorführung, von Hand gestartet, ist erst die Startseite zu sehen.
- Bei zwei Bildschirmen geht das Vollbild unter X11 auf dem angeschlossenen auf, nicht auf dem
  eingebauten des Notebooks. Unter Wayland entscheidet das der Desktop: In Ubuntu 24.04 war es der eigene
  Schirm, und Windows-Taste + Umschalt + Pfeil schiebt das Vollbild hinüber (virtuell geprüft, 25.12.2026).
- Stürzt der Browser in der Vorführung ab, geht er von selbst wieder auf, höchstens zweimal in zehn Minuten.
  Im Kiosk startet systemd die Anzeige neu.

## Ohne Kamera und Fernseher ausprobieren

```
python3 geraet/werkzeuge/kamera_nachbilden.py <Ordner mit JPEGs> --port 8090 --anmeldung digest
```

Dazu in `geraet.ini`, mit `webcam_kennwort = "kamera"` in `geheim.ini`:

```
[webcam]
adresse = "http://127.0.0.1:8090/bild.jpg"
anmeldung = digest
benutzer = "kamera"
```

Bilder im Ordner lassen sich im Betrieb austauschen.

## Tests

```
python3 -B -m unittest discover -s geraet/tests             # alles, gut eine Minute
python3 -B geraet/tests/test_webcam.py                      # eine Datei
```

Sie brauchen kein Netz und fassen weder WLAN noch Fernseher noch Bildschirm des Rechners an.
Belegt werden die Ports 8111 und 8112 und der unsichtbare Bildschirm :72. Fehlen PHP, Xvfb,
Chromium oder Pillow, gelten die betroffenen Tests als übersprungen.

`test_chromium.py` prüft mit echtem Chromium, ob die Schalter noch wirken. Nach einem großen
Versionssprung lohnt ein Blick darauf: Chromium übergeht Schalter, die es nicht mehr gibt, ohne
Meldung.
