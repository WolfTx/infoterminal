"""Macht aus einem Debian- oder Ubuntu-Rechner das Gerät in der Empfangshalle, und wieder zurück.

Was sich am System ändert, liegt als fertige Datei in geraet/kiosk/dateien/ und kommt an dieselbe
Stelle unter /. Nur Firewall und Richtlinien des Browsers entstehen hier, weil sie von den
Einstellungen abhängen. Jeder Schritt vergleicht erst, was ist, mit dem, was sein soll. Deshalb
lässt sich die Einrichtung vorher ansehen und beliebig oft wiederholen.

Was hinzugekommen ist, steht in kiosk.json. Danach räumt "kiosk-entfernen" wieder auf.
"""

from __future__ import annotations

import os
import shutil
import sys
import tarfile
from collections.abc import Callable, Iterable
from dataclasses import dataclass, replace
from datetime import datetime
from pathlib import Path
from typing import Any

from . import TITLE, VERSION, browser, firewall, policies, server
from .errors import UserError
from .files import read_json, write_json, write_text
from .launcher import say
from .paths import APP, COMMAND, INSTALLED, SYSTEM_CONFIG, SYSTEM_DATA, Paths
from .settings import SettingsError, load_device, load_secrets, load_server, prepare, readable_password, set_secret
from .system import System, only_once

DISPLAY_USER = "kiosk"
SERVICE_USER = "infoterminal"
TIMEZONE = "Europe/Rome"
DISPLAY = "infoterminal-anzeige.service"

# Pfade unter /, damit die Tests sie in einen eigenen Ordner legen können.
_RECORD = f"etc/{APP}/kiosk.json"
_FIREWALL = f"etc/{APP}/firewall.nft"
_GRUB = "etc/default/grub.d/90-infoterminal.cfg"
_GRUB_MENU = "boot/grub/grub.cfg"
_SYSUSERS = "etc/sysusers.d/infoterminal.conf"
_TMPFILES = "etc/tmpfiles.d/infoterminal.conf"
# Gibt es diese Datei, ist SSH nur noch über die Wartungsverbindung offen (remote.py).
SSH_ONLY_REMOTE = "etc/ssh/sshd_config.d/00-infoterminal.conf"

# Je Zeile ein Paket; bei mehreren Namen genügt eines davon.
_PACKAGES = (
    ("cage",),  # zeigt genau ein Programm im Vollbild
    ("wlr-randr",),  # sagt "infoterminal diagnose", womit der Fernseher läuft,
    ("vainfo",),  # und ob die Grafikkarte Video dekodiert
    ("grim",),  # "infoterminal bildschirmfoto"
    ("cec-utils",),
    ("nftables",),
    ("unattended-upgrades",),
    ("systemd-timesyncd", "chrony", "ntpsec"),  # richtige Uhrzeit für Busse und Zertifikate
    ("libpam-systemd",),
    ("dbus-user-session",),
    # Der Ton des Fernsehens: findet den HDMI-Ausgang, auch wenn der Fernseher erst später angeht.
    ("pipewire-pulse",),
    ("wireplumber",),
    ("libgl1-mesa-dri",),
    ("mesa-va-drivers",),  # Video in der Grafikkarte dekodieren
    ("fonts-noto-core",),
    ("fonts-noto-color-emoji",),
)
APT = ("apt-get", "-q", "-o", "DPkg::Lock::Timeout=600")

_ALWAYS = ("infoterminal-firewall.service", "infoterminal-dienste.service", DISPLAY, "infoterminal-neustart.timer")
_OWN_SERVER = ("infoterminal-server.service", "infoterminal-auffrischen.service", "infoterminal-waechter.timer")
# Dauerdienste und was sie nur beim Start lesen.
_READS = {
    "infoterminal-firewall.service": ("firewall.nft",),
    "infoterminal-server.service": ("geraet.ini",),
    "infoterminal-dienste.service": ("geraet.ini", "geheim.ini"),
    DISPLAY: ("geraet.ini", "geheim.ini"),
}


@dataclass(frozen=True)
class Step:
    name: str
    changes: list[str]  # was zu tun ist, in Worten; leer = in Ordnung
    apply: Callable[[], object]


