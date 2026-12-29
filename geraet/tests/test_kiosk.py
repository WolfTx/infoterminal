import contextlib
import io
import json
import os
import re
import shutil
import tarfile
import time
import unittest
from pathlib import Path
from types import SimpleNamespace
from unittest import mock

from support import GERAET, PROJECT, FolderTest

from infoterminal import browser, firewall, kiosk, kiosk_display, network, policies, remote, server
from infoterminal.errors import UserError
from infoterminal.kiosk import SSH_ONLY_REMOTE, Kiosk
from infoterminal.settings import SettingsError, load_device, load_secrets, load_server, parse_ini, set_secret, with_value
from infoterminal.stopping import Stop
from infoterminal.system import CommandError, System, Unit

UNITS = {"infoterminal-firewall.service", "infoterminal-dienste.service", "infoterminal-anzeige.service",
         "infoterminal-neustart.timer"}
SERVER_UNITS = {"infoterminal-server.service", "infoterminal-auffrischen.service", "infoterminal-waechter.timer"}


class FakeSystem(System):
    """Ein frisch installierter Rechner in einem Ordner. Befehle wirken nur auf dieses Abbild."""

    def __init__(self, root: Path):
        self.root = root
        self.packages = {"libpam-systemd", "systemd-timesyncd", "openssh-server"}
        self.users: dict[str, SimpleNamespace] = {}
        self.groups: set[str] = set()
        self.owners: dict[str, tuple[int, str, str]] = {}
        self.enabled: set[str] = set()
        self.active: dict[str, float] = {}
        self.calls: list[str] = []
        self.failing = ""  # Anfang des Befehls, der scheitern soll
        self.answers: dict[str, str] = {}  # Antworten auf weitere Befehle
        for folder in ("etc/default/grub.d", "etc/ssh/sshd_config.d", "etc/pam.d", "etc/apt/apt.conf.d", "home", "var/lib", "boot/grub"):
            (root / folder).mkdir(parents=True)
        (root / "etc/localtime").symlink_to("/usr/share/zoneinfo/Etc/UTC")
        (root / "boot/grub/grub.cfg").write_text("frisch")

    def run(self, *command, show=False, feed=""):
        line = " ".join(command)
        if self.failing and line.startswith(self.failing):
            raise CommandError(f"{line} ist gescheitert")
        if command[0] in ("dpkg-query", "apt-cache"):  # nur nachgesehen
            return "".join(f"{name} installed\n" for name in self.packages) if command[0] == "dpkg-query" else \
                "".join(f"{name}:\n  Candidate: {'(none)' if name == 'chromium-browser' else '1.0'}\n" for name in command[2:])
        self.calls.append(line)
        names = [word for word in command[1:] if not word.startswith("-")]
        if command[0] == "apt-get":
            packages = set(names[2:])  # nach der Option -o und dem Unterbefehl
            self.packages = self.packages | packages if "install" in command else self.packages - packages
        elif command[0] == "timedatectl":
            (self.root / "etc/localtime").unlink()
            (self.root / "etc/localtime").symlink_to(f"/usr/share/zoneinfo/{command[-1]}")
        elif command[0] == "systemd-sysusers":
            for number, (name, home) in enumerate(re.findall(r'^u (\w+) .*?(/\S+)', Path(command[1]).read_text(), re.MULTILINE)):
                self.users.setdefault(name, SimpleNamespace(pw_uid=980 + number, pw_gid=980 + number, pw_dir=home, pw_shell="/usr/sbin/nologin"))
            self.groups.add("infoterminal in dialout")
        elif command[0] == "systemd-tmpfiles":
            for line in Path(command[2]).read_text().splitlines():
                if line[0] != "#":
                    kind, name, mode, user, group, _ = line.split()
                    self.at(name).mkdir(exist_ok=True) if kind == "d" else None
                    self.owners[name] = (int(mode, 8), user, group)
        elif command[0] == "userdel":
            del self.users[command[1]]
        elif command[0] == "update-grub":
            (self.root / "boot/grub/grub.cfg").write_text("neu geschrieben")
        elif command[0] == "systemctl" and command[1] in ("enable", "disable"):
            self.enabled = self.enabled | set(names[1:]) if command[1] == "enable" else self.enabled - set(names[1:])
            for name in names[1:] if "--now" in command else ():
                self.active.pop(name, None) if command[1] == "disable" else self.active.update({name: time.time()})
        elif command[0] == "systemctl" and command[1].endswith("restart"):
            self.active.update(dict.fromkeys(names[1:], time.time()))
        return next((text for start, text in self.answers.items() if line.startswith(start)), "")

    def reboot(self) -> None:
        self.active = dict.fromkeys(self.enabled, time.time())

    def pass_time(self) -> None:
        """Alles liegt danach eine Minute länger zurück."""
        self.active = {name: since - 60 for name, since in self.active.items()}
        for path in self.root.rglob("*"):
            if path.is_file() and not path.is_symlink():
                os.utime(path, (path.stat().st_atime, path.stat().st_mtime - 60))

    def units(self, *names):
        return {name: Unit(name in self.enabled, name in self.active, self.active.get(name, 0.0)) for name in names}

    def user(self, name):
        return self.users.get(name)

    def in_group(self, name, group):
        return f"{name} in {group}" in self.groups

    def rights(self, name):
        if not self.at(name).exists():
            raise FileNotFoundError(name)
        return self.owners.get(name, (0o600, "root", "root"))

    def contents(self) -> dict[str, str]:
        return {str(path.relative_to(self.root)): "" if path.is_dir() else os.readlink(path) if path.is_symlink() else path.read_text()
                for path in self.root.rglob("*") if "backups" not in path.parts}


