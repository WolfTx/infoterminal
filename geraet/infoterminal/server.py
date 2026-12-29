"""Der eigene Server der Vorführung: PHP mit seinem eingebauten Webserver."""

from __future__ import annotations

import os
import re
import shutil
import socket
import subprocess
import time
from dataclasses import dataclass
from pathlib import Path
from urllib.parse import urlsplit

from . import process
from .api import Api, ApiError
from .errors import UserError, reason
from .logs import last_lines, log, open_for, trim
from .paths import COMMAND, Paths
from .settings import DeviceSettings, load_secrets
from .stopping import Stop

WORKERS = 8
REQUIRED_MODULES = ("curl", "json", "mbstring", "openssl")

# Das heißt "ok": false unter /api/gesund.
NO_STORAGE = "kann nichts speichern: Die Platte ist voll, oder die Rechte des Datenordners stimmen nicht"

# Woraus werkzeuge/bauen.sh den Ordner dist/ macht, ohne das, was der Bau selbst anlegt.
SOURCES = ("inhalte/**/*", "web/src/**/*", "web/scripts/*", "web/*.*", "web/public/*.*", "web/public/logo/*",
           "web/public/schriften/*", "server/oeffentlich/**/*", "server/privat/**/*.php", "server/*.ini")


class ServerError(UserError):
    """Der Server startet nicht."""


@dataclass(frozen=True)
class Php:
    path: str
    version: str
    modules: frozenset[str]

    @property
    def missing(self) -> list[str]:
        return [name for name in REQUIRED_MODULES if name not in self.modules]


def find_php() -> Php:
    path = shutil.which("php")
    if not path:
        raise ServerError("PHP fehlt. Installieren mit: sudo apt install php-cli php-curl php-mbstring")
    try:
        answer = subprocess.run(
            [path, "-r", 'echo PHP_VERSION, "\\n", strtolower(implode(" ", get_loaded_extensions()));'],
            capture_output=True, text=True, timeout=20, stdin=subprocess.DEVNULL).stdout.split("\n")
        php = Php(path, answer[0].strip(), frozenset(answer[1].split()))
    except (OSError, subprocess.SubprocessError, IndexError) as error:
        raise ServerError(f"{path} lässt sich nicht ausführen: {reason(error)}") from error
    if tuple(int(part) for part in php.version.split(".")[:2] if part.isdigit()) < (8, 1):
        raise ServerError(f"PHP {php.version} ist zu alt, gebraucht wird mindestens 8.1.")
    if php.missing:
        packages = " ".join(f"php-{name}" for name in php.missing)
        raise ServerError(f"PHP fehlen Module: {', '.join(php.missing)}. Installieren mit: sudo apt install {packages}")
    return php


def hash_password(php: Php, password: str) -> str:
    """Über die Standardeingabe, damit das Kennwort nicht in der Prozessliste steht."""
    result = subprocess.run(
        [php.path, "-r", "echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);"],
        input=password, capture_output=True, text=True, timeout=30)
    if result.returncode != 0 or not result.stdout.startswith("$"):
        raise ServerError("PHP konnte das Kennwort nicht verschlüsseln.")
    return result.stdout


def port_is_free(port: int, in_lan: bool) -> bool:
    with socket.socket() as probe:
        probe.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        try:
            probe.bind(("0.0.0.0" if in_lan else "127.0.0.1", port))
        except OSError:
            return False
    return True


@dataclass(frozen=True)
class Health:
    version: str
    problem: str  # Der Server läuft, kann aber nichts speichern; sonst leer.


def health(base: str, timeout: float = 3.0) -> Health | None:
    """Was ein Info-Terminal unter /api/gesund über sich sagt; None, wenn dort keines antwortet."""
    try:
        answer = Api(base, timeout=timeout).get("/api/gesund")
    except ApiError as error:
        answer = error.answer
    if not isinstance(answer, dict) or "version" not in answer:
        return None
    return Health(str(answer["version"]), "" if answer.get("ok") is True else f"Der Server {NO_STORAGE}.")


def environment(paths: Paths) -> dict[str, str]:
    """Damit auch PHP mit diesen Einstellungen und Daten arbeitet."""
    return {**os.environ, "INFOTERMINAL_KONFIG": str(paths.config), "INFOTERMINAL_DATEN": str(paths.data)}


