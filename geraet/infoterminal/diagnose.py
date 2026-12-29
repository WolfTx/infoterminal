"""Bericht für die Fernhilfe: Was ist da, was fehlt, was ist erreichbar?

Druckt nie Schlüssel, Kennwörter oder WLAN-Namen. Verändert nichts; die Quellen werden nur
angewählt, nicht abgefragt.
"""

from __future__ import annotations

import getpass
import grp
import os
import platform
import re
import shutil
import socket
import ssl
import subprocess
import time
import urllib.error
import urllib.request
from collections.abc import Callable, Iterator
from concurrent.futures import ThreadPoolExecutor
from datetime import date
from pathlib import Path
from urllib.parse import urlsplit

from . import TITLE, USER_AGENT, VERSION, browser, display, hotspot, network, process, server
from .api import Api, ApiError, read_limited
from .errors import UserError, reason
from .images import clean
from .kiosk import Kiosk
from .kiosk_display import ask_display
from .paths import COMMAND, Paths
from .remote import Remote
from .report import LOW_DISK_MB, free_disk_mb
from .settings import DeviceSettings, load_secrets
from .system import System
from .webcam import Camera

GOOD, BAD, INFO = "gut", "Achtung", "Info"
Line = tuple[str, str]

# Rechner, bei denen der Server seine Live-Daten holt.
SOURCES = {
    "Wetter, Veranstaltungen, Bahnen": "tourism.api.opendatahub.com",
    "Bergwetter": "api-weather.services.siag.it",
    "Lawinen": "avalanche.report",
    "Abfahrten": "efa.sta.bz.it",
    "Verkehr": "static-verkehr.provinz.bz.it",
}


def diagnose(paths: Paths, settings: DeviceSettings, warnings: list[str], port: int) -> int:
    base = settings.base_url(port)
    parts: dict[str, Callable[[], Iterator[Line]]] = {
        "System": lambda: _system(paths),
        **({"Kiosk": lambda: _kiosk(paths, settings)} if paths.is_kiosk else {}),
        "Einstellungen": lambda: _settings(paths, settings, warnings, base),
        "Browser": lambda: _browser(paths, settings),
        "Bildschirm": lambda: _screen(paths, settings),
        "Touch": lambda: _touch(paths),
        "PHP und Server": lambda: _server(settings, base),
        "Netz": lambda: _network(paths, settings, port),
        "Quellen": _sources,
        "Fernsehen": lambda: _stream(base),
        "Webcam": lambda: _camera(paths, settings),
        "Fernseher": lambda: _tv(settings),
    }

    def collect(part: Callable[[], Iterator[Line]]) -> list[Line]:
        try:
            return list(part())
        except Exception as error:  # Ein Bericht mit Lücke hilft mehr als gar keiner.
            return [(BAD, f"Prüfung gescheitert: {type(error).__name__}: {error}")]

    print(f"{TITLE} {VERSION}: Diagnose", flush=True)
    troubles = 0
    with ThreadPoolExecutor(len(parts)) as pool:
        for name, lines in zip(parts, pool.map(collect, parts.values())):
            print(f"\n{name}")
            for mark, text in lines:
                troubles += mark == BAD
                print(f"  {mark + ':':<9}{text}")
    print(f"\n{troubles} Punkte brauchen Aufmerksamkeit." if troubles > 1 else
          "\nEin Punkt braucht Aufmerksamkeit." if troubles else "\nAlles in Ordnung.")
    return 1 if troubles else 0


def _output(*command: str) -> str:
    try:
        result = process.run_tool(list(command), timeout=30)
    except (OSError, subprocess.SubprocessError):
        return ""
    return (result.stdout + result.stderr).decode(errors="replace")


def _system(paths: Paths) -> Iterator[Line]:
    system = platform.freedesktop_os_release().get("PRETTY_NAME", "Linux")
    session = os.environ.get("XDG_SESSION_TYPE", "unbekannt")
    desktop = os.environ.get("XDG_CURRENT_DESKTOP", "")
    yield INFO, f"{system}, Kernel {platform.release()}, Sitzung {session} {desktop}".rstrip()
    yield INFO, f"Python {platform.python_version()}"
    free = free_disk_mb(paths)
    yield (GOOD if free >= LOW_DISK_MB else BAD), f"{free} MB frei auf der Platte"
    if not shutil.which("setpriv"):
        yield BAD, "setpriv fehlt (Paket util-linux): Nach einem Absturz können Prozesse übrig bleiben."


