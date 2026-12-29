"""Programme starten und wieder beenden, ohne dass etwas übrig bleibt.

Drei Sicherungen greifen ineinander:
- Jedes Programm bekommt eine eigene Prozessgruppe. Beendet wird immer die ganze Gruppe, denn
  PHP und der Browser starten selbst weitere Prozesse. Außerdem trifft Strg+C im Terminal so
  nur das Startprogramm, das dann geordnet aufräumt.
- setpriv sorgt dafür, dass der Kernel das Programm beendet, wenn das Startprogramm hart
  abgeschossen wird und nicht mehr aufräumen kann.
- Was läuft, steht mit Prozessnummer und Startzeitpunkt in den Laufzeitdaten. So findet
  "infoterminal stopp" auch Reste, ohne je einen fremden Prozess zu treffen, der dieselbe
  Nummer bekommen hat.
"""

from __future__ import annotations

import os
import shutil
import signal
import subprocess
import time
from pathlib import Path
from typing import IO, Any


def _guarded(command: list[str]) -> list[str]:
    guard = shutil.which("setpriv")
    return [guard, "--pdeathsig", "TERM", "--", *command] if guard else command


def start(command: list[str], *, env: dict[str, str] | None = None, log: IO[bytes] | int = subprocess.DEVNULL,
          cwd: Path | None = None) -> subprocess.Popen[bytes]:
    """Startet ein Programm, das weiterläuft. Nur aus dem Hauptthread: Die Sicherung des Kernels
    hängt an dem Thread, der startet, und griffe sonst schon bei dessen Ende."""
    return subprocess.Popen(
        _guarded(command), env=env, cwd=cwd, stdin=subprocess.DEVNULL, stdout=log, stderr=subprocess.STDOUT,
        start_new_session=True,
    )


def _signal_group(group: int, number: int) -> bool:
    try:
        os.killpg(group, number)
        return True
    except (ProcessLookupError, PermissionError):
        return False


def stop(process: subprocess.Popen[bytes], grace: float = 5.0) -> None:
    """Bittet die Prozessgruppe zu gehen und schießt nach der Frist ab, was noch da ist."""
    _signal_group(process.pid, signal.SIGTERM)
    deadline = time.monotonic() + grace
    while time.monotonic() < deadline:
        # poll() räumt den ersten Prozess ab; erst dann zählt er nicht mehr zur Gruppe.
        if process.poll() is not None and not _signal_group(process.pid, 0):
            return
        time.sleep(0.05)
    _signal_group(process.pid, signal.SIGKILL)
    process.wait()


# Kurzlebige Hilfsprogramme ----------------------------------------------------------------

_tools: dict[subprocess.Popen[bytes], bool] = {}  # Wert: abgebrochen?


class Aborted(Exception):
    """abort_tools() hat das Programm beendet, sein Ergebnis zählt nicht."""


def run_tool(command: list[str], *, feed: bytes = b"", timeout: float) -> subprocess.CompletedProcess[bytes]:
    """Wie subprocess.run mit englischer Ausgabe, nur dass abort_tools() das Programm beim
    Beenden abbrechen kann. Ein cec-client etwa hängt sonst noch eine Weile allein herum."""
    tool = subprocess.Popen(
        _guarded(command), stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE,
        env={**os.environ, "LC_ALL": "C"}, start_new_session=True)
    _tools[tool] = False
    try:
        output, errors = tool.communicate(feed, timeout=timeout)
        if _tools[tool]:
            raise Aborted(command[0])
        return subprocess.CompletedProcess(command, tool.returncode, output, errors)
    except BaseException:
        _signal_group(tool.pid, signal.SIGKILL)
        tool.communicate()
        raise
    finally:
        del _tools[tool]


def abort_tools() -> None:
    for tool in tuple(_tools):
        _tools[tool] = True
        _signal_group(tool.pid, signal.SIGKILL)


# Prozesse wiedererkennen ------------------------------------------------------------------


def started_at(pid: int) -> int | None:
    """Startzeitpunkt in Takten seit dem Hochfahren (Feld 22 in /proc/<pid>/stat), None für
    einen Prozess, den es nicht gibt oder der schon beendet ist."""
    try:
        text = Path(f"/proc/{pid}/stat").read_text(encoding="ascii", errors="replace")
    except OSError:
        return None
    # Der Programmname in Klammern darf selbst Leerzeichen und Klammern enthalten.
    fields = text[text.rindex(")") + 2 :].split()
    return None if fields[0] in ("Z", "X") else int(fields[19])


def reference(pid: int) -> dict[str, int]:
    return {"pid": pid, "start": started_at(pid) or 0}


def is_running(ref: Any) -> bool:
    """Lebt genau dieser Prozess noch? ref stammt aus reference() und kam evtl. aus einer Datei."""
    if not isinstance(ref, dict) or not isinstance(ref.get("pid"), int) or not ref.get("start"):
        return False
    return started_at(ref["pid"]) == ref["start"]


def end_reference(ref: Any, grace: float = 5.0, group: bool = False) -> bool:
    """Beendet einen Prozess, der nicht unser Kind ist. Wahr, wenn er danach weg ist."""
    if not is_running(ref):
        return True
    pid = ref["pid"]
    send = os.killpg if group else os.kill
    for number, patience in ((signal.SIGTERM, grace), (signal.SIGKILL, 2.0)):
        try:
            send(pid, number)
        except ProcessLookupError:
            return True
        except PermissionError:
            return False
        deadline = time.monotonic() + patience
        while time.monotonic() < deadline:
            if not is_running(ref):
                return True
            time.sleep(0.05)
    return not is_running(ref)
