"""Einstellungen lesen und beim ersten Start anlegen.

Die Dateien teilt sich das Gerät mit dem PHP-Server. Der Leser hier versteht deshalb genau
dieselbe Schreibweise wie server/privat/src/IniFile.php: Eine unlesbare Zeile geht verloren und
wird gemeldet, der Rest der Datei gilt weiter. configparser verwirft dagegen beim ersten
Tippfehler alles und kennt keine Schlüssel ohne Abschnitt (geheim.ini).

Die Standardwerte stehen nur an einer Stelle: in der mitgelieferten Vorlage *.beispiel.ini.
"""

from __future__ import annotations

import os
import re
import secrets
from collections.abc import Callable
from dataclasses import dataclass
from datetime import time
from pathlib import Path
from typing import TypeVar
from urllib.parse import parse_qs, urlsplit, urlunsplit

from .errors import UserError, reason
from .files import write_text
from .paths import Paths

T = TypeVar("T")
Ini = dict[str, dict[str, str]]


class SettingsError(UserError):
    """Mit diesen Einstellungen geht es nicht weiter."""


# INI lesen und schreiben ------------------------------------------------------------------

_SECTION = re.compile(r"\[\s*(\w+)\s*\]\s*([;#].*)?")
_ENTRY = re.compile(r"(\w+)\s*=\s*(.*)")
_QUOTED = re.compile(r"""(["'])(.*?)\1\s*([;#].*)?""")


def parse_ini(text: str) -> tuple[Ini, list[int]]:
    """Liefert die Werte je Abschnitt ("" = ohne Abschnitt) und die Nummern unlesbarer Zeilen."""
    values: Ini = {}
    broken: list[int] = []
    section = ""
    for number, line in enumerate(text.lstrip("\ufeff").splitlines(), 1):
        line = line.strip()
        if not line or line[0] in ";#":
            continue
        if match := _SECTION.fullmatch(line):
            section = match[1].lower()
            continue
        match = _ENTRY.fullmatch(line)
        value = _value(match[2]) if match else None
        if match and value is not None:
            values.setdefault(section, {})[match[1].lower()] = value
        else:
            broken.append(number)
    return values, broken


def _value(raw: str) -> str | None:
    if raw[:1] in ('"', "'") and raw:
        match = _QUOTED.fullmatch(raw)
        return match[2] if match else None
    # Ohne Anführungszeichen endet der Wert an einem Kommentar.
    return re.sub(r"(^|\s)[;#].*$", "", raw).rstrip()


def read_ini(path: Path) -> tuple[Ini, list[int]]:
    try:
        return parse_ini(path.read_text(encoding="utf-8", errors="replace"))
    except FileNotFoundError:
        return {}, []
    except OSError as error:
        raise SettingsError(f"{path} lässt sich nicht lesen: {reason(error)}.") from error


def with_value(text: str, key: str, value: str, section: str = "") -> str:
    """Setzt einen Schlüssel und lässt alles andere stehen. Ohne section: in einer Datei ohne Abschnitte."""
    line = f'{key} = "{value}"'
    before, after = "", ""
    if section:
        start = re.search(rf"^[ \t]*\[[ \t]*{re.escape(section)}[ \t]*\].*\n?", text, re.MULTILINE | re.IGNORECASE)
        if not start:
            return text + ("" if not text or text.endswith("\n") else "\n") + f"\n[{section}]\n{line}\n"
        following = re.search(r"^[ \t]*\[", text[start.end():], re.MULTILINE)
        end = start.end() + following.start() if following else len(text)
        before, text, after = text[:start.end()], text[start.end():end], text[end:]
        if not before.endswith("\n"):
            before += "\n"
    pattern = re.compile(rf"^[ \t]*{re.escape(key)}[ \t]*=.*$", re.MULTILINE | re.IGNORECASE)
    if pattern.search(text):
        text = pattern.sub(lambda _: line, text, count=1)
    elif section:
        text = f"{line}\n{text}"
    else:
        text += ("" if not text or text.endswith("\n") else "\n") + line + "\n"
    return before + text + after


