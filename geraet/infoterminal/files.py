"""Dateien so schreiben und lesen, dass ein Absturz oder ein zweiter Prozess nichts verdirbt."""

from __future__ import annotations

import json
import os
import tempfile
from pathlib import Path
from typing import Any


def write_text(path: Path, text: str, mode: int = 0o600) -> None:
    """Schreibt daneben und tauscht dann. So sieht niemand eine halbe Datei, und der Inhalt
    ist auch während des Schreibens nie für andere lesbar (mkstemp legt mit 0600 an).

    Schreibt root, gehört die Datei danach dem Besitzer des Ordners. Im Kiosk könnten die Dienste
    sonst nicht lesen, was ein Befehl mit sudo hinterlassen hat."""
    path.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
    handle, temporary = tempfile.mkstemp(dir=path.parent, prefix=f".{path.name}.")
    try:
        with os.fdopen(handle, "w", encoding="utf-8") as file:
            file.write(text)
            file.flush()
            os.fsync(file.fileno())
            if os.geteuid() == 0:
                owner = path.parent.stat()
                os.fchown(file.fileno(), owner.st_uid, owner.st_gid)
            os.fchmod(file.fileno(), mode)
        os.replace(temporary, path)
    except BaseException:
        os.unlink(temporary)
        raise


def write_json(path: Path, value: Any, mode: int = 0o600) -> None:
    write_text(path, json.dumps(value, ensure_ascii=False, indent=2) + "\n", mode)


def read_json(path: Path) -> dict[str, Any]:
    """Fehlt die Datei oder ist sie beschädigt, gilt sie als leer: Alles, was hier liegt,
    lässt sich neu ermitteln."""
    try:
        value = json.loads(path.read_text(encoding="utf-8"))
    except (OSError, ValueError):
        return {}
    return value if isinstance(value, dict) else {}


def remove(path: Path) -> None:
    path.unlink(missing_ok=True)