class Kiosk:
    def __init__(self, paths: Paths, system: System | None = None):
        self.system = system or System()
        self.paths = replace(paths, config=self.system.at(SYSTEM_CONFIG), data=self.system.at(SYSTEM_DATA))
        self.settings, self.warnings = load_device(self.paths)
        self.password = ""  # für die Verwaltung, falls gerade eines entstanden ist

    @property
    def record(self) -> dict[str, Any]:
        """Was die Einrichtung hinzugefügt und was sie vorgefunden hat."""
        return read_json(self.system.at(_RECORD))

    def _remember(self, **values: Any) -> None:
        """Vor jeder Änderung, damit sich auch eine abgebrochene Einrichtung zurücknehmen lässt."""
        path = self.system.at(_RECORD)
        path.parent.mkdir(mode=0o755, parents=True, exist_ok=True)
        write_json(path, {**self.record, **values}, 0o644)

    def running(self) -> bool:
        return self.system.units(DISPLAY)[DISPLAY].active

    def refuse(self) -> None:
        """Hält auf, wo die Einrichtung mehr zerstören als nützen würde."""
        if self.paths.root != INSTALLED:
            raise UserError(f"Das geht nur mit dem installierten Paket, nicht aus {self.paths.root}.")
        if not shutil.which("apt-get") or not Path("/run/systemd/system").is_dir():
            raise UserError("Gedacht ist das für Debian 13 und Ubuntu ab 24.04.")
        if self.system.units("display-manager.service")["display-manager.service"].active:
            raise UserError("Auf diesem Rechner läuft eine Arbeitsoberfläche, und der Kiosk nähme ihr den Bildschirm "
                            "weg. Er ist für ein eigenes Gerät mit Debian ohne Desktop gedacht.")
        for name in (DISPLAY_USER, SERVICE_USER):
            user = self.system.user(name)
            if user and not user.pw_shell.endswith(("/nologin", "/false")):
                raise UserError(f"Den Benutzer {name} gibt es schon, und er kann sich anmelden. Der Kiosk braucht "
                                f"den Namen für einen Benutzer ohne Rechte. Bitte {name} umbenennen oder löschen.")

    # Einrichten -----------------------------------------------------------------------------

    @property
    def plan(self) -> tuple[Callable[[], Step], ...]:
        """In dieser Reihenfolge. Pakete zuerst: Fehlt das Netz, ist noch nichts verändert. Jeder
        Schritt sieht erst nach, wenn er an der Reihe ist, denn die Schritte davor zählen mit."""
        return (self._packages, self._timezone, self._files, self._accounts, self._own_settings, self._start_menu,
                self._services)

    def _packages(self) -> Step:
        listed = self.system.answer("dpkg-query", "-W", "-f", "${Package} ${db:Status-Status}\n")
        installed = {line.split()[0] for line in listed.splitlines() if line.endswith(" installed")}
        wanted = list(_PACKAGES)
        try:
            browser.find(self.settings.browser, self.paths)
        except SettingsError:
            wanted.append(("chromium", "chromium-browser"))
        if any(_first_line(card) == "0x1002" for card in self.system.at("sys/class/drm").glob("card*/device/vendor")):
            wanted.append(("firmware-amd-graphics", "linux-firmware"))
        missing = [names for names in wanted if not installed & set(names)]

        def apply() -> None:
            self.system.run(*APT, "update", show=True)
            known = _available(self.system.run("apt-cache", "policy", *(name for names in missing for name in names)))
            chosen = [next((name for name in names if name in known), names[0]) for names in missing]
            self._remember(pakete=sorted({*self.record.get("pakete", []), *chosen}))
            self.system.run(*APT, "install", "--yes", "--no-install-recommends", *chosen, show=True)

        return Step("Pakete", [f"installieren: {', '.join(names[0] for names in missing)}"] if missing else [], apply)

    def _timezone(self) -> Step:
        try:
            current = os.readlink(self.system.at("etc/localtime")).partition("zoneinfo/")[2]
        except OSError:
            current = "Etc/UTC"

        def apply() -> None:
            self._remember(zeitzone=self.record.get("zeitzone", current))
            self.system.run("timedatectl", "set-timezone", TIMEZONE)

        return Step("Zeitzone", [f"{current} wird {TIMEZONE}"] if current != TIMEZONE else [], apply)

    def _wanted_files(self) -> dict[str, str]:
        """Pfad unter / und Inhalt aller Dateien, die der Kiosk braucht."""
        source = self.paths.root / "geraet" / "kiosk" / "dateien"
        files = {str(file.relative_to(source)): file.read_text(encoding="utf-8")
                 for file in sorted(source.rglob("*")) if file.is_file()}
        if not files:
            raise UserError(f"{source} fehlt oder ist leer. Die Installation ist unvollständig.")
        files[_FIREWALL] = firewall.rules(self.settings, ssh_in_house=not self.system.at(SSH_ONLY_REMOTE).exists())
        try:
            name = browser.find(self.settings.browser, self.paths).name
        except SettingsError:
            name = "Chromium"  # wird erst installiert
        for folder in policies.FOLDERS[name]:
            files[f"{folder}/{policies.FILE}"] = policies.policies(self.settings, load_server(self.paths))
        return files

    def _differing(self) -> dict[str, str]:
        """Dateien, an denen etwas zu tun ist: Pfad unter / und was."""
        found = {}
        for name, text in (wanted := self._wanted_files()).items():
            try:
                if self.system.at(name).read_text(encoding="utf-8", errors="replace") != text:
                    found[name] = "ändern"
            except FileNotFoundError:
                found[name] = "neu"
        # Was eine frühere Fassung angelegt hat und diese nicht mehr braucht.
        old = [name for name in self.record.get("dateien", []) if name not in wanted and self.system.at(name).exists()]
        return {**found, **dict.fromkeys(old, "löschen")}

    def _files(self) -> Step:
        differing = self._differing()

        def apply() -> None:
            wanted, record = self._wanted_files(), self.record
            folders = {str(folder) for name in wanted for folder in Path(name).parents if not self.system.at(folder).exists()}
            self._remember(dateien=sorted({*record.get("dateien", []), *wanted}),
                           ordner=sorted({*record.get("ordner", []), *folders}))
            for name, what in differing.items():
                if what == "löschen":
                    self.system.at(name).unlink()
                else:
                    self.system.at(name).parent.mkdir(mode=0o755, parents=True, exist_ok=True)
                    write_text(self.system.at(name), wanted[name], 0o644)
            self._remember(dateien=sorted(wanted))
            self.system.run("systemctl", "daemon-reload")
            self.system.run("udevadm", "control", "--reload")

        return Step("Dateien", [f"{what}: /{name}" for name, what in differing.items()], apply)

    def _accounts(self) -> Step:
        missing = [name for name in (DISPLAY_USER, SERVICE_USER) if not self.system.user(name)]
        changes = [f"anlegen: {' und '.join(missing)}, ohne Kennwort und ohne Rechte"] if missing else []
        if not missing and not self.system.in_group(SERVICE_USER, "dialout"):
            changes = [f"{SERVICE_USER} darf den CEC-Adapter benutzen (Gruppe dialout)"]
        return Step("Benutzer", changes, lambda: self.system.run("systemd-sysusers", str(self.system.at(_SYSUSERS))))

    def _own_settings(self) -> Step:
        files = (self.paths.device_ini, self.paths.server_ini, self.paths.secrets_ini)
        missing = [file.name for file in files if not file.exists()]
        secrets = load_secrets(self.paths)
        needs_password = self.settings.own_server and not secrets.admin_hash
        wrong = [] if missing else self._wrong_rights()
        changes = []
        if missing:
            changes.append(f"anlegen: {', '.join(missing)} in {SYSTEM_CONFIG}")
        elif not secrets.device_key:
            changes.append("Geräteschlüssel erzeugen")
        if needs_password:
            changes.append("Kennwort für die Verwaltung erzeugen")
        if wrong:
            changes.append(f"Rechte richtigstellen: {', '.join(wrong)}")

        def apply() -> None:
            prepare(self.paths)
            if needs_password:
                password = readable_password()
                set_secret(self.paths, "verwaltung_kennwort", server.hash_password(server.find_php(), password))
                self.password = password
            self.system.run("systemd-tmpfiles", "--create", str(self.system.at(_TMPFILES)))

        return Step("Einstellungen", changes, apply)

    def _wrong_rights(self) -> list[str]:
        """Vergleicht mit der Vorgabe für systemd-tmpfiles, das sie auch richtigstellt."""
        try:
            lines = self.system.at(_TMPFILES).read_text(encoding="utf-8").splitlines()
        except FileNotFoundError:
            return []
        wrong = []
        for _, name, mode, user, group, _ in (line.split() for line in lines if line and line[0] != "#"):
            try:
                fine = self.system.rights(name) == (int(mode, 8), user, group)
            except FileNotFoundError:
                fine = False
            if not fine:
                wrong.append(name)
        return wrong

    def _start_menu(self) -> Step:
        ours, menu = self.system.at(_GRUB), self.system.at(_GRUB_MENU)
        # Ohne GRUB, etwa mit systemd-boot, gibt es hier nichts einzustellen.
        old = menu.exists() and (_GRUB in self._differing() or menu.stat().st_mtime < ours.stat().st_mtime)
        return Step("Startmenü", ["neu schreiben: Start ohne Wartezeit und ohne Rückfragen"] if old else [],
                    lambda: self.system.run("update-grub", show=True))

    def _services(self) -> Step:
        wanted = [*_ALWAYS, *(_OWN_SERVER if self.settings.own_server else ())]
        states = self.system.units(*_ALWAYS, *_OWN_SERVER)
        on = [name for name in wanted if not states[name].enabled]
        off = [name for name in states if name not in wanted and states[name].enabled]
        again = [name for name in _READS if name not in off and states[name].active and self._changed_since(name, states[name].since)]
        changes = [f"{what}: {', '.join(names)}" for what, names in
                   (("einschalten", on), ("ausschalten", off), ("neu starten", again)) if names]

        def apply() -> None:
            if off:
                self.system.run("systemctl", "disable", "--now", *off)
            if on:
                # Beim ersten Mal beginnt alles gemeinsam mit dem Neustart. Läuft der Kiosk schon,
                # ist nur etwas dazugekommen, z. B. der Server, der bisher auf dem Webspace stand.
                self.system.run("systemctl", "enable", *(["--now"] if self.running() else []), *on)
            if again:
                self.system.run("systemctl", "restart", *again)

        return Step("Dienste", changes, apply)

    def _changed_since(self, unit: str, start: float) -> bool:
        """Hat sich seit dem Start des Dienstes etwas geändert, das er nur beim Start liest?"""
        differing = self._differing()
        names = [f"etc/systemd/system/{unit}", *(f"etc/{APP}/{name}" for name in _READS[unit])]
        files = [self.system.at(name) for name in names]
        # systemd nennt den Beginn nur auf die Sekunde genau.
        return any(name in differing for name in names) or any(
            int(file.stat().st_mtime) > start for file in files if file.exists())

    def refresh_firewall(self) -> None:
        """Nachdem sich geändert hat, von wo SSH erlaubt ist (remote.py)."""
        write_text(self.system.at(_FIREWALL), self._wanted_files()[_FIREWALL], 0o644)
        self.system.run("systemctl", "try-restart", "infoterminal-firewall.service")

    # Zurücknehmen ---------------------------------------------------------------------------

    def removal(self) -> list[Step]:
        """Dasselbe rückwärts. Der Ordner mit dem Merkzettel verschwindet zuletzt: So lässt sich
        auch ein abgebrochener Rückbau wiederholen."""
        record, system = self.record, self.system
        names = [name for name in record.get("dateien", []) if system.at(name).exists()]
        units = [Path(name).name for name in names if name.startswith("etc/systemd/system/infoterminal-")]
        users = [name for name in (DISPLAY_USER, SERVICE_USER) if system.user(name)]
        folders = [name for name in (f"/home/{DISPLAY_USER}", str(SYSTEM_DATA), str(SYSTEM_CONFIG)) if system.at(name).exists()]
        backup = f"/var/backups/{APP}-{datetime.now():%Y-%m-%d-%H%M%S}.tar.gz"
        packages = record.get("pakete", [])
        zone = record.get("zeitzone", TIMEZONE)

        def save() -> None:
            target = system.at(backup)
            target.parent.mkdir(parents=True, exist_ok=True)
            with os.fdopen(os.open(target, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600), "wb") as file, \
                    tarfile.open(fileobj=file, mode="w:gz") as archive:
                for name in (str(SYSTEM_CONFIG), str(SYSTEM_DATA)):
                    if name in folders:
                        archive.add(system.at(name), arcname=name.lstrip("/"))

        def delete_files() -> None:
            for name in names:
                system.at(name).unlink()
            for name in sorted(record.get("ordner", []), key=len, reverse=True):
                try:
                    system.at(name).rmdir()
                except OSError:
                    pass  # Inzwischen liegt dort auch etwas anderes, oder er ist schon weg.
            system.run("systemctl", "daemon-reload")
            system.run("udevadm", "control", "--reload")
            system.run("udevadm", "trigger", "--subsystem-match=input", "--action=change")

        def delete_users() -> None:
            for name in users:
                # Beendet auch, was in seiner Sitzung noch läuft, z. B. den Ton.
                if user := system.user(name):
                    system.answer("systemctl", "stop", f"user@{user.pw_uid}.service")
                system.run("userdel", name)

        steps = (
            ("Dienste", f"beenden und ausschalten: {', '.join(units)}", units,
             lambda: system.run("systemctl", "disable", "--now", *units)),
            ("Sicherung", f"Einstellungen und Daten nach {backup}", folders, save),
            ("Dateien", "\n".join(f"löschen: /{name}" for name in names), names, delete_files),
            ("Startmenü", "wieder wie vorher", _GRUB in names and system.at(_GRUB_MENU).exists(),
             lambda: system.run("update-grub", show=True)),
            ("Benutzer", f"löschen: {' und '.join(users)}", users, delete_users),
            ("Zeitzone", f"wieder {zone}", zone != TIMEZONE, lambda: system.run("timedatectl", "set-timezone", zone)),
            ("Pakete", f"entfernen: {', '.join(packages)}", packages,
             lambda: system.run(*APT, "autoremove", "--purge", "--yes", *packages, show=True)),
            ("Ordner", f"löschen: {', '.join(folders)}", folders,
             lambda: [shutil.rmtree(system.at(name)) for name in folders]),
        )
        return [Step(name, text.splitlines() if needed else [], apply) for name, text, needed, apply in steps]


