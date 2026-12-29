"""Der Befehl "infoterminal"."""

from __future__ import annotations

import contextlib
import difflib
import locale
import logging
import os
import pwd
import subprocess
import sys
from collections.abc import Callable
from concurrent.futures import ThreadPoolExecutor
from dataclasses import dataclass
from pathlib import Path
from typing import Any
from urllib.parse import urlencode

from . import TITLE, VERSION, hotspot, kiosk, kiosk_display, logs, network, process, server, tv
from .api import Api, ApiError
from .diagnose import diagnose
from .errors import UserError, reason
from .launcher import NO_PHONES, Launcher, Options, clock_time, phone_address, say
from .paths import COMMAND, Paths, find_paths
from .remote import Remote
from .report import LOW_DISK_MB, age_minutes, free_disk_mb
from .running import read_states
from .settings import DeviceSettings, load_device, load_secrets, prepare, to_inches, to_number
from .system import need_root
from .webcam import WebcamBridge


class UsageError(Exception):
    """Der Befehl ist falsch geschrieben."""


# Dauerbefehle -----------------------------------------------------------------------------


def _options(rest: list[str], *allowed: str) -> dict[str, Any]:
    """--name wert, --name=wert und Schalter ohne Wert."""
    convert: dict[str, Callable[[str], Any]] = {"--zoll": to_inches, "--port": to_number(1024, 65535)}
    found: dict[str, Any] = {}
    remaining = list(rest)
    while remaining:
        name, equals, value = remaining.pop(0).partition("=")
        if name not in allowed:
            raise UsageError(f"{name} gibt es hier nicht.{_similar(name, allowed)}")
        if name in convert:
            if not equals:
                if not remaining:
                    raise UsageError(f"Nach {name} fehlt der Wert.")
                value = remaining.pop(0)
            try:
                found[name] = convert[name](value)
            except ValueError as error:
                raise UsageError(f"{name} {value}: {error}.") from None
        elif equals:
            raise UsageError(f"{name} hat keinen Wert.")
        else:
            found[name] = True
    return found


def _launch(paths: Paths, options: Options, **parts: bool) -> int:
    say(f"{TITLE} {VERSION}")
    if created := prepare(paths):
        say(f"  Neu angelegt in {paths.config}: {', '.join(path.name for path in created)}")
    logs.set_up(paths, logging.WARNING)
    try:
        return Launcher(paths, options).run(**parts)
    except UserError as error:
        logs.log.info("Abbruch: %s", error)
        raise


def _start(paths: Paths, rest: list[str]) -> int:
    given = _options(rest, "--fenster", "--zoll", "--port", "--ohne-browser")
    if paths.is_kiosk:
        raise UserError("Auf diesem Gerät läuft das Info-Terminal von selbst. Neu starten: "
                        f"sudo systemctl restart {kiosk.DISPLAY}")
    display = "--ohne-browser" not in given
    options = Options("--fenster" in given, given.get("--zoll"), given.get("--port"))
    return _launch(paths, options, with_server=True, with_services=True, with_display=display)


def _server(paths: Paths, rest: list[str]) -> int:
    return _launch(paths, Options(port=_options(rest, "--port").get("--port")), with_server=True)


def _services(paths: Paths, rest: list[str]) -> int:
    _options(rest)
    return _launch(paths, Options(), with_services=True)


def _display(paths: Paths, rest: list[str]) -> int:
    given = _options(rest, "--zoll", "--vorbereiten")
    if "--vorbereiten" in given:
        kiosk_display.prepare_display(paths)
        return 0
    return _launch(paths, Options(inches=given.get("--zoll")), with_display=True)