# Werte umwandeln --------------------------------------------------------------------------


def to_bool(text: str) -> bool:
    value = text.strip().lower()
    if value in ("ja", "1", "true", "yes", "an"):
        return True
    if value in ("nein", "0", "false", "no", "aus"):
        return False
    raise ValueError("erwartet wird ja oder nein")


def to_number(low: int, high: int) -> Callable[[str], int]:
    def convert(text: str) -> int:
        if not re.fullmatch(r"\d{1,9}", text.strip()) or not low <= int(text) <= high:
            raise ValueError(f"erwartet wird eine Zahl von {low} bis {high}")
        return int(text)

    return convert


def to_time(text: str) -> time | None:
    """HH:MM; leer heißt: keine Zeit festgelegt."""
    if not text.strip():
        return None
    match = re.fullmatch(r"([01]?\d|2[0-4])[:.]([0-5]\d)", text.strip())
    if not match or (match[1] == "24" and match[2] != "00"):
        raise ValueError("erwartet wird eine Uhrzeit wie 06:30")
    return time(int(match[1]) % 24, int(match[2]))


def to_inches(text: str) -> float | None:
    """Bilddiagonale; None heißt: aus dem Bildschirm lesen."""
    value = text.strip().lower().replace(",", ".")
    if value in ("", "auto"):
        return None
    match = re.fullmatch(r"(\d{1,3}(?:\.\d+)?)\s*(?:zoll|\"|″)?", value)
    if not match or not 5 <= float(match[1]) <= 150:
        raise ValueError("erwartet wird auto oder eine Bilddiagonale in Zoll, z. B. 65")
    return float(match[1])


def to_url(text: str) -> str:
    """Leer oder eine Adresse mit http(s). Kennwörter in der Adresse landeten in Protokollen
    und in der Prozessliste, deshalb werden sie abgelehnt."""
    value = text.strip()
    if not value:
        return ""
    parts = urlsplit(value)
    if parts.scheme not in ("http", "https") or not parts.hostname:
        raise ValueError("erwartet wird eine Adresse, die mit http:// oder https:// beginnt")
    if "@" in parts.netloc:
        raise ValueError("Benutzer und Kennwort gehören nicht in die Adresse")
    return value


def to_choice(*allowed: str) -> Callable[[str], str]:
    def convert(text: str) -> str:
        value = text.strip().lower()
        if value not in allowed:
            raise ValueError("erwartet wird " + ", ".join(allowed[:-1]) + " oder " + allowed[-1])
        return value

    return convert


# Gerät ------------------------------------------------------------------------------------


@dataclass(frozen=True)
class DeviceSettings:
    address: str
    port: int
    in_lan: bool
    inches: float | None
    browser: str
    tv_enabled: bool
    tv_on: time | None
    tv_off: time | None
    tv_check_minutes: int
    camera_enabled: bool
    camera_url: str
    camera_auth: str
    camera_user: str
    camera_minutes: int
    camera_source: str
    camera_samples: str  # auto, ja oder nein
    report_enabled: bool
    report_minutes: int
    remote_enabled: bool

    @property
    def own_server(self) -> bool:
        """Ohne fremde Adresse läuft der Server auf diesem Gerät."""
        return not self.address

    @property
    def shows_samples(self) -> bool:
        """Beispielbilder gibt es nur, solange weder die eigene noch eine fremde Kamera eingetragen
        ist, und auf einem Webserver nur auf Verlangen: Im Betrieb sähen sie dort die Gäste."""
        wanted = self.camera_samples == "ja" or self.camera_samples == "auto" and self.own_server
        return self.camera_enabled and wanted and not self.camera_url and not self.camera_source

    def base_url(self, port: int | None = None) -> str:
        """Adresse des Servers, wie dieses Gerät ihn erreicht, ohne Schrägstrich am Ende."""
        if self.own_server:
            return f"http://127.0.0.1:{port or self.port}"
        parts = urlsplit(self.address)
        return f"{parts.scheme}://{parts.netloc}"

    @property
    def access_code(self) -> str:
        """Zugangscode aus der Adresse, solange der Server nur damit hereinlässt; sonst leer."""
        return parse_qs(urlsplit(self.address).query).get("zugang", [""])[0]

    def terminal_url(self, port: int | None = None) -> str:
        if self.own_server:
            return self.base_url(port) + "/terminal"
        parts = urlsplit(self.address)
        return urlunsplit(parts._replace(path="/terminal") if parts.path in ("", "/") else parts)


