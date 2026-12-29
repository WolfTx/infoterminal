"""Meldung des Geräts an den Server: Es lebt, und so geht es ihm (Statusseite, Ausfallmeldung)."""

from __future__ import annotations

import os
import shutil
import socket
from collections.abc import Iterator
from datetime import datetime
from pathlib import Path
from typing import Any

from . import VERSION, network, tv, webcam
from .api import Api, ApiError
from .files import read_json
from .paths import Paths
from .services import StateLog, backoff, now
from .settings import DeviceSettings

SYS = Path("/sys/class")

# Darunter warnen "status" und "diagnose". Ist die Platte voll, kann der Server nichts mehr ablegen.
LOW_DISK_MB = 1000


def _first_line(path: Path) -> str:
    try:
        return path.read_text(encoding="ascii", errors="replace").strip()
    except OSError:
        return ""


def temperature(root: Path = SYS) -> float | None:
    """Temperatur des Prozessors in Grad. Die Kerne melden sich unter hwmon; manche kleinen
    Rechner haben nur eine Wärmezone."""
    def readings() -> Iterator[Path]:
        for chip in sorted(root.glob("hwmon/hwmon*")):
            if _first_line(chip / "name") in ("coretemp", "k10temp", "zenpower", "cpu_thermal"):
                yield chip / "temp1_input"
        yield from sorted(root.glob("thermal/thermal_zone*/temp"))

    for path in readings():
        text = _first_line(path)
        if text.lstrip("-").isdigit() and 0 < int(text) < 150_000:
            return round(int(text) / 1000, 1)
    return None


def free_memory_mb() -> int | None:
    try:
        lines = Path("/proc/meminfo").read_text(encoding="ascii").splitlines()
        return next(int(line.split()[1]) // 1024 for line in lines if line.startswith("MemAvailable"))
    except (OSError, StopIteration, ValueError):
        return None


def free_disk_mb(paths: Paths) -> int:
    """Platz dort, wo die Laufzeitdaten liegen. Den Ordner gibt es vor dem ersten Start noch nicht."""
    place = next(folder for folder in (paths.data, *paths.data.parents) if folder.exists())
    return shutil.disk_usage(place).free // 1_000_000


def age_minutes(moment: Any) -> int | None:
    """Alter einer Zeitangabe aus der Ablage; None, wenn es keine gibt."""
    try:
        seconds = (datetime.now().astimezone() - datetime.fromisoformat(moment)).total_seconds()
    except (TypeError, ValueError):
        return None
    return max(0, round(seconds / 60))


def collect(paths: Paths) -> dict[str, Any]:
    pictures = read_json(webcam.state_file(paths))
    screen = read_json(tv.state_file(paths))
    return {
        "geraet": socket.gethostname(),
        "version": VERSION,
        "zeit": now(),
        "laufzeitSekunden": int(float(_first_line(Path("/proc/uptime")).split()[0])),
        "last": [round(value, 2) for value in os.getloadavg()],
        "speicherFreiMb": free_memory_mb(),
        "platteFreiMb": free_disk_mb(paths),
        "temperatur": temperature(),
        "adressen": network.addresses(),
        "fernseher": screen.get("zustand"),
        "webcamAlterMinuten": age_minutes(pictures.get("bild")),
        "fehler": [text for text in (screen.get("fehler"), pictures.get("fehler")) if text],
    }


class Reporter:
    name = "meldung"

    def __init__(self, paths: Paths, settings: DeviceSettings, api: Api):
        self._paths = paths
        self._pause = settings.report_minutes * 60.0
        self._api = api
        self._failures = 0
        self._log = StateLog()

    def run(self) -> float:
        try:
            self._api.post("/api/meldung", collect(self._paths))
        except ApiError as error:
            self._log.problem(f"Meldung an den Server: {error}")
            self._failures += 1
            return backoff(self._failures, 60, self._pause)
        self._failures = 0
        self._log.fine("Meldung an den Server: angekommen.")
        return self._pause
