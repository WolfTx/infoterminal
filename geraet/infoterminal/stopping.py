"""Strg+C, SIGTERM und das Schließen des Terminals als Bitte, geordnet aufzuhören."""

from __future__ import annotations

import signal
import time
from types import FrameType
from typing import Any


class Stop:
    """Der Signalhandler setzt nur eine Variable. Ein threading.Event kann sich selbst
    blockieren, wenn das Signal den Hauptthread genau beim Warten darauf trifft."""

    _SIGNALS = (signal.SIGINT, signal.SIGTERM, signal.SIGHUP)

    def __init__(self) -> None:
        self._asked = False
        self._before: dict[signal.Signals, Any] = {}

    def __enter__(self) -> "Stop":
        for number in self._SIGNALS:
            # Unter nohup ist SIGHUP abgeschaltet, das soll so bleiben.
            if signal.getsignal(number) != signal.SIG_IGN:
                self._before[number] = signal.signal(number, self._note)
        return self

    def _note(self, _number: int, _frame: FrameType | None) -> None:
        self._asked = True

    def __exit__(self, *_: object) -> None:
        for number, handler in self._before.items():
            signal.signal(number, handler)

    def is_set(self) -> bool:
        return self._asked

    def wait(self, seconds: float) -> bool:
        deadline = time.monotonic() + seconds
        while not self._asked and (left := deadline - time.monotonic()) > 0:
            time.sleep(min(left, 0.1))
        return self._asked
