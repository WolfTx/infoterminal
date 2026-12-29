import json
import re
import shutil
import subprocess
import unittest
from datetime import time

from support import PROJECT, FolderTest

from infoterminal import settings
from infoterminal.settings import SettingsError, load_device, load_secrets, parse_ini, prepare, set_secret

SAMPLE = """\ufeffohne_abschnitt = "x"
; Kommentar
# auch einer
[ Anzeige ]   ; Zusatz
port = 8090 ; nicht 8085
adresse = "http://haus/a;b#c"   # Kommentar
browser='/opt/mein browser'
webcam = http://k/bild.jpg?a=1;b=2
Zoll=65
leer =
nur_kommentar = ; nichts
offen = "ohne Ende
Unsinn
[kaputt
[webcam]
benutzer = "müller"
"""


class IniTest(unittest.TestCase):
    def test_reads_values_comments_and_broken_lines(self):
        values, broken = parse_ini(SAMPLE)
        self.assertEqual(values[""], {"ohne_abschnitt": "x"})
        self.assertEqual(values["anzeige"], {
            "port": "8090", "adresse": "http://haus/a;b#c", "browser": "/opt/mein browser",
            "webcam": "http://k/bild.jpg?a=1;b=2", "zoll": "65", "leer": "", "nur_kommentar": ""})
        self.assertEqual(values["webcam"], {"benutzer": "müller"})
        self.assertEqual(broken, [12, 13, 14])

    def test_reads_like_the_server(self):
        """Gerät und Server lesen dieselben Dateien; ein Unterschied fiele sonst erst im Hotel auf."""
        source = PROJECT / "server/privat/src/IniFile.php"
        if not shutil.which("php") or not source.is_file():
            self.skipTest("PHP oder der Server fehlt")
        code = ('require $argv[1]; $ini = Infoterminal\\IniFile::parse(stream_get_contents(STDIN), "x"); '
                "echo json_encode([$ini->values, count($ini->problems)]);")
        answer = subprocess.run(["php", "-r", code, str(source)], input=SAMPLE, capture_output=True, text=True, timeout=20)
        values, broken = parse_ini(SAMPLE)
        self.assertEqual(json.loads(answer.stdout), [values, len(broken)], answer.stderr)


class ConvertTest(unittest.TestCase):
    def test_values(self):
        self.assertEqual(settings.to_time("6.30"), time(6, 30))
        self.assertEqual(settings.to_time("24:00"), time(0, 0))
        self.assertIsNone(settings.to_time(" "))
        self.assertEqual(settings.to_inches('65"'), 65)
        self.assertEqual(settings.to_inches("31,5 Zoll"), 31.5)
        self.assertIsNone(settings.to_inches("auto"))
        self.assertTrue(settings.to_bool("Ja"))
        self.assertFalse(settings.to_bool("aus"))

    def test_nonsense_is_refused(self):
        for convert, text in ((settings.to_time, "25:00"), (settings.to_time, "24:30"), (settings.to_inches, "3"),
                              (settings.to_bool, "vielleicht"), (settings.to_number(1, 9), "10"),
                              (settings.to_number(1, 9), "-1"), (settings.to_url, "ftp://x"),
                              (settings.to_url, "http://u:k@kamera/"), (settings.to_choice("a", "b"), "c")):
            with self.subTest(text=text), self.assertRaises(ValueError):
                convert(text)


