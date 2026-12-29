"""Eigenes WLAN für die Vorführung.

Viele Gäste-WLANs trennen die Geräte voneinander: Das Handy ist im selben Netz und erreicht das
Terminal trotzdem nicht. Mit einem eigenen WLAN von diesem Rechner klappen die QR-Codes überall.

Umgeschaltet wird über NetworkManager (nmcli). Was vorher war, steht in der Ablage, bevor sich
etwas ändert; "hotspot aus" stellt es auch dann wieder her, wenn dazwischen etwas schiefging.
"""

from __future__ import annotations

import shutil
import subprocess
import time
from dataclasses import dataclass
from pathlib import Path
from urllib.parse import urlsplit

from . import network, process
from .errors import UserError, reason
from .files import read_json, remove, write_json
from .paths import COMMAND, Paths
from .settings import readable_password

NAME = "Infoterminal-Vorfuehrung"


class HotspotError(UserError):
    """Das WLAN lässt sich nicht umschalten."""


@dataclass(frozen=True)
class Hotspot:
    device: str
    name: str
    password: str
    address: str

    @property
    def firewall_rules(self) -> list[str]:
        """Was ufw dafür durchlassen muss: Adressvergabe, Namensauflösung, die Seiten und den Weg ins Internet.
        Mehr nicht, denn die Freigaben gelten auf dieser Karte auch in jedem fremden WLAN."""
        return [f"allow in on {self.device} to any port 67 proto udp",
                f"allow in on {self.device} to any port 53",
                f"allow in on {self.device} to any port {urlsplit(self.address).port} proto tcp",
                f"route allow in on {self.device}"]


def _nmcli(*arguments: str) -> str:
    tool = shutil.which("nmcli")
    if not tool:
        raise HotspotError("nmcli fehlt. Das Vorführ-WLAN braucht den NetworkManager: sudo apt install network-manager")
    try:
        # Länger als die 60 Sekunden, die nmcli selbst auf das WLAN wartet.
        result = process.run_tool([tool, *arguments], timeout=90)
    except (OSError, subprocess.SubprocessError) as error:
        raise HotspotError(f"nmcli antwortet nicht ({reason(error)}).") from None
    if result.returncode != 0:
        raise HotspotError(_explain((result.stderr or result.stdout).decode(errors="replace").strip()))
    return result.stdout.decode(errors="replace")


def _explain(message: str) -> str:
    known = {
        "not running": "Der NetworkManager läuft nicht; das WLAN verwaltet auf diesem Rechner ein anderes Programm.",
        "not authorized": "Dieser Benutzer darf das WLAN nicht umschalten.",
        "Insufficient privileges": "Dieser Benutzer darf das WLAN nicht umschalten.",
        "neither AP nor Ad-Hoc": "Die WLAN-Karte kann kein eigenes WLAN aufspannen.",
        "IP configuration could not be reserved":
            "Das WLAN bekommt keine Adresse. Vermutlich fehlt ein Paket: sudo apt install dnsmasq-base",
    }
    first = message.removeprefix("Error: ").splitlines()[0] if message else "unbekannter Fehler"
    return next((text for part, text in known.items() if part.lower() in message.lower()),
                f"NetworkManager meldet: {first}")


def _value(field: str, device: str) -> str:
    """Eine Angabe zu einem Gerät, z. B. "GENERAL.CON-UUID:abc" oder "IP4.ADDRESS[1]:10.42.0.1/24"."""
    lines = _nmcli("-t", "-f", field, "device", "show", device).splitlines()
    return next((line.partition(":")[2].strip() for line in lines if line.startswith(field)), "")


def _state_file(paths: Paths) -> Path:
    return paths.data / "hotspot.json"


def _wifi_device() -> str:
    """Die WLAN-Karte, die ein eigenes WLAN aufspannen kann."""
    devices = [line.split(":") for line in _nmcli("-t", "-f", "DEVICE,TYPE,STATE", "device", "status").splitlines()]
    cards = {device: state for device, kind, state, *_ in devices if kind == "wifi" and state != "unmanaged"}
    if not cards:
        raise HotspotError("Keine WLAN-Karte gefunden, die der NetworkManager verwaltet.")
    for card in cards:
        if _value("WIFI-PROPERTIES.AP", card) == "yes":
            return card
    raise HotspotError("Die WLAN-Karte kann kein eigenes WLAN aufspannen.")