class KioskTest(FolderTest):
    def setUp(self):
        super().setUp()
        shutil.copytree(GERAET / "kiosk", self.paths.root / "geraet/kiosk")
        self.system = FakeSystem(self.folder / "rechner")
        self.kiosk = Kiosk(self.paths, self.system)
        found = browser.Browser("Chromium", ("chromium",), self.folder / "profil")

        def find(*_):
            if "chromium" not in self.system.packages:
                raise SettingsError("Kein passender Browser gefunden.")
            return found

        for patch in (mock.patch.object(browser, "find", find), mock.patch.object(server, "find_php"),
                      mock.patch.object(server, "health", lambda _: server.Health("0.1.0", "")),
                      mock.patch.object(server, "refuses", lambda *_: False),
                      mock.patch.object(server, "access_problem", lambda _: ""),
                      mock.patch.object(server, "hash_password", lambda php, password: f"hash von {password}"),
                      mock.patch.object(kiosk, "System", lambda: self.system), mock.patch.object(Kiosk, "refuse"),
                      mock.patch.object(kiosk, "only_once", contextlib.nullcontext)):
            patch.start()
            self.addCleanup(patch.stop)

    def call(self, command, *arguments) -> tuple[int, str]:
        with contextlib.redirect_stdout(io.StringIO()) as output:
            code = command(*arguments)
        return code, output.getvalue()

    def set_up(self, check=False) -> tuple[int, str]:
        return self.call(kiosk.set_up, self.paths, check, True)

    def remove(self) -> tuple[int, str]:
        return self.call(kiosk.remove, self.paths, True)

    def device_ini(self, text: str) -> None:
        """Von Hand geändert, nachdem alles eine Weile lief."""
        self.system.pass_time()
        self.kiosk.paths.device_ini.write_text(text)