def _kiosk(paths: Paths, settings: DeviceSettings) -> Iterator[Line]:
    kiosk, system = Kiosk(paths), System()
    wanted = ["infoterminal-anzeige.service", "infoterminal-dienste.service", "infoterminal-firewall.service"]
    if settings.own_server:
        wanted.append("infoterminal-server.service")
    resting = [name for name, unit in system.units(*wanted).items() if not unit.active]
    yield (BAD, f"Läuft nicht: {', '.join(resting)}") if resting else (GOOD, "Alle Dienste laufen.")
    yield _updates()
    if os.geteuid() != 0:
        yield INFO, f"Mehr zeigt der Bericht mit Verwaltungsrechten: sudo {COMMAND} diagnose"
        return
    todo = [f"{step.name}: {change}" for look in kiosk.plan for step in [look()] for change in step.changes]
    if todo:
        yield BAD, f"Die Einrichtung ist nicht auf dem Stand des Programms: sudo {COMMAND} kiosk-einrichten"
        yield from ((INFO, line) for line in todo)
    else:
        yield GOOD, "Die Einrichtung ist vollständig."
    if not settings.remote_enabled:
        yield INFO, "Die Fernwartung ist aus."
    elif (age := Remote(paths).handshake_age()) is not None and age < 300:
        yield GOOD, "Die Verbindung für die Fernwartung steht."
    else:
        yield BAD, "Die Verbindung für die Fernwartung steht nicht."


def _updates(folder: Path = Path("/var/lib/apt/periodic")) -> Line:
    """Wann zuletzt nach Updates gesucht wurde: update-stamp bei Debian, bei Ubuntu auch update-success-stamp."""
    stamps = [stamp.stat().st_mtime for stamp in folder.glob("update*-stamp")]
    if not stamps:
        return INFO, "Nach Updates wurde noch nicht gesucht; das geschieht nachts um zwei."
    days = (date.today() - date.fromtimestamp(max(stamps))).days
    when = {0: "heute", 1: "gestern"}.get(days, f"vor {days} Tagen")
    return (GOOD, f"Nach Updates gesucht: {when}") if days < 8 else (
        BAD, f"Seit {days} Tagen keine Suche nach Updates. Ist das Gerät nachts um zwei an und im Netz?")


def _settings(paths: Paths, settings: DeviceSettings, warnings: list[str], base: str) -> Iterator[Line]:
    yield INFO, f"{paths.config}, Daten {paths.data}"
    for warning in [*warnings, *(server.settings_problems(paths) if settings.own_server else [])]:
        yield BAD, warning
    if not paths.secrets_ini.exists():
        yield INFO, f"Noch kein Geräteschlüssel; {COMMAND} start legt ihn an."
        return
    if paths.secrets_ini.stat().st_mode & 0o007:
        yield BAD, f"Geheimnisse sind für andere lesbar: chmod 600 {paths.secrets_ini}"
    else:
        yield GOOD, "Geheimnisse sind geschützt."
    problem = server.key_problem(paths, base)
    yield (BAD, problem) if problem else (GOOD, "Geräteschlüssel ist gesetzt.")
    if settings.own_server and not load_secrets(paths).admin_hash:
        yield BAD, f"Die Verwaltung hat kein Kennwort. Setzen: {'sudo ' if paths.is_kiosk else ''}{COMMAND} kennwort"


def _browser(paths: Paths, settings: DeviceSettings) -> Iterator[Line]:
    try:
        chosen = browser.find(settings.browser, paths)
    except UserError as error:
        yield BAD, str(error)
        return
    version = chosen.version()
    kind = "" if chosen.kind == "direkt" else f", als {chosen.kind.capitalize()}"
    yield (GOOD if version else BAD), f"{version or chosen.name + ' antwortet nicht'} ({' '.join(chosen.command)}{kind})"
    others = [other.name for other in browser.find_all(paths) if other.command != chosen.command]
    if others:
        yield INFO, f"Außerdem vorhanden: {', '.join(others)}"
    if shutil.which("vainfo"):
        decodes = re.search(r"VAProfileH264High\s*:\s*VAEntrypointVLD", _output("vainfo", "--display", "drm"))
        yield (GOOD, "Die Grafik dekodiert H.264 in Hardware.") if decodes else (
            BAD, "Kein Hardware-Dekodieren von H.264; das Fernsehen belastet dann den Prozessor. Paket: mesa-va-drivers")
    elif not any(Path("/usr/lib").glob("*/dri/*_drv_video.so")):
        yield BAD, "Kein VA-API-Treiber; das Fernsehen belastet dann den Prozessor. Paket: mesa-va-drivers"