def _switch_radio_on() -> None:
    _nmcli("radio", "wifi", "on")
    # Die Karte meldet sich erst nach einem Augenblick wieder.
    for _ in range(20):
        time.sleep(0.5)
        states = [line.split(":") for line in _nmcli("-t", "-f", "TYPE,STATE", "device", "status").splitlines()]
        if any(kind == "wifi" and state != "unavailable" for kind, state, *_ in states):
            return
    raise HotspotError("Das WLAN lässt sich nicht einschalten. Gibt es am Gerät einen Schalter oder den Flugmodus?")


def _profile_exists(*only: str) -> bool:
    return NAME in _nmcli("-t", "-f", "NAME", "connection", "show", *only).splitlines()


def switch_on(paths: Paths, port: int) -> Hotspot:
    if left_on(paths):
        # Rest eines abgeschossenen Versuchs; sonst gälte das halb eingerichtete WLAN als
        # vorheriger Zustand.
        switch_off(paths)
    before = {"funk": _nmcli("-t", "-f", "WIFI", "radio").strip() == "enabled"}
    write_json(_state_file(paths), before)
    try:
        if not before["funk"]:
            _switch_radio_on()
        device = _wifi_device()
        connection = _value("GENERAL.CON-UUID", device)
        write_json(_state_file(paths), {**before, "karte": device, "verbindung": connection})
        password = readable_password()
        _delete_profile()
        _nmcli("device", "wifi", "hotspot", "ifname", device, "con-name", NAME, "ssid", NAME, "password", password)
        address = f"http://{_wait_for_address(device)}:{port}"
        # Von hier nimmt der Server die Adresse für die QR-Codes.
        write_json(paths.lan_file, {"adresse": address, "wlan": {"name": NAME, "passwort": password}})
    except BaseException:
        switch_off(paths)
        raise
    return Hotspot(device, NAME, password, address)


def _wait_for_address(device: str) -> str:
    for _ in range(20):
        address = _value("IP4.ADDRESS", device).partition("/")[0]
        if address:
            return address
        time.sleep(0.5)
    raise HotspotError("Das WLAN läuft, hat aber keine Adresse bekommen.")


def _delete_profile() -> None:
    """Löscht unser Profil samt Passwort; ist es aktiv, endet das WLAN damit."""
    if _profile_exists():
        _nmcli("connection", "delete", "id", NAME)


def switch_off(paths: Paths) -> list[str]:
    """Beendet das WLAN und stellt den vorherigen Zustand her. Liefert, was dabei nicht ging."""
    before = read_json(_state_file(paths))
    problems = []
    remove(paths.lan_file)
    try:
        _delete_profile()
        if before.get("funk") is False:
            _nmcli("radio", "wifi", "off")
        elif before.get("verbindung"):
            _nmcli("connection", "up", "uuid", before["verbindung"], "ifname", before["karte"])
    except HotspotError as error:
        problems.append(str(error))
    remove(_state_file(paths))
    return problems


def left_on(paths: Paths) -> bool:
    return _state_file(paths).exists()


def firewall_help(paths: Paths, port: int) -> str:
    """Womit Handys durch die Firewall kommen. Im Vorführ-WLAN genügt der Port der Seiten nicht."""
    return f"{COMMAND} hotspot status nennt die Zeilen dafür" if left_on(paths) else f"sudo ufw allow {port}/tcp"


def match_server(paths: Paths, port: int) -> bool:
    """Bringt die Adresse für die QR-Codes mit dem Server in Einklang, der gerade startet: Er kann
    einen anderen Port haben als beim Einschalten angenommen. Wahr, wenn sie überholt war und
    vergessen ist, denn einen Neustart des Rechners überlebt das WLAN nicht."""
    saved = read_json(paths.lan_file)
    if not isinstance(saved.get("adresse"), str):
        return False
    host = urlsplit(saved["adresse"]).hostname
    if host in network.addresses():
        write_json(paths.lan_file, {**saved, "adresse": f"http://{host}:{port}"})
        return False
    remove(paths.lan_file)
    remove(_state_file(paths))
    return True


def last(paths: Paths) -> Hotspot | None:
    """Das Vorführ-WLAN, solange es niemand ausgeschaltet hat; nach einem Neustart des Rechners läuft es nicht mehr."""
    saved = read_json(paths.lan_file)
    try:
        return Hotspot(read_json(_state_file(paths))["karte"], NAME, saved["wlan"]["passwort"], saved["adresse"])
    except (KeyError, TypeError):
        return None  # Ohne Passwort nützt es nichts; "hotspot an" setzt es neu auf.


def status(paths: Paths) -> Hotspot | None:
    """Das laufende Vorführ-WLAN; None, wenn es aus ist."""
    return last(paths) if _profile_exists("--active") else None
