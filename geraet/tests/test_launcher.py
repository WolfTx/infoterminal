import errno
import json
import os
import shutil
import signal
import socket
import subprocess
import sys
import time
import unittest
from pathlib import Path
from unittest import mock

from support import FAKES, GERAET, PORT, PROJECT, FolderTest, is_listening, wait_for

from infoterminal import launcher, process, running, server
from infoterminal.files import write_json
from infoterminal.running import AlreadyRunning, Running
from infoterminal.settings import load_secrets

COMMAND = [sys.executable, str(GERAET / "infoterminal.py")]

# Hier greift der Wächter schon nach einer halben Sekunde ein statt nach Minuten.
IMPATIENT = [sys.executable, "-c",
             f"import sys; sys.path.insert(0, {str(GERAET)!r}); from infoterminal import launcher, watchdog; "
             "watchdog.PAUSE = watchdog.SOON = launcher.SIGN_EVERY = 0.2; watchdog.SILENCE = watchdog.START = 0.5; "
             "from infoterminal.cli import main; sys.exit(main(sys.argv[1:]))"]


@unittest.skipUnless(shutil.which("php"), "PHP fehlt")
class LauncherTest(FolderTest):
    """Das ganze Programm mit nachgestelltem Browser und nachgestelltem Server."""

    @classmethod
    def setUpClass(cls):
        # Startet ein Skript die Tests im Hintergrund (werkzeuge/pruefen.sh), sind Strg+C und unter
        # nohup auch SIGHUP stillgelegt. Jedes Programm erbt das, und die Tests liefen ins Leere.
        for number in (signal.SIGINT, signal.SIGHUP):
            if signal.getsignal(number) == signal.SIG_IGN:
                signal.signal(number, signal.default_int_handler)
                cls.addClassCleanup(signal.signal, number, signal.SIG_IGN)

    def setUp(self):
        super().setUp()
        self.configure(f'[anzeige]\nport = {PORT}\nim_hausnetz = nein\nbrowser = "{FAKES / "browser"}"\n')
        self.started: list[subprocess.Popen] = []
        self.addCleanup(self.clean_up)

    def clean_up(self) -> None:
        for each in self.started:
            if each.poll() is None:
                each.terminate()
            each.communicate(timeout=10)
        self.assertEqual(self.remains(), [], "Prozesse sind übrig geblieben")
        self.assertFalse(is_listening(PORT))

    def remains(self) -> list[str]:
        """Laufende Prozesse, die aus diesem Test stammen. Erkennbar an ihrer Umgebung."""
        mark = f"INFOTERMINAL_DATEN={self.paths.data}\0".encode()
        found = []
        for folder in Path("/proc").glob("[0-9]*"):
            try:
                if folder.name != str(os.getpid()) and mark in (folder / "environ").read_bytes():
                    found.append((folder / "cmdline").read_bytes().replace(b"\0", b" ").decode())
            except OSError:
                continue
        return found

    def start(self, *arguments: str, command: list[str] = COMMAND, **environment: str) -> subprocess.Popen:
        program = subprocess.Popen([*command, *arguments], env={**os.environ, **environment}, text=True,
                                   stdout=subprocess.PIPE, stderr=subprocess.STDOUT, start_new_session=True)
        self.started.append(program)
        return program

    def call(self, *arguments: str) -> tuple[int, str]:
        done = subprocess.run([*COMMAND, *arguments], capture_output=True, text=True, timeout=30)
        return done.returncode, done.stdout + done.stderr

    def windows(self) -> list[dict]:
        """Alle bisherigen Aufrufe des Browsers."""
        try:
            return [json.loads(line) for line in (self.paths.data / "test-browser.jsonl").read_text().splitlines()]
        except FileNotFoundError:
            return []

    def state(self, role: str) -> dict:
        try:
            return json.loads((self.paths.runtime / f"{role}.json").read_text())
        except FileNotFoundError:
            return {}

    def running(self, *arguments: str) -> subprocess.Popen:
        program = self.start("start", *arguments)
        wait_for(lambda: self.windows() and self.state("anzeige").get("programm"))
        return program

    def test_first_start(self):
        program = self.running("--zoll", "65")
        key = load_secrets(self.paths).device_key
        ((*switches, address),) = [window["aufruf"] for window in self.windows()]
        self.assertEqual(address, f"http://127.0.0.1:{PORT}/terminal?zoll=65#schluessel={key}")
        self.assertIn("--kiosk", switches)
        self.assertIn(f"--user-data-dir={self.paths.data / 'browser'}", switches)
        wait_for(lambda: (self.paths.data / "test-meldung.json").exists())
        code, text = self.call("status")
        self.assertEqual(code, 0, text)
        self.assertRegex(text, r"Wetter: +10 Minuten\n")
        self.assertRegex(text, r"Veranstaltungen: +3 Stunden, veraltet\n")
        self.assertRegex(text, r"Webcam: +noch keine Daten\n")
        code, text = self.call("start")
        self.assertEqual(code, 1)
        self.assertIn("läuft schon seit", text)
        program.send_signal(signal.SIGINT)
        output, _ = program.communicate(timeout=10)
        self.assertEqual(program.returncode, 0, output)
        self.assertNotIn("Neu angelegt", output, "Alle drei Dateien sind schon da")
        password = output.partition("Kennwort für die Verwaltung: ")[2].splitlines()[0]
        check = "exit(password_verify($argv[1], $argv[2]) ? 0 : 1);"
        self.assertEqual(subprocess.run(["php", "-r", check, password, load_secrets(self.paths).admin_hash]).returncode, 0)
        self.assertNotIn(password, (self.paths.logs / "geraet.log").read_text())
        # Beim zweiten Mal gibt es kein neues Kennwort, und angelegt wird nur, was fehlt.
        self.paths.server_ini.unlink()
        program = self.running()
        program.terminate()
        output, _ = program.communicate(timeout=10)
        self.assertNotIn("Kennwort", output)
        self.assertIn(f"  Neu angelegt in {self.paths.config}: server.ini\n", output)

    def test_every_way_to_end(self):
        def killed(program):
            program.kill()
            wait_for(lambda: not self.remains())

        ways = {
            "Strg+C": (lambda program: program.send_signal(signal.SIGINT), 0),
            "SIGTERM": (lambda program: program.terminate(), 0),
            "Terminal zu": (lambda program: program.send_signal(signal.SIGHUP), 0),
            "stopp": (lambda program: self.assertEqual(self.call("stopp")[0], 0), 0),
            "SIGKILL": (killed, -signal.SIGKILL),
        }
        for name, (end, code) in ways.items():
            with self.subTest(name):
                count = len(self.windows())
                program = self.start("start")
                wait_for(lambda: len(self.windows()) > count and len(self.remains()) > 10)
                end(program)
                self.assertEqual(program.wait(10), code)
                self.assertEqual(self.remains(), [])
                self.assertFalse(is_listening(PORT))

    def test_browser_that_ends_at_once(self):
        program = self.start("start", NACHBAU_ENDE="7")
        output, _ = program.communicate(timeout=10)
        self.assertEqual(program.returncode, 1)
        self.assertIn("gleich wieder ausgegangen (Rückgabewert 7)", output)
        self.assertIn("nachgestellte Meldung", output)

    def test_a_crashed_browser_comes_back_but_not_forever(self):
        for ending, windows in (("0", 1), ("7", 3)):
            with self.subTest(ending):
                count = len(self.windows())
                output, _ = self.start("start", NACHBAU_ENDE=ending, NACHBAU_DAUER="3.5").communicate(timeout=30)
                self.assertEqual(self.started[-1].returncode, int(ending != "0"), "geschlossen oder abgestürzt")
                self.assertEqual(len(self.windows()) - count, windows)
                self.assertEqual(output.count("abgestürzt (Rückgabewert 7) und wird neu geöffnet"), windows - 1)
        self.assertIn("Der Browser ist abgestürzt (Rückgabewert 7). Seine letzten Meldungen:\n    nachgestellte", output)

    def test_crashed_server_comes_back(self):
        self.running()
        first = self.state("server")["programm"]["pid"]
        os.kill(first, signal.SIGKILL)
        wait_for(lambda: self.state("server")["programm"]["pid"] != first and server.health(f"http://127.0.0.1:{PORT}"))
        self.assertEqual(len(self.windows()), 1, "die Anzeige bleibt")

    def test_leftovers_of_a_crash_are_cleaned_up(self):
        """Bei einem Snap greift die Sicherung des Kernels nicht: Dann überlebt der Browser."""
        leftover = subprocess.Popen(["sleep", "300"], start_new_session=True)
        self.addCleanup(leftover.kill)
        write_json(self.paths.runtime / "anzeige.json", {
            "prozess": {"pid": 1, "start": 1}, "programm": process.reference(leftover.pid)})
        self.running()
        self.assertEqual(leftover.wait(5), -signal.SIGTERM)

    def test_watchdog_opens_a_new_window(self):
        leftover = self.paths.data / "browser" / "beschädigt"
        leftover.parent.mkdir(parents=True)
        leftover.touch()
        program = self.start("start", command=IMPATIENT)
        wait_for(lambda: len(self.windows()) == 4)
        first, *_, last = self.windows()
        self.assertIsNone(process.started_at(first["pid"]))
        self.assertIsNone(process.started_at(first["helfer"]))
        time.sleep(1)
        self.assertEqual(len(self.windows()), 4, "höchstens drei Neustarts in der Stunde")
        self.assertFalse(leftover.exists(), "die Seite kam nie hoch, deshalb mit leerem Profil")
        self.assertIsNotNone(process.started_at(last["pid"]))
        program.terminate()
        self.assertIn("der Browser wird neu gestartet", program.communicate(timeout=10)[0])

    def test_a_covered_page_only_matters_in_the_kiosk(self):
        # Das Alter des Zeichens kommt in ganzen Sekunden; die Frist muss deutlich länger sein.
        patient = [*IMPATIENT[:2], IMPATIENT[2].replace("= 0.5", "= 3.5")]
        sign = self.paths.data / "test-lebenszeichen.json"

        def covered(seconds: float) -> int:
            """Die Seite meldet so lange, dass sie verdeckt ist; wie viele Fenster gingen dabei neu auf?"""
            count, end = len(self.windows()), time.monotonic() + seconds
            while time.monotonic() < end and len(self.windows()) == count:
                sign.write_text('{"zustand": "verdeckt"}')
                time.sleep(0.1)
            return len(self.windows()) - count

        program = self.start("start", command=patient)
        wait_for(self.windows)
        self.assertEqual(covered(6), 0, "in der Vorführung liegt da ein anderes Fenster")
        program.terminate()
        program.wait(10)
        for role in ("server", "anzeige"):
            self.start(role, command=patient)
        wait_for(lambda: len(self.windows()) == 2)
        self.assertEqual(covered(15), 1)

    def test_nothing_to_watch_without_a_display(self):
        program = self.start("start", "--ohne-browser", command=IMPATIENT)
        wait_for(lambda: (self.paths.data / "test-meldung.json").exists())
        time.sleep(1)
        program.terminate()
        self.assertNotIn("Wächter", program.communicate(timeout=10)[0])

    def test_window_for_development(self):
        self.running("--fenster").terminate()
        ((*switches, address),) = [window["aufruf"] for window in self.windows()]
        self.assertIn("--window-size=1600,900", switches)
        self.assertIn("/terminal?zoll=#schluessel=", address)

    def test_no_screen(self):
        del os.environ["DISPLAY"]
        code, text = self.call("start")
        self.assertEqual(code, 1)
        self.assertIn("--ohne-browser", text)
        self.assertEqual(self.windows(), [])

    def test_an_old_build_and_mistakes_in_the_settings_are_named_at_the_start(self):
        (self.paths.root / "server/privat").symlink_to(PROJECT / "server/privat")
        self.paths.server_ini.write_text("[fernsehen]\naktief = nein\n")
        page = self.paths.root / "web/src/Seite.svelte"
        page.parent.mkdir(parents=True)
        page.touch()
        program = self.start("start", "--ohne-browser")
        wait_for(lambda: self.state("dienste"))
        program.terminate()
        output, _ = program.communicate(timeout=10)
        self.assertEqual(program.returncode, 0, "ein Hinweis, kein Abbruch")
        self.assertIn("web/src/Seite.svelte wurde nach dem letzten Bau geändert. Neu bauen: werkzeuge/bauen.sh", output)
        self.assertIn('server.ini: Schlüssel "aktief" im Abschnitt [fernsehen] ist unbekannt', output)

    # Auffrischen und gestörter Server ---------------------------------------------------------

    def test_live_data_is_fetched_ahead(self):
        script = self.paths.root / "dist/privat/bin/auffrischen.php"
        script.parent.mkdir(parents=True)
        script.write_text("<?php file_put_contents(getenv('INFOTERMINAL_DATEN') . '/test-aufgefrischt', "
                          "getenv('INFOTERMINAL_KONFIG')); sleep(60);")
        mark = self.paths.data / "test-aufgefrischt"
        # Im Kiosk gibt es dafür einen eigenen Dienst.
        alone = self.start("server")
        wait_for(lambda: self.state("server").get("programm") and is_listening(PORT))
        time.sleep(0.5)
        alone.terminate()
        self.assertEqual(alone.wait(10), 0)
        self.assertFalse(mark.exists())
        program = self.running()
        wait_for(lambda: mark.exists() and mark.read_text())
        self.assertEqual(mark.read_text(), str(self.paths.config))
        # Es läuft noch und darf das Beenden nicht aufhalten.
        program.terminate()
        self.assertEqual(program.wait(5), 0)

    def test_a_server_that_cannot_save_still_shows_the_pages(self):
        self.paths.data.mkdir(parents=True, exist_ok=True)
        (self.paths.data / "test-platte-voll").touch()
        program = self.running()
        code, text = self.call("status")
        self.assertEqual(code, 1)
        self.assertIn("Achtung: Der Server kann nichts speichern: Die Platte ist voll", text)
        program.terminate()
        self.assertIn("kann nichts speichern", program.communicate(timeout=10)[0])

    def test_a_service_that_is_switched_off_leaves_no_old_errors(self):
        with self.paths.device_ini.open("a") as file:
            file.write("[webcam]\naktiv = nein\n")
        for name in ("webcam", "fernseher"):
            write_json(self.paths.runtime / f"{name}.json", {"fehler": "von früher"})
        self.start("start", "--ohne-browser")
        message = self.paths.data / "test-meldung.json"
        wait_for(lambda: message.exists() and message.read_text())
        self.assertEqual(json.loads(message.read_text())["fehler"], [])

    # Port ---------------------------------------------------------------------------------

    def test_port_taken_by_something_else(self):
        with subprocess.Popen([sys.executable, "-m", "http.server", str(PORT), "--bind", "127.0.0.1"],
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, env={}) as other:
            try:
                wait_for(lambda: is_listening(PORT))
                code, text = self.call("start")
                self.assertEqual(code, 1)
                self.assertRegex(text, rf"Port {PORT} ist belegt \(von python.*, Prozess {other.pid}\).* --port")
                self.assertEqual(self.windows(), [])
                program = self.start("start", "--port", str(PORT + 1))
                wait_for(lambda: self.windows())
                self.assertIn(f":{PORT + 1}/terminal", self.windows()[0]["aufruf"][-1])
                program.terminate()
                program.wait(10)
            finally:
                other.terminate()

    def test_running_server_is_shared(self):
        first = self.start("start", "--ohne-browser")
        wait_for(lambda: self.state("dienste"))
        second = self.running()
        second.terminate()
        output, _ = second.communicate(timeout=10)
        self.assertIn("wird mitbenutzt", output)
        self.assertIn("Gerätedienste laufen schon", output)
        self.assertIsNone(first.poll())
        self.assertTrue(is_listening(PORT), "der Server gehört dem anderen und bleibt")
        self.assertEqual(self.call("stopp")[0], 0)
        self.assertEqual(first.wait(10), 0)

    def test_server_of_another_installation(self):
        """Gleiches Programm, aber fremder Schlüssel: Es bliebe alles leer, was ihn verlangt."""
        first = self.start("server")
        wait_for(lambda: self.state("server").get("programm") and is_listening(PORT))
        with mock.patch.dict(os.environ, INFOTERMINAL_KONFIG=str(self.folder / "andere"),
                             INFOTERMINAL_DATEN=str(self.folder / "andere-daten")):
            code, text = self.call("start", "--ohne-browser", "--port", str(PORT))
        self.assertEqual(code, 1)
        self.assertIn("mit anderen Einstellungen", text)
        first.terminate()
        self.assertEqual(first.wait(10), 0)

    # Kiosk --------------------------------------------------------------------------------

    def test_separate_parts_like_in_the_kiosk(self):
        for role in ("server", "dienste", "anzeige"):
            self.start(role, command=IMPATIENT)
            wait_for(lambda: self.state(role))
        wait_for(lambda: len(self.windows()) > 1, 15)
        self.assertEqual([each.poll() for each in self.started], [None] * 3, "nur das Fenster ist neu, nicht die Anzeige")
        self.assertRegex(self.windows()[0]["aufruf"][-1], r"/terminal\?zoll=[\d.]*&kiosk=1#", "startet nachts gleich dunkel")
        self.assertEqual(self.call("stopp")[0], 0)
        self.assertEqual([each.wait(10) for each in self.started], [0, 0, 0])

    def test_the_browser_waits_for_the_tv(self):
        tv = self.folder / "fernseher"
        without = [*IMPATIENT[:2], IMPATIENT[2].replace("; from infoterminal.cli", "; from pathlib import Path; launcher.display"
                                                        f".unplugged = lambda: not Path({str(tv)!r}).exists(); from infoterminal.cli")]
        self.start("server")
        wait_for(lambda: server.health(f"http://127.0.0.1:{PORT}"))
        program = self.start("anzeige", command=without)
        wait_for(lambda: self.state("anzeige"))
        time.sleep(0.5)
        program.terminate()
        self.assertEqual(program.wait(10), 0, "lässt sich auch beim Warten beenden")
        self.start("anzeige", command=without)
        time.sleep(1.5)
        self.assertEqual(self.windows(), [])
        tv.touch()
        wait_for(self.windows)

    def test_the_browser_waits_for_the_network_after_power_on(self):
        waiting = launcher.Launcher(self.paths, launcher.Options())
        for uptime, seconds in ((10, 1), (3600, 0)):
            way_out = iter([False, False])
            with (mock.patch.object(launcher.server, "health", return_value={"ok": True}),
                  mock.patch.object(launcher.network, "online", lambda: next(way_out, True)),
                  mock.patch.object(launcher.time, "clock_gettime", return_value=uptime)):
                begin = time.monotonic()
                waiting._await_server()
            self.assertTrue(seconds <= time.monotonic() - begin < seconds + 0.5, f"{uptime} Sekunden nach dem Einschalten")

    def test_a_crash_at_once_empties_the_profile(self):
        """systemd öffnet die Anzeige danach neu. Mit einem beschädigten Profil ginge es ewig so weiter."""
        self.start("server")
        wait_for(lambda: server.health(f"http://127.0.0.1:{PORT}"))
        leftover = self.paths.data / "browser" / "beschädigt"
        for ending, kept in (("0", True), ("7", False)):
            leftover.parent.mkdir(parents=True, exist_ok=True)
            leftover.touch()
            program = self.start("anzeige", NACHBAU_ENDE=ending, NACHBAU_DAUER="3.5" if kept else "0.2")
            self.assertEqual(program.wait(15), int(not kept))
            self.assertEqual(leftover.exists(), kept)

    def test_signs_of_life_for_systemd(self):
        name = f"infoterminal-test-{os.getpid()}"
        with socket.socket(socket.AF_UNIX, socket.SOCK_DGRAM) as systemd:
            systemd.bind(f"\0{name}")
            systemd.settimeout(10)
            self.start("server", command=IMPATIENT, NOTIFY_SOCKET=f"@{name}")
            self.assertEqual([systemd.recv(100) for _ in range(3)], [b"READY=1", b"WATCHDOG=1", b"WATCHDOG=1"])
            # PHP hängt, ohne abzustürzen.
            group = self.state("server")["programm"]["pid"]
            os.killpg(group, signal.SIGSTOP)
            try:
                systemd.settimeout(1.5)
                with self.assertRaises(TimeoutError):
                    while True:
                        systemd.recv(100)
            finally:
                os.killpg(group, signal.SIGCONT)