def load_device(paths: Paths) -> tuple[DeviceSettings, list[str]]:
    """Liest geraet.ini. Ein falscher Wert hält das Terminal nicht auf: Es gilt dann der
    Standardwert, und der zweite Rückgabewert sagt in Worten, was nicht stimmt."""
    template, _ = read_ini(paths.device_template)
    own, broken = read_ini(paths.device_ini)
    if not template:
        raise SettingsError(f"Die Vorlage {paths.device_template} fehlt. Die Installation ist unvollständig.")

    name = paths.device_ini.name
    warnings = [f"{name}, Zeile {number}: nicht lesbar, wird übergangen." for number in broken]
    for section, entries in own.items():
        for key in entries:
            if key not in template.get(section, {}):
                warnings.append(f"{name}: [{section}] {key} gibt es nicht (Tippfehler?).")

    def value(section: str, key: str, convert: Callable[[str], T]) -> T:
        try:
            default = convert(template[section][key])
        except (KeyError, ValueError) as error:
            raise SettingsError(f"Die Vorlage {paths.device_template} ist beschädigt: [{section}] {key}.") from error
        text = own.get(section, {}).get(key)
        if text is None:
            return default
        try:
            return convert(text)
        except ValueError as error:
            # Eine Adresse enthält womöglich den Zugangscode oder das Kennwort der Kamera, und Warnungen stehen
            # auch im Protokoll und im Bericht für die Fernhilfe.
            shown = key if convert is to_url else f"{key} = {text!r}"
            warnings.append(f"{name}: [{section}] {shown}: {error}. Es gilt der Standardwert.")
            return default

    minutes = to_number(1, 1440)
    settings = DeviceSettings(
        address=value("anzeige", "adresse", to_url).rstrip("/"),
        port=value("anzeige", "port", to_number(1024, 65535)),
        in_lan=value("anzeige", "im_hausnetz", to_bool),
        inches=value("anzeige", "zoll", to_inches),
        browser=value("anzeige", "browser", str),
        tv_enabled=value("fernseher", "cec", to_bool),
        tv_on=value("fernseher", "ein", to_time),
        tv_off=value("fernseher", "aus", to_time),
        tv_check_minutes=value("fernseher", "kontrolle_minuten", minutes),
        camera_enabled=value("webcam", "aktiv", to_bool),
        camera_url=value("webcam", "adresse", to_url),
        camera_auth=value("webcam", "anmeldung", to_choice("keine", "basic", "digest")),
        camera_user=value("webcam", "benutzer", str),
        camera_minutes=value("webcam", "alle_minuten", minutes),
        camera_source=value("webcam", "fremde_quelle", str),
        camera_samples=value("webcam", "beispielbilder", to_choice("auto", "ja", "nein")),
        report_enabled=value("meldung", "aktiv", to_bool),
        report_minutes=value("meldung", "alle_minuten", minutes),
        remote_enabled=value("fernwartung", "aktiv", to_bool),
    )
    return settings, warnings


