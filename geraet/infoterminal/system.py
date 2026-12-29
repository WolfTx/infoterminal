"""Zugriffe auf den Rechner als Ganzes: Befehle mit root-Rechten, Benutzer, Dienste von systemd."""

from __future__ import annotations

import fcntl
import grp
import os
import pwd
import subprocess
from collections.abc import Callable, Iterator
from contextlib import contextmanager
from dataclasses import dataclass
from datetime import datetime
from pathlib import Path

from .errors import UserError, reason
from .paths import COMMAND

_LOCK = Path("/run/infoterminal-einrichten.sperre")


class CommandError(UserError):
    """Ein Befehl des Systems ist gescheitert."""


@dataclass(frozen=True)
class Unit:
    """Zustand eines Dienstes."""

    enabled: bool = False  # startet beim Hochfahren
    active: bool = False
    since: float = 0.0  # Sekunden seit 1970

    @property
    def since_text(self) -> str:
        return datetime.fromtimestamp(self.since).astimezone().isoformat(timespec="seconds")


class System:
    """Der Rechner, der eingerichtet wird. In den Tests tritt ein Nachbau an seine Stelle."""

    root = Path("/")

    def at(self, name: str | Path) -> Path:
        return self.root / str(name).lstrip("/")

    def run(self, *command: str, show: bool = False, feed: str = "") -> str:
        """Führt einen Befehl aus und liefert seine Ausgabe; mit show sieht man sie stattdessen."""
        env = {**os.environ, "PATH": "/usr/sbin:/usr/bin:/sbin:/bin", "LC_ALL": "C.UTF-8",
               "DEBIAN_FRONTEND": "noninteractive"}
        try:
            done = subprocess.run(command, env=env, text=True, errors="replace", input=feed,
                                  stdout=None if show else subprocess.PIPE, stderr=None if show else subprocess.STDOUT)
        except OSError as error:
            raise CommandError(f"{command[0]} lässt sich nicht ausführen: {reason(error)}") from error
        if done.returncode != 0:
            detail = "siehe oben" if show else (done.stdout or "").strip()[-600:] or f"Rückgabewert {done.returncode}"
            raise CommandError(f"„{' '.join(command)[:120]}“ ist gescheitert: {detail}")
        return done.stdout or ""

    def answer(self, *command: str) -> str:
        """Für Fragen, bei denen ein Nein keine Panne ist: leer statt Fehler."""
        try:
            return self.run(*command)
        except CommandError:
            return ""

    def units(self, *names: str) -> dict[str, Unit]:
        text = self.answer("systemctl", "show", "--timestamp=unix",
                           "--property=Id,UnitFileState,ActiveState,ActiveEnterTimestamp", *names)
        found = dict.fromkeys(names, Unit())
        for block in text.split("\n\n"):
            values = dict(line.split("=", 1) for line in block.splitlines() if "=" in line)
            if values.get("Id") in found:
                since = values.get("ActiveEnterTimestamp", "").lstrip("@")
                found[values["Id"]] = Unit(values.get("UnitFileState") == "enabled", values.get("ActiveState") == "active",
                                           float(since) if since.isdigit() else 0.0)
        return found

    def user(self, name: str) -> pwd.struct_passwd | None:
        try:
            return pwd.getpwnam(name)
        except KeyError:
            return None

    def in_group(self, name: str, group: str) -> bool:
        try:
            return name in grp.getgrnam(group).gr_mem
        except KeyError:
            return False

    def rights(self, name: str) -> tuple[int, str, str]:
        """Rechte, Besitzer und Gruppe einer Datei."""
        state = self.at(name).stat()

        def named(lookup: Callable[[int], object], number: int) -> str:
            try:
                return str(lookup(number)[0])  # type: ignore[index]
            except KeyError:
                return str(number)

        return state.st_mode & 0o7777, named(pwd.getpwuid, state.st_uid), named(grp.getgrgid, state.st_gid)


def need_root(command: str) -> None:
    if os.geteuid() != 0:
        raise UserError(f"Das ändert das System und braucht Verwaltungsrechte: sudo {COMMAND} {command}")


@contextmanager
def only_once() -> Iterator[None]:
    """Einrichten, Entfernen und Fernwartung ändern dieselben Dateien und dürfen nie gleichzeitig laufen."""
    with _LOCK.open("w", encoding="ascii") as lock:
        try:
            fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise UserError("Das läuft gerade schon in einer anderen Anmeldung.") from None
        yield