def _stop(paths: Paths, rest: list[str]) -> int:
    _options(rest)
    states = read_states(paths)
    names = {"anzeige": "Anzeige", "dienste": "Gerätedienste", "server": "Server"}
    done, failed = [], False
    for role, state in states.items():
        if state["laeuft"] and state.get("dienst"):
            say(f"{names[role]}: läuft als Dienst des Systems. Beenden mit: sudo systemctl stop {state['dienst']}")
            failed = True
            continue
        # Erst das Startprogramm bitten: Es räumt selbst auf. Danach nachsehen, ob nach einem
        # harten Ende etwas übrig ist.
        if (process.end_reference(state.get("prozess"), grace=20)
                and process.end_reference(state.get("programm"), group=True)):
            (paths.runtime / f"{role}.json").unlink(missing_ok=True)
            done.append(names[role])
        else:
            say(f"{names[role]}: lässt sich nicht beenden (gehört einem anderen Benutzer).")
            failed = True
    if done:
        say(f"Beendet: {', '.join(done)}.")
    elif not failed:
        say("Es läuft nichts.")
    if hotspot.left_on(paths):
        say(f"Das Vorführ-WLAN ist noch an. Ausschalten: {COMMAND} hotspot aus")
    return 1 if failed else 0


# Auskunft ---------------------------------------------------------------------------------


def _where(paths: Paths, settings: DeviceSettings) -> int:
    """Port des laufenden Servers; er kann mit --port gestartet sein."""
    state = read_states(paths).get("server", {})
    return state.get("port", settings.port) if state.get("laeuft") else settings.port


def _status(paths: Paths, rest: list[str]) -> int:
    _options(rest)
    settings, warnings = load_device(paths)
    states = read_states(paths)
    base = settings.base_url(_where(paths, settings))
    healthy = server.health(base)
    say(f"{TITLE} {VERSION}")
    for role, name in (("anzeige", "Anzeige"), ("server", "Server"), ("dienste", "Gerätedienste")):
        state = states.get(role, {})
        text = "aus"
        if state.get("laeuft"):
            text = f"an seit {clock_time(state.get('seit'))}"
        elif role == "server" and healthy:
            text = "an"
        if role == "server":
            text += f", {base}" if healthy else f", {base} ist nicht bereit" if state.get("laeuft") else ""
        say(f"  {name + ':':<17}{text}")
    if healthy:
        shut_out = settings.own_server and not settings.in_lan
        say(f"  {'Handys:':<17}{NO_PHONES if shut_out else phone_address(base) or 'keine Adresse im Hausnetz'}{_access(settings)}")
    if hotspot.left_on(paths):
        say(f"  {'Vorführ-WLAN:':<17}an")
    free = free_disk_mb(paths)
    say(f"  {'Speicherplatz:':<17}{free} MB frei")
    if free < LOW_DISK_MB:
        warnings.append("Der Speicherplatz wird knapp. Ist er voll, kann der Server nichts mehr ablegen.")
    if settings.own_server:
        warnings += server.settings_problems(paths)
    troubles = [healthy.problem, server.key_problem(paths, base), server.access_problem(settings)] if healthy else []
    for warning in filter(None, [*warnings, *troubles]):
        say(f"  Achtung: {warning}")
    if healthy:
        _print_ages(base, settings.access_code)
    return 0 if healthy and not any(troubles) else 1


def _access(settings: DeviceSettings) -> str:
    return " (nur mit Zugangscode)" if settings.access_code else ""


def _print_ages(base: str, code: str) -> None:
    topics = {"Wetter": "wetter", "Veranstaltungen": "veranstaltungen", "Verkehr": "verkehr", "Bahnen": "bahnen",
              "Webcam": "webcam"}
    api = Api(base, timeout=20)

    def ask(topic: str) -> str:
        try:
            answer = api.get(f"/api/{topic}?{urlencode({'sprache': 'de', **({'zugang': code} if code else {})})}")
            age = age_minutes(answer["stand"])
            stale = ", veraltet" if answer["veraltet"] else ""
        except ApiError as error:
            return str(error)
        except (KeyError, TypeError):
            return "unverständliche Antwort"
        return "noch keine Daten" if age is None else f"{_age(age)}{stale}"

    say("Alter der Daten:")
    with ThreadPoolExecutor(len(topics)) as pool:
        for name, text in zip(topics, pool.map(ask, topics.values())):
            say(f"  {name + ':':<17}{text}")