def _screen(paths: Paths, settings: DeviceSettings) -> Iterator[Line]:
    if paths.is_kiosk:
        yield from _mode()
    elif not browser.has_display():
        yield BAD, "Weder DISPLAY noch WAYLAND_DISPLAY gesetzt; hier lässt sich kein Fenster öffnen."
    if paths.is_kiosk and display.unplugged():
        return  # Das steht schon da; nach der Größe zu fragen, führte in die Irre.
    for screen in display.read_edids():
        size = f"{screen.size_mm[0]} × {screen.size_mm[1]} mm, {screen.inches} Zoll" if screen.size_mm else screen.note
        yield (INFO if screen.size_mm else BAD), f"{screen.connector}: {size}"
    for output in display.read_xrandr():
        x, y, width, height = output.area
        yield INFO, f"{output.screen.connector}: {width} × {height} Bildpunkte an Stelle {x}, {y}"
    chosen = display.detect()
    if settings.inches:
        yield INFO, f"Benutzt wird die Vorgabe aus geraet.ini: {settings.inches:g} Zoll"
    elif chosen and chosen.inches:
        yield GOOD, f"Benutzt wird {chosen.connector} mit {chosen.inches} Zoll"
    else:
        yield BAD, "Die Bilddiagonale ist nicht zu ermitteln. In geraet.ini eintragen: [anzeige] zoll = 65"


def _mode() -> Iterator[Line]:
    """Womit der Fernseher gerade läuft."""
    if os.geteuid() != 0:
        return
    try:
        answer = ask_display("wlr-randr").decode(errors="replace")
    except UserError as error:
        yield BAD, str(error)
        return
    modes = re.findall(r"(\d+)x(\d+) px, ([\d.]+) Hz \([^)]*current\)", answer)
    if not modes:
        yield BAD, "Kein Bild: Ist der Fernseher angesteckt und eingeschaltet?"
    for width, height, rate in modes:
        yield INFO, f"Ausgegeben werden {width} × {height} Bildpunkte mit {float(rate):.0f} Hz"


def _touch(paths: Paths) -> Iterator[Line]:
    """Wofür udev die Eingabegeräte hält; danach richtet sich auch die Anzeige."""
    found = False
    for device in _output("udevadm", "info", "--export-db").split("\n\n"):
        name = re.search(r'^E: NAME="(.*)"$', device, re.MULTILINE)
        if name and "\nE: ID_INPUT_TOUCHSCREEN=1" in device:
            found = True
            yield GOOD, name[1]
        elif name and "\nE: ID_INPUT_MOUSE=1" in device and "\nE: ABS=" in device:
            found = True
            yield INFO, f"{name[1]} gibt sich als Maus aus. Das geht, kennt aber nur einen Finger."
    if not found:
        yield (BAD, "Kein Touchrahmen gefunden. Steckt sein USB-Kabel?") if paths.is_kiosk else (INFO, "Kein Touch gefunden.")


def _server(settings: DeviceSettings, base: str) -> Iterator[Line]:
    if settings.own_server:
        try:
            php = server.find_php()
            yield GOOD, f"PHP {php.version} mit allen nötigen Modulen"
        except UserError as error:
            yield BAD, str(error)
    answer = server.health(base)
    if answer:
        yield GOOD, f"Der Server antwortet auf {base} (Version {answer.version})."
        for problem in filter(None, (answer.problem, server.access_problem(settings))):
            yield BAD, problem
    elif settings.own_server:
        yield INFO, f"Der Server läuft gerade nicht oder ist nicht bereit ({base})."
    else:
        yield BAD, f"Der Server {base} antwortet nicht."


def _network(paths: Paths, settings: DeviceSettings, port: int) -> Iterator[Line]:
    found = network.addresses()
    yield (INFO, f"Adressen im Hausnetz: {', '.join(found)}") if found else (BAD, "Keine Adresse im Hausnetz.")
    if not network.online():
        yield BAD, "Kein Weg ins Internet."
    if settings.own_server and not settings.in_lan:
        yield INFO, "Handys sind ausgeschlossen (im_hausnetz = nein)."
    elif settings.own_server and network.firewall_on():
        yield INFO, (f"Die Firewall (ufw) ist an. Was sie durchlässt, sieht nur root. Erreichen Handys die Seite "
                     f"nicht: {hotspot.firewall_help(paths, port)}")


