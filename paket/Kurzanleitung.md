# Infoterminal: Kurzanleitung

## Vorführen auf einem PC

1. Paket installieren, im Ordner der Datei:
   `sudo apt install ./infoterminal_*_all.deb`. Chromium kommt mit, wenn noch kein
   passender Browser da ist. Öffnet ein Doppelklick auf die Datei eine Softwareverwaltung, geht es auch
   damit.
2. Im Startmenü „Infoterminal“ öffnen oder im Terminal `infoterminal start`.
   Der Browser füllt den Bildschirm. Beim ersten Mal steht im Textfenster das Kennwort für die
   Verwaltung; es wird nur dieses eine Mal angezeigt.
3. Beenden: Alt+F4 oder `infoterminal stopp`.

Alle Befehle mit `infoterminal` laufen auf dem PC **ohne `sudo`**. Nur auf dem eigenen Gerät für die
Empfangshalle (letzter Abschnitt) gehört es davor.

- Hängt ein Fernseher am Notebook und das Vollbild geht trotzdem auf dem Notebook auf: Windows-Taste +
  Umschalt + Pfeil nach rechts (oder links) schiebt es hinüber. Windows-Taste + P zeigt auf beiden dasselbe.
- Stimmt die Größe von Schrift und Schaltflächen nicht, die Bilddiagonale angeben:
  `infoterminal start --zoll 65`.
- Nach drei Minuten ohne Berührung kommt der Ruhezustand: tagsüber Fotos, Wetter und Termine im Wechsel,
  zwischen 23:00 und 6:30 Uhr ein schwarzes Bild. Eine Berührung weckt es. Die Zeiten stehen als `betrieb_von` und
  `betrieb_bis` in `server.ini`.
- Solange keine Webcam eingetragen ist, zeigt das Info-Terminal an ihrer Stelle Fotos. „Beispielbild“
  steht dabei.

## Handys

Die QR-Codes führen auf die Adresse dieses PCs. Das Handy muss dafür im selben Netz sein; welche
Adresse gilt, sagt `infoterminal adresse`. Läuft auf dem PC eine Firewall, muss sie die Handys
durchlassen, bei Ubuntu mit `sudo ufw allow 8085/tcp`.

In vielen Gäste-WLANs sehen sich die Geräte nicht. Dann hilft ein eigenes WLAN von diesem PC:

    infoterminal hotspot an      zeigt Name und Passwort
    infoterminal hotspot aus     stellt den vorherigen Zustand wieder her

Den PC dabei ans Netzwerkkabel stecken, sonst haben er und die Handys kein Internet. Ist die Firewall an,
nennt der erste Befehl die nötigen Freigaben und der zweite, wie man sie zurücknimmt, beides zum Einfügen.

## Mit Webserver

Steht in `geraet.ini` unter `[anzeige]` eine `adresse`, läuft auf dem PC nur der Bildschirm und alles andere
auf dem Webserver:

- Die QR-Codes führen dorthin. Handys brauchen nur Internet, egal in welchem Netz. Die Freigabe in der
  Firewall und das eigene WLAN entfallen.
- Auch die Verwaltung liegt dort, mit dem Kennwort des Webservers. Der PC zeigt beim ersten Start keines an.
- Lässt der Server nur mit Zugangscode herein, gehört der zur Adresse: `https://…/terminal?zugang=<Code>`.
  Am Bildschirm steht er dann neben jedem QR-Code.
- Fotos an Stelle der Webcam gibt es hier nur mit `beispielbilder = ja` unter `[webcam]`, und nur zum Vorführen.
- Fällt der Webserver aus: vor die Zeile ein `;` setzen, dann `infoterminal stopp` und `infoterminal start`.
  Jetzt läuft auch der Server auf dem PC, und es gilt der Abschnitt „Handys“.

## Verwaltung

Unter `/verwaltung` an der Adresse des Info-Terminals, auf dem PC selbst
http://127.0.0.1:8085/verwaltung, trägt das Personal drei Dinge ein:

- den Hinweis des Hauses,
- eigene Termine,
- das WLAN der Gäste (`/verwaltung/wlan`). Am Bildschirm steht dann der QR-Code zum Verbinden. Bis dahin
  schickt das Info-Terminal die Gäste für das Passwort an die Rezeption.

Der Reiter „Aufrufe“ zeigt, welche Themen die Gäste aufs Handy mitnehmen.

Kennwort vergessen: `infoterminal kennwort` setzt ein neues. Mit Webserver gehört die neue Zeile danach in
dessen `geheim.ini`; der Befehl sagt, welche.

## Wenn etwas nicht geht

- `infoterminal status` zeigt, was läuft und wie alt die Daten sind.
- `infoterminal diagnose` prüft alles und druckt einen Bericht ohne Kennwörter, den man weitergeben
  kann.
- Einstellungen: `~/.config/infoterminal/`. Alle Schlüssel mit Erklärung stehen in
  `/usr/share/infoterminal/geraet/geraet.beispiel.ini` und
  `/usr/share/infoterminal/server/server.beispiel.ini`.

## Eigenes Gerät für die Empfangshalle

Nur auf einem Rechner, der nichts anderes tun soll: `sudo infoterminal kiosk-einrichten`. Danach startet
das Info-Terminal von selbst, und vor jeden Befehl gehört `sudo`, z. B. `sudo infoterminal status`. Schritt
für Schritt steht es in `Kiosk.md` neben dieser Datei.
