# Mini-PC am Fernseher einrichten

Vom leeren Mini-PC bis zum fertigen Gerät in der Empfangshalle. Danach startet es von selbst, zeigt nur
das Info-Terminal, hilft sich nach Abstürzen und Stromausfällen allein und spielt Sicherheitsupdates
nachts ein.

**Stand 23.12.2026:** Der ganze Weg vom Installationsstick bis zum Notfall ist in virtuellen Maschinen
erprobt, mit Debian 13.8, dazu die Einrichtung unter Ubuntu 26.04 und 24.04. **Am echten Gerät ist noch
nichts erprobt:** Mini-PC mit seinem BIOS, Fernseher, Touchrahmen, CEC-Adapter, Video in der Grafikkarte.
Dafür ist die Liste in Abschnitt 11 da.

## 1. Bereitlegen

- Mini-PC, Fernseher, Touchrahmen, CEC-Adapter
- Netzwerkkabel. WLAN ist nicht vorgesehen.
- zwei HDMI-Kabel: eines für das Bild (für 4K mit 60 Hz, „Premium High Speed“ oder besser), eines nur für
  den CEC-Adapter
- USB-Tastatur, nur fürs Einrichten und für den Notfall
- **das Paket:** im Projektordner `werkzeuge/bauen.sh`, dann `paket/bauen.sh`. Es entsteht
  `paket/infoterminal_<Fassung>_all.deb`.
- **ein USB-Stick mit Debian 13:** von <https://www.debian.org/distrib/netinst> das Abbild für amd64 laden
  (`debian-13.….0-amd64-netinst.iso`, rund 800 MB). Im Programm „Laufwerke“ links den Stick wählen, im
  Menü „Laufwerksabbild wiederherstellen …“. Der Stick wird dabei gelöscht. Danach aufheben, er ist
  auch der Notfallstick.

## 2. BIOS

ESC gleich nach dem Einschalten öffnet das BIOS, F7 die Auswahl, wovon gestartet wird (GMKtec G10).

1. **Nach einem Stromausfall einschalten.** Wie der Eintrag beim G10 heißt, ist nicht belegt. Üblich sind
   „Auto Power On“, „AC Power Lost Policy“, „Restore AC Power Loss“ oder „State After G3“, meist unter
   „Advanced“; gebraucht wird „Power On“ oder „S0“.
2. **Probe:** Stecker ziehen, wieder anstecken. Der Mini-PC muss ohne Tastendruck angehen. Gibt es die
   Einstellung nicht, taugt er nicht für die Empfangshalle; dann zurückgeben, solange das geht.
3. Secure Boot kann an bleiben.

## 3. Debian installieren

Dauert rund zehn Minuten. Stick, Tastatur, Bildschirm und Netzwerkkabel anstecken, mit F7 vom Stick
starten, „Graphical install“ wählen. Dann der Reihe nach:

| Frage | Antwort |
|---|---|
| Language | German – Deutsch |
| Standort | Italien |
| Tastatur | **Deutsch**. Vorgeschlagen ist Italienisch. |
| Rechnername | `infoterminal` |
| Domain | leer |
| Root-Passwort | **beide Felder leer lassen.** Nur dann darf der nächste Benutzer mit `sudo` verwalten. |
| Benutzer | Name und Benutzername `wartung`, dazu ein gutes Passwort (in den Passwort-Manager) |
| Partitionierung | „Geführt – vollständige Festplatte verwenden“, **ohne** Verschlüsselung: Sonst wartet das Gerät nach jedem Start auf ein Passwort. |
| Festplatte | die SSD (`/dev/nvme0n1` o. ä.), nicht den Stick |
| Schema | „Alle Dateien auf eine Partition“, dann „Partitionierung beenden …“ und „Ja“ |
| Spiegelserver | Italien, `deb.debian.org`, Proxy leer |
| Paketverwendungserfassung | Nein |
| Softwareauswahl | nur **„SSH server“** und „Standard-Systemwerkzeuge“. „Debian desktop environment“ und „GNOME“ abwählen. |

