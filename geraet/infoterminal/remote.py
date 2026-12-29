"""Fernwartung über eine WireGuard-Verbindung, die das Gerät selbst nach außen aufbaut.

Am Router des Hauses ist dafür nichts einzustellen, und aus dem Internet ist das Gerät nicht zu
sehen. "infoterminal fernwartung" geht jedes Mal so weit, wie es sicher ist:

1. Schlüsselpaar erzeugen und eine Vorlage für die Verbindung anlegen
2. sobald die Gegenstelle eingetragen ist, die Verbindung einschalten
3. sobald jemand über diese Verbindung und mit Schlüssel angemeldet ist, SSH auf genau diesen Weg
   beschränken

So sperrt sich niemand aus: Den letzten Schritt gibt es nur, wenn der neue Weg gerade benutzt wird.
"""

from __future__ import annotations

import json
import os
import re
import time
from pathlib import Path

from .errors import UserError
from .files import write_text
from .firewall import REMOTE_INTERFACE
from .kiosk import APT, SSH_ONLY_REMOTE, Kiosk
from .launcher import say
from .paths import COMMAND, Paths
from .settings import prepare, with_value
from .system import CommandError, System, only_once

UNIT = f"wg-quick@{REMOTE_INTERFACE}.service"
CONFIG = f"/etc/wireguard/{REMOTE_INTERFACE}.conf"
KEY = f"/etc/wireguard/{REMOTE_INTERFACE}.key"
OPEN = "EINTRAGEN"

# Mit PersistentKeepalive erneuert WireGuard den Handschlag alle zwei Minuten.
FRESH = 180
PATIENCE = 30.0

_TEMPLATE = """# Fernwartung des Info-Terminals. Alle Stellen mit {open} ausfüllen, danach:
#   sudo infoterminal fernwartung
#
# Auf der Gegenstelle gehört zu diesem Gerät ein Abschnitt [Peer] mit
#   PublicKey = {public}
#   AllowedIPs = <die Adresse dieses Geräts von unten>

[Interface]
# Adresse dieses Geräts im Wartungsnetz, z. B. 10.77.0.2/32
Address = {open}
# Der private Schlüssel ist auf diesem Gerät entstanden und verlässt es nie.
PostUp = wg set %i private-key {key}

[Peer]
# Öffentlicher Schlüssel der Gegenstelle
PublicKey = {open}
# Wo die Gegenstelle zu erreichen ist, z. B. wartung.example.org:51820
Endpoint = {open}
# Die Gegenstelle selbst, z. B. 10.77.0.1/32. Kommt die Anmeldung von einem PC dahinter, auch dessen
# Netz; es darf nicht dasselbe sein wie hier im Haus. Mit 0.0.0.0/0 liefe auch das Fernsehen darüber.
AllowedIPs = {open}
# Hält die Verbindung durch den Router des Hauses offen. Nur so ist das Gerät von außen erreichbar.
PersistentKeepalive = 25
"""

_SSH = """# Angelegt von "infoterminal fernwartung": Anmelden geht nur noch mit Schlüssel. Dass es nur über
# die Wartungsverbindung geht, dafür sorgt die Firewall. Beides zurücknehmen:
#   sudo infoterminal fernwartung aus
PasswordAuthentication no
KbdInteractiveAuthentication no
"""