class BuildTest(FolderTest):
    def test_only_a_changed_source_makes_the_build_old(self):
        root = self.paths.root
        built, page, text = root / "dist/privat/version.txt", root / "web/src/terminal/Seite.svelte", root / "inhalte/LIESMICH.md"
        for file, age in ((built, 60), (root / "server/server.beispiel.ini", 0)):
            file.parent.mkdir(parents=True, exist_ok=True)
            file.touch()
            os.utime(file, (time.time() - age,) * 2)
        self.assertIsNone(server.changed_since_build(root), "im Paket gibt es keine Quellen")
        os.utime(root / "server/server.beispiel.ini", (0, 0))
        for file in (page, text):
            file.parent.mkdir(parents=True)
            file.touch()
        self.assertEqual(server.changed_since_build(root), page)
        os.utime(page, (0, 0))
        self.assertIsNone(server.changed_since_build(root), "die Anleitung zählt nicht")
        for name, counts in (("logo/haus.svg", True), ("symbol.png", True), ("bilder/vom-bau.webp", False)):
            file = root / "web/public" / name
            file.parent.mkdir(parents=True, exist_ok=True)
            file.touch()
            self.assertEqual(server.changed_since_build(root), file if counts else None)
            os.utime(file, (0, 0))
        built.unlink()
        self.assertIsNotNone(server.changed_since_build(root))