class SetUpTest(KioskTest):
    def test_a_second_run_changes_nothing(self):
        before = self.system.contents()
        code, text = self.set_up(check=True)
        self.assertEqual((code, self.system.calls, self.system.contents()), (1, [], before))
        self.assertIn("installieren: cage", text)
        code, text = self.set_up()
        self.assertEqual(code, 0, text)
        self.assertIn("sudo reboot", text)
        password = re.search(r"Kennwort für die Verwaltung: (\S+)", text)[1]
        self.assertEqual(load_secrets(self.kiosk.paths).admin_hash, f"hash von {password}")
        self.assertEqual(self.system.enabled, UNITS | SERVER_UNITS)
        self.assertEqual(self.system.active, {}, "beginnt erst mit dem Neustart")
        self.system.reboot()
        before, self.system.calls = self.system.contents(), []
        for check in (False, True):
            code, text = self.set_up(check)
            self.assertEqual((code, self.system.calls, self.system.contents()), (0, [], before))
            self.assertIn("Alles ist eingerichtet.", text)

    def test_removing_restores_the_former_state(self):
        before, packages = self.system.contents(), set(self.system.packages)
        self.set_up()
        self.system.reboot()
        code, text = self.remove()
        self.assertEqual(code, 0, text)
        after = self.system.contents()
        self.assertEqual(after.pop("boot/grub/grub.cfg"), "neu geschrieben")
        del before["boot/grub/grub.cfg"]
        self.assertEqual(after, before)
        self.assertEqual((self.system.packages, self.system.users), (packages, {}))
        self.assertEqual((self.system.enabled, self.system.active), (set(), {}))
        (backup,) = (self.system.root / "var/backups").iterdir()
        self.assertEqual(backup.stat().st_mode & 0o777, 0o600)
        with tarfile.open(backup) as archive:
            self.assertIn("etc/infoterminal/geheim.ini", archive.getnames())
        self.assertIn("kein Kiosk", self.remove()[1])

    def test_interruptions(self):
        """Egal, woran es scheitert: Ein weiterer Versuch vollendet das Begonnene, in beide Richtungen."""
        before = self.system.contents()
        for command in ("apt-get -q -o DPkg::Lock::Timeout=600 install", "timedatectl", "systemctl daemon-reload", "systemd-sysusers",
                        "systemd-tmpfiles", "update-grub", "systemctl enable"):
            with self.subTest(command):
                self.system.failing = command
                with self.assertRaises(CommandError):
                    self.set_up()
                self.system.failing = ""
                self.remove()
                self.system.failing = command
                with self.assertRaises(CommandError):
                    self.set_up()
                self.system.failing = ""
                self.assertEqual(self.set_up()[0], 0)
                self.assertEqual(self.system.enabled, UNITS | SERVER_UNITS)
                self.remove()
        for command in ("systemctl disable", "systemctl daemon-reload", "update-grub", "userdel infoterminal", "apt-get"):
            with self.subTest(f"zurück: {command}"):
                self.set_up()
                self.system.failing = command
                with self.assertRaises(CommandError):
                    self.remove()
                self.system.failing = ""
                self.assertEqual(self.remove()[0], 0)
                self.assertEqual(set(self.system.contents()), set(before))
                self.assertEqual((self.system.users, self.system.enabled), ({}, set()))

    def test_changed_settings(self):
        self.set_up()
        self.system.reboot()
        self.system.calls = []
        self.device_ini("[anzeige]\nim_hausnetz = nein\n")
        self.assertIn("firewall.nft", self.set_up(check=True)[1])
        self.assertEqual(self.set_up()[0], 0)
        self.assertNotIn("8085", (self.system.root / "etc/infoterminal/firewall.nft").read_text())
        self.assertEqual({name for name, since in self.system.active.items() if time.time() - since < 30},
                         {"infoterminal-server.service", "infoterminal-dienste.service", "infoterminal-anzeige.service",
                          "infoterminal-firewall.service"})
        # Der Server zieht auf den Webspace um und wieder zurück.
        for address, units in (("https://beispiel.it", UNITS), ("", UNITS | SERVER_UNITS)):
            self.device_ini(f'[anzeige]\nadresse = "{address}"\n')
            self.assertEqual(self.set_up()[0], 0)
            self.assertEqual(self.system.enabled, units)
            self.assertEqual(set(self.system.active), units, "läuft der Kiosk, gilt es sofort")
            self.assertEqual(self.set_up(check=True)[0], 0)

    def test_a_new_device_key_reaches_everything_that_uses_it(self):
        self.set_up()
        self.system.reboot()
        self.system.pass_time()
        set_secret(self.kiosk.paths, "geraeteschluessel", "ab" * 32)
        self.assertEqual(self.set_up()[0], 0)
        self.assertEqual({name for name, since in self.system.active.items() if time.time() - since < 30},
                         {"infoterminal-dienste.service", "infoterminal-anzeige.service"})

    @unittest.skipUnless(shutil.which("php"), "PHP fehlt")
    def test_trouble_with_the_server_is_named_at_the_end(self):
        (self.paths.root / "server/privat").symlink_to(PROJECT / "server/privat")
        server.find_php.return_value.path = shutil.which("php")
        self.assertNotIn("Achtung", self.set_up()[1])
        self.system.reboot()
        self.kiosk.paths.server_ini.write_text("[fernsehen]\naktief = nein\n")
        self.assertTrue(self.set_up()[1].endswith(
            '\nAlles ist eingerichtet.\n\nAchtung: server.ini: Schlüssel "aktief" im Abschnitt [fernsehen] ist unbekannt\n'))
        # Der Server steht auf dem Webspace und hat einen anderen Schlüssel, oder er antwortet gar nicht.
        self.device_ini('[anzeige]\nadresse = "https://beispiel.it"\n')
        with mock.patch.object(server, "refuses", lambda *_: True):
            changed, again = self.set_up()[1], self.set_up()[1]
        for text in (changed, again):
            self.assertRegex(text, r"\n\nAchtung: Gerät und Server haben verschiedene Geräteschlüssel\..*\n$")
            self.assertIn(str(self.kiosk.paths.secrets_ini), text)
            self.assertNotIn("aktief", text, "die server.ini auf dem Gerät gilt dann nicht")
        with mock.patch.object(server, "health", lambda _: None):
            self.assertTrue(self.set_up()[1].endswith("\nAchtung: Der Server https://beispiel.it antwortet nicht.\n"))

    def test_repairs(self):
        self.set_up()
        self.system.reboot()
        rules = self.system.root / "etc/udev/rules.d/90-infoterminal.rules"
        rules.write_text("verstellt")
        self.system.owners["/etc/infoterminal/geheim.ini"] = (0o644, "root", "root")
        self.system.groups.clear()
        text = self.set_up(check=True)[1]
        for part in ("ändern: /etc/udev", "Gruppe dialout", "Rechte richtigstellen: /etc/infoterminal/geheim.ini"):
            self.assertIn(part, text)
        self.assertEqual(self.set_up()[0], 0)
        self.assertNotEqual(rules.read_text(), "verstellt")

    def test_a_file_of_a_former_version_disappears(self):
        self.set_up()
        source = self.paths.root / "geraet/kiosk/dateien/etc/sysctl.d/90-infoterminal.conf"
        source.unlink()
        self.assertIn("löschen: /etc/sysctl.d/90-infoterminal.conf", self.set_up()[1])
        self.assertFalse((self.system.root / "etc/sysctl.d/90-infoterminal.conf").exists())
        self.assertNotIn("etc/sysctl.d/90-infoterminal.conf", self.kiosk.record["dateien"])

    def test_graphics_firmware_and_browser_are_only_added_if_needed(self):
        self.system.packages.add("chromium")
        card = self.system.root / "sys/class/drm/card1/device"
        card.mkdir(parents=True)
        (card / "vendor").write_text("0x1002\n")
        self.set_up()
        self.assertIn("firmware-amd-graphics", self.kiosk.record["pakete"])
        self.assertNotIn("chromium", self.kiosk.record["pakete"], "war schon da und bleibt beim Entfernen")