def _age(minutes: int) -> str:
    if minutes < 1:
        return "gerade eben"
    if minutes < 120:
        return f"{minutes} Minute{'' if minutes == 1 else 'n'}"
    return f"{minutes // 60} Stunden" if minutes < 48 * 60 else f"{minutes // 1440} Tage"


def _address(paths: Paths, rest: list[str]) -> int:
    """Die Adresse allein auf der Standardausgabe, alles andere daneben: So lässt sie sich
    weiterverwenden."""
    _options(rest)
    settings, _ = load_device(paths)
    port = _where(paths, settings)
    address = phone_address(settings.base_url(port))
    if not address:
        found = network.addresses()
        if not settings.own_server or not found:
            raise UserError("Es gibt gerade keine Adresse: Der Server antwortet nicht, oder dieser Rechner ist in "
                            "keinem Netz.")
        address = f"http://{found[0]}:{port}"
        print("Der Server läuft gerade nicht. Nach dem Start gilt voraussichtlich:", file=sys.stderr)
    say(address)
    if settings.own_server and not settings.in_lan:
        print("Handys kommen nicht darauf: In geraet.ini steht im_hausnetz = nein.", file=sys.stderr)
    elif settings.own_server and network.firewall_on():
        print(f"Klappt es am Handy nicht, sperrt die Firewall: {hotspot.firewall_help(paths, port)}", file=sys.stderr)
    if settings.access_code:
        print("Hinein kommt ein Handy nur mit dem Zugangscode. Er steht am Bildschirm neben dem QR-Code.", file=sys.stderr)
    return 0


def _diagnose(paths: Paths, rest: list[str]) -> int:
    _options(rest)
    settings, warnings = load_device(paths)
    return diagnose(paths, settings, warnings, _where(paths, settings))


# Einzelne Handgriffe ----------------------------------------------------------------------


def _password(paths: Paths, rest: list[str]) -> int:
    script = server.script(paths, "kennwort")
    prepare(paths)
    settings, _ = load_device(paths)
    if not settings.own_server:
        line = "status_kennwort" if "status" in rest else "verwaltung_kennwort"
        say(f"Achtung: Das Kennwort gilt nur für den Server auf diesem Gerät. Für {settings.base_url()} muss danach "
            f"die Zeile {line} aus {paths.secrets_ini} in die geheim.ini auf dem Webserver.")
    return subprocess.run([server.find_php().path, str(script), *rest], env=server.environment(paths)).returncode


def _webcam(paths: Paths, rest: list[str]) -> int:
    _options(rest)
    prepare(paths)
    settings, _ = load_device(paths)
    if not settings.camera_url:
        raise UserError(f"Es ist keine Kamera eingetragen: [webcam] adresse in {paths.device_ini}")
    secrets = load_secrets(paths)
    base = settings.base_url(_where(paths, settings))
    try:
        done = WebcamBridge(paths, settings, secrets.camera_password, Api(base, secrets.device_key)).transfer()
    except ApiError as error:
        hint = "" if error.status is not None else f" Läuft der Server? Nachsehen: sudo {COMMAND} status" if (
            paths.is_kiosk) else f" Läuft das Info-Terminal? Starten: {COMMAND} start"
        raise UserError(f"Das Bild ist geholt, aber nicht angekommen: {error}.{hint}") from None
    sizes = " und ".join(f"{picture.width} × {picture.height} ({len(picture.data) // 1000} KB)"
                         for picture in (done.big, done.small))
    say(f"Bild von {done.taken.astimezone():%d.%m.%Y, %H:%M:%S} Uhr hochgeladen: {sizes}.")
    return 0


