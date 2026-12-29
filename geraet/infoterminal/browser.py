"""Den Browser finden und im Vollbild öffnen.

Die Schalter sind für Chromium 156 am Quelltext und im Versuch geprüft, und 159 kennt sie noch alle.
Viele Anleitungen nennen welche, die es nicht mehr gibt und die Chromium stillschweigend übergeht:
--disable-features=Translate, --disable-translate, --disable-translate-trigger,
--overscroll-history-navigation, --disable-session-crashed-bubble, --ozone-platform-hint. Dass er nicht
anbietet, die Seite zu übersetzen, steht deshalb in der Seite selbst (web/terminal.html).
Hardware-Dekodierung von Video braucht keinen Schalter; sie ist an, sobald der VA-API-Treiber der Grafik
da ist (mesa-va-drivers).
"""

from __future__ import annotations

import os
import re
import shutil
import subprocess
from dataclasses import dataclass
from pathlib import Path

from . import process
from .display import Area
from .logs import open_for, trim
from .paths import APP, Paths
from .settings import SettingsError

# In dieser Reihenfolge wird gesucht: Name, Programme, Kennung bei Flatpak.
_KNOWN = (
    ("Chromium", ("chromium", "chromium-browser"), "org.chromium.Chromium"),
    ("Google Chrome", ("google-chrome", "google-chrome-stable"), "com.google.Chrome"),
    ("Brave", ("brave-browser", "brave"), "com.brave.Browser"),
    ("Microsoft Edge", ("microsoft-edge", "microsoft-edge-stable"), "com.microsoft.Edge"),
)

WINDOW_SIZE = (1600, 900)

_SWITCHES = (
    "--no-first-run",
    "--no-default-browser-check",
    "--hide-crash-restore-bubble",
    "--noerrdialogs",
    "--deny-permission-prompts",
    # Sonst fragt der Schlüsselbund des Desktops beim Start nach seinem Kennwort.
    "--password-store=basic",
    "--touch-events=enabled",
    "--disable-pinch",
    "--autoplay-policy=no-user-gesture-required",
    # Zurückblättern durch Wischen, mit dem Finger und am Touchpad.
    "--disable-features=OverscrollHistoryNavigation,TouchpadOverscrollHistoryNavigation",
    # Der Browser soll nur mit dem eigenen Server sprechen, nicht nebenbei mit seinem Hersteller.
    "--disable-background-networking",
    "--disable-component-update",
    "--disable-domain-reliability",
    "--disable-sync",
    "--no-pings",
)


@dataclass(frozen=True)
class Browser:
    name: str
    command: tuple[str, ...]
    profile: Path
    kind: str = "direkt"  # direkt, snap oder flatpak

    def version(self) -> str:
        """Selbstauskunft, z. B. "Chromium 156.0.8078.159". Leer, wenn er nicht antwortet."""
        try:
            result = subprocess.run([*self.command, "--version"], capture_output=True, text=True, timeout=20,
                                    stdin=subprocess.DEVNULL)
        except (OSError, subprocess.SubprocessError):
            return ""
        match = re.search(r"^\D*\d+(?:\.\d+){1,3}", result.stdout, re.MULTILINE)
        return match[0].strip() if match else ""


def _snap_of(path: str) -> str | None:
    """Name des Snaps hinter einem Programm. Unter Ubuntu ist auch /usr/bin/chromium-browser
    nur ein kleines Skript, das den Snap startet oder zu dessen Installation auffordert."""
    # Was in /snap/bin liegt, führt zu snap und seit snapd 2.78 weiter zu snapd.
    if os.path.dirname(path) == "/snap/bin" or os.path.basename(os.path.realpath(path)) in ("snap", "snapd"):
        return os.path.basename(path)
    try:
        with open(path, "rb") as file:
            head = file.read(20_000)
    except OSError:
        return None
    match = re.search(rb"/snap/bin/([\w.-]+)", head) if head.startswith(b"#!") else None
    return match[1].decode() if match else None


def _native(name: str, command: str, paths: Paths) -> Browser | None:
    path = shutil.which(command) or shutil.which(command, path="/snap/bin")
    if not path:
        return None
    snap = _snap_of(path)
    if snap is None:
        return Browser(name, (path,), paths.data / "browser")
    if not os.access(f"/snap/bin/{snap}", os.X_OK):
        return None
    # Ein Snap darf versteckte Ordner im Home nicht lesen, sein eigener ist immer erlaubt.
    return Browser(name, (path,), Path.home() / "snap" / snap / "common" / APP, "snap")