class RefuseTest(FolderTest):
    def test_not_on_a_computer_somebody_works_with(self):
        system = FakeSystem(self.folder / "rechner")
        with self.assertRaisesRegex(UserError, "installierten Paket"):
            Kiosk(self.paths, system).refuse()
        with mock.patch.object(kiosk, "INSTALLED", self.paths.root), mock.patch.object(kiosk.shutil, "which", lambda name: name), \
                mock.patch.object(kiosk.Path, "is_dir", lambda path: True):
            Kiosk(self.paths, system).refuse()
            system.active["display-manager.service"] = 1.0
            with self.assertRaisesRegex(UserError, "Arbeitsoberfläche"):
                Kiosk(self.paths, system).refuse()
            system.active.clear()
            system.users["kiosk"] = SimpleNamespace(pw_shell="/bin/bash")
            with self.assertRaisesRegex(UserError, "Den Benutzer kiosk gibt es schon"):
                Kiosk(self.paths, system).refuse()


class RulesTest(FolderTest):
    def test_firewall(self):
        def ports(text: str, ssh: bool = False) -> set[str]:
            lines = firewall.rules(self.configure(text), ssh_in_house=ssh).splitlines()
            return {re.sub(r"^\t+(?:ip6? saddr \{[^}]*\}|iifname) |accept$|\s+$", "", line).strip() for line in lines if "dport" in line}

        always = {"ip6 saddr fe80::/10 udp dport 546", '"wartung" tcp dport 22'}
        demo = {"tcp dport 8085", '"wl*" udp dport { 53, 67 }', '"wl*" tcp dport 53'}
        self.assertEqual(ports(""), always | demo)
        self.assertEqual(ports("", ssh=True), always | demo | {"tcp dport 22"})
        self.assertEqual(ports("[anzeige]\nim_hausnetz = nein\n"), always)
        self.assertEqual(ports("im_hausnetz = ja\nadresse = https://beispiel.it\n"), always)

    def test_policies(self):
        settings = self.configure()
        self.paths.server_ini.write_text("[fernsehen]\naktiv = ja\n")
        values = json.loads(policies.policies(settings, load_server(self.paths)))
        self.assertEqual(values["URLAllowlist"], ["http://127.0.0.1:8085/terminal", "https://sender.example/live/"])
        self.assertIn("*", values["URLBlocklist"])
        settings = self.configure('[anzeige]\nadresse = "https://beispiel.it/anzeige?zugang=abcd-efgh"\n')
        self.paths.server_ini.write_text("[fernsehen]\naktiv = nein\n")
        self.assertEqual(json.loads(policies.policies(settings, load_server(self.paths)))["URLAllowlist"], ["https://beispiel.it/anzeige"])

    def test_every_unit_names_programs_that_exist_in_the_package(self):
        text = "\n".join(path.read_text() for path in (GERAET / "kiosk/dateien/etc/systemd/system").glob("infoterminal-*"))
        for script in re.findall(r"/usr/share/infoterminal/dist/(\S+\.php)", text):
            self.assertTrue((PROJECT / "server" / script).is_file(), script)

    def test_a_value_in_a_section(self):
        changed = with_value("[anzeige]\nport = 1\n; aktiv\n[Fernwartung] ; hier\naktiv = nein ; noch\n[webcam]\naktiv = ja\n", "aktiv", "ja", "fernwartung")
        self.assertEqual(parse_ini(changed)[0], {"anzeige": {"port": "1"}, "fernwartung": {"aktiv": "ja"}, "webcam": {"aktiv": "ja"}})
        self.assertEqual(with_value(changed, "aktiv", "ja", "fernwartung"), changed)
        self.assertEqual(parse_ini(with_value("[webcam]\naktiv = ja", "aktiv", "ja", "fernwartung"))[0],
                         {"webcam": {"aktiv": "ja"}, "fernwartung": {"aktiv": "ja"}})