def _first_line(path: Path) -> str:
    try:
        return path.read_text(encoding="ascii", errors="replace").strip()
    except OSError:
        return ""


def _available(answer: str) -> set[str]:
    """Pakete, die sich laut "apt-cache policy" installieren lassen."""
    found, name = set(), ""
    for line in answer.splitlines():
        if line and not line[0].isspace():
            name = line.rstrip(":")
        elif line.strip().startswith("Candidate:") and "(none)" not in line:
            found.add(name)
    return found


# Ablauf der beiden Befehle ----------------------------------------------------------------


def _show(steps: Iterable[Step]) -> None:
    for step in steps:
        first, *others = step.changes or ["in Ordnung"]
        say(f"  {step.name + ':':<15}{first}")
        for line in others:
            say(f"  {'':<15}{line}")


def _confirmed(question: str) -> bool:
    if not sys.stdin.isatty():
        raise UserError("Hier lässt sich nicht nachfragen. Ohne Rückfrage geht es mit --ja.")
    return input(f"\n{question} [j/N] ").strip().lower() in ("j", "ja")


def _warn_about_server(kiosk: Kiosk) -> None:
    """Was sonst erst auffiele, wenn das Gerät schon in der Halle steht."""
    base = kiosk.settings.base_url()
    if kiosk.settings.own_server:
        problems = server.settings_problems(kiosk.paths)
    else:
        problems = [] if server.health(base) else [f"Der Server {base} antwortet nicht."]
    for problem in filter(None, [*problems, server.key_problem(kiosk.paths, base), server.access_problem(kiosk.settings)]):
        say(f"\nAchtung: {problem}")


