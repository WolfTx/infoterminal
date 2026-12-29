"""Unter welcher Adresse erreichen Handys dieses Gerät?"""

from __future__ import annotations

import json
import re
import socket
import subprocess
import time
from pathlib import Path

from .stopping import Stop

# Interne Netze von Containern, virtuellen Maschinen und Tunneln erreicht kein Handy.
_VIRTUAL = re.compile(r"lo$|docker|br-|veth|virbr|vnet|vmnet|tun|tap|wg|lxc|lxd|tailscale|zt")


def _route_address() -> str | None:
    """Adresse der Netzwerkkarte, über die es nach draußen geht. "Verbinden" schickt bei UDP
    noch nichts; 192.0.2.1 ist für Beispiele reserviert und gehört niemandem."""
    with socket.socket(socket.AF_INET, socket.SOCK_DGRAM) as probe:
        try:
            probe.connect(("192.0.2.1", 9))
            return str(probe.getsockname()[0])
        except OSError:
            return None


def online() -> bool:
    """Gibt es einen Weg nach draußen? Ob dort jemand antwortet, zeigt erst die Diagnose."""
    return _route_address() is not None


def addresses() -> list[str]:
    """IPv4-Adressen der Netzwerkkarten, die mit dem Weg nach draußen zuerst."""
    try:
        result = subprocess.run(["ip", "-j", "-4", "address", "show", "up", "scope", "global"],
                                capture_output=True, text=True, timeout=5)
        interfaces = json.loads(result.stdout or "[]")
    except (OSError, ValueError, subprocess.SubprocessError):
        interfaces = []
    found = [
        entry["local"]
        for interface in interfaces
        if not _VIRTUAL.match(interface.get("ifname", "lo"))
        for entry in interface.get("addr_info", [])
        if "local" in entry
    ]
    first = _route_address()
    return sorted(found, key=lambda address: address != first)


def _all_addresses() -> str:
    found = ""
    for table in ("fib_trie", "if_inet6"):
        try:
            found += Path("/proc/net", table).read_text(encoding="ascii", errors="replace")
        except OSError:
            pass  # IPv6 kann abgeschaltet sein.
    return found


def settle(stop: Stop, quiet: float = 5.0, limit: float = 20.0) -> None:
    """Wartet, bis eine Weile keine Adresse mehr dazugekommen oder weggefallen ist."""
    now = time.monotonic()
    deadline, calm, before = now + limit, now + quiet, _all_addresses()
    while not stop.wait(0.3) and time.monotonic() < min(deadline, calm):
        if (current := _all_addresses()) != before:
            before, calm = current, time.monotonic() + quiet


def firewall_on() -> bool:
    """Ist ufw an? Ob es unseren Port durchlässt, verrät es nur root."""
    try:
        text = Path("/etc/ufw/ufw.conf").read_text(encoding="utf-8", errors="replace")
    except OSError:
        return False
    return re.search(r"^\s*ENABLED\s*=\s*yes", text, re.MULTILINE | re.IGNORECASE) is not None