class DisplayTest(FolderTest):
    """Was vor jedem Start der Anzeige geschieht."""

    def test_the_browser_only_gets_what_it_needs(self):
        etc, data = self.folder / "etc", self.folder / "var"
        etc.mkdir()
        (etc / "geheim.ini").write_text('geraeteschluessel = "abc"\nwebcam_kennwort = "ganzgeheim"\nverwaltung_kennwort = "hash"\n')
        (etc / "geraet.ini").write_text("[anzeige]\nzoll = 65\n")
        self.paths.config.mkdir()
        with mock.patch.multiple(kiosk_display, SYSTEM_CONFIG=etc, SYSTEM_DATA=data, _hold_console=mock.DEFAULT):
            kiosk_display.prepare_display(self.paths)
            kiosk_display.prepare_display(self.paths)  # nach einem Absturz liegt alles noch da
        self.assertEqual(self.paths.secrets_ini.read_text(), 'geraeteschluessel = "abc"\n')
        self.assertEqual(load_device(self.paths)[0].inches, 65)

    def test_the_pointer_is_a_transparent_dot(self):
        umask = os.umask(0o077)
        try:
            kiosk_display._hide_pointer(self.folder / "zeiger")
        finally:
            os.umask(umask)
        for theme, name in (("default", "left_ptr"), ("Adwaita", "pointer")):
            file = self.folder / "zeiger" / theme / "cursors" / name
            self.assertEqual(file.stat().st_mode & 0o777, 0o644, "der Benutzer der Anzeige muss ihn lesen können")
            # Kopf, ein Verzeichniseintrag, ein Bild von einem Bildpunkt: vier Nullen für Farbe und Deckkraft
            self.assertEqual((file.read_bytes()[:4], file.stat().st_size, file.read_bytes()[-4:]), (b"Xcur", 68, bytes(4)))

    def test_waiting_for_the_network_to_settle(self):
        begin = time.monotonic()
        moments = iter(["", "", "10.0.0.5"])
        with mock.patch.object(network, "_all_addresses", lambda: next(moments, "10.0.0.5")):
            network.settle(Stop(), quiet=0.8, limit=5)
        self.assertTrue(1.4 <= time.monotonic() - begin < 2.4, "die Ruhe zählt ab der letzten Änderung")
        begin = time.monotonic()
        with mock.patch.object(network, "_all_addresses", lambda: str(time.monotonic())):
            network.settle(Stop(), quiet=0.5, limit=1)
        self.assertTrue(1 <= time.monotonic() - begin < 2, "ein unruhiges Netz hält den Start nicht auf")


