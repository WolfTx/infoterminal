"""Protokolle, die auch nach Monaten nicht die Platte füllen."""

from __future__ import annotations

import logging
import logging.handlers
import os
import shutil
from pathlib import Path
from typing import IO

from .paths import Paths

LIMIT = 1_000_000

log = logging.getLogger("infoterminal")


def set_up(paths: Paths, console: int) -> None:
    """Alles in die Datei, auf den Bildschirm nur ab der genannten Stufe."""
    paths.logs.mkdir(mode=0o700, parents=True, exist_ok=True)
    file = logging.handlers.RotatingFileHandler(
        paths.logs / "geraet.log", maxBytes=LIMIT, backupCount=2, encoding="utf-8")
    file.setFormatter(logging.Formatter("%(asctime)s %(levelname)s %(message)s"))
    screen = logging.StreamHandler()
    screen.setLevel(console)
    screen.setFormatter(logging.Formatter("%(message)s"))
    log.handlers = [file, screen]
    log.setLevel(logging.INFO)
    log.propagate = False
    # Bei voller Platte käme sonst zu jeder Zeile ein Traceback auf den Bildschirm.
    logging.raiseExceptions = False


def open_for(path: Path) -> IO[bytes]:
    """Protokolldatei für ein gestartetes Programm. Anhängen ist Pflicht: Nur dann schreibt
    das Programm nach dem Kürzen (trim) vorne weiter statt an der alten Stelle."""
    path.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    trim(path)
    return os.fdopen(os.open(path, os.O_WRONLY | os.O_CREAT | os.O_APPEND, 0o600), "ab")


def trim(path: Path) -> None:
    """Hebt eine zu groß gewordene Datei als .1 auf und beginnt sie neu. Das Programm behält
    seine Datei offen, deshalb kopieren und leeren statt umbenennen."""
    try:
        if path.stat().st_size > LIMIT:
            shutil.copyfile(path, path.with_name(path.name + ".1"))
            os.truncate(path, 0)
    except OSError:
        pass


def last_lines(path: Path, count: int = 8) -> str:
    try:
        lines = path.read_text(encoding="utf-8", errors="replace").splitlines()
    except OSError:
        return ""
    return "\n".join("    " + line[:300] for line in lines[-count:])