def load_server(paths: Paths) -> Ini:
    """server.ini über der Vorlage, als Text. Das Gerät braucht daraus nur wenige Werte."""
    merged, _ = read_ini(paths.server_template)
    own, _ = read_ini(paths.server_ini)
    for section, entries in own.items():
        merged.setdefault(section, {}).update(entries)
    return merged


# Geheimnisse ------------------------------------------------------------------------------


@dataclass(frozen=True)
class Secrets:
    device_key: str
    admin_hash: str
    camera_password: str

    @property
    def problem(self) -> str:
        """Was am Geräteschlüssel nicht stimmt. Einen verschriebenen ersetzt niemand von selbst:
        Am Server steht vielleicht der richtige, und den gilt es dann abzuschreiben."""
        if not self.device_key:
            return "Der Geräteschlüssel fehlt."
        if not re.fullmatch(r"[0-9a-fA-F]{64}", self.device_key):
            return "Der Geräteschlüssel in geheim.ini ist unbrauchbar, es müssen 64 Hex-Zeichen sein."
        return ""


def load_secrets(paths: Paths) -> Secrets:
    values = read_ini(paths.secrets_ini)[0].get("", {})
    return Secrets(
        device_key=values.get("geraeteschluessel", ""),
        admin_hash=values.get("verwaltung_kennwort", ""),
        camera_password=values.get("webcam_kennwort", ""),
    )


def set_secret(paths: Paths, key: str, value: str) -> None:
    """Ändert einen Eintrag in geheim.ini. Rechte und Gruppe einer vorhandenen Datei bleiben,
    im Kiosk liest sie auch der Dienstbenutzer."""
    path = paths.secrets_ini
    try:
        text, before = path.read_text(encoding="utf-8"), path.stat()
    except FileNotFoundError:
        text, before = "", None
    write_text(path, with_value(text, key, value), before.st_mode & 0o777 if before else 0o600)
    if before and (before.st_uid, before.st_gid) != (os.geteuid(), os.getegid()):
        try:
            os.chown(path, before.st_uid, before.st_gid)
        except PermissionError:
            pass


def readable_password() -> str:
    """Kennwort zum Abtippen: ohne Zeichen, die man verwechselt (0/o, 1/l/i), rund 59 Bit."""
    alphabet = "abcdefghjkmnpqrstuvwxyz23456789"
    return "-".join("".join(secrets.choice(alphabet) for _ in range(4)) for _ in range(3))


# Erster Start -----------------------------------------------------------------------------

_HEADER = """; {titel}
;
; Hier steht nur, was von den Standardwerten abweicht. Alle Schlüssel mit Erklärung:
; {vorlage}
"""

_SECRETS = """; Schlüssel und Kennwörter dieses Geräts. Nicht weitergeben, nicht in ein Repo.
; Erklärung: {vorlage}
geraeteschluessel = ""
verwaltung_kennwort = ""
status_kennwort = ""
webcam_kennwort = ""
"""


def prepare(paths: Paths) -> list[Path]:
    """Legt fehlende Einstellungen und den Geräteschlüssel an; Vorhandenes bleibt unberührt."""
    created: list[Path] = []
    try:
        for folder in (paths.config, paths.data):
            if not folder.is_dir():
                folder.mkdir(mode=0o700, parents=True)
        texts = {
            paths.device_ini: _HEADER.format(titel="Einstellungen dieses Geräts.", vorlage=paths.device_template),
            paths.server_ini: _HEADER.format(titel="Einstellungen des Servers.", vorlage=paths.server_template),
            paths.secrets_ini: _SECRETS.format(vorlage=paths.device_template.with_name("geheim.beispiel.ini")),
        }
        for path, text in texts.items():
            if not path.exists():
                write_text(path, text)
                created.append(path)
        if not load_secrets(paths).device_key:
            set_secret(paths, "geraeteschluessel", secrets.token_hex(32))
    except OSError as error:
        raise SettingsError(
            f"Einstellungen lassen sich nicht anlegen: {error.filename or paths.config}: {reason(error)}."
        ) from error
    return created
