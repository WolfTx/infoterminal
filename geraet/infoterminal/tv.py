"""Den Fernseher über HDMI-CEC ein- und ausschalten.

Grafikkarten können kein CEC. Dafür gibt es USB-CEC-Adapter, die cec-client aus dem Paket
cec-utils bedient. Aufgerufen wird es je Befehl einmal (-s): Dann belegt es den Adapter nur kurz,
und es gibt keinen Dauerprozess, der hängen bleiben kann.

Der Adapter darf an einem eigenen Eingang des Fernsehers stecken: Auf welchem das Bild ankommt,
liest libCEC aus der EDID am HDMI-Ausgang des Rechners.
"""

from __future__ import annotations

import fcntl
import re
import shutil
import subprocess
import time
from collections.abc import Callable
from datetime import datetime, time as Clock, timedelta
from pathlib import Path

from . import process
from .errors import UserError, reason
from .files import read_json, write_json
from .logs import log
from .paths import Paths
from .services import StateLog
from .settings import DeviceSettings

ON, OFF, UNKNOWN = "an", "aus", "unbekannt"

# Name in der Eingangsliste des Fernsehers; CEC erlaubt höchstens 14 Zeichen.
NAME = "Info-Terminal"

# So lange brauchen Fernseher zum Aufwachen, bevor sie auf eine Umschaltung hören.
WAKE_SECONDS = 8.0

_POWER = {
    "on": ON,
    "in transition from standby to on": ON,
    "standby": OFF,
    "in transition from on to standby": OFF,
}


class TvError(UserError):
    """Der Fernseher lässt sich nicht steuern."""


class Tv:
    def __init__(self, paths: Paths, sleep: Callable[[float], None] = time.sleep):
        self._lock_file = paths.runtime / "cec.sperre"
        self._sleep = sleep

    def _send(self, command: str) -> str:
        tool = shutil.which("cec-client")
        if not tool:
            raise TvError("cec-client fehlt. Installieren mit: sudo apt install cec-utils")
        self._lock_file.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
        with self._lock_file.open("a") as lock:
            # Der Adapter verträgt nur einen Zugriff: Dienst und Befehl warten aufeinander.
            fcntl.flock(lock, fcntl.LOCK_EX)
            try:
                result = process.run_tool([tool, "-s", "-d", "1", "-o", NAME], feed=f"{command}\n".encode(), timeout=30)
            except subprocess.TimeoutExpired:
                raise TvError("Der CEC-Adapter antwortet nicht.") from None
            except OSError as error:
                raise TvError(f"cec-client lässt sich nicht starten: {reason(error)}") from None
        output = (result.stdout + result.stderr).decode(errors="replace")
        if result.returncode == 0:
            return output
        if "unable to open the device" in output:
            raise TvError("Der CEC-Adapter ist belegt oder nicht freigegeben. Der Benutzer muss in der Gruppe "
                          "dialout sein: sudo usermod -aG dialout $USER, danach neu anmelden.")
        if "autodetect FAILED" in output:
            raise TvError("Kein CEC-Adapter gefunden. Steckt sein USB-Kabel am Rechner?")
        last = output.strip().splitlines()
        raise TvError(f"cec-client scheitert: {last[-1].strip()[:200] if last else result.returncode}")

    def state(self) -> str:
        match = re.search(r"^power status: (.+?)\s*$", self._send("pow 0"), re.MULTILINE)
        return _POWER.get(match[1], UNKNOWN) if match else UNKNOWN

    def switch(self, wish: str) -> str:
        """Schaltet und sagt, was daraus wurde."""
        if wish == ON:
            self._send("on 0")
            self._sleep(WAKE_SECONDS)
            self._send("as")  # auf unseren Eingang
        else:
            self._send("standby 0")
            self._sleep(WAKE_SECONDS)
        return self.state()


# Zeitplan ---------------------------------------------------------------------------------