In der Softwareauswahl schalten Leertaste und Enter den Haken um; zu „Weiter“ kommt man mit der
Tabulatortaste. Am Ende den Stick abziehen und „Weiter“.

Nach dem Neustart am Gerät als `wartung` anmelden und die Adresse nachsehen:

```
hostname -I
```

Ab hier geht alles vom eigenen PC aus, der im selben Netz sein muss.

## 4. Paket installieren, Kiosk einrichten

Am eigenen PC, im Projektordner:

```
scp paket/infoterminal_*_all.deb wartung@<Adresse>:
ssh wartung@<Adresse>
```

Am Gerät:

```
sudo apt update
sudo apt install --no-install-recommends ./infoterminal_*_all.deb
sudo infoterminal kiosk-einrichten
sudo reboot
```

`kiosk-einrichten` zeigt zuerst, was es ändern will, und fragt nach. Es holt die nötigen Pakete, legt zwei
Benutzer ohne Rechte an und richtet Dienste, Firewall, Startmenü und die Sperren des Browsers ein. Zum
Schluss steht dort das **Kennwort für die Verwaltung, nur dieses eine Mal**. Bricht es unterwegs ab, z. B.
weil das Netz fehlt: einfach wiederholen. Sagt `apt` am Ende, der Download sei „nicht Sandbox-geschützt“
gewesen: Das ist harmlos.

Nach dem Neustart kommt ohne Zutun die Startseite, außerhalb der Betriebszeit erst, wenn jemand den
Bildschirm berührt. Beim allerersten Mal bleibt er etwa zwanzig Sekunden schwarz, später halb so lang.

```
sudo infoterminal kiosk-einrichten --pruefen      nur zeigen, ob etwas zu tun ist
sudo infoterminal status                          was läuft, wie alt die Daten sind
sudo infoterminal diagnose                        alles prüfen
```

## 5. Fernseher

Die Menünamen stammen aus Hilfeseiten für Fire-TV-Geräte von TCL, nicht vom Gerät selbst.

1. **Nicht ans Netz.** Bei der Ersteinrichtung WLAN und Anmeldung überspringen.
2. **Bild an HDMI 1:** Kabel vom Mini-PC direkt an den Fernseher, nicht über den CEC-Adapter (Abschnitt 7).
3. **Start auf HDMI:** Einstellungen › Display und Töne › Energie › Einschalten: „Letzter Eingang“.
4. **Vier-Stunden-Abschaltung aus** (automatisches Ausschalten ohne Bedienung). Berührungen am Rahmen
   zählen für den Fernseher nicht als Bedienung.
5. **CEC an**, im Menü auch „HDMI-Gerätesteuerung“ genannt.
6. **Nichts abschneiden:** Oben müssen die Sprachflaggen und unten die Fußzeile ganz zu sehen sein. Sonst
   das Bildformat auf volle Fläche ohne Vergrößerung stellen.
7. **Lautstärke** einmal mit der Fernbedienung einstellen: Fernsehen mit Ton öffnen, ganz laut drehen, und
   den Fernseher so weit zurücknehmen, dass es in der Halle nicht stört. Nach 90 Sekunden ohne Berührung
   geht der Ton aus; „Ton wieder an“ unten im Bild holt ihn zurück.

`sudo infoterminal diagnose` zeigt unter „Bildschirm“, was ankommt. Richtig ist „3840 × 2160 Bildpunkte mit
60 Hz“. Sind es 30 Hz oder weniger Bildpunkte: anderes Kabel, und im Menü des Fernsehers für diesen Eingang
den erweiterten HDMI-Modus einschalten. Steht dort eine falsche Diagonale oder keine, in `geraet.ini`
(Abschnitt 9):

```
[anzeige]
zoll = 65
```

## 6. Touchrahmen

USB-Kabel an den Mini-PC, mehr nicht. Treiber braucht er nicht, neu starten muss man auch nicht.