def _flatpak(name: str, app: str) -> Browser | None:
    places = (Path("/var/lib/flatpak"), Path.home() / ".local/share/flatpak")
    if not shutil.which("flatpak") or not any((place / "exports/bin" / app).exists() for place in places):
        return None
    command = ("flatpak", "run", "--die-with-parent", app)
    return Browser(name, command, Path.home() / ".var/app" / app / "data" / APP, "flatpak")


def find_all(paths: Paths) -> list[Browser]:
    found = [_native(name, command, paths) for name, commands, _ in _KNOWN for command in commands]
    found += [_flatpak(name, app) for name, _, app in _KNOWN]
    unique: dict[str, Browser] = {}
    for browser in found:
        if browser:
            # chromium und chromium-browser zeigen oft auf dasselbe Programm. Bei Snap und
            # Flatpak ist das Programm für alle gleich, dort unterscheidet sie der Profilordner.
            direct = browser.kind == "direkt"
            unique.setdefault(os.path.realpath(browser.command[0]) if direct else str(browser.profile), browser)
    return list(unique.values())


def find(wanted: str, paths: Paths) -> Browser:
    """wanted ist "auto" oder Name bzw. Pfad eines Programms aus geraet.ini."""
    if wanted.strip().lower() not in ("", "auto"):
        browser = _native(Path(wanted).name, wanted.strip(), paths)
        if browser:
            return browser
        raise SettingsError(f"Der Browser {wanted!r} aus geraet.ini ist nicht da oder nicht ausführbar.")
    browsers = find_all(paths)
    if browsers:
        return browsers[0]
    raise SettingsError(
        "Kein passender Browser gefunden. Gebraucht wird Chromium, Chrome, Brave oder Edge, "
        "z. B. mit: sudo apt install chromium")


def has_display() -> bool:
    return bool(os.environ.get("WAYLAND_DISPLAY") or os.environ.get("DISPLAY"))


def arguments(url: str, profile: Path, *, windowed: bool, area: Area | None = None) -> list[str]:
    options = [f"--user-data-dir={profile}", *_SWITCHES]
    # Von selbst nimmt Chromium Wayland nur, wenn XDG_SESSION_TYPE es sagt. Unter Cage, von
    # systemd gestartet, fehlt die Angabe.
    if os.environ.get("WAYLAND_DISPLAY") and os.environ.get("XDG_SESSION_TYPE") != "x11":
        options.append("--ozone-platform=wayland")
    x, y, width, height = area or (0, 0, 0, 0)
    if windowed:
        width, height = WINDOW_SIZE
        options.append("--new-window")
    else:
        # Das Vollbild richtet der Fensterverwalter ein, und zwar auf dem Bildschirm, auf dem
        # das Fenster aufgeht. Ohne Fensterverwalter füllt es den Schirm nur durch seine Größe.
        options.append("--kiosk")
    if area:
        options.append(f"--window-position={x},{y}")
    if width:
        options.append(f"--window-size={width},{height}")
    return [*options, url]


def clear_profile_lock(profile: Path) -> None:
    """Nach einem Absturz oder einer Umbenennung des Rechners hält Chromium sein Profil für
    benutzt und startet nicht. Vor dem Start ist sicher, dass es keiner von uns benutzt."""
    for name in ("SingletonLock", "SingletonSocket", "SingletonCookie"):
        (profile / name).unlink(missing_ok=True)


class BrowserWindow:
    def __init__(self, browser: Browser, paths: Paths, url: str, *, windowed: bool = False, area: Area | None = None):
        self.browser = browser
        self.log = paths.logs / "browser.log"
        self._command = [*browser.command, *arguments(url, browser.profile, windowed=windowed, area=area)]
        self.process: subprocess.Popen[bytes] | None = None

    def open(self) -> None:
        self.browser.profile.mkdir(mode=0o700, parents=True, exist_ok=True)
        clear_profile_lock(self.browser.profile)
        # Absturzberichte legte Chromium sonst trotz eigenem Profil in das des Benutzers.
        env = {**os.environ, "BREAKPAD_DUMP_LOCATION": str(self.browser.profile / "Crash Reports")}
        with open_for(self.log) as log:
            self.process = process.start(self._command, env=env, log=log)

    @property
    def pid(self) -> int:
        assert self.process is not None
        return self.process.pid

    def ended(self) -> int | None:
        """Rückgabewert, sobald der Browser beendet ist."""
        trim(self.log)
        return self.process.poll() if self.process else None

    def close(self) -> None:
        if self.process:
            process.stop(self.process, grace=8.0)
            self.process = None

    def forget(self) -> None:
        """Mit leerem Profil weiter: Nach einem Stromausfall kann es beschädigt sein, und dann käme
        der Browser nie wieder hoch. Verloren geht nur, was er beim nächsten Laden wieder holt."""
        shutil.rmtree(self.browser.profile, ignore_errors=True)
