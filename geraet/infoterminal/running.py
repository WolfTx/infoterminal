"""Welche Teile des Info-Terminals laufen gerade?

Wer Anzeige, Dienste oder Server betreibt, hält je eine Dateisperre und beschreibt sich in einer
kleinen Datei daneben. Die Sperre fällt mit dem Prozess, auch nach einem Absturz; die Datei
bleibt dann liegen und verrät "stopp", was noch wegzuräumen ist. Im Kiosk gibt systemd Auskunft.
"""

from __future__ import annotations

import fcntl
import os
from datetime import datetime
from typing import IO, Any

from .errors import reason
from .files import read_json, remove, write_json
from .logs import log
from .paths import Paths
from .process import is_running, reference
from .system import System

ROLES = ("anzeige", "dienste", "server")


class AlreadyRunning(Exception):
    def __init__(self, role: str, state: dict[str, Any]):
        super().__init__(role)
        self.role = role
        self.state = state


class Running:
    def __init__(self, paths: Paths, role: str):
        self.role = role
        self.file = paths.runtime / f"{role}.json"
        self._lock_file = paths.runtime / f"{role}.sperre"
        self._lock: IO[str] | None = None
        self.state: dict[str, Any] = {}
        self.leftover: dict[str, Any] = {}  # was ein hart beendeter Lauf hinterlassen hat

    def __enter__(self) -> "Running":
        self._lock_file.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
        lock = self._lock_file.open("a")
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            lock.close()
            raise AlreadyRunning(self.role, read_json(self.file)) from None
        self._lock = lock
        self.leftover = read_json(self.file)
        self.update(prozess=reference(os.getpid()), seit=datetime.now().astimezone().isoformat(timespec="seconds"))
        return self

    def update(self, **values: Any) -> None:
        self.state.update(values)
        try:
            write_json(self.file, self.state)
        except OSError as error:
            # Etwa bei voller Platte. "stopp" findet uns dann nicht, aber die Gäste sehen etwas.
            log.warning("%s lässt sich nicht schreiben: %s", self.file, reason(error))

    def __exit__(self, *_: object) -> None:
        remove(self.file)
        if self._lock:
            self._lock.close()


def read_states(paths: Paths) -> dict[str, dict[str, Any]]:
    """Zustand aller Befehle, deren Datei noch da ist. "laeuft" sagt, ob der Prozess lebt."""
    states: dict[str, dict[str, Any]] = {}
    if paths.is_kiosk:
        for name, unit in System().units(*(f"infoterminal-{role}.service" for role in ROLES)).items():
            role = name.removeprefix("infoterminal-").removesuffix(".service")
            states[role] = {"laeuft": unit.active, "seit": unit.since_text, "dienst": name}
        return states
    for role in ROLES:
        state = read_json(paths.runtime / f"{role}.json")
        if state:
            states[role] = {**state, "laeuft": is_running(state.get("prozess"))}
    return states