def _screenshot(paths: Paths, rest: list[str]) -> int:
    if len(rest) > 1 or rest and rest[0].startswith("-"):
        raise UsageError("Erwartet wird nur der Name der Datei.")
    if not paths.is_kiosk:
        raise UserError("Das geht nur am Gerät in der Empfangshalle.")
    target = Path(rest[0] if rest else "bildschirm.png").absolute()
    target.write_bytes(kiosk_display.ask_display("grim", "-"))
    # Angelegt hat sie root, abholen will sie, wer angemeldet ist.
    os.chown(target, int(os.environ.get("SUDO_UID", 0)), int(os.environ.get("SUDO_GID", 0)))
    say(f"Gespeichert: {target}")
    return 0


def _choice(rest: list[str]) -> str:
    if len(rest) != 1 or rest[0] not in ("an", "aus", "status"):
        raise UsageError("Erwartet wird an, aus oder status.")
    return rest[0]


def _tv(paths: Paths, rest: list[str]) -> int:
    wish = _choice(rest)
    screen = tv.Tv(paths)
    if wish != "status":
        prepare(paths)
        say(f"Fernseher wird {'ein' if wish == tv.ON else 'aus'}geschaltet …")
        # Vor dem Schalten, sonst kommt die Kontrolle des Dienstes dazwischen.
        tv.remember_manual(paths, wish)
        state = screen.switch(wish)
    else:
        state = screen.state()
    if state == tv.UNKNOWN:
        say("Der Fernseher gibt über CEC keine Auskunft. Ist CEC in seinem Menü eingeschaltet "
            "(Anynet+, Simplink, Bravia Sync …)?")
        return 1
    say(f"Der Fernseher ist {state}.")
    return 0 if wish in (state, "status") else 1


def _print_ufw(rules: list[str]) -> None:
    """Zum Einfügen in einem Stück: Ohne das && am Zeilenende schluckte die Frage nach dem Kennwort die übrigen Zeilen."""
    say(" &&\n".join(f"sudo ufw {rule}" for rule in rules) + "\n")


def _hotspot(paths: Paths, rest: list[str]) -> int:
    wish = _choice(rest)
    if wish == "aus":
        was_on, last = hotspot.left_on(paths), hotspot.last(paths)
        for problem in hotspot.switch_off(paths):
            say(f"Der vorherige Zustand ließ sich nicht ganz herstellen: {problem}")
        say("Das Vorführ-WLAN ist aus." if was_on else "Das Vorführ-WLAN war nicht an.")
        if last and network.firewall_on():
            say("Die Firewall ist an. Diese Zeilen nehmen die Freigaben für das Vorführ-WLAN zurück:\n")
            _print_ufw([rule.replace("allow", "delete allow", 1) for rule in last.firewall_rules])
        return 0
    current = hotspot.status(paths)
    if wish == "status" and current is None:
        say("Das Vorführ-WLAN ist aus.")
        return 0
    settings, _ = load_device(paths)
    port = _where(paths, settings)
    if current is None:
        prepare(paths)
        say("Das Vorführ-WLAN wird eingeschaltet …")
        current = hotspot.switch_on(paths, port)
    base = settings.base_url(port)
    say(f"  WLAN:      {current.name}\n  Passwort:  {current.password}\n"
        f"  Adresse:   {current.address if settings.own_server else base + _access(settings)}")
    if settings.own_server and not settings.in_lan:
        say("Handys kommen noch nicht auf die Seiten: In geraet.ini steht im_hausnetz = nein.")
    if network.firewall_on():
        say("Die Firewall ist an. Diese Zeilen lassen die Handys ins WLAN, auf die Seiten und ins Internet:\n")
        _print_ufw(current.firewall_rules)
    if not network.online():
        say("Dieser Rechner hat jetzt kein Internet: Wetter, Busse und Fernsehen bleiben stehen. "
            "Mit einem Netzwerkkabel geht beides zugleich.")
    if not server.health(base):
        say(f"Der Server läuft noch nicht. Starten: {COMMAND} start" if settings.own_server else f"{base} antwortet nicht.")
    return 0


