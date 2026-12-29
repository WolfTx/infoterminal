"""Wächter: startet den Browser neu, wenn die Anzeige verstummt.

Ein Browser kann hängen, ohne abzustürzen: Die Seite steht dann, aber nichts reagiert mehr. Oder
nur die Seite stürzt ab, und Chromium zeigt an ihrer Stelle eine Fehlermeldung. Die
Terminal-Ansicht schickt deshalb regelmäßig ein Lebenszeichen an den Server, und hier wird
nachgesehen, wie alt das letzte ist. Das erste kommt, sobald die Seite läuft. Fehlt schon das,
ist sie gar nicht hochgekommen, und es muss nicht erst lange still sein.

Still ist es auch, wenn der Server die Lebenszeichen nicht ablegen kann, etwa bei voller Platte.
Die Anzeige ist dann gesund, und ein Neustart nähme den Gästen nur das Bild.

Im Kiosk muss die Seite auch zu sehen sein. Chromium öffnet manchmal von sich aus einen zweiten Reiter,
etwa aus seinem Hinweis auf eine volle Platte. Die Seite läuft dahinter weiter, meldet sich aber als
verdeckt. In der Vorführung zählt das nicht: Dort darf jemand ein anderes Fenster davor holen.
"""

from __future__ import annotations

import time
from collections import deque
from collections.abc import Callable
from datetime import datetime, time as Clock
from typing import Any

from .api import Api, ApiError
from .server import NO_STORAGE
from .services import StateLog
from .settings import to_time

SILENCE = 150.0  # die Seite meldet sich jede Minute; ein Zeichen darf verloren gehen
START = 75.0  # nach dem Öffnen des Browsers; geht das erste Zeichen verloren, folgt nach einer Minute das zweite
PAUSE = 60.0
SOON = 10.0
PER_HOUR = 3


def _uptime() -> float:
    """Läuft im Ruhezustand des Rechners weiter, anders als time.monotonic(). Nur so fällt auf,
    dass der Rechner geschlafen hat."""
    return time.clock_gettime(time.CLOCK_BOOTTIME)


def within(moment: Clock, start: Clock | None, end: Clock | None) -> bool:
    """Liegt die Uhrzeit in der Betriebszeit? Sie darf über Mitternacht gehen; fehlt eine der
    beiden Zeiten, gilt sie rund um die Uhr."""
    if start is None or end is None or start == end:
        return True
    return start <= moment < end if start < end else moment >= start or moment < end


class Watchdog:
    name = "waechter"

    def __init__(self, api: Api, restart: Callable[[], None], kiosk: bool = False,
                 clock: Callable[[], float] = _uptime, wall: Callable[[], datetime] = datetime.now):
        self._api = api
        self._restart = restart
        self._kiosk = kiosk
        self._clock = clock
        self._wall = wall
        self._restarts: deque[float] = deque(maxlen=PER_HOUR)
        self._log = StateLog()
        self.opened()

    def opened(self) -> None:
        """Der Browser ist gerade aufgegangen."""
        self._opened = self._last_run = self._seen = self._clock()
        self._quiet_until = self._opened + START
        self.came_up = False

    def run(self) -> float:
        moment = self._clock()
        if moment - self._last_run > 3 * PAUSE:
            # Der Rechner hat geschlafen. Die Anzeige braucht Zeit, sich wieder zu melden.
            self._quiet_until = moment + SILENCE
        self._last_run = moment
        try:
            answer = self._api.get("/api/lebenszeichen")
            silence = self._silence(answer)
            # Ein älteres Zeichen stammt noch vom vorigen Browser. Das Alter kommt in ganzen Sekunden.
            self.came_up = self.came_up or silence is not None and silence + 1 <= moment - self._opened
            alive = self.came_up and silence is not None and silence < SILENCE
            if alive and not (self._kiosk and answer.get("zustand") == "verdeckt"):
                self._seen = moment - silence
            # Gerechnet bis zum letzten Zeichen: Was seither über der Seite liegt, weiß niemand.
            covered = alive and moment - silence - self._seen >= SILENCE
            if alive and not covered:
                self._log.fine("Wächter: Die Anzeige meldet sich.")
                return min(PAUSE, SILENCE - silence + 1)
            # Nur gefragt, wenn es darauf ankommt: Auf dem Webspace zählt jede Anfrage.
            hours = self._api.get("/api/konfiguration").get("betriebszeiten")
        except (ApiError, AttributeError) as error:
            # Ohne Server hilft kein neuer Browser: Die Anzeige läuft aus ihrem Zwischenspeicher
            # weiter und käme nach einem Neustart vielleicht gar nicht mehr hoch.
            self._log.problem(f"Wächter: Lebenszeichen lässt sich nicht abfragen ({error}).")
            # Auch ihr Lebenszeichen kam in dieser Zeit nicht an.
            self._quiet_until = moment + SILENCE
            return PAUSE
        if not self._open(hours):
            self._quiet_until = moment + SILENCE  # Frist zu Beginn der Betriebszeit
        elif moment >= self._quiet_until:
            self._act(moment, silence, covered)
        elif not self.came_up:
            return SOON
        return PAUSE

    def _silence(self, answer: Any) -> float | None:
        """Sekunden seit dem letzten Lebenszeichen, None wenn es noch nie eines gab. Der Server
        rechnet das Alter selbst aus, damit falsch gehende Uhren nicht stören."""
        age = answer.get("alterSekunden") if isinstance(answer, dict) else None
        return float(age) if isinstance(age, (int, float)) else None

    def _server_problem(self) -> str:
        """Was dem Server fehlt; leer, wenn er gesund ist."""
        problem = "gibt eine unverständliche Antwort"
        try:
            answer = self._api.get("/api/gesund")
        except ApiError as error:
            answer, problem = error.answer, f"ist gestört ({error})"
        if isinstance(answer, dict) and "ok" in answer:
            return "" if answer["ok"] is True else NO_STORAGE
        return problem

    def _open(self, hours: Any) -> bool:
        try:
            return within(self._wall().time(), to_time(hours["von"]), to_time(hours["bis"]))
        except (KeyError, TypeError, ValueError, AttributeError):
            return True

    def _act(self, moment: float, silence: float | None, covered: bool) -> None:
        if not covered and (reason := self._server_problem()):
            self._quiet_until = moment + SILENCE
            self._log.problem(f"Wächter: Das Lebenszeichen fehlt, aber der Server {reason}. "
                              "Der Browser wird deshalb nicht neu gestartet.")
            return
        if len(self._restarts) == PER_HOUR and moment - self._restarts[0] < 3600:
            self._log.problem("Wächter: Drei Neustarts des Browsers in einer Stunde haben nicht geholfen, vorerst "
                              "folgt keiner mehr.")
            return
        self._restarts.append(moment)
        self._quiet_until = moment + SILENCE
        since = f"seit {silence:.0f} Sekunden" if self.came_up and silence else "seit dem Öffnen"
        what = (f"Etwas verdeckt die Anzeige seit {moment - self._seen:.0f} Sekunden" if covered else
                f"Die Anzeige hat sich {since} nicht gemeldet")
        self._log.problem(f"Wächter: {what}, der Browser wird neu gestartet.")
        self._restart()