- Unter „Touch“ nennt die Diagnose seinen Namen. Steht dabei „gibt sich als Maus aus“, geht alles außer
  dem Zoomen mit zwei Fingern; an den Karten gibt es dafür Schaltflächen.
- Alle vier Ecken und die Ränder antippen. Trifft er daneben oder spiegelverkehrt, sitzt der Rahmen
  verdreht oder ist nicht richtig zusammengesteckt.
- Auf andere USB-Geräte hört die Anzeige nicht. Steckt ein Gast eine Tastatur an, geschieht nichts, auch
  nicht mit deren Einschalttaste.

## 7. Fernseher ein- und ausschalten: der CEC-Adapter

Ein PC kann einen Fernseher über HDMI nicht schalten. Das übernimmt der Adapter, gesteuert über USB.

**Er gehört nicht in das Bildkabel.** Bei 4K mit 60 Hz lässt er nur Bilder mit verringerter Farbauflösung
durch; mit dem vollen Bild eines PCs flackert es laut Hersteller oder bleibt schwarz. Also so:

```
Mini-PC  ── HDMI ─────────────────────►  Fernseher, HDMI 1     Bild und Ton
Mini-PC  ── USB ──►  CEC-Adapter ── HDMI ──►  Fernseher, HDMI 2     nur Schalten
```

Die zweite HDMI-Buchse des Adapters bleibt leer. Auf welchem Eingang das Bild ankommt, erkennt das
Programm selbst.

Ausprobieren:

```
sudo infoterminal fernseher status
sudo infoterminal fernseher aus
sudo infoterminal fernseher an          muss auch auf HDMI 1 umschalten
```

Antwortet der Fernseher nicht: CEC in seinem Menü einschalten, dann das Kabel an der anderen Buchse des
Adapters versuchen. Klappt es, in `geraet.ini` eintragen (Abschnitt 9):

```
[fernseher]
cec = ja
ein = "06:30"
aus = "23:00"
```

Alle zehn Minuten sieht das Gerät nach, ob der Fernseher in dieser Zeit noch an ist, und weckt ihn sonst.
Was jemand von Hand schaltet (`fernseher an|aus`), gilt bis zur nächsten geplanten Zeit. Dieselben Zeiten
gehören als `betrieb_von` und `betrieb_bis` in `server.ini`: Außerhalb davon bleibt das Bild schwarz,
auch wenn der Fernseher an ist.

## 8. Webcam

Läuft der Server auf dem Gerät, stehen bis dahin Fotos an ihrer Stelle, mit dem Hinweis „Beispielbild“. Wer
das nicht will, trägt in `geraet.ini` unter `[webcam]` `beispielbilder = nein` ein. Sobald die Kamera hängt,
ebenfalls dort:

```
[webcam]
adresse = "http://<Adresse der Kamera>/<Pfad zum Standbild>"
anmeldung = digest
benutzer = "<Benutzer>"
```

und in `geheim.ini` `webcam_kennwort = "…"`. Danach `sudo infoterminal kiosk-einrichten` und zur Probe
`sudo infoterminal webcam`: Es holt ein Bild und sagt, wie groß es ist oder was nicht stimmt.

## 9. Einstellungen ändern

| Datei in `/etc/infoterminal/` | Inhalt |
|---|---|
| `geraet.ini` | Bildschirm, Fernseher, Webcam |
| `server.ini` | Betriebszeit, Ruhezustand, Fernsehen, wer bei einem vergessenen Kennwort hilft (nur solange der Server auf dem Gerät läuft) |
| `geheim.ini` | Schlüssel und Kennwörter |

Hinein gehört nur, was vom Standard abweicht. Alle Schlüssel mit Erklärung stehen in
`/usr/share/infoterminal/`, dort in `geraet/geraet.beispiel.ini`, `geraet/geheim.beispiel.ini`
und `server/server.beispiel.ini`. Zum Beispiel:

```
sudo nano /etc/infoterminal/geraet.ini
sudo infoterminal kiosk-einrichten
```

