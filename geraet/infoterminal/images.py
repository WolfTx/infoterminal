"""Webcam-Bilder prüfen, von Metadaten befreien und verkleinern.

Geprüft und bereinigt wird ohne Fremdprogramm, denn das muss immer gehen: Kameras und Handys
schreiben Ort, Gerätenummer und Vorschaubilder in ihre JPEG-Dateien, und das Bild landet
öffentlich im Netz. Fürs Verkleinern braucht es Pillow, ffmpeg oder ImageMagick; ohne sie geht
das Bild in voller Größe hinaus.
"""

from __future__ import annotations

import io
import shutil
import subprocess
from dataclasses import dataclass

from . import process
from .errors import UserError, reason
from .logs import log

BIG = 1920
SMALL = 1280
QUALITY = 85

# Weder winzige Platzhalter noch Riesenbilder, an denen sich ein Mini-PC verschluckt.
_MIN_SIDE = 100
_MAX_PIXELS = 60_000_000

_SOI, _EOI, _SOS, _COM = 0xD8, 0xD9, 0xDA, 0xFE
_FRAMES = frozenset(range(0xC0, 0xD0)) - {0xC4, 0xC8, 0xCC}  # SOF0 bis SOF15 ohne DHT, JPG und DAC
# JFIF und Adobe bleiben: Ohne sie stimmen Seitenverhältnis oder Farben nicht.
_METADATA = frozenset(range(0xE1, 0xF0)) - {0xEE} | {_COM}


class BadImage(UserError):
    """Kein vollständiges, brauchbares JPEG."""


@dataclass(frozen=True)
class Picture:
    data: bytes
    width: int
    height: int


def clean(data: bytes) -> Picture:
    """Prüft ein JPEG Abschnitt für Abschnitt und lässt Metadaten weg, ebenso alles hinter dem
    Bildende. Ein abgebrochener Abruf fällt hier auf, weil das Ende fehlt."""
    if data[:2] != b"\xff\xd8":
        kind = "HTML" if data.lstrip()[:1] == b"<" else "PNG" if data[1:4] == b"PNG" else "etwas anderes"
        raise BadImage(f"Das ist kein JPEG, sondern {kind}." if data else "Die Antwort ist leer.")
    kept = [b"\xff\xd8"]
    size: tuple[int, int] | None = None
    position = 2
    while True:
        while data[position : position + 2] == b"\xff\xff":  # Füllbytes vor einem Marker
            position += 1
        if len(data) < position + 2:
            raise BadImage("Das Bild ist unvollständig.")
        if data[position] != 0xFF:
            raise BadImage("Das Bild ist beschädigt.")
        marker = data[position + 1]
        if marker == _EOI:
            break
        length = int.from_bytes(data[position + 2 : position + 4], "big")
        end = position + 2 + length
        if length < 2 or end > len(data):
            raise BadImage("Das Bild ist unvollständig.")
        if marker in _FRAMES and length >= 8:
            size = (int.from_bytes(data[position + 7 : position + 9], "big"),
                    int.from_bytes(data[position + 5 : position + 7], "big"))
        if marker == _SOS:
            end = _skip_scan(data, end)
        if marker not in _METADATA:
            kept.append(data[position:end])
        position = end
    if size is None:
        raise BadImage("Das Bild ist beschädigt.")
    if min(size) < _MIN_SIDE or size[0] * size[1] > _MAX_PIXELS:
        raise BadImage(f"Das Bild hat unbrauchbare Maße: {size[0]} × {size[1]}.")
    return Picture(b"".join([*kept, b"\xff\xd9"]), *size)


def _skip_scan(data: bytes, position: int) -> int:
    """Ende der Bilddaten: das nächste FF, dem weder 00 (maskiertes FF) noch ein Neustartmarker
    (D0 bis D7) folgt."""
    while (position := data.find(b"\xff", position)) >= 0 and position + 1 < len(data):
        if data[position + 1] != 0 and not 0xD0 <= data[position + 1] <= 0xD7:
            return position
        position += 2
    raise BadImage("Das Bild ist unvollständig.")


def prepare(data: bytes) -> tuple[Picture, Picture]:
    """Das Bild in höchstens 1920 und in höchstens 1280 Bildpunkten Breite, ohne Metadaten."""
    original = clean(data)
    for name, method in (("Pillow", _with_pillow), ("ffmpeg", _with_ffmpeg), ("ImageMagick", _with_imagemagick)):
        try:
            # Die Werkzeuge bekommen das Bild mit Metadaten: Dort steht, ob es gedreht gehört.
            pictures = [clean(result) for result in method(data)]
        except (OSError, subprocess.SubprocessError, BadImage) as error:
            log.warning("%s kann das Bild nicht verkleinern: %s", name, reason(error))
            continue
        if pictures:
            return pictures[0], pictures[1]
    return original, original


# Die drei Wege geben zwei JPEGs zurück oder nichts, wenn das Werkzeug fehlt.


def _with_pillow(data: bytes) -> list[bytes]:
    try:
        from PIL import Image, ImageOps
    except ImportError:
        return []
    try:
        with Image.open(io.BytesIO(data), formats=["JPEG"]) as source:
            image = ImageOps.exif_transpose(source)
            image.load()
    except (ValueError, SyntaxError, Image.DecompressionBombError) as error:
        raise OSError(str(error)) from error
    if image.mode not in ("RGB", "L"):
        image = image.convert("RGB")
    results = []
    for width in (BIG, SMALL):
        image.thumbnail((width, 65_000), Image.Resampling.LANCZOS)
        target = io.BytesIO()
        image.save(target, "JPEG", quality=QUALITY, optimize=True, progressive=True)
        results.append(target.getvalue())
    return results


def _with_ffmpeg(data: bytes) -> list[bytes]:
    tool = shutil.which("ffmpeg")
    # -2 statt -1: Die Höhe muss für die Farbunterabtastung gerade sein.
    return [
        _convert([tool, "-v", "error", "-xerror", "-f", "mjpeg", "-i", "pipe:0", "-frames:v", "1", "-map_metadata", "-1",
                  "-vf", f"scale='min({width},iw)':-2", "-q:v", "3", "-f", "mjpeg", "pipe:1"], data)
        for width in (BIG, SMALL)
    ] if tool else []


def _with_imagemagick(data: bytes) -> list[bytes]:
    tool = shutil.which("magick") or shutil.which("convert")
    return [
        _convert([tool, "jpeg:-", "-auto-orient", "-resize", f"{width}x>", "-colorspace", "sRGB", "-strip",
                  "-quality", str(QUALITY), "jpeg:-"], data)
        for width in (BIG, SMALL)
    ] if tool else []


def _convert(command: list[str], data: bytes) -> bytes:
    result = process.run_tool(command, feed=data, timeout=60)
    if result.returncode != 0 or not result.stdout:
        text = result.stderr.decode(errors="replace").strip().splitlines()
        raise OSError(text[-1][:200] if text else f"Rückgabewert {result.returncode}")
    return result.stdout