class Remote:
    def __init__(self, paths: Paths, system: System | None = None):
        self._system = system or System()
        self._kiosk = Kiosk(paths, self._system)
        self._config = self._system.at(CONFIG)
        self._key = self._system.at(KEY)
        self._ssh = self._system.at(SSH_ONLY_REMOTE)

    # Befehle --------------------------------------------------------------------------------

    def advance(self) -> int:
        if not self._kiosk.record:
            raise UserError(f"Erst den Kiosk einrichten: sudo {COMMAND} kiosk-einrichten")
        with only_once():
            return self._advance()

    def _advance(self) -> int:
        self._install()
        self._create_files()
        say(f"Öffentlicher Schlüssel dieses Geräts: {self._public_key()}")
        if self._unfilled():
            say(f"\nAls Nächstes:\n  1. Diesen Schlüssel auf der Gegenstelle eintragen.\n  2. In {CONFIG} die Stellen "
                f"mit {OPEN} ausfüllen: sudo nano {CONFIG}\n  3. Diesen Befehl wiederholen.")
            return 0
        if not self._connect():
            say(f"Die Gegenstelle antwortet nicht. Das Gerät versucht es weiter.\nZu prüfen: Endpoint und PublicKey in "
                f"{CONFIG}, dort der Schlüssel dieses Geräts, und ob der Router UDP nach außen durchlässt.")
            return 1
        say(f"Die Verbindung steht. Adresse dieses Geräts im Wartungsnetz: {', '.join(self._addresses())}")
        if self._ssh.exists():
            say("SSH geht nur mit Schlüssel und nur über diese Verbindung.")
            return 0
        method = self._login_method()
        if method == "publickey":
            self._restrict_ssh()
            say("Diese Anmeldung kommt mit Schlüssel über die Wartungsverbindung. Ab jetzt ist das der einzige Weg "
                "zum Gerät.\nDiese Anmeldung offen lassen und in einem zweiten Fenster eine neue versuchen. "
                f"Klappt sie nicht: sudo {COMMAND} fernwartung aus")
            return 0
        if method:
            say("\nDiese Anmeldung kommt über die Wartungsverbindung, aber mit Kennwort. Erst den eigenen Schlüssel "
                "hinterlegen (ssh-copy-id), damit neu anmelden und diesen Befehl wiederholen.")
        else:
            say("\nSSH ist noch aus dem ganzen Hausnetz erreichbar. Zum Schließen von der Gegenstelle aus mit "
                f"Schlüssel anmelden, z. B. ssh {os.environ.get('SUDO_USER', 'wartung')}@{self._addresses()[0]}, und dort "
                "diesen Befehl wiederholen.")
        return 0

    def status(self) -> int:
        unit = self._system.units(UNIT)[UNIT]
        if not self._config.exists() or not unit.enabled:
            say("Die Fernwartung ist aus.")
            return 0
        age = self.handshake_age()
        fine = age is not None and age < FRESH
        say(f"Verbindung:  {'steht' if fine else 'keine Antwort der Gegenstelle'}"
            f"{'' if age is None else f', letzter Kontakt vor {age} Sekunden'}")
        say(f"Adresse:     {', '.join(self._addresses()) or 'keine'}")
        say("SSH:         " + ("nur mit Schlüssel und nur über diese Verbindung" if self._ssh.exists() else
                                f"auch aus dem Hausnetz; schließen: sudo {COMMAND} fernwartung"))
        return 0 if fine else 1

    def switch_off(self) -> int:
        with only_once():
            # Zuerst den anderen Weg öffnen und zuletzt trennen: Vielleicht kommt dieser Befehl
            # gerade über die Verbindung, die er beendet.
            if self._ssh.exists():
                self._ssh.unlink()
                self._reload_ssh()
            if self._kiosk.record:
                self._kiosk.refresh_firewall()
                self._note(False)
            say("Die Fernwartung ist aus. SSH geht wieder aus dem Hausnetz. Schlüssel und Verbindungsdaten bleiben in "
                "/etc/wireguard.")
            if self._system.units(UNIT)[UNIT].enabled:
                self._system.run("systemctl", "disable", "--now", UNIT)
        return 0

    # Vorbereiten ----------------------------------------------------------------------------

    def _install(self) -> None:
        listed = self._system.answer("dpkg-query", "-W", "-f", "${Package} ${db:Status-Status}\n", "wireguard-tools",
                                     "openssh-server")
        missing = [name for name in ("wireguard-tools", "openssh-server") if f"{name} installed" not in listed]
        if missing:
            self._system.run(*APT, "update", show=True)
            self._system.run(*APT, "install", "--yes", "--no-install-recommends", *missing, show=True)

    def _create_files(self) -> None:
        self._key.parent.mkdir(mode=0o700, parents=True, exist_ok=True)
        if not self._key.exists():
            write_text(self._key, self._system.run("wg", "genkey"))
        if not self._config.exists():
            write_text(self._config, _TEMPLATE.format(open=OPEN, key=KEY, public=self._public_key()))

    def _public_key(self) -> str:
        return self._system.run("wg", "pubkey", feed=self._key.read_text(encoding="ascii")).strip()

    def _unfilled(self) -> bool:
        lines = self._config.read_text(encoding="utf-8", errors="replace").splitlines()
        return any(OPEN in line.partition("#")[0] for line in lines)

    # Verbinden ------------------------------------------------------------------------------

    def _connect(self) -> bool:
        unit = self._system.units(UNIT)[UNIT]
        if not unit.enabled:
            self._system.run("systemctl", "enable", UNIT)
        self._note(True)
        if not unit.active or self._config.stat().st_mtime > unit.since:
            # Nicht darauf warten: Ohne Internet versucht wg-quick endlos, den Namen der Gegenstelle aufzulösen.
            self._system.run("systemctl", "restart", "--no-block", UNIT)
            say("Die Verbindung wird aufgebaut …")
        deadline = time.monotonic() + PATIENCE
        while True:
            age = self.handshake_age()
            if age is not None and age < FRESH:
                return True
            if self._system.answer("systemctl", "show", "--property=ActiveState", "--value", UNIT).strip() == "failed":
                detail = self._system.answer("journalctl", "-u", UNIT, "-n", "4", "-o", "cat", "--no-pager").strip()
                raise CommandError(f"Die Verbindung lässt sich nicht einschalten. Stimmt {CONFIG}?\n{detail}")
            if time.monotonic() > deadline:
                return False
            time.sleep(1)

    def handshake_age(self) -> int | None:
        """Sekunden seit dem letzten Kontakt; None, wenn es noch keinen gab."""
        moments = re.findall(r"\t(\d+)$", self._system.answer("wg", "show", REMOTE_INTERFACE, "latest-handshakes"), re.MULTILINE)
        latest = max(map(int, moments), default=0)
        return max(0, int(time.time()) - latest) if latest else None

    def _addresses(self) -> list[str]:
        try:
            found = json.loads(self._system.answer("ip", "-j", "address", "show", "dev", REMOTE_INTERFACE) or "[]")
            return [entry["local"] for interface in found for entry in interface.get("addr_info", [])
                    if entry.get("scope") == "global"]
        except (ValueError, KeyError):
            return []

    def _note(self, active: bool) -> None:
        """[fernwartung] aktiv in geraet.ini. Damit weiß die Diagnose, ob eine Verbindung da sein sollte."""
        path = self._kiosk.paths.device_ini
        prepare(self._kiosk.paths)
        text, before = path.read_text(encoding="utf-8"), path.stat()
        changed = with_value(text, "aktiv", "ja" if active else "nein", section="fernwartung")
        if self._kiosk.settings.remote_enabled != active:
            write_text(path, changed, 0o644)
            # Für die laufenden Dienste ist nichts neu; die nächste Einrichtung soll sie nicht neu starten.
            os.utime(path, ns=(before.st_atime_ns, before.st_mtime_ns))

    # Absichern ------------------------------------------------------------------------------

    def _login_method(self) -> str:
        """Womit sich angemeldet hat, wer diesen Befehl eingibt ("publickey", "password"). Leer, wenn die
        Anmeldung nicht über die Wartungsverbindung kommt."""
        connection = ssh_connection()
        if len(connection) != 4 or connection[2] not in self._addresses():
            return ""
        journal = self._system.answer("journalctl", "-b", "-o", "cat", "--no-pager", "-t", "sshd", "-t", "sshd-session")
        found = re.findall(rf"^Accepted (\S+) for \S+ from {re.escape(connection[0])} port {connection[1]} ", journal, re.MULTILINE)
        return found[-1] if found else "unbekannt"

    def _restrict_ssh(self) -> None:
        write_text(self._ssh, _SSH, 0o644)
        try:
            self._system.run("sshd", "-t")
            self._reload_ssh()
            self._kiosk.refresh_firewall()
        except CommandError:
            # Lieber offen als halb verschlossen.
            self._ssh.unlink()
            self._reload_ssh()
            self._kiosk.refresh_firewall()
            raise

    def _reload_ssh(self) -> None:
        self._system.run("systemctl", "try-reload-or-restart", "ssh.service")


def ssh_connection() -> list[str]:
    """SSH_CONNECTION der Anmeldung, aus der dieser Befehl kommt: fremde Adresse und Port, eigene
    Adresse und Port. sudo reicht die Variable nicht weiter, deshalb der Blick in die Prozesse darüber."""
    pid = os.getpid()
    while pid > 1:
        try:
            for entry in Path(f"/proc/{pid}/environ").read_bytes().split(b"\0"):
                if entry.startswith(b"SSH_CONNECTION="):
                    return entry.decode(errors="replace").partition("=")[2].split()
            status = Path(f"/proc/{pid}/status").read_text(encoding="utf-8", errors="replace")
        except OSError:
            break
        pid = int(re.search(r"^PPid:\s*(\d+)", status, re.MULTILINE)[1])  # type: ignore[index]
    return []
