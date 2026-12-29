"""Server, Dienste und Anzeige zusammen starten, überwachen und wieder beenden."""

from __future__ import annotations

import signal
import sys
import threading
import time
from collections import deque
from contextlib import ExitStack
from dataclasses import dataclass
from datetime import datetime
from typing import Any
from urllib.parse import urlencode

from . import TITLE, VERSION, browser, display, hotspot, network, process, server, supervision, tv, webcam
from .api import Api, ApiError
from .files import remove
from .logs import last_lines, log
from .paths import COMMAND, Paths
from .report import Reporter
from .running import AlreadyRunning, Running
from .server import LocalServer, ServerError
from .services import Job, Services
from .settings import SettingsError, load_device, load_secrets, readable_password, set_secret
from .stopping import Stop
from .watchdog import Watchdog

SIGN_EVERY = 20.0  # Sekunden; systemd wartet zwei Minuten (WatchdogSec)
NO_PHONES = "ausgeschaltet (im_hausnetz = nein in geraet.ini)"


@dataclass(frozen=True)
class Options:
    windowed: bool = False
    inches: float | None = None
    port: int | None = None


def say(text: str) -> None:
    try:
        print(text, flush=True)
    except OSError:
        pass  # Das Terminal ist schon zu; aufgeräumt wird trotzdem.


def booting() -> bool:
    return time.clock_gettime(time.CLOCK_BOOTTIME) < 60