class RemoteTest(KioskTest):
    def setUp(self):
        super().setUp()
        self.set_up()
        self.system.reboot()
        self.system.packages.add("wireguard-tools")
        self.system.answers = {"wg genkey": "privat\n", "wg pubkey": "öffentlich\n"}
        self.remote = remote.Remote(self.paths, self.system)
        self.config = self.system.root / "etc/wireguard/wartung.conf"
        self.restriction = self.system.root / SSH_ONLY_REMOTE
        self.rules = self.system.root / "etc/infoterminal/firewall.nft"
        self.login = []
        for patch in (mock.patch.object(remote, "only_once", contextlib.nullcontext), mock.patch.object(remote, "PATIENCE", 0),
                      mock.patch.object(remote, "ssh_connection", lambda: self.login)):
            patch.start()
            self.addCleanup(patch.stop)

    def fill_in(self) -> None:
        self.call(self.remote.advance)
        self.config.write_text(self.config.read_text().replace(remote.OPEN, "ausgefüllt"))

    def answer(self) -> None:
        """Die Gegenstelle meldet sich."""
        address = json.dumps([{"addr_info": [{"local": "10.77.0.2", "scope": "global"}, {"local": "fe80::1", "scope": "link"}]}])
        self.system.answers |= {"wg show wartung latest-handshakes": f"abc\t{int(time.time()) - 5}\n", "ip -j address": address}

    def test_template_first(self):
        code, text = self.call(self.remote.advance)
        self.assertEqual(code, 0)
        self.assertIn("öffentlich", text)
        self.assertIn("ausfüllen", text)
        self.assertEqual((self.system.root / "etc/wireguard/wartung.key").stat().st_mode & 0o777, 0o600)
        self.assertNotIn("privat\n", self.config.read_text())
        self.assertNotIn(remote.UNIT, self.system.enabled)
        self.assertEqual(self.call(self.remote.status), (0, "Die Fernwartung ist aus.\n"))

    def test_nobody_gets_locked_out(self):
        self.fill_in()
        code, text = self.call(self.remote.advance)
        self.assertEqual(code, 1, "keine Antwort der Gegenstelle")
        self.assertIn(remote.UNIT, self.system.enabled)
        self.answer()
        sshd = "Accepted password for wartung from 10.77.0.1 port 5000 ssh2\nAccepted publickey for wartung from 10.77.0.1 port 5001 ssh2: x\n"
        self.system.answers["journalctl -b -o cat --no-pager -t sshd"] = sshd
        for self.login, part in (([], "von der Gegenstelle aus"), (["192.168.1.5", "5001", "192.168.1.2", "22"], "von der Gegenstelle aus"),
                                 (["10.77.0.1", "5000", "10.77.0.2", "22"], "aber mit Kennwort")):
            code, text = self.call(self.remote.advance)
            self.assertEqual(code, 0)
            self.assertIn(part, text)
            self.assertFalse(self.restriction.exists())
            self.assertIn("SSH aus dem Hausnetz", self.rules.read_text())
        self.login = ["10.77.0.1", "5001", "10.77.0.2", "22"]
        self.system.failing = "sshd -t"
        with self.assertRaises(CommandError):
            self.call(self.remote.advance)
        self.assertFalse(self.restriction.exists(), "lieber offen als halb verschlossen")
        self.assertIn("SSH aus dem Hausnetz", self.rules.read_text())
        self.system.failing = ""
        self.assertIn("der einzige Weg", self.call(self.remote.advance)[1])
        self.assertIn("PasswordAuthentication no", self.restriction.read_text())
        self.assertNotIn("SSH aus dem Hausnetz", self.rules.read_text())
        self.assertIn("nur mit Schlüssel", self.call(self.remote.status)[1])
        self.assertEqual(self.set_up(check=True)[0], 0, "die Einrichtung macht SSH nicht wieder auf")

        code, _ = self.call(self.remote.switch_off)
        self.assertEqual(code, 0)
        self.assertFalse(self.restriction.exists())
        self.assertIn("SSH aus dem Hausnetz", self.rules.read_text())
        self.assertNotIn(remote.UNIT, self.system.enabled)
        self.assertEqual(self.set_up(check=True)[0], 0)

    def test_needs_a_kiosk(self):
        self.remove()
        with self.assertRaisesRegex(UserError, "Erst den Kiosk"):
            remote.Remote(self.paths, self.system).advance()


del KioskTest  # nur gemeinsame Grundlage
