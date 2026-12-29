import os
import shutil
import unittest
from pathlib import Path
from unittest import mock

from support import FAKES, FolderTest

from infoterminal import browser
from infoterminal.settings import SettingsError


class FindTest(FolderTest):
    def setUp(self):
        super().setUp()
        self.programs = self.folder / "bin"
        self.programs.mkdir()
        os.environ["PATH"] = str(self.programs)

    def program(self, name: str, text: str = "#!/bin/sh\n") -> Path:
        path = self.programs / name
        path.write_text(text)
        path.chmod(0o755)
        return path

    def test_first_known_browser_with_own_profile(self):
        self.program("google-chrome")
        path = self.program("chromium")
        (self.programs / "chromium-browser").symlink_to(path)
        found = browser.find("auto", self.paths)
        self.assertEqual((found.name, found.command), ("Chromium", (str(path),)))
        self.assertEqual(found.profile, self.paths.data / "browser")
        self.assertEqual([each.name for each in browser.find_all(self.paths)], ["Chromium", "Google Chrome"])

    def test_wanted_program(self):
        path = self.program("mein-chromium")
        self.assertEqual(browser.find(str(path), self.paths).command, (str(path),))
        with self.assertRaisesRegex(SettingsError, "nicht da"):
            browser.find("gibtsnicht", self.paths)

    def test_nothing_found_says_what_to_install(self):
        with self.assertRaisesRegex(SettingsError, "apt install chromium"):
            browser.find("auto", self.paths)

    def test_snap_gets_a_profile_it_may_read(self):
        """Unter Ubuntu ist chromium-browser ein Skript, das den Snap startet."""
        self.program("chromium-browser", '#!/bin/sh\nif ! [ -x /snap/bin/chromium ]; then exit 1; fi\n'
                                         'exec /snap/bin/chromium "$@"\n')
        real = os.access
        with mock.patch("os.access", lambda path, mode: path == "/snap/bin/chromium" or real(path, mode)):
            found = browser.find("auto", self.paths)
        self.assertEqual(found.kind, "snap")
        self.assertEqual(found.profile, Path.home() / "snap/chromium/common/infoterminal")

    def test_snap_is_recognised_behind_old_and_new_snapd(self):
        """In /snap/bin zeigt jeder Name auf snap, und snap zeigt seit 2.78 weiter auf snapd."""
        self.program("snapd")
        link, snap = self.programs / "chromium", self.programs / "snap"
        link.symlink_to(snap)
        real = os.access
        for age, prepare in (("neu", lambda: snap.symlink_to(self.programs / "snapd")), ("alt", lambda: self.program("snap"))):
            with self.subTest(age), mock.patch("os.access", lambda path, mode: path == "/snap/bin/chromium" or real(path, mode)):
                prepare()
                found = browser.find("auto", self.paths)
                self.assertEqual(found.kind, "snap")
                self.assertEqual(found.profile, Path.home() / "snap/chromium/common/infoterminal")
                snap.unlink()

    def test_script_without_installed_snap_does_not_count(self):
        self.program("chromium-browser", '#!/bin/sh\nexec /snap/bin/chromium "$@"\n')
        real = os.access
        with mock.patch("os.access", lambda path, mode: not str(path).startswith("/snap/") and real(path, mode)):
            self.assertEqual(browser.find_all(self.paths), [])

    def test_flatpak(self):
        self.program("flatpak")
        exported = Path.home() / ".local/share/flatpak/exports/bin/org.chromium.Chromium"
        exported.parent.mkdir(parents=True)
        exported.touch()
        found = browser.find("auto", self.paths)
        self.assertEqual(found.command, ("flatpak", "run", "--die-with-parent", "org.chromium.Chromium"))
        self.assertIn(".var/app/org.chromium.Chromium", str(found.profile))

    def test_version(self):
        shutil.copy(FAKES / "browser", self.programs / "chromium")
        os.environ["PATH"] += ":" + self.environment["PATH"]
        self.assertEqual(browser.find("auto", self.paths).version(), "Chromium 156.0.8078.159")


class ArgumentsTest(unittest.TestCase):
    def arguments(self, environment: dict[str, str], **options) -> list[str]:
        with mock.patch.dict(os.environ, environment, clear=True):
            return browser.arguments("http://127.0.0.1:8085/terminal", Path("/profil"), **options)

    def test_full_screen_on_the_right_monitor(self):
        given = self.arguments({"DISPLAY": ":0"}, windowed=False, area=(1920, 0, 3840, 2160))
        self.assertEqual(given[-1], "http://127.0.0.1:8085/terminal")
        for wanted in ("--user-data-dir=/profil", "--kiosk", "--window-position=1920,0", "--window-size=3840,2160",
                       "--touch-events=enabled", "--disable-pinch", "--autoplay-policy=no-user-gesture-required"):
            self.assertIn(wanted, given)
        self.assertNotIn("--ozone-platform=wayland", given)

    def test_window_for_development(self):
        given = self.arguments({"DISPLAY": ":0"}, windowed=True, area=(0, 0, 3840, 2160))
        self.assertIn("--window-size=1600,900", given)
        self.assertNotIn("--kiosk", given)

    def test_wayland(self):
        self.assertIn("--ozone-platform=wayland", self.arguments({"WAYLAND_DISPLAY": "wayland-0"}, windowed=False))
        both = {"WAYLAND_DISPLAY": "wayland-0", "DISPLAY": ":0", "XDG_SESSION_TYPE": "x11"}
        self.assertNotIn("--ozone-platform=wayland", self.arguments(both, windowed=False))


if __name__ == "__main__":
    unittest.main()
