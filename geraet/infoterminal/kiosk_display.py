"""Was root mit der Anzeige des Kiosks zu tun hat: sie vor jedem Start vorbereiten
(infoterminal-anzeige.service) und nachsehen, was sie gerade zeigt."""

from __future__ import annotations

import fcntl
import os
import struct
import subprocess
from dataclasses import replace
from pathlib import Path

from . import process
from .errors import UserError, reason
from .files import write_text
from .kiosk import DISPLAY_USER
from .launcher import say
from .paths import SYSTEM_CONFIG, SYSTEM_DATA, Paths
from .settings import load_secrets, prepare
from .system import System

_VT_ACTIVATE, _VT_LOCKSWITCH, _VT_UNLOCKSWITCH = 0x5606, 0x560B, 0x560C

# Unter diesen Namen sucht ein Browser seine Mauszeiger.
_POINTERS = """
    default left_ptr arrow top_left_arrow pointer hand hand1 hand2 text xterm vertical-text cell cross crosshair tcross
    wait watch progress left_ptr_watch half-busy help question_arrow context-menu alias copy move fleur grab grabbing
    openhand closedhand all-scroll no-drop not-allowed crossed_circle dnd-ask dnd-copy dnd-link dnd-move dnd-none dnd-no-drop
    zoom-in zoom-out col-resize row-resize n-resize s-resize e-resize w-resize ne-resize nw-resize se-resize sw-resize
    ns-resize ew-resize nesw-resize nwse-resize size_all size_ver size_hor size_bdiag size_fdiag top_side bottom_side
    left_side right_side top_left_corner top_right_corner bottom_left_corner bottom_right_corner sb_h_double_arrow
    sb_v_double_arrow fd_double_arrow bd_double_arrow double_arrow
""".split()


def prepare_display(paths: Paths) -> None:
    if paths.is_kiosk:
        raise UserError("--vorbereiten ist nur für den Dienst infoterminal-anzeige gedacht.")
    _pass_settings(paths)
    _hide_pointer(paths.config / "zeiger")
    _hold_console()


def _pass_settings(paths: Paths) -> None:
    source = replace(paths, config=SYSTEM_CONFIG, data=SYSTEM_DATA)
    prepare(source)
    # Der Browser zeigt auch Fremdes (den Fernsehstream). Von den Geheimnissen bekommt sein Benutzer nur den
    # Schlüssel, mit dem sich die Anzeige beim Server ausweist.
    write_text(paths.secrets_ini, f'geraeteschluessel = "{load_secrets(source).device_key}"\n')
    for file in (source.device_ini, source.server_ini):
        link = paths.config / file.name
        link.unlink(missing_ok=True)
        link.symlink_to(file)


def _hide_pointer(folder: Path) -> None:
    """Zeigerthemen, in denen jeder Zeiger aus einem durchsichtigen Bildpunkt besteht. Viele
    Touchrahmen melden sich zusätzlich als Maus, und dann stünde sonst immer einer im Bild."""
    os.umask(0o022)  # Lesen muss sie der Benutzer der Anzeige.
    size = 24
    image = struct.pack("<9I", 36, 0xFFFD0002, size, 1, 1, 1, 0, 0, 0) + bytes(4)
    file = b"Xcur" + struct.pack("<6I", 16, 0x10000, 1, 0xFFFD0002, size, 28) + image
    # Cage nimmt das Thema "default", der Browser das seiner Oberfläche.
    for theme in ("default", "Adwaita"):
        place = folder / theme / "cursors"
        place.mkdir(parents=True, exist_ok=True)
        for name in _POINTERS:
            (place / name).write_bytes(file)


def _hold_console() -> None:
    """Auf die Konsole der Anzeige schalten und dort bleiben. Cage unterbindet das Umschalten nur,
    solange es läuft; mit einer Tastatur käme man sonst in den Sekunden nach einem Absturz weg."""
    try:
        with open("/dev/tty1", "rb", buffering=0) as console:
            for request, value in ((_VT_UNLOCKSWITCH, 0), (_VT_ACTIVATE, 1), (_VT_LOCKSWITCH, 0)):
                fcntl.ioctl(console, request, value)
    except OSError as error:
        say(f"Das Umschalten auf andere Konsolen lässt sich nicht sperren: {reason(error)}")


def ask_display(*command: str) -> bytes:
    """Führt einen Befehl in der Sitzung der Anzeige aus, also als deren Benutzer, und liefert seine Ausgabe."""
    user = System().user(DISPLAY_USER)
    folder = Path(f"/run/user/{user.pw_uid}" if user else "/nirgends")
    line = next((file.name for file in folder.glob("wayland-*") if not file.suffix), "")
    if not user or not line:
        raise UserError("Die Anzeige läuft gerade nicht.")
    try:
        done = process.run_tool(["setpriv", f"--reuid={user.pw_uid}", f"--regid={user.pw_gid}", "--clear-groups", "env",
                                 f"XDG_RUNTIME_DIR={folder}", f"WAYLAND_DISPLAY={line}", *command], timeout=30)
    except (OSError, subprocess.SubprocessError) as error:
        raise UserError(f"{command[0]} gibt keine Auskunft: {error}") from None
    if done.returncode != 0:
        raise UserError(f"{command[0]} gibt keine Auskunft: {done.stderr.decode(errors='replace').strip()[-300:]}")
    return done.stdout