def set_up(paths: Paths, check: bool, unasked: bool) -> int:
    # Was ins System kommt, müssen auch andere Benutzer lesen können.
    os.umask(0o022)
    kiosk = Kiosk(paths)
    say(f"{TITLE} {VERSION}: Einrichtung als Kiosk\n")
    steps = [look() for look in kiosk.plan]
    _show(steps)
    for warning in kiosk.warnings:
        say(f"  Achtung: {warning}")
    if not any(step.changes for step in steps):
        say("\nAlles ist eingerichtet.")
        _warn_about_server(kiosk)
        return 0
    if check:
        return 1
    kiosk.refuse()
    if not unasked and not _confirmed("So einrichten?"):
        say("Nichts geändert.")
        return 1
    with only_once():
        first = not kiosk.running()
        for look in kiosk.plan:
            step = look()
            if step.changes:
                say(f"\n{step.name} …")
                step.apply()
    if kiosk.password:
        say(f"\nKennwort für die Verwaltung: {kiosk.password}\n"
            f"Es wird nur dieses eine Mal angezeigt. Ein neues setzt: sudo {COMMAND} kennwort")
    left = [step for step in (look() for look in kiosk.plan) if step.changes]
    if left:
        say("\nDas ist noch offen:")
        _show(left)
        return 1
    say("\nFertig. Jetzt neu starten: sudo reboot" if first else
        "\nFertig. Was erst beim Hochfahren zählt, gilt ab dem nächsten Neustart, spätestens heute Nacht.")
    _warn_about_server(kiosk)
    return 0


def remove(paths: Paths, unasked: bool) -> int:
    kiosk = Kiosk(paths)
    steps = [step for step in kiosk.removal() if step.changes]
    if not steps:
        say("Hier ist kein Kiosk eingerichtet.")
        return 0
    say(f"{TITLE} {VERSION}: Kiosk entfernen\n")
    _show(steps)
    if not unasked and not _confirmed("Alles zurücknehmen?"):
        say("Nichts geändert.")
        return 1
    with only_once():
        for step in steps:
            say(f"\n{step.name} …")
            step.apply()
    if kiosk.settings.remote_enabled:
        say(f"\nDie Fernwartung bleibt bestehen. Abschalten: sudo {COMMAND} fernwartung aus")
    say("\nFertig. Jetzt neu starten: sudo reboot")
    return 0