def script(paths: Paths, name: str) -> Path:
    """Ein Befehl des Servers aus privat/bin/."""
    places = [paths.root / place / "privat" / "bin" / f"{name}.php" for place in ("dist", "server")]
    for place in places:
        if place.is_file():
            return place
    raise ServerError(f"{places[-1]} fehlt. Die Installation ist unvollständig.")


def settings_problems(paths: Paths) -> list[str]:
    """Was in server.ini nicht stimmt, in Worten. Das weiß nur der Server; laufen muss er dafür nicht."""
    try:
        command = str(script(paths, "pruefen"))
        result = subprocess.run([find_php().path, command], env=environment(paths), capture_output=True, text=True, timeout=30)
    except (ServerError, OSError, subprocess.SubprocessError):
        return []  # Was da fehlt, sagen schon andere.
    if result.returncode > 1:
        return [f"server.ini ließ sich nicht prüfen: {result.stderr.strip()[:300]}"]
    problems = result.stdout.splitlines()
    if not paths.secrets_ini.exists():  # Vor dem ersten Start fehlt der Schlüssel zu Recht, start legt ihn an.
        problems = [problem for problem in problems if "geraeteschluessel" not in problem]
    return problems


def changed_since_build(root: Path) -> Path | None:
    """Die jüngste Quelle, wenn sie jünger ist als dist/. Im Paket gibt es keine Quellen, nur den Bau."""
    if not (root / "web/src").is_dir():
        return None
    files = (file for pattern in SOURCES for file in root.glob(pattern) if file.is_file() and file.suffix != ".md")
    newest = max(files, key=lambda file: file.stat().st_mtime)
    built = root / "dist/privat/version.txt"  # entsteht als Letztes
    return newest if not built.exists() or newest.stat().st_mtime > built.stat().st_mtime else None


def answers(base: str) -> bool:
    """Reagiert der Server überhaupt? Auch eine Fehlermeldung zählt: Gegen eine volle Platte etwa
    hülfe ein Neustart nicht."""
    try:
        Api(base, timeout=10).get("/api/gesund")
    except ApiError as error:
        return error.status is not None
    return True


def refuses(base: str, key: str) -> bool:
    """Weist der Server diesen Geräteschlüssel ab? Antwortet er nicht, ist darüber nichts bekannt."""
    try:
        Api(base, key).get("/api/lebenszeichen")
    except ApiError as error:
        return error.status in (401, 403)
    return False


def key_problem(paths: Paths, base: str) -> str:
    """Was am Geräteschlüssel nicht stimmt, bei uns oder im Vergleich mit dem Server; sonst leer."""
    secrets = load_secrets(paths)
    if secrets.problem or not refuses(base, secrets.device_key):
        return secrets.problem
    return ("Gerät und Server haben verschiedene Geräteschlüssel. Webcam-Bild und Meldungen kommen so nicht an, und "
            "eine hängende Anzeige bleibt unbemerkt. In beiden Dateien muss bei geraeteschluessel dasselbe stehen: am "
            f"Gerät in {paths.secrets_ini}, am Server in dessen geheim.ini (auf dem Webspace im Ordner konfig).")


def access_problem(settings: DeviceSettings) -> str:
    """Was am Zugangscode in geraet.ini nicht stimmt; sonst leer. Am Bildschirm fällt es nicht auf, denn er
    startet aus seinem Vorrat: Nur die QR-Codes führen dann auf die Hinweisseite."""
    if settings.own_server:
        return ""
    address = urlsplit(settings.terminal_url())
    try:
        Api(settings.base_url(), timeout=5).get(f"{address.path}?{address.query}")
    except ApiError as error:
        if error.status != 403:
            return ""  # Auch 200 landet hier: Die Seite ist kein JSON.
    else:
        return ""
    wrong = "Den Zugangscode aus geraet.ini nimmt der Server nicht an" if settings.access_code else (
        "Der Server lässt nur mit Zugangscode herein, und in geraet.ini fehlt er")
    return (f"{wrong}. Handys sehen nach dem Scannen nur „Noch nicht öffentlich“. Richtig ist: "
            f'adresse = "{settings.base_url()}/terminal?zugang=<Code>"')