Der zweite Befehl gehört nach jeder Änderung dazu: Er passt Firewall und Sperren des Browsers an, startet
neu, was die Einstellung liest, und nennt mit „Achtung“, was in den Dateien nicht stimmt, etwa einen
Tippfehler. Bis der berichtigt ist, gilt dort der Standardwert.

**Von der Vorführung zum Betrieb.** Zieht der Server auf den Webspace um, in `geraet.ini`:

```
[anzeige]
adresse = "https://berghotel-muster.example/terminal"
```

Der `geraeteschluessel` aus `geheim.ini` muss auch auf dem Webspace stehen, dort in `konfig/geheim.ini`.
Nach `sudo infoterminal kiosk-einrichten` ist der Server auf dem Gerät aus, der Browser darf nur noch die
neue Adresse öffnen, und Port 8085 ist zu. Sind die Schlüssel verschieden, sagt es der Befehl am Ende,
später auch `status` und `diagnose`.

## 10. Fernwartung

Das Gerät baut selbst eine WireGuard-Verbindung zu einer Gegenstelle auf, die aus dem Internet erreichbar
ist: dem eigenen Router oder einem kleinen Server. Im Hotel ist dafür nichts einzustellen. Der Befehl ist
immer derselbe und geht jedes Mal so weit, wie es sicher ist:

1. `sudo infoterminal fernwartung` erzeugt das Schlüsselpaar, zeigt den öffentlichen Schlüssel und legt
   `/etc/wireguard/wartung.conf` an.
2. Auf der Gegenstelle das Gerät eintragen: `PublicKey` ist der angezeigte Schlüssel, `AllowedIPs` die
   Adresse, die es bekommen soll, z. B. `10.77.0.2/32`.
3. In `wartung.conf` die vier Stellen mit `EINTRAGEN` ausfüllen; was hineingehört, steht jeweils darüber.
   Das Wartungsnetz darf es im Hotel nicht schon geben.
4. `sudo infoterminal fernwartung` noch einmal: Die Verbindung geht an, auch nach jedem Neustart.
5. Von der Gegenstelle aus den eigenen SSH-Schlüssel hinterlegen und damit anmelden:

   ```
   ssh-copy-id wartung@10.77.0.2
   ssh wartung@10.77.0.2
   sudo infoterminal fernwartung
   ```

   Weil diese Anmeldung über die Verbindung und mit Schlüssel kommt, wird sie jetzt zum einzigen Weg: kein
   SSH mehr aus dem Hausnetz, keines mit Kennwort. **Diese Anmeldung offen lassen und in einem zweiten
   Fenster eine neue versuchen.**

`sudo infoterminal fernwartung status` zeigt, ob die Verbindung steht. `sudo infoterminal fernwartung aus`
trennt sie und lässt SSH wieder aus dem Hausnetz zu.

**Sehen, was die Gäste sehen:**

```
sudo infoterminal bildschirmfoto            legt bildschirm.png an
scp wartung@10.77.0.2:bildschirm.png .      am eigenen PC
```

## 11. Abnahme am Gerät

- [ ] **Fernsehen nur mit schriftlicher Vereinbarung mit dem Sender.** Gibt es noch keine, vor dem ersten Gast in
      `server.ini` unter `[fernsehen]` `aktiv = nein` eintragen und `sudo infoterminal kiosk-einrichten`
      wiederholen. Dann zeigt das Gerät an seiner Stelle Webcam und Fotos, und in der Diagnose steht unter
      „Fernsehen“: „In server.ini ausgeschaltet.“ Läuft der Server auf dem Webspace, gilt die `server.ini` dort.
- [ ] **Strom weg, Strom da**, beim Mini-PC allein und bei allem zusammen: Die Startseite kommt ohne
      Tastendruck und ohne Fernbedienung, außerhalb der Betriebszeit nach einer Berührung.
- [ ] `sudo infoterminal diagnose` endet mit „Alles in Ordnung.“ Darin: 3840 × 2160 mit 60 Hz, Touchrahmen
      gefunden, „Die Grafik dekodiert H.264 in Hardware.“