# Gerät einrichten --------------------------------------------------------------------------


def _set_up_kiosk(paths: Paths, rest: list[str]) -> int:
    given = _options(rest, "--pruefen", "--ja")
    need_root("kiosk-einrichten")
    return kiosk.set_up(paths, check="--pruefen" in given, unasked="--ja" in given)


def _remove_kiosk(paths: Paths, rest: list[str]) -> int:
    given = _options(rest, "--ja")
    need_root("kiosk-entfernen")
    return kiosk.remove(paths, unasked="--ja" in given)


def _remote(paths: Paths, rest: list[str]) -> int:
    if len(rest) > 1 or rest and rest[0] not in ("status", "aus"):
        raise UsageError("Erwartet wird nichts, status oder aus.")
    need_root("fernwartung")
    remote = Remote(paths)
    return remote.advance() if not rest else remote.status() if rest[0] == "status" else remote.switch_off()


# Einstieg ---------------------------------------------------------------------------------


@dataclass(frozen=True)
class Command:
    run: Callable[[Paths, list[str]], int]
    usage: str
    text: str
    as_service: bool = False  # im Kiosk als Benutzer der Dienste ausführen


COMMANDS = {
    "start": Command(_start, "[--fenster] [--zoll N] [--port N] [--ohne-browser]",
                     "Server, Gerätedienste und Anzeige im Vollbild starten.\n"
                     "--fenster       normales Fenster (1600 × 900) zum Entwickeln\n"
                     "--zoll N        Bilddiagonale, falls der Bildschirm sie falsch meldet\n"
                     "--port N        anderer Port für den Server (sonst aus geraet.ini)\n"
                     "--ohne-browser  nur Server und Gerätedienste"),
    "stopp": Command(_stop, "", "Alles beenden, auch Reste nach einem Absturz."),
    "status": Command(_status, "", "Was läuft, Adresse für Handys, Alter der Daten."),
    "adresse": Command(_address, "", "Adresse, unter der Handys die Seiten erreichen."),
    "kennwort": Command(_password, "[status]", "Kennwort für die Verwaltung setzen, mit status das für die Statusseite."),
    "diagnose": Command(_diagnose, "", "Alles prüfen und einen Bericht drucken (ohne Kennwörter)."),
    "bildschirmfoto": Command(_screenshot, "[DATEI]", "Festhalten, was gerade am Fernseher steht (am Gerät, mit sudo)."),
    "webcam": Command(_webcam, "", "Bild der Kamera einmal holen und hochladen.", as_service=True),
    "fernseher": Command(_tv, "an|aus|status", "Fernseher über HDMI-CEC schalten.", as_service=True),
    "hotspot": Command(_hotspot, "an|aus|status", "Eigenes WLAN für die Vorführung, damit Handys die Seiten erreichen."),
    "kiosk-einrichten": Command(_set_up_kiosk, "[--pruefen] [--ja]",
                                "Diesen Rechner zum Gerät in der Empfangshalle machen (mit sudo). Zeigt vorher, was\n"
                                "es ändert, und lässt sich wiederholen, z. B. nach Änderungen an geraet.ini.\n"
                                "--pruefen       nur zeigen, was zu tun wäre\n"
                                "--ja            ohne Rückfrage"),
    "kiosk-entfernen": Command(_remove_kiosk, "[--ja]", "Alles zurücknehmen, was kiosk-einrichten geändert hat (mit sudo)."),
    "fernwartung": Command(_remote, "[status|aus]",
                           "Wartungsverbindung nach außen einrichten (mit sudo). Mehrmals ausführen: Es geht jedes\n"
                           "Mal so weit, wie es sicher ist, und sagt, was als Nächstes zu tun ist."),
    "server": Command(_server, "[--port N]", "Nur den Server (für den Kiosk-Dienst)."),
    "dienste": Command(_services, "", "Nur Webcam, Fernseher und Meldung (für den Kiosk-Dienst)."),
    "anzeige": Command(_display, "[--zoll N] [--vorbereiten]",
                       "Nur den Browser im Vollbild (für den Kiosk-Dienst).\n"
                       "--vorbereiten   als root vor dem Start: was der Benutzer der Anzeige lesen darf"),
}
_HELP = ("--hilfe", "--help", "-h", "hilfe")
# Diese ändern den Rechner selbst und brauchen auch vor der Einrichtung zum Kiosk Verwaltungsrechte.
_ROOT = ("kiosk-einrichten", "kiosk-entfernen", "fernwartung")


