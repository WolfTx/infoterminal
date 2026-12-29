"""Dienste neben der Anzeige: jeder läuft in einem eigenen Thread und hält die anderen nie auf."""

from __future__ import annotations

import threading
import time
from collections.abc import Sequence
from datetime import datetime
from typing import Protocol

from . import process
from .logs import log


class Job(Protocol):
    name: str

    def run(self) -> float:
        """Arbeitet einmal und sagt, in wie vielen Sekunden es weitergeht."""
        ...


class Services:
    def __init__(self, jobs: Sequence[Job]):
        self._stop = threading.Event()
        # daemon: Ein Abruf, der gerade auf eine Antwort wartet, soll das Beenden nicht aufhalten.
        self._threads = [threading.Thread(target=self._loop, args=(job,), name=job.name, daemon=True) for job in jobs]

    def start(self) -> None:
        for thread in self._threads:
            thread.start()

    def _loop(self, job: Job) -> None:
        while not self._stop.is_set():
            try:
                pause = job.run()
            except Exception:
                if self._stop.is_set():
                    return
                log.exception("Unerwarteter Fehler im Dienst %s", job.name)
                pause = 300.0
            self._stop.wait(pause)

    def stop(self) -> None:
        self._stop.set()
        process.abort_tools()
        deadline = time.monotonic() + 3
        for thread in self._threads:
            if thread.is_alive():
                thread.join(timeout=max(0.0, deadline - time.monotonic()))


class StateLog:
    """Meldet jeden Zustand nur einmal. Eine Kamera, die übers Wochenende aus ist, füllte das
    Protokoll sonst mit derselben Zeile."""

    def __init__(self) -> None:
        self._last: str | None = None

    def problem(self, text: str) -> None:
        if text != self._last:
            log.warning("%s", text)
        self._last = text

    def fine(self, text: str) -> None:
        """Nach einem Problem oder beim ersten Mal."""
        if self._last != "":
            log.info("%s", text)
        self._last = ""


def now() -> str:
    return datetime.now().astimezone().isoformat(timespec="seconds")


def backoff(failures: int, first: float, longest: float) -> float:
    """Wartezeit nach so vielen Fehlschlägen hintereinander: jedes Mal doppelt so lang."""
    return min(first * 2 ** min(failures - 1, 20), longest)