- [ ] Nichts ist abgeschnitten, Schrift und Schaltflächen haben die richtige Größe.
- [ ] Berührung sitzt überall, auch in den Ecken. Langes Drücken öffnet kein Menü, sondern beim Loslassen
      die Kachel. Ein Doppeltipp öffnet nur sie, und neben einer aufliegenden Hand geht es auch. Ein
      Mauszeiger ist nie zu sehen.
- [ ] Das Fernsehen läuft ruckelfrei, auch nach einer Stunde im Ruhezustand. Auf der Fernsehseite mit Ton; 90
      Sekunden nach der letzten Berührung geht er aus, das Bild bleibt.
- [ ] `fernseher aus` und `fernseher an` wirken, danach steht wieder das Bild des Mini-PC da.
- [ ] Nach mehr als vier Stunden ohne Fernbedienung ist der Fernseher noch an.
- [ ] Netzwerkkabel ziehen: Alles bleibt bedienbar, die Live-Daten zeigen ihren Stand. Wieder anstecken:
      Nach ein bis zwei Minuten sind sie frisch.
- [ ] Ein QR-Code führt am Handy auf dieselbe Seite.
- [ ] Ein kurzer Druck auf den Knopf am Gehäuse fährt den Mini-PC herunter, ein zweiter schaltet ihn ein.
- [ ] Der Lüfter stört nicht. Die Temperatur steht auf der Statusseite (`/verwaltung/status`).
- [ ] `sudo wdctl` nennt einen Zeitgeber, bei AMD meist „SP5100 TCO timer“. Ohne ihn startet ein
      eingefrorener Rechner nicht von selbst neu.
- [ ] Fernwartung: Anmeldung von außen geht, aus dem Hausnetz nicht mehr.
- [ ] Am nächsten Morgen: `uptime -s` nennt 03:30 Uhr, und die Diagnose sagt „Nach Updates gesucht:
      heute“.

## 12. Was von selbst geschieht

| Wann | Was |
|---|---|
| laufend | Stürzen Browser oder Server ab, starten sie nach wenigen Sekunden neu. Reagiert die Seite nicht mehr, nach zweieinhalb Minuten; hat sich etwas davorgeschoben, nach rund drei. Friert der ganze Rechner ein, startet ihn der Zeitgeber in der Hardware neu, sofern er einen hat (Abschnitt 11). |
| alle 5 Minuten | Meldung an den Server, zu sehen auf der Statusseite |
| 02:00 und 02:45 Uhr | Paketlisten holen, Sicherheitsupdates einspielen |
| 03:30 Uhr | Neustart. Laufen die Updates noch, wartet er. Der Bildschirm bleibt dabei dunkel; wer ihn berührt, weckt ihn wie sonst. |
| nach einem Stromausfall | Dateisystem prüfen und ohne Rückfrage reparieren. Braucht der Router länger als der Mini-PC, kommt die Startseite nach rund vierzig Sekunden mit dem letzten Stand und wird frisch, sobald das Netz da ist. |

**Neue Fassung einspielen:** Paket wie in Abschnitt 4 kopieren und installieren; die Dienste starten dabei
neu. Trägt sie dieselbe Nummer wie die alte, `--reinstall` dazuschreiben, sonst tut apt nichts. Danach
`sudo infoterminal kiosk-einrichten`, falls sich an der Einrichtung etwas geändert hat. Steht der Server
auf dem Webspace, kommen Seiten und Inhalte von dort, und am Gerät ist nichts zu tun.

## 13. Wenn etwas nicht geht