def _reach(host: str) -> str:
    """Leer, wenn eine verschlüsselte Verbindung zustande kommt. Das deckt Namensauflösung,
    Sperren im Netz und die Anmeldeseiten von Hotel-WLANs auf."""
    try:
        with socket.create_connection((host, 443), timeout=8) as raw:
            with ssl.create_default_context().wrap_socket(raw, server_hostname=host):
                return ""
    except OSError as error:
        return reason(error)


def _sources() -> Iterator[Line]:
    with ThreadPoolExecutor(len(SOURCES)) as pool:
        for (name, host), problem in zip(SOURCES.items(), pool.map(_reach, SOURCES.values())):
            yield (BAD, f"{name}: {host} ist nicht erreichbar ({problem})") if problem else (GOOD, f"{name}: {host}")


def _stream(base: str) -> Iterator[Line]:
    """Was gilt, weiß nur der Server; er kann auch auf dem Webspace stehen."""
    try:
        television = Api(base).get("/api/konfiguration")["fernsehen"]
    except (ApiError, KeyError, TypeError):
        yield INFO, "Ob das Fernsehen eingeschaltet ist, weiß nur der Server, und der antwortet nicht."
        return
    if not television["aktiv"]:
        yield INFO, "In server.ini ausgeschaltet."
        return
    url = television["streams"]["de"]
    host = urlsplit(url).hostname
    # Mit Origin fragt auch der Browser. Ohne verrät der Dienst nicht, ob andere Seiten den
    # Stream zeigen dürfen.
    request = urllib.request.Request(url, headers={"User-Agent": USER_AGENT, "Origin": base})

    def ask() -> tuple[bytes, bool]:
        with urllib.request.urlopen(request, timeout=10) as response:
            return read_limited(response, 1_000_000, 10), response.headers.get("Access-Control-Allow-Origin") in ("*", base)

    try:
        playlist, shared = ask()
        if not shared:
            # Selten fehlt die Erlaubnis in einer einzelnen Antwort. Das ist noch keine Störung.
            time.sleep(2)
            playlist, shared = ask()
    except urllib.error.HTTPError as error:
        error.close()
        yield BAD, f"Der Stream von {host} antwortet mit HTTP {error.code}."
        return
    except (OSError, ValueError) as error:
        yield BAD, f"Der Stream von {host} ist nicht erreichbar ({reason(error)})."
        return
    if not playlist.startswith(b"#EXTM3U"):
        yield BAD, "Unter der Adresse des Streams liegt keine Wiedergabeliste."
        return
    yield GOOD, f"Eingeschaltet, der Stream von {host} antwortet."
    if not shared:
        yield BAD, "Der Stream erlaubt keine Wiedergabe auf fremden Seiten; es bleibt der Umweg über den Server."


def _camera(paths: Paths, settings: DeviceSettings) -> Iterator[Line]:
    if not settings.camera_enabled or not settings.camera_url:
        yield INFO, "Keine Kamera eingetragen" + ("; bis dahin erscheinen Beispielbilder." if settings.shows_samples else ".")
        return
    host = urlsplit(settings.camera_url).hostname
    try:
        shot = Camera(settings.camera_url, settings.camera_auth, settings.camera_user,
                      load_secrets(paths).camera_password).fetch()
        picture = clean(shot.data)
    except UserError as error:
        yield BAD, f"{host}: {error}"
        return
    yield GOOD, f"{host} liefert ein Bild mit {picture.width} × {picture.height} Bildpunkten ({len(shot.data) // 1000} KB)."


def _tv(settings: DeviceSettings) -> Iterator[Line]:
    problem = BAD if settings.tv_enabled else INFO
    if not settings.tv_enabled:
        yield INFO, "Die Steuerung über CEC ist in geraet.ini ausgeschaltet."
    if not shutil.which("cec-client"):
        yield problem, "cec-client fehlt. Installieren mit: sudo apt install cec-utils"
        return
    adapter = re.search(r"^com port:\s*(\S+)", _output("cec-client", "-l"), re.MULTILINE)
    if not adapter:
        yield problem, "Kein CEC-Adapter gefunden."
        return
    if os.access(adapter[1], os.R_OK | os.W_OK):
        yield GOOD, f"CEC-Adapter an {adapter[1]}"
    else:
        allow = f"sudo usermod -aG {_group(adapter[1])} {getpass.getuser()}"
        yield problem, f"CEC-Adapter an {adapter[1]}, aber kein Zugriff: {allow}"


def _group(device: str) -> str:
    try:
        return grp.getgrgid(os.stat(device).st_gid).gr_name
    except (OSError, KeyError):
        return "dialout"
