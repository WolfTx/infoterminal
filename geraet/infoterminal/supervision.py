"""Meldungen an systemd, wenn es den Dienst überwacht (Type=notify, WatchdogSec)."""

from __future__ import annotations

import os
import socket


def expected() -> bool:
    return bool(os.environ.get("NOTIFY_SOCKET"))


def tell(message: str) -> None:
    """"READY=1" oder "WATCHDOG=1". Ohne systemd geschieht nichts."""
    address = os.environ.get("NOTIFY_SOCKET", "")
    if not address:
        return
    if address.startswith("@"):
        address = "\0" + address[1:]
    try:
        with socket.socket(socket.AF_UNIX, socket.SOCK_DGRAM) as line:
            line.connect(address)
            line.send(message.encode())
    except OSError:
        pass  # Kommt sie nicht an, startet systemd den Dienst schlimmstenfalls neu.
