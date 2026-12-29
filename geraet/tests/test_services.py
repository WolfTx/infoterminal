import json
import subprocess
import tempfile
import threading
import time
import unittest
from datetime import datetime, timedelta
from datetime import time as Clock
from pathlib import Path

from support import FolderTest, wait_for

from infoterminal import process, report, tv, watchdog, webcam
from infoterminal.api import ApiError
from infoterminal.files import write_json
from infoterminal.report import Reporter
from infoterminal.services import Services, StateLog, backoff
from infoterminal.watchdog import Watchdog, within


class Job:
    def __init__(self, action, name="probe"):
        self.name = name
        self.run = action


class ServicesTest(unittest.TestCase):
    def test_a_failing_job_does_not_stop_the_others(self):
        runs = []

        def broken():
            raise ValueError("kaputt")

        services = Services([Job(broken, "kaputt"), Job(lambda: runs.append(1) or 0.01)])
        with self.assertLogs("infoterminal", "ERROR") as logged:
            services.start()
            wait_for(lambda: len(runs) > 3)
            services.stop()
        self.assertIn("kaputt", logged.output[0])

    def test_stopping_does_not_wait_for_a_hanging_tool(self):
        started = threading.Event()

        def hang():
            started.set()
            process.run_tool(["sleep", "60"], timeout=60)

        services = Services([Job(hang)])
        services.start()
        started.wait()
        wait_for(lambda: process._tools)
        begin = time.monotonic()
        services.stop()
        self.assertLess(time.monotonic() - begin, 1)
        self.assertEqual(process._tools, {})

    def test_backoff(self):
        self.assertEqual([backoff(count, 30, 600) for count in (1, 2, 3, 9, 5000)], [30, 60, 120, 600, 600])

    def test_a_lasting_problem_is_logged_once(self):
        notes = StateLog()
        with self.assertLogs("infoterminal", "INFO") as logged:
            for text in ("weg", "weg", None, None, "weg"):
                notes.problem(text) if text else notes.fine("da")
        self.assertEqual([line.rpartition(":")[2] for line in logged.output], ["weg", "da", "weg"])


class ToolTest(unittest.TestCase):
    def test_output_and_time_limit(self):
        done = process.run_tool(["sh", "-c", "cat; echo $LC_ALL >&2; exit 3"], feed=b"hinein", timeout=5)
        self.assertEqual((done.returncode, done.stdout, done.stderr), (3, b"hinein", b"C\n"))
        with self.assertRaises(subprocess.TimeoutExpired):
            process.run_tool(["sleep", "60"], timeout=0.2)


class FakeApi:
    """Server, wie ihn Wächter und Meldung sehen."""

    def __init__(self):
        self.age = 10
        self.state = "aktiv"
        self.hours = None
        self.error = None
        self.sick = None
        self.asked = set()
        self.posted = []

    def get(self, path):
        self.asked.add(path)
        if self.error or path == "/api/gesund" and self.sick:
            raise self.error or self.sick
        return {"/api/konfiguration": {"betriebszeiten": self.hours}, "/api/gesund": {"ok": True, "version": "0.1.0"},
                "/api/lebenszeichen": {"alterSekunden": self.age, "zustand": self.state}}[path]

    def post(self, path, value):
        if self.error:
            raise self.error
        self.posted.append((path, value))


