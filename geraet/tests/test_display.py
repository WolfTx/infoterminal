import tempfile
import unittest
from pathlib import Path
from unittest import mock

import support  # noqa: F401  (stellt den Suchpfad ein)

from infoterminal import display
from infoterminal.display import Screen


def edid(centimeters=(0, 0), details=()) -> bytes:
    """Erfundene EDID: grobe Größe in cm und Detailed Timing Descriptors in mm."""
    block = bytearray(128)
    block[:8] = b"\x00\xff\xff\xff\xff\xff\xff\x00"
    block[21:23] = bytes(centimeters)
    for number, (width, height) in enumerate(details):
        entry = 54 + 18 * number
        block[entry : entry + 2] = b"\x04\x74"
        block[entry + 12 : entry + 15] = bytes([width & 255, height & 255, (width >> 8) << 4 | height >> 8])
    block[127] = -sum(block) % 256
    return bytes(block)


class EdidTest(unittest.TestCase):
    def test_exact_size_goes_first(self):
        self.assertEqual(display.edid_sizes(edid((144, 81), [(1429, 804)])), [(1429, 804), (1440, 810)])

    def test_damaged_data_says_nothing(self):
        good = bytearray(edid((70, 39)))
        for broken in (b"", good[:100], bytes(128), bytes(good[:20]) + b"\xff" + bytes(good[21:])):
            self.assertEqual(display.edid_sizes(bytes(broken)), [])

    def test_nonsense_is_refused(self):
        for size in ((160, 90), (16, 9), (1600, 900), (1920, 1080), (0, 80), (700, 20), (9000, 5000)):
            self.assertFalse(display.plausible(*size), size)
        for size in ((1429, 804), (697, 392), (344, 194), (1210, 680)):
            self.assertTrue(display.plausible(*size), size)


class DetectTest(unittest.TestCase):
    def detect(self, outputs: dict[str, tuple[str, bytes]], xrandr: str = "") -> Screen | None:
        with tempfile.TemporaryDirectory() as folder:
            for name, (status, data) in outputs.items():
                (Path(folder) / name).mkdir()
                (Path(folder) / name / "status").write_text(status + "\n")
                (Path(folder) / name / "edid").write_bytes(data)
            screens = list(display.read_edids(Path(folder)))
        with mock.patch.object(display, "read_edids", lambda: iter(screens)), \
                mock.patch.object(display, "read_xrandr", lambda: display.parse_xrandr(xrandr)):
            return display.detect()

    def test_tv_before_built_in_screen(self):
        found = self.detect({"card1-eDP-1": ("connected", edid((34, 19), [(344, 194)])),
                             "card1-HDMI-A-1": ("connected", edid((144, 81), [(1429, 804)])),
                             "card1-DP-1": ("disconnected", b"")})
        self.assertEqual((found.connector, found.inches), ("HDMI-A-1", 64.6))

    def test_placeholder_means_unknown(self):
        found = self.detect({"card1-HDMI-A-1": ("connected", edid((160, 90), [(1600, 900)]))})
        self.assertIsNone(found.inches)
        self.assertIn("1600 × 900 mm", found.note)

    def test_aspect_ratio_instead_of_size(self):
        self.assertIsNone(self.detect({"card0-HDMI-A-1": ("connected", edid((16, 9)))}).inches)

    def test_tv_without_size_is_not_mixed_up_with_the_notebook(self):
        found = self.detect({"card1-eDP-1": ("connected", edid((34, 19), [(344, 194)])),
                             "card1-HDMI-A-1": ("connected", edid((16, 9)))})
        self.assertEqual((found.connector, found.inches), ("HDMI-A-1", None))

    def test_xrandr_helps_out(self):
        found = self.detect({"card1-HDMI-A-1": ("connected", b"")},
                            "HDMI-1 connected primary 3840x2160+0+0 (normal left) 1429mm x 804mm\n")
        self.assertEqual(found.inches, 64.6)

    def test_a_tv_that_is_off_looks_unplugged(self):
        with tempfile.TemporaryDirectory() as folder:
            self.assertFalse(display.unplugged(Path(folder)), "ohne Ausgänge lässt sich nichts sagen")
            for name, status, expected in (("card1-HDMI-A-1", "disconnected", True), ("card1-DP-1", "disconnected", True),
                                           ("card1-DP-2", "connected", False)):
                (Path(folder) / name).mkdir()
                (Path(folder) / name / "status").write_text(status + "\n")
                self.assertEqual(display.unplugged(Path(folder)), expected)

    def test_nothing_connected(self):
        self.assertIsNone(self.detect({}))

    def test_area_of_the_guest_screen(self):
        text = ("Screen 0: minimum 320 x 200, current 5760 x 2160, maximum 16384 x 16384\n"
                "eDP-1 connected 1920x1080+0+1080 (normal left inverted) 344mm x 194mm\n"
                "HDMI-1 connected primary 3840x2160+1920+0 (normal left inverted) 0mm x 0mm\n"
                "DP-1 disconnected (normal left inverted right x axis y axis)\n")
        with mock.patch.object(display, "read_xrandr", lambda: display.parse_xrandr(text)):
            self.assertEqual(display.area(), (1920, 0, 3840, 2160))


if __name__ == "__main__":
    unittest.main()