| Was | Nachsehen |
|---|---|
| Bildschirm schwarz | Fernseher an und auf HDMI 1? Außerhalb der Betriebszeit ist Schwarz richtig, auch gleich nach dem Einschalten; eine Berührung weckt ihn. `sudo infoterminal bildschirmfoto` zeigt, was der Mini-PC ausgibt. |
| Anzeige hängt | `sudo systemctl restart infoterminal-anzeige` |
| Berührung geht nicht | USB-Kabel, Abschnitt „Touch“ der Diagnose. Infrarot stören Staub auf den Leisten, direkte Sonne und alles, was am Rahmen lehnt. |
| Live-Daten alt | `sudo infoterminal status`, dann `diagnose`: Dort steht, welche Quelle nicht antwortet. |
| Handy lädt die Seite nicht | Nur in der Vorführung: Es muss im selben Netz sein, und viele Gäste-WLANs trennen die Geräte. Die Adresse nennt `sudo infoterminal adresse`. |
| Kennwort der Verwaltung vergessen | `sudo infoterminal kennwort` |
| alles andere | `sudo journalctl -t infoterminal -b`: was seit dem letzten Start gemeldet wurde |

## 14. Notfall: Niemand kommt mehr hinein

Eine Tastatur am Gerät hilft nicht, die Anmeldung dort ist mit Absicht gesperrt. Dafür gibt es den
Installationsstick:

1. Tastatur und Stick anstecken, mit F7 vom Stick starten.
2. „Advanced options …“, dann „… Graphical rescue mode“. Sprache, Standort, Tastatur, Rechnername wie bei
   der Installation.
3. Als Root-Dateisystem die **zweite** Partition der SSD wählen (`/dev/nvme0n1p2`), `/boot/efi` einbinden:
   „Ja“, dann „Eine Shell in … ausführen“.
4. Je nachdem, was fehlt:

   ```
   infoterminal fernwartung aus      SSH wieder aus dem Hausnetz
   passwd wartung                    neues Passwort
   exit
   ```

5. Als letzten Punkt „System neu starten“ und den Stick abziehen.

## 15. Alles zurücknehmen

```
sudo infoterminal kiosk-entfernen
sudo reboot
sudo apt purge infoterminal
```

Entfernt werden Dienste, Dateien, Benutzer und die dafür geholten Pakete. Einstellungen, Hinweise und
Termine liegen danach gepackt in `/var/backups/`. Die Fernwartung bleibt; abschalten mit
`sudo infoterminal fernwartung aus`, bevor das Paket verschwindet.

## 16. Ubuntu statt Debian

Geht mit Ubuntu Server 24.04 und 26.04, ohne Desktop, mit denselben Befehlen ab Abschnitt 4. Unterschiede:

- Chromium kommt dort als Snap. `kiosk-entfernen` lässt ihn stehen: `sudo snap remove chromium`.
- Unter 24.04 ist bei Touchrahmen, die sich als Maus ausgeben, der Mauszeiger zu sehen, und die erste
  Berührung nach dem Start geht verloren. Mit Debian 13 und Ubuntu 26.04 nicht.
- Ein eingefrorener Rechner bleibt stehen: Ubuntu sperrt die Treiber für den Zeitgeber in der Hardware.

## 17. Was wo steht

| | |
|---|---|
| `/etc/infoterminal/` | Einstellungen, dazu `kiosk.json`: was die Einrichtung geändert hat |
| `/var/lib/infoterminal/` | Daten des Servers: Live-Daten, Webcam, Hinweise, Termine |
| `/home/kiosk/infoterminal/` | Profil und Protokoll des Browsers |
| `/usr/share/infoterminal/` | das Programm |
| `infoterminal-anzeige` | Dienst für Cage und Chromium, Benutzer `kiosk` |
| `infoterminal-server`, `infoterminal-dienste` | Server, dazu Webcam, Fernseher und Meldung, Benutzer `infoterminal` |
| `infoterminal-firewall` | Von außen offen sind nur SSH und in der Vorführung Port 8085, beides nur aus dem Hausnetz oder über die Fernwartung. |
| `infoterminal-neustart.timer`, `infoterminal-waechter.timer` | nächtlicher Neustart; Ausfälle melden und aufräumen |

Die Dateien, die unter `/etc` landen, liegen im Projekt fertig in `geraet/kiosk/dateien/`. Von Hand
geänderte stellt `kiosk-einrichten` wieder her.