class Launcher:
    """Startet die gewünschten Teile und hält sie am Laufen. Alles, was gestartet wurde, steht im
    Stapel cleanup und wird in umgekehrter Reihenfolge beendet, egal wie es zu Ende geht."""

    def __init__(self, paths: Paths, options: Options):
        self._paths = paths
        self._options = options
        self._settings, warnings = load_device(paths)
        for warning in filter(None, [*warnings, load_secrets(paths).problem]):
            log.warning("%s", warning)
        self._port = options.port or self._settings.port
        self._stop = Stop()
        self._server: LocalServer | None = None
        self._server_state: Running | None = None
        self._crashes: deque[float] = deque(maxlen=3)
        self._window: browser.BrowserWindow | None = None
        self._window_crashes: deque[float] = deque(maxlen=2)
        self._window_state: Running | None = None
        self._watchdog: Watchdog | None = None
        self._restart_wanted = threading.Event()
        self._next_sign = 0.0
        self._kiosk = False

    @property
    def _base(self) -> str:
        return self._settings.base_url(self._port)

    def run(self, *, with_server: bool = False, with_services: bool = False, with_display: bool = False) -> int:
        # Nur im Kiosk läuft die Anzeige für sich, und systemd hält sie am Leben.
        self._kiosk = with_display and not with_server
        with ExitStack() as cleanup:
            cleanup.enter_context(self._stop)
            log.info("%s %s startet (Server %s, Dienste %s, Anzeige %s)", TITLE, VERSION,
                     with_server, with_services, with_display)
            chosen = self._prepare_display(cleanup) if with_display else None
            if with_server and self._settings.own_server:
                self._start_server(cleanup, alone=not (with_display or with_services))
            if with_services and not self._stop.is_set():
                self._start_services(cleanup)
            if chosen and not self._stop.is_set():
                self._open_window(cleanup, chosen)
            supervision.tell("READY=1")
            if sys.stdout.isatty():
                say(f"Beenden: {'Fenster schließen (Alt+F4) oder hier ' if chosen else ''}Strg+C.")
            code = self._watch()
        log.info("%s beendet", TITLE)
        if with_server and hotspot.left_on(self._paths):
            say(f"Das Vorführ-WLAN ist noch an. Ausschalten: {COMMAND} hotspot aus")
        return code

    # Server ---------------------------------------------------------------------------------

    def _start_server(self, cleanup: ExitStack, alone: bool) -> None:
        """alone: nur der Server, als Dienst im Kiosk. Dort setzt das Kennwort die Einrichtung, und für das
        Auffrischen gibt es infoterminal-auffrischen.service."""
        try:
            state = cleanup.enter_context(Running(self._paths, "server"))
        except AlreadyRunning as running:
            self._port = running.state.get("port", self._port)
            say(f"  Der Server läuft schon auf Port {self._port} und wird mitbenutzt.")
            return
        # Rest eines Laufs, der hart abgeschossen wurde.
        process.end_reference(state.leftover.get("programm"), group=True)
        if hotspot.match_server(self._paths, self._port):
            say("  Das Vorführ-WLAN vom letzten Mal gibt es nicht mehr; die QR-Codes führen wieder ins Hausnetz.")

        if not server.port_is_free(self._port, self._settings.in_lan):
            server.check_foreign(self._base, self._port, load_secrets(self._paths).device_key)
            say(f"  Auf Port {self._port} läuft schon der Server dieses Info-Terminals und wird mitbenutzt.")
            return

        if newer := server.changed_since_build(self._paths.root):
            log.warning("Die Seiten sind nicht auf dem neuesten Stand: %s wurde nach dem letzten Bau geändert. "
                        "Neu bauen: werkzeuge/bauen.sh", newer.relative_to(self._paths.root))
        for problem in server.settings_problems(self._paths):
            log.warning("%s", problem)
        local = LocalServer(self._paths, self._port, self._settings.in_lan)
        if not alone and not load_secrets(self._paths).admin_hash:
            password = readable_password()
            set_secret(self._paths, "verwaltung_kennwort", server.hash_password(server.find_php(), password))
            say(f"  Kennwort für die Verwaltung: {password}\n"
                f"  Es wird nur dieses eine Mal angezeigt. Ein neues setzt: {COMMAND} kennwort")
        self._server, self._server_state = local, state
        cleanup.callback(local.stop)
        self._run_server()
        if self._stop.is_set():
            return
        if not alone:
            local.refresh()
        say(f"  Server: {self._base}  (Verwaltung: {self._base}/verwaltung)")
        if not self._settings.in_lan:
            say(f"  Handys: {NO_PHONES}")
            return
        say(f"  Handys: {phone_address(self._base) or 'noch keine Adresse im Hausnetz'}")
        if network.firewall_on():
            say("  Erreichen Handys die Seite nicht, sperrt die Firewall: "
                f"{hotspot.firewall_help(self._paths, self._port)}")

    def _run_server(self) -> None:
        assert self._server and self._server_state
        self._server.start()
        self._server_state.update(port=self._port, programm=process.reference(self._server.pid))
        self._server.wait_ready(self._stop)

    def _revive_server(self) -> None:
        """Ein abgestürzter Server startet neu, aber nicht endlos."""
        assert self._server
        while not self._stop.is_set():
            if len(self._crashes) == 3 and time.monotonic() - self._crashes[0] < 600:
                raise ServerError(f"Der Server stürzt immer wieder ab:\n{last_lines(self._server.log)}")
            self._crashes.append(time.monotonic())
            log.warning("Der Server ist abgestürzt und wird neu gestartet.")
            self._server.stop()
            try:
                self._run_server()
                return
            except ServerError as error:
                log.warning("%s", error)
                self._stop.wait(2)

    # Dienste --------------------------------------------------------------------------------

    def _start_services(self, cleanup: ExitStack) -> None:
        try:
            cleanup.enter_context(Running(self._paths, "dienste"))
        except AlreadyRunning:
            say("  Die Gerätedienste laufen schon.")
            return
        self._run_jobs(cleanup, *self._jobs())

    def _run_jobs(self, cleanup: ExitStack, *jobs: Job) -> None:
        services = Services(jobs)
        cleanup.callback(services.stop)
        services.start()

    def _jobs(self) -> list[Job]:
        paths, settings, secrets = self._paths, self._settings, load_secrets(self._paths)
        api = Api(self._base, secrets.device_key)
        jobs: list[Job] = []
        # Was ein Dienst zuletzt vermerkt hat, geht mit jeder Meldung an den Server. Läuft er nicht mehr,
        # stünde sein letzter Fehler sonst für immer auf der Statusseite.
        if settings.camera_enabled and settings.camera_url or settings.shows_samples:
            jobs.append(webcam.WebcamBridge(paths, settings, secrets.camera_password, api))
        else:
            remove(webcam.state_file(paths))
        if settings.tv_enabled:
            jobs.append(tv.TvSchedule(paths, settings, tv.Tv(paths)))
        else:
            remove(tv.state_file(paths))
        if settings.report_enabled:
            jobs.append(Reporter(paths, settings, api))
        return jobs

    # Anzeige --------------------------------------------------------------------------------

    def _prepare_display(self, cleanup: ExitStack) -> browser.Browser:
        """Alles, was an der Anzeige scheitern kann, fällt auf, bevor irgendetwas läuft."""
        if not browser.has_display():
            raise SettingsError(
                "Kein Bildschirm gefunden (weder DISPLAY noch WAYLAND_DISPLAY gesetzt). Auf dem Gerät selbst "
                f"starten oder nur den Server: {COMMAND} start --ohne-browser")
        chosen = browser.find(self._settings.browser, self._paths)
        try:
            self._window_state = cleanup.enter_context(Running(self._paths, "anzeige"))
        except AlreadyRunning as running:
            raise SettingsError(f"Das Info-Terminal läuft schon seit {clock_time(running.state.get('seit'))}. "
                                f"Beenden: {COMMAND} stopp") from None
        # Der Browser eines abgeschossenen Laufs hielte das Profil fest.
        process.end_reference(self._window_state.leftover.get("programm"), group=True)
        return chosen

    def _open_window(self, cleanup: ExitStack, chosen: browser.Browser) -> None:
        if self._kiosk:
            self._await_screen()
            self._await_server()
        inches, told = self._inches()
        # Leer statt weggelassen: Die Seite merkt sich die letzte Angabe. Nach dem Umstecken vom
        # Notebook auf einen Fernseher, der seine Größe nicht verrät, rechnete sie mit der alten.
        # Im Kiosk startet niemand von Hand: Fährt das Gerät nachts neu hoch, bleibt der Schirm gleich dunkel.
        query = urlencode({"zoll": f"{inches:g}" if inches else "", **({"kiosk": 1} if self._kiosk else {})})
        address = self._settings.terminal_url(self._port)
        address += ("&" if "?" in address else "?") + query
        key = load_secrets(self._paths).device_key
        self._window = browser.BrowserWindow(chosen, self._paths, f"{address}#schluessel={key}",
                                             windowed=self._options.windowed, area=display.area())
        cleanup.callback(self._window.close)
        if not chosen.profile.exists() and booting():
            # Bekommt der Rechner eine Adresse, bricht Chromium alles ab, was gerade lädt, auch vom
            # eigenen Server. Beim Hochfahren trifft das leicht das erste Laden, und die Seite bliebe
            # leer. Ab dem zweiten Mal hat der Browser sie gespeichert.
            network.settle(self._stop)
        if self._stop.is_set():
            return
        self._run_window()
        say(f"  Anzeige: {chosen.name}, {told}")
        # Beim Entwickeln im Fenster zeigt der Browser auch anderes; da störte ein Neustart nur.
        if not self._options.windowed:
            self._watchdog = Watchdog(Api(self._base, key), self._restart_wanted.set, kiosk=self._kiosk)
            self._run_jobs(cleanup, self._watchdog)

    def _run_window(self) -> None:
        assert self._window and self._window_state
        self._window.open()
        self._window_state.update(programm=process.reference(self._window.pid), browser=self._window.browser.name)

    def _await_screen(self) -> None:
        """Viele Fernseher melden sich ab, wenn sie aus sind. Der Browser käme ohne Bildschirm nicht
        hoch und drehte leer, und wie groß das Bild wird, steht auch erst fest, wenn er da ist."""
        if not display.unplugged():
            return
        log.warning("Kein Bildschirm: Der Fernseher ist aus oder nicht angesteckt. Die Anzeige wartet auf ihn.")
        while display.unplugged() and not self._stop.wait(1):
            pass

    def _await_server(self) -> None:
        """Beim Hochfahren ist das Netz meist später da als der Bildschirm. Fragte die Seite schon vorher
        nach Bussen und Wetter, stünde eine Minute lang "Verbindung unterbrochen" da, denn so lange ruht
        der Server nach einem Fehlschlag. Nach einer halben Minute geht es trotzdem los: Was schon einmal
        geladen war, hat der Browser gespeichert."""
        deadline = time.monotonic() + 30
        while not (server.health(self._base) and (network.online() or not booting())):
            if self._stop.wait(0.5) or time.monotonic() > deadline:
                return

    def _inches(self) -> tuple[float | None, str]:
        fixed = self._options.inches or self._settings.inches
        if fixed:
            return fixed, f"{number(fixed)} Zoll (vorgegeben)"
        if self._options.windowed:
            return None, "im Fenster"
        screen = display.detect()
        if screen is None:
            return None, "Bildschirmgröße unbekannt; festlegen mit --zoll"
        if screen.inches is None:
            return None, f"{screen.connector} {screen.note}, das kann nicht stimmen; festlegen mit --zoll"
        return screen.inches, f"{screen.connector} mit {number(screen.inches)} Zoll"

    # Betrieb --------------------------------------------------------------------------------

    def _watch(self) -> int:
        """Hauptschleife, bis das Fenster zu ist oder jemand das Ende verlangt."""
        opened = time.monotonic()
        while not self._stop.wait(0.3):
            if self._server and not self._server.check():
                self._revive_server()
            self._sign_of_life()
            if not self._window:
                continue
            code = self._window.ended()
            if code is None and not self._restart_wanted.is_set():
                continue
            at_once = time.monotonic() - opened <= 3
            if code == 0 and not at_once:
                return 0
            self._restart_wanted.clear()
            self._window.close()
            self._distrust_profile()
            if code is not None and not self._recovers(code, at_once):
                return 1
            self._run_window()
            opened = time.monotonic()
            if self._watchdog:
                self._watchdog.opened()
        return 0

    def _sign_of_life(self) -> None:
        """Nur im Kiosk: PHP kann hängen, ohne abzustürzen. Dann bleibt das Zeichen für systemd aus,
        und es startet den Dienst neu."""
        if not self._server or not supervision.expected() or time.monotonic() < self._next_sign:
            return
        self._next_sign = time.monotonic() + SIGN_EVERY
        if server.answers(self._base):
            supervision.tell("WATCHDOG=1")

    def _distrust_profile(self) -> None:
        """Kam die Seite gar nicht erst hoch, liegt es vielleicht an dem, was der Browser gespeichert
        hat. Ohne Server bleibt es: Dann ist es das Einzige, was sich noch zeigen lässt."""
        if self._window and self._watchdog and not self._watchdog.came_up and server.answers(self._base):
            self._window.forget()

    def _recovers(self, code: int, at_once: bool) -> bool:
        """Nach einem Absturz geht in der Vorführung ein neues Fenster auf, aber nicht endlos."""
        assert self._window
        now = time.monotonic()
        reason = f"Signal {signal.Signals(-code).name}" if code < 0 else f"Rückgabewert {code}"
        often = len(self._window_crashes) == 2 and now - self._window_crashes[0] < 600
        if not (at_once or often or self._kiosk):
            self._window_crashes.append(now)
            log.warning("Der Browser ist abgestürzt (%s) und wird neu geöffnet.", reason)
            return True
        what = "ist gleich wieder ausgegangen" if at_once else "ist abgestürzt"
        log.error("Der Browser %s (%s). Seine letzten Meldungen:\n%s", what, reason, last_lines(self._window.log))
        return False


# Für mehrere Befehle ----------------------------------------------------------------------


def phone_address(base: str) -> str:
    """Adresse, auf die die QR-Codes führen. Der Server weiß es am besten: Er wertet die
    Einstellungen und das Vorführ-WLAN aus."""
    try:
        address = Api(base, timeout=5).get("/api/konfiguration").get("basisAdresse")
    except (ApiError, AttributeError):
        return ""
    # Ohne Netz bleibt dem Server nur die eigene Adresse, und die erreicht kein Handy.
    return address if isinstance(address, str) and "//127." not in address else ""


def number(value: float) -> str:
    return f"{value:g}".replace(".", ",")


def clock_time(moment: Any) -> str:
    """"2026-12-23T12:01:02+01:00" als "23.12.2026, 12:01 Uhr"."""
    try:
        return datetime.fromisoformat(moment).strftime("%d.%m.%Y, %H:%M Uhr")
    except (TypeError, ValueError):
        return "unbekannter Zeit"
