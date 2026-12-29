import contextlib
import dataclasses
import io
import json
import os
import shutil
import subprocess
import sys
import tempfile
import time
import unittest
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from types import SimpleNamespace
from unittest import mock

from support import FAKES, GERAET, PICTURE, PORT, PROJECT, FolderTest, serving, wait_for

from kamera_nachbilden import Camera as FakeCamera

from infoterminal import cli, diagnose, hotspot, launcher, network, report, server, tv
from infoterminal.files import read_json
from infoterminal.paths import COMMAND, SYSTEM_CONFIG
from infoterminal.settings import load_device, load_secrets, prepare


class CliTest(FolderTest):
    def call(self, *arguments: str) -> tuple[int, str, str]:
        output, errors = io.StringIO(), io.StringIO()
        with contextlib.redirect_stdout(output), contextlib.redirect_stderr(errors):
            code = cli.main(list(arguments))
        return code, output.getvalue(), errors.getvalue()


class UsageTest(CliTest):
    def test_help(self):
        for arguments in ((), ("--hilfe",), ("--help",), ("-h",)):
            code, text, _ = self.call(*arguments)
            self.assertEqual(code, 0)
            for name in cli.COMMANDS:
                self.assertIn(f"infoterminal {name}", text)
        self.assertIn("--ohne-browser", self.call("start", "--hilfe")[1])
        self.assertFalse(self.paths.config.exists(), "Hilfe legt nichts an")

    def test_the_command_is_shown_as_it_is_typed(self):
        source = (GERAET / "infoterminal/paths.py").read_text(encoding="utf-8")
        for folder, command in ((SYSTEM_CONFIG.name, "infoterminal"), (f"{SYSTEM_CONFIG.name}/kopie", "./infoterminal")):
            names = {"__name__": "infoterminal.paths", "__file__": f"/usr/share/{folder}/geraet/infoterminal/paths.py"}
            exec(source, names)
            self.assertEqual(names["COMMAND"], command)
        self.assertIn("Hilfe: ./infoterminal --hilfe", self.call("statu")[2])

    def test_typing_errors(self):
        for arguments, text in ((("statu",), "Gemeint war vielleicht status"),
                                (("start", "--zol", "65"), "Gemeint war vielleicht --zoll"),
                                (("start", "--zoll"), "fehlt der Wert"), (("start", "--zoll=riesig"), "Bilddiagonale"),
                                (("start", "--port", "80"), "1024 bis 65535"), (("start", "--fenster=ja"), "keinen Wert"),
                                (("fernseher",), "an, aus oder status"), (("hotspot", "ein"), "an, aus oder status"),
                                (("stopp", "jetzt"), "gibt es hier nicht")):
            with self.subTest(arguments):
                code, _, errors = self.call(*arguments)
                self.assertEqual(code, 2)
                self.assertIn(text, errors)

    def test_nothing_runs(self):
        self.write("leer", 0)
        code, text, _ = self.call("status")
        self.assertEqual(code, 1)
        self.assertRegex(text, r"Server: +aus")
        self.assertRegex(text, r"Speicherplatz: +\d+ MB frei\n")
        self.assertEqual(self.call("stopp")[:2], (0, "Es läuft nichts.\n"))
        self.assertFalse(self.paths.data.exists(), "Nachsehen legt nichts an")

    def test_address(self):
        with mock.patch.object(network, "addresses", lambda: ["192.168.1.20"]):
            code, text, errors = self.call("adresse")
        self.assertEqual((code, text), (0, "http://192.168.1.20:8085\n"))
        self.assertIn("läuft gerade nicht", errors)
        with mock.patch.object(network, "addresses", lambda: []):
            self.assertEqual(self.call("adresse")[0], 1)
        for on, way in ((False, "sudo ufw allow 8085/tcp"), (True, f"{cli.COMMAND} hotspot status nennt die Zeilen dafür")):
            with self.subTest(on), mock.patch.object(network, "addresses", lambda: ["10.42.0.1"]), \
                    mock.patch.object(network, "firewall_on", lambda: True), mock.patch.object(hotspot, "left_on", lambda _: on):
                self.assertIn(f"sperrt die Firewall: {way}\n", self.call("adresse")[2])
                *_, (_, line) = diagnose._network(self.paths, self.configure(), 8085)
                self.assertTrue(line.endswith(f"Erreichen Handys die Seite nicht: {way}"), line)
        for told, expected in (("http://192.168.1.20:8085", "http://192.168.1.20:8085"), ("http://127.0.0.1:8085", ""), (None, "")):
            with mock.patch.object(launcher.Api, "get", lambda *_: {"basisAdresse": told}):
                self.assertEqual(launcher.phone_address("http://127.0.0.1:8085"), expected)

    def test_phones_that_are_shut_out(self):
        """Die Adresse für die QR-Codes kennt der Server auch dann, wenn sie kein Handy erreicht."""
        for text, shut_out in (("", False), ("im_hausnetz = nein\n", True), ('im_hausnetz = nein\nadresse = "https://example.org"\n', False)):
            self.paths.device_ini.unlink(missing_ok=True)
            self.configure(f"[anzeige]\n{text}")
            with self.subTest(text), mock.patch.object(server, "health", lambda _: server.Health("0.1.0", "")), \
                    mock.patch.object(server, "refuses", lambda *_: False), mock.patch.object(cli, "_print_ages"), \
                    mock.patch.object(server, "access_problem", lambda _: ""), \
                    mock.patch.object(cli, "phone_address", lambda _: "http://192.168.1.20:8085"):
                self.assertRegex(self.call("status")[1], r"Handys: +" + (r"ausgeschaltet \(im_hausnetz = nein" if shut_out else "http://192"))

    def test_little_space_left(self):
        for free, warned in ((1_200_000_000, False), (999_000_000, True)):
            with self.subTest(free), mock.patch.object(report.shutil, "disk_usage", lambda _: SimpleNamespace(free=free)):
                self.assertEqual("Speicherplatz wird knapp" in self.call("status")[1], warned)
                mark, text = next(line for line in diagnose._system(self.paths) if "MB frei" in line[1])
                self.assertEqual((mark, text.split()[0]), (diagnose.BAD if warned else diagnose.GOOD, str(free // 1_000_000)))

    @unittest.skipUnless(shutil.which("php"), "PHP fehlt")
    def test_what_does_not_fit_together_is_named(self):
        """Der Server läuft, aber mit einem Tippfehler in server.ini und einem anderen Geräteschlüssel."""
        (self.paths.root / "server/privat").symlink_to(PROJECT / "server/privat")
        self.assertNotIn("Achtung", self.call("status")[1], "Den Schlüssel legt erst der Start an")
        settings = self.configure()
        self.paths.server_ini.write_text("[fernsehen]\naktiv = nien\n")
        mistake = 'server.ini: "nien" ist für "aktiv" im Abschnitt [fernsehen] nicht zulässig, es gilt der Standardwert'
        for refused in (True, False):
            with self.subTest(refused), mock.patch.object(server, "health", lambda _: server.Health("0.1.0", "")), \
                    mock.patch.object(server, "refuses", lambda *_: refused), mock.patch.object(cli, "_print_ages"), \
                    mock.patch.object(cli, "phone_address", lambda _: ""):
                code, text, _ = self.call("status")
                self.assertEqual(code, int(refused))
                self.assertIn(f"  Achtung: {mistake}\n", text)
                self.assertEqual(f"am Gerät in {self.paths.secrets_ini}, am Server in dessen geheim.ini" in text, refused)
                lines = list(diagnose._settings(self.paths, settings, [], "http://127.0.0.1:8085"))
                self.assertIn((diagnose.BAD, mistake), lines)
                self.assertEqual((diagnose.GOOD, "Geräteschlüssel ist gesetzt.") in lines, not refused)
                self.assertEqual("verschiedene Geräteschlüssel" in str(lines), refused)

    def test_access_code_the_server_refuses(self):
        """Der Webserver ist verschlossen: Mit dem falschen Code führten die QR-Codes vor die Tür."""
        answers = {"/api/gesund": {"ok": True, "version": "0.1.0"}, "/api/konfiguration": {"basisAdresse": "https://beispiel.it"},
                   **{f"/api/{topic}": {"stand": "2026-12-23T12:00:00+01:00", "veraltet": True} for topic in
                      ("wetter", "veranstaltungen", "verkehr", "bahnen", "webcam")}}

        class Locked(BaseHTTPRequestHandler):
            def do_GET(self):
                path, _, query = self.path.partition("?")
                free = path in answers and path != "/api/webcam" or "zugang=abcd-efgh" in query.split("&")
                body = json.dumps(answers[path]).encode() if free and path in answers else b"<!doctype html>"
                self.send_response(200 if free else 403)
                self.send_header("Content-Length", str(len(body)))
                self.end_headers()
                self.wfile.write(body)

            def log_message(self, *_):
                pass

        with serving(ThreadingHTTPServer(("127.0.0.1", PORT), Locked)), \
                mock.patch.object(server, "refuses", lambda *_: False):
            for address, told in (("/terminal?zugang=abcd-efgh", ""), ("/terminal?zugang=abcd-efgx", "nimmt der Server nicht an"),
                                  ("/terminal", "in geraet.ini fehlt er"), ("", "in geraet.ini fehlt er")):
                self.paths.device_ini.unlink(missing_ok=True)
                settings = self.configure(f'[anzeige]\nadresse = "http://127.0.0.1:{PORT}{address}"\n')
                with self.subTest(address):
                    code, text, _ = self.call("status")
                    self.assertEqual((code, told in text), (int(bool(told)), True))
                    self.assertEqual("Noch nicht öffentlich" in text, bool(told))
                    self.assertRegex(text, r"Webcam: +" + (r"HTTP 403\n" if told else r"\d+ (Stunden|Tage), veraltet"))
                    with_code = "zugang=" in address
                    self.assertRegex(text, r"Handys: +https://beispiel\.it" + (r" \(nur mit Zugangscode\)\n" if with_code else r"\n"))
                    code, text, errors = self.call("adresse")
                    self.assertEqual((code, text, "Zugangscode" in errors), (0, "https://beispiel.it\n", with_code))
                    lines = list(diagnose._server(settings, settings.base_url()))
                    self.assertEqual([mark for mark, _ in lines], [diagnose.GOOD, diagnose.BAD] if told else [diagnose.GOOD])
        self.assertEqual(server.access_problem(settings), "", "Ohne Antwort ist über den Code nichts bekannt")
        self.paths.device_ini.unlink()
        with mock.patch.object(server, "Api", side_effect=AssertionError("Der eigene Server hat keinen Code")):
            self.assertEqual(server.access_problem(self.configure()), "")

    def test_full_disk_is_explained(self):
        with mock.patch.object(cli, "find_paths", mock.Mock(side_effect=OSError(28, "No space left on device", "/daten"))):
            code, _, errors = self.call("status")
        self.assertEqual((code, errors), (1, "Fehler: /daten: No space left on device\n"))


class SingleCommandsTest(CliTest):
    def test_tv(self):
        self.write("cec.json", {"adapter": "da", "strom": "standby", "gehorcht": True})
        with mock.patch.object(tv, "WAKE_SECONDS", 0):
            self.assertEqual(self.call("fernseher", "status")[:2], (0, "Der Fernseher ist aus.\n"))
            self.assertEqual(self.call("fernseher", "an")[0], 0)
            self.assertEqual(self.lines("cec.log"), ["pow 0", "on 0", "as", "pow 0"])
            self.assertEqual(self.call("fernseher", "aus")[0], 0)
            self.assertEqual(read_json(tv._manual_file(self.paths))["wunsch"], "aus")
            self.write("cec.json", {"adapter": "da", "strom": "unknown", "gehorcht": False})
            code, text, _ = self.call("fernseher", "an")
            self.assertEqual(code, 1)
            self.assertIn("Anynet+", text)
            self.write("cec.json", {"adapter": "fehlt"})
            self.assertIn("Kein CEC-Adapter", self.call("fernseher", "status")[2])

    def test_hotspot(self):
        self.write("nmcli.json", {
            "laeuft": True, "funk": "enabled", "schalter": False, "adresse": True, "fehler": "", "profile": {},
            "karten": {"wlp1s0": {"art": "wifi", "zustand": "disconnected", "ap": "yes", "uuid": ""}}})
        with mock.patch.object(network, "online", lambda: False), mock.patch.object(network, "firewall_on", lambda: False):
            code, text, _ = self.call("hotspot", "an")
            password = read_json(self.paths.lan_file)["wlan"]["passwort"]
            self.assertEqual(code, 0)
            for part in (hotspot.NAME, password, "http://10.42.0.1:8085", "kein Internet", "infoterminal start"):
                self.assertIn(part, text)
            self.assertIn(password, self.call("hotspot", "an")[1], "ein zweites Mal ändert nichts")
            self.assertIn(password, self.call("hotspot", "status")[1])
            self.assertEqual(self.call("hotspot", "aus")[1], "Das Vorführ-WLAN ist aus.\n")
            self.configure('[anzeige]\nadresse = "http://127.0.0.1:9/terminal"\nim_hausnetz = nein\n')
            remote = self.call("hotspot", "an")[1]
            self.call("hotspot", "aus")
        self.assertIn("Adresse:   http://127.0.0.1:9\n", remote, "mit Webserver führt nichts auf dieses Gerät")
        self.assertIn("http://127.0.0.1:9 antwortet nicht.", remote)
        for part in ("8085", "im_hausnetz", "infoterminal start"):
            self.assertNotIn(part, remote)
        self.assertIn("ist aus", self.call("hotspot", "status")[1])
        self.assertIn("war nicht an", self.call("hotspot", "aus")[1])
        self.assertNotIn("ufw", text, "ohne Firewall ist nichts freizugeben")

    def test_hotspot_behind_a_firewall(self):
        self.write("nmcli.json", {
            "laeuft": True, "funk": "enabled", "schalter": False, "adresse": True, "fehler": "", "profile": {},
            "karten": {"wlp1s0": {"art": "wifi", "zustand": "disconnected", "ap": "yes", "uuid": ""}}})
        with mock.patch.object(network, "firewall_on", lambda: True):
            opened, closed, again = (self.call("hotspot", wish)[1] for wish in ("an", "aus", "aus"))
        self.assertIn("""
sudo ufw allow in on wlp1s0 to any port 67 proto udp &&
sudo ufw allow in on wlp1s0 to any port 53 &&
sudo ufw allow in on wlp1s0 to any port 8085 proto tcp &&
sudo ufw route allow in on wlp1s0
""", opened)
        self.assertIn("""
sudo ufw delete allow in on wlp1s0 to any port 67 proto udp &&
sudo ufw delete allow in on wlp1s0 to any port 53 &&
sudo ufw delete allow in on wlp1s0 to any port 8085 proto tcp &&
sudo ufw route delete allow in on wlp1s0
""", closed)
        self.assertNotIn("ufw", again)

    def test_webcam_without_camera_or_server(self):
        self.assertIn("keine Kamera eingetragen", self.call("webcam")[2])
        for text, samples in (("", True), ("[webcam]\nbeispielbilder = nein\n", False)):
            ((mark, line),) = diagnose._camera(self.paths, self.configure(text))
            self.assertEqual((mark, "Beispielbilder" in line), (diagnose.INFO, samples))

    @unittest.skipUnless(shutil.which("php"), "PHP fehlt")
    def test_webcam_reaches_the_server(self):
        folder = self.folder / "bilder"
        folder.mkdir()
        (folder / "1.jpg").write_bytes(PICTURE)
        self.configure(f'[anzeige]\nport = {PORT}\nim_hausnetz = nein\n[webcam]\nanmeldung = digest\nbenutzer = "gast"\n'
                       f'adresse = "http://127.0.0.1:{PORT + 1}/bild.jpg"\n')
        with self.paths.secrets_ini.open("a") as file:
            file.write('webcam_kennwort = "geheim"\n')
        camera = FakeCamera(("127.0.0.1", PORT + 1), folder, auth="digest", user="gast", password="geheim")
        with serving(camera), mock.patch("kamera_nachbilden.Handler.log_message"):
            self.assertIn("infoterminal start", self.call("webcam")[2])
            with subprocess.Popen([sys.executable, str(GERAET / "infoterminal.py"), "server"],
                                  stdout=subprocess.DEVNULL) as server:
                try:
                    wait_for(lambda: self.call("status")[0] == 0)
                    code, text, errors = self.call("webcam")
                    self.assertEqual(code, 0, errors)
                    self.assertIn("160 × 120", text)
                finally:
                    server.terminate()
        sent = json.loads((self.paths.data / "test-webcam.json").read_text())
        self.assertEqual(set(sent), {"aufgenommen", "fremde_quelle", "titel"})
        for name in ("bild", "klein"):
            self.assertNotIn(b"Testkamera", (self.paths.data / f"test-{name}.jpg").read_bytes())

    @unittest.skipUnless(shutil.which("php"), "PHP fehlt")
    def test_password_passes_settings_on(self):
        self.assertIn("kennwort.php fehlt", self.call("kennwort")[2])
        script = self.paths.root / "dist/privat/bin/kennwort.php"
        script.parent.mkdir(parents=True)
        script.write_text("<?php file_put_contents(getenv('INFOTERMINAL_DATEN') . '/aufruf', "
                          "getenv('INFOTERMINAL_KONFIG') . ' ' . implode(' ', array_slice($argv, 1))); exit(5);")
        code, text, _ = self.call("kennwort", "status")
        self.assertEqual((code, text), (5, ""))
        self.assertEqual((self.paths.data / "aufruf").read_text(), f"{self.paths.config} status")
        self.configure('[anzeige]\nadresse = "https://hotel.example/terminal"\n')
        for arguments, line in ((("kennwort",), "verwaltung_kennwort"), (("kennwort", "status"), "status_kennwort")):
            self.assertRegex(self.call(*arguments)[1], f"Für https://hotel.example muss danach die Zeile {line} ")


class KioskUserTest(CliTest):
    """Im Kiosk gehören Einstellungen und Daten root und dem Benutzer der Dienste."""

    def call_as(self, number: int, name: str, *arguments: str) -> tuple[int, str, str]:
        paths = dataclasses.replace(self.paths, config=SYSTEM_CONFIG)
        with mock.patch.object(cli, "find_paths", lambda: paths), mock.patch.object(cli.os, "geteuid", lambda: number), \
                mock.patch.object(cli.pwd, "getpwuid", lambda _: SimpleNamespace(pw_name=name)):
            return self.call(*arguments)

    def test_who_may_run_a_command(self):
        with mock.patch.dict(cli.COMMANDS, status=cli.Command(lambda *_: 0, "", "")):
            code, _, errors = self.call_as(1000, "wartung", "status")
            self.assertEqual(code, 1)
            self.assertIn(f"sudo {COMMAND} status", errors)
            for number, name in ((0, "root"), (980, "infoterminal")):
                self.assertEqual(self.call_as(number, name, "status")[0], 0)

    def test_sudo_only_where_it_is_needed(self):
        """Auf dem PC in der Vorführung gälten mit sudo die Einstellungen von root."""
        done = cli.Command(lambda *_: 0, "", "")
        with mock.patch.object(cli.os, "geteuid", lambda: 0), mock.patch.dict(os.environ, SUDO_USER="gast"), \
                mock.patch.dict(cli.COMMANDS, {"status": done, "fernwartung": done}):
            code, _, errors = self.call("status")
            self.assertEqual(code, 1)
            self.assertIn(f"ohne sudo: {COMMAND} status", errors)
            self.assertEqual(self.call("fernwartung")[0], 0)
            # systemd startet den Kiosk zum Teil als root, aber nie mit sudo.
            os.environ.pop("SUDO_USER")
            self.assertEqual(self.call("status")[0], 0)

    def test_screenshot_belongs_to_the_person_logged_in(self):
        picture = self.folder / "bild.png"
        login = {"SUDO_UID": str(os.getuid()), "SUDO_GID": str(os.getgid())}
        with mock.patch.object(cli.kiosk_display, "ask_display", lambda *_: b"Bild"), mock.patch.dict(os.environ, login), \
                mock.patch.object(cli.os, "chown") as chown:
            code, text, _ = self.call_as(0, "root", "bildschirmfoto", str(picture))
        self.assertEqual((code, picture.read_bytes()), (0, b"Bild"))
        self.assertIn(str(picture), text)
        chown.assert_called_once_with(picture, os.getuid(), os.getgid())
        self.assertIn("nur am Gerät", self.call("bildschirmfoto")[2])

    def test_root_hands_over_to_the_user_of_the_services(self):
        with mock.patch.object(cli.os, "execvp", side_effect=SystemExit) as handed, self.assertRaises(SystemExit):
            self.call_as(0, "root", "fernseher", "an")
        command = handed.call_args[0][1]
        self.assertIn("--reuid=infoterminal", command)
        self.assertEqual(command[-2:], ["fernseher", "an"])


class DiagnoseTest(CliTest):
    def test_report_without_secrets(self):
        self.write("cec.json", {"adapter": "da"})
        prepare(self.paths)
        with self.paths.secrets_ini.open("a") as file:
            file.write('webcam_kennwort = "ganzgeheim"\n')
        with self.paths.device_ini.open("a") as file:
            file.write(f'[anzeige]\nbrowser = "{FAKES / "browser"}"\nzol = 65\n'
                       f'[webcam]\nadresse = "http://127.0.0.1:{PORT}/x"\n')
        with mock.patch.object(diagnose, "_reach", lambda host: "gesperrt" if "sta.bz" in host else ""), \
                mock.patch.object(diagnose, "_stream", lambda *_: iter([(diagnose.GOOD, "Stream")])):
            code, text, _ = self.call("diagnose")
        self.assertEqual(code, 1)
        for part in ("Chromium 156.0.8078.159", "[anzeige] zol gibt es nicht", "Verwaltung hat kein Kennwort",
                     "efa.sta.bz.it ist nicht erreichbar (gesperrt)", "Kamera ist nicht erreichbar",
                     "CEC-Adapter an /dev/ttyACM0"):
            self.assertIn(part, text)
        for secret in ("ganzgeheim", load_secrets(self.paths).device_key):
            self.assertNotIn(secret, text)

    def test_search_for_updates(self):
        now = time.time()
        for ages, mark, text in (({}, diagnose.INFO, "noch nicht gesucht"),
                                 ({"update-stamp": 0, "upgrade-stamp": 9}, diagnose.GOOD, "gesucht: heute"),
                                 ({"update-stamp": 9}, diagnose.BAD, "Seit 9 Tagen"),
                                 # Unter Ubuntu gibt es beide.
                                 ({"update-stamp": 9, "update-success-stamp": 1}, diagnose.GOOD, "gesucht: gestern"),
                                 ({"update-stamp": 0, "update-success-stamp": 9}, diagnose.GOOD, "gesucht: heute")):
            with self.subTest(ages), tempfile.TemporaryDirectory() as folder:
                for name, days in ages.items():
                    (Path(folder) / name).touch()
                    os.utime(Path(folder) / name, (now - days * 86_400,) * 2)
                found, line = diagnose._updates(Path(folder))
                self.assertEqual(found, mark)
                self.assertIn(text, line)

    def test_stream(self):
        """Ob der Sender läuft, sagt der Server, nicht die Datei auf diesem Gerät."""
        television, asked = {}, []

        class Stream(BaseHTTPRequestHandler):
            def do_GET(self):
                self.send_response(404 if self.path == "/weg" else 200)
                # Wie bei echten Sendern steht die Erlaubnis nur in Antworten auf Anfragen mit Origin, und selten fehlt sie auch dort.
                forgotten = self.path == "/vergessen" and not asked.append(self.path) and len(asked) == 1
                if self.path != "/gesperrt" and not forgotten and self.headers["Origin"] == base:
                    self.send_header("Access-Control-Allow-Origin", "*")
                self.end_headers()
                self.wfile.write(json.dumps({"fernsehen": television}).encode() if self.path == "/api/konfiguration" else
                                 b"<html>" if self.path == "/seite" else b"#EXTM3U\n")

            def log_message(self, *_):
                pass

        base = f"http://127.0.0.1:{PORT}"
        ((mark, line),) = diagnose._stream(base)
        self.assertEqual(mark, diagnose.INFO)
        self.assertIn("weiß nur der Server, und der antwortet nicht", line)
        with serving(ThreadingHTTPServer(("127.0.0.1", PORT), Stream)), mock.patch.object(diagnose.time, "sleep"):
            television["aktiv"] = False
            self.assertEqual(list(diagnose._stream(base)), [(diagnose.INFO, "In server.ini ausgeschaltet.")])
            for path, marks, text in (("/gut", [diagnose.GOOD], "antwortet"),
                                      ("/vergessen", [diagnose.GOOD], "antwortet"),
                                      ("/gesperrt", [diagnose.GOOD, diagnose.BAD], "Umweg über den Server"),
                                      ("/seite", [diagnose.BAD], "keine Wiedergabeliste"),
                                      ("/weg", [diagnose.BAD], "HTTP 404")):
                with self.subTest(path):
                    television.update(aktiv=True, streams={"de": base + path})
                    lines = list(diagnose._stream(base))
                    self.assertEqual([mark for mark, _ in lines], marks)
                    self.assertIn(text, lines[-1][1])

    def test_mode_of_the_tv(self):
        told = b"HDMI-A-1\n  Modes:\n    3840x2160 px, 30.000000 Hz\n    3840x2160 px, 60.000000 Hz (preferred, current)\n"
        with mock.patch.object(diagnose.os, "geteuid", lambda: 0):
            for answer, text in ((told, "3840 × 2160 Bildpunkte mit 60 Hz"), (b"HDMI-A-1\n  Enabled: no\n", "Kein Bild")):
                with mock.patch.object(diagnose, "ask_display", lambda *_: answer):
                    (line,) = diagnose._mode()
                    self.assertIn(text, line[1])
            # Auf diesem Rechner gibt es keine Sitzung des Kiosks.
            self.assertEqual(list(diagnose._mode()), [(diagnose.BAD, "Die Anzeige läuft gerade nicht.")])

    def test_touch_frame(self):
        def devices(*properties: str) -> str:
            return "\n\n".join(["P: /devices/pci\nE: SUBSYSTEM=pci",
                                'P: /devices/usb/input7\nE: NAME="Maus"\nE: REL=1943\nE: ID_INPUT_MOUSE=1', *properties])

        frame = 'P: /devices/usb/input8\nE: NAME="IR-Rahmen"\nE: ABS=2738000000000003\nE: ID_INPUT_{}=1'
        kiosk = dataclasses.replace(self.paths, config=SYSTEM_CONFIG)
        for paths, found, expected in (
                (kiosk, [frame.format("TOUCHSCREEN")], [(diagnose.GOOD, "IR-Rahmen")]),
                (kiosk, [frame.format("MOUSE")], [(diagnose.INFO, "gibt sich als Maus aus")]),
                (kiosk, [], [(diagnose.BAD, "USB-Kabel")]),
                (self.paths, [], [(diagnose.INFO, "Kein Touch")])):
            with self.subTest(expected), mock.patch.object(diagnose, "_output", lambda *_: devices(*found)):
                lines = list(diagnose._touch(paths))
                self.assertEqual([mark for mark, _ in lines], [mark for mark, _ in expected])
                self.assertIn(expected[0][1], lines[0][1])

    def test_a_failing_check_does_not_stop_the_report(self):
        settings, warnings = load_device(self.paths)
        output = io.StringIO()
        broken = mock.Mock(side_effect=RuntimeError("kaputt"))
        with contextlib.redirect_stdout(output), mock.patch.multiple(
                diagnose, _system=broken, _sources=broken, _stream=broken, _browser=broken):
            diagnose.diagnose(self.paths, settings, warnings, PORT)
        self.assertEqual(output.getvalue().count("Prüfung gescheitert: RuntimeError: kaputt"), 4)
        self.assertIn("Webcam", output.getvalue())


if __name__ == "__main__":
    unittest.main()