def state_file(paths: Paths) -> Path:
    """Schreibt nur der Dienst."""
    return paths.runtime / "fernseher.json"


def _manual_file(paths: Paths) -> Path:
    """Schreibt nur der Befehl von Hand. Getrennt, damit keiner dem anderen etwas überschreibt."""
    return paths.runtime / "fernseher-hand.json"


def remember_manual(paths: Paths, wish: str) -> None:
    """Was von Hand geschaltet wurde, gilt bis zur nächsten geplanten Zeit. Sonst weckte die
    Kontrolle einen absichtlich ausgeschalteten Fernseher nach wenigen Minuten wieder auf."""
    write_json(_manual_file(paths), {"wunsch": wish, "seit": datetime.now().isoformat(timespec="seconds")})


def planned(moment: datetime, on: Clock | None, off: Clock | None) -> tuple[str, datetime]:
    """Was gerade gelten soll und seit wann. Ohne vollständigen Zeitplan: immer an."""
    if on is None or off is None or on == off:
        return ON, datetime.min
    changes = [(datetime.combine(moment.date() - timedelta(days=days), at), wish)
               for days in (0, 1) for at, wish in ((on, ON), (off, OFF))]
    since, wish = max(change for change in changes if change[0] <= moment)
    return wish, since


class TvSchedule:
    name = "fernseher"

    def __init__(self, paths: Paths, settings: DeviceSettings, tv: Tv, clock: Callable[[], datetime] = datetime.now):
        self._paths = paths
        self._on, self._off = settings.tv_on, settings.tv_off
        self._pause = settings.tv_check_minutes * 60.0
        self._tv = tv
        self._clock = clock
        self._log = StateLog()
        self._next_check = datetime.min

    def run(self) -> float:
        """Läuft jede Minute, damit die Schaltzeiten stimmen. Den Fernseher fragt es nur bei
        einem Wechsel und sonst im eingestellten Abstand."""
        moment = self._clock()
        wish, since = self._wish(moment)
        state = read_json(state_file(self._paths))
        order = f"{wish} {since.isoformat(timespec='seconds')}"
        if state.get("auftrag") == order:
            # Nach dem Ausschalten ist Ruhe: Wer den Fernseher nachts selbst einschaltet, soll
            # nicht dagegen ankämpfen müssen.
            if moment < self._next_check or (wish == OFF and state.get("erledigt")):
                return 60.0
        self._next_check = moment + timedelta(seconds=self._pause)
        error = None
        try:
            result = self._tv.state()
            if result != wish:
                # War er schon an, bleibt der Eingang unberührt: Manche Fernseher blenden bei
                # jeder Umschaltung groß dessen Namen ein.
                log.info("Fernseher ist %s und soll %s sein.", result, wish)
                result = self._tv.switch(wish)
            # Im Standby antworten manche gar nicht mehr; das zählt als ausgeschaltet.
            if result == ON and wish == OFF:
                error = "Der Fernseher lässt sich nicht ausschalten."
            elif result != ON and wish == ON:
                error = "Der Fernseher geht nicht an." if result == OFF else "Der Fernseher antwortet nicht über CEC."
        except TvError as problem:
            result, error = UNKNOWN, str(problem)
        write_json(state_file(self._paths), {
            "zustand": result, "geprueft": moment.astimezone().isoformat(timespec="seconds"),
            "auftrag": order, "erledigt": error is None, "fehler": error})
        if error:
            self._log.problem(f"Fernseher: {error}")
        else:
            self._log.fine(f"Fernseher: {result}.")
        return 60.0

    def _wish(self, moment: datetime) -> tuple[str, datetime]:
        wish, since = planned(moment, self._on, self._off)
        manual = read_json(_manual_file(self._paths))
        try:
            at = datetime.fromisoformat(manual["seit"])
        except (KeyError, TypeError, ValueError):
            return wish, since
        if since < at <= moment and manual.get("wunsch") in (ON, OFF):
            return manual["wunsch"], at
        return wish, since