class DeviceTest(FolderTest):
    def test_defaults_come_from_the_template(self):
        device, warnings = load_device(self.paths)
        self.assertEqual(warnings, [])
        self.assertTrue(device.own_server)
        self.assertEqual((device.port, device.in_lan, device.inches), (8085, True, None))
        self.assertEqual((device.tv_on, device.tv_off), (time(6, 30), time(23, 0)))
        self.assertEqual(device.terminal_url(8111), "http://127.0.0.1:8111/terminal")

    def test_wrong_values_fall_back_and_are_reported(self):
        prepare(self.paths)
        self.paths.device_ini.write_text("[anzeige]\nport = 80\nzol = 65\n[fernseher]\nein = morgens\nkaputt\n")
        device, warnings = load_device(self.paths)
        self.assertEqual((device.port, device.tv_on), (8085, time(6, 30)))
        self.assertEqual(len(warnings), 4)
        text = "\n".join(warnings)
        for part in ("Zeile 6", "zol gibt es nicht", "port = '80'", "ein = 'morgens'"):
            self.assertIn(part, text)

    def test_remote_address(self):
        device = self.configure('[anzeige]\nadresse = "https://beispiel.it/terminal/"\n')
        self.assertFalse(device.own_server)
        self.assertEqual(device.terminal_url(), "https://beispiel.it/terminal")
        self.assertEqual(device.base_url(), "https://beispiel.it")

    def test_remote_address_with_access_code(self):
        for path in ("/terminal", "/", ""):
            with self.subTest(path):
                self.paths.device_ini.unlink(missing_ok=True)
                device = self.configure(f'[anzeige]\nadresse = "https://beispiel.it{path}?zugang=abcd-efgh"\n')
                self.assertEqual(device.terminal_url(), "https://beispiel.it/terminal?zugang=abcd-efgh")
                self.assertEqual((device.base_url(), device.access_code), ("https://beispiel.it", "abcd-efgh"))
        self.paths.device_ini.unlink()
        for text in ("", '[anzeige]\nadresse = "https://beispiel.it/"\n'):
            self.assertEqual(self.configure(text).access_code, "")

    def test_warnings_keep_codes_and_passwords(self):
        prepare(self.paths)
        self.paths.device_ini.write_text(
            "[anzeige]\nadresse = beispiel.it/terminal?zugang=abcd-efgh\n[webcam]\nadresse = http://ich:geheim-1@kamera/bild.jpg\n")
        device, warnings = load_device(self.paths)
        self.assertEqual((device.address, device.camera_url), ("", ""))
        self.assertEqual(warnings, [
            "geraet.ini: [anzeige] adresse: erwartet wird eine Adresse, die mit http:// oder https:// beginnt. Es gilt der Standardwert.",
            "geraet.ini: [webcam] adresse: Benutzer und Kennwort gehören nicht in die Adresse. Es gilt der Standardwert."])

    def test_missing_template_is_explained(self):
        self.paths.device_template.unlink()
        with self.assertRaisesRegex(SettingsError, "Installation ist unvollständig"):
            load_device(self.paths)


class SecretsTest(FolderTest):
    def test_first_start_creates_private_files(self):
        self.assertEqual(len(prepare(self.paths)), 3)
        key = load_secrets(self.paths).device_key
        self.assertRegex(key, r"^[0-9a-f]{64}$")
        for path, mode in ((self.paths.secrets_ini, 0o600), (self.paths.device_ini, 0o600),
                           (self.paths.config, 0o700), (self.paths.data, 0o700)):
            self.assertEqual(path.stat().st_mode & 0o777, mode, path)
        self.assertEqual(prepare(self.paths), [])
        self.assertEqual(load_secrets(self.paths).device_key, key, "der Schlüssel bleibt")

    def test_change_keeps_everything_else(self):
        prepare(self.paths)
        self.paths.secrets_ini.chmod(0o640)
        before = self.paths.secrets_ini.read_text()
        set_secret(self.paths, "verwaltung_kennwort", "$2y$12$a/b.c")
        self.assertEqual(load_secrets(self.paths).admin_hash, "$2y$12$a/b.c")
        self.assertEqual(self.paths.secrets_ini.stat().st_mode & 0o777, 0o640)
        after = self.paths.secrets_ini.read_text()
        self.assertEqual(re.sub(r"(verwaltung_kennwort = ).*", r'\1""', after), before)

    def test_a_mistyped_key_is_kept_and_reported(self):
        prepare(self.paths)
        self.assertEqual(load_secrets(self.paths).problem, "")
        set_secret(self.paths, "geraeteschluessel", "a" * 63)
        prepare(self.paths)
        self.assertEqual(load_secrets(self.paths).device_key, "a" * 63)
        self.assertIn("64 Hex-Zeichen", load_secrets(self.paths).problem)

    def test_unwritable_folder_is_explained(self):
        self.folder.joinpath("konfig").write_text("eine Datei, kein Ordner")
        with self.assertRaisesRegex(SettingsError, "lassen sich nicht anlegen"):
            prepare(self.paths)

    def test_password_can_be_typed(self):
        self.assertRegex(settings.readable_password(), r"^([a-hj-km-np-z2-9]{4}-){2}[a-hj-km-np-z2-9]{4}$")


if __name__ == "__main__":
    unittest.main()