def check_foreign(base: str, port: int, key: str) -> None:
    """Der Port ist belegt. Benutzen dürfen wir, was dort läuft, nur wenn es unser eigenes
    Info-Terminal ist: Mit einem fremden Schlüssel bliebe alles leer, was ihn verlangt."""
    if health(base) is None:
        raise ServerError(f"Port {port} ist belegt{_port_user(port)}. Entweder dieses Programm beenden oder einen "
                          f"anderen Port nehmen, z. B.: {COMMAND} start --port 8095")
    if refuses(base, key):
        raise ServerError(f"Auf Port {port} läuft ein Info-Terminal mit anderen Einstellungen (anderer "
                          "Benutzer oder Ordner). Erst dieses beenden oder mit --port einen anderen Port nehmen.")


def _port_user(port: int) -> str:
    """Name des Programms am Port; bei fremden Benutzern verrät ihn das System nicht."""
    try:
        answer = subprocess.run(["ss", "-Hltnp", f"sport = :{port}"], capture_output=True, text=True, timeout=5).stdout
    except (OSError, subprocess.SubprocessError):
        return ""
    match = re.search(r'users:\(\("([^"]+)",pid=(\d+)', answer)
    return f" (von {match[1]}, Prozess {match[2]})" if match else ""


class LocalServer:
    def __init__(self, paths: Paths, port: int, in_lan: bool):
        self.paths = paths
        self.port = port
        self.in_lan = in_lan
        self.base = f"http://127.0.0.1:{port}"
        self.log = paths.logs / "server.log"
        self.process: subprocess.Popen[bytes] | None = None
        self._refreshing: subprocess.Popen[bytes] | None = None

    def start(self) -> None:
        for needed in (self.paths.public, self.paths.router):
            if not needed.exists():
                raise ServerError(f"{needed} fehlt. Das Programm ist noch nicht gebaut oder die Installation unvollständig.")
        php = find_php()
        env = {**environment(self.paths), "PHP_CLI_SERVER_WORKERS": str(WORKERS)}
        command = [
            php.path,
            "-q",  # kein Eintrag je Anfrage; Fehler landen weiter im Protokoll
            "-d", "display_errors=0", "-d", "log_errors=1", "-d", "expose_php=0",
            # Die Standardgrenze von 2 MB wäre für ein unverkleinertes Webcam-Bild zu wenig.
            "-d", "upload_max_filesize=16M", "-d", "post_max_size=34M",
            "-S", f"{'0.0.0.0' if self.in_lan else '127.0.0.1'}:{self.port}",
            "-t", str(self.paths.public), str(self.paths.router),
        ]
        with open_for(self.log) as file:
            self.process = process.start(command, env=env, log=file, cwd=self.paths.public)

    @property
    def pid(self) -> int:
        assert self.process is not None
        return self.process.pid

    def wait_ready(self, stop: Stop, seconds: float = 20.0) -> None:
        """Wartet, bis der Server antwortet. Kann er nichts speichern, geht es trotzdem weiter: Die
        Seiten laufen auch so, und im Kiosk finge der Dienst sonst endlos von vorn an."""
        assert self.process is not None
        deadline = time.monotonic() + seconds
        while not stop.is_set():
            if self.process.poll() is not None:
                raise ServerError(f"Der Server ist gleich wieder ausgegangen:\n{last_lines(self.log)}")
            if found := health(self.base):
                if found.problem:
                    log.warning("%s", found.problem)
                return
            if time.monotonic() > deadline:
                raise ServerError(f"Der Server ist nach {seconds:.0f} Sekunden nicht bereit. Seine letzten Meldungen:\n"
                                  f"{last_lines(self.log)}")
            stop.wait(0.1)

    def refresh(self) -> None:
        """Holt im Hintergrund schon einmal Wetter, Busse und Veranstaltungen. Sonst wartet die erste
        Seite, bis alle Quellen geantwortet haben."""
        script = self.paths.root / "dist" / "privat" / "bin" / "auffrischen.php"
        with open_for(self.log) as file:
            self._refreshing = process.start([find_php().path, str(script)], env=environment(self.paths), log=file)

    def check(self) -> bool:
        """Läuft er noch? Nebenbei bleibt das Protokoll klein."""
        trim(self.log)
        if self._refreshing and self._refreshing.poll() is not None:
            self._refreshing = None
        return self.process is not None and self.process.poll() is None

    def stop(self) -> None:
        for running in filter(None, (self._refreshing, self.process)):
            process.stop(running)
        self._refreshing = self.process = None
