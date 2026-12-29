"""Gemeinsames für die Tests: eigener Ordner je Test, Nachbauten im Suchpfad, freie Ports.

Kein Test fasst Einstellungen, WLAN, Fernseher oder Bildschirm des echten Rechners an.
"""

from __future__ import annotations

import json
import os
import shutil
import socket
import sys
import tempfile
import threading
import time
import unittest
from collections.abc import Callable, Iterator
from contextlib import contextmanager
from http.server import ThreadingHTTPServer
from pathlib import Path
from typing import Any
from unittest import mock

GERAET = Path(__file__).resolve().parents[1]
PROJECT = GERAET.parent
FAKES = GERAET / "tests" / "nachbau"
PICTURE = (FAKES / "bild.jpg").read_bytes()
PORT = 8111  # Die Tests laufen nacheinander und belegen 8111 und 8112.

sys.path[:0] = [str(GERAET), str(GERAET / "werkzeuge")]
sys.dont_write_bytecode = True

from infoterminal.paths import Paths, find_paths  # noqa: E402
from infoterminal.settings import load_device, prepare  # noqa: E402


class FolderTest(unittest.TestCase):
    """Ein Test mit eigenem Programmordner, eigenen Einstellungen und Daten."""

    def setUp(self) -> None:
        self.folder = Path(tempfile.mkdtemp(prefix="infoterminal-test-"))
        self.addCleanup(shutil.rmtree, self.folder, ignore_errors=True)
        root = self.folder / "programm"
        for source, target in {
            FAKES / "router.php": "server/entwicklung/router.php",
            FAKES / "terminal.html": "server/entwicklung/terminal.html",
            PROJECT / "server/server.beispiel.ini": "server/server.beispiel.ini",
            GERAET / "geraet.beispiel.ini": "geraet/geraet.beispiel.ini",
            GERAET / "geheim.beispiel.ini": "geraet/geheim.beispiel.ini",
        }.items():
            (root / target).parent.mkdir(parents=True, exist_ok=True)
            shutil.copy(source, root / target)
        (root / "geraet/beispielbilder").symlink_to(GERAET / "beispielbilder")
        (root / "dist/oeffentlich").mkdir(parents=True)
        self.environment = {
            "HOME": str(self.folder / "home"),
            "INFOTERMINAL_WURZEL": str(root),
            "INFOTERMINAL_KONFIG": str(self.folder / "konfig"),
            "INFOTERMINAL_DATEN": str(self.folder / "daten"),
            "NACHBAU": str(self.folder),
            "PATH": f"{FAKES}:{os.environ['PATH']}",
            # Einen Bildschirm mit dieser Nummer gibt es nur, wenn ein Test ihn selbst startet.
            "DISPLAY": ":72",
            "PYTHONDONTWRITEBYTECODE": "1",
        }
        patched = mock.patch.dict(os.environ, self.environment)
        patched.start()
        self.addCleanup(patched.stop)
        for name in ("WAYLAND_DISPLAY", "DBUS_SESSION_BUS_ADDRESS"):
            os.environ.pop(name, None)
        self.paths: Paths = find_paths()

    def configure(self, text: str = "") -> Any:
        """Legt die Einstellungen an und liefert sie; text kommt in geraet.ini dazu."""
        prepare(self.paths)
        with self.paths.device_ini.open("a", encoding="utf-8") as file:
            file.write(text)
        settings, warnings = load_device(self.paths)
        self.assertEqual(warnings, [])
        return settings

    def write(self, name: str, value: Any) -> None:
        (self.folder / name).write_text(json.dumps(value), encoding="utf-8")

    def lines(self, name: str) -> list[str]:
        try:
            return (self.folder / name).read_text(encoding="utf-8").splitlines()
        except FileNotFoundError:
            return []


def wait_for(condition: Callable[[], Any], seconds: float = 10) -> Any:
    """Wartet, bis die Bedingung etwas Wahres liefert, und gibt es zurück."""
    deadline = time.monotonic() + seconds
    while not (result := condition()):
        if time.monotonic() > deadline:
            raise AssertionError(f"nach {seconds} Sekunden noch nicht erfüllt")
        time.sleep(0.03)
    return result


@contextmanager
def serving(service: ThreadingHTTPServer) -> Iterator[None]:
    """Der Dienst antwortet, solange der Block läuft."""
    with service:
        thread = threading.Thread(target=service.serve_forever, kwargs={"poll_interval": 0.02})
        thread.start()
        try:
            yield
        finally:
            service.shutdown()
            thread.join()


def is_listening(port: int) -> bool:
    with socket.socket() as probe:
        probe.settimeout(0.3)
        return probe.connect_ex(("127.0.0.1", port)) == 0