class ReportTest(FolderTest):
    def test_report(self):
        api = FakeApi()
        reporter = Reporter(self.paths, self.configure("[meldung]\nalle_minuten = 7\n"), api)
        write_json(webcam.state_file(self.paths), {
            "bild": (datetime.now().astimezone() - timedelta(minutes=12)).isoformat(), "fehler": "Kamera weg"})
        write_json(tv.state_file(self.paths), {"zustand": "an", "fehler": None})
        self.assertEqual(reporter.run(), 420)
        ((path, sent),) = api.posted
        self.assertEqual(path, "/api/meldung")
        self.assertEqual((sent["fernseher"], sent["webcamAlterMinuten"], sent["fehler"]), ("an", 12, ["Kamera weg"]))
        self.assertGreater(sent["laufzeitSekunden"], 0)
        self.assertGreater(sent["platteFreiMb"], 0)
        self.assertEqual(len(sent["last"]), 3)
        json.dumps(sent)

    def test_unreachable_server_is_tried_again_soon(self):
        api = FakeApi()
        api.error = ApiError("weg")
        reporter = Reporter(self.paths, self.configure(), api)
        with self.assertLogs("infoterminal", "WARNING"):
            self.assertEqual([reporter.run() for _ in range(4)], [60, 120, 240, 300])
        api.error = None
        self.assertEqual(reporter.run(), 300)

    def test_temperature(self):
        with tempfile.TemporaryDirectory() as folder:
            root = Path(folder)
            self.assertIsNone(report.temperature(root))
            for place, text in {"thermal/thermal_zone0/temp": "41000", "hwmon/hwmon0/name": "nvme",
                                "hwmon/hwmon0/temp1_input": "30000", "hwmon/hwmon1/name": "coretemp",
                                "hwmon/hwmon1/temp1_input": "52500"}.items():
                (root / place).parent.mkdir(parents=True, exist_ok=True)
                (root / place).write_text(text + "\n")
            self.assertEqual(report.temperature(root), 52.5)
            (root / "hwmon/hwmon1/temp1_input").write_text("Unsinn")
            self.assertEqual(report.temperature(root), 41.0)