def _help(names: list[str]) -> str:
    lines = [f"{TITLE} {VERSION}", ""]
    for name in names:
        command = COMMANDS[name]
        lines.append(f"  {COMMAND} {name} {command.usage}".rstrip())
        lines += [f"      {line}" for line in command.text.splitlines()]
    if len(names) > 1:
        paths = find_paths()
        lines += ["", f"Einstellungen: {paths.config}", f"Protokolle:    {paths.logs}"]
    return "\n".join(lines)


def _use_right_user(arguments: list[str], as_service: bool) -> None:
    """Im Kiosk gehören Einstellungen und Daten root und dem Benutzer der Dienste."""
    if os.geteuid() != 0:
        if pwd.getpwuid(os.geteuid()).pw_name != kiosk.SERVICE_USER:
            raise UserError(f"Auf diesem Gerät braucht der Befehl Verwaltungsrechte: sudo {COMMAND} {' '.join(arguments)}")
    elif as_service:
        # Sperren und Bilder, die root anlegte, könnten die Dienste nicht mehr benutzen.
        os.execvp("setpriv", ["setpriv", f"--reuid={kiosk.SERVICE_USER}", f"--regid={kiosk.SERVICE_USER}", "--init-groups",
                              "--reset-env", "--", sys.executable, sys.argv[0], *arguments])


def _similar(word: str, known: Any) -> str:
    match = difflib.get_close_matches(word, list(known), n=1)
    return f" Gemeint war vielleicht {match[0]}." if match else ""


def main(arguments: list[str] | None = None) -> int:
    with contextlib.suppress(locale.Error):
        # Damit auch Gründe, die das System nennt, in der Sprache des Rechners kommen.
        locale.setlocale(locale.LC_MESSAGES, "")
    name, *rest = (sys.argv[1:] if arguments is None else arguments) or ["--hilfe"]
    if name in _HELP:
        say(_help(list(COMMANDS)))
        return 0
    if name == "--version":
        say(VERSION)
        return 0
    try:
        if name not in COMMANDS:
            raise UsageError(f"Den Befehl {name} gibt es nicht.{_similar(name, COMMANDS)}")
        if any(word in _HELP for word in rest):
            say(_help([name]))
            return 0
        # Einstellungen, Protokolle und Browserprofil gehen andere Benutzer nichts an.
        os.umask(0o077)
        paths = find_paths()
        if paths.is_kiosk:
            _use_right_user([name, *rest], COMMANDS[name].as_service)
        elif os.geteuid() == 0 and "SUDO_USER" in os.environ and name not in _ROOT:
            # Es gälten die Einstellungen von root: Ein neues Kennwort etwa bliebe ohne Wirkung.
            raise UserError(f"Auf diesem Rechner läuft der Befehl ohne sudo: {COMMAND} {' '.join([name, *rest])}")
        return COMMANDS[name].run(paths, rest)
    except UsageError as error:
        print(f"{error} Hilfe: {COMMAND} --hilfe", file=sys.stderr)
        return 2
    except UserError as error:
        print(f"Fehler: {error}", file=sys.stderr)
        return 1
    except OSError as error:
        # Volle Platte, fehlende Rechte: verständlich ohne Programmdetails.
        print(f"Fehler: {error.filename or 'System'}: {reason(error)}", file=sys.stderr)
        return 1
    except KeyboardInterrupt:
        return 130