class RunningTest(FolderTest):
    def test_a_full_disk_does_not_keep_the_terminal_from_starting(self):
        full = OSError(errno.ENOSPC, os.strerror(errno.ENOSPC))
        with mock.patch.object(running, "write_json", side_effect=full), \
                self.assertLogs("infoterminal", "WARNING"), Running(self.paths, "anzeige"):
            with self.assertRaises(AlreadyRunning):
                Running(self.paths, "anzeige").__enter__()

    def test_a_damaged_state_file_counts_as_empty(self):
        self.paths.runtime.mkdir(parents=True)
        (self.paths.runtime / "anzeige.json").write_text('{"prozess": {"pid": 12')
        self.assertEqual(running.read_states(self.paths), {})
        with Running(self.paths, "anzeige") as state:
            self.assertEqual(state.leftover, {})
            self.assertTrue(running.read_states(self.paths)["anzeige"]["laeuft"])


class ProcessTest(unittest.TestCase):
    def test_a_reused_process_number_is_not_mixed_up(self):
        ours = process.reference(os.getpid())
        self.assertTrue(process.is_running(ours))
        self.assertFalse(process.is_running({**ours, "start": ours["start"] - 1}))
        for nonsense in (None, {}, {"pid": "1"}, {"pid": 0, "start": 0}):
            self.assertFalse(process.is_running(nonsense))
            self.assertTrue(process.end_reference(nonsense))

    def test_stubborn_program_is_killed_after_the_grace_period(self):
        program = process.start(["sh", "-c", "trap '' TERM; sleep 300 & wait; wait"])
        time.sleep(0.2)
        begin = time.monotonic()
        process.stop(program, grace=0.3)
        self.assertLess(time.monotonic() - begin, 2)

        def is_gone() -> bool:
            try:
                os.killpg(program.pid, 0)
                return False
            except ProcessLookupError:
                return True

        wait_for(is_gone)


if __name__ == "__main__":
    unittest.main()