class WatchdogTest(unittest.TestCase):
    """Uhr, Server und Anzeige sind nachgestellt. Eine lebende Anzeige meldet sich jede Minute."""

    def setUp(self):
        self.api = FakeApi()
        self.api.age = None
        self.now = 1000.0
        self.wall = datetime(2026, 12, 23, 12, 0)
        self.alive = True
        self.restarts = []
        self.watch(kiosk=False)

    def watch(self, kiosk: bool) -> None:
        self.watchdog = Watchdog(self.api, self.restart, kiosk, clock=lambda: self.now, wall=lambda: self.wall)

    def restart(self):
        """Wie der Starter: Browser zu und wieder auf."""
        self.restarts.append((round(self.now - 1000), self.watchdog.came_up))
        self.watchdog.opened()

    def pass_time(self, seconds: float) -> None:
        end = self.now + seconds
        while self.now < end:
            pause = self.watchdog.run()
            self.now += pause
            self.wall += timedelta(seconds=pause)
            if self.alive:
                self.api.age = int(self.now) % 60
            elif self.api.age is not None:
                self.api.age += pause

    def test_a_living_display_is_left_alone(self):
        self.pass_time(120)
        self.api.asked.clear()
        self.pass_time(3600)
        self.assertEqual(self.restarts, [])
        self.assertEqual(self.api.asked, {"/api/lebenszeichen"}, "nicht mehr Anfragen als nötig")

    def test_a_page_that_never_comes_up_is_noticed_soon(self):
        self.alive = False
        self.api.age = 0  # vom vorigen Browser, gerade noch vor dem Neustart
        with self.assertLogs("infoterminal", "WARNING") as logged:
            self.pass_time(100)
        self.assertEqual(self.restarts, [(80, False)])
        self.assertIn("seit dem Öffnen nicht gemeldet", logged.output[0])

    def test_a_lost_first_sign_does_no_harm(self):
        self.alive = False
        self.pass_time(60)
        self.alive = True
        self.pass_time(600)
        self.assertEqual(self.restarts, [])

    def test_a_silent_display_is_restarted_at_most_three_times_an_hour(self):
        self.pass_time(600)
        self.alive = False
        with self.assertLogs("infoterminal", "WARNING") as logged:
            self.pass_time(90)
            self.assertEqual(self.restarts, [])
            self.pass_time(70)
            self.assertEqual([came_up for _, came_up in self.restarts], [True])
            self.pass_time(2400)
            self.assertEqual([came_up for _, came_up in self.restarts], [True, False, False])
            self.pass_time(1200)
            self.assertEqual(len(self.restarts), 4, "nach einer Stunde wieder")
        self.assertRegex(logged.output[0], "seit 15[01] Sekunden nicht gemeldet")
        self.assertEqual(len([line for line in logged.output if "vorerst folgt keiner" in line]), 1)

    def test_silence_outside_the_hours_is_fine(self):
        self.api.hours = {"von": "06:30", "bis": "23:00"}
        self.wall = datetime(2026, 12, 23, 23, 5)
        self.alive = False
        self.pass_time((7 * 60 + 26) * 60)  # bis 06:31
        self.assertEqual(self.restarts, [])
        with self.assertLogs("infoterminal", "WARNING"):
            self.pass_time(60)
        self.assertEqual(len(self.restarts), 1, "nach Beginn der Betriebszeit und einer Frist")

    def test_without_server_a_restart_would_not_help(self):
        self.pass_time(120)
        self.alive, self.api.error = False, ApiError("weg")
        with self.assertLogs("infoterminal", "WARNING") as logged:
            self.pass_time(1800)
        self.assertEqual(self.restarts, [])
        self.assertEqual(len(logged.output), 1)
        # Der Server ist wieder da und kennt nur das alte Lebenszeichen.
        self.api.error = None
        self.pass_time(60)
        self.alive = True
        self.pass_time(600)
        self.assertEqual(self.restarts, [])

    def test_a_full_disk_is_not_the_fault_of_the_display(self):
        """Der Server kann die Lebenszeichen nicht ablegen: Sie altern, obwohl die Anzeige lebt."""
        self.pass_time(600)
        self.alive, self.api.sick = False, ApiError("HTTP 503", 503, {"ok": False, "version": "0.1.0"})
        with self.assertLogs("infoterminal", "WARNING") as logged:
            self.pass_time(3 * 3600)
            self.api.sick = ApiError("HTTP 500 (Vorlage fehlt)", 500, {"fehler": "Vorlage fehlt"})
            self.pass_time(3600)
        self.assertEqual(self.restarts, [])
        self.assertEqual(len(logged.output), 2)
        self.assertIn("Die Platte ist voll", logged.output[0])
        self.assertIn("ist gestört (HTTP 500 (Vorlage fehlt))", logged.output[1])
        # Es ist wieder Platz, und die Anzeige meldet sich.
        self.api.sick = None
        self.pass_time(60)
        self.alive = True
        self.pass_time(600)
        self.assertEqual(self.restarts, [])
        # Verstummt sie danach wirklich, stehen noch alle Versuche zur Verfügung.
        self.alive = False
        with self.assertLogs("infoterminal", "WARNING"):
            self.pass_time(1200)
        self.assertEqual(len(self.restarts), 3)

    def test_in_the_kiosk_nothing_may_cover_the_page(self):
        """In der Vorführung schon: Dort holt jemand ein anderes Fenster davor."""
        self.api.state = "verdeckt"
        self.pass_time(3600)
        self.assertEqual(self.restarts, [])
        self.watch(kiosk=True)
        self.api.state = "ruhe"
        self.pass_time(600)
        self.api.state = "verdeckt"
        self.pass_time(100)
        self.api.state = "ruhe"
        self.pass_time(600)
        self.assertEqual(self.restarts, [], "nur kurz")
        self.api.state = "verdeckt"
        with self.assertLogs("infoterminal", "WARNING") as logged:
            self.pass_time(240)
        self.assertEqual(len(self.restarts), 1)
        self.assertRegex(logged.output[0], r"Etwas verdeckt die Anzeige seit \d+ Sekunden, der Browser wird neu gestartet")

    def test_an_old_sign_says_nothing_about_what_is_covered_now(self):
        """Bei voller Platte bleibt das letzte Lebenszeichen stehen, auch wenn die Seite längst wieder zu sehen ist."""
        self.watch(kiosk=True)
        self.pass_time(600)
        self.api.state, self.alive = "verdeckt", False
        self.api.sick = ApiError("HTTP 503", 503, {"ok": False, "version": "0.1.0"})
        with self.assertLogs("infoterminal", "WARNING"):
            self.pass_time(3600)
        self.assertEqual(self.restarts, [])

    def test_after_the_computer_slept(self):
        self.pass_time(600)
        self.now += 8 * 3600
        self.api.age, self.alive = 8 * 3600, False
        self.pass_time(120)
        self.alive = True
        self.pass_time(600)
        self.assertEqual(self.restarts, [])

    def test_hours_may_pass_midnight(self):
        early, late = Clock(6, 30), Clock(0, 30)
        self.assertTrue(within(Clock(0, 10), early, late))
        self.assertFalse(within(Clock(0, 30), early, late))
        self.assertFalse(within(Clock(5, 0), early, late))
        self.assertTrue(within(Clock(3, 0), early, early))
        self.assertTrue(within(Clock(3, 0), None, late))

    def test_clock_keeps_running_while_asleep(self):
        self.assertGreaterEqual(watchdog._uptime(), time.monotonic() - 1)


if __name__ == "__main__":
    unittest.main()
