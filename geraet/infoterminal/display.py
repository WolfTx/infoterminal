"""Welcher Bildschirm, wie groß, wo?

Die Terminal-Ansicht wählt ihre Schriftgröße nach der Bilddiagonale. Bildschirme melden ihre
Maße in der EDID, Fernseher aber oft Unsinn: das Seitenverhältnis statt der Größe (16 × 9 cm)
oder ein und dieselbe Größe für die ganze Baureihe (160 × 90 cm). Lieber keine Angabe als
eine falsche: Ohne Zusatz rechnet die Terminal-Ansicht mit ihrer Grundstellung.
"""

from __future__ import annotations

import math
import re
import shutil
import subprocess
from collections.abc import Iterable, Iterator
from dataclasses import dataclass
from pathlib import Path

DRM = Path("/sys/class/drm")

Area = tuple[int, int, int, int]  # x, y, Breite, Höhe in Bildpunkten

# Breite × Höhe in mm, die kein echter Bildschirm hat, sondern Platzhalter sind.
_PLACEHOLDERS = {(160, 90), (160, 100), (1600, 900), (1600, 1000), (1280, 720), (1920, 1080), (3840, 2160)}
_INTERNAL = ("eDP", "LVDS", "DSI")


@dataclass(frozen=True)
class Screen:
    connector: str
    size_mm: tuple[int, int] | None  # None: keine brauchbare Angabe
    note: str = ""

    @property
    def inches(self) -> float | None:
        return round(math.hypot(*self.size_mm) / 25.4, 1) if self.size_mm else None

    @property
    def internal(self) -> bool:
        return self.connector.startswith(_INTERNAL)


def plausible(width: int, height: int) -> bool:
    if width <= 0 or height <= 0 or (width, height) in _PLACEHOLDERS:
        return False
    return 5 <= math.hypot(width, height) / 25.4 <= 150 and 1 <= max(width, height) / min(width, height) <= 4


def edid_sizes(edid: bytes) -> list[tuple[int, int]]:
    """Alle Größenangaben einer EDID in mm: erst die genauen der Detailed Timing Descriptors,
    dann die groben in ganzen Zentimetern. Leer, wenn die EDID beschädigt ist."""
    block = edid[:128]
    if len(block) < 128 or block[:8] != b"\x00\xff\xff\xff\xff\xff\xff\x00" or sum(block) % 256:
        return []
    sizes = []
    for offset in (54, 72, 90, 108):
        entry = block[offset : offset + 18]
        if entry[0] or entry[1]:  # Pixeltakt 0 kennzeichnet andere Einträge, z. B. den Namen
            sizes.append((entry[12] | (entry[14] & 0xF0) << 4, entry[13] | (entry[14] & 0x0F) << 8))
    # Ist einer der beiden Werte 0, steht im anderen das Seitenverhältnis.
    if block[21] and block[22]:
        sizes.append((block[21] * 10, block[22] * 10))
    return sizes


def read_edids(root: Path = DRM) -> Iterator[Screen]:
    """Bildschirme an verbundenen Ausgängen."""
    for folder in sorted(root.glob("card*-*")):
        try:
            if (folder / "status").read_text().strip() != "connected":
                continue
            sizes = edid_sizes((folder / "edid").read_bytes())
        except OSError:
            continue
        connector = re.sub(r"^card\d+-", "", folder.name)
        good = next((size for size in sizes if plausible(*size)), None)
        told = ", ".join(f"{width} × {height} mm" for width, height in dict.fromkeys(sizes))
        yield Screen(connector, good, "" if good else f"meldet {told}" if told else "meldet keine Größe")


def unplugged(root: Path = DRM) -> bool:
    """Es gibt Ausgänge, aber an keinem meldet sich ein Bildschirm."""
    states = []
    for status in root.glob("card*-*/status"):
        try:
            states.append(status.read_text().strip())
        except OSError:
            continue
    return bool(states) and "connected" not in states


@dataclass(frozen=True)
class Output:
    """Ein Ausgang, wie xrandr ihn beschreibt."""

    screen: Screen
    area: Area


_XRANDR = re.compile(
    r"^(\S+) connected (?:primary )?(\d+)x(\d+)\+(-?\d+)\+(-?\d+).*?(\d+)mm x (\d+)mm", re.MULTILINE)


def parse_xrandr(text: str) -> list[Output]:
    outputs = []
    for name, *numbers in _XRANDR.findall(text):
        width, height, x, y, width_mm, height_mm = map(int, numbers)
        good = plausible(width_mm, height_mm)
        screen = Screen(name, (width_mm, height_mm) if good else None, "" if good else f"meldet {width_mm} × {height_mm} mm")
        outputs.append(Output(screen, (x, y, width, height)))
    return outputs


def read_xrandr() -> list[Output]:
    if not shutil.which("xrandr"):
        return []
    try:
        result = subprocess.run(["xrandr", "--query"], capture_output=True, text=True, errors="replace", timeout=5)
    except (OSError, subprocess.SubprocessError):
        return []
    return parse_xrandr(result.stdout)


def choose(screens: Iterable[Screen]) -> Screen | None:
    """Der Bildschirm für die Gäste: ein angeschlossener vor dem eingebauten eines Notebooks,
    unter mehreren der größte. Einer ohne brauchbare Größe geht vor, denn Unsinn melden
    erfahrungsgemäß Fernseher."""
    return max(screens, key=lambda s: (not s.internal, s.size_mm is None, s.inches or 0), default=None)


def detect() -> Screen | None:
    screen = choose(read_edids())
    if screen and screen.size_mm:
        return screen
    return choose(output.screen for output in read_xrandr()) or screen


def area() -> Area | None:
    """Wo auf der Arbeitsfläche der Bildschirm für die Gäste liegt. Nur unter X11; unter
    Wayland bestimmt allein der Compositor, wo ein Fenster aufgeht."""
    outputs = read_xrandr()
    screen = choose(output.screen for output in outputs)
    return next((output.area for output in outputs if output.screen == screen), None)
